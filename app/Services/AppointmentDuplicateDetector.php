<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\CheckIn;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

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

    /**
     * @return array{
     *     source: 'appointment'|'patient_request',
     *     match_score: int,
     *     appointment_code: ?string,
     *     check_in_id: ?int
     * }|null
     */
    public function findForPatientRequest(
        string $firstName,
        ?string $middleName,
        string $lastName,
        ?string $dateOfBirth,
        ?int $patientId,
        ?string $patientNumber,
        Carbon $scheduledAt,
    ): ?array {
        if ($patientId !== null) {
            $appointmentMatch = $this->findFor($patientId, $scheduledAt, 'General Medical');

            if ($appointmentMatch !== null) {
                return [
                    'source' => 'appointment',
                    'match_score' => $appointmentMatch['match_score'],
                    'appointment_code' => $appointmentMatch['appointment']->appointment_code,
                    'check_in_id' => null,
                ];
            }
        }

        $normalizedPatientNumber = filled($patientNumber) ? strtoupper(trim($patientNumber)) : null;
        $normalizedDateOfBirth = filled($dateOfBirth) ? Carbon::parse($dateOfBirth)->toDateString() : null;

        if ($patientId === null && $normalizedPatientNumber === null && $normalizedDateOfBirth === null) {
            return null;
        }

        $matchingCheckIns = CheckIn::query()
            ->where('visit_type', 'online_appointment')
            ->where('status', 'pending')
            ->where('requested_at', $scheduledAt)
            ->where(function (Builder $query) use (
                $firstName,
                $lastName,
                $normalizedDateOfBirth,
                $normalizedPatientNumber,
                $patientId,
            ): void {
                $hasMatchCondition = false;

                if ($patientId !== null) {
                    $query->where('patient_id', $patientId)
                        ->orWhere('possible_match_patient_id', $patientId);
                    $hasMatchCondition = true;
                }

                if ($normalizedPatientNumber !== null) {
                    if ($hasMatchCondition) {
                        $query->orWhere('existing_patient_number', $normalizedPatientNumber);
                    } else {
                        $query->where('existing_patient_number', $normalizedPatientNumber);
                    }

                    $hasMatchCondition = true;
                }

                if ($normalizedDateOfBirth !== null) {
                    $identityCondition = function (Builder $identityQuery) use (
                        $firstName,
                        $lastName,
                        $normalizedDateOfBirth,
                    ): void {
                        $identityQuery
                            ->whereDate('date_of_birth', $normalizedDateOfBirth)
                            ->whereRaw('LOWER(TRIM(first_name)) = ?', [mb_strtolower(trim($firstName))])
                            ->whereRaw('LOWER(TRIM(last_name)) = ?', [mb_strtolower(trim($lastName))]);
                    };

                    if ($hasMatchCondition) {
                        $query->orWhere($identityCondition);
                    } else {
                        $query->where($identityCondition);
                    }

                    $hasMatchCondition = true;
                }

                if (! $hasMatchCondition) {
                    $query->whereRaw('1 = 0');
                }
            })
            ->orderBy('id')
            ->get();

        foreach ($matchingCheckIns as $checkIn) {
            $samePatientRecord = $patientId !== null
                && ($checkIn->patient_id === $patientId || $checkIn->possible_match_patient_id === $patientId);
            $samePatientNumber = $normalizedPatientNumber !== null
                && $checkIn->existing_patient_number === $normalizedPatientNumber;

            return [
                'source' => 'patient_request',
                'match_score' => $samePatientRecord || $samePatientNumber
                    ? 100
                    : $this->identityMatchScore($checkIn, $middleName),
                'appointment_code' => null,
                'check_in_id' => $checkIn->id,
            ];
        }

        return null;
    }

    private function identityMatchScore(CheckIn $checkIn, ?string $middleName): int
    {
        $middleNamesMatch = mb_strtolower(trim((string) $checkIn->middle_name))
            === mb_strtolower(trim((string) $middleName));

        return $middleNamesMatch ? 100 : 90;
    }
}
