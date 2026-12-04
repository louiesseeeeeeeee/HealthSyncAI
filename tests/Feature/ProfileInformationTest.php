<?php

use App\Livewire\AccountProfile;
use App\Livewire\AdminUsers;
use App\Models\ProfileChangeRequest;
use App\Models\User;
use App\Notifications\AccountProfileChangeDecisionNotification;
use Illuminate\Support\Facades\Notification;
use Laravel\Jetstream\Http\Livewire\UpdateProfileInformationForm;
use Livewire\Livewire;

test('current profile information is available', function () {
    $this->actingAs($user = User::factory()->create());

    $component = Livewire::test(UpdateProfileInformationForm::class);

    expect($component->state['name'])->toEqual($user->name);
    expect($component->state['email'])->toEqual($user->email);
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

test('the profile page uses the approval-aware account editor', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('profile.show'))
        ->assertOk()
        ->assertSee('Personal information')
        ->assertSee('Save profile')
        ->assertSee('require administrator approval');
});

test('clinic staff profile updates wait for administrator approval and preserve their role', function () {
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

test('an administrator can approve profile changes and the applicant is notified', function () {
    Notification::fake();
    $staff = User::factory()->create([
        'first_name' => 'Casey',
        'middle_name' => null,
        'last_name' => 'Santos',
        'name' => 'Casey Santos',
        'email' => 'casey@example.com',
    ]);
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $request = ProfileChangeRequest::factory()->create([
        'user_id' => $staff->id,
        'changes' => [
            'first_name' => 'Casey',
            'middle_name' => 'Marie',
            'last_name' => 'Santos',
            'email' => 'casey.new@example.com',
        ],
    ]);

    Livewire::actingAs($admin)->test(AdminUsers::class)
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

test('an administrator can reject a profile request without changing account data', function () {
    Notification::fake();
    $staff = User::factory()->create([
        'name' => 'Casey Santos',
        'first_name' => 'Casey',
        'last_name' => 'Santos',
        'email' => 'casey@example.com',
    ]);
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $request = ProfileChangeRequest::factory()->create([
        'user_id' => $staff->id,
        'changes' => [
            'first_name' => 'Casey',
            'last_name' => 'Santos',
            'email' => 'new.casey@example.com',
        ],
    ]);

    Livewire::actingAs($admin)->test(AdminUsers::class)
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
