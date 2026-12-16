<?php

namespace App\Livewire;

use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\User;
use App\Models\WorkspaceClickLog;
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

    public string $actionFilter = ''; // '', 'sidebar', 'button'

    public function mount(): void
    {
        $today = ClinicTime::today();
        $this->fromDate = $today->toDateString();
        $this->toDate = $today->toDateString();
    }

    public function updatedFromDate(): void
    {
        if ($this->fromDate === '') {
            $this->fromDate = ClinicTime::today()->toDateString();
        }
        if ($this->toDate !== '' && $this->toDate < $this->fromDate) {
            $this->toDate = $this->fromDate;
        }
        $this->applyFilters();
    }

    public function updatedToDate(): void
    {
        if ($this->toDate === '') {
            $this->toDate = $this->fromDate ?: ClinicTime::today()->toDateString();
        }
        $this->applyFilters();
    }

    public function updatedUserFilter(): void
    {
        $this->resetPage();
        session()->flash('status', 'Activity filters updated.');
        $this->dispatch('scroll-activity-history');
    }

    public function updatedActionFilter(): void
    {
        $this->resetPage();
        session()->flash('status', 'Activity filters updated.');
        $this->dispatch('scroll-activity-history');
    }

    public function applyFilters(): void
    {
        $user = auth()->user();
        $campus = strtolower($user->campus ?: 'qc');

        $validated = $this->validate([
            'fromDate' => ['required', 'date_format:Y-m-d'],
            'toDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:fromDate'],
            'actionFilter' => ['nullable', 'string', Rule::in(['', 'sidebar', 'button'])],
            'userFilter' => $user->isAdmin()
                ? [
                    'nullable',
                    'integer',
                    Rule::exists('users', 'id')->where(function ($q) use ($campus) {
                        $q->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_ADMIN])
                          ->whereRaw('LOWER(COALESCE(campus, ?)) = ?', ['qc', $campus]);
                    }),
                ]
                : ['nullable'],
        ]);

        if (ClinicTime::parseAppointment($validated['fromDate'])->diffInDays(
            ClinicTime::parseAppointment($validated['toDate']),
        ) > 90) {
            throw ValidationException::withMessages([
                'toDate' => 'Choose a date range of 90 days or less.',
            ]);
        }

        $this->resetPage();
        session()->flash('status', 'Activity filters updated.');
        $this->dispatch('scroll-activity-history');
    }

    public function resetFilters(): void
    {
        $today = ClinicTime::today()->toDateString();
        $this->fromDate = $today;
        $this->toDate = $today;
        $this->actionFilter = '';
        $this->userFilter = null;
        $this->resetValidation();
        $this->resetPage();
        session()->flash('status', 'Filters reset to today.');
    }

    public function render(): View
    {
        $user = auth()->user();
        $campus = strtolower($user->campus ?: 'qc');

        return view('livewire.staff-activity', [
            'events' => $this->eventsQuery()
                ->with('user:id,name,role')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(25),
            'staffUsers' => $user->isAdmin()
                ? User::query()
                    ->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_ADMIN])
                    ->whereRaw('LOWER(COALESCE(campus, ?)) = ?', ['qc', $campus])
                    ->orderBy('role')
                    ->orderBy('name')
                    ->get(['id', 'name', 'role'])
                : collect(),
        ]);
    }

    private function eventsQuery(): Builder
    {
        $user = auth()->user();
        $campus = strtolower($user->campus ?: 'qc');
        $dateRange = ClinicTime::utcDateRangeForClinicDates($this->fromDate, $this->toDate);

        $query = WorkspaceClickLog::query()
            ->where('created_at', '>=', $dateRange['start'])
            ->where('created_at', '<', $dateRange['end_exclusive'])
            ->when($this->actionFilter !== '', fn (Builder $q): Builder => $q->where('action_type', $this->actionFilter));

        if ($user->isAdmin()) {
            return $query
                ->where('campus', $campus)
                ->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_ADMIN])
                ->when($this->userFilter, fn (Builder $q): Builder => $q->where('user_id', $this->userFilter));
        }

        return $query->where('user_id', $user->id);
    }
}
