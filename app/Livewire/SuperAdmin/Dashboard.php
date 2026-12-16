<?php

namespace App\Livewire\SuperAdmin;

use App\Livewire\Concerns\AuthorizesSuperAdmin;
use App\Models\User;
use App\Services\SystemMonitoringService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Dashboard extends Component
{
    use AuthorizesSuperAdmin;

    public string $selectedCampus = 'all';

    private SystemMonitoringService $monitoring;

    public function boot(SystemMonitoringService $monitoring): void
    {
        $this->monitoring = $monitoring;
    }

    public function mount(): void
    {
        $this->selectedCampus = strtolower(trim((string) session('active_campus', 'all')));
    }

    public function switchCampus(string $campus): void
    {
        $normalized = strtolower(trim($campus));
        if (! in_array($normalized, ['all', 'qc', 'antipolo'], true)) {
            return;
        }

        $this->selectedCampus = $normalized;
        session(['active_campus' => $normalized]);
    }

    public function render(): View
    {
        $activeCampus = in_array($this->selectedCampus, ['qc', 'antipolo'], true)
            ? $this->selectedCampus
            : 'all';

        $campusScope = function ($query) use ($activeCampus): void {
            if ($activeCampus !== 'all') {
                $query->whereRaw('LOWER(campus) = ?', [$activeCampus]);
            }
        };

        // Users currently active in the system (within the last 10 minutes)
        $onlineUsers = User::query()
            ->where('is_active', true)
            ->whereNotNull('last_seen_at')
            ->where('last_seen_at', '>=', now()->subMinutes(10))
            ->tap($campusScope)
            ->orderByDesc('last_seen_at')
            ->get();

        $appKey = (string) config('app.key');
        $usersByFingerprint = [];
        if ($appKey !== '') {
            foreach (User::query()->get(['id', 'name', 'email', 'role', 'campus']) as $u) {
                if (filled($u->email)) {
                    $usersByFingerprint[hash_hmac('sha256', mb_strtolower(trim($u->email)), $appKey)] = $u;
                }
            }
        }

        $todayRange = \App\Support\ClinicTime::utcDateRangeForClinicDates(
            \App\Support\ClinicTime::today()->toDateString(),
            \App\Support\ClinicTime::today()->toDateString()
        );

        $allFailedToday = \App\Models\SecurityEvent::query()
            ->with(['actor:id,name,role,campus', 'target:id,name,role,campus'])
            ->where('event_type', \App\Models\SecurityEvent::LOGIN_FAILED)
            ->where('occurred_at', '>=', $todayRange['start'])
            ->where('occurred_at', '<', $todayRange['end_exclusive'])
            ->orderByDesc('occurred_at')
            ->get()
            ->map(function ($ev) use ($usersByFingerprint) {
                $fpUser = ($ev->subject_fingerprint && isset($usersByFingerprint[$ev->subject_fingerprint])) ? $usersByFingerprint[$ev->subject_fingerprint] : null;
                $resolved = $ev->target ?? $ev->actor ?? $fpUser;
                $rawCampus = strtolower((string) ($resolved?->campus ?: ($resolved?->isSuperAdmin() ? 'all' : 'qc')));
                return [
                    'id' => $ev->id,
                    'name' => $resolved?->name ?? 'Unrecognized account',
                    'role' => $resolved?->roleLabel() ?? 'Unknown',
                    'campus' => strtoupper($rawCampus),
                    'raw_campus' => $rawCampus,
                    'location' => (string) ($ev->metadata['location'] ?? 'Localhost · Metro Manila, PH (127.0.0.1)'),
                    'time' => \App\Support\ClinicTime::formatSystemTimestamp($ev->occurred_at, 'h:i:s A'),
                ];
            })
            ->filter(function ($item) {
                if ($this->selectedCampus === 'all') {
                    return true;
                }
                return $item['raw_campus'] === strtolower($this->selectedCampus);
            })
            ->values();

        return view('livewire.super-admin.dashboard', [
            'failedAttemptsToday' => $allFailedToday->take(5),
            'failedAttemptsTodayTotal' => $allFailedToday->count(),
            'counts' => [
                'Online now' => $onlineUsers->count(),
                'Administrators' => User::query()
                    ->where('role', User::ROLE_ADMIN)
                    ->tap($campusScope)
                    ->count(),
                'Clinic staff' => User::query()
                    ->where('role', User::ROLE_CLINIC_STAFF)
                    ->tap($campusScope)
                    ->count(),
                'Physicians & Dentists' => User::query()
                    ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
                    ->tap($campusScope)
                    ->count(),
            ],
            'onlineUsers' => $onlineUsers,
            'monitoring' => $this->monitoring->snapshot(),
        ]);
    }
}
