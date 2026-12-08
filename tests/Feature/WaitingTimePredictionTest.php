<?php

use App\Livewire\CheckIns;
use App\Models\Appointment;
use App\Models\CheckIn;
use App\Models\Patient;
use App\Models\User;
use App\Services\WaitingTimePredictor;
use App\Support\ClinicTime;
use Livewire\Livewire;

it('uses a visible cold-start baseline until enough completed queues are recorded', function () {
    foreach (range(1, 7) as $queuePosition) {
        $registeredAt = now()->subDays(20 - $queuePosition)->setTime(8, 0);

        CheckIn::factory()->create([
            'status' => 'completed',
            'queue_number' => $queuePosition,
            'check_in_date' => ClinicTime::parseAppointment($registeredAt)->toDateString(),
            'queue_registered_at' => $registeredAt,
            'called_at' => $registeredAt->copy()->addMinutes(15),
        ]);
    }

    $prediction = app(WaitingTimePredictor::class)->predictWait(4, 1, 1);

    expect($prediction['wait_minutes'])->toBe(75)
        ->and($prediction['is_trained'])->toBeFalse()
        ->and($prediction['training_samples'])->toBe(7)
        ->and($prediction['source'])->toBe('initial_baseline');
});

it('trains at eight observations but waits for ten to report holdout accuracy', function () {
    foreach (range(1, 8) as $queuePosition) {
        $registeredAt = now()->subDays(20 - $queuePosition)->setTime(8, 0);

        CheckIn::factory()->create([
            'status' => 'completed',
            'queue_number' => $queuePosition,
            'check_in_date' => ClinicTime::parseAppointment($registeredAt)->toDateString(),
            'queue_registered_at' => $registeredAt,
            'called_at' => $registeredAt->copy()->addMinutes(15),
        ]);
    }

    $summary = app(WaitingTimePredictor::class)->modelSummary();

    expect($summary['is_trained'])->toBeTrue()
        ->and($summary['training_samples'])->toBe(8)
        ->and($summary['minimum_holdout_samples'])->toBe(10)
        ->and($summary['holdout_mae_minutes'])->toBeNull();
});

it('fits observed queue durations and reports a chronological holdout error', function () {
    foreach (range(1, 12) as $queuePosition) {
        $registeredAt = now()->subDays(30 - $queuePosition)->setTime(8, 0);
        $appointmentsDue = $queuePosition % 3;
        $consultationsInProgress = $queuePosition % 2;
        $observedWait = 5 + ($queuePosition * 8) + ($appointmentsDue * 10) + ($consultationsInProgress * 12);

        CheckIn::factory()->create([
            'status' => 'completed',
            'queue_number' => $queuePosition,
            'check_in_date' => ClinicTime::parseAppointment($registeredAt)->toDateString(),
            'queue_registered_at' => $registeredAt,
            'called_at' => $registeredAt->copy()->addMinutes($observedWait),
            'appointments_due_at_registration' => $appointmentsDue,
            'consultations_in_progress_at_registration' => $consultationsInProgress,
        ]);
    }

    $prediction = app(WaitingTimePredictor::class)->predictWait(5, 1, 1);

    expect($prediction['is_trained'])->toBeTrue()
        ->and($prediction['wait_minutes'])->toBeBetween(66, 68)
        ->and($prediction['training_samples'])->toBe(12)
        ->and($prediction['holdout_samples'])->toBe(3)
        ->and($prediction['holdout_mae_minutes'])->toBeLessThan(0.1)
        ->and($prediction['source'])->toBe('linear_regression');
});

it('shows the remaining wait calculated from the latest queue entry snapshot', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-07T04:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    CheckIn::factory()->for($patient)->create([
        'status' => 'registered',
        'queue_number' => 4,
        'check_in_date' => ClinicTime::today()->toDateString(),
        'queue_registered_at' => now(),
        'appointments_due_at_registration' => 1,
        'consultations_in_progress_at_registration' => 1,
    ]);

    $this->actingAs($staff)
        ->get(route('dashboard'))
        ->assertSee('75 <span class="text-base font-medium text-slate-300">min</span>', false)
        ->assertSee('Initial baseline — collecting queue history');
});

