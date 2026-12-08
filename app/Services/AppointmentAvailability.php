<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\CheckIn;
use App\Models\ClinicProvider;
use App\Models\ProviderSchedule;
use App\Models\StudentMedicalScheduleReservation;
use App\Models\User;
use App\Support\ClinicTime;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\Eloquent\Builder;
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

    public function hasActiveSchedule(int $clinicProviderId, string $date): bool
    {
        if (! Schema::hasTable('clinic_providers') || ! Schema::hasTable('provider_schedules')) {
            return false;
        }

        return ProviderSchedule::query()
            ->where('clinic_provider_id', $clinicProviderId)
            ->whereDate('scheduled_date', $date)
            ->where('availability_status', 'available')
            ->whereHas('clinicProvider', fn (Builder $query) => $this->constrainEligibleProvider($query))
            ->exists();
    }

    public function providerForSlot(Carbon $scheduledAt, ?int $clinicProviderId = null): ?ClinicProvider
    {
        if (! Schema::hasTable('clinic_providers') || ! Schema::hasTable('provider_schedules')) {
            return null;
        }

        $scheduledAt = ClinicTime::parseAppointment($scheduledAt);

        return ProviderSchedule::query()
            ->whereDate('scheduled_date', $scheduledAt->toDateString())
            ->where('availability_status', 'available')
            ->where('start_time', '<=', $scheduledAt->format('H:i:s'))
            ->where('end_time', '>', $scheduledAt->format('H:i:s'))
            ->whereHas('clinicProvider', fn (Builder $query) => $this->constrainOnDutyProvider($query, $clinicProviderId))
            ->with('clinicProvider')
            ->orderBy('clinic_provider_id')
            ->first()
            ?->clinicProvider;
    }

    /**
     * @return array{
     *   providers: list<array{id: int, name: string, role: string}>,
     *   has_active_schedule: bool,
     *   date_fully_booked: bool
     * }
     */
    public function publicProviderAvailability(string $date): array
    {
        if (! Schema::hasTable('clinic_providers') || ! Schema::hasTable('provider_schedules')) {
            return [
                'providers' => [],
                'has_active_schedule' => false,
                'date_fully_booked' => false,
            ];
        }

        $date = ClinicTime::parseAppointment($date)->toDateString();
        $hasProviderUserLink = Schema::hasColumn('clinic_providers', 'user_id');
        $providersQuery = ClinicProvider::query()
            ->where(fn (Builder $query) => $this->constrainPublicProvider($query))
            ->whereHas('schedules', fn (Builder $query) => $query
                ->whereDate('scheduled_date', $date)
                ->where('availability_status', 'available'));

        if ($hasProviderUserLink) {
            $providersQuery->with('user');
        }

        $providers = $providersQuery->orderBy('name')->get();
        $hasFutureProviderSlots = false;
        $availableProviders = [];

        foreach ($providers as $provider) {
            $slots = $this->dailySlots($date, clinicProviderId: $provider->id);
            $providerHasAvailableSlot = false;

            foreach ($slots as $slot) {
                if (! $slot['provider_available'] || $slot['past'] || $slot['closed']) {
                    continue;
                }

                $hasFutureProviderSlots = true;
                $providerHasAvailableSlot = $providerHasAvailableSlot || $slot['available'];
            }

            if ($providerHasAvailableSlot) {
                $availableProviders[] = [
                    'id' => $provider->id,
                    'name' => $provider->name,
                    'role' => $provider->user?->role ?? strtolower((string) $provider->provider_type),
                ];
            }
        }

        return [
            'providers' => $availableProviders,
            'has_active_schedule' => $providers->isNotEmpty(),
            'date_fully_booked' => $hasFutureProviderSlots && $availableProviders === [],
        ];
    }

    public function isPublicBookableProvider(int $clinicProviderId): bool
    {
        return ClinicProvider::query()
            ->whereKey($clinicProviderId)
            ->where(fn (Builder $query) => $this->constrainPublicProvider($query))
            ->exists();
    }

    /**
     * @return list<array{time: string, label: string, remaining: int}>
     */
    public function availableSlots(
        string $date,
        ?int $exceptAppointmentId = null,
        ?int $exceptCheckInId = null,
        ?int $clinicProviderId = null,
    ): array {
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
    public function dailySlots(
        string $date,
        ?int $exceptAppointmentId = null,
        ?int $exceptCheckInId = null,
        ?int $clinicProviderId = null,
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
            ->when($clinicProviderId !== null, fn ($query) => $query->where(function ($query) use ($clinicProviderId): void {
                $query->where('clinic_provider_id', $clinicProviderId)
                    ->orWhereNull('clinic_provider_id');
            }))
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
            ->when($clinicProviderId !== null, fn ($query) => $query->where(function ($query) use ($clinicProviderId): void {
                $query->where('clinic_provider_id', $clinicProviderId)
                    ->orWhereNull('clinic_provider_id');
            }))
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
                ->when($clinicProviderId !== null, fn ($query) => $query->where(function ($query) use ($clinicProviderId): void {
                    $query->where('clinic_provider_id', $clinicProviderId)
                        ->orWhereNull('clinic_provider_id');
                }))
                ->get(['scheduled_at'])
                ->countBy(fn (StudentMedicalScheduleReservation $reservation): string => $reservation->scheduled_at->format('H'));
        }

        $slots = [];
        $slot = $day->copy()->setTime(8, 0);
        $lastSlot = $day->copy()->setTime(16, 30);
        $capacity = $this->hourlyCapacity();

        while ($slot->lessThanOrEqualTo($lastSlot)) {
            $time = $slot->format('H:i');
            $hour = $slot->format('H');
            $reserved = ($bookedAppointments[$hour] ?? 0)
                + ($pendingRequests[$hour] ?? 0)
                + ($studentReservations[$hour] ?? 0);
            $remaining = max(0, $capacity - $reserved);
            $past = $slot->lessThanOrEqualTo(ClinicTime::now());
            $providerAvailable = $this->hasActiveProviderSchedule($slot, $clinicProviderId);
            $lunchBreak = in_array($slot->format('H:i'), ['12:00', '12:30'], true);

            $slots[] = [
                'time' => $time,
                'label' => $slot->format('g:i A'),
                'reserved' => $reserved,
                'capacity' => $capacity,
                'remaining' => $remaining,
                'past' => $past,
                'closed' => $lunchBreak,
                'provider_available' => $providerAvailable,
                'available' => ! $past
                    && ! $lunchBreak
                    && $providerAvailable
                    && $remaining > 0,
            ];

            $slot->addMinutes(30);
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
            if ($clinicProviderId !== null) {
                $hasProviderUserLink = Schema::hasTable('clinic_providers')
                    && Schema::hasColumn('clinic_providers', 'user_id');
                if (! Schema::hasColumn('clinic_providers', 'duty_status')) {
                    return null;
                }

                $provider = DB::table('clinic_providers')
                    ->where('id', $clinicProviderId)
                    ->where('is_active', true)
                    ->where('duty_status', ClinicProvider::DUTY_ON_DUTY)
                    ->lockForUpdate()
                    ->first($hasProviderUserLink ? ['id', 'user_id'] : ['id']);

                if ($provider === null) {
                    return null;
                }

                if ($hasProviderUserLink && $provider->user_id !== null) {
                    $providerUser = DB::table('users')
                        ->where('id', $provider->user_id)
                        ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
                        ->where('approval_status', User::APPROVAL_APPROVED)
                        ->where('is_active', true)
                        ->lockForUpdate()
                        ->first(['id']);

                    if ($providerUser === null) {
                        return null;
                    }
                }
            }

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

    public function isPublicSchedule(Carbon $scheduledAt): bool
    {
        $scheduledAt = ClinicTime::parseAppointment($scheduledAt);

        return ! $scheduledAt->isWeekend()
            && in_array($scheduledAt->format('i'), ['00', '30'], true)
            && $scheduledAt->format('s') === '00'
            && $scheduledAt->format('H:i') >= '08:00'
            && $scheduledAt->format('H:i') <= '16:30';
    }

    private function hasActiveProviderSchedule(Carbon $slot, ?int $clinicProviderId = null): bool
    {
        if (! Schema::hasTable('clinic_providers') || ! Schema::hasTable('provider_schedules')) {
            return false;
        }

        return ProviderSchedule::query()
            ->whereDate('scheduled_date', $slot->toDateString())
            ->where('availability_status', 'available')
            ->where('start_time', '<=', $slot->format('H:i:s'))
            ->where('end_time', '>', $slot->format('H:i:s'))
            ->whereHas('clinicProvider', fn (Builder $query) => $this->constrainOnDutyProvider($query, $clinicProviderId))
            ->exists();
    }

    private function constrainEligibleProvider(Builder $query, ?int $clinicProviderId = null): void
    {
        $query->where('is_active', true)
            ->when($clinicProviderId !== null, fn (Builder $query) => $query->whereKey($clinicProviderId));

        if (Schema::hasColumn('clinic_providers', 'user_id')) {
            $query->where(function (Builder $query): void {
                $query->whereNull('user_id')
                    ->orWhereHas('user', fn (Builder $user) => $user
                        ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
                        ->where('approval_status', User::APPROVAL_APPROVED)
                        ->where('is_active', true));
            });
        }
    }

    private function constrainOnDutyProvider(Builder $query, ?int $clinicProviderId = null): void
    {
        $this->constrainEligibleProvider($query, $clinicProviderId);

        if (Schema::hasColumn('clinic_providers', 'duty_status')) {
            $query->where('duty_status', ClinicProvider::DUTY_ON_DUTY);

            return;
        }

        $query->whereRaw('1 = 0');
    }

    private function constrainPublicProvider(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(function (Builder $query): void {
                $roles = [User::ROLE_PHYSICIAN, User::ROLE_DENTIST];

                if (Schema::hasColumn('clinic_providers', 'user_id')) {
                    $query->whereHas('user', fn (Builder $user) => $user
                        ->whereIn('role', $roles)
                        ->where('approval_status', User::APPROVAL_APPROVED)
                        ->where('is_active', true))
                        ->orWhere(function (Builder $query) use ($roles): void {
                            $query->whereNull('user_id')
                                ->whereIn(DB::raw('LOWER(provider_type)'), $roles);
                        });

                    return;
                }

                $query->whereIn(DB::raw('LOWER(provider_type)'), $roles);
            });
    }
}
