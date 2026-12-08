<?php

use App\Models\User;
use App\Notifications\Channels\ResendTemplateChannel;
use App\Notifications\StaffPasswordResetNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Features;

test('reset password link screen can be rendered', function () {
    $response = $this->get('/forgot-password');

    $response->assertStatus(200);
})->skip(function () {
    return ! Features::enabled(Features::resetPasswords());
}, 'Password updates are not enabled.');

test('reset password link can be requested', function () {
    Notification::fake();

    $user = User::factory()->create();

    $response = $this->post('/forgot-password', [
        'email' => $user->email,
    ]);

    Notification::assertSentTo(
        $user,
        StaffPasswordResetNotification::class,
        fn (StaffPasswordResetNotification $notification, array $channels): bool => $notification->resendTemplateName() === 'password_reset'
            && $notification->resendTemplateVariables($user) === [
                'USER_NAME' => $user->name,
                'RESET_URL' => route('password.reset', [
                    'token' => $notification->token,
                    'email' => $user->email,
                ]),
            ]
            && in_array(ResendTemplateChannel::class, $channels, true),
    );
})->skip(function () {
    return ! Features::enabled(Features::resetPasswords());
}, 'Password updates are not enabled.');

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create();

    $response = $this->post('/forgot-password', [
        'email' => $user->email,
    ]);

    Notification::assertSentTo($user, StaffPasswordResetNotification::class, function (object $notification) {
        $response = $this->get('/reset-password/'.$notification->token);

        $response->assertStatus(200);

        return true;
    });
})->skip(function () {
    return ! Features::enabled(Features::resetPasswords());
}, 'Password updates are not enabled.');

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = User::factory()->create();

    $response = $this->post('/forgot-password', [
        'email' => $user->email,
    ]);

    Notification::assertSentTo($user, StaffPasswordResetNotification::class, function (object $notification) use ($user) {
        $response = $this->post('/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertSessionHasNoErrors();

        return true;
    });
})->skip(function () {
    return ! Features::enabled(Features::resetPasswords());
}, 'Password updates are not enabled.');

test('student accounts can request and complete a password reset', function () {
    Notification::fake();
    $student = User::factory()->create(['role' => User::ROLE_STUDENT]);

    $this->post('/forgot-password', [
        'email' => $student->email,
    ])->assertSessionHas('status');

    Notification::assertSentTo($student, StaffPasswordResetNotification::class);
    $token = Password::broker()->createToken($student);

    $this->post('/reset-password', [
        'token' => $token,
        'email' => $student->email,
        'password' => 'updated-password',
        'password_confirmation' => 'updated-password',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('updated-password', $student->fresh()->password))->toBeTrue();
})->skip(function () {
    return ! Features::enabled(Features::resetPasswords());
}, 'Password updates are not enabled.');

test('administrator accounts can request a password reset email', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

    $this->post('/forgot-password', [
        'email' => $admin->email,
    ])->assertSessionHas('status');

    Notification::assertSentTo($admin, StaffPasswordResetNotification::class);
})->skip(function () {
    return ! Features::enabled(Features::resetPasswords());
}, 'Password updates are not enabled.');
