<?php

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Laravel\Fortify\Features;

test('email verification screen can be rendered', function () {
    $user = User::factory()->withPersonalTeam()->create([
        'email_verified_at' => null,
    ]);

    $response = $this->actingAs($user)->get('/email/verify');

    $response->assertStatus(200);
})->skip(function () {
    return ! Features::enabled(Features::emailVerification());
}, 'Email verification not enabled.');

test('email can be verified', function () {
    Event::fake(Verified::class);

    $user = User::factory()->create([
        'email_verified_at' => null,
    ]);

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)]
    );

    $response = $this->actingAs($user)->get($verificationUrl);

    Event::assertDispatched(Verified::class);

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
})->skip(function () {
    return ! Features::enabled(Features::emailVerification());
}, 'Email verification not enabled.');

test('email can not verified with invalid hash', function () {
    $user = User::factory()->create([
        'email_verified_at' => null,
    ]);

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1('wrong-email')]
    );

    $this->actingAs($user)
        ->get($verificationUrl)
        ->assertRedirect(route('verification.notice'))
        ->assertSessionHas('status', 'This verification link is invalid, expired, or belongs to another account. Request a new verification email.');

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
})->skip(function () {
    return ! Features::enabled(Features::emailVerification());
}, 'Email verification not enabled.');

test('expired email verification links are rejected with a clear notice', function () {
    $user = User::factory()->create([
        'role' => User::ROLE_SUPER_ADMIN,
        'email_verified_at' => null,
    ]);
    $expiredUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->subMinute(),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this->actingAs($user)
        ->get($expiredUrl)
        ->assertRedirect(route('verification.notice'))
        ->assertSessionHas('status', 'This verification link is invalid, expired, or belongs to another account. Request a new verification email.');

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
})->skip(function () {
    return ! Features::enabled(Features::emailVerification());
}, 'Email verification not enabled.');

test('a verification link cannot be used by a different authenticated account', function () {
    $recipient = User::factory()->create([
        'email_verified_at' => null,
    ]);
    $otherUser = User::factory()->create([
        'role' => User::ROLE_SUPER_ADMIN,
    ]);
    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $recipient->id, 'hash' => sha1($recipient->email)],
    );

    $this->actingAs($otherUser)
        ->get($verificationUrl)
        ->assertRedirect(route('verification.notice'))
        ->assertSessionHas('status', 'This verification link is invalid, expired, or belongs to another account. Request a new verification email.');

    expect($recipient->fresh()->hasVerifiedEmail())->toBeFalse();
})->skip(function () {
    return ! Features::enabled(Features::emailVerification());
}, 'Email verification not enabled.');

test('the verification page displays the institution name with light and dark theme contrast classes', function () {
    $superAdmin = User::factory()->unverified()->create([
        'role' => User::ROLE_SUPER_ADMIN,
    ]);

    $this->actingAs($superAdmin)
        ->get(route('verification.notice'))
        ->assertOk()
        ->assertSee('World Citi Colleges')
        ->assertSee('text-slate-900 dark:text-white', false)
        ->assertSee('world-citi-colleges-logo.png', false);
});
