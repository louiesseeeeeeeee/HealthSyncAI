<?php

use App\Livewire\AdminUsers;
use App\Livewire\CheckIns;
use App\Livewire\Prescriptions;
use App\Models\CheckIn;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\AccountDecisionNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

it('rejects a clinic application and notifies the applicant without granting access', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $staff = User::factory()->create([
        'role' => User::ROLE_CLINIC_STAFF,
        'approval_status' => User::APPROVAL_PENDING,
        'is_active' => false,
    ]);

    Livewire::actingAs($admin)->test(AdminUsers::class)
        ->call('rejectApplication', $staff->id)
        ->assertHasNoErrors();

    expect($staff->fresh())
        ->approval_status->toBe(User::APPROVAL_REJECTED)
        ->is_active->toBeFalse();
    Notification::assertSentTo(
        $staff,
        AccountDecisionNotification::class,
        fn (AccountDecisionNotification $notification, array $channels): bool => $notification->decision === 'rejected'
            && in_array('mail', $channels, true),
    );

    $this->actingAs($staff->fresh())->get('/patients')->assertRedirect(route('dashboard'));
});

it('accepts a clinic application and activates access', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $staff = User::factory()->create([
        'role' => User::ROLE_CLINIC_STAFF,
        'approval_status' => User::APPROVAL_PENDING,
        'is_active' => false,
    ]);

    Livewire::actingAs($admin)->test(AdminUsers::class)
        ->call('acceptApplication', $staff->id)
        ->assertHasNoErrors();

    expect($staff->fresh())
        ->approval_status->toBe(User::APPROVAL_APPROVED)
        ->is_active->toBeTrue();
    Notification::assertSentTo(
        $staff,
        AccountDecisionNotification::class,
        fn (AccountDecisionNotification $notification, array $channels): bool => $notification->decision === 'accepted'
            && in_array('mail', $channels, true),
    );

    $this->actingAs($staff->fresh())->get('/patients')->assertOk();
});

it('renders acceptance and rejection decisions as applicant emails', function () {
    $staff = User::factory()->create([
        'role' => User::ROLE_CLINIC_STAFF,
        'name' => "<script>alert('xss')</script>",
    ]);
    $accepted = (new AccountDecisionNotification(
        'accepted',
        'Your application was accepted.',
    ))->toMail($staff);
    $rejected = (new AccountDecisionNotification(
        'rejected',
        'Your application was not accepted.',
    ))->toMail($staff);

    expect($accepted->subject)->toBe('Your HealthSyncAI application was accepted');
    expect($accepted->actionText)->toBe('Sign in to HealthSyncAI');
    expect($accepted->actionUrl)->toBe(route('login'));
    $acceptedContent = $accepted->render();
    $this->assertStringContainsString('Your application was accepted.', $acceptedContent);
    $this->assertStringContainsString('&lt;script&gt;', $acceptedContent);
    $this->assertStringNotContainsString("<script>alert('xss')</script>", $acceptedContent);
    expect($rejected->subject)->toBe('Your HealthSyncAI application was not accepted');
    expect($rejected->actionUrl)->toBeNull();
    $this->assertStringContainsString('Your application was not accepted.', $rejected->render());
});

it('does not let clinic staff open the admin account workspace', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    $this->actingAs($staff)->get('/admin/accounts')->assertForbidden();
});

it('allows an administrator to edit clinic staff account information', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $staff = User::factory()->create([
        'role' => User::ROLE_CLINIC_STAFF,
        'first_name' => 'Old',
        'last_name' => 'Name',
    ]);

    Livewire::actingAs($admin)->test(AdminUsers::class)
        ->call('editUser', $staff->id)
        ->set('firstName', 'Updated')
        ->set('middleName', 'Clinic')
        ->set('lastName', 'Staff')
        ->set('email', 'updated.staff@example.com')
        ->call('saveUser')
        ->assertHasNoErrors();

    expect($staff->fresh())
        ->first_name->toBe('Updated')
        ->middle_name->toBe('Clinic')
        ->last_name->toBe('Staff')
        ->email->toBe('updated.staff@example.com');
});

