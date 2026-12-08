<?php

namespace App\Notifications;

use App\Notifications\Concerns\UsesResendTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StaffPasswordResetNotification extends Notification
{
    use Queueable;
    use UsesResendTemplate;

    public function __construct(
        public string $token,
        public string $resetUrl,
        public string $idempotencyKey,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->resendMailChannels();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Reset your HealthSyncAI password')
            ->greeting('Hello '.$notifiable->name)
            ->line('We received a request to reset the password for your staff account.')
            ->action('Reset password', $this->resetUrl)
            ->line('If you did not request a password reset, no further action is required.');
    }

    public function resendTemplateName(): string
    {
        return 'password_reset';
    }

    public function resendTemplateSubject(): string
    {
        return 'Reset your HealthSyncAI password';
    }

    public function resendTemplateVariables(object $notifiable): array
    {
        return [
            'USER_NAME' => $notifiable->name,
            'RESET_URL' => $this->resetUrl,
        ];
    }

    public function resendIdempotencyKey(object $notifiable): string
    {
        return $this->idempotencyKey;
    }
}
