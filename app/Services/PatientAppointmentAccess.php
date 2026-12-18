<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\CheckIn;
use App\Models\Patient;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Resend\Exceptions\ErrorException;
use Resend\Exceptions\TransporterException;
use Resend\Exceptions\UnserializableResponse;

class PatientAppointmentAccess
{
    private const VERIFIED_MINUTES = 30;

    private const CODE_MINUTES = 10;

    public function __construct(private ResendEmailSender $emailSender) {}

    public function isVerified(string $subjectType, int $subjectId): bool
    {
        $verifiedUntil = session()->get($this->verifiedSessionKey($subjectType, $subjectId));

        if (! is_int($verifiedUntil) || $verifiedUntil <= now()->timestamp) {
            session()->forget($this->verifiedSessionKey($subjectType, $subjectId));

            return false;
        }

        return true;
    }

    public function sendCode(string $subjectType, int $subjectId): bool
    {
        $useLocalPreview = ! config('services.email_delivery.enabled');

        $rateLimitKey = $this->rateLimitKey('send', $subjectType, $subjectId);

        if (RateLimiter::tooManyAttempts($rateLimitKey, 3)) {
            return false;
        }

        RateLimiter::hit($rateLimitKey, 3600);

        $recipient = $this->recipient($subjectType, $subjectId);

        if (! is_string($recipient) || blank($recipient)) {
            if (! $useLocalPreview) {
                return false;
            }
            $recipient = 'local-preview@healthsync.local';
        }

        $code = (string) random_int(100000, 999999);
        $cacheKey = $this->codeCacheKey($subjectType, $subjectId);
        $hashedCode = Hash::make($code);

        try {
            Cache::lock($this->codeLockKey($subjectType, $subjectId), 10)
                ->block(1, fn () => Cache::put($cacheKey, $hashedCode, now()->addMinutes(self::CODE_MINUTES)));
        } catch (LockTimeoutException) {
            return false;
        }

        if ($useLocalPreview) {
            Log::info('Local patient verification code generated.', ['recipient' => $recipient, 'code' => $code]);
            session()->flash('local_verification_code', $code);
            return true;
        }

        try {
            $fromAddress = config('mail.from.address');
            $fromName = config('mail.from.name');

            $this->emailSender->send([
                'from' => "{$fromName} <{$fromAddress}>",
                'to' => [$recipient],
                'subject' => 'Your HealthSyncAI verification code',
                'text' => "Your verification code is {$code}. It expires in 10 minutes. If you did not request this, you can ignore this email.",
            ], 'patient-access-verification-'.Str::uuid());
        } catch (ErrorException|TransporterException|UnserializableResponse $exception) {
            try {
                Cache::lock($this->codeLockKey($subjectType, $subjectId), 10)
                    ->block(1, function () use ($cacheKey, $hashedCode): void {
                        if (Cache::get($cacheKey) === $hashedCode) {
                            Cache::forget($cacheKey);
                        }
                    });
            } catch (LockTimeoutException) {
                Log::warning('Could not clear an undelivered patient verification code.', [
                    'subject_type' => $subjectType,
                ]);
            }

            Log::warning('Patient identity verification email delivery failed.', [
                'subject_type' => $subjectType,
                'exception' => $exception::class,
            ]);

            return false;
        }

        return true;
    }

    public function verifyCode(string $subjectType, int $subjectId, string $code): bool
    {
        $rateLimitKey = $this->rateLimitKey('verify', $subjectType, $subjectId);

        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            return false;
        }

        RateLimiter::hit($rateLimitKey, 600);
        $cacheKey = $this->codeCacheKey($subjectType, $subjectId);

        try {
            return Cache::lock($this->codeLockKey($subjectType, $subjectId), 10)
                ->block(1, function () use ($cacheKey, $code, $rateLimitKey, $subjectType, $subjectId): bool {
                    $hashedCode = Cache::get($cacheKey);

                    if (! is_string($hashedCode) || ! Hash::check($code, $hashedCode)) {
                        return false;
                    }

                    Cache::forget($cacheKey);
                    RateLimiter::clear($rateLimitKey);
                    session()->put(
                        $this->verifiedSessionKey($subjectType, $subjectId),
                        now()->addMinutes(self::VERIFIED_MINUTES)->timestamp,
                    );

                    return true;
                });
        } catch (LockTimeoutException) {
            return false;
        }
    }

    public function verifiedRoute(string $subjectType, int $subjectId): string
    {
        $expiration = now()->addDays(30);

        return match ($subjectType) {
            'patient' => URL::temporarySignedRoute('check-ins.show', $expiration, ['patient' => $subjectId]),
            'check_in' => URL::temporarySignedRoute('patient-visits.status', $expiration, ['checkIn' => $subjectId], false),
            'appointment' => URL::temporarySignedRoute('patient-appointments.manage', $expiration, ['appointment' => $subjectId], false),
            default => abort(404),
        };
    }

    private function recipient(string $subjectType, int $subjectId): ?string
    {
        return match ($subjectType) {
            'patient' => Patient::withoutGlobalScopes()->findOrFail($subjectId)->email,
            'check_in' => $this->checkInRecipient($subjectId),
            'appointment' => $this->appointmentRecipient($subjectId),
            default => abort(404),
        };
    }

    private function checkInRecipient(int $checkInId): ?string
    {
        $checkIn = CheckIn::withoutGlobalScopes()->with('patient:id,email')->findOrFail($checkInId);

        return $checkIn->patient?->email ?: $checkIn->email;
    }

    private function appointmentRecipient(int $appointmentId): ?string
    {
        $appointment = Appointment::withoutGlobalScopes()
            ->with(['patient:id,email', 'checkIn:id,email'])
            ->findOrFail($appointmentId);

        return $appointment->patient?->email ?: $appointment->checkIn?->email;
    }

    private function verifiedSessionKey(string $subjectType, int $subjectId): string
    {
        return "patient-identity.verified.{$subjectType}.{$subjectId}";
    }

    private function codeCacheKey(string $subjectType, int $subjectId): string
    {
        return 'patient-identity.code.'.hash('sha256', implode('|', [
            $subjectType,
            $subjectId,
            session()->getId(),
        ]));
    }

    private function codeLockKey(string $subjectType, int $subjectId): string
    {
        return $this->codeCacheKey($subjectType, $subjectId).'.consume';
    }

    private function rateLimitKey(string $action, string $subjectType, int $subjectId): string
    {
        return 'patient-identity.'.$action.'.'.hash('sha256', implode('|', [
            $subjectType,
            $subjectId,
            request()->ip() ?? 'unknown',
        ]));
    }
}
