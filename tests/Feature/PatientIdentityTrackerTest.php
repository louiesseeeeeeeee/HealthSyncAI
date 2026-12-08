<?php

use App\Livewire\PatientIdentityTracker;
use App\Models\Patient;
use App\Models\PatientIdentity;
use App\Models\SecurityEvent;
use App\Models\StudentRequirement;
use App\Models\User;
use Livewire\Livewire;

it('allows clinic staff and administrators to manage student and employee identity records', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

    Livewire::actingAs($staff)->test(PatientIdentityTracker::class)
        ->set('schoolId', ' 0012345 ')
        ->set('firstName', 'Sam')
        ->set('middleName', 'A')
        ->set('lastName', 'Reyes')
        ->set('yearLevel', 'Second')
        ->set('program', 'Nursing')
        ->set('identityVerified', true)
        ->call('saveIdentity')
        ->assertHasNoErrors();

    $studentIdentity = PatientIdentity::query()->where('school_id', '0012345')->firstOrFail();

    expect($studentIdentity)
        ->identity_type->toBe('student')
        ->school_id->toBe('0012345')
        ->employee_id->toBeNull()
        ->created_by_user_id->toBe($staff->id)
        ->updated_by_user_id->toBe($staff->id)
        ->identity_verified_by_user_id->toBe($staff->id);

    Livewire::actingAs($admin)->test(PatientIdentityTracker::class)
        ->set('identityType', 'employee')
        ->set('employeeId', ' emp-0007 ')
        ->set('firstName', 'Alex')
        ->set('lastName', 'Santos')
        ->set('department', 'Clinic')
        ->set('position', 'Nurse')
        ->set('identityVerified', true)
        ->call('saveIdentity')
        ->assertHasNoErrors();

    expect(PatientIdentity::query()->where('employee_id', 'EMP-0007')->firstOrFail())
        ->identity_type->toBe('employee')
        ->school_id->toBeNull()
        ->employee_id->toBe('EMP-0007')
        ->created_by_user_id->toBe($admin->id);
});

it('rejects duplicate student identifiers without creating another record', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    PatientIdentity::factory()->create(['school_id' => '0012345']);

    Livewire::actingAs($staff)->test(PatientIdentityTracker::class)
        ->set('schoolId', '0012345')
        ->set('firstName', 'Different')
        ->set('lastName', 'Student')
        ->set('yearLevel', 'First')
        ->set('identityVerified', true)
        ->call('saveIdentity')
        ->assertHasErrors(['schoolId' => 'unique']);

    $this->assertDatabaseCount('patient_identities', 1);
});

it('rejects identifiers that do not match the selected identity type', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    Livewire::actingAs($staff)->test(PatientIdentityTracker::class)
        ->set('schoolId', '0012345')
        ->set('employeeId', 'EMP-12')
        ->set('firstName', 'Sam')
        ->set('lastName', 'Reyes')
        ->set('yearLevel', 'Second')
        ->set('identityVerified', true)
        ->call('saveIdentity')
        ->assertHasErrors(['employeeId' => 'prohibited']);

    $this->assertDatabaseCount('patient_identities', 0);
});

it('keeps identity records separate from patient charts when names match', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    Patient::factory()->create([
        'first_name' => 'Jordan',
        'middle_name' => null,
        'last_name' => 'Cruz',
        'date_of_birth' => '2005-04-03',
    ]);

    Livewire::actingAs($staff)->test(PatientIdentityTracker::class)
        ->set('schoolId', '0000999')
        ->set('firstName', 'Jordan')
        ->set('lastName', 'Cruz')
        ->set('dateOfBirth', '2005-04-03')
        ->set('yearLevel', 'Third')
        ->set('identityVerified', true)
        ->call('saveIdentity')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('patient_identities', [
        'school_id' => '0000999',
        'patient_id' => null,
    ]);
    $this->assertDatabaseCount('patients', 1);
});

