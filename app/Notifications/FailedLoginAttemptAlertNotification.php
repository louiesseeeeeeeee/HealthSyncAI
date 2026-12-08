<?php

namespace App\Notifications;

use App\Notifications\Concerns\UsesResendTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class FailedLoginAttemptAlertNotification extends Notification
{
    use Queueable;
    use UsesResendTemplate;

    public function __construct(
        public string $accountEmail,
        public string $accountRole,
        public string $city,
        public string $country,
        public string $eventDateTime,
        public string $failedAttempts,
        public string $idempotencyKey,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->resendMailChannels();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('HealthSyncAI failed login attempt alert')
            ->greeting('Failed login attempt alert')
            ->line("Account: {$this->accountEmail} ({$this->accountRole}).")
            ->line("Failed attempts: {$this->failedAttempts}.")
            ->line("Occurred: {$this->eventDateTime}.")
            ->line("Location: {$this->city}, {$this->country}.");
    }

    public function resendTemplateName(): string
    {
        return 'failed_login_attempt_alert';
    }

    public function resendTemplateSubject(): string
    {
        return 'HealthSyncAI failed login attempt alert';
    }

    public function resendTemplateVariables(object $notifiable): array
    {
        return [
            'ACCOUNT_EMAIL' => $this->accountEmail,
            'ACCOUNT_ROLE' => $this->accountRole,
            'CITY' => $this->city,
            'COUNTRY' => $this->country,
            'EVENT_DATETIME' => $this->eventDateTime,
            'FAILED_ATTEMPTS' => (string) $this->failedAttempts,
        ];
    }

    public function resendIdempotencyKey(object $notifiable): string
    {
        return $this->idempotencyKey;
    }
}
