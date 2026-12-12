<?php

use App\Listeners\SendCriticalSystemErrorAlerts;
use App\Livewire\AdminUsers;
use App\Livewire\CheckIns;
use App\Livewire\Prescriptions;
use App\Models\CheckIn;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\StudentProfile;
use App\Models\User;
use App\Notifications\AccountDecisionNotification;
use App\Notifications\Channels\ResendTemplateChannel;
use App\Notifications\PatientQueueTurnNotification;
use App\Notifications\SystemErrorAlertNotification;
use App\Support\ClinicTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

it('rejects a clinic application and notifies the applicant without granting access', function () {
    Notification::fake();
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $staff = User::factory()->create([
        'role' => User::ROLE_CLINIC_STAFF,
        'approval_status' => User::APPROVAL_PENDING,
        'is_active' => false,
    ]);

    Livewire::actingAs($superAdmin)->test(AdminUsers::class)
        ->call('rejectApplication', $staff->id)
        ->assertHasNoErrors();

    expect($staff->fresh())
        ->approval_status->toBe(User::APPROVAL_REJECTED)
        ->is_active->toBeFalse();
    Notification::assertSentTo(
        $staff,
        AccountDecisionNotification::class,
        fn (AccountDecisionNotification $notification, array $channels): bool => $notification->decision === 'rejected'
            && $notification->resendTemplateName() === 'staff_account_rejected'
            && $notification->resendTemplateVariables($staff) === [
                'USER_EMAIL' => $staff->email,
                'NAME' => $staff->name,
            ]
            && in_array(ResendTemplateChannel::class, $channels, true),
    );

    $this->actingAs($staff->fresh())->get('/patients')->assertRedirect(route('dashboard'));
});

it('accepts a clinic application and activates access', function () {
    Notification::fake();
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $staff = User::factory()->create([
        'role' => User::ROLE_CLINIC_STAFF,
        'approval_status' => User::APPROVAL_PENDING,
        'is_active' => false,
    ]);

    Livewire::actingAs($superAdmin)->test(AdminUsers::class)
        ->call('acceptApplication', $staff->id)
        ->assertHasNoErrors();

    expect($staff->fresh())
        ->approval_status->toBe(User::APPROVAL_APPROVED)
        ->is_active->toBeTrue();
    Notification::assertSentTo(
        $staff,
        AccountDecisionNotification::class,
        fn (AccountDecisionNotification $notification, array $channels): bool => $notification->decision === 'accepted'
            && $notification->resendTemplateName() === 'staff_account_approved'
            && $notification->resendTemplateVariables($staff) === [
                'LOGIN_URL' => route('login'),
                'USER_EMAIL' => $staff->email,
                'USER_ROLE' => 'Clinic Staff',
                'NAME' => $staff->name,
            ]
            && in_array(ResendTemplateChannel::class, $channels, true),
    );

    $this->actingAs($staff->fresh())->get('/patients')->assertOk();
});

it('sends sanitized critical error alerts only to active administrators when enabled', function () {
    Notification::fake();
    $this->app->detectEnvironment(fn () => 'production');
    config()->set('services.resend.system_error_alerts_enabled', true);
    config()->set('services.resend.key', 're_test_key');
    config()->set('services.resend.templates.system_error_alert', 'system-error-alert');
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $inactiveAdmin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
        'is_active' => false,
    ]);

    app(SendCriticalSystemErrorAlerts::class)(new RuntimeException('Sensitive patient data should not be emailed'));

    Notification::assertSentTo($admin, SystemErrorAlertNotification::class, function (
        SystemErrorAlertNotification $notification,
        array $channels,
    ): bool {
        expect($notification->resendTemplateVariables(new stdClass))
            ->not->toHaveKey('message');

        return $notification->exceptionType === RuntimeException::class
            && in_array(ResendTemplateChannel::class, $channels, true);
    });
    Notification::assertNotSentTo($inactiveAdmin, SystemErrorAlertNotification::class);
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

    expect($accepted->subject)->toBe('Your HealthSyncAI Clinic Staff application was accepted');
    expect($accepted->actionText)->toBe('Sign in to HealthSyncAI');
    expect($accepted->actionUrl)->toBe(route('login'));
    $acceptedContent = $accepted->render();
    $this->assertStringContainsString('Your application was accepted.', $acceptedContent);
    $this->assertStringContainsString('&lt;script&gt;', $acceptedContent);
    $this->assertStringNotContainsString("<script>alert('xss')</script>", $acceptedContent);
    expect($rejected->subject)->toBe('Your HealthSyncAI Clinic Staff application was not accepted');
    expect($rejected->actionUrl)->toBeNull();
    $this->assertStringContainsString('Your application was not accepted.', $rejected->render());
});

it('does not let clinic staff open the admin account workspace', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    $this->actingAs($staff)->get(route('super-admin.accounts'))->assertForbidden();
});

