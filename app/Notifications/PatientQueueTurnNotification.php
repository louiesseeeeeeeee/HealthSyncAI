<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PatientQueueTurnNotification extends Notification
{
    use Queueable;

    public function __construct(
        public int $queueNumber,
        public string $calledAt,
        public string $statusUrl,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your clinic queue turn is ready')
            ->greeting('It is your turn at the clinic')
            ->line("Queue #{$this->queueNumber} was called at {$this->calledAt}.")
            ->action('View visit status', $this->statusUrl)
            ->line('Please proceed to the clinic staff. Queue times are estimates for planning and are not medical advice.');
    }
}
