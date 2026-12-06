<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PatientAppointmentDuplicateDetected extends Notification
{
    use Queueable;

    public function __construct(
        public int $newCheckInId,
        public string $patientName,
        public string $scheduledAt,
        public int $matchScore,
        public string $source,
        public ?string $existingAppointmentCode,
        public ?int $existingCheckInId,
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
        $matchedRecord = $this->source === 'appointment'
            ? "appointment {$this->existingAppointmentCode}"
            : "pending request #{$this->existingCheckInId}";

        return [
            'type' => 'patient_appointment_duplicate',
            'title' => 'AI appointment duplicate check',
            'message' => "Possible duplicate appointment request for {$this->patientName} at {$this->scheduledAt}. Matching record: {$matchedRecord}. Match score: {$this->matchScore}/100. Review pending patient requests.",
            'new_check_in_id' => $this->newCheckInId,
            'existing_appointment_code' => $this->existingAppointmentCode,
            'existing_check_in_id' => $this->existingCheckInId,
            'scheduled_at' => $this->scheduledAt,
            'match_score' => $this->matchScore,
        ];
    }
}