it('does not allow account activation to bypass a rejected application', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $applicant = User::factory()->create([
        'role' => User::ROLE_CLINIC_STAFF,
        'approval_status' => User::APPROVAL_REJECTED,
        'is_active' => false,
    ]);

    Livewire::actingAs($admin)->test(AdminUsers::class)
        ->call('toggleAccount', $applicant->id)
        ->assertStatus(422);

    expect($applicant->fresh())
        ->approval_status->toBe(User::APPROVAL_REJECTED)
        ->is_active->toBeFalse();
});

it('accepts basic measurements on a signed public check-in and stores it pending', function () {
    $patient = Patient::factory()->create([
        'first_name' => 'Jamie',
        'middle_name' => 'Marie',
        'last_name' => 'Rivera',
        'date_of_birth' => '1994-05-12',
    ]);
    $signedUrl = URL::signedRoute('check-ins.show', ['patient' => $patient]);

    $this->get($signedUrl)
        ->assertOk()
        ->assertSee('Height (cm)')
        ->assertSee('Weight (kg)')
        ->assertSee('Basic clinic measurements');

    $this->post($signedUrl, [
        'first_name' => 'Jamie',
        'middle_name' => 'Marie',
        'last_name' => 'Rivera',
        'date_of_birth' => '1994-05-12',
        'gender' => 'Female',
        'phone' => '555-0199',
        'email' => 'jamie@example.com',
        'address' => 'Quezon City, Metro Manila',
        'consent_given' => '1',
        'reason_for_visit' => 'Routine follow-up',
        'height_cm' => 165,
        'weight_kg' => 60,
        'blood_pressure' => '118/76',
        'temperature_c' => 36.8,
        'pulse_rate' => 72,
        'respiratory_rate' => 16,
        'oxygen_saturation' => 98.5,
    ])->assertRedirect();

    $this->assertDatabaseHas('check_ins', [
        'patient_id' => $patient->id,
        'first_name' => 'Jamie',
        'gender' => 'Female',
        'address' => 'Quezon City, Metro Manila',
        'consent_given' => true,
        'height_cm' => 165,
        'weight_kg' => 60,
        'blood_pressure' => '118/76',
        'status' => 'pending',
        'queue_number' => null,
    ]);
});

