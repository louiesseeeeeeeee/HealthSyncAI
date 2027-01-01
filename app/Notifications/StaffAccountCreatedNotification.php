<?php

namespace App\Notifications;

use App\Notifications\Concerns\UsesResendTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StaffAccountCreatedNotification extends Notification
{
    use Queueable;
    use UsesResendTemplate;

    public function __construct(
        public string $temporaryPassword,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', ...$this->resendMailChannels()];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Welcome to HealthSyncAI — Your Staff Account Is Ready')
            ->greeting('Hello ' . $notifiable->name . '!')
            ->line('Your HealthSyncAI account has been created by the administrator.')
            ->line('Role: ' . $notifiable->roleLabel())
            ->line('Temporary Password: ' . $this->temporaryPassword)
            ->action('Log In to HealthSyncAI', route('login'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'role' => $notifiable->roleLabel(),
            'message' => 'Your HealthSyncAI account has been created.',
        ];
    }

    public function resendTemplateName(): string
    {
        return 'staff_account_created';
    }

    public function resendTemplateSubject(): string
    {
        return 'Welcome to HealthSyncAI — Your Account Details';
    }

    public function resendTemplateVariables(object $notifiable): array
    {
        $campus = strtoupper(trim((string) ($notifiable->campus ?? 'QC')));
        $clinicName = match ($campus) {
            'ANTIPOLO' => 'WCC Antipolo School Clinic',
            'ALL' => 'WCC Quezon City & Antipolo School Clinics',
            default => 'WCC Quezon City School Clinic',
        };

        return [
            'STAFF_NAME' => (string) $notifiable->name,
            'STAFF_EMAIL' => (string) $notifiable->email,
            'STAFF_ROLE' => (string) $notifiable->roleLabel(),
            'CLINIC_NAME' => $clinicName,
            'TEMPORARY_PASSWORD' => $this->temporaryPassword,
            'LOGIN_URL' => route('login'),
        ];
    }

    public function resendIdempotencyKey(object $notifiable): string
    {
        return 'staff-account-created-' . $notifiable->getKey();
    }
}