it('allows a super admin to edit clinic staff account information', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $staff = User::factory()->create([
        'role' => User::ROLE_CLINIC_STAFF,
        'first_name' => 'Old',
        'last_name' => 'Name',
    ]);

    Livewire::actingAs($superAdmin)->test(AdminUsers::class)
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

it('does not let an administrator promote pending clinic staff through profile editing', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $staff = User::factory()->create([
        'role' => User::ROLE_CLINIC_STAFF,
        'approval_status' => User::APPROVAL_PENDING,
        'is_active' => false,
    ]);

    Livewire::actingAs($admin)->test(AdminUsers::class)
        ->assertForbidden();

    expect($staff->fresh())
        ->role->toBe(User::ROLE_CLINIC_STAFF)
        ->approval_status->toBe(User::APPROVAL_PENDING)
        ->is_active->toBeFalse();

    $this->actingAs($staff->fresh())->get('/patients')->assertRedirect(route('dashboard'));
});

it('does not let an administrator reactivate inactive clinic staff through profile editing', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $staff = User::factory()->create([
        'role' => User::ROLE_CLINIC_STAFF,
        'approval_status' => User::APPROVAL_APPROVED,
        'is_active' => false,
    ]);

    Livewire::actingAs($admin)->test(AdminUsers::class)
        ->assertForbidden();

    expect($staff->fresh())
        ->role->toBe(User::ROLE_CLINIC_STAFF)
        ->approval_status->toBe(User::APPROVAL_APPROVED)
        ->is_active->toBeFalse();

    $this->actingAs($staff->fresh())->get('/patients')->assertRedirect(route('dashboard'));
});

it('does not let an administrator change a rejected clinic staff role through profile editing', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $staff = User::factory()->create([
        'role' => User::ROLE_CLINIC_STAFF,
        'approval_status' => User::APPROVAL_REJECTED,
        'is_active' => false,
    ]);

    Livewire::actingAs($admin)->test(AdminUsers::class)
        ->assertForbidden();

    expect($staff->fresh())
        ->role->toBe(User::ROLE_CLINIC_STAFF)
        ->approval_status->toBe(User::APPROVAL_REJECTED)
        ->is_active->toBeFalse();

    $this->actingAs($staff->fresh())->get(route('super-admin.accounts'))->assertRedirect(route('dashboard'));
});

it('does not allow account activation to bypass a rejected application', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $applicant = User::factory()->create([
        'role' => User::ROLE_CLINIC_STAFF,
        'approval_status' => User::APPROVAL_REJECTED,
        'is_active' => false,
    ]);

    Livewire::actingAs($admin)->test(AdminUsers::class)->assertForbidden();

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
        'height_cm' => 172,
        'weight_kg' => 63,
        'blood_pressure' => '124/78',
        'temperature_c' => 36.7,
        'pulse_rate' => 79,
        'respiratory_rate' => 19,
        'oxygen_saturation' => 97,
    ]);
    $signedUrl = URL::signedRoute('check-ins.show', ['patient' => $patient]);
    session()->put("patient-identity.verified.patient.{$patient->id}", now()->addMinutes(30)->timestamp);

    $this->get($signedUrl)
        ->assertOk()
        ->assertSee('Height (cm)')
        ->assertSee('Weight (kg)')
        ->assertSee('Basic clinic measurements')
        ->assertDontSee('value="172.00"', false)
        ->assertDontSee('value="63.00"', false)
        ->assertDontSee('value="124/78"', false)
        ->assertDontSee('value="36.70"', false)
        ->assertDontSee('value="79"', false)
        ->assertDontSee('value="19"', false)
        ->assertDontSee('value="97.00"', false);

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