it('lets new and returning patients submit through the shared public check-in link', function () {
    Patient::factory()->create(['patient_number' => 'PAT-1001']);

    $this->get(route('patient-check-in'))
        ->assertOk()
        ->assertSee('New and returning patients can use this form.')
        ->assertSee('Middle name')
        ->assertSee('Existing patient number')
        ->assertSee('Basic clinic measurements')
        ->assertSee('name="consent_given"', false);

    $this->from(route('patient-check-in'))
        ->post(route('patient-check-in.store'), [
            'first_name' => 'Jamie',
            'middle_name' => 'Marie',
            'last_name' => 'Rivera',
            'date_of_birth' => '1994-05-12',
            'phone' => '555-0199',
            'consent_given' => '1',
            'existing_patient_number' => 'pat-1001',
            'height_cm' => 165,
            'weight_kg' => 60,
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $this->from(route('patient-check-in'))
        ->post(route('patient-check-in.store'), [
            'first_name' => 'Taylor',
            'middle_name' => 'Ann',
            'last_name' => 'Santos',
            'consent_given' => '1',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $this->assertDatabaseHas('check_ins', [
        'patient_id' => null,
        'existing_patient_number' => 'PAT-1001',
        'first_name' => 'Jamie',
        'middle_name' => 'Marie',
        'last_name' => 'Rivera',
        'status' => 'pending',
        'queue_number' => null,
        'consent_given' => true,
        'height_cm' => 165,
        'weight_kg' => 60,
    ]);
    $this->assertDatabaseHas('check_ins', [
        'patient_id' => null,
        'existing_patient_number' => null,
        'first_name' => 'Taylor',
        'middle_name' => 'Ann',
        'last_name' => 'Santos',
        'status' => 'pending',
        'queue_number' => null,
        'consent_given' => true,
    ]);
    $this->assertDatabaseCount('check_ins', 2);
    $this->assertDatabaseCount('patients', 1);

    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $this->actingAs($staff)
        ->get(route('check-ins.index'))
        ->assertSee('Match & register')
        ->assertSee('Create patient & register');
});

it('requires a middle name before accepting a public patient check-in', function () {
    $this->get(route('patient-check-in'))
        ->assertSee('Middle name');

    $this->from(route('patient-check-in'))
        ->post(route('patient-check-in.store'), [
            'first_name' => 'Jamie',
            'last_name' => 'Rivera',
            'consent_given' => '1',
        ])
        ->assertRedirect(route('patient-check-in'))
        ->assertSessionHasErrors(['middle_name']);

    $this->assertDatabaseCount('check_ins', 0);
});

it('flags a matching patient and prevents duplicate patient registration', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create([
        'patient_number' => 'PAT-8765',
        'first_name' => 'Jamie',
        'middle_name' => null,
        'last_name' => 'Rivera',
        'date_of_birth' => '1994-05-12',
    ]);

    $this->from(route('patient-check-in'))->post(route('patient-check-in.store'), [
        'first_name' => 'Jamie',
        'middle_name' => 'Marie',
        'last_name' => 'Rivera',
        'date_of_birth' => '1994-05-12',
        'consent_given' => '1',
    ])->assertRedirect();

    $checkIn = CheckIn::query()->firstOrFail();
    expect($checkIn->possible_match_patient_id)->toBe($patient->id);

    $this->actingAs($staff)
        ->get(route('check-ins.index'))
        ->assertSee('Possible existing patient')
        ->assertSee('PAT-8765');

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerAsNewPatient', $checkIn->id)
        ->assertSee('An existing patient record matches this request')
        ->call('registerInQueue', $checkIn->id)
        ->assertHasNoErrors();

    expect($checkIn->fresh())
        ->patient_id->toBe($patient->id)
        ->status->toBe('registered');
    expect($patient->fresh()->middle_name)->toBe('Marie');
    $this->assertDatabaseCount('patients', 1);
});

it('does not match patients with different middle names', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $existingPatient = Patient::factory()->create([
        'first_name' => 'Jamie',
        'middle_name' => 'Anne',
        'last_name' => 'Rivera',
        'date_of_birth' => '1994-05-12',
    ]);

    $this->from(route('patient-check-in'))->post(route('patient-check-in.store'), [
        'first_name' => 'Jamie',
        'middle_name' => 'Marie',
        'last_name' => 'Rivera',
        'date_of_birth' => '1994-05-12',
        'consent_given' => '1',
    ])->assertRedirect();

    $checkIn = CheckIn::query()->firstOrFail();
    expect($checkIn->possible_match_patient_id)->toBeNull();

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerInQueue', $checkIn->id)
        ->assertHasNoErrors();

    expect($checkIn->fresh()->patient_id)->not->toBe($existingPatient->id);
    $this->assertDatabaseCount('patients', 2);
});

it('links a later pending request to a patient created by an earlier request', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $identity = [
        'patient_id' => null,
        'existing_patient_number' => null,
        'first_name' => 'Jamie',
        'middle_name' => 'Marie',
        'last_name' => 'Rivera',
        'date_of_birth' => '1994-05-12',
    ];
    $firstCheckIn = CheckIn::factory()->create($identity);
    $laterCheckIn = CheckIn::factory()->create($identity);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerAsNewPatient', $firstCheckIn->id)
        ->assertHasNoErrors();

    $patient = $firstCheckIn->fresh()->patient;
    expect($laterCheckIn->fresh()->possible_match_patient_id)->toBe($patient->id);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerInQueue', $laterCheckIn->id)
        ->assertHasNoErrors();

    expect($laterCheckIn->fresh())
        ->patient_id->toBe($patient->id)
        ->status->toBe('registered');
    $this->assertDatabaseCount('patients', 1);
});

it('shows clinic staff the shareable patient check-in link and QR code', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    $this->actingAs($staff)
        ->get(route('check-ins.index'))
        ->assertOk()
        ->assertSee('Share the patient check-in form')
        ->assertSee(route('patient-check-in'))
        ->assertSee(route('patient-check-in.qr'));

    $this->actingAs($staff)
        ->get(route('patient-check-in.qr'))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml')
        ->assertSee('<svg', false);
});

