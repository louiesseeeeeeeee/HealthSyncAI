<?php

namespace App\Http\Controllers;

use App\Models\SecurityEvent;
use App\Models\User;
use App\Models\WorkspaceClickLog;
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

        $campus = strtolower($user->campus ?? 'qc');

        $filters = Validator::make($request->query(), [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'action_type' => ['nullable', 'string', Rule::in(['sidebar', 'button'])],
            'user_id' => $user->isAdmin()
                ? [
                    'nullable',
                    'integer',
                    Rule::exists('users', 'id')->where(function ($q) use ($campus) {
                        $q->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_ADMIN])
                          ->whereRaw('LOWER(COALESCE(campus, ?)) = ?', ['qc', $campus]);
                    }),
                ]
                : ['prohibited'],
        ])->validate();

        if (Carbon::parse($filters['from'])->diffInDays(Carbon::parse($filters['to'])) > 90) {
            throw ValidationException::withMessages([
                'to' => 'Choose a date range of 90 days or less.',
            ]);
        }

        $dateRange = ClinicTime::utcDateRangeForClinicDates($filters['from'], $filters['to']);

        $query = WorkspaceClickLog::query()
            ->with('user:id,name,role')
            ->where('created_at', '>=', $dateRange['start'])
            ->where('created_at', '<', $dateRange['end_exclusive'])
            ->when(filled($filters['action_type'] ?? null), fn (Builder $q): Builder => $q
                ->where('action_type', $filters['action_type']))
            ->when($user->isClinicStaff(), fn (Builder $q): Builder => $q
                ->where('user_id', $user->id))
            ->when($user->isAdmin(), fn (Builder $q): Builder => $q
                ->where('campus', $campus)
                ->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_ADMIN])
                ->when(filled($filters['user_id'] ?? null), fn (Builder $sub): Builder => $sub
                    ->where('user_id', (int) $filters['user_id'])));

        $events->record(
            SecurityEvent::STAFF_ACTIVITY_EXPORT_REQUESTED,
            actor: $user,
            metadata: ['source' => 'staff_activity_export'],
        );

        $filename = 'healthsyncai-staff-admin-activity-'.$filters['from'].'-'.$filters['to'].'.csv';

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Date', 'Time', 'User', 'Role', 'Type', 'Clicked Element', 'Page URL']);

            $query->orderByDesc('created_at')->orderByDesc('id')->chunk(500, function ($records) use ($output): void {
                foreach ($records as $record) {
                    fputcsv($output, [
                        ClinicTime::formatSystemTimestamp($record->created_at, 'M j, Y'),
                        ClinicTime::formatSystemTimestamp($record->created_at, 'g:i:s A'),
                        $this->safeCsvValue((string) ($record->user?->name ?? 'Unknown')),
                        $this->safeCsvValue($record->role === User::ROLE_ADMIN ? 'Admin' : 'Clinic Staff'),
                        $this->safeCsvValue(ucfirst($record->action_type)),
                        $this->safeCsvValue($this->cleanElementLabel((string) $record->element_label)),
                        $this->safeCsvValue((string) $record->page_url),
                    ]);
                }
            });

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function cleanElementLabel(string $value): string
    {
        $rawLabel = trim($value);
        $rawLabel = preg_replace('/[^\x00-\x7F]/u', ' ', $rawLabel);
        $rawLabel = preg_replace('/\bRx\s+Prescription records/i', 'Prescription records', $rawLabel);
        $rawLabel = trim(preg_replace('/\s+/', ' ', $rawLabel));

        $knownNodes = [
            'Clinic overview', 'ADMINISTRATION', 'Provider schedules', 'Student & employee id',
            'Student identity', 'Student identities', 'Staff & approvals', 'Clinic reports', 'CLINIC OPERATIONS',
            'Patient check-in', 'Appointments & queue', 'Medical supplies', 'PATIENT CARE',
            'Patient records', 'Medical records', 'Prescription records', 'Staff activity',
            'IDENTITY & ACTIVITY', 'My activity',
        ];
        foreach ($knownNodes as $node) {
            $rawLabel = preg_replace_callback('/(?<=\S)\s+(' . preg_quote($node, '/') . ')/i', fn($m) => ' -> ' . $m[1], $rawLabel);
        }
        $rawLabel = preg_replace_callback('/\b(ADMINISTRATION|CLINIC OPERATIONS|PATIENT CARE|IDENTITY & ACTIVITY)\b/', fn($m) => ucfirst(strtolower($m[1])), $rawLabel);
        $rawLabel = preg_replace('/Student\s*&\s*employee\s*(identities|identity|id\.{0},}|[a-z.]*)/i', 'Student identities', $rawLabel);

        return $rawLabel;
    }

    private function safeCsvValue(string $value): string
    {
        return preg_match('/^[\t\r\n ]*[=+\-@]/u', $value) === 1 ? "'".$value : $value;
    }
}
