<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class AppointmentDuplicateDetected extends Notification
{
    use Queueable;

    public function __construct(
        public string $patientName,
        public string $patientNumber,
        public string $scheduledAt,
        public string $newAppointmentCode,
        public string $existingAppointmentCode,
        public int $matchScore,
        public int $patientId,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'appointment_duplicate',
            'title' => 'AI appointment duplicate check',
            'message' => "Possible duplicate for {$this->patientName} ({$this->patientNumber}) at {$this->scheduledAt}. Existing appointment {$this->existingAppointmentCode}; new appointment {$this->newAppointmentCode}. Match score: {$this->matchScore}/100. Review the schedule.",
            'patient_id' => $this->patientId,
            'patient_number' => $this->patientNumber,
            'scheduled_at' => $this->scheduledAt,
            'existing_appointment_code' => $this->existingAppointmentCode,
            'new_appointment_code' => $this->newAppointmentCode,
            'match_score' => $this->matchScore,
        ];
    }
}
