<?php

namespace App\Notifications;

use App\Notifications\Concerns\UsesResendTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PatientAppointmentReminderNotification extends Notification
{
    use Queueable;
    use UsesResendTemplate;

    public function __construct(
        public int $appointmentId,
        public string $patientName,
        public string $appointmentCode,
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
            ->subject('Reminder: your HealthSyncAI appointment is tomorrow')
            ->greeting('Hello '.$this->patientName)
            ->line("This is a reminder for appointment {$this->appointmentCode}.")
            ->line("Appointment time: {$this->scheduledAt}.");

        if (filled($this->statusUrl)) {
            $mail->action('View appointment status', $this->statusUrl);
        }

        return $mail->line('Please contact the clinic if you need to change your appointment.');
    }

    public function resendTemplateName(): string
    {
        return 'appointment_reminder';
    }

    public function resendTemplateSubject(): string
    {
        return 'Reminder: your HealthSyncAI appointment is tomorrow';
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