it('accepts a public patient check-in without a middle name', function () {
    $this->get(route('patient-check-in'))
        ->assertSee('Middle name')
        ->assertSee('Optional');

    $this->from(route('patient-check-in'))
        ->post(route('patient-check-in.store'), [
            'first_name' => 'Jamie',
            'last_name' => 'Rivera',
            'consent_given' => '1',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $this->assertDatabaseHas('check_ins', [
        'first_name' => 'Jamie',
        'middle_name' => null,
        'last_name' => 'Rivera',
        'status' => 'pending',
        'queue_number' => null,
    ]);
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
        ->assertSee('Check-in verified and added to queue #001');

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
    Notification::fake();
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create([
        'email' => 'patient@example.com',
        'first_name' => 'Jamie',
        'middle_name' => null,
        'last_name' => 'Rivera',
    ]);
    $checkIn = CheckIn::factory()->for($patient)->create([
        'email' => 'checkin@example.com',
        'status' => 'registered',
        'queue_number' => 1,
    ]);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('callNextPatient')
        ->assertHasNoErrors();

    expect($checkIn->fresh())
        ->status->toBe('in_consultation')
        ->reviewed_by_user_id->toBe($staff->id);
    Notification::assertSentOnDemandTimes(PatientQueueTurnNotification::class, 1);
    Notification::assertSentOnDemand(
        PatientQueueTurnNotification::class,
        function (PatientQueueTurnNotification $notification, array $channels): bool {
            expect($notification->patientName)->toBe('Jamie Rivera')
                ->and($notification->queueNumber)->toBe(1)
                ->and($notification->calledAt)->not->toBeEmpty()
                ->and($notification->resendTemplateVariables(new stdClass))
                ->toMatchArray([
                    'PATIENT_NAME' => 'Jamie Rivera',
                    'QUEUE_NUMBER' => '1',
                    'CALLED_AT' => $notification->calledAt,
                    'STATUS_URL' => $notification->statusUrl,
                ])
                ->and(URL::hasValidSignature(Request::create($notification->statusUrl)))
                ->toBeTrue();

            return true;
        },
    );

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('completePatient', $checkIn->id)
        ->assertHasNoErrors();

    expect($checkIn->fresh()->status)->toBe('completed');
});

it('links clinic staff queue entries to the linked patient record', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    CheckIn::factory()->for($patient)->create([
        'status' => 'registered',
        'check_in_date' => ClinicTime::today()->toDateString(),
        'queue_number' => 1,
    ]);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->set('statusFilter', 'queue')
        ->assertSee(route('patients.show', $patient), false)
        ->assertSee('Open patient record');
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
        ->assertSee('aria-label="Select '.e($pendingRequest->full_name).' check-in request"', false)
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
    session()->put("patient-identity.verified.patient.{$patient->id}", now()->addMinutes(30)->timestamp);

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
        ->set('assessment', 'DEMO ONLY: Example assessment.')
        ->set('intervention', 'DEMO ONLY: Example intervention.')
        ->set('issuedAt', '2026-11-17T10:00')
        ->assertDontSee('wire:model="strength"', false)
        ->assertDontSee('wire:model="prescriptionRoute"', false)
        ->assertDontSee('wire:model="frequency"', false)
        ->assertDontSee('wire:model="duration"', false)
        ->assertDontSee('wire:model="status"', false)
        ->assertDontSee('Discontinue')
        ->call('savePrescription')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('prescriptions', [
        'patient_id' => $patient->id,
        'prescribed_by_user_id' => $staff->id,
        'medication' => 'Example medicine',
        'assessment' => 'DEMO ONLY: Example assessment.',
        'intervention' => 'DEMO ONLY: Example intervention.',
        'dosage' => null,
        'frequency' => null,
        'status' => 'active',
    ]);
});

it('preserves legacy prescription fields and status when editing a record', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $prescription = Prescription::factory()->for($patient)->create([
        'strength' => '100 mg',
        'dosage' => '1 tablet',
        'route' => 'Oral',
        'frequency' => 'Once daily',
        'duration' => '5 days',
        'instructions' => 'Legacy instructions.',
        'status' => 'discontinued',
        'assessment' => null,
        'intervention' => null,
    ]);

    Livewire::actingAs($staff)->test(Prescriptions::class)
        ->call('editPrescription', $prescription->id)
        ->set('assessment', 'Updated assessment.')
        ->set('intervention', 'Updated intervention.')
        ->call('savePrescription')
        ->assertHasNoErrors()
        ->assertDontSee('discontinued')
        ->assertDontSee('Discontinue');

    expect($prescription->fresh())
        ->strength->toBe('100 mg')
        ->dosage->toBe('1 tablet')
        ->route->toBe('Oral')
        ->frequency->toBe('Once daily')
        ->duration->toBe('5 days')
        ->instructions->toBe('Legacy instructions.')
        ->status->toBe('discontinued')
        ->assessment->toBe('Updated assessment.')
        ->intervention->toBe('Updated intervention.');
});

it('denies student accounts all internal workspaces while retaining their identity profile', function () {
    $student = User::factory()->create([
        'role' => User::ROLE_STUDENT,
    ]);
    $profile = StudentProfile::query()->create([
        'user_id' => $student->id,
        'school_id' => 'QC-2026-002',
        'first_name' => $student->first_name,
        'last_name' => $student->last_name,
        'year_level' => 'Second',
    ]);
    $clinicPatient = Patient::factory()->create([
        'first_name' => 'ClinicOnly',
        'last_name' => 'Record',
    ]);

    $this->actingAs($student)
        ->get('/practice')
        ->assertNotFound();

    $this->actingAs($student)->get(route('patients'))->assertForbidden();
    $this->actingAs($student)->get(route('appointments'))->assertForbidden();
    $this->actingAs($student)->get(route('prescriptions'))->assertForbidden();
    $this->actingAs($student)->get(route('super-admin.accounts'))->assertForbidden();
    $this->actingAs($student)->get(route('check-ins.index'))->assertForbidden();
    $this->actingAs($student)->get(route('physician.consultations'))->assertForbidden();

    expect($profile->fresh()->school_id)->toBe('QC-2026-002')
        ->and($clinicPatient->fresh())->not->toBeNull();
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

it('stores student school identity and verification data for admin review', function () {
    $student = User::factory()->create(['role' => User::ROLE_STUDENT]);
    $profile = StudentProfile::query()->create([
        'user_id' => $student->id,
        'school_id' => 'SYNTH-SCHOOL-002',
        'first_name' => 'Synthetic',
        'last_name' => 'Student',
        'year_level' => 'Second',
    ]);

    expect(Schema::hasTable('student_profiles'))->toBeTrue()
        ->and(Schema::hasColumn('users', 'school_id'))->toBeFalse()
        ->and($student->fresh()->studentProfile->is($profile))->toBeTrue();
});
