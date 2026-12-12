<?php

use App\Livewire\AccountProfile;
use App\Livewire\AdminUsers;
use App\Livewire\UserPresence;
use App\Models\ProfileChangeRequest;
use App\Models\StudentProfile;
use App\Models\User;
use App\Notifications\AccountProfileChangeDecisionNotification;
use App\Support\ClinicTime;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Jetstream\Http\Livewire\UpdateProfileInformationForm;
use Livewire\Livewire;

test('current profile information is available', function () {
    $this->actingAs($user = User::factory()->create());

    $component = Livewire::test(UpdateProfileInformationForm::class);

    expect($component->state['name'])->toEqual($user->name);
    expect($component->state['email'])->toEqual($user->email);
});

test('email verification remains optional for super admins and visible for other unverified roles', function () {
    $superAdmin = User::factory()->unverified()->create([
        'role' => User::ROLE_SUPER_ADMIN,
    ]);
    $staff = User::factory()->unverified()->create([
        'role' => User::ROLE_CLINIC_STAFF,
    ]);

    Livewire::actingAs($superAdmin)->test(UpdateProfileInformationForm::class)
        ->assertDontSee('Your email address is unverified.')
        ->assertDontSee('Click here to re-send the verification email.');

    Livewire::actingAs($staff)->test(UpdateProfileInformationForm::class)
        ->assertSee('Your email address is unverified.')
        ->assertSee('Click here to re-send the verification email.');
});

test('profile information can be updated', function () {
    $this->actingAs($user = User::factory()->create());

    Livewire::test(UpdateProfileInformationForm::class)
        ->set('state', ['name' => 'Test Name', 'email' => 'test@example.com'])
        ->call('updateProfileInformation');

    expect($user->fresh())
        ->name->toEqual('Test Name')
        ->email->toEqual('test@example.com');
});

test('users can upload profile photos and authorized users can view them privately', function () {
    Storage::fake('profile-photos');
    $staff = User::factory()->create();

    Livewire::actingAs($staff)->test(AccountProfile::class)
        ->set('photo', UploadedFile::fake()->image('profile.png'))
        ->call('saveProfilePhoto')
        ->assertHasNoErrors()
        ->assertSee('Your profile photo was updated.');

    $photoPath = $staff->fresh()->profile_photo_path;
    expect($photoPath)->not->toBeNull();
    Storage::disk('profile-photos')->assertExists($photoPath);
    Storage::disk('public')->assertMissing($photoPath);

    $photoResponse = $this->actingAs(User::factory()->create())
        ->get(route('profile-photos.show', $staff))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($photoResponse->headers->get('Cache-Control'))
        ->toContain('private')
        ->toContain('no-store');

    $this->actingAs(User::factory()->create([
        'role' => User::ROLE_DISABLED,
        'is_active' => false,
    ]))->get(route('profile-photos.show', $staff))
        ->assertForbidden();

    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $this->actingAs($superAdmin)
        ->get(route('super-admin.account-details'))
        ->assertSee(route('profile-photos.show', $staff), false);
});

test('users can remove their profile photo and invalid files are rejected', function () {
    Storage::fake('profile-photos');
    $user = User::factory()->create();
    $profile = Livewire::actingAs($user)->test(AccountProfile::class)
        ->set('photo', UploadedFile::fake()->image('profile.png'))
        ->call('saveProfilePhoto')
        ->assertHasNoErrors();
    $photoPath = $user->fresh()->profile_photo_path;

    $profile->call('removeProfilePhoto')
        ->assertHasNoErrors()
        ->assertSee('Your profile photo was removed.');

    expect($user->fresh()->profile_photo_path)->toBeNull();
    Storage::disk('profile-photos')->assertMissing($photoPath);

    Livewire::actingAs($user)->test(AccountProfile::class)
        ->set('photo', UploadedFile::fake()->create('not-an-image.txt', 10, 'text/plain'))
        ->call('saveProfilePhoto')
        ->assertHasErrors(['photo']);
});

test('the profile page uses the approval-aware account editor', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('profile.show'))
        ->assertOk()
        ->assertSee('Personal information')
        ->assertSee('Save profile')
        ->assertSee('require Super Admin approval')
        ->assertDontSee('Delete Account')
        ->assertSee('Edit profile')
        ->assertSee('Close')
        ->assertSee('workspace-role-badge')
        ->assertDontSee('Account status:')
        ->assertSee('world-citi-colleges-logo.png')
        ->assertSee('href="'.route('dashboard').'"', false);
});

it('shows Super Admins a timestamped list of recently active accounts', function () {
    $this->travelTo('2026-12-06 09:00:00');
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $activeStaff = User::factory()->create([
        'role' => User::ROLE_CLINIC_STAFF,
        'last_seen_at' => now()->subSeconds(30),
    ]);
    $inactiveStaff = User::factory()->create([
        'role' => User::ROLE_CLINIC_STAFF,
        'last_seen_at' => now()->subMinutes(3),
    ]);

    Livewire::actingAs($superAdmin)->test(AdminUsers::class)
        ->assertSee('Currently active')
        ->assertSee($activeStaff->name)
        ->assertSee(ClinicTime::formatSystemTimestamp($activeStaff->last_seen_at, 'M j, Y g:i:s A'))
        ->assertDontSee(ClinicTime::formatSystemTimestamp($inactiveStaff->last_seen_at, 'M j, Y g:i:s A'));
});

it('refreshes the signed-in clinic user presence heartbeat', function () {
    $this->travelTo('2026-12-06 09:00:00');
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    Livewire::actingAs($staff)->test(UserPresence::class)
        ->call('heartbeat')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('users', [
        'id' => $staff->id,
        'last_seen_at' => '2026-12-06 09:00:00',
    ]);
});

