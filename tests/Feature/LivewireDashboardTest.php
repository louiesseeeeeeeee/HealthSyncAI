<?php

use App\Livewire\CheckIns;
use App\Models\Appointment;
use App\Models\CheckIn;
use App\Models\Patient;
use App\Models\PatientIdentity;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\SecurityEventRecorder;
use App\Support\ClinicTime;
use Livewire\Livewire;

it('renders role-specific clinic dashboard links', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('Good morning, '.$user->first_name)
        ->assertSee('Patient check-in review')
        ->assertSee('AI assistant')
        ->assertSee('Toggle navigation')
        ->assertSee('aria-controls="clinical-navigation"', false)
        ->assertSee('Edit profile')
        ->assertSee('href="'.route('profile.show').'"', false)
        ->assertSee('href="'.route('dashboard').'"', false)
        ->assertSee('href="'.route('patients').'"', false)
        ->assertSee('href="'.route('appointments').'"', false)
        ->assertSee('href="'.route('prescriptions').'"', false)
        ->assertSee('href="'.route('check-ins.index').'"', false)
        ->assertSee('Clinic operations')
        ->assertSee('Patient care')
        ->assertDontSee('href="'.route('patient-check-in.qr').'"', false)
        ->assertDontSee('User accounts')
        ->assertDontSee('href="'.route('super-admin.dashboard').'"', false)
        ->assertDontSee('href="'.route('physician.consultations').'"', false)
        ->assertDontSee('Laboratory')
        ->assertDontSee('Medical Records');
});

it('shows pending account status without exposing clinic workspace data', function () {
    $pendingStaff = User::factory()->unverified()->create([
        'role' => User::ROLE_CLINIC_STAFF,
        'approval_status' => User::APPROVAL_PENDING,
    ]);

    $this->actingAs($pendingStaff)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Your application is awaiting review')
        ->assertDontSee('Patient check-in review')
        ->assertDontSee('Patient records');
});

it('denies approved students access to a clinic workspace', function () {
    $student = User::factory()->create(['role' => User::ROLE_STUDENT]);

    $this->actingAs($student)
        ->get(route('dashboard'))
        ->assertForbidden();
});

it('organizes administrator navigation around its available account and clinic modules', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Clinic overview')
        ->assertSee('Administration')
        ->assertSee('Clinic operations')
        ->assertSee('Patient care')
        ->assertDontSee('User accounts')
        ->assertSee('href="'.route('patient-identities').'"', false)
        ->assertSee('href="'.route('check-ins.index').'"', false)
        ->assertSee('href="'.route('appointments').'"', false)
        ->assertSee('href="'.route('patients').'"', false)
        ->assertSee('href="'.route('medical-records').'"', false)
        ->assertSee('href="'.route('prescriptions').'"', false)
        ->assertSee('aria-current="page"', false)
        ->assertDontSee('href="'.route('super-admin.dashboard').'"', false)
        ->assertDontSee('href="'.route('physician.consultations').'"', false);
});

it('gives physicians a consultation-only sidebar with profile access', function () {
    $physician = User::factory()->create(['role' => User::ROLE_PHYSICIAN]);

    $this->actingAs($physician)
        ->get(route('physician.consultations'))
        ->assertOk()
        ->assertSee('Physician / Dentist')
        ->assertSee('Assigned consultations')
        ->assertSee('Toggle navigation')
        ->assertSee('aria-controls="clinical-navigation"', false)
        ->assertSee('aria-current="page"', false)
        ->assertSee('href="'.route('profile.show').'"', false)
        ->assertSee('action="'.route('logout').'"', false)
        ->assertDontSee('href="'.route('patients').'"', false)
        ->assertDontSee('href="'.route('appointments').'"', false)
        ->assertDontSee('href="'.route('prescriptions').'"', false)
        ->assertDontSee('User accounts')
        ->assertDontSee('href="'.route('super-admin.dashboard').'"', false);
});

