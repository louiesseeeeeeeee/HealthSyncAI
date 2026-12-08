<?php

namespace App\Listeners;

use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\SecurityEventRecorder;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;

class RecordAuthenticationEvents
{
    public function __construct(private SecurityEventRecorder $events) {}

    public function loginSucceeded(Login $event): void
    {
        $this->events->record(
            SecurityEvent::LOGIN_SUCCEEDED,
            actor: $event->user instanceof User ? $event->user : null,
        );
    }

    public function loginFailed(Failed $event): void
    {
        $identifier = $event->credentials['email'] ?? null;

        $this->events->record(
            SecurityEvent::LOGIN_FAILED,
            actor: $event->user instanceof User ? $event->user : null,
            subject: is_string($identifier) ? $identifier : null,
        );
    }

    public function loggedOut(Logout $event): void
    {
        $this->events->record(
            SecurityEvent::LOGGED_OUT,
            actor: $event->user instanceof User ? $event->user : null,
        );
    }

    public function passwordReset(PasswordReset $event): void
    {
        $this->events->record(
            SecurityEvent::PASSWORD_RESET,
            actor: $event->user instanceof User ? $event->user : null,
        );
    }

    public function emailVerified(Verified $event): void
    {
        $user = $event->user instanceof User ? $event->user : null;

        $this->events->record(
            SecurityEvent::EMAIL_VERIFIED,
            actor: $user,
            target: $user,
        );
    }
}
