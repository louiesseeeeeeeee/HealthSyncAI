<?php

use App\Livewire\PatientIdentityTracker;
use App\Livewire\Patients;
use App\Models\Patient;
use App\Models\PatientIdentity;
use App\Models\User;
use Livewire\Livewire;

it('creates and links a student identity to a patient using the exact school ID', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    Livewire::actingAs($staff)->test(Patients::class)
        ->call('openForm')
        ->set('firstName', 'Jordan')
        ->set('lastName', 'Cruz')
        ->set('dateOfBirth', '2005-04-03')
        ->set('identityType', 'student')
        ->set('schoolId', ' 0000123 ')
        ->set('yearLevel', 'Third')
        ->set('program', 'Nursing')
        ->call('savePatient')
        ->assertHasNoErrors()
        ->assertSee('identity is not yet verified');

    $patient = Patient::query()->where('first_name', 'Jordan')->firstOrFail();
    $identity = PatientIdentity::query()->where('school_id', '0000123')->firstOrFail();

    expect($identity)
        ->identity_type->toBe('student')
        ->patient_id->toBeNull()
        ->created_by_user_id->toBe($staff->id)
        ->year_level->toBe('Third');
});

it('links an existing identity only when its exact identifier is supplied', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $identity = PatientIdentity::factory()->create([
        'school_id' => '0000456',
        'first_name' => 'Avery',
        'last_name' => 'Different',
        'identity_verified_at' => now(),
        'identity_verified_by_user_id' => $staff->id,
    ]);

    Livewire::actingAs($staff)->test(Patients::class)
        ->call('openForm')
        ->set('firstName', 'Jordan')
        ->set('lastName', 'Cruz')
        ->set('identityType', 'student')
        ->set('schoolId', '0000456')
        ->set('yearLevel', 'Second')
        ->call('savePatient')
        ->assertHasNoErrors();

    $patient = Patient::query()->where('first_name', 'Jordan')->firstOrFail();

    expect($identity->fresh())
        ->patient_id->toBe($patient->id)
        ->first_name->toBe('Avery')
        ->last_name->toBe('Different');
});

it('does not link or create identity records from a name-only patient match', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $existingIdentity = PatientIdentity::factory()->create([
        'first_name' => 'Jordan',
        'last_name' => 'Cruz',
        'date_of_birth' => '2005-04-03',
    ]);

    Livewire::actingAs($staff)->test(Patients::class)
        ->call('openForm')
        ->set('firstName', 'Jordan')
        ->set('lastName', 'Cruz')
        ->set('dateOfBirth', '2005-04-03')
        ->call('savePatient')
        ->assertHasNoErrors();

    $newPatient = Patient::query()->where('first_name', 'Jordan')->firstOrFail();

    expect($existingIdentity->fresh())
        ->patient_id->toBeNull();
    expect($newPatient->identity)->toBeNull();
    $this->assertDatabaseCount('patient_identities', 1);
});

it('keeps patient registration available when an identifier conflicts with another chart', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $existingPatient = Patient::factory()->create();
    $identity = PatientIdentity::factory()->create([
        'school_id' => '0000789',
        'identity_verified_at' => now(),
        'identity_verified_by_user_id' => $staff->id,
    ]);
    $identity->forceFill(['patient_id' => $existingPatient->id])->save();

    Livewire::actingAs($staff)->test(Patients::class)
        ->call('openForm')
        ->set('firstName', 'New')
        ->set('lastName', 'Patient')
        ->set('identityType', 'student')
        ->set('schoolId', '0000789')
        ->set('yearLevel', 'First')
        ->call('savePatient')
        ->assertHasNoErrors()
        ->assertSee('already linked to another patient');

    $this->assertDatabaseCount('patients', 2);
    expect($identity->fresh()->patient_id)->toBe($existingPatient->id);
});

it('keeps a patient unlinked when an exact identity exists but is not verified', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $identity = PatientIdentity::factory()->create(['school_id' => '0000555']);

    Livewire::actingAs($staff)->test(Patients::class)
        ->call('openForm')
        ->set('firstName', 'Morgan')
        ->set('lastName', 'Lee')
        ->set('identityType', 'student')
        ->set('schoolId', '0000555')
        ->set('yearLevel', 'First')
        ->call('savePatient')
        ->assertHasNoErrors()
        ->assertSee('identity is not yet verified');

    expect($identity->fresh())
        ->patient_id->toBeNull()
        ->identity_verified_at->toBeNull();
    $this->assertDatabaseCount('patients', 1);
});

it('links a pending identity only after an authorized user verifies its exact ID', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

    Livewire::actingAs($staff)->test(Patients::class)
        ->call('openForm')
        ->set('firstName', 'Morgan')
        ->set('lastName', 'Lee')
        ->set('identityType', 'student')
        ->set('schoolId', '0000314')
        ->set('yearLevel', 'First')
        ->call('savePatient')
        ->assertHasNoErrors();

    $patient = Patient::query()->where('first_name', 'Morgan')->firstOrFail();
    $identity = PatientIdentity::query()->where('school_id', '0000314')->firstOrFail();
    expect($identity->patient_id)->toBeNull();

    Livewire::actingAs($admin)->test(PatientIdentityTracker::class)
        ->call('editIdentity', $identity->id)
        ->set('identityVerified', true)
        ->call('saveIdentity')
        ->assertHasNoErrors();

    Livewire::actingAs($staff)->test(Patients::class)
        ->call('editPatient', $patient->id)
        ->set('identityType', 'student')
        ->set('schoolId', '0000314')
        ->set('yearLevel', 'First')
        ->call('savePatient')
        ->assertHasNoErrors();

    expect($identity->fresh())
        ->patient_id->toBe($patient->id)
        ->identity_verified_by_user_id->toBe($admin->id);
});

it('finds linked patient records by their exact school ID', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create([
        'first_name' => 'Taylor',
        'middle_name' => null,
        'last_name' => 'Reyes',
    ]);
    $identity = PatientIdentity::factory()->create([
        'school_id' => '0000099',
        'identity_verified_at' => now(),
        'identity_verified_by_user_id' => $staff->id,
    ]);
    $identity->forceFill(['patient_id' => $patient->id])->save();

    Livewire::actingAs($staff)->test(Patients::class)
        ->set('search', '0000099')
        ->assertSee('Taylor Reyes');

    $this->actingAs($staff)
        ->get(route('patients.show', $patient))
        ->assertSee('0000099');
});
