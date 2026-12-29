<?php

namespace App\Livewire\Admin;

use App\Models\ClinicHoursSetting;
use App\Models\ClinicProvider;
use App\Models\ProviderSchedule;
use App\Models\User;
use App\Support\ClinicTime;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class ProviderSchedules extends Component
{
    use WithPagination;

    // Clinic Working Hours (Mon–Fri, Saturday, Sunday Closed)
    public bool $weekday_open = true;
    public string $weekday_start = '08:00';
    public string $weekday_end = '17:00';
    public bool $saturday_open = true;
    public string $saturday_start = '08:00';
    public string $saturday_end = '12:00';
    public string $lunch_start = '12:00';
    public string $lunch_end = '13:00';

    // Fixed Schedule Form (Weekly Days + Specific Dates)
    public ?int $editingScheduleId = null;
    public ?int $clinic_provider_id = null;
    public array $selected_weekdays = []; // [1 => Mon, 2 => Tue, 3 => Wed, 4 => Thu, 5 => Fri, 6 => Sat]
    public int $repeat_weeks = 4;
    public string $date_picker_input = '';
    public array $selected_dates = [];
    public string $start_time = '08:00';
    public string $end_time = '17:00';
    public string $availability_status = 'available';
    public string $reason = '';

    // Add Provider Form
    public bool $showAddProvider = false;
    public string $new_provider_name = '';
    public string $new_provider_type = 'physician';
    public ?int $new_provider_user_id = null;

    // Table Filters
    public string $filterProviderTypeInput = '';
    public string $filterDateFromInput = '';
    public string $filterProviderType = '';

    public string $scheduleTab = 'upcoming';

    public function updatedScheduleTab(): void
    {
        $this->resetPage();
    }
    public string $filterDateFrom = '';

    public function applyFilters(): void
    {
        $this->filterProviderType = $this->filterProviderTypeInput;
        $this->filterDateFrom = $this->filterDateFromInput;
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->filterProviderTypeInput = '';
        $this->filterDateFromInput = '';
        $this->filterProviderType = '';
        $this->filterDateFrom = '';
        $this->resetPage();
    }

    public function mount(): void
    {
        $this->filterDateFrom = '';
        $this->filterDateFromInput = '';
        $this->filterProviderType = '';
        $this->filterProviderTypeInput = '';
        try {
        abort_unless(auth()->user()?->isAdmin() && auth()->user()?->hasWorkspaceAccess(), 403);

        $campus = strtolower(auth()->user()->campus ?: 'qc');
        $hours = ClinicHoursSetting::forCampus($campus);

        $this->weekday_open = $hours->weekday_open;
        $this->weekday_start = $hours->weekday_start;
        $this->weekday_end = $hours->weekday_end;
        $this->saturday_open = (bool) ($hours->saturday_open ?? true);
        $this->saturday_start = $hours->saturday_start ?? '08:00';
        $this->saturday_end = $hours->saturday_end ?? '12:00';
        $this->lunch_start = $hours->lunch_start ?? '12:00';
        $this->lunch_end = $hours->lunch_end ?? '13:00';

        $today = ClinicTime::now()->toDateString();
        $this->date_picker_input = $today;
        $this->selected_dates = [];
        $this->filterDateFrom = '';
        $this->filterDateFromInput = '';
        $this->filterProviderType = '';
        $this->filterProviderTypeInput = '';
        $this->filterDateFrom = '';

        try { try { $this->syncCampusProviderAccounts(); } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning("syncCampusProviderAccounts skipped: " . $e->getMessage()); } } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning("syncCampusProviderAccounts skipped: " . $e->getMessage()); }
        } catch (\Throwable $mountEx) { abort(200, 'MOUNT ERR: ' . $mountEx->getMessage() . ' @ ' . basename($mountEx->getFile()) . ':' . $mountEx->getLine()); }
    }

    public function saveClinicHours(): void
    {
        $validated = $this->validate([
            'weekday_open' => ['boolean'],
            'weekday_start' => ['required', 'date_format:H:i'],
            'weekday_end' => ['required', 'date_format:H:i', 'after:weekday_start'],
            'saturday_open' => ['boolean'],
            'saturday_start' => ['nullable', 'date_format:H:i'],
            'saturday_end' => ['nullable', 'date_format:H:i'],
            'lunch_start' => ['nullable', 'date_format:H:i'],
            'lunch_end' => ['nullable', 'date_format:H:i'],
        ]);

        $campus = strtolower(auth()->user()->campus ?: 'qc');
        $existing = ClinicHoursSetting::forCampus($campus);

        $isUnchanged = (bool) $existing->weekday_open === (bool) $validated['weekday_open']
            && substr((string) $existing->weekday_start, 0, 5) === $validated['weekday_start']
            && substr((string) $existing->weekday_end, 0, 5) === $validated['weekday_end']
            && (($existing->lunch_start ? substr((string) $existing->lunch_start, 0, 5) : null) === ($validated['lunch_start'] ?: null))
            && (($existing->lunch_end ? substr((string) $existing->lunch_end, 0, 5) : null) === ($validated['lunch_end'] ?: null));

        if ($isUnchanged) {
            session()->flash('status_error', 'No changes were made to Clinic Working Hours.');
            return;
        }

        $cols = \Illuminate\Support\Facades\Schema::getColumnListing('clinic_hours_settings');
        $safeData = $cols ? array_intersect_key($validated, array_flip($cols)) : $validated;
        ClinicHoursSetting::updateOrCreate(['campus' => $campus], $safeData);

        session()->flash('status', 'Clinic hours (Mon–Fri & Saturday, Sunday Closed) saved and synced with HealthSyncAI.');
    }

    public function updatedSelectedWeekdays(): void
    {
        $this->rebuildDatesFromWeekdays();
    }

    public function updatedRepeatWeeks(): void
    {
        if (! empty($this->selected_weekdays)) {
            $this->rebuildDatesFromWeekdays();
        }
    }

    public function rebuildDatesFromWeekdays(): void
    {
        $daysOfWeek = array_map('intval', $this->selected_weekdays);
        if (empty($daysOfWeek)) {
            $this->selected_dates = [];
            return;
        }

        $weeks = max(1, min(16, (int) $this->repeat_weeks));
        $start = ClinicTime::now();
        $totalDays = $weeks * 7;
        $generated = [];

        for ($i = 0; $i < $totalDays; $i++) {
            $day = $start->copy()->addDays($i);
            if ($day->isSunday()) {
                continue;
            }
            if (in_array($day->dayOfWeek, $daysOfWeek, true)) {
                $generated[] = $day->toDateString();
            }
        }

        $this->selected_dates = array_values(array_unique($generated));
        sort($this->selected_dates);
    }

    public function addSelectedDate(): void
    {
        $this->validate([
            'date_picker_input' => ['required', 'date_format:Y-m-d'],
        ]);

        if (\Carbon\Carbon::parse($this->date_picker_input)->isSunday()) {
            $this->addError('date_picker_input', 'Clinic is closed on Sundays.');
            return;
        }

        if (! in_array($this->date_picker_input, $this->selected_dates, true)) {
            $this->selected_dates[] = $this->date_picker_input;
            sort($this->selected_dates);
        }
    }

    public function removeSelectedDate(string $date): void
    {
        $this->selected_dates = array_values(array_filter(
            $this->selected_dates,
            fn (string $d): bool => $d !== $date
        ));
    }

    public function clearSelectedDates(): void
    {
        $this->selected_weekdays = [];
        $this->selected_dates = [];
    }

    private function normalizeCampus(?string $campus): string
    {
        $val = strtolower(trim((string) $campus));
        return match (true) {
            $val === '' || str_contains($val, 'qc') || str_contains($val, 'quezon') => 'qc',
            str_contains($val, 'antipolo') => 'antipolo',
            str_contains($val, 'cal') => 'cal',
            default => $val,
        };
    }

    private function syncCampusProviderAccounts(): void
    {
        $adminCampus = $this->normalizeCampus(auth()->user()?->campus);
        $cols = array_flip(\Illuminate\Support\Facades\Schema::getColumnListing('clinic_providers'));

        $staffAccounts = User::withoutGlobalScopes()
            ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST, User::ROLE_CLINIC_STAFF])
            ->where(function ($q) {
                $q->where('is_active', true)->orWhereNull('is_active');
            })
            ->get()
            ->filter(fn ($u) => empty($u->campus) || $this->normalizeCampus($u->campus) === $adminCampus);

        foreach ($staffAccounts as $account) {
            $attrs = array_intersect_key([
                'name' => $account->name,
                'provider_type' => match ($account->role) {
                    User::ROLE_DENTIST => 'dentist',
                    User::ROLE_CLINIC_STAFF => 'nurse',
                    default => 'physician',
                },
                'campus' => $adminCampus,
                'is_active' => true,
                'created_by_user_id' => auth()->id(),
            ], $cols);

            ClinicProvider::withoutGlobalScopes()->updateOrCreate(
                ['user_id' => $account->id],
                $attrs
            );
        }
    }

    public function saveProvider(): void
    {
        $validated = $this->validate([
            'new_provider_name' => ['required', 'string', 'max:150'],
            'new_provider_type' => ['required', Rule::in(['physician', 'dentist', 'nurse'])],
            'new_provider_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
        ]);

        $provider = ClinicProvider::create([
            'name' => trim($validated['new_provider_name']),
            'provider_type' => $validated['new_provider_type'],
            'user_id' => $validated['new_provider_user_id'],
            'is_active' => true,
            'created_by_user_id' => auth()->id(),
        ]);

        $this->clinic_provider_id = $provider->id;
        $this->reset(['new_provider_name', 'new_provider_user_id', 'showAddProvider']);
        $this->new_provider_type = 'physician';
        session()->flash('status', 'Provider added and ready for scheduling.');
    }

    public function saveSchedule(): void
    {
        try {
        $validated = $this->validate([
            'clinic_provider_id' => ['required', 'integer', Rule::exists('clinic_providers', 'id')],
            'selected_dates' => ['required', 'array', 'min:1'],
            'selected_dates.*' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'availability_status' => ['required', Rule::in(['available', 'unavailable'])],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ($this->editingScheduleId !== null) {
            $schedule = ProviderSchedule::withoutGlobalScopes()->findOrFail($this->editingScheduleId);
            $schedule->update([
                'clinic_provider_id' => $validated['clinic_provider_id'],
                'scheduled_date' => $validated['selected_dates'][0],
                'start_time' => $validated['start_time'],
                'end_time' => $validated['end_time'],
                'availability_status' => $validated['availability_status'],
                'reason' => trim((string) ($validated['reason'] ?? '')),
                'updated_by_user_id' => auth()->id(),
            ]);
            session()->flash('status', 'Fixed schedule updated.');
        } else {
            $savedCount = 0;
            foreach ($validated['selected_dates'] as $date) {
                if (\Carbon\Carbon::parse($date)->isSunday()) {
                    continue;
                }
                $provider = ClinicProvider::withoutGlobalScopes()->find($validated['clinic_provider_id']);
                $schedCols = array_flip(\Illuminate\Support\Facades\Schema::getColumnListing('provider_schedules'));
                $attrs = array_intersect_key([
                    'start_time' => $validated['start_time'],
                    'end_time' => $validated['end_time'],
                    'availability_status' => $validated['availability_status'],
                    'reason' => trim((string) ($validated['reason'] ?? '')),
                    'created_by_user_id' => auth()->id(),
                    'updated_by_user_id' => auth()->id(),
                    'user_id' => $provider?->user_id ?? auth()->id(),
                    'day_of_week' => \Carbon\Carbon::parse($date)->dayOfWeek,
                    'campus' => strtoupper((string) (auth()->user()?->campus ?? 'QC')),
                ], $schedCols);

                ProviderSchedule::withoutGlobalScopes()->updateOrCreate(
                    [
                        'clinic_provider_id' => $validated['clinic_provider_id'],
                        'scheduled_date' => $date,
                    ],
                    $attrs
                );
                $savedCount++;
            }
            session()->flash('status', "Fixed schedule saved for {$savedCount} date(s) and synced with HealthSyncAI.");
        }

            $this->resetForm();
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            session()->flash('status_error', 'Schedule save error: ' . $e->getMessage());
        }
    }

    public function editSchedule(int $id): void
    {
        $schedule = ProviderSchedule::withoutGlobalScopes()->findOrFail($id);
        $this->editingScheduleId = $schedule->id;
        $this->clinic_provider_id = $schedule->clinic_provider_id;
        $this->selected_weekdays = [];
        $dateStr = $schedule->scheduled_date->toDateString();
        $this->date_picker_input = $dateStr;
        $this->selected_dates = [$dateStr];
        $this->start_time = substr((string) $schedule->start_time, 0, 5);
        $this->end_time = substr((string) $schedule->end_time, 0, 5);
        $this->availability_status = $schedule->availability_status;
        $this->reason = (string) ($schedule->reason ?? '');
    }

    public function deleteSchedule(int $id): void
    {
        ProviderSchedule::withoutGlobalScopes()->whereKey($id)->delete();
        if ($this->editingScheduleId === $id) {
            $this->resetForm();
        }
        session()->flash('status', 'Schedule removed.');
    }

    public function resetForm(): void
    {
        $this->editingScheduleId = null;
        $this->selected_weekdays = [];
        $this->selected_dates = [];
        $this->date_picker_input = ClinicTime::now()->toDateString();
        $this->start_time = '08:00';
        $this->end_time = '17:00';
        $this->availability_status = 'available';
        $this->reason = '';
    }

    public function render(): View
    {
        $campus = strtolower(auth()->user()->campus ?: 'qc');

        $adminCampus = $this->normalizeCampus(auth()->user()?->campus);
        $providers = ClinicProvider::withoutGlobalScopes()
            ->where(function ($q) {
                $q->where('is_active', true)->orWhereNull('is_active');
            })
            ->with(['user' => fn ($q) => $q->withoutGlobalScopes()])
            ->orderBy('provider_type')
            ->orderBy('name')
            ->get()
            ->filter(fn ($p) => !$p->user || empty($p->user->campus) || $this->normalizeCampus($p->user->campus) === $adminCampus)
            ->values();

        $isSuperAdmin = auth()->user()?->role === User::ROLE_SUPER_ADMIN;
        $rawSchedules = ProviderSchedule::withoutGlobalScopes()
            ->with(['clinicProvider' => fn ($q) => $q->withoutGlobalScopes()->with(['user' => fn ($uq) => $uq->withoutGlobalScopes()])])
            ->orderBy('scheduled_date')
            ->orderBy('start_time')
            ->get()
            ->when(! $isSuperAdmin, function ($col) use ($adminCampus) {
                return $col->filter(function ($s) use ($adminCampus) {
                    $cp = $s->clinicProvider;
                    if (! $cp) {
                        return false;
                    }
                    if ($cp->user && ! empty($cp->user->campus)) {
                        return $this->normalizeCampus($cp->user->campus) === $adminCampus;
                    }
                    if (! empty($s->campus)) {
                        return $this->normalizeCampus($s->campus) === $adminCampus;
                    }
                    $upperName = strtoupper((string) $cp->name);
                    $derivedCampus = (str_contains($upperName, 'ANTIPOLO') || str_starts_with($upperName, 'AC ')) ? 'ANTIPOLO' : 'QC';
                    return $this->normalizeCampus($derivedCampus) === $adminCampus;
                })->values();
            });

        $allSchedules = $rawSchedules
            ->when(! $isSuperAdmin, function ($col) {
                $todayStr = ClinicTime::today()->toDateString();
                if ($this->scheduleTab === 'past') {
                    return $col->filter(fn ($s) => $s->scheduled_date && $s->scheduled_date->toDateString() < $todayStr)
                        ->sortByDesc(fn ($s) => $s->scheduled_date->toDateString() . ' ' . $s->start_time)
                        ->values();
                }
                return $col->filter(fn ($s) => $s->scheduled_date && $s->scheduled_date->toDateString() >= $todayStr)
                    ->sortBy(fn ($s) => $s->scheduled_date->toDateString() . ' ' . $s->start_time)
                    ->values();
            })
            ->when($this->filterDateFrom !== '', fn ($col) => $col->filter(fn ($s) => $s->scheduled_date && $s->scheduled_date->toDateString() === $this->filterDateFrom))
            ->when($this->filterProviderType !== '', fn ($col) => $col->filter(fn ($s) => strtolower((string) ($s->clinicProvider?->provider_type ?? '')) === strtolower($this->filterProviderType)))
            ->values();

        $perPage = 15;
        $currentPage = \Illuminate\Pagination\Paginator::resolveCurrentPage() ?: 1;
        $schedules = new \Illuminate\Pagination\LengthAwarePaginator(
            $allSchedules->slice(($currentPage - 1) * $perPage, $perPage)->values(),
            $allSchedules->count(),
            $perPage,
            $currentPage,
            ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath()]
        );

        $campusDoctorAccounts = User::withoutGlobalScopes()
            ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST, User::ROLE_CLINIC_STAFF])
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'campus'])
            ->filter(fn ($u) => empty($u->campus) || $this->normalizeCampus($u->campus) === $adminCampus)
            ->values();

        return view('livewire.admin.provider-schedules', [
            'providers' => $providers,
            'schedules' => $schedules,
            'isSuperAdmin' => $isSuperAdmin,
            'upcomingCount' => $rawSchedules->filter(fn ($s) => $s->scheduled_date && $s->scheduled_date->toDateString() >= ClinicTime::today()->toDateString())->count(),
            'pastCount' => $rawSchedules->filter(fn ($s) => $s->scheduled_date && $s->scheduled_date->toDateString() < ClinicTime::today()->toDateString())->count(),
            'campusDoctorAccounts' => $campusDoctorAccounts,
        ]);
    }
}