it('allows an identity to be updated without changing its unique identifier or original creator', function () {
    $creator = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $editor = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $identity = PatientIdentity::factory()->create([
        'school_id' => '0000456',
        'created_by_user_id' => $creator->id,
        'updated_by_user_id' => $creator->id,
    ]);

    Livewire::actingAs($editor)->test(PatientIdentityTracker::class)
        ->call('editIdentity', $identity->id)
        ->set('firstName', 'Updated')
        ->set('identityVerified', true)
        ->call('saveIdentity')
        ->assertHasNoErrors();

    expect($identity->fresh())
        ->first_name->toBe('Updated')
        ->school_id->toBe('0000456')
        ->created_by_user_id->toBe($creator->id)
        ->updated_by_user_id->toBe($editor->id);
});

it('denies students access to the clinic identity tracker', function () {
    $student = User::factory()->create(['role' => User::ROLE_STUDENT]);

    $this->actingAs($student)
        ->get('/patient-identities')
        ->assertForbidden();
});

it('requires an authenticated clinic user to view the identity tracker', function () {
    $this->get('/patient-identities')->assertRedirect(route('login'));
});

it('serves the identity tracker to an approved clinic user', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    $this->actingAs($staff)
        ->get('/patient-identities')
        ->assertOk()
        ->assertSee('Identity directory');
});

it('retains identities with student clinical history while deleting eligible selections', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $linkedIdentity = PatientIdentity::factory()->for($patient)->create();
    $requirement = StudentRequirement::factory()
        ->for($linkedIdentity, 'patientIdentity')
        ->create();
    $deletableIdentity = PatientIdentity::factory()->employee()->create();

    Livewire::actingAs($staff)->test(PatientIdentityTracker::class)
        ->set('selectedIdentityIds', [$linkedIdentity->id, $deletableIdentity->id, 999999])
        ->call('bulkDelete')
        ->assertHasNoErrors()
        ->assertSee('1 deleted, 1 retained because linked student records exist, 0 failed, and 1 missing')
        ->assertSee('Patient charts and clinical records were not deleted');

    $this->assertModelExists($linkedIdentity);
    $this->assertModelExists($requirement);
    $this->assertModelMissing($deletableIdentity);
    $this->assertModelExists($patient);
    expect(
        SecurityEvent::query()
            ->where('event_type', SecurityEvent::IDENTITY_UPDATED)
            ->where('metadata->source', 'identity_tracker_bulk_delete')
            ->count(),
    )->toBe(1);
});

it('clears selected identities when changing pagination pages', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    PatientIdentity::factory()->count(11)->create();

    Livewire::actingAs($staff)->test(PatientIdentityTracker::class)
        ->set('selectAllOnPage', true)
        ->assertSet('selectAllOnPage', true)
        ->call('setPage', 2)
        ->assertSet('selectedIdentityIds', [])
        ->assertSet('selectAllOnPage', false);
});

