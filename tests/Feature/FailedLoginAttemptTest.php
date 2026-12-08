<?php

use App\Models\User;
use App\Notifications\Channels\ResendTemplateChannel;
use App\Notifications\FailedLoginAttemptAlertNotification;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

it('alerts administrators after the third consecutive failed admin and clinic-staff login', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $this->app['request']->attributes->set('geo_location', [
        'city' => 'Quezon City',
        'country' => 'Philippines',
    ]);

    foreach ([User::ROLE_ADMIN, User::ROLE_CLINIC_STAFF] as $role) {
        $account = User::factory()->create([
            'role' => $role,
            'email' => "{$role}@example.com",
        ]);

        foreach (range(1, 4) as $attempt) {
            event(new Failed('web', $account, [
                'email' => $account->email,
                'password' => 'must-not-be-included',
            ]));
        }

        expect(Notification::sent($admin, FailedLoginAttemptAlertNotification::class)->count())
            ->toBe($role === User::ROLE_ADMIN ? 1 : 2);
    }

    Notification::assertSentTo($admin, FailedLoginAttemptAlertNotification::class, function (
        FailedLoginAttemptAlertNotification $notification,
        array $channels,
    ): bool {
        expect($notification->resendTemplateVariables(new stdClass))->toBe([
            'ACCOUNT_EMAIL' => $notification->accountEmail,
            'ACCOUNT_ROLE' => $notification->accountRole,
            'CITY' => 'Quezon City',
            'COUNTRY' => 'Philippines',
            'EVENT_DATETIME' => Carbon::now('Asia/Manila')->format('F j, Y g:i A T'),
            'FAILED_ATTEMPTS' => '3',
        ]);

        return in_array($notification->accountRole, ['Admin', 'Clinic Staff'], true)
        && in_array(ResendTemplateChannel::class, $channels, true);
    });
});

it('resets the consecutive failure count after a successful login', function () {
    $this->travelTo('2026-12-07 10:00:00');
    Notification::fake();
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    foreach (range(1, 2) as $attempt) {
        event(new Failed('web', $staff, ['email' => $staff->email, 'password' => 'incorrect']));
    }

    event(new Login('web', $staff, false));
    $attemptKey = 'staff-login-failures:'.hash('sha256', (string) $staff->getAuthIdentifier());
    expect(RateLimiter::attempts($attemptKey))->toBe(0);

    foreach (range(1, 2) as $attempt) {
        event(new Failed('web', $staff, ['email' => $staff->email, 'password' => 'incorrect']));
    }
    expect(Notification::sent($admin, FailedLoginAttemptAlertNotification::class))->toHaveCount(0);

    event(new Failed('web', $staff, ['email' => $staff->email, 'password' => 'incorrect']));

    expect(Notification::sent($admin, FailedLoginAttemptAlertNotification::class))->toHaveCount(1);
});

it('does not alert for student accounts or non-web authentication guards', function () {
    Notification::fake();
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $student = User::factory()->create(['role' => 'student']);
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    foreach (range(1, 4) as $attempt) {
        event(new Failed('web', $student, ['email' => $student->email, 'password' => 'incorrect']));
        event(new Failed('api', $staff, ['email' => $staff->email, 'password' => 'incorrect']));
    }

    expect(Notification::sent($admin, FailedLoginAttemptAlertNotification::class))->toHaveCount(0);
});
