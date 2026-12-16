<?php

namespace App\Livewire\SuperAdmin;

use App\Livewire\Concerns\AuthorizesSuperAdmin;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Support\ClinicTime;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;
use Livewire\WithPagination;

class SecurityCenter extends Component
{
    use AuthorizesSuperAdmin;
    use WithPagination;

    public string $fromDate = '';

    public string $toDate = '';

    public string $campusFilter = '';

    public string $roleFilter = '';

    public ?int $highlightEventId = null;

    public function mount(): void
    {
        $highlightId = (int) request()->query('highlight_event', 0);
        if ($highlightId > 0) {
            $this->highlightEventId = $highlightId;
            $targetEvent = SecurityEvent::query()->find($highlightId);
            if ($targetEvent?->occurred_at) {
                $eventDate = ClinicTime::formatSystemTimestamp($targetEvent->occurred_at, 'Y-m-d');
                $this->fromDate = $eventDate;
                $this->toDate = $eventDate;

                $range = ClinicTime::utcDateRangeForClinicDates($eventDate, $eventDate);
                $newerCount = SecurityEvent::query()
                    ->where(function (Builder $q) {
                        $q->where('event_type', 'like', 'auth.%')
                            ->orWhere('event_type', 'like', 'account.%')
                            ->orWhere('event_type', 'like', 'two_factor.%');
                    })
                    ->where('event_type', 'not like', 'workspace.%')
                    ->where('occurred_at', '>=', $range['start'])
                    ->where('occurred_at', '<', $range['end_exclusive'])
                    ->where(function (Builder $q) use ($targetEvent) {
                        $q->where('occurred_at', '>', $targetEvent->occurred_at)
                            ->orWhere(function (Builder $sub) use ($targetEvent) {
                                $sub->where('occurred_at', '=', $targetEvent->occurred_at)
                                    ->where('id', '>', $targetEvent->id);
                            });
                    })
                    ->count();

                $targetPage = intdiv($newerCount, 15) + 1;
                if ($targetPage > 1) {
                    $this->setPage($targetPage);
                }
                return;
            }
        }

        $today = ClinicTime::today()->toDateString();
        $this->fromDate = $today;
        $this->toDate = $today;
    }

    public function applyFilters(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $today = ClinicTime::today()->toDateString();
        $this->fromDate = $today;
        $this->toDate = $today;
        $this->campusFilter = '';
        $this->roleFilter = '';
        $this->resetPage();
    }

    public function showAllDates(): void
    {
        $this->fromDate = '';
        $this->toDate = '';
        $this->resetPage();
    }

    public function render(): View
    {
        $query = SecurityEvent::query()
            ->with(['actor:id,name,role,campus', 'target:id,name,role,campus'])
            ->where(function (Builder $q) {
                $q->where('event_type', 'like', 'auth.%')
                  ->orWhere('event_type', 'like', 'account.%')
                  ->orWhere('event_type', 'like', 'two_factor.%');
            })
            ->where('event_type', 'not like', 'workspace.%')
            ->latest('occurred_at')
            ->latest('id');

        if ($this->fromDate !== '' && $this->toDate !== '') {
            $range = ClinicTime::utcDateRangeForClinicDates($this->fromDate, $this->toDate);
            $query->where('occurred_at', '>=', $range['start'])
                  ->where('occurred_at', '<', $range['end_exclusive']);
        } elseif ($this->fromDate !== '') {
            $range = ClinicTime::utcDateRangeForClinicDates($this->fromDate, $this->fromDate);
            $query->where('occurred_at', '>=', $range['start']);
        } elseif ($this->toDate !== '') {
            $range = ClinicTime::utcDateRangeForClinicDates($this->toDate, $this->toDate);
            $query->where('occurred_at', '<', $range['end_exclusive']);
        }

        if ($this->campusFilter !== '') {
            $campus = strtolower(trim($this->campusFilter));
            $query->where(function (Builder $q) use ($campus) {
                $q->whereHas('actor', fn (Builder $aq) => $aq->whereRaw('LOWER(COALESCE(campus, ?)) = ?', ['qc', $campus]))
                  ->orWhereHas('target', fn (Builder $tq) => $tq->whereRaw('LOWER(COALESCE(campus, ?)) = ?', ['qc', $campus]));
            });
        }

        if ($this->roleFilter !== '') {
            $role = strtolower(trim($this->roleFilter));
            $query->where(function (Builder $q) use ($role) {
                $q->whereHas('target', fn (Builder $tq) => $tq->whereRaw('LOWER(role) = ?', [$role]))
                  ->orWhere(function (Builder $sub) use ($role) {
                      $sub->whereNull('target_user_id')
                          ->whereHas('actor', fn (Builder $aq) => $aq->whereRaw('LOWER(role) = ?', [$role]));
                  });
            });
        }

        $appKey = (string) config('app.key');
        $usersByFingerprint = [];
        if ($appKey !== '') {
            foreach (User::query()->get(['id', 'name', 'email', 'role', 'campus']) as $u) {
                if (filled($u->email)) {
                    $fp = hash_hmac('sha256', mb_strtolower(trim($u->email)), $appKey);
                    $usersByFingerprint[$fp] = $u;
                }
            }
        }

        return view('livewire.super-admin.security-center', [
            'usersByFingerprint' => $usersByFingerprint,
            'events' => $query->paginate(15),
            'failedLoginsLast24Hours' => SecurityEvent::query()
                ->where('event_type', SecurityEvent::LOGIN_FAILED)
                ->where('occurred_at', '>=', now()->subDay())
                ->count(),
            'accountRoleChangesLast30Days' => SecurityEvent::query()
                ->where('event_type', SecurityEvent::ACCOUNT_ROLE_CHANGED)
                ->where('occurred_at', '>=', now()->subDays(30))
                ->count(),
            'twoFactorEnabledAccounts' => User::query()
                ->whereIn('role', [
                    User::ROLE_SUPER_ADMIN,
                    User::ROLE_ADMIN,
                    User::ROLE_CLINIC_STAFF,
                    User::ROLE_PHYSICIAN,
                    User::ROLE_DENTIST,
                    User::ROLE_STUDENT,
                ])
                ->whereNotNull('two_factor_secret')
                ->count(),
        ]);
    }
}
