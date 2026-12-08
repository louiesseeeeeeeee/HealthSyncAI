<?php

use App\Livewire\StudentClinicRecords;
use App\Models\Patient;
use App\Models\PatientIdentity;
use App\Models\StudentRequirement;
use App\Models\StudentRequirementHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

it('requires authentication to view a student clinic record', function () {
    $patient = Patient::factory()->create();

    $this->get(route('student-clinic-records', $patient))
        ->assertRedirect(route('login'));
});

it('denies students access to real student clinic records', function () {
    $student = User::factory()->create(['role' => User::ROLE_STUDENT]);
    $patient = Patient::factory()->create();
    PatientIdentity::factory()->for($patient)->create([
        'identity_verified_at' => now(),
    ]);

    $this->actingAs($student)
        ->get(route('student-clinic-records', $patient))
        ->assertForbidden();
});

it('shows clinic staff the checklist for a verified student identity', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $identity = PatientIdentity::factory()->for($patient)->create([
        'identity_verified_at' => now(),
    ]);

    $this->actingAs($staff)
        ->get(route('student-clinic-records', $patient))
        ->assertOk()
        ->assertSee('Student clinic records')
        ->assertSee($identity->last_name.', '.$identity->first_name);
});

it('records changed requirements in history and avoids duplicate no-op entries', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $identity = PatientIdentity::factory()->for($patient)->create([
        'identity_verified_at' => now(),
    ]);

    $component = Livewire::actingAs($staff)->test(StudentClinicRecords::class, [
        'patient' => $patient,
    ])
        ->call('openForm')
        ->set('requirementName', 'Physical examination')
        ->set('status', 'pending')
        ->set('assessment', 'Awaiting the school form.')
        ->call('saveRequirement')
        ->assertHasNoErrors();

    $requirement = StudentRequirement::query()->sole();

    expect($requirement)
        ->patient_identity_id->toBe($identity->id)
        ->status->toBe('pending')
        ->assessment->toBe('Awaiting the school form.')
        ->created_by_user_id->toBe($staff->id)
        ->updated_by_user_id->toBe($staff->id);
    $this->assertDatabaseCount('student_requirement_histories', 1);
    $this->assertDatabaseHas('student_requirement_histories', [
        'student_requirement_id' => $requirement->id,
        'patient_identity_id' => $identity->id,
        'status' => 'pending',
        'assessment' => 'Awaiting the school form.',
        'recorded_by_user_id' => $staff->id,
    ]);

    $component
        ->call('editRequirement', $requirement->id)
        ->set('status', 'submitted')
        ->set('assessment', 'Form received.')
        ->set('intervention', 'Forward for review.')
        ->set('followUpAt', '2026-12-10')
        ->call('saveRequirement')
        ->assertHasNoErrors();

    expect($requirement->fresh())
        ->status->toBe('submitted')
        ->assessment->toBe('Form received.')
        ->intervention->toBe('Forward for review.')
        ->updated_by_user_id->toBe($staff->id);
    $this->assertDatabaseCount('student_requirement_histories', 2);

    $component
        ->call('editRequirement', $requirement->id)
        ->call('saveRequirement')
        ->assertSee('No requirement changes were detected');

    $this->assertDatabaseCount('student_requirement_histories', 2);
    expect(StudentRequirementHistory::query()
        ->where('student_requirement_id', $requirement->id)
        ->orderBy('id')
        ->pluck('status')
        ->all())->toBe(['pending', 'submitted']);
});

it('rejects invalid requirement changes without altering the current record or history', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $identity = PatientIdentity::factory()->for($patient)->create([
        'identity_verified_at' => now(),
    ]);
    $requirement = StudentRequirement::factory()
        ->for($identity, 'patientIdentity')
        ->create([
            'requirement_name' => 'Vaccination record',
            'status' => 'pending',
        ]);
    StudentRequirementHistory::factory()->for($requirement, 'requirement')->create([
        'patient_identity_id' => $identity->id,
        'status' => 'pending',
    ]);

    Livewire::actingAs($staff)->test(StudentClinicRecords::class, [
        'patient' => $patient,
    ])
        ->call('editRequirement', $requirement->id)
        ->set('status', 'clinically_approved')
        ->call('saveRequirement')
        ->assertHasErrors(['status' => 'in']);

    expect($requirement->fresh()->status)->toBe('pending');
    $this->assertDatabaseCount('student_requirement_histories', 1);
});

it('rejects duplicate requirement names for one student identity', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $identity = PatientIdentity::factory()->for($patient)->create([
        'identity_verified_at' => now(),
    ]);
    StudentRequirement::factory()
        ->for($identity, 'patientIdentity')
        ->create(['requirement_name' => 'Physical examination']);

    Livewire::actingAs($staff)->test(StudentClinicRecords::class, [
        'patient' => $patient,
    ])
        ->call('openForm')
        ->set('requirementName', 'Physical examination')
        ->call('saveRequirement')
        ->assertHasErrors(['requirementName' => 'unique']);

    $this->assertDatabaseCount('student_requirements', 1);
    $this->assertDatabaseCount('student_requirement_histories', 0);
});

it('does not allow a requirement from another student identity to be edited', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $otherPatient = Patient::factory()->create();
    $identity = PatientIdentity::factory()->for($patient)->create([
        'identity_verified_at' => now(),
    ]);
    $otherIdentity = PatientIdentity::factory()->for($otherPatient)->create([
        'identity_verified_at' => now(),
    ]);
    $otherRequirement = StudentRequirement::factory()
        ->for($otherIdentity, 'patientIdentity')
        ->create();

    expect(fn () => Livewire::actingAs($staff)->test(StudentClinicRecords::class, [
        'patient' => $patient,
    ])->call('editRequirement', $otherRequirement->id))
        ->toThrow(ModelNotFoundException::class);

    expect($otherRequirement->fresh()->patient_identity_id)->toBe($otherIdentity->id);
});

it('does not expose checklist records for unverified students or employee identities', function (string $identityType) {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();

    $identity = $identityType === 'employee'
        ? PatientIdentity::factory()->employee()->for($patient)->create([
            'identity_verified_at' => now(),
        ])
        : PatientIdentity::factory()->for($patient)->create([
            'identity_verified_at' => null,
        ]);

    expect($identity->identity_type)->toBe($identityType);

    $this->actingAs($staff)
        ->get(route('student-clinic-records', $patient))
        ->assertNotFound();
})->with([
    'unverified student' => 'student',
    'verified employee' => 'employee',
]);

it('escapes requirement names and notes before rendering them', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    PatientIdentity::factory()->for($patient)->create([
        'identity_verified_at' => now(),
    ]);
    $unsafeText = '<script>alert(123)</script>';

    $component = Livewire::actingAs($staff)->test(StudentClinicRecords::class, [
        'patient' => $patient,
    ])
        ->call('openForm')
        ->set('requirementName', 'Review '.$unsafeText)
        ->set('assessment', $unsafeText)
        ->set('intervention', $unsafeText)
        ->call('saveRequirement')
        ->assertHasNoErrors();

    expect($component->html())
        ->toContain('&lt;script&gt;alert(123)&lt;/script&gt;')
        ->not->toContain($unsafeText);
});
