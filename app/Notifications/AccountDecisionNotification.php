<?php

namespace App\Notifications;

use App\Notifications\Concerns\UsesResendTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountDecisionNotification extends Notification
{
    use Queueable;
    use UsesResendTemplate;

    public function __construct(
        public string $decision,
        public string $message,
        public string $role = 'Clinic Staff',
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', ...$this->resendMailChannels()];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $accepted = $this->decision === 'accepted';
        $mail = (new MailMessage)
            ->subject($accepted
                ? "Your HealthSyncAI {$notifiable->roleLabel()} application was accepted"
                : "Your HealthSyncAI {$notifiable->roleLabel()} application was not accepted")
            ->greeting('Hello '.$notifiable->name)
            ->line($this->message);

        if ($accepted) {
            $mail->action('Sign in to HealthSyncAI', route('login'));
        }

        return $mail->line('If you have questions, please contact the clinic administrator.');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'decision' => $this->decision,
            'message' => $this->message,
        ];
    }

    public function resendTemplateName(): string
    {
        $rolePrefix = $this->role === 'Student' ? 'student' : 'staff';

        return $rolePrefix.'_account_'.($this->decision === 'accepted' ? 'approved' : 'rejected');
    }

    public function resendTemplateSubject(): string
    {
        $roleName = strtolower($this->role);

        return $this->decision === 'accepted'
            ? "Your HealthSyncAI {$roleName} account was approved"
            : "Your HealthSyncAI {$roleName} application was rejected";
    }

    public function resendTemplateVariables(object $notifiable): array
    {
        if ($this->decision === 'accepted') {
            return [
                'LOGIN_URL' => route('login'),
                'USER_EMAIL' => $notifiable->email,
                'USER_ROLE' => $notifiable->roleLabel(),
                'NAME' => $notifiable->name,
            ];
        }

        return [
            'USER_EMAIL' => $notifiable->email,
            'NAME' => $notifiable->name,
        ];
    }

    public function resendIdempotencyKey(object $notifiable): string
    {
        return "staff-account-{$this->decision}-{$notifiable->getKey()}";
    }
}
