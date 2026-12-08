<?php

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Fortify\Features;

test('verification email contains a signed expiring link for the recipient and email hash', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create([
        'role' => User::ROLE_SUPER_ADMIN,
    ]);

    $user->sendEmailVerificationNotification();

    Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user): bool {
        $url = $notification->toMail($user)->actionUrl;
        $parts = parse_url($url);
        parse_str($parts['query'] ?? '', $query);
        $expectedPath = '/email/verify/'.$user->getKey().'/'.sha1($user->getEmailForVerification());

        return ($parts['path'] ?? null) === $expectedPath
            && isset($query['expires'], $query['signature'])
            && Request::create($url)->hasValidSignature();
    });
})->skip(function () {
    return ! Features::enabled(Features::emailVerification());
}, 'Email verification not enabled.');

test('email verification screen can be rendered', function () {
    $user = User::factory()->withPersonalTeam()->create([
        'email_verified_at' => null,
    ]);

    $response = $this->actingAs($user)->get('/email/verify');

    $response->assertStatus(200);
})->skip(function () {
    return ! Features::enabled(Features::emailVerification());
}, 'Email verification not enabled.');

test('a super admin with a valid link is verified and sent to the super admin workspace', function () {
    Event::fake(Verified::class);

    $user = User::factory()->create([
        'role' => User::ROLE_SUPER_ADMIN,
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
    $response
        ->assertRedirect(route('super-admin.dashboard'))
        ->assertSessionHas('status', 'Email Verified Successfully.');

    $this->get(route('super-admin.dashboard'))
        ->assertSee('Email Verified Successfully.');
})->skip(function () {
    return ! Features::enabled(Features::emailVerification());
}, 'Email verification not enabled.');

test('verified users are redirected to their own workspace, never the super admin workspace', function (
    string $role,
    string $workspaceRoute,
) {
    $user = User::factory()->unverified()->create(['role' => $role]);
    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this->actingAs($user)
        ->get($verificationUrl)
        ->assertRedirect(route($workspaceRoute))
        ->assertSessionHas('status', 'Email Verified Successfully.');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
})->with([
    'clinic staff' => [User::ROLE_CLINIC_STAFF, 'dashboard'],
    'administrator' => [User::ROLE_ADMIN, 'dashboard'],
    'physician' => [User::ROLE_PHYSICIAN, 'physician.consultations'],
])->skip(function () {
    return ! Features::enabled(Features::emailVerification());
}, 'Email verification not enabled.');

test('verified students are signed out instead of being sent to a nonexistent workspace', function () {
    $student = User::factory()->unverified()->create([
        'role' => User::ROLE_STUDENT,
    ]);
    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $student->id, 'hash' => sha1($student->email)],
    );

    $this->actingAs($student)
        ->get($verificationUrl)
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', 'Email verified successfully. Student accounts do not have a dedicated workspace; contact your administrator.');

    $this->assertGuest();
    expect($student->fresh()->hasVerifiedEmail())->toBeTrue();
})->skip(function () {
    return ! Features::enabled(Features::emailVerification());
}, 'Email verification not enabled.');

test('a guest can sign in and complete their retained signed verification link', function () {
    $user = User::factory()->unverified()->create([
        'role' => User::ROLE_SUPER_ADMIN,
    ]);
    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this->get($verificationUrl)
        ->assertRedirect(route('login'));

    expect(session('url.intended'))->toBe($verificationUrl);

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect($verificationUrl);

    $this->get($verificationUrl)
        ->assertRedirect(route('super-admin.dashboard'))
        ->assertSessionHas('status', 'Email Verified Successfully.');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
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
        ->assertRedirect(route('super-admin.dashboard'))
        ->assertSessionHas('status', 'This verification link is invalid or expired. Super Admin access does not require email verification; no account changes were made.');

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
})->skip(function () {
    return ! Features::enabled(Features::emailVerification());
}, 'Email verification not enabled.');

test('a verification link cannot be used by a different authenticated account', function () {
    $recipient = User::factory()->create([
        'email_verified_at' => null,
    ]);
    $otherUser = User::factory()->unverified()->create([
        'role' => User::ROLE_SUPER_ADMIN,
    ]);
    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $recipient->id, 'hash' => sha1($recipient->email)],
    );

    $this->actingAs($otherUser)
        ->get($verificationUrl)
        ->assertRedirect(route('super-admin.dashboard'))
        ->assertSessionHas('status', 'This verification link is invalid, expired, or belongs to another account. Super Admin access does not require email verification; no account changes were made.');

    expect($recipient->fresh()->hasVerifiedEmail())->toBeFalse();
    expect($otherUser->fresh()->hasVerifiedEmail())->toBeFalse();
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
        ->assertSee('world-citi-colleges-logo.png', false)
        ->assertSee('Email verification is optional for Super Admin accounts.')
        ->assertSee(route('super-admin.dashboard'), false)
        ->assertDontSee('Resend Verification Email');
});
