<?php

namespace App\Livewire\SuperAdmin;

use App\Livewire\Concerns\AuthorizesSuperAdmin;
use App\Services\SystemMonitoringService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class SystemMonitoring extends Component
{
    use AuthorizesSuperAdmin;

    private SystemMonitoringService $monitoring;

    public function boot(SystemMonitoringService $monitoring): void
    {
        $this->monitoring = $monitoring;
    }

    public function render(): View
    {
        return view('livewire.super-admin.system-monitoring', [
            'metrics' => $this->monitoring->snapshot(),
        ]);
    }
}
