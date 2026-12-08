<?php

namespace App\Notifications;

use App\Notifications\Concerns\UsesResendTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PatientAppointmentConfirmedNotification extends Notification
{
    use Queueable;
    use UsesResendTemplate;

    public function __construct(
        public string $patientName,
        public string $scheduledAt,
        public string $appointmentDate,
        public string $appointmentTime,
        public ?string $statusUrl,
        public string $idempotencyKey,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->resendMailChannels();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Your HealthSyncAI appointment is confirmed')
            ->greeting('Hello '.$this->patientName)
            ->line('Your appointment request has been reviewed and confirmed.')
            ->line("Appointment time: {$this->scheduledAt}.");

        if (filled($this->statusUrl)) {
            $mail->action('View appointment details', $this->statusUrl);
        }

        return $mail->line('Please contact the clinic if you need to change your appointment.');
    }

    public function resendTemplateName(): string
    {
        return 'appointment_schedule_confirmed';
    }

    public function resendTemplateSubject(): string
    {
        return 'Your HealthSyncAI appointment is confirmed';
    }

    public function resendTemplateVariables(object $notifiable): array
    {
        return [
            'PATIENT_NAME' => $this->patientName,
            'APPOINTMENT_DATE' => $this->appointmentDate,
            'APPOINTMENT_TIME' => $this->appointmentTime,
            'STATUS_URL' => $this->statusUrl ?? '',
        ];
    }

    public function resendIdempotencyKey(object $notifiable): string
    {
        return $this->idempotencyKey;
    }
}