it('uses the Manila calendar date for dashboard totals and display', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();
    Appointment::factory()->for($patient)->create([
        'scheduled_at' => '2026-12-07 09:00:00',
    ]);
    Appointment::factory()->for($patient)->create([
        'scheduled_at' => '2026-12-06 23:59:00',
    ]);
    $todayQueueEntry = CheckIn::factory()->create([
        'status' => 'registered',
        'check_in_date' => '2026-12-07',
        'queue_number' => 1,
    ]);
    CheckIn::factory()->create([
        'status' => 'registered',
        'check_in_date' => '2026-12-06',
        'queue_number' => 2,
    ]);
    $this->travelTo(new DateTimeImmutable('2026-12-06T16:30:00+00:00'));

    $this->actingAs($staff)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('<time datetime="2026-12-07">Monday, 07 December 2026</time>', false)
        ->assertViewHas('stats', fn (array $stats): bool => $stats["Today's appointments"] === 1)
        ->assertViewHas('todayQueue', fn ($queue): bool => $queue->modelKeys() === [$todayQueueEntry->id]);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->set('statusFilter', 'queue')
        ->assertViewHas('checkIns', fn ($checkIns): bool => $checkIns->getCollection()->modelKeys() === [$todayQueueEntry->id]);
});

it('opens the live queue from its dashboard link', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();
    $queueEntry = CheckIn::factory()->for($patient)->create([
        'status' => 'registered',
        'check_in_date' => ClinicTime::today()->toDateString(),
        'queue_number' => 3,
    ]);

    $this->actingAs($staff)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('href="'.route('patients.show', $patient).'"', false)
        ->assertSee('Open patient record');

    $this->actingAs($staff)
        ->get(route('check-ins.index', ['statusFilter' => 'queue']))
        ->assertSee('Live queue')
        ->assertSee($patient->full_name)
        ->assertSee('#003');

    expect($queueEntry->fresh()->status)->toBe('registered');
});

it('renders the mobile navigation toggle on clinic workspace pages', function () {
    $staff = User::factory()->create();

    $this->actingAs($staff)
        ->get(route('patients'))
        ->assertSee('Toggle navigation')
        ->assertSee('aria-controls="clinical-navigation"', false)
        ->assertSee('x-data="{ mobileNavigationOpen: false }"', false);
});

it('allows clinic staff to open the profile editor from their sidebar name', function () {
    $staff = User::factory()->create();

    $this->actingAs($staff)
        ->get('/dashboard')
        ->assertSee('aria-label="Edit profile for '.htmlspecialchars($staff->name, ENT_QUOTES, 'UTF-8').'"', false)
        ->assertSee('href="'.route('profile.show').'"', false);

    $this->get(route('profile.show'))
        ->assertOk()
        ->assertSee('Personal information')
        ->assertSee('Save profile')
        ->assertSee('Changes to your name or email require Super Admin approval.');
});

it('directs people seeking accounts to the Super Admin', function () {
    $this->post('/register', [
        'first_name' => 'Casey',
        'last_name' => 'Santos',
        'email' => 'casey@example.com',
        'role' => 'clinic_staff',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertMethodNotAllowed();

    $this->assertDatabaseMissing('users', ['email' => 'casey@example.com']);
    $this->get('/register')
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', 'HealthSyncAI accounts can only be created by a Super Admin. Contact your Super Admin for access.');
});

it('gives administrators clinic overview totals without patient queue details', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('Clinic overview')
        ->assertDontSee('Manage accounts')
        ->assertSee('AI assistant')
        ->assertSee('Patient records and queue details remain restricted')
        ->assertDontSee('Patient check-in review');
});

it('shows administrators aggregate student, employee, and queue summaries with recent staff activity', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $studentIdentity = PatientIdentity::factory()->create([
        'identity_type' => 'student',
        'identity_verified_at' => now(),
    ]);
    PatientIdentity::factory()->create([
        'identity_type' => 'employee',
        'identity_verified_at' => null,
    ]);
    CheckIn::factory()->create([
        'patient_id' => Patient::factory(),
        'status' => 'registered',
        'check_in_date' => ClinicTime::today()->toDateString(),
        'queue_number' => 1,
    ]);
    app(SecurityEventRecorder::class)->record(
        SecurityEvent::PATIENT_CREATED,
        actor: $staff,
        subject: (string) $studentIdentity->id,
        metadata: ['source' => 'patient_records'],
    );

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Recent activity')
        ->assertSee($staff->name)
        ->assertSee('Patient Created')
        ->assertViewHas('stats', fn (array $stats): bool => $stats['Student identities'] === 1
            && $stats['Verified student identities'] === 1
            && $stats['Employee identities'] === 1
            && $stats['Verified employee identities'] === 0
            && $stats['Active queue entries'] === 1);
});

it('does not provide a separate student workspace', function () {
    $student = User::factory()->create(['role' => User::ROLE_STUDENT]);

    $this->actingAs($student)
        ->get(route('dashboard'))
        ->assertForbidden();

    $this->actingAs($student)->get('/practice')->assertNotFound();
});