it('registers a reviewed check-in and updates the linked patient measurements', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $checkIn = CheckIn::factory()->for($patient)->create([
        'consent_given' => true,
        'gender' => 'Female',
        'height_cm' => 165,
        'weight_kg' => 60,
        'blood_pressure' => '118/76',
        'temperature_c' => 36.8,
        'pulse_rate' => 72,
        'respiratory_rate' => 16,
        'oxygen_saturation' => 98.5,
    ]);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->set('statusFilter', 'queue')
        ->call('registerInQueue', $checkIn->id)
        ->assertHasNoErrors()
        ->assertSee('~0 min');

    expect($checkIn->fresh())
        ->status->toBe('registered')
        ->queue_number->toBe(1)
        ->reviewed_by_user_id->toBe($staff->id);

    expect($patient->fresh())
        ->height_cm->toBe('165.00')
        ->weight_kg->toBe('60.00')
        ->blood_pressure->toBe('118/76')
        ->bmi->toBe('22.04');
});

it('creates a patient record when clinic staff verify a new public check-in', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $checkIn = CheckIn::factory()->create([
        'patient_id' => null,
        'existing_patient_number' => null,
        'first_name' => 'Jamie',
        'last_name' => 'Rivera',
        'date_of_birth' => '1994-05-12',
        'phone' => '555-0199',
        'email' => 'jamie@example.com',
        'address' => 'Quezon City',
        'height_cm' => 165,
        'weight_kg' => 60,
    ]);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerInQueue', $checkIn->id)
        ->assertHasNoErrors()
        ->assertSee('Check-in verified and added to queue #1');

    $patient = Patient::query()->where('email', 'jamie@example.com')->firstOrFail();
    expect($checkIn->fresh())
        ->status->toBe('registered')
        ->queue_number->toBe(1)
        ->patient_id->toBe($patient->id);
    expect($patient)
        ->first_name->toBe('Jamie')
        ->last_name->toBe('Rivera')
        ->address->toBe('Quezon City')
        ->height_cm->toBe('165.00')
        ->weight_kg->toBe('60.00');
    $this->assertModelExists($patient);
});

it('matches a returning public check-in by patient number and refuses an unknown number', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create(['patient_number' => 'PAT-2345']);
    $returningCheckIn = CheckIn::factory()->create([
        'patient_id' => null,
        'existing_patient_number' => $patient->patient_number,
    ]);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerInQueue', $returningCheckIn->id)
        ->assertHasNoErrors();

    expect($returningCheckIn->fresh())
        ->patient_id->toBe($patient->id)
        ->status->toBe('registered');

    $unknownNumberCheckIn = CheckIn::factory()->create([
        'patient_id' => null,
        'existing_patient_number' => 'PAT-DOES-NOT-EXIST',
    ]);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerInQueue', $unknownNumberCheckIn->id)
        ->assertSee('No patient record matches the number submitted.');

    expect($unknownNumberCheckIn->fresh())
        ->patient_id->toBeNull()
        ->status->toBe('pending');

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerAsNewPatient', $unknownNumberCheckIn->id)
        ->assertHasNoErrors();

    expect($unknownNumberCheckIn->fresh())
        ->patient_id->not->toBeNull()
        ->status->toBe('registered');
});

it('calls the next queue patient and completes the consultation', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $checkIn = CheckIn::factory()->for($patient)->create([
        'status' => 'registered',
        'queue_number' => 1,
    ]);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('callNextPatient')
        ->assertHasNoErrors();

    expect($checkIn->fresh())
        ->status->toBe('in_consultation')
        ->reviewed_by_user_id->toBe($staff->id);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('completePatient', $checkIn->id)
        ->assertHasNoErrors();

    expect($checkIn->fresh()->status)->toBe('completed');
});

