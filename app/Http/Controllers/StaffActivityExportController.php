<?php

namespace App\Http\Controllers;

use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\SecurityEventRecorder;
use App\Support\ClinicTime;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StaffActivityExportController extends Controller
{
    public function __invoke(Request $request, SecurityEventRecorder $events): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user !== null && ($user->isAdmin() || $user->isClinicStaff()) && $user->hasWorkspaceAccess(), 403);

        $filters = Validator::make($request->query(), [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'user_id' => $user->isAdmin()
                ? [
                    'nullable',
                    'integer',
                    Rule::exists('users', 'id')->where('role', User::ROLE_CLINIC_STAFF),
                ]
                : ['prohibited'],
        ])->validate();

        if (Carbon::parse($filters['from'])->diffInDays(Carbon::parse($filters['to'])) > 90) {
            throw ValidationException::withMessages([
                'to' => 'Choose a date range of 90 days or less.',
            ]);
        }

        $dateRange = ClinicTime::utcDateRangeForClinicDates($filters['from'], $filters['to']);

        $query = SecurityEvent::query()
            ->forStaffActivity()
            ->with('actor:id,name,role')
            ->where('occurred_at', '>=', $dateRange['start'])
            ->where('occurred_at', '<', $dateRange['end_exclusive'])
            ->when($user->isClinicStaff(), fn (Builder $activity): Builder => $activity
                ->where('actor_user_id', $user->id))
            ->when($user->isAdmin() && filled($filters['user_id'] ?? null), fn (Builder $activity): Builder => $activity
                ->where('actor_user_id', (int) $filters['user_id']));
        $events->record(
            SecurityEvent::STAFF_ACTIVITY_EXPORT_REQUESTED,
            actor: $user,
            metadata: ['source' => 'staff_activity_export'],
        );

        $filename = 'healthsyncai-staff-activity-'.$filters['from'].'-'.$filters['to'].'.csv';

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, ['Occurred at', 'Staff member', 'Action', 'Source']);

            $query->orderBy('occurred_at')->orderBy('id')->chunk(500, function ($records) use ($output): void {
                foreach ($records as $record) {
                    fputcsv($output, [
                        ClinicTime::formatSystemTimestamp($record->occurred_at, 'Y-m-d H:i:s'),
                        $this->safeCsvValue((string) $record->actor?->name),
                        $this->safeCsvValue(str($record->event_type)->afterLast('.')->replace('_', ' ')->title()->toString()),
                        $this->safeCsvValue((string) ($record->metadata['source'] ?? '')),
                    ]);
                }
            });

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function safeCsvValue(string $value): string
    {
        return preg_match('/^[\t\r\n ]*[=+\-@]/u', $value) === 1 ? "'".$value : $value;
    }
}
