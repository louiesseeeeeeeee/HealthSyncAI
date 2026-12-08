<?php

namespace App\Notifications;

use App\Notifications\Concerns\UsesResendTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PatientQueueTurnNotification extends Notification
{
    use Queueable;
    use UsesResendTemplate;

    public function __construct(
        public string $patientName,
        public int $queueNumber,
        public string $calledAt,
        public string $statusUrl,
        public string $idempotencyKey,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->resendMailChannels();
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your clinic queue turn is ready')
            ->greeting('Hello '.$this->patientName.', it is your turn at the clinic')
            ->line("Queue #{$this->queueNumber} was called at {$this->calledAt}.")
            ->action('View visit status', $this->statusUrl)
            ->line('Please proceed to the clinic staff. Queue times are estimates for planning and are not medical advice.');
    }

    public function resendTemplateName(): string
    {
        return 'queue_notification_call';
    }

    public function resendTemplateSubject(): string
    {
        return 'Your clinic queue turn is ready';
    }

    public function resendTemplateVariables(object $notifiable): array
    {
        return [
            'PATIENT_NAME' => $this->patientName,
            'QUEUE_NUMBER' => (string) $this->queueNumber,
            'CALLED_AT' => $this->calledAt,
            'STATUS_URL' => $this->statusUrl,
        ];
    }

    public function resendIdempotencyKey(object $notifiable): string
    {
        return $this->idempotencyKey;
    }
}
