<?php

namespace App\Listeners;

use App\Models\User;
use App\Notifications\SystemErrorAlertNotification;
use App\Support\ClinicTime;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class SendCriticalSystemErrorAlerts
{
    public function __invoke(Throwable $exception): void
    {
        if (! app()->environment('production')
            || ! config('services.resend.system_error_alerts_enabled')
            || blank(config('services.resend.key'))
            || blank(config('services.resend.templates.system_error_alert'))
            || $this->isExpected($exception)) {
            return;
        }

        RateLimiter::attempt('critical-system-error-alerts', 5, function () use ($exception): void {
            $administrators = User::query()
                ->where('role', User::ROLE_ADMIN)
                ->where('approval_status', User::APPROVAL_APPROVED)
                ->where('is_active', true)
                ->get();

            if ($administrators->isEmpty()) {
                return;
            }

            Notification::send($administrators, new SystemErrorAlertNotification(
                incidentId: Str::uuid()->toString(),
                exceptionType: $exception::class,
                occurredAt: ClinicTime::formatSystemTimestamp(now(), 'Y-m-d H:i:s T'),
                environment: app()->environment(),
            ));
        }, 600);
    }

    private function isExpected(Throwable $exception): bool
    {
        return $exception instanceof ValidationException
            || $exception instanceof AuthenticationException
            || $exception instanceof AuthorizationException
            || $exception instanceof ModelNotFoundException
            || $exception instanceof ConnectionException
            || $exception instanceof RequestException
            || ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() < 500)
            || $exception instanceof TokenMismatchException;
    }
}
