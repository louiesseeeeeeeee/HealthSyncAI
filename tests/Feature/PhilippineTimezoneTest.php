<?php

use App\Models\Appointment;
use App\Models\CheckIn;
use App\Models\Patient;
use App\Models\User;
use App\Support\ClinicTime;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

it('keeps the application and SQL timestamp sessions in UTC', function () {
    expect(config('app.timezone'))->toBe('UTC')
        ->and(date_default_timezone_get())->toBe('UTC')
        ->and(config('database.connections.mysql.timezone'))->toBe('+00:00')
        ->and(config('database.connections.mariadb.timezone'))->toBe('+00:00');
});

it('preserves Manila appointment wall-clock values in storage and serialization', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T16:30:00+00:00'));
    $patient = Patient::factory()->create();
    $appointment = Appointment::factory()->for($patient)->create([
        'scheduled_at' => '2026-12-07 09:00:00',
    ]);
    $checkIn = CheckIn::factory()->create([
        'requested_at' => '2026-12-07 09:00:00',
        'queue_registered_at' => now(),
        'called_at' => now(),
        'completed_at' => now(),
        'reviewed_at' => now(),
    ]);
    $appointment->forceFill(['reminder_sent_at' => now()])->save();

    expect(DB::table('appointments')->where('id', $appointment->id)->value('scheduled_at'))
        ->toBe('2026-12-07 09:00:00')
        ->and(DB::table('check_ins')->where('id', $checkIn->id)->value('requested_at'))
        ->toBe('2026-12-07 09:00:00')
        ->and($appointment->fresh()->scheduled_at->format('Y-m-d H:i:s'))
        ->toBe('2026-12-07 09:00:00')
        ->and($appointment->fresh()->scheduled_at->timezoneName)
        ->toBe('Asia/Manila')
        ->and($appointment->fresh()->toArray()['scheduled_at'])
        ->toBe('2026-12-07 09:00:00')
        ->and($checkIn->fresh()->requested_at->format('Y-m-d H:i:s'))
        ->toBe('2026-12-07 09:00:00')
        ->and(DB::table('check_ins')->where('id', $checkIn->id)->value('queue_registered_at'))
        ->toBe('2026-12-06 16:30:00')
        ->and(DB::table('check_ins')->where('id', $checkIn->id)->value('called_at'))
        ->toBe('2026-12-06 16:30:00')
        ->and(DB::table('appointments')->where('id', $appointment->id)->value('reminder_sent_at'))
        ->toBe('2026-12-06 16:30:00')
        ->and($checkIn->fresh()->called_at->timezoneName)
        ->toBe('UTC')
        ->and($appointment->fresh()->reminder_sent_at->timezoneName)
        ->toBe('UTC');
});

it('stores system timestamps as UTC and formats them in Manila only for display', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T16:30:00+00:00'));
    $user = User::factory()->create();
    $createdAt = $user->fresh()->created_at;

    expect(DB::table('users')->where('id', $user->id)->value('created_at'))
        ->toBe('2026-12-06 16:30:00')
        ->and($createdAt->format('Y-m-d H:i:s'))
        ->toBe('2026-12-06 16:30:00')
        ->and($createdAt->timezoneName)
        ->toBe('UTC')
        ->and($createdAt->toISOString())
        ->toBe('2026-12-06T16:30:00.000000Z')
        ->and($user->fresh()->toArray()['created_at'])
        ->toBe('2026-12-06T16:30:00.000000Z')
        ->and(ClinicTime::formatSystemTimestamp($createdAt, 'Y-m-d H:i:s'))
        ->toBe('2026-12-07 00:30:00');
});

it('uses the Manila calendar date across UTC midnight boundaries', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T16:15:00+00:00'));

    expect(ClinicTime::today()->toDateString())->toBe('2026-12-07')
        ->and(ClinicTime::now()->format('Y-m-d H:i:s'))->toBe('2026-12-07 00:15:00')
        ->and(ClinicTime::now()->timezoneName)->toBe('Asia/Manila');
});

it('does not automatically schedule appointment reminder emails before approval', function () {
    $event = collect(Schedule::events())->first(
        fn (Event $event): bool => str_contains($event->command ?? '', 'app:send-appointment-reminders'),
    );

    expect($event)->toBeNull();
});
