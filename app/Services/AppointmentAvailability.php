<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\CheckIn;
use Carbon\Carbon;

class AppointmentAvailability
{
    private const SLOT_CAPACITY = 4;

    /**
     * @return list<array{time: string, label: string, remaining: int}>
     */
    public function availableSlots(string $date, ?int $exceptAppointmentId = null): array
    {
        $day = Carbon::createFromFormat('Y-m-d', $date)->startOfDay();

        if ($day->isWeekend()) {
            return [];
        }

        $bookedAppointments = Appointment::query()
            ->whereDate('scheduled_at', $date)
            ->whereIn('status', ['pending', 'scheduled', 'in_progress'])
            ->when($exceptAppointmentId !== null, fn ($query) => $query->where('id', '!=', $exceptAppointmentId))
            ->get(['scheduled_at'])
            ->countBy(fn (Appointment $appointment): string => $appointment->scheduled_at->format('H:i'));
        $pendingRequests = CheckIn::query()
            ->whereDate('requested_at', $date)
            ->where('visit_type', 'online_appointment')
            ->where('status', 'pending')
            ->get(['requested_at'])
            ->countBy(fn (CheckIn $checkIn): string => $checkIn->requested_at->format('H:i'));

        $slots = [];
        $slot = $day->copy()->setTime(8, 0);
        $lastSlot = $day->copy()->setTime(16, 30);

        while ($slot->lessThanOrEqualTo($lastSlot)) {
            if ($slot->isFuture()) {
                $time = $slot->format('H:i');
                $remaining = self::SLOT_CAPACITY
                    - ($bookedAppointments[$time] ?? 0)
                    - ($pendingRequests[$time] ?? 0);

                if ($remaining > 0) {
                    $slots[] = [
                        'time' => $time,
                        'label' => $slot->format('g:i A'),
                        'remaining' => $remaining,
                    ];
                }
            }

            $slot->addMinutes(30);
        }

        return $slots;
    }

    public function isAvailable(Carbon $scheduledAt, ?int $exceptAppointmentId = null): bool
    {
        if (! $this->isPublicSchedule($scheduledAt) || $scheduledAt->lessThanOrEqualTo(now())) {
            return false;
        }

        return collect($this->availableSlots($scheduledAt->toDateString(), $exceptAppointmentId))
            ->contains(fn (array $slot): bool => $slot['time'] === $scheduledAt->format('H:i'));
    }

    public function isPublicSchedule(Carbon $scheduledAt): bool
    {
        return ! $scheduledAt->isWeekend()
            && in_array($scheduledAt->format('i'), ['00', '30'], true)
            && $scheduledAt->format('s') === '00'
            && $scheduledAt->format('H:i') >= '08:00'
            && $scheduledAt->format('H:i') <= '16:30';
    }
}
