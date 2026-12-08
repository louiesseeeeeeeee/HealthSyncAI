<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class AppointmentRescheduledNotification extends Notification
{
    use Queueable;

    public function __construct(
        public int $appointmentId,
        public int $patientId,
        public string $patientName,
        public string $previousScheduledAt,
        public string $newScheduledAt,
        public string $initiatedBy,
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
        $actor = $this->initiatedBy === 'patient' ? 'the patient' : 'clinic staff';

        return [
            'type' => 'appointment_rescheduled',
            'title' => 'Appointment rescheduled',
            'message' => "{$this->patientName}'s appointment was rescheduled by {$actor} from {$this->previousScheduledAt} to {$this->newScheduledAt}.",
            'appointment_id' => $this->appointmentId,
            'patient_id' => $this->patientId,
            'previous_scheduled_at' => $this->previousScheduledAt,
            'new_scheduled_at' => $this->newScheduledAt,
            'initiated_by' => $this->initiatedBy,
        ];
    }
}