it('detects student and employee duplicates and permanently removes only records not selected to keep', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $studentToKeep = PatientIdentity::factory()->create([
        'school_id' => 'STU-100',
        'first_name' => 'Jordan',
        'last_name' => 'Cruz',
        'program' => 'Nursing',
        'year_level' => 'Second',
    ]);
    $studentToRemove = PatientIdentity::factory()->create([
        'school_id' => ' stu-100 ',
        'first_name' => 'Jordyn',
        'last_name' => 'Cruz',
    ]);
    $employeeToKeep = PatientIdentity::factory()->employee()->create([
        'employee_id' => 'EMP-100',
        'first_name' => 'Alex',
        'last_name' => 'Reyes',
    ]);
    $employeeToRemove = PatientIdentity::factory()->employee()->create([
        'employee_id' => ' emp-100 ',
        'first_name' => 'Alec',
        'last_name' => 'Reyes',
    ]);
    $studentGroupKey = 'student-'.implode('-', [$studentToKeep->id, $studentToRemove->id]);
    $employeeGroupKey = 'employee-'.implode('-', [$employeeToKeep->id, $employeeToRemove->id]);

    Livewire::actingAs($admin)->test(PatientIdentityTracker::class)
        ->call('openDuplicateResolution')
        ->assertSee('Student duplicate group')
        ->assertSee('Student number')
        ->assertSee('Employee duplicate group')
        ->assertSee('EMP-100')
        ->set("duplicateKeepSelections.{$studentGroupKey}", (string) $studentToKeep->id)
        ->set("duplicateKeepSelections.{$employeeGroupKey}", (string) $employeeToKeep->id)
        ->call('reviewDuplicateResolution')
        ->assertSee('Selected record to keep')
        ->assertSee('Selected for removal')
        ->call('confirmDuplicateResolution')
        ->assertHasNoErrors()
        ->assertDontSee('Jordyn')
        ->assertDontSee('Alec');

    $this->assertDatabaseHas('patient_identities', ['id' => $studentToKeep->id]);
    $this->assertDatabaseHas('patient_identities', ['id' => $employeeToKeep->id]);
    $this->assertDatabaseMissing('patient_identities', ['id' => $studentToRemove->id]);
    $this->assertDatabaseMissing('patient_identities', ['id' => $employeeToRemove->id]);

    $event = SecurityEvent::query()
        ->where('event_type', SecurityEvent::DUPLICATE_IDENTITIES_RESOLVED)
        ->sole();
    expect($event->actor_user_id)->toBe($admin->id)
        ->and($event->metadata)->toMatchArray([
            'source' => 'identity_duplicate_resolution',
            'records_removed' => 2,
            'records_blocked' => 0,
            'student_records_removed' => 1,
            'employee_records_removed' => 1,
        ])
        ->and($event->metadata)->not->toHaveKey('deleted_name');
});

it('blocks duplicate deletion when a selected identity is linked to patient or student records', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $patient = Patient::factory()->create();
    $linkedIdentity = PatientIdentity::factory()->create([
        'school_id' => 'LINK-500',
        'patient_id' => $patient->id,
    ]);
    $unlinkedIdentity = PatientIdentity::factory()->create([
        'school_id' => ' link-500 ',
        'patient_id' => null,
    ]);
    $groupKey = 'student-'.implode('-', [$linkedIdentity->id, $unlinkedIdentity->id]);

    Livewire::actingAs($admin)->test(PatientIdentityTracker::class)
        ->call('openDuplicateResolution')
        ->assertSee('Linked patient or student-history records detected')
        ->set("duplicateKeepSelections.{$groupKey}", (string) $unlinkedIdentity->id)
        ->call('reviewDuplicateResolution')
        ->call('confirmDuplicateResolution')
        ->assertHasNoErrors()
        ->assertSee('No duplicate records were deleted');

    $this->assertModelExists($linkedIdentity);
    $this->assertModelExists($unlinkedIdentity);
    $this->assertModelExists($patient);
    expect(SecurityEvent::query()
        ->where('event_type', SecurityEvent::DUPLICATE_IDENTITIES_RESOLVED)
        ->sole()
        ->metadata)->toMatchArray([
            'records_removed' => 0,
            'records_blocked' => 1,
        ]);
});

it('restricts duplicate resolution to administrators and requires a review before deletion', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $first = PatientIdentity::factory()->create(['school_id' => 'DUP-700']);
    $second = PatientIdentity::factory()->create(['school_id' => ' dup-700 ']);
    $groupKey = 'student-'.implode('-', [$first->id, $second->id]);

    Livewire::actingAs($staff)->test(PatientIdentityTracker::class)
        ->call('openDuplicateResolution')
        ->assertForbidden();

    Livewire::actingAs($admin)->test(PatientIdentityTracker::class)
        ->call('openDuplicateResolution')
        ->set("duplicateKeepSelections.{$groupKey}", (string) $first->id)
        ->call('confirmDuplicateResolution')
        ->assertForbidden();

    $this->assertModelExists($first);
    $this->assertModelExists($second);
    $this->assertDatabaseCount('security_events', 0);
});
