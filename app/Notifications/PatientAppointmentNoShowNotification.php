<?php

namespace App\Notifications;

use App\Notifications\Concerns\UsesResendTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PatientAppointmentNoShowNotification extends Notification
{
    use Queueable;
    use UsesResendTemplate;

    public function __construct(
        public string $patientName,
        public string $appointmentCode,
        public string $appointmentDate,
        public string $appointmentTime,
        public string $campusName,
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
            ->subject("Missed Appointment Notice ({$this->appointmentCode}) - HealthSyncAI")
            ->greeting("Hello {$this->patientName},")
            ->line("We noticed you were unable to check in at the clinic for your scheduled appointment ({$this->appointmentCode}) at {$this->campusName}.")
            ->line("Scheduled Date & Time: {$this->appointmentDate} at {$this->appointmentTime}");

        if (filled($this->statusUrl)) {
            $mail->action("Book a New Appointment", $this->statusUrl);
        }

        return $mail->line("If you still need medical or dental assistance, please submit a new check-in or appointment request.");
    }

    public function resendTemplateName(): string
    {
        return "appointment_no_show";
    }

    public function resendTemplateSubject(): string
    {
        return "Missed Appointment Notice - HealthSyncAI";
    }

    public function resendTemplateVariables(object $notifiable): array
    {
        return [
            "PATIENT_NAME" => $this->patientName,
            "APPOINTMENT_CODE" => $this->appointmentCode,
            "APPOINTMENT_DATE" => $this->appointmentDate,
            "APPOINTMENT_TIME" => $this->appointmentTime,
            "CAMPUS_NAME" => $this->campusName,
            "STATUS_URL" => $this->statusUrl ?? "",
        ];
    }

    public function resendIdempotencyKey(object $notifiable): string
    {
        return $this->idempotencyKey;
    }
}