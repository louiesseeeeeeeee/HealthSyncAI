<?php

use App\Actions\Jetstream\RejectUserDeletion;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\SecurityEventRecorder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

it('permanently denies account deletion and preserves accounts and history for every role', function (string $role) {
    $user = User::factory()->create(['role' => $role]);
    app(SecurityEventRecorder::class)->record(
        SecurityEvent::ACCOUNT_CREATED,
        actor: $user,
        target: $user,
        metadata: ['source' => 'test'],
    );
    $event = SecurityEvent::query()->sole();

    $this->actingAs($user);

    expect(Gate::allows('delete', $user))->toBeFalse();
    expect(fn () => app(RejectUserDeletion::class)->delete($user))
        ->toThrow(AuthorizationException::class);
    expect(fn () => $user->delete())
        ->toThrow(AuthorizationException::class);

    $this->assertModelExists($user->fresh());
    $this->assertModelExists($event->fresh());
    $this->delete('/user')->assertNotFound();
})->with([
    'Super Admin' => User::ROLE_SUPER_ADMIN,
    'Admin' => User::ROLE_ADMIN,
    'Physician' => User::ROLE_PHYSICIAN,
    'Clinic Staff' => User::ROLE_CLINIC_STAFF,
    'Student' => User::ROLE_STUDENT,
    'Future role' => 'future_internal_role',
]);

it('does not render a delete account control on the profile page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('profile.show'))
        ->assertOk()
        ->assertDontSee('Delete Account')
        ->assertSee('Account deletion is permanently disabled');
});
