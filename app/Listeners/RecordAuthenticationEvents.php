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

    private function resolveRequestLocation(): array
    {
        $ip = trim((string) request()->ip());
        if ($ip === '' || in_array($ip, ['127.0.0.1', '::1', 'localhost'], true)) {
            return [
                'ip_address' => $ip !== '' ? $ip : '127.0.0.1',
                'location' => 'Localhost · Metro Manila, PH (' . ($ip !== '' ? $ip : '127.0.0.1') . ')',
            ];
        }

        $locationLabel = \Illuminate\Support\Facades\Cache::remember('geo_ip_' . md5($ip), now()->addHours(12), function () use ($ip) {
            try {
                $res = \Illuminate\Support\Facades\Http::timeout(2)->get("http://ip-api.com{$ip}?fields=status,city,regionName,country");
                if ($res->ok() && $res->json('status') === 'success') {
                    $parts = array_filter([
                        $res->json('city'),
                        $res->json('regionName'),
                        $res->json('country'),
                    ]);
                    if (! empty($parts)) {
                        return implode(', ', $parts) . " ({$ip})";
                    }
                }
            } catch (\Throwable $e) {}
            return "IP Address: {$ip}";
        });

        return [
            'ip_address' => $ip,
            'location' => $locationLabel,
        ];
    }

    public function loginSucceeded(Login $event): void
    {
        $this->events->record(
            SecurityEvent::LOGIN_SUCCEEDED,
            actor: $event->user instanceof User ? $event->user : null,
            metadata: $this->resolveRequestLocation(),
        );
    }

    public function loginFailed(Failed $event): void
    {
        $identifier = is_string($event->credentials['email'] ?? null) ? trim($event->credentials['email']) : null;
        $plainPassword = is_string($event->credentials['password'] ?? null) ? $event->credentials['password'] : null;
        $matchedUser = $event->user instanceof User
            ? $event->user
            : ($identifier ? User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($identifier)])->first() : null);

        // Do not record a failed sign-in security event if the user entered the correct password
        // and was only blocked because they selected the wrong campus workspace on the login modal.
        if ($matchedUser && $plainPassword !== null && \Illuminate\Support\Facades\Hash::check($plainPassword, $matchedUser->password)) {
            return;
        }

        $this->events->record(
            SecurityEvent::LOGIN_FAILED,
            target: $matchedUser,
            subject: $identifier,
            metadata: $this->resolveRequestLocation(),
        );
    }

    public function loggedOut(Logout $event): void
    {
        $this->events->record(
            SecurityEvent::LOGGED_OUT,
            actor: $event->user instanceof User ? $event->user : null,
            metadata: $this->resolveRequestLocation(),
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
