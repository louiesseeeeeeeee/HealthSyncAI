<?php

use App\Actions\SuperAdmin\ProvisionAccount;
use App\Livewire\AdminUsers;
use App\Livewire\SuperAdmin\Accounts;
use App\Livewire\SuperAdmin\Dashboard;
use App\Models\SecurityEvent;
use App\Models\StudentProfile;
use App\Models\User;
use App\Notifications\AccountDecisionNotification;
use App\Policies\UserPolicy;
use App\Services\SecurityEventRecorder;
use App\Services\SystemMonitoringService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

it('allows active super admins to open the dedicated oversight pages', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

    $this->actingAs($superAdmin)
        ->get(route('super-admin.dashboard'))
        ->assertOk()
        ->assertSee('Super Admin dashboard')
        ->assertSee('Access management')
        ->assertSee('System operations')
        ->assertSee('href="'.route('super-admin.accounts').'"', false)
        ->assertSee('href="'.route('super-admin.monitoring').'"', false)
        ->assertSee('href="'.route('super-admin.security').'"', false)
        ->assertSee('href="'.route('profile.show').'"', false)
        ->assertDontSee('href="'.route('patient-check-in.qr').'"', false)
        ->assertDontSee('href="'.route('patients').'"', false)
        ->assertDontSee('href="'.route('appointments').'"', false)
        ->assertDontSee('href="'.route('physician.consultations').'"', false);

    $this->actingAs($superAdmin)
        ->get(route('super-admin.accounts'))
        ->assertOk()
        ->assertSee('Accounts and roles');

    $this->actingAs($superAdmin)
        ->get(route('super-admin.account-details'))
        ->assertOk()
        ->assertSee('Account details and profile reviews');

    $this->actingAs($superAdmin)
        ->get(route('super-admin.monitoring'))
        ->assertOk()
        ->assertSee('Backup monitoring')
        ->assertSee('not configured');

    $this->actingAs($superAdmin)
        ->get(route('super-admin.security'))
        ->assertOk()
        ->assertSee('Security Center');
});

it('forbids administrators, clinic staff, and students from super admin pages and components', function () {
    $ordinaryUsers = collect([
        User::factory()->create(['role' => User::ROLE_ADMIN]),
        User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]),
        User::factory()->create(['role' => User::ROLE_STUDENT]),
    ]);

    foreach ($ordinaryUsers as $user) {
        $this->actingAs($user)->get(route('super-admin.dashboard'))->assertForbidden();
    }

    Livewire::actingAs($ordinaryUsers->first())->test(Dashboard::class)->assertForbidden();
});

it('does not open super admin pages for an inactive super admin', function () {
    $superAdmin = User::factory()->create([
        'role' => User::ROLE_SUPER_ADMIN,
        'is_active' => false,
    ]);

    $this->actingAs($superAdmin)
        ->get(route('super-admin.dashboard'))
        ->assertRedirect(route('dashboard'));
});

it('allows unverified super admins to log in and reach their workspace without verifying their email', function () {
    $superAdmin = User::factory()->unverified()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $admin = User::factory()->unverified()->create(['role' => User::ROLE_ADMIN]);

    $this->post(route('login'), [
        'email' => $superAdmin->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->get(route('dashboard'))->assertRedirect(route('super-admin.dashboard'));
    $this->get(route('super-admin.dashboard'))->assertOk()->assertSee('Super Admin dashboard');
    $this->actingAs($admin)
        ->get(route('super-admin.accounts'))
        ->assertForbidden();

    expect($superAdmin->fresh()->email_verified_at)->toBeNull();
});

it('sends email verification notifications only to super admins', function () {
    Notification::fake();
    $superAdmin = User::factory()->unverified()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $staff = User::factory()->unverified()->create(['role' => User::ROLE_CLINIC_STAFF]);

    $this->actingAs($superAdmin)->post(route('verification.send'))->assertRedirect();
    $this->actingAs($staff)->post(route('verification.send'))->assertRedirect();

    Notification::assertSentTo($superAdmin, VerifyEmail::class);
    Notification::assertNotSentTo($staff, VerifyEmail::class);
});

it('records successful super admin email verification in the security log', function () {
    $superAdmin = User::factory()->unverified()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(30),
        [
            'id' => $superAdmin->getKey(),
            'hash' => sha1($superAdmin->getEmailForVerification()),
        ],
    );

    $this->actingAs($superAdmin)
        ->get($verificationUrl)
        ->assertRedirect(route('super-admin.dashboard'))
        ->assertSessionHas('status', 'Email Verified Successfully.');

    expect($superAdmin->fresh()->hasVerifiedEmail())->toBeTrue();
    $this->assertDatabaseHas('security_events', [
        'event_type' => SecurityEvent::EMAIL_VERIFIED,
        'actor_user_id' => $superAdmin->id,
        'target_user_id' => $superAdmin->id,
    ]);
});

it('does not let ordinary roles access account management', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $otherAdmin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
        'approval_status' => User::APPROVAL_PENDING,
        'is_active' => false,
    ]);

    $this->actingAs($admin)
        ->get(route('super-admin.accounts'))
        ->assertForbidden();

    Livewire::actingAs($admin)->test(AdminUsers::class)->assertForbidden();
    Livewire::actingAs($admin)->test(Accounts::class)->assertForbidden();

    expect($otherAdmin->fresh())
        ->role->toBe(User::ROLE_ADMIN)
        ->approval_status->toBe(User::APPROVAL_PENDING)
        ->is_active->toBeFalse();
});

