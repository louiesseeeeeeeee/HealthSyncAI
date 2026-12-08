<?php

namespace App\Livewire;

use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Support\ClinicTime;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class StaffActivity extends Component
{
    use AuthorizesClinicStaff;
    use WithPagination;

    public string $fromDate = '';

    public string $toDate = '';

    public ?int $userFilter = null;

    public function mount(): void
    {
        $today = ClinicTime::today();
        $this->fromDate = $today->copy()->subDays(29)->toDateString();
        $this->toDate = $today->toDateString();
    }

    public function updatedUserFilter(): void
    {
        $this->resetPage();
    }

    public function applyFilters(): void
    {
        $user = auth()->user();
        $validated = $this->validate([
            'fromDate' => ['required', 'date_format:Y-m-d'],
            'toDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:fromDate'],
            'userFilter' => $user->isAdmin()
                ? [
                    'nullable',
                    'integer',
                    Rule::exists('users', 'id')->where('role', User::ROLE_CLINIC_STAFF),
                ]
                : ['prohibited'],
        ]);

        if (ClinicTime::parseAppointment($validated['fromDate'])->diffInDays(
            ClinicTime::parseAppointment($validated['toDate']),
        ) > 90) {
            throw ValidationException::withMessages([
                'toDate' => 'Choose a date range of 90 days or less.',
            ]);
        }

        $this->resetPage();
    }

    public function render(): View
    {
        return view('livewire.staff-activity', [
            'events' => $this->eventsQuery()
                ->with('actor:id,name,role')
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->paginate(25),
            'staffUsers' => auth()->user()->isAdmin()
                ? User::query()
                    ->where('role', User::ROLE_CLINIC_STAFF)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : collect(),
        ]);
    }

    private function eventsQuery(): Builder
    {
        $dateRange = ClinicTime::utcDateRangeForClinicDates($this->fromDate, $this->toDate);

        $query = SecurityEvent::query()
            ->forStaffActivity()
            ->where('occurred_at', '>=', $dateRange['start'])
            ->where('occurred_at', '<', $dateRange['end_exclusive']);

        if (auth()->user()->isAdmin()) {
            return $query->when($this->userFilter, fn (Builder $events): Builder => $events
                ->where('actor_user_id', $this->userFilter));
        }

        return $query->where('actor_user_id', auth()->id());
    }
}
