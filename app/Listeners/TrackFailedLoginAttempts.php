<?php

namespace App\Listeners;

use App\Models\User;
use App\Notifications\FailedLoginAttemptAlertNotification;
use App\Services\FailedLoginAttemptTracker;
use App\Support\ClinicTime;
use Illuminate\Auth\Events\Failed;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class TrackFailedLoginAttempts
{
    private const ALERT_THRESHOLD = 3;

    public function __construct(private FailedLoginAttemptTracker $attempts) {}

    public function handle(Failed $event): void
    {
        if ($event->guard !== 'web'
            || ! $event->user instanceof User
            || (! $event->user->isAdmin() && ! $event->user->isClinicStaff())) {
            return;
        }

        if ($this->attempts->record($event->user) !== self::ALERT_THRESHOLD) {
            return;
        }

        $location = request()->attributes->get('geo_location');
        $administrators = User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('approval_status', User::APPROVAL_APPROVED)
            ->where('is_active', true)
            ->get();

        if ($administrators->isEmpty()) {
            return;
        }

        Notification::send($administrators, new FailedLoginAttemptAlertNotification(
            accountEmail: $event->user->email,
            accountRole: $event->user->roleLabel(),
            city: $this->locationValue($location, 'city'),
            country: $this->locationValue($location, 'country'),
            eventDateTime: ClinicTime::formatSystemTimestamp(now(), 'F j, Y g:i A T'),
            failedAttempts: (string) self::ALERT_THRESHOLD,
            idempotencyKey: "failed-login-alert-{$event->user->id}-".Str::uuid(),
        ));
    }

    private function locationValue(mixed $location, string $key): string
    {
        if (! is_array($location) || ! is_string($location[$key] ?? null)) {
            return 'Unavailable';
        }

        $value = trim($location[$key]);

        return $value !== '' ? $value : 'Unavailable';
    }
}