it('deletes only selected pending and rejected check-in requests', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $pendingRequest = CheckIn::factory()->create(['status' => 'pending']);
    $rejectedRequest = CheckIn::factory()->create(['status' => 'rejected']);
    $unselectedRequest = CheckIn::factory()->create(['status' => 'pending']);
    $registeredCheckIn = CheckIn::factory()->create([
        'status' => 'registered',
        'queue_number' => 1,
    ]);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->set('selectedCheckInIds', [$pendingRequest->id, $rejectedRequest->id])
        ->call('deleteSelectedCheckIns')
        ->assertHasNoErrors()
        ->assertSee('2 selected check-in request(s) deleted.');

    $this->assertDatabaseMissing('check_ins', ['id' => $pendingRequest->id]);
    $this->assertDatabaseMissing('check_ins', ['id' => $rejectedRequest->id]);
    $this->assertModelExists($unselectedRequest);
    $this->assertModelExists($registeredCheckIn);
});

it('selects only deletable submissions from the current page', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $pendingRequest = CheckIn::factory()->create(['status' => 'pending']);
    $rejectedRequest = CheckIn::factory()->create(['status' => 'rejected']);
    $registeredCheckIn = CheckIn::factory()->create([
        'status' => 'registered',
        'queue_number' => 1,
    ]);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->assertSee('Select this page')
        ->assertSee('aria-label="Select '.$pendingRequest->full_name.' check-in request"', false)
        ->assertDontSee('aria-label="Select '.$registeredCheckIn->full_name.' check-in request"', false)
        ->call('selectVisibleCheckIns')
        ->assertSet('selectedCheckInIds', [$pendingRequest->id]);

    $this->assertModelExists($rejectedRequest);
});

it('keeps every selected request when a registered queue record is included', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $pendingRequest = CheckIn::factory()->create(['status' => 'pending']);
    $registeredCheckIn = CheckIn::factory()->create([
        'status' => 'registered',
        'queue_number' => 1,
    ]);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->set('selectedCheckInIds', [$pendingRequest->id, $registeredCheckIn->id])
        ->call('deleteSelectedCheckIns')
        ->assertHasErrors(['selectedCheckInIds'])
        ->assertSee('Only pending or rejected submissions can be deleted.');

    $this->assertModelExists($pendingRequest);
    $this->assertModelExists($registeredCheckIn);
});

it('requires consent and validates basic measurement ranges on public check-in', function () {
    $patient = Patient::factory()->create();
    $signedUrl = URL::signedRoute('check-ins.store', ['patient' => $patient]);

    $this->post($signedUrl, [
        'first_name' => 'Jamie',
        'last_name' => 'Rivera',
        'height_cm' => 999,
        'pulse_rate' => 500,
    ])->assertSessionHasErrors(['consent_given', 'height_cm', 'pulse_rate']);

    $this->assertDatabaseCount('check_ins', 0);
});

it('allows clinic staff to create patient-linked prescription records', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();

    Livewire::actingAs($staff)->test(Prescriptions::class)
        ->set('patientId', $patient->id)
        ->set('medication', 'Example medicine')
        ->set('strength', '250 mg')
        ->set('dosage', '1 tablet')
        ->set('prescriptionRoute', 'Oral')
        ->set('frequency', 'Twice daily')
        ->set('duration', '7 days')
        ->set('issuedAt', '2026-11-17T10:00')
        ->call('savePrescription')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('prescriptions', [
        'patient_id' => $patient->id,
        'prescribed_by_user_id' => $staff->id,
        'medication' => 'Example medicine',
        'status' => 'active',
    ]);
});

it('returns 404 for the removed student workspace route', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]))
        ->get('/practice')
        ->assertNotFound();
});

it('keeps deactivated legacy accounts out of all workspaces', function () {
    $legacyAccount = User::factory()->create([
        'role' => User::ROLE_DISABLED,
        'approval_status' => User::APPROVAL_REJECTED,
        'is_active' => false,
    ]);

    $this->actingAs($legacyAccount)->get('/patients')->assertRedirect(route('dashboard'));
    expect($legacyAccount->roleLabel())->toBe('Deactivated');
});

it('does not retain student account identity fields in the current schema', function () {
    expect(Schema::hasColumn('users', 'school_id'))->toBeFalse()
        ->and(Schema::hasColumn('users', 'year_level'))->toBeFalse()
        ->and(Schema::hasColumn('users', 'school_id_verified_at'))->toBeFalse();
});
