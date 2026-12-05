<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountDecisionNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $decision,
        public string $message,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $accepted = $this->decision === 'accepted';
        $mail = (new MailMessage)
            ->subject($accepted ? 'Your HealthSyncAI application was accepted' : 'Your HealthSyncAI application was not accepted')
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
}