it('records queue features and timestamps for registration and consultation', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-07T04:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $existingPatient = Patient::factory()->create();
    $patient = Patient::factory()->create();
    Appointment::factory()->for($patient)->create([
        'scheduled_at' => ClinicTime::now()->subHour(),
        'status' => 'scheduled',
    ]);
    CheckIn::factory()->for($existingPatient)->create([
        'status' => 'in_consultation',
        'queue_number' => 1,
        'check_in_date' => ClinicTime::today()->toDateString(),
    ]);
    $checkIn = CheckIn::factory()->for($patient)->create([
        'status' => 'pending',
        'check_in_date' => ClinicTime::today()->toDateString(),
    ]);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerInQueue', $checkIn->id)
        ->assertHasNoErrors();

    $registeredCheckIn = $checkIn->fresh();
    expect($registeredCheckIn->status)->toBe('registered')
        ->and($registeredCheckIn->queue_number)->toBe(2)
        ->and($registeredCheckIn->queue_registered_at)->not->toBeNull()
        ->and($registeredCheckIn->appointments_due_at_registration)->toBe(1)
        ->and($registeredCheckIn->consultations_in_progress_at_registration)->toBe(1);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->set('statusFilter', 'queue')
        ->assertSee('Initial baseline')
        ->call('callNextPatient')
        ->assertHasNoErrors();

    expect($registeredCheckIn->fresh()->called_at)->not->toBeNull();

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('completePatient', $checkIn->id)
        ->assertHasNoErrors();

    expect($registeredCheckIn->fresh()->completed_at)->not->toBeNull();
});

it('restarts queue numbers each Manila day while preserving earlier check-ins', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-07T00:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $firstPatient = Patient::factory()->create();
    $secondPatient = Patient::factory()->create();
    $firstCheckIn = CheckIn::factory()->for($firstPatient)->create([
        'status' => 'pending',
        'check_in_date' => '2026-12-07',
    ]);
    $secondCheckIn = CheckIn::factory()->for($secondPatient)->create([
        'status' => 'pending',
        'check_in_date' => '2026-12-07',
    ]);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerInQueue', $firstCheckIn->id)
        ->assertHasNoErrors()
        ->assertSee('queue #001');
    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerInQueue', $secondCheckIn->id)
        ->assertHasNoErrors()
        ->assertSee('queue #002');

    expect($firstCheckIn->fresh()->queue_number)->toBe(1)
        ->and($secondCheckIn->fresh()->queue_number)->toBe(2);

    $this->travelTo(new DateTimeImmutable('2026-12-08T00:00:00+00:00'));
    $nextDayCheckIn = CheckIn::factory()->create([
        'status' => 'pending',
        'check_in_date' => '2026-12-08',
    ]);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerInQueue', $nextDayCheckIn->id)
        ->assertHasNoErrors()
        ->assertSee('queue #001');

    expect($nextDayCheckIn->fresh()->queue_number)->toBe(1)
        ->and($firstCheckIn->fresh()->queue_number)->toBe(1)
        ->and($secondCheckIn->fresh()->queue_number)->toBe(2)
        ->and(CheckIn::query()->whereIn('id', [$firstCheckIn->id, $secondCheckIn->id, $nextDayCheckIn->id])->count())->toBe(3);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->set('statusFilter', 'queue')
        ->assertViewHas('checkIns', fn ($checkIns): bool => $checkIns->total() === 1);
});

it('compares Manila appointment slots to UTC registration timestamps across Manila midnight', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T16:30:00+00:00'));
    $patient = Patient::factory()->create();

    Appointment::factory()->for($patient)->create([
        'scheduled_at' => '2026-12-06 23:59:00',
        'status' => 'scheduled',
    ]);
    Appointment::factory()->for($patient)->create([
        'scheduled_at' => '2026-12-07 00:15:00',
        'status' => 'scheduled',
    ]);
    Appointment::factory()->for($patient)->create([
        'scheduled_at' => '2026-12-07 00:45:00',
        'status' => 'scheduled',
    ]);
    CheckIn::factory()->create([
        'status' => 'in_consultation',
        'check_in_date' => '2026-12-07',
    ]);
    CheckIn::factory()->create([
        'status' => 'in_consultation',
        'check_in_date' => '2026-12-06',
    ]);

    expect(app(WaitingTimePredictor::class)->registrationFeatures(now(), '2026-12-07'))
        ->toBe([
            'appointments_due_at_registration' => 1,
            'consultations_in_progress_at_registration' => 1,
        ]);
});
