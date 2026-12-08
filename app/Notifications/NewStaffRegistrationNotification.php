<?php

namespace App\Notifications;

use App\Notifications\Concerns\UsesResendTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewStaffRegistrationNotification extends Notification
{
    use Queueable;
    use UsesResendTemplate;

    public function __construct(
        public string $staffName,
        public string $staffEmail,
        public string $staffRole,
        public string $registeredAt,
        public int $staffUserId,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->resendMailChannels();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $applicationType = $this->staffRole === 'Student' ? 'student' : 'clinic staff';

        return (new MailMessage)
            ->subject("A new {$applicationType} application needs review")
            ->greeting('Hello '.$notifiable->name)
            ->line("{$this->staffName} ({$this->staffEmail}) submitted a {$applicationType} application.")
            ->line("Submitted: {$this->registeredAt}.")
            ->action('Review applications', route('super-admin.accounts'));
    }

    public function resendTemplateName(): string
    {
        return $this->staffRole === 'Student'
            ? 'new_student_registration'
            : 'new_staff_registration';
    }

    public function resendTemplateSubject(): string
    {
        return $this->staffRole === 'Student'
            ? 'A new student application needs review'
            : 'A new clinic staff application needs review';
    }

    public function resendTemplateVariables(object $notifiable): array
    {
        return [
            'ADMIN_DASHBOARD_URL' => route('super-admin.accounts'),
            'REQUESTED_ROLE' => $this->staffRole,
            'REGISTRATION_DATE' => $this->registeredAt,
            'APPLICANT_NAME' => $this->staffName,
            'APPLICANT_EMAIL' => $this->staffEmail,
        ];
    }

    public function resendIdempotencyKey(object $notifiable): string
    {
        return "new-staff-registration-{$this->staffUserId}-{$notifiable->getKey()}";
    }
}
