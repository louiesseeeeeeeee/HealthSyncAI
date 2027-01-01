<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\CheckIn;
use App\Models\ClinicHoursSetting;
use App\Models\ClinicProvider;
use App\Models\ProviderSchedule;
use App\Models\StudentMedicalScheduleReservation;
use App\Models\User;
use App\Support\ClinicTime;
use Carbon\Carbon;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class AppointmentAvailability
{
    private const HOURLY_CAPACITY = 4;

    public function hourlyCapacity(): int
    {
        return self::HOURLY_CAPACITY;
    }

    /**
     * @return list<array{time: string, label: string, remaining: int}>
     */
    public function availableSlots(
        string $date,
        ?int $exceptAppointmentId = null,
        ?int $exceptCheckInId = null,
        ?int $clinicProviderId = null,
        ?string $campus = null,
    ): array {
        return $this->dailySlots($date, $exceptAppointmentId, $exceptCheckInId, $clinicProviderId, $campus);
        return collect($this->dailySlots($date, $exceptAppointmentId, $exceptCheckInId, $clinicProviderId))
            ->filter(fn (array $slot): bool => $slot['available'])
            ->map(fn (array $slot): array => [
                'time' => $slot['time'],
                'label' => $slot['label'],
                'remaining' => $slot['remaining'],
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{
     *   time: string,
     *   label: string,
     *   reserved: int,
     *   capacity: int,
     *   remaining: int,
     *   past: bool,
     *   closed: bool,
     *   provider_available: bool,
     *   available: bool
     * }>
     */
    public function isFirstOpeningHourBlockedByCutoff(Carbon $slotStart, ?ClinicHoursSetting $hours): bool
    {
        $now = ClinicTime::now();
        if ($slotStart->toDateString() < $now->toDateString()) return false;
        $openStr = $slotStart->isSaturday() ? ($hours?->saturday_start ?? '09:00') : ($hours?->weekday_start ?? '08:00');
        if ((int) $slotStart->format('G') !== (int) explode(':', $openStr)[0]) return false;

        $todayOpen = ! $now->isSunday() && ($now->isSaturday() ? (bool) ($hours?->saturday_open ?? true) : (bool) ($hours?->weekday_open ?? true));
        $tStart = $now->isSaturday() ? ($hours?->saturday_start ?? '09:00') : ($hours?->weekday_start ?? '08:00');
        $tEnd = $now->isSaturday() ? ($hours?->saturday_end ?? '18:00') : ($hours?->weekday_end ?? '21:00');
        $openAt = ClinicTime::parseAppointment($now->toDateString() . ' ' . $tStart);
        $closeAt = ClinicTime::parseAppointment($now->toDateString() . ' ' . $tEnd);

        $isOffShift = ! $todayOpen || $now->lt($openAt) || $now->gte($closeAt);
        if (! $isOffShift) return false;

        $targetClinicDay = $now->copy()->startOfDay();
        if (! $todayOpen || $now->gte($closeAt)) {
            do {
                $targetClinicDay->addDay();
            } while ($targetClinicDay->isSunday() || ($targetClinicDay->isSaturday() ? ! ($hours?->saturday_open ?? true) : ! ($hours?->weekday_open ?? true)));
        }
        return $slotStart->toDateString() === $targetClinicDay->toDateString();
    }

    public function dailySlots(
        string $date,
        ?int $exceptAppointmentId = null,
        ?int $exceptCheckInId = null,
        ?int $clinicProviderId = null,
        ?string $campus = null,
    ): array {
        $day = ClinicTime::parseAppointment($date)->startOfDay();

        if ($day->isSunday()
            || ! Schema::hasTable('clinic_providers')
            || ! Schema::hasTable('provider_schedules')) {
            return [];
        }

        $activeCampus = strtolower(trim((string) ($campus ?? auth()->user()?->campus ?? 'qc')));
        if ($clinicProviderId !== null) {
            $providerCampus = \App\Models\ClinicProvider::withoutGlobalScopes()
                ->with('user')
                ->find($clinicProviderId)?->user?->campus;
            if (is_string($providerCampus) && trim($providerCampus) !== '') {
                $activeCampus = strtolower(trim($providerCampus));
            }
        }
        if ($activeCampus === '' || $activeCampus === 'all') {
            $activeCampus = 'qc';
        }

        $hours = Schema::hasTable('clinic_hours_settings')
            ? ClinicHoursSetting::forCampus($activeCampus)
            : null;

        if ($hours !== null) {
            if ($day->isSaturday() && ! $hours->saturday_open) {
                return [];
            }
            if (! $day->isSaturday() && ! $hours->weekday_open) {
                return [];
            }
        }
        $bookedAppointments = ClinicTime::whereBusinessDate(
            Appointment::query(),
            'scheduled_at',
            $date,
        )
            ->whereIn('status', ['pending', 'scheduled', 'in_progress'])
            ->when($exceptAppointmentId !== null, fn ($query) => $query->where('id', '!=', $exceptAppointmentId))
            ->get(['scheduled_at'])
            ->countBy(fn (Appointment $appointment): string => $appointment->scheduled_at->format('H'));
        $pendingRequests = ClinicTime::whereBusinessDate(
            CheckIn::query(),
            'requested_at',
            $date,
        )
            ->where('visit_type', 'online_appointment')
            ->where('status', 'pending')
            ->when($exceptCheckInId !== null, fn ($query) => $query->where('id', '!=', $exceptCheckInId))
            ->get(['requested_at'])
            ->countBy(fn (CheckIn $checkIn): string => $checkIn->requested_at->format('H'));
        $studentReservations = collect();

        if (Schema::hasTable('student_medical_schedule_reservations')) {
            $studentReservations = ClinicTime::whereBusinessDate(
                StudentMedicalScheduleReservation::query(),
                'scheduled_at',
                $date,
            )
                ->whereNotIn('status', ['cancelled', 'canceled', 'rejected', 'declined'])
                ->get(['scheduled_at'])
                ->countBy(fn (StudentMedicalScheduleReservation $reservation): string => $reservation->scheduled_at->format('H'));
        }

        $activeCampusUpper = strtoupper($activeCampus);
        $providerSchedules = ProviderSchedule::withoutGlobalScopes()
            ->whereDate('scheduled_date', $date)
            ->where('availability_status', 'available')
            ->whereHas('clinicProvider', function ($providers) use ($clinicProviderId, $activeCampusUpper): void {
                $providers->withoutGlobalScopes()
                    ->where(function ($cp) use ($activeCampusUpper): void {
                        $cp->whereHas('user', fn ($u) => $u->withoutGlobalScopes()->whereRaw('UPPER(COALESCE(campus, ?)) = ?', ['QC', $activeCampusUpper]))
                            ->orWhere(function ($noUser) use ($activeCampusUpper): void {
                                $noUser->whereNull('user_id')
                                    ->when($activeCampusUpper === 'ANTIPOLO', fn ($q2) => $q2->whereRaw('UPPER(name) LIKE ?', ['%ANTIPOLO%']))
                                    ->when($activeCampusUpper === 'QC', fn ($q2) => $q2->whereRaw('UPPER(name) NOT LIKE ?', ['%ANTIPOLO%']));
                            });
                    });
                $providers->where('is_active', true)
                    ->when($clinicProviderId !== null, fn ($query) => $query->whereKey($clinicProviderId));

                if (Schema::hasColumn('clinic_providers', 'user_id')) {
                    $providers->where(function ($query): void {
                        $query->whereNull('user_id')
                            ->orWhereHas('user', fn ($users) => $users
                                ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
                                ->where('approval_status', User::APPROVAL_APPROVED)
                                ->where('is_active', true));
                    });
                }
            })
            ->orderBy('start_time')
            ->get(['start_time', 'end_time']);
        $availableTimes = [];

        foreach ($providerSchedules as $schedule) {
            $slot = ClinicTime::parseAppointment($date.' '.$schedule->start_time);
            $minutes = (int) $slot->format('i');
            $remainder = $minutes % 60;

            if ($remainder !== 0) {
                $slot->addMinutes(60 - $remainder);
            }

            $scheduleEnd = ClinicTime::parseAppointment($date.' '.$schedule->end_time);

            while ($slot->copy()->addHour()->lessThanOrEqualTo($scheduleEnd)) {
                $availableTimes[$slot->format('H:i')] = $slot->copy();
                $slot->addHour();
            }
        }

        if ($availableTimes === []) {
            return [];
        }

        $slots = [];
        $capacity = $this->hourlyCapacity();
        $lunchStart = $hours?->lunch_start ?? '12:00';
        $lunchEnd = $hours?->lunch_end ?? '13:00';

        foreach ($availableTimes as $slot) {
            $time = $slot->format('H:i');
            $hour = $slot->format('H');
            $reserved = ($bookedAppointments[$hour] ?? 0)
                + ($pendingRequests[$hour] ?? 0)
                + ($studentReservations[$hour] ?? 0);
            $remaining = max(0, $capacity - $reserved);
            $past = $slot->lessThanOrEqualTo(ClinicTime::now());
            $providerAvailable = true;
            $lunchBreak = $lunchStart !== '' && $lunchEnd !== '' && $time >= $lunchStart && $time < $lunchEnd;
            if ($slot->isSunday()) continue;
            $dayOpenStr = $slot->isSaturday() ? ($hours?->saturday_start ?? '09:00') : ($hours?->weekday_start ?? '08:00');
            $dayCloseStr = $slot->isSaturday() ? ($hours?->saturday_end ?? '18:00') : ($hours?->weekday_end ?? '21:00');
            $dayIsOpen = $slot->isSaturday() ? (bool) ($hours?->saturday_open ?? true) : (bool) ($hours?->weekday_open ?? true);
            if (! $dayIsOpen) continue;
            $dayOpenDt = ClinicTime::parseAppointment($slot->toDateString() . ' ' . $dayOpenStr);
            $dayCloseDt = ClinicTime::parseAppointment($slot->toDateString() . ' ' . $dayCloseStr);
            if ($slot->lt($dayOpenDt) || $slot->gte($dayCloseDt)) continue;
            $cutoffBlocked = $this->isFirstOpeningHourBlockedByCutoff($slot, $hours);

            $slots[] = [
                'time' => $time,
                'label' => $slot->format('g:i A'),
                'reserved' => $reserved,
                'capacity' => $capacity,
                'remaining' => $remaining,
                'past' => $past,
                'closed' => $lunchBreak,
                'provider_available' => $providerAvailable,
                'cutoff_reserved' => $cutoffBlocked,
                'available' => ! $past && ! $cutoffBlocked
                    && ! $lunchBreak
                    && $providerAvailable
                    && $remaining > 0,
            ];
        }

        return $slots;
    }
    public function isAvailable(
        Carbon $scheduledAt,
        ?int $exceptAppointmentId = null,
        ?int $exceptCheckInId = null,
        ?int $clinicProviderId = null,
    ): bool {
        $scheduledAt = ClinicTime::parseAppointment($scheduledAt);

        if (! $this->isPublicSchedule($scheduledAt) || $scheduledAt->lessThanOrEqualTo(ClinicTime::now())) {
            return false;
        }

        return collect($this->availableSlots(
            $scheduledAt->toDateString(),
            $exceptAppointmentId,
            $exceptCheckInId,
            $clinicProviderId,
        ))
            ->contains(fn (array $slot): bool => $slot['time'] === $scheduledAt->format('H:i') && ($slot['available'] ?? true));
    }

    public function providerForSlot(Carbon $scheduledAt, ?int $clinicProviderId = null): ?ClinicProvider
    {
        $scheduledAt = ClinicTime::parseAppointment($scheduledAt);
        $slotEnd = $scheduledAt->copy()->addMinutes(30);

        if (! Schema::hasTable('clinic_providers') || ! Schema::hasTable('provider_schedules')) {
            return null;
        }

        $schedule = ProviderSchedule::query()
            ->whereDate('scheduled_date', $scheduledAt->toDateString())
            ->where('availability_status', 'available')
            ->where('start_time', '<=', $scheduledAt->format('H:i:s'))
            ->where('end_time', '>=', $slotEnd->format('H:i:s'))
            ->whereHas('clinicProvider', function ($providers) use ($clinicProviderId): void {
                $providers->where('is_active', true)
                    ->when($clinicProviderId !== null, fn ($query) => $query->whereKey($clinicProviderId));

                if (Schema::hasColumn('clinic_providers', 'user_id')) {
                    $providers->where(function ($query): void {
                        $query->whereNull('user_id')
                            ->orWhereHas('user', fn ($users) => $users
                                ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
                                ->where('approval_status', User::APPROVAL_APPROVED)
                                ->where('is_active', true));
                    });
                }
            })
            ->with('clinicProvider')
            ->orderBy('clinic_provider_id')
            ->first();

        return $schedule?->clinicProvider;
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $reservation
     * @return TResult|null
     */
    public function reserveIfAvailable(
        Carbon $scheduledAt,
        Closure $reservation,
        ?int $exceptAppointmentId = null,
        ?int $exceptCheckInId = null,
        ?int $clinicProviderId = null,
    ): mixed {
        $scheduledAt = ClinicTime::parseAppointment($scheduledAt);

        if (! $this->isPublicSchedule($scheduledAt)) {
            return null;
        }

        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::statement('PRAGMA busy_timeout = 5000');
        }

        return DB::transaction(function () use ($scheduledAt, $reservation, $exceptAppointmentId, $exceptCheckInId, $clinicProviderId): mixed {
            $slotAt = ClinicTime::formatAppointment($scheduledAt->copy()->startOfHour(), 'Y-m-d H:i:s');

            DB::table('appointment_slot_locks')->insertOrIgnore(['slot_at' => $slotAt]);

            $slotLock = DB::table('appointment_slot_locks')
                ->where('slot_at', $slotAt)
                ->lockForUpdate()
                ->first(['slot_at']);

            if ($slotLock === null) {
                throw new RuntimeException('Unable to acquire the appointment slot lock.');
            }

            if (! $this->isAvailable($scheduledAt, $exceptAppointmentId, $exceptCheckInId, $clinicProviderId)) {
                return null;
            }

            return $reservation();
        }, 5);
    }

    public function isPublicSchedule(Carbon $scheduledAt, ?string $campus = null): bool
    {
        $scheduledAt = ClinicTime::parseAppointment($scheduledAt);

        if ($scheduledAt->isSunday()
            || ! in_array($scheduledAt->format('i'), ['00', '30'], true)
            || $scheduledAt->format('s') !== '00') {
            return false;
        }

        if (Schema::hasTable('clinic_hours_settings')) {
            $resolvedCampus = strtolower(trim((string) ($campus ?? auth()->user()?->campus ?? 'qc')));
            if ($resolvedCampus === '' || $resolvedCampus === 'all') {
                $resolvedCampus = 'qc';
            }
            $hours = ClinicHoursSetting::forCampus($resolvedCampus);

            if ($scheduledAt->isSaturday()) {
                return $hours->saturday_open;
            }

            return $hours->weekday_open;
        }

        return ! $scheduledAt->isWeekend();
    }
}
