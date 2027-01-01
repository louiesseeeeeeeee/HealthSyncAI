<?php

namespace App\Notifications;

use App\Notifications\Concerns\UsesResendTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PatientAppointmentSlotSecuredNotification extends Notification
{
    use Queueable;
    use UsesResendTemplate;

    public function __construct(
        public string $patientName,
        public string $scheduledAt,
        public string $appointmentDate,
        public string $appointmentTime,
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
            ->subject('Your requested appointment time is being held')
            ->greeting('Hello '.$this->patientName)
            ->line('Your requested appointment time is secured while clinic staff review your request.')
            ->line("Requested appointment: {$this->scheduledAt}.")
            ->line('This is not yet a confirmed appointment or queue registration.')
            ->action('View request status', $this->statusUrl);
    }

    public function resendTemplateName(): string
    {
        return 'appointment_slot_secured';
    }

    public function resendTemplateSubject(): string
    {
        return 'Your requested appointment time is being held';
    }

    public function resendTemplateVariables(object $notifiable): array
    {
        return [
            'PATIENT_NAME' => $this->patientName,
            'APPOINTMENT_DATE' => $this->appointmentDate,
            'APPOINTMENT_TIME' => $this->appointmentTime,
            'STATUS_URL' => $this->statusUrl,
            'LIVE_QUEUE_URL' => $this->statusUrl,
            'LIVE_QUEUE_URL' => $this->statusUrl,
        ];
    }

    public function resendIdempotencyKey(object $notifiable): string
    {
        return $this->idempotencyKey;
    }
}