it('allows only active super admins to view, create, and update user accounts', function () {
    $target = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $policy = new UserPolicy;

    expect($policy->viewAny($superAdmin))->toBeTrue()
        ->and($policy->create($superAdmin))->toBeTrue()
        ->and($policy->update($superAdmin, $target))->toBeTrue();

    foreach ([
        User::ROLE_ADMIN,
        User::ROLE_PHYSICIAN,
        User::ROLE_CLINIC_STAFF,
        User::ROLE_STUDENT,
        'future_internal_role',
    ] as $role) {
        $user = User::factory()->create(['role' => $role]);

        expect($policy->viewAny($user))->toBeFalse()
            ->and($policy->create($user))->toBeFalse()
            ->and($policy->update($user, $target))->toBeFalse();
    }

    $inactiveSuperAdmin = User::factory()->create([
        'role' => User::ROLE_SUPER_ADMIN,
        'is_active' => false,
    ]);
    expect($policy->viewAny($inactiveSuperAdmin))->toBeFalse()
        ->and($policy->create($inactiveSuperAdmin))->toBeFalse()
        ->and($policy->update($inactiveSuperAdmin, $target))->toBeFalse();
});

it('lets only a super admin create accounts and leaves new accounts pending', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $input = [
        'first_name' => 'Taylor',
        'middle_name' => '',
        'last_name' => 'Rivera',
        'email' => 'taylor.rivera@example.test',
        'role' => User::ROLE_CLINIC_STAFF,
        'school_id' => '',
        'year_level' => '',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ];

    expect(fn () => app(ProvisionAccount::class)->create($admin, $input))
        ->toThrow(AuthorizationException::class);
    $this->assertDatabaseMissing('users', ['email' => $input['email']]);

    Livewire::actingAs($superAdmin)->test(Accounts::class)
        ->set('firstName', 'Taylor')
        ->set('lastName', 'Rivera')
        ->set('email', $input['email'])
        ->set('role', User::ROLE_CLINIC_STAFF)
        ->set('password', $input['password'])
        ->set('passwordConfirmation', $input['password_confirmation'])
        ->call('createAccount')
        ->assertHasNoErrors()
        ->assertSee('Account created as pending');

    $this->assertDatabaseHas('users', [
        'email' => $input['email'],
        'role' => User::ROLE_CLINIC_STAFF,
        'approval_status' => User::APPROVAL_PENDING,
        'is_active' => false,
    ]);
});

it('does not offer or create student accounts from the add-account role selector', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    Livewire::actingAs($superAdmin)->test(Accounts::class)
        ->assertDontSee('value="student"', false)
        ->set('firstName', 'Jamie')
        ->set('lastName', 'Rivera')
        ->set('email', 'jamie.student@example.test')
        ->set('role', User::ROLE_STUDENT)
        ->set('password', 'Password123!')
        ->set('passwordConfirmation', 'Password123!')
        ->call('createAccount')
        ->assertHasErrors(['role']);

    $this->assertDatabaseMissing('users', ['email' => 'jamie.student@example.test']);
});

it('lists and manages existing future-role accounts without allowing self role changes', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $futureRoleUser = User::factory()->create(['role' => 'future_internal_role']);
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    Livewire::actingAs($superAdmin)->test(Accounts::class)
        ->assertSee($futureRoleUser->email)
        ->call('changeRole', $futureRoleUser->id, User::ROLE_CLINIC_STAFF)
        ->assertHasNoErrors();

    expect($futureRoleUser->fresh()->role)->toBe(User::ROLE_CLINIC_STAFF);

    Livewire::actingAs($superAdmin)->test(Accounts::class)
        ->call('changeRole', $superAdmin->id, User::ROLE_CLINIC_STAFF)
        ->assertForbidden();
    expect($superAdmin->fresh()->role)->toBe(User::ROLE_SUPER_ADMIN);

    Livewire::actingAs($superAdmin)->test(Accounts::class)
        ->call('changeRole', $staff->id, User::ROLE_SUPER_ADMIN)
        ->assertHasErrors(['role']);
    expect($staff->fresh()->role)->toBe(User::ROLE_CLINIC_STAFF);
});

