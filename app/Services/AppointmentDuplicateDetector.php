<?php

namespace App\Services;

use App\Models\Appointment;
use Carbon\Carbon;

class AppointmentDuplicateDetector
{
    /**
     * @return array{appointment: Appointment, match_score: int}|null
     */
    public function findFor(
        int $patientId,
        Carbon $scheduledAt,
        string $appointmentType,
        ?int $ignoreAppointmentId = null,
    ): ?array {
        $appointment = Appointment::query()
            ->where('patient_id', $patientId)
            ->where('scheduled_at', $scheduledAt)
            ->whereIn('status', ['pending', 'scheduled', 'in_progress'])
            ->when($ignoreAppointmentId !== null, fn ($query) => $query->where('id', '!=', $ignoreAppointmentId))
            ->orderBy('id')
            ->first();

        if ($appointment === null) {
            return null;
        }

        $matchScore = 60 + 30;

        if ($appointment->appointment_type === $appointmentType) {
            $matchScore += 10;
        }

        return [
            'appointment' => $appointment,
            'match_score' => $matchScore,
        ];
    }
}
