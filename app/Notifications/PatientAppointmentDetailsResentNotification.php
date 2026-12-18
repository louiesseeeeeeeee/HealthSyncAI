<?php

namespace App\Notifications;

use App\Notifications\Concerns\UsesResendTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PatientAppointmentDetailsResentNotification extends Notification
{
    use Queueable;
    use UsesResendTemplate;

    public function __construct(
        public string $patientName,
        public string $appointmentCode,
        public string $appointmentDate,
        public string $appointmentTime,
        public string $appointmentStatus,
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
            ->subject("Your Clinic Appointment Details ({$this->appointmentCode}) - HealthSyncAI")
            ->greeting("Hello {$this->patientName},")
            ->line("Here are your latest clinic appointment details at {$this->campusName}:")
            ->line("Reference Code: {$this->appointmentCode}")
            ->line("Date & Time: {$this->appointmentDate} at {$this->appointmentTime}")
            ->line("Status: {$this->appointmentStatus}");

        if (filled($this->statusUrl)) {
            $mail->action("Open Patient Portal", $this->statusUrl);
        }

        return $mail->line("Please arrive at least 10 minutes before your scheduled time.");
    }

    public function resendTemplateName(): string
    {
        return "appointment_details_resent";
    }

    public function resendTemplateSubject(): string
    {
        return "Your Clinic Appointment Details - HealthSyncAI";
    }

    public function resendTemplateVariables(object $notifiable): array
    {
        return [
            "PATIENT_NAME" => $this->patientName,
            "APPOINTMENT_CODE" => $this->appointmentCode,
            "APPOINTMENT_DATE" => $this->appointmentDate,
            "APPOINTMENT_TIME" => $this->appointmentTime,
            "APPOINTMENT_STATUS" => $this->appointmentStatus,
            "CAMPUS_NAME" => $this->campusName,
            "STATUS_URL" => $this->statusUrl ?? "",
        ];
    }

    public function resendIdempotencyKey(object $notifiable): string
    {
        return $this->idempotencyKey;
    }
}