<?php

namespace App\Notifications;

use App\Notifications\Concerns\UsesResendTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PatientQueueRegisteredNotification extends Notification
{
    use Queueable;
    use UsesResendTemplate;

    public function __construct(
        public string $patientName,
        public int $queueNumber,
        public int $peopleAhead,
        public int $estimatedWaitMinutes,
        public string $estimatedAt,
        public string $statusUrl,
        public string $idempotencyKey,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->resendMailChannels();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('You are registered in the clinic queue')
            ->greeting('Hello '.$this->patientName)
            ->line("You are registered in queue #{$this->queueNumber}.")
            ->line($this->peopleAhead === 0
                ? 'There is currently no one ahead of you in the queue.'
                : "There are currently {$this->peopleAhead} ".($this->peopleAhead === 1 ? 'person' : 'people').' ahead of you.')
            ->line("The current estimated wait is about {$this->estimatedWaitMinutes} minutes, with an estimated time of {$this->estimatedAt}.")
            ->action('View live queue status', $this->statusUrl)
            ->line('Your live status page refreshes while you wait. Estimates are planning guidance and may change with clinic workload.');
    }

    public function resendTemplateName(): string
    {
        return 'queue_registration_confirmed';
    }

    public function resendTemplateSubject(): string
    {
        return 'You are registered in the clinic queue';
    }

    public function resendTemplateVariables(object $notifiable): array
    {
        return [
            'PATIENT_NAME' => $this->patientName,
            'QUEUE_NUMBER' => (string) $this->queueNumber,
            'PEOPLE_AHEAD' => (string) $this->peopleAhead,
            'ESTIMATED_WAIT' => $this->estimatedWaitMinutes === 1
                ? '1 minute'
                : "{$this->estimatedWaitMinutes} minutes",
        ];
    }

    public function resendIdempotencyKey(object $notifiable): string
    {
        return $this->idempotencyKey;
    }
}
