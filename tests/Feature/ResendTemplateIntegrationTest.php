<?php

use App\Exceptions\ResendDeliveryException;
use App\Notifications\Channels\ResendTemplateChannel;
use App\Notifications\PatientAppointmentSlotSecuredNotification;
use App\Services\ResendEmailSender;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Resend\Client;
use Resend\Contracts\Transporter;
use Resend\Exceptions\ErrorException;
use Resend\ValueObjects\ApiKey;
use Resend\ValueObjects\Transporter\BaseUri;
use Resend\ValueObjects\Transporter\Headers;
use Resend\ValueObjects\Transporter\Payload;

it('keeps the verified published template IDs in configuration', function () {
    expect(config('services.resend.templates'))->toMatchArray([
        'appointment_slot_secured' => '127da623-24fb-428a-9a01-9b2343524825',
        'appointment_schedule_confirmed' => 'f1793457-727e-4525-96a0-0db9b3ce538f',
        'appointment_reminder' => '25c229b6-4f61-46c8-a5e7-856900feb476',
        'queue_registration_confirmed' => 'a93727dc-a3fe-4e7f-aff1-9db4782439bd',
        'queue_notification_call' => 'e3f568a4-816e-454d-883e-ae0d2f3a3a42',
        'password_reset' => '55e41081-0648-426d-b4ca-17c0a34477a2',
        'staff_account_approved' => '6192825d-ea70-4d4e-b565-09b6643a6268',
        'staff_account_rejected' => '335b94a8-4039-4f15-8ce2-06e68b165501',
        'new_staff_registration' => 'a63139cc-7426-4980-9676-216087b1d519',
        'failed_login_attempt_alert' => 'f49430d6-fae8-40cd-832a-9567196ed344',
    ]);
});

it('sends the published template payload and idempotency key through the Resend SDK', function () {
    config()->set('services.email_delivery.enabled', true);
    $payloadData = [
        'from' => 'HealthSyncAI <no-reply@example.com>',
        'to' => ['patient@example.com'],
        'template' => [
            'id' => config('services.resend.templates.appointment_slot_secured'),
            'variables' => [
                'PATIENT_NAME' => 'Jamie Rivera',
                'APPOINTMENT_DATE' => 'Monday, December 7, 2026',
                'APPOINTMENT_TIME' => '8:00 AM',
            ],
        ],
    ];
    $transporter = Mockery::mock(Transporter::class);
    $transporter->shouldReceive('request')
        ->once()
        ->withArgs(function (Payload $payload) use ($payloadData): bool {
            $request = $payload->toRequest(
                BaseUri::from('api.resend.com'),
                Headers::withAuthorization(ApiKey::from('test_resend_key')),
            );

            expect($request->getMethod())->toBe('POST')
                ->and($request->getUri()->getPath())->toBe('/emails')
                ->and($request->getHeaderLine('Idempotency-Key'))->toBe('appointment-slot-secured-12')
                ->and(json_decode((string) $request->getBody(), true))->toBe($payloadData);

            return true;
        })
        ->andReturn(['id' => 'email-test-id']);
    $sender = new ResendEmailSender(new Client($transporter));

    expect($sender->send($payloadData, 'appointment-slot-secured-12'))->toBeTrue();
});

it('does not expose recipient or exception details when template delivery fails', function () {
    config()->set('services.email_delivery.enabled', true);
    config()->set('services.resend.key', 'test_resend_key');
    $sender = Mockery::mock(ResendEmailSender::class);
    $sender->shouldReceive('send')
        ->once()
        ->andThrow(new ErrorException([
            'message' => 'test_resend_key patient@example.com',
            'type' => 'api_error',
            'code' => 500,
        ]));
    $this->app->instance(ResendEmailSender::class, $sender);
    Log::spy();

    $notification = new PatientAppointmentSlotSecuredNotification(
        patientName: 'Jamie Rivera',
        scheduledAt: 'Monday, December 7 · 8:00 AM',
        appointmentDate: 'Monday, December 7, 2026',
        appointmentTime: '8:00 AM',
        statusUrl: 'https://example.com/patient-visits/1',
        idempotencyKey: 'appointment-slot-secured-12',
    );
    expect(fn () => app(ResendTemplateChannel::class)->send(
        Notification::route('mail', 'patient@example.com'),
        $notification,
    ))->toThrow(ResendDeliveryException::class, 'Resend template delivery failed.');
    Log::shouldHaveReceived('warning')
        ->once()
        ->with(
            'Resend template delivery failed.',
            Mockery::on(fn (array $context): bool => $context === [
                'notification' => PatientAppointmentSlotSecuredNotification::class,
                'template_id' => config('services.resend.templates.appointment_slot_secured'),
                'exception' => ErrorException::class,
            ]),
        );
});