test('clinic staff profile updates wait for Super Admin approval and preserve their role', function () {
    $staff = User::factory()->create([
        'first_name' => 'Casey',
        'middle_name' => 'Marie',
        'last_name' => 'Santos',
        'name' => 'Casey Marie Santos',
        'email' => 'casey@example.com',
        'role' => User::ROLE_CLINIC_STAFF,
    ]);

    Livewire::actingAs($staff)->test(AccountProfile::class)
        ->set('firstName', 'Casey')
        ->set('middleName', 'M.')
        ->set('lastName', 'Santos')
        ->set('email', 'casey.new@example.com')
        ->set('role', User::ROLE_ADMIN)
        ->call('saveProfile')
        ->assertHasNoErrors();

    $request = ProfileChangeRequest::query()->where('user_id', $staff->id)->firstOrFail();
    expect($staff->fresh())
        ->name->toBe('Casey Marie Santos')
        ->email->toBe('casey@example.com')
        ->role->toBe(User::ROLE_CLINIC_STAFF);
    expect($request->status)->toBe(ProfileChangeRequest::STATUS_PENDING);
    expect($request->changes)->toBe([
        'middle_name' => 'M.',
        'email' => 'casey.new@example.com',
    ]);
});

test('a super admin can approve profile changes and the applicant is notified', function () {
    Notification::fake();
    $staff = User::factory()->create([
        'first_name' => 'Casey',
        'middle_name' => null,
        'last_name' => 'Santos',
        'name' => 'Casey Santos',
        'email' => 'casey@example.com',
    ]);
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $request = ProfileChangeRequest::factory()->create([
        'user_id' => $staff->id,
        'changes' => [
            'first_name' => 'Casey',
            'middle_name' => 'Marie',
            'last_name' => 'Santos',
            'email' => 'casey.new@example.com',
        ],
    ]);

    Livewire::actingAs($superAdmin)->test(AdminUsers::class)
        ->assertSee('Profile change requests')
        ->assertSee('casey@example.com')
        ->call('approveProfileChange', $request->id)
        ->assertHasNoErrors();

    expect($staff->fresh())
        ->name->toBe('Casey Marie Santos')
        ->email->toBe('casey.new@example.com')
        ->role->toBe(User::ROLE_CLINIC_STAFF);
    expect($request->fresh()->status)->toBe(ProfileChangeRequest::STATUS_APPROVED);
    Notification::assertSentTo($staff, AccountProfileChangeDecisionNotification::class, fn ($notification) => $notification->decision === 'approved');
});

test('approved student name changes update the linked profile and preserve school ID verification', function () {
    Notification::fake();
    $student = User::factory()->create([
        'role' => User::ROLE_STUDENT,
        'first_name' => 'Jamie',
        'middle_name' => null,
        'last_name' => 'Rivera',
        'name' => 'Jamie Rivera',
    ]);
    $studentProfile = StudentProfile::query()->create([
        'user_id' => $student->id,
        'school_id' => 'SYNTH-STUDENT-201',
        'first_name' => 'Jamie',
        'last_name' => 'Rivera',
        'year_level' => 'Third',
        'verification_status' => StudentProfile::VERIFICATION_VERIFIED,
        'verified_at' => '2026-12-01 09:00:00',
    ]);
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $request = ProfileChangeRequest::factory()->create([
        'user_id' => $student->id,
        'changes' => [
            'first_name' => 'Jamie Updated',
            'last_name' => 'Rivera',
        ],
    ]);

    Livewire::actingAs($superAdmin)->test(AdminUsers::class)
        ->call('approveProfileChange', $request->id)
        ->assertHasNoErrors();

    expect($studentProfile->fresh())
        ->first_name->toBe('Jamie Updated')
        ->school_id->toBe('SYNTH-STUDENT-201')
        ->verified_at->not->toBeNull()
        ->verification_status->toBe(StudentProfile::VERIFICATION_VERIFIED);
});

test('a super admin can reject a profile request without changing account data', function () {
    Notification::fake();
    $staff = User::factory()->create([
        'name' => 'Casey Santos',
        'first_name' => 'Casey',
        'last_name' => 'Santos',
        'email' => 'casey@example.com',
    ]);
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $request = ProfileChangeRequest::factory()->create([
        'user_id' => $staff->id,
        'changes' => [
            'first_name' => 'Casey',
            'last_name' => 'Santos',
            'email' => 'new.casey@example.com',
        ],
    ]);

    Livewire::actingAs($superAdmin)->test(AdminUsers::class)
        ->call('rejectProfileChange', $request->id)
        ->assertHasNoErrors();

    expect($staff->fresh()->email)->toBe('casey@example.com');
    expect($request->fresh()->status)->toBe(ProfileChangeRequest::STATUS_REJECTED);
    Notification::assertSentTo($staff, AccountProfileChangeDecisionNotification::class, fn ($notification) => $notification->decision === 'rejected');
});

test('an administrator profile and role edit takes effect immediately without a request', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
        'first_name' => 'Casey',
        'middle_name' => 'Marie',
        'last_name' => 'Santos',
        'name' => 'Casey Marie Santos',
    ]);

    Livewire::actingAs($admin)->test(AccountProfile::class)
        ->set('firstName', 'Casey')
        ->set('middleName', '')
        ->set('lastName', 'Santos')
        ->set('email', $admin->email)
        ->set('role', User::ROLE_CLINIC_STAFF)
        ->call('saveProfile')
        ->assertHasNoErrors();

    expect($admin->fresh())
        ->name->toBe('Casey Santos')
        ->role->toBe(User::ROLE_CLINIC_STAFF);
    $this->assertDatabaseCount('profile_change_requests', 0);
});
