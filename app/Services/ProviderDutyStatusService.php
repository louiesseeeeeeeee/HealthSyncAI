<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\ClinicProvider;
use App\Models\ProviderDutyConflict;
use App\Models\ProviderDutyStatusEvent;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Support\ClinicTime;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProviderDutyStatusService
{
    public function __construct(private SecurityEventRecorder $events) {}

    public function setStatus(
        ClinicProvider $clinicProvider,
        User $actor,
        string $newStatus,
        string $source,
        ?string $reason = null,
    ): ?ProviderDutyStatusEvent {
        if (! in_array($newStatus, ClinicProvider::DUTY_STATUSES, true)) {
            throw ValidationException::withMessages([
                'dutyStatus' => 'Choose a valid provider duty status.',
            ]);
        }

        if (! in_array($source, [
            ProviderDutyStatusEvent::SOURCE_PROVIDER,
            ProviderDutyStatusEvent::SOURCE_STAFF_OVERRIDE,
            ProviderDutyStatusEvent::SOURCE_EXPLICIT_LOGOUT,
        ], true)) {
            throw ValidationException::withMessages([
                'dutyStatus' => 'The duty-status change source is invalid.',
            ]);
        }

        if ($source === ProviderDutyStatusEvent::SOURCE_STAFF_OVERRIDE
            && (! in_array($newStatus, [ClinicProvider::DUTY_ON_DUTY, ClinicProvider::DUTY_UNAVAILABLE], true)
                || blank($reason))) {
            throw ValidationException::withMessages([
                'dutyOverrideReason' => 'Staff overrides require an availability status and reason.',
            ]);
        }

        if ($source === ProviderDutyStatusEvent::SOURCE_PROVIDER
            && $newStatus === ClinicProvider::DUTY_LOGGED_OUT) {
            throw ValidationException::withMessages([
                'dutyStatus' => 'Use Sign out to set your status to Logged Out.',
            ]);
        }

        if ($source === ProviderDutyStatusEvent::SOURCE_EXPLICIT_LOGOUT
            && $newStatus !== ClinicProvider::DUTY_LOGGED_OUT) {
            throw ValidationException::withMessages([
                'dutyStatus' => 'Explicit logout must use the Logged Out status.',
            ]);
        }

        return DB::transaction(function () use ($clinicProvider, $actor, $newStatus, $source, $reason): ?ProviderDutyStatusEvent {
            $lockedProvider = ClinicProvider::query()
                ->lockForUpdate()
                ->findOrFail($clinicProvider->id);

            if ($lockedProvider->duty_status === $newStatus) {
                return null;
            }

            $previousStatus = $lockedProvider->duty_status;
            $changedAt = ClinicTime::now();
            $lockedProvider->forceFill([
                'duty_status' => $newStatus,
                'duty_status_changed_at' => $changedAt,
            ])->save();

            $event = ProviderDutyStatusEvent::query()->create([
                'clinic_provider_id' => $lockedProvider->id,
                'actor_user_id' => $actor->id,
                'previous_status' => $previousStatus,
                'new_status' => $newStatus,
                'source' => $source,
                'reason' => filled($reason) ? trim($reason) : null,
                'conflicting_appointments_count' => 0,
            ]);

            if ($newStatus !== ClinicProvider::DUTY_ON_DUTY) {
                $appointments = $this->futureAppointments($lockedProvider);

                foreach ($appointments as $appointment) {
                    $conflict = ProviderDutyConflict::query()
                        ->firstOrNew(['appointment_id' => $appointment->id]);
                    $conflict->fill([
                        'clinic_provider_id' => $lockedProvider->id,
                        'provider_duty_status_event_id' => $event->id,
                        'flagged_at' => $changedAt,
                        'reviewed_at' => null,
                        'reviewed_by_user_id' => null,
                    ]);
                    $conflict->save();
                }

                $event->forceFill([
                    'conflicting_appointments_count' => $appointments->count(),
                ])->save();
            }

            if ($source === ProviderDutyStatusEvent::SOURCE_STAFF_OVERRIDE) {
                $this->events->record(
                    SecurityEvent::PROVIDER_DUTY_OVERRIDDEN,
                    actor: $actor,
                    target: $lockedProvider->user,
                    subject: (string) $lockedProvider->id,
                    metadata: [
                        'provider_id' => $lockedProvider->id,
                        'previous_status' => $previousStatus,
                        'new_status' => $newStatus,
                        'conflicts_count' => $event->conflicting_appointments_count,
                    ],
                );
            }

            return $event->fresh();
        }, 5);
    }

    public function markExplicitlyLoggedOut(User $user): void
    {
        $clinicProvider = ClinicProvider::query()
            ->where('user_id', $user->id)
            ->first();

        if ($clinicProvider === null) {
            return;
        }

        $this->setStatus(
            $clinicProvider,
            $user,
            ClinicProvider::DUTY_LOGGED_OUT,
            ProviderDutyStatusEvent::SOURCE_EXPLICIT_LOGOUT,
        );
    }

    public function markConflictReviewed(int $conflictId, User $actor): void
    {
        DB::transaction(function () use ($conflictId, $actor): void {
            $conflict = ProviderDutyConflict::query()
                ->lockForUpdate()
                ->findOrFail($conflictId);

            if ($conflict->reviewed_at !== null) {
                return;
            }

            $conflict->forceFill([
                'reviewed_at' => ClinicTime::now(),
                'reviewed_by_user_id' => $actor->id,
            ])->save();

            $this->events->record(
                SecurityEvent::PROVIDER_DUTY_CONFLICT_REVIEWED,
                actor: $actor,
                subject: (string) $conflict->appointment_id,
                metadata: [
                    'provider_id' => $conflict->clinic_provider_id,
                    'source' => 'provider_duty_conflict',
                ],
            );
        }, 5);
    }

    /**
     * @return Collection<int, Appointment>
     */
    private function futureAppointments(ClinicProvider $clinicProvider): Collection
    {
        return Appointment::query()
            ->where(function ($query) use ($clinicProvider): void {
                $query->where('clinic_provider_id', $clinicProvider->id);

                if ($clinicProvider->user_id !== null) {
                    $query->orWhere('physician_user_id', $clinicProvider->user_id);
                }
            })
            ->where('scheduled_at', '>=', ClinicTime::formatAppointment(ClinicTime::now(), 'Y-m-d H:i:s'))
            ->whereIn('status', ['pending', 'scheduled', 'in_progress'])
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);
    }
}
