<?php

namespace App\Livewire\SuperAdmin;

use App\Livewire\Concerns\AuthorizesSuperAdmin;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class SecurityCenter extends Component
{
    use AuthorizesSuperAdmin;

    public function render(): View
    {
        return view('livewire.super-admin.security-center', [
            'events' => SecurityEvent::query()
                ->with(['actor:id,name,role', 'target:id,name,role'])
                ->latest('occurred_at')
                ->latest('id')
                ->limit(100)
                ->get(),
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
