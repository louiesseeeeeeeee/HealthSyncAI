<?php

use App\Exceptions\ResendDeliveryException;
use App\Livewire\AdminUsers;
use App\Livewire\SuperAdmin\Accounts;
use App\Models\User;
use App\Notifications\AccountDecisionNotification;
use App\Notifications\NewStaffRegistrationNotification;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;
use Laravel\Jetstream\Jetstream;

test('registration screen can be rendered', function () {
    $response = $this->get('/register');

    $response->assertStatus(200)
        ->assertSee('Clinic Staff')
        ->assertSee('Student')
        ->assertSee('Admin');
})->skip(function () {
    return ! Features::enabled(Features::registration());
}, 'Registration support is not enabled.');

test('registration screen cannot be rendered if support is disabled', function () {
    $response = $this->get('/register');

    $response->assertStatus(404);
})->skip(function () {
    return Features::enabled(Features::registration());
}, 'Registration support is enabled.');

test('new users can register', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

    $response = $this->post('/register', [
        'first_name' => 'Test',
        'middle_name' => '',
        'last_name' => 'User',
        'email' => 'test@example.com',
        'role' => 'clinic_staff',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
    $this->assertDatabaseHas('users', [
        'email' => 'test@example.com',
        'role' => 'clinic_staff',
        'approval_status' => 'pending',
        'is_active' => false,
    ]);
    Notification::assertSentTo(
        $admin,
        NewStaffRegistrationNotification::class,
        fn (NewStaffRegistrationNotification $notification): bool => $notification->resendTemplateName() === 'new_staff_registration'
            && $notification->resendTemplateVariables($admin) === [
                'ADMIN_DASHBOARD_URL' => route('admin.accounts'),
                'REQUESTED_ROLE' => 'Clinic Staff',
                'REGISTRATION_DATE' => $notification->registeredAt,
                'APPLICANT_NAME' => $notification->staffName,
                'APPLICANT_EMAIL' => 'test@example.com',
            ],
    );
})->skip(function () {
    return ! Features::enabled(Features::registration());
}, 'Registration support is not enabled.');

test('registration completes when the administrator notification cannot be delivered', function () {
    User::factory()->create([
        'role' => User::ROLE_ADMIN,
        'approval_status' => User::APPROVAL_APPROVED,
        'is_active' => true,
    ]);

    Notification::shouldReceive('send')
        ->once()
        ->andThrow(new ResendDeliveryException('delivery unavailable'));

    Log::spy();

    $response = $this->post('/register', [
        'first_name' => 'Taylor',
        'middle_name' => '',
        'last_name' => 'Demo',
        'email' => 'taylor-demo@example.com',
        'role' => User::ROLE_CLINIC_STAFF,
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertRedirect(route('dashboard', absolute: false));
    $this->assertDatabaseHas('users', [
        'email' => 'taylor-demo@example.com',
        'role' => User::ROLE_CLINIC_STAFF,
        'approval_status' => User::APPROVAL_PENDING,
        'is_active' => false,
    ]);
    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => $message === 'New account application notification delivery failed.'
            && isset($context['user_id'], $context['exception'])
            && $context['exception'] === ResendDeliveryException::class);
})->skip(function () {
    return ! Features::enabled(Features::registration());
}, 'Registration support is not enabled.');

test('student applications require a school id and year level and remain pending for manual review', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

    $this->post('/register', [
        'first_name' => 'Jamie',
        'last_name' => 'Rivera',
        'email' => 'jamie-student@example.com',
        'role' => 'student',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertSessionHasErrors(['school_id', 'year_level']);
    $this->assertDatabaseMissing('users', ['email' => 'jamie-student@example.com']);

    $this->post('/register', [
        'first_name' => 'Jamie',
        'last_name' => 'Rivera',
        'email' => 'jamie-student@example.com',
        'role' => 'student',
        'school_id' => 'QC-2026-001',
        'year_level' => 'Third',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertRedirect(route('dashboard', absolute: false));

    $student = User::query()->where('email', 'jamie-student@example.com')->firstOrFail();
    expect($student->role)->toBe(User::ROLE_STUDENT)
        ->and($student->school_id)->toBe('QC-2026-001')
        ->and($student->year_level)->toBe('Third')
        ->and($student->school_id_verified_at)->toBeNull()
        ->and($student->approval_status)->toBe(User::APPROVAL_PENDING)
        ->and($student->is_active)->toBeFalse();

    Livewire\Livewire::actingAs($admin)->test(AdminUsers::class)
        ->call('acceptApplication', $student->id)
        ->assertStatus(422);

    Livewire\Livewire::actingAs($admin)->test(AdminUsers::class)
        ->call('verifyStudentSchoolId', $student->id)
        ->assertHasNoErrors();
    expect($student->fresh()->school_id_verified_by_user_id)->toBe($admin->id);

    Livewire\Livewire::actingAs($admin)->test(AdminUsers::class)
        ->call('acceptApplication', $student->id)
        ->assertHasNoErrors();

    expect($student->fresh()->approval_status)->toBe(User::APPROVAL_APPROVED)
        ->and($student->fresh()->is_active)->toBeTrue();

    Notification::assertSentTo(
        $student,
        AccountDecisionNotification::class,
        fn (AccountDecisionNotification $notification): bool => $notification->decision === 'accepted'
            && $notification->resendTemplateName() === 'student_account_approved'
            && $notification->resendTemplateVariables($student)['USER_ROLE'] === 'Student',
    );
    Notification::assertSentTo($admin, NewStaffRegistrationNotification::class, fn (
        NewStaffRegistrationNotification $notification,
    ): bool => $notification->staffRole === 'Student'
        && $notification->resendTemplateName() === 'new_student_registration'
        && $notification->resendTemplateVariables($admin)['REQUESTED_ROLE'] === 'Student');

    Livewire\Livewire::actingAs($admin)->test(AdminUsers::class)
        ->call('editUser', $student->id)
        ->set('firstName', 'Jamie Updated')
        ->set('schoolId', 'QC-2026-101')
        ->call('saveUser')
        ->assertHasNoErrors();

    expect($student->fresh())
        ->first_name->toBe('Jamie Updated')
        ->school_id->toBe('QC-2026-101')
        ->school_id_verified_at->toBeNull()
        ->school_id_verified_by_user_id->toBeNull()
        ->approval_status->toBe(User::APPROVAL_PENDING)
        ->is_active->toBeFalse();
})->skip(function () {
    return ! Features::enabled(Features::registration());
}, 'Registration support is not enabled.');

test('student applications reject duplicate school ids and unsupported year levels', function () {
    User::factory()->create([
        'role' => User::ROLE_STUDENT,
        'school_id' => 'QC-2026-002',
    ]);

    $this->post('/register', [
        'first_name' => 'Jordan',
        'last_name' => 'Reyes',
        'email' => 'jordan-student@example.com',
        'role' => User::ROLE_STUDENT,
        'school_id' => 'QC-2026-002',
        'year_level' => 'Sixth',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertSessionHasErrors(['school_id', 'year_level']);

    $this->assertDatabaseMissing('users', ['email' => 'jordan-student@example.com']);
})->skip(function () {
    return ! Features::enabled(Features::registration());
}, 'Registration support is not enabled.');

test('administrator applicants remain pending until a super admin approves them', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $this->post('/register', [
        'first_name' => 'Jamie',
        'last_name' => 'Rivera',
        'email' => 'jamie-admin@example.com',
        'role' => 'admin',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertRedirect(route('dashboard', absolute: false));

    $applicant = User::query()->where('email', 'jamie-admin@example.com')->firstOrFail();
    expect($applicant->role)->toBe(User::ROLE_ADMIN)
        ->and($applicant->approval_status)->toBe(User::APPROVAL_PENDING)
        ->and($applicant->is_active)->toBeFalse();

    expect(fn () => Livewire\Livewire::actingAs($admin)->test(AdminUsers::class)
        ->call('acceptApplication', $applicant->id))
        ->toThrow(ModelNotFoundException::class);

    expect($applicant->fresh())
        ->approval_status->toBe(User::APPROVAL_PENDING)
        ->is_active->toBeFalse();

    Livewire\Livewire::actingAs($superAdmin)->test(Accounts::class)
        ->call('approveApplication', $applicant->id)
        ->assertHasNoErrors();

    expect($applicant->fresh()->approval_status)->toBe(User::APPROVAL_APPROVED)
        ->and($applicant->fresh()->is_active)->toBeTrue();
    Notification::assertSentTo(
        $applicant,
        AccountDecisionNotification::class,
        fn (AccountDecisionNotification $notification): bool => $notification->decision === 'accepted',
    );
});