it('keeps the public registration endpoint unavailable and links users to the super admin workflow', function () {
    $this->get(route('register'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', 'HealthSyncAI accounts can only be created by a Super Admin. Contact your Super Admin for access.');

    $this->post(route('register'), [
        'first_name' => 'Unauthorized',
        'last_name' => 'Applicant',
        'email' => 'unauthorized@example.test',
        'role' => User::ROLE_ADMIN,
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertMethodNotAllowed();

    $this->assertDatabaseMissing('users', ['email' => 'unauthorized@example.test']);
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Need an account? Contact your Super Admin.')
        ->assertDontSee('Create an account');
});

it('records role changes made by a super admin and rejects super admin self-provisioning through account controls', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    $component = Livewire::actingAs($superAdmin)->test(Accounts::class);
    $component->call('changeRole', $staff->id, User::ROLE_ADMIN)->assertHasNoErrors();

    expect($staff->fresh()->role)->toBe(User::ROLE_ADMIN);
    $event = SecurityEvent::query()->where('event_type', SecurityEvent::ACCOUNT_ROLE_CHANGED)->sole();
    expect($event->actor_user_id)->toBe($superAdmin->id)
        ->and($event->target_user_id)->toBe($staff->id)
        ->and($event->metadata)->toBe([
            'from_role' => User::ROLE_CLINIC_STAFF,
            'to_role' => User::ROLE_ADMIN,
        ]);

    $component->call('changeRole', $staff->id, User::ROLE_SUPER_ADMIN)
        ->assertHasErrors(['role']);

    expect($staff->fresh()->role)->toBe(User::ROLE_ADMIN)
        ->and(SecurityEvent::query()->where('event_type', SecurityEvent::ACCOUNT_ROLE_CHANGED)->count())->toBe(1);
});

it('lets a super admin promote approved clinic staff to physician and audit the change', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    Livewire::actingAs($superAdmin)->test(Accounts::class)
        ->call('changeRole', $staff->id, User::ROLE_PHYSICIAN)
        ->assertHasNoErrors()
        ->assertSee('Physician');

    expect($staff->fresh()->role)->toBe(User::ROLE_PHYSICIAN);
    $event = SecurityEvent::query()->where('event_type', SecurityEvent::ACCOUNT_ROLE_CHANGED)->sole();
    expect($event->actor_user_id)->toBe($superAdmin->id)
        ->and($event->target_user_id)->toBe($staff->id)
        ->and($event->metadata)->toBe([
            'from_role' => User::ROLE_CLINIC_STAFF,
            'to_role' => User::ROLE_PHYSICIAN,
        ]);
});

it('deactivates accounts atomically with an audit record', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    Livewire::actingAs($superAdmin)->test(Accounts::class)
        ->call('toggleAccount', $staff->id)
        ->assertHasNoErrors();

    expect($staff->fresh()->is_active)->toBeFalse();
    $event = SecurityEvent::query()->where('event_type', SecurityEvent::ACCOUNT_DEACTIVATED)->sole();
    expect($event->actor_user_id)->toBe($superAdmin->id)
        ->and($event->target_user_id)->toBe($staff->id)
        ->and($event->metadata)->toBe(['is_active' => false]);
});

it('requires a recorded school id review before a super admin can approve a student', function () {
    Notification::fake();
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $student = User::factory()->create([
        'role' => User::ROLE_STUDENT,
        'approval_status' => User::APPROVAL_PENDING,
        'is_active' => false,
    ]);
    StudentProfile::query()->create([
        'user_id' => $student->id,
        'school_id' => 'QC-2026-004',
        'first_name' => $student->first_name,
        'last_name' => $student->last_name,
        'year_level' => 'First',
    ]);

    Livewire::actingAs($superAdmin)->test(Accounts::class)
        ->call('approveApplication', $student->id)
        ->assertStatus(422);

    expect($student->fresh())
        ->approval_status->toBe(User::APPROVAL_PENDING)
        ->is_active->toBeFalse();
    expect(SecurityEvent::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('approves a verified application and records the decision before notifying the applicant', function () {
    Notification::fake();
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $staff = User::factory()->create([
        'role' => User::ROLE_CLINIC_STAFF,
        'approval_status' => User::APPROVAL_PENDING,
        'is_active' => false,
    ]);

    Livewire::actingAs($superAdmin)->test(Accounts::class)
        ->call('approveApplication', $staff->id)
        ->assertHasNoErrors();

    expect($staff->fresh())
        ->approval_status->toBe(User::APPROVAL_APPROVED)
        ->is_active->toBeTrue();
    expect(SecurityEvent::query()->where('event_type', SecurityEvent::APPLICATION_APPROVED)->sole()->actor_user_id)
        ->toBe($superAdmin->id);
    Notification::assertSentTo($staff, AccountDecisionNotification::class);
});

it('records authentication activity without storing a plain login identifier', function () {
    $user = User::factory()->create();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->post('/logout');
    $this->assertGuest();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $success = SecurityEvent::query()->where('event_type', SecurityEvent::LOGIN_SUCCEEDED)->sole();
    expect($success->actor_user_id)->toBe($user->id);
    expect(SecurityEvent::query()->where('event_type', SecurityEvent::LOGGED_OUT)->sole()->actor_user_id)
        ->toBe($user->id);

    $failed = SecurityEvent::query()->where('event_type', SecurityEvent::LOGIN_FAILED)->sole();
    expect($failed->subject_fingerprint)->toBe(hash_hmac('sha256', mb_strtolower($user->email), config('app.key')))
        ->and($failed->toArray())->not->toHaveKey('password');
});

it('records only approved metadata and marks unconnected infrastructure signals unavailable', function () {
    app(SecurityEventRecorder::class)->record(
        SecurityEvent::LOGIN_FAILED,
        subject: 'Unknown.User@example.com',
        metadata: [
            'source' => 'login_form',
            'password' => 'must-not-be-recorded',
        ],
    );
    $storedEvent = SecurityEvent::query()->sole();

    expect($storedEvent->subject_fingerprint)->toBe(hash_hmac(
        'sha256',
        'unknown.user@example.com',
        config('app.key'),
    ));
    expect($storedEvent->metadata)->toBe(['source' => 'login_form']);

    $snapshot = app(SystemMonitoringService::class)->snapshot();
    expect($snapshot['database']['status'])->toBe('healthy')
        ->and($snapshot['backups']['status'])->toBe('unavailable')
        ->and($snapshot['infrastructure']['status'])->toBe('unavailable');
});

it('does not render a login identifier fingerprint in the security center', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    app(SecurityEventRecorder::class)->record(
        SecurityEvent::LOGIN_FAILED,
        subject: 'private.identifier@example.com',
    );

    $fingerprint = SecurityEvent::query()->sole()->subject_fingerprint;
    $this->actingAs($superAdmin)
        ->get(route('super-admin.security'))
        ->assertOk()
        ->assertSee('Login Failed')
        ->assertDontSee($fingerprint);
});

it('prevents ordinary administrators from changing a clinic staff role through the profile editor', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    Livewire::actingAs($admin)->test(AdminUsers::class)
        ->assertForbidden();

    expect($staff->fresh()->role)->toBe(User::ROLE_CLINIC_STAFF)
        ->and(SecurityEvent::query()->count())->toBe(0);
});

it('allows super admins to create super admin and dentist accounts but not student accounts from the role selector', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $accountForm = Livewire::actingAs($superAdmin)->test(Accounts::class)
        ->assertSee('Super Admin')
        ->assertSee('Dentist')
        ->assertDontSee('value="student"', false);

    foreach ([
        [User::ROLE_SUPER_ADMIN, 'additional.superadmin@example.test'],
        [User::ROLE_DENTIST, 'dentist.account@example.test'],
    ] as [$role, $email]) {
        Livewire::actingAs($superAdmin)->test(Accounts::class)
            ->set('firstName', 'Taylor')
            ->set('lastName', 'Rivera')
            ->set('email', $email)
            ->set('role', $role)
            ->set('password', 'Password123!')
            ->set('passwordConfirmation', 'Password123!')
            ->call('createAccount')
            ->assertHasNoErrors();

        $createdAccount = User::query()->where('email', $email)->firstOrFail();
        expect($createdAccount->role)->toBe($role)
            ->and($createdAccount->approval_status)->toBe(User::APPROVAL_PENDING)
            ->and($createdAccount->is_active)->toBeFalse();
    }

    $accountForm->set('firstName', 'Student')
        ->set('lastName', 'Applicant')
        ->set('email', 'student.dropdown@example.test')
        ->set('role', User::ROLE_STUDENT)
        ->set('password', 'Password123!')
        ->set('passwordConfirmation', 'Password123!')
        ->call('createAccount')
        ->assertHasErrors(['role']);

    $this->assertDatabaseMissing('users', ['email' => 'student.dropdown@example.test']);
});
