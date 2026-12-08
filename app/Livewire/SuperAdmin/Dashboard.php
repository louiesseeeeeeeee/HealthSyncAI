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

    private SystemMonitoringService $monitoring;

    public function boot(SystemMonitoringService $monitoring): void
    {
        $this->monitoring = $monitoring;
    }

    public function render(): View
    {
        return view('livewire.super-admin.dashboard', [
            'counts' => [
                'Administrators' => User::query()->where('role', User::ROLE_ADMIN)->count(),
                'Clinic staff' => User::query()->where('role', User::ROLE_CLINIC_STAFF)->count(),
                'Students' => User::query()->where('role', User::ROLE_STUDENT)->count(),
                'Pending applications' => User::query()
                    ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_CLINIC_STAFF, User::ROLE_STUDENT])
                    ->where('approval_status', User::APPROVAL_PENDING)
                    ->count(),
            ],
            'monitoring' => $this->monitoring->snapshot(),
        ]);
    }
}
