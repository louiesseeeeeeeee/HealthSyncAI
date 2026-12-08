<?php

use App\Models\Patient;
use App\Models\User;
use App\Notifications\AccountDecisionNotification;
use App\Notifications\NewStaffRegistrationNotification;
use App\Notifications\PatientAppointmentConfirmedNotification;
use App\Notifications\PatientAppointmentReminderNotification;
use App\Notifications\PatientQueueTurnNotification;
use App\Notifications\StaffPasswordResetNotification;
use App\Notifications\SystemErrorAlertNotification;
use App\Services\PatientAppointmentAccess;
use App\Services\ResendEmailSender;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Resend\Client;
use Resend\Contracts\Transporter;

it('defaults every Laravel mailer to a non-delivering array transport', function () {
    expect(config('services.email_delivery.enabled'))->toBeFalse()
        ->and(config('mail.default'))->toBe('array')
        ->and(collect(config('mail.mailers'))->pluck('transport')->unique()->all())->toBe(['array']);
});

it('blocks direct Resend SDK calls without logging delivery details when disabled', function () {
    $transporter = Mockery::mock(Transporter::class);
    $transporter->shouldNotReceive('request');
    Log::spy();

    $sender = new ResendEmailSender(new Client($transporter));

    expect($sender->send([
        'to' => ['patient@example.com'],
        'subject' => 'Verification code',
        'text' => 'Sensitive verification content',
    ], 'test-idempotency-key'))->toBeFalse();

    Log::shouldNotHaveReceived('warning');
});

it('does not create or send a patient email verification code when disabled', function () {
    $patient = Patient::factory()->create(['email' => 'patient@example.com']);
    $sender = Mockery::mock(ResendEmailSender::class);
    $sender->shouldNotReceive('send');
    $this->app->instance(ResendEmailSender::class, $sender);
    $cacheKey = 'patient-identity.code.'.hash('sha256', implode('|', [
        'patient',
        $patient->id,
        session()->getId(),
    ]));

    expect(app(PatientAppointmentAccess::class)->sendCode('patient', $patient->id))->toBeFalse()
        ->and(Cache::has($cacheKey))->toBeFalse();
});

it('blocks Laravel verification, password reset and fallback mail notification channels', function () {
    Mail::fake();
    $user = User::factory()->unverified()->create();
    $sender = Mockery::mock(ResendEmailSender::class);
    $sender->shouldNotReceive('send');
    $this->app->instance(ResendEmailSender::class, $sender);

    Notification::sendNow($user, new VerifyEmail);
    Notification::sendNow($user, new StaffPasswordResetNotification(
        token: 'test-reset-token',
        resetUrl: 'https://healthsync.test/reset-password/test-reset-token',
        idempotencyKey: 'test-password-reset',
    ));

    config()->set('services.resend.templates.password_reset', null);
    Notification::sendNow($user, new StaffPasswordResetNotification(
        token: 'test-reset-token',
        resetUrl: 'https://healthsync.test/reset-password/test-reset-token',
        idempotencyKey: 'test-password-reset-fallback',
    ));

    Mail::assertNothingOutgoing();
});

it('blocks password reset requests from sending mail while preserving the generic response', function () {
    Mail::fake();
    $user = User::factory()->create();
    $sender = Mockery::mock(ResendEmailSender::class);
    $sender->shouldNotReceive('send');
    $this->app->instance(ResendEmailSender::class, $sender);

    $this->post('/forgot-password', ['email' => $user->email])
        ->assertSessionHas('status');

    Mail::assertNothingOutgoing();
});

it('blocks staff, system-error, appointment and reminder notifications when disabled', function () {
    Mail::fake();
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $sender = Mockery::mock(ResendEmailSender::class);
    $sender->shouldNotReceive('send');
    $this->app->instance(ResendEmailSender::class, $sender);

    Notification::sendNow($admin, new NewStaffRegistrationNotification(
        staffName: 'Test Applicant',
        staffEmail: 'applicant@example.com',
        staffRole: 'Clinic Staff',
        registeredAt: '2026-12-08 10:00:00',
        staffUserId: 25,
    ));
    Notification::sendNow($admin, new AccountDecisionNotification(
        decision: 'accepted',
        message: 'Your application was accepted.',
    ));
    Notification::sendNow($admin, new SystemErrorAlertNotification(
        incidentId: 'test-incident',
        exceptionType: 'RuntimeException',
        occurredAt: '2026-12-08 10:00:00',
        environment: 'testing',
    ));
    Notification::sendNow(Notification::route('mail', 'patient@example.com'), new PatientAppointmentConfirmedNotification(
        patientName: 'Test Patient',
        scheduledAt: 'Tuesday, December 8 · 10:00 AM',
        appointmentDate: 'Tuesday, December 8, 2026',
        appointmentTime: '10:00 AM',
        statusUrl: null,
        idempotencyKey: 'test-appointment-confirmed',
    ));
    Notification::sendNow(Notification::route('mail', 'patient@example.com'), new PatientAppointmentReminderNotification(
        appointmentId: 10,
        patientName: 'Test Patient',
        appointmentCode: 'APT-10',
        scheduledAt: 'Tuesday, December 8 · 10:00 AM',
        appointmentDate: 'Tuesday, December 8, 2026',
        appointmentTime: '10:00 AM',
        statusUrl: null,
        idempotencyKey: 'test-appointment-reminder',
    ));
    Notification::sendNow(Notification::route('mail', 'patient@example.com'), new PatientQueueTurnNotification(
        patientName: 'Test Patient',
        queueNumber: 10,
        calledAt: '10:00 AM',
        statusUrl: 'https://healthsync.test/patient-status',
        idempotencyKey: 'test-queue-turn',
    ));

    Mail::assertNothingOutgoing();
    $this->assertDatabaseCount('notifications', 1);
});
