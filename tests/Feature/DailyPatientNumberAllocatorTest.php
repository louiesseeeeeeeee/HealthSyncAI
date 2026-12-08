<?php

use App\Livewire\CheckIns as CheckInsWorkspace;
use App\Livewire\Patients as PatientsWorkspace;
use App\Models\CheckIn;
use App\Models\Patient;
use App\Models\User;
use App\Services\DailyPatientNumberAllocator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

it('allocates consecutive numbers and resets at the Manila calendar date', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-09T15:59:00+00:00'));
    $allocator = app(DailyPatientNumberAllocator::class);

    expect($allocator->nextNumber())->toBe('PATQC-20261209-001')
        ->and($allocator->nextNumber())->toBe('PATQC-20261209-002');

    $this->travelTo(new DateTimeImmutable('2026-12-09T16:01:00+00:00'));

    expect($allocator->nextNumber())->toBe('PATQC-20261210-001');
});

it('continues after an existing number even when its patient record is soft deleted', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-10T01:00:00+00:00'));
    $patient = Patient::factory()->create(['patient_number' => 'PATQC-20261210-007']);
    $patient->delete();

    expect(app(DailyPatientNumberAllocator::class)->nextNumber())->toBe('PATQC-20261210-008');
});

it('continues the daily sequence beyond three digits', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-10T01:00:00+00:00'));
    Patient::factory()->create(['patient_number' => 'PATQC-20261210-999']);
    $allocator = app(DailyPatientNumberAllocator::class);

    expect($allocator->nextNumber())->toBe('PATQC-20261210-1000')
        ->and($allocator->nextNumber())->toBe('PATQC-20261210-1001');

    $this->assertDatabaseHas('daily_patient_number_counters', [
        'branch_code' => 'QC',
        'registration_date' => '2026-12-10',
        'last_sequence' => 1001,
    ]);
});

it('uses the server allocator when clinic staff creates a patient record', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-10T01:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    Patient::factory()->create([
        'patient_number' => 'PATQC-20261210-999',
        'first_name' => 'Existing',
        'last_name' => 'Patient',
        'date_of_birth' => '1970-01-01',
    ]);

    Livewire::actingAs($staff)->test(PatientsWorkspace::class)
        ->set('firstName', 'Jamie')
        ->set('lastName', 'Rivera')
        ->call('savePatient')
        ->assertHasNoErrors();

    $patient = Patient::query()->where('first_name', 'Jamie')->firstOrFail();

    expect($patient->patient_number)->toBe('PATQC-20261210-1000');
});

it('uses the server allocator when staff registers a new check-in patient', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-10T01:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    Patient::factory()->create([
        'patient_number' => 'PATQC-20261210-999',
        'first_name' => 'Existing',
        'last_name' => 'Patient',
        'date_of_birth' => '1970-01-01',
    ]);
    $checkIn = CheckIn::factory()->create([
        'patient_id' => null,
        'first_name' => 'Taylor',
        'middle_name' => null,
        'last_name' => 'Parker',
        'date_of_birth' => '1990-04-12',
    ]);

    Livewire::actingAs($staff)->test(CheckInsWorkspace::class)
        ->call('registerAsNewPatient', $checkIn->id)
        ->assertHasNoErrors();

    expect($checkIn->fresh())
        ->status->toBe('registered')
        ->queue_number->toBe(1)
        ->and($checkIn->fresh()->patient->patient_number)->toBe('PATQC-20261210-1000');
});

it('preserves a returning patient number without allocating a replacement', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-10T01:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create([
        'patient_number' => 'PATQC-20261210-045',
        'first_name' => 'Jamie',
        'middle_name' => 'Marie',
        'last_name' => 'Rivera',
        'date_of_birth' => '1994-05-12',
    ]);
    $checkIn = CheckIn::factory()->for($patient)->create([
        'first_name' => 'Jamie',
        'middle_name' => 'Marie',
        'last_name' => 'Rivera',
        'date_of_birth' => '1994-05-12',
    ]);

    Livewire::actingAs($staff)->test(CheckInsWorkspace::class)
        ->call('registerInQueue', $checkIn->id)
        ->assertHasNoErrors();

    expect($checkIn->fresh()->patient_id)->toBe($patient->id)
        ->and($patient->fresh()->patient_number)->toBe('PATQC-20261210-045')
        ->and(app(DailyPatientNumberAllocator::class)->nextNumber())->toBe('PATQC-20261210-046');
});

it('does not allocate a patient number for a public check-in submission', function () {
    $this->from(route('patient-check-in'))->post(route('patient-check-in.store'), [
        'first_name' => 'Jamie',
        'last_name' => 'Rivera',
        'consent_given' => '1',
    ])->assertRedirect();

    $this->assertDatabaseCount('check_ins', 1);
    $this->assertDatabaseCount('patients', 0);
    $this->assertDatabaseCount('daily_patient_number_counters', 0);
});

it('does not consume a number when the patient creation transaction rolls back', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-10T01:00:00+00:00'));
    $allocator = app(DailyPatientNumberAllocator::class);

    try {
        DB::transaction(function () use ($allocator): void {
            expect($allocator->nextNumber())->toBe('PATQC-20261210-001');

            throw new RuntimeException('Abort patient creation.');
        });
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('Abort patient creation.');
    }

    expect($allocator->nextNumber())->toBe('PATQC-20261210-001');
});

it('rejects duplicate patient numbers through the existing unique constraint', function () {
    Patient::factory()->create(['patient_number' => 'PATQC-20261210-001']);

    expect(fn () => Patient::factory()->create(['patient_number' => 'PATQC-20261210-001']))
        ->toThrow(QueryException::class);
});
