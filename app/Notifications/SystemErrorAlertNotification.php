<?php

namespace App\Notifications;

use App\Notifications\Concerns\UsesResendTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SystemErrorAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use UsesResendTemplate;

    public function __construct(
        public string $incidentId,
        public string $exceptionType,
        public string $occurredAt,
        public string $environment,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->resendMailChannels();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('HealthSyncAI critical system error')
            ->greeting('System error alert')
            ->line("Incident {$this->incidentId} was reported.")
            ->line("Error type: {$this->exceptionType}.")
            ->line("Occurred: {$this->occurredAt} ({$this->environment}).")
            ->line('Review the application logs for the full diagnostic details.');
    }

    public function resendTemplateName(): string
    {
        return 'system_error_alert';
    }

    public function resendTemplateSubject(): string
    {
        return 'HealthSyncAI critical system error';
    }

    public function resendTemplateVariables(object $notifiable): array
    {
        return [
            'INCIDENT_ID' => $this->incidentId,
            'EXCEPTION_TYPE' => $this->exceptionType,
            'OCCURRED_AT' => $this->occurredAt,
            'ENVIRONMENT' => $this->environment,
        ];
    }

    public function resendIdempotencyKey(object $notifiable): string
    {
        return "system-error-{$this->incidentId}-{$notifiable->getKey()}";
    }
}
