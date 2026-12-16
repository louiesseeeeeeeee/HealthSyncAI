<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountProfileChangeDecisionNotification extends Notification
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
        $approved = $this->decision === 'approved';

        return (new MailMessage)
            ->subject($approved
                ? 'Your HealthSyncAI profile change request was approved'
                : 'Your HealthSyncAI profile change request was rejected')
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line($this->message)
            ->action('View Your Profile', route('profile.show'))
            ->line('If you have questions, please contact the clinic administrator.');
    }

    public function toArray(object $notifiable): array
    {
        $approved = $this->decision === 'approved';

        return [
            'title' => $approved ? 'Profile Change Request Approved' : 'Profile Change Request Rejected',
            'decision' => $this->decision,
            'message' => $this->message,
            'url' => route('profile.show'),
        ];
    }
}
