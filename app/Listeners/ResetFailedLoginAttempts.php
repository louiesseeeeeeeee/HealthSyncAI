<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\FailedLoginAttemptTracker;
use Illuminate\Auth\Events\Login;

class ResetFailedLoginAttempts
{
    public function __construct(private FailedLoginAttemptTracker $attempts) {}

    public function handle(Login $event): void
    {
        if ($event->guard === 'web'
            && $event->user instanceof User
            && ($event->user->isAdmin() || $event->user->isClinicStaff())) {
            $this->attempts->clear($event->user);
        }
    }
}
