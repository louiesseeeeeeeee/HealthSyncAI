<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\CheckIn;
use App\Support\ClinicTime;
use Carbon\Carbon;
use Closure;
use Illuminate\Support\Facades\DB;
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
    ): array {
        return collect($this->dailySlots($date, $exceptAppointmentId, $exceptCheckInId))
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
     *   available: bool
     * }>
     */
    public function dailySlots(
        string $date,
        ?int $exceptAppointmentId = null,
        ?int $exceptCheckInId = null,
    ): array {
        $day = ClinicTime::parseAppointment($date)->startOfDay();

        if ($day->isWeekend()) {
            return [];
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

        $slots = [];
        $slot = $day->copy()->setTime(8, 0);
        $lastSlot = $day->copy()->setTime(16, 30);
        $capacity = $this->hourlyCapacity();

        while ($slot->lessThanOrEqualTo($lastSlot)) {
            $time = $slot->format('H:i');
            $hour = $slot->format('H');
            $reserved = ($bookedAppointments[$hour] ?? 0) + ($pendingRequests[$hour] ?? 0);
            $remaining = max(0, $capacity - $reserved);
            $past = $slot->lessThanOrEqualTo(ClinicTime::now());

            $slots[] = [
                'time' => $time,
                'label' => $slot->format('g:i A'),
                'reserved' => $reserved,
                'capacity' => $capacity,
                'remaining' => $remaining,
                'past' => $past,
                'available' => ! $past && $remaining > 0,
            ];

            $slot->addMinutes(30);
        }

        return $slots;
    }

    public function isAvailable(
        Carbon $scheduledAt,
        ?int $exceptAppointmentId = null,
        ?int $exceptCheckInId = null,
    ): bool {
        $scheduledAt = ClinicTime::parseAppointment($scheduledAt);

        if (! $this->isPublicSchedule($scheduledAt) || $scheduledAt->lessThanOrEqualTo(ClinicTime::now())) {
            return false;
        }

        return collect($this->availableSlots($scheduledAt->toDateString(), $exceptAppointmentId, $exceptCheckInId))
            ->contains(fn (array $slot): bool => $slot['time'] === $scheduledAt->format('H:i'));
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
    ): mixed {
        $scheduledAt = ClinicTime::parseAppointment($scheduledAt);

        if (! $this->isPublicSchedule($scheduledAt)) {
            return null;
        }

        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::statement('PRAGMA busy_timeout = 5000');
        }

        return DB::transaction(function () use ($scheduledAt, $reservation, $exceptAppointmentId, $exceptCheckInId): mixed {
            $slotAt = ClinicTime::formatAppointment($scheduledAt->copy()->startOfHour(), 'Y-m-d H:i:s');

            DB::table('appointment_slot_locks')->insertOrIgnore(['slot_at' => $slotAt]);

            $slotLock = DB::table('appointment_slot_locks')
                ->where('slot_at', $slotAt)
                ->lockForUpdate()
                ->first(['slot_at']);

            if ($slotLock === null) {
                throw new RuntimeException('Unable to acquire the appointment slot lock.');
            }

            if (! $this->isAvailable($scheduledAt, $exceptAppointmentId, $exceptCheckInId)) {
                return null;
            }

            return $reservation();
        }, 5);
    }

    public function isPublicSchedule(Carbon $scheduledAt): bool
    {
        $scheduledAt = ClinicTime::parseAppointment($scheduledAt);

        return ! $scheduledAt->isWeekend()
            && in_array($scheduledAt->format('i'), ['00', '30'], true)
            && $scheduledAt->format('s') === '00'
            && $scheduledAt->format('H:i') >= '08:00'
            && $scheduledAt->format('H:i') <= '16:30';
    }
}
