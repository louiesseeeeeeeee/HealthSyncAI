<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\AppointmentRescheduleHistory;
use App\Support\ClinicTime;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class AppointmentRescheduler
{
    public function __construct(private AppointmentAvailability $availability) {}

    public function reschedule(
        Appointment $appointment,
        string $expectedScheduledAt,
        Carbon|string $newScheduledAt,
        string $initiatedBy,
        ?int $userId = null,
    ): ?Appointment {
        $newScheduledAt = ClinicTime::parseAppointment($newScheduledAt);
        $expectedScheduledAt = ClinicTime::parseAppointment($expectedScheduledAt);

        if ($expectedScheduledAt->equalTo($newScheduledAt)) {
            throw ValidationException::withMessages([
                'rescheduleTime' => 'Choose a different appointment time.',
            ]);
        }

        if (! in_array($initiatedBy, ['patient', 'clinic_staff'], true)) {
            throw new InvalidArgumentException('The appointment reschedule source is invalid.');
        }

        $expectedPhysicianUserId = $appointment->physician_user_id === null
            ? null
            : (int) $appointment->physician_user_id;
        $expectedClinicProviderId = $appointment->clinic_provider_id === null
            ? null
            : (int) $appointment->clinic_provider_id;

        return $this->availability->reserveIfAvailable(
            $newScheduledAt,
            function () use (
                $appointment,
                $expectedScheduledAt,
                $newScheduledAt,
                $initiatedBy,
                $userId,
                $expectedPhysicianUserId,
                $expectedClinicProviderId,
            ): Appointment {
                $lockedAppointment = Appointment::query()
                    ->lockForUpdate()
                    ->findOrFail($appointment->id);

                if ($lockedAppointment->status !== 'scheduled'
                    || ! $lockedAppointment->scheduled_at->equalTo($expectedScheduledAt)
                    || ($lockedAppointment->physician_user_id === null ? null : (int) $lockedAppointment->physician_user_id)
                        !== $expectedPhysicianUserId
                    || ($lockedAppointment->clinic_provider_id === null ? null : (int) $lockedAppointment->clinic_provider_id)
                        !== $expectedClinicProviderId) {
                    throw ValidationException::withMessages([
                        'rescheduleTime' => 'This appointment has changed. Refresh the page before rescheduling.',
                    ]);
                }

                AppointmentRescheduleHistory::query()->create([
                    'appointment_id' => $lockedAppointment->id,
                    'previous_scheduled_at' => ClinicTime::formatAppointment($lockedAppointment->scheduled_at, 'Y-m-d H:i:s'),
                    'new_scheduled_at' => ClinicTime::formatAppointment($newScheduledAt, 'Y-m-d H:i:s'),
                    'rescheduled_by_user_id' => $userId,
                    'initiated_by' => $initiatedBy,
                ]);

                $lockedAppointment->forceFill([
                    'scheduled_at' => ClinicTime::formatAppointment($newScheduledAt, 'Y-m-d H:i:s'),
                    'reminder_sent_at' => null,
                ])->save();

                $lockedAppointment->refresh()->load(['patient', 'checkIn']);

                return $lockedAppointment;
            },
            $appointment->id,
            clinicProviderId: $expectedClinicProviderId,
        );
    }
}
