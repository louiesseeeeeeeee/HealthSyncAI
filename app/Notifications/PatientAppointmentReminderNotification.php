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
        public string $reminderType = 'day_before',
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
            $mail->action($this->reminderType === 'two_hours_before' ? 'View Appointment Status & Live Queue' : 'View Appointment Status', $this->statusUrl);
        }

        return $mail->line('Clinic Safety Reminder: Please wear a face mask whenever entering the clinic or attending your appointment.');
    }

    public function resendTemplateName(): string
    {
        return $this->reminderType === 'two_hours_before' ? '186e0d75-abe7-49bd-b323-8a2cb0d97353' : '25c229b6-4f61-46c8-a5e7-856900feb476';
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
            'LIVE_QUEUE_URL' => $this->statusUrl ?? '',
        ];
    }

    public function resendIdempotencyKey(object $notifiable): string
    {
        return $this->idempotencyKey;
    }
}
