<?php

use App\Exceptions\ResendDeliveryException;
use App\Livewire\Appointments;
use App\Livewire\CheckIns;
use App\Livewire\PatientAppointmentRescheduler;
use App\Livewire\PatientIdentityVerificationChallenge;
use App\Livewire\PatientVisitStatus;
use App\Livewire\UserPresence;
use App\Models\Appointment;
use App\Models\AppointmentRescheduleHistory;
use App\Models\CheckIn;
use App\Models\ClinicProvider;
use App\Models\Patient;
use App\Models\ProviderSchedule;
use App\Models\User;
use App\Notifications\AppointmentDuplicateDetected;
use App\Notifications\AppointmentRescheduledNotification;
use App\Notifications\Channels\ResendTemplateChannel;
use App\Notifications\PatientAppointmentConfirmedNotification;
use App\Notifications\PatientAppointmentDuplicateDetected;
use App\Notifications\PatientAppointmentReminderNotification;
use App\Notifications\PatientAppointmentSlotSecuredNotification;
use App\Notifications\PatientQueueRegisteredNotification;
use App\Notifications\PatientQueueTurnNotification;
use App\Services\AppointmentAvailability;
use App\Services\AppointmentRescheduler;
use App\Services\PatientAppointmentAccess;
use App\Services\ResendEmailSender;
use App\Support\ClinicTime;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Resend\Exceptions\ErrorException;

function markPatientAppointmentIdentityVerified(string $subjectType, int $subjectId): void
{
    session()->put(
        "patient-identity.verified.{$subjectType}.{$subjectId}",
        now()->addMinutes(30)->timestamp,
    );
}

function scheduledTestProviderId(): int
{
    return (int) ClinicProvider::query()
        ->where('name', 'Synthetic scheduled provider')
        ->value('id');
}

beforeEach(function () {
    $provider = ClinicProvider::query()->create([
        'name' => 'Synthetic scheduled provider',
        'provider_type' => User::ROLE_PHYSICIAN,
        'is_active' => true,
        'duty_status' => ClinicProvider::DUTY_ON_DUTY,
    ]);

    foreach (['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11'] as $scheduledDate) {
        ProviderSchedule::query()->create([
            'clinic_provider_id' => $provider->id,
            'scheduled_date' => $scheduledDate,
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'availability_status' => 'available',
        ]);
    }
});

it('does not assign an appointment to a clinic provider without an active schedule for that time', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $providerWithoutSchedule = ClinicProvider::query()->create([
        'name' => 'Synthetic unscheduled provider',
        'is_active' => true,
    ]);
    $patient = Patient::factory()->create();

    Livewire::actingAs($staff)->test(Appointments::class)
        ->set('patientId', $patient->id)
        ->set('clinicProviderId', $providerWithoutSchedule->id)
        ->set('scheduledAt', '2026-12-07T09:30')
        ->set('provider', 'Synthetic provider')
        ->set('appointmentType', 'General Medical')
        ->set('status', 'scheduled')
        ->call('saveAppointment')
        ->assertHasErrors(['scheduledAt']);

    $this->assertDatabaseCount('appointments', 0);
});

it('lets clinic staff activate a provider schedule and serves its real availability publicly', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $provider = ClinicProvider::query()->create([
        'name' => 'Synthetic configurable provider',
        'provider_type' => 'Physician',
        'is_active' => true,
        'duty_status' => ClinicProvider::DUTY_ON_DUTY,
    ]);

    Livewire::actingAs($staff)->test(Appointments::class)
        ->set('availabilityProviderFilterId', $provider->id)
        ->call('activateSchedule')
        ->assertSet('scheduleProviderId', $provider->id)
        ->assertSee('No schedule is configured')
        ->set('scheduleDate', '2026-12-14')
        ->set('scheduleStartTime', '09:00')
        ->set('scheduleEndTime', '11:00')
        ->call('saveProviderSchedule')
        ->assertHasNoErrors()
        ->assertSee('Provider availability saved.');

    $this->assertDatabaseHas('provider_schedules', [
        'clinic_provider_id' => $provider->id,
        'scheduled_date' => '2026-12-14 00:00:00',
        'start_time' => '09:00:00',
        'end_time' => '11:00:00',
        'availability_status' => 'available',
        'created_by_user_id' => $staff->id,
    ]);

    $this->get(route('patient-appointments.availability', [
        'date' => '2026-12-14',
        'clinic_provider_id' => $provider->id,
    ]))
        ->assertOk()
        ->assertJsonPath('has_active_schedule', true)
        ->assertJsonPath('slots.0.time', '09:00');
});

it('explains when a selected provider has no active public availability', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $provider = ClinicProvider::query()->create([
        'name' => 'Synthetic provider without schedule',
        'provider_type' => User::ROLE_PHYSICIAN,
        'is_active' => true,
    ]);

    $this->get(route('patient-appointments.availability', [
        'date' => '2026-12-07',
        'clinic_provider_id' => $provider->id,
    ]))
        ->assertOk()
        ->assertJsonPath('has_active_schedule', false)
        ->assertJsonPath('slots', []);

    $this->get(route('patient-check-in'))
        ->assertOk()
        ->assertSee('Available physician or dentist')
        ->assertSee('Select a date first');
});

it('lists only physicians and dentists with open slots after a date is selected', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-13T23:00:00+00:00'));
    $physician = ClinicProvider::query()->create([
        'name' => 'Available physician',
        'provider_type' => User::ROLE_PHYSICIAN,
        'is_active' => true,
        'duty_status' => ClinicProvider::DUTY_ON_DUTY,
    ]);
    $dentistAccount = User::factory()->create([
        'role' => User::ROLE_DENTIST,
        'approval_status' => User::APPROVAL_APPROVED,
        'is_active' => true,
    ]);
    $dentist = ClinicProvider::query()->create([
        'name' => $dentistAccount->name,
        'provider_type' => User::ROLE_DENTIST,
        'is_active' => true,
        'user_id' => $dentistAccount->id,
        'duty_status' => ClinicProvider::DUTY_ON_DUTY,
    ]);
    $staffProvider = ClinicProvider::query()->create([
        'name' => 'Clinic staff provider',
        'provider_type' => User::ROLE_CLINIC_STAFF,
        'is_active' => true,
    ]);
    $inactiveProvider = ClinicProvider::query()->create([
        'name' => 'Inactive physician',
        'provider_type' => User::ROLE_PHYSICIAN,
        'is_active' => false,
    ]);

    foreach ([$physician, $dentist, $staffProvider, $inactiveProvider] as $provider) {
        ProviderSchedule::query()->create([
            'clinic_provider_id' => $provider->id,
            'scheduled_date' => '2026-12-14',
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'availability_status' => 'available',
        ]);
    }

    $this->get(route('patient-appointments.availability', ['date' => '2026-12-14']))
        ->assertOk()
        ->assertJsonPath('date_fully_booked', false)
        ->assertJsonPath('has_active_schedule', true)
        ->assertJsonFragment(['id' => $physician->id, 'role' => User::ROLE_PHYSICIAN])
        ->assertJsonFragment(['id' => $dentist->id, 'role' => User::ROLE_DENTIST])
        ->assertJsonMissing(['id' => $staffProvider->id])
        ->assertJsonMissing(['id' => $inactiveProvider->id]);

    $this->get(route('patient-appointments.availability', [
        'date' => '2026-12-14',
        'clinic_provider_id' => $physician->id,
    ]))
        ->assertOk()
        ->assertJsonPath('slots.0.time', '09:00')
        ->assertJsonPath('slots.0.remaining', 4);

    $this->getJson(route('patient-appointments.availability', [
        'date' => '2026-12-14',
        'clinic_provider_id' => $staffProvider->id,
    ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('clinic_provider_id');
});

it('keeps unscheduled dates selectable and marks a date full only when provider capacity is exhausted', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-13T23:00:00+00:00'));
    $this->get(route('patient-appointments.availability', ['date' => '2026-12-14']))
        ->assertOk()
        ->assertJsonPath('providers', [])
        ->assertJsonPath('has_active_schedule', false)
        ->assertJsonPath('date_fully_booked', false);

    $this->get(route('patient-check-in'))
        ->assertOk()
        ->assertSee('name="requested_date"', false)
        ->assertSee('type="date"', false);

    $provider = ClinicProvider::query()->create([
        'name' => 'Fully booked physician',
        'provider_type' => User::ROLE_PHYSICIAN,
        'is_active' => true,
        'duty_status' => ClinicProvider::DUTY_ON_DUTY,
    ]);
    ProviderSchedule::query()->create([
        'clinic_provider_id' => $provider->id,
        'scheduled_date' => '2026-12-14',
        'start_time' => '09:00:00',
        'end_time' => '10:00:00',
        'availability_status' => 'available',
    ]);
    Appointment::factory()->count(4)->create([
        'clinic_provider_id' => $provider->id,
        'scheduled_at' => '2026-12-14 09:00:00',
        'status' => 'scheduled',
    ]);

    $this->get(route('patient-appointments.availability', ['date' => '2026-12-14']))
        ->assertOk()
        ->assertJsonPath('providers', [])
        ->assertJsonPath('has_active_schedule', true)
        ->assertJsonPath('date_fully_booked', true);
});

it('uses Manila dates for the public appointment date picker across UTC midnight', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T16:30:00+00:00'));

    $this->get(route('patient-check-in'))
        ->assertOk()
        ->assertSee("selectedDate: ''", false)
        ->assertSee('min="2026-12-07"', false)
        ->assertSee('max="2027-03-07"', false);
});

it('omits a full slot when pending requests and appointments reach capacity', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $patient = Patient::factory()->create();
    Appointment::factory()->for($patient)->count(2)->create([
        'scheduled_at' => '2026-12-07 09:00:00',
        'status' => 'scheduled',
    ]);
    CheckIn::factory()->count(2)->create([
        'patient_id' => $patient->id,
        'visit_type' => 'online_appointment',
        'requested_at' => '2026-12-07 09:30:00',
        'status' => 'pending',
    ]);

    $response = $this->get(route('patient-appointments.availability', [
        'date' => '2026-12-07',
        'clinic_provider_id' => scheduledTestProviderId(),
    ]));

    $response->assertOk()->assertJsonPath('slots.0.time', '08:00');
    expect(collect($response->json('slots'))->pluck('time'))
        ->not->toContain('09:00')
        ->not->toContain('09:30');
});

it('allows exactly four reservations per clinic-local hour across both half-hour starts', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    Appointment::factory()->count(2)->create([
        'scheduled_at' => '2026-12-07 09:00:00',
        'status' => 'scheduled',
    ]);
    Appointment::factory()->create([
        'scheduled_at' => '2026-12-07 09:30:00',
        'status' => 'scheduled',
    ]);

    $nineAm = collect(app(AppointmentAvailability::class)->dailySlots('2026-12-07'))
        ->firstWhere('time', '09:00');
    $nineThirty = collect(app(AppointmentAvailability::class)->dailySlots('2026-12-07'))
        ->firstWhere('time', '09:30');
    expect($nineAm)->toMatchArray(['reserved' => 3, 'capacity' => 4, 'remaining' => 1, 'available' => true])
        ->and($nineThirty)->toMatchArray(['reserved' => 3, 'capacity' => 4, 'remaining' => 1, 'available' => true]);

    Appointment::factory()->create([
        'scheduled_at' => '2026-12-07 09:30:00',
        'status' => 'scheduled',
    ]);
    $nineThirty = collect(app(AppointmentAvailability::class)->dailySlots('2026-12-07'))
        ->firstWhere('time', '09:30');
    $nineAm = collect(app(AppointmentAvailability::class)->dailySlots('2026-12-07'))
        ->firstWhere('time', '09:00');

    expect($nineAm)->toMatchArray(['reserved' => 4, 'capacity' => 4, 'remaining' => 0, 'available' => false])
        ->and($nineThirty)->toMatchArray(['reserved' => 4, 'capacity' => 4, 'remaining' => 0, 'available' => false]);
});

it('calculates booking capacity for the selected provider without ignoring unassigned legacy bookings', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $otherProvider = ClinicProvider::query()->create([
        'name' => 'Synthetic second provider',
        'is_active' => true,
    ]);
    Appointment::factory()->count(4)->create([
        'clinic_provider_id' => $otherProvider->id,
        'scheduled_at' => '2026-12-07 09:00:00',
        'status' => 'scheduled',
    ]);

    $slots = app(AppointmentAvailability::class)->availableSlots(
        '2026-12-07',
        clinicProviderId: scheduledTestProviderId(),
    );
    expect(collect($slots)->firstWhere('time', '09:00')['remaining'])->toBe(4);

    Appointment::factory()->create([
        'clinic_provider_id' => null,
        'scheduled_at' => '2026-12-07 09:00:00',
        'status' => 'scheduled',
    ]);
    $slots = app(AppointmentAvailability::class)->availableSlots(
        '2026-12-07',
        clinicProviderId: scheduledTestProviderId(),
    );

    expect(collect($slots)->firstWhere('time', '09:00')['remaining'])->toBe(3);
});

it('stores an online appointment request and shows its signed status page', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    Notification::fake();

    $response = $this->post(route('patient-check-in.store'), [
        'visit_type' => 'online_appointment',
        'clinic_provider_id' => scheduledTestProviderId(),
        'requested_date' => '2026-12-07',
        'requested_time' => '08:00',
        'first_name' => 'Jamie',
        'middle_name' => 'Marie',
        'last_name' => 'Rivera',
        'email' => 'jamie@example.com',
        'consent_given' => '1',
    ]);

    $response->assertRedirect();
    $statusUrl = $response->headers->get('Location');
    expect($statusUrl)->toBeString();
    $this->assertStringContainsString('/patient-visits/', $statusUrl);

    $this->get($statusUrl)
        ->assertOk()
        ->assertSee('Verify to view your status')
        ->assertDontSee('Online appointment')
        ->assertDontSee('jamie@example.com')
        ->assertDontSee('8:00 AM');

    $this->assertDatabaseHas('check_ins', [
        'email' => 'jamie@example.com',
        'visit_type' => 'online_appointment',
        'clinic_provider_id' => scheduledTestProviderId(),
        'status' => 'pending',
        'queue_number' => null,
    ]);
    $this->assertDatabaseHas('check_ins', [
        'email' => 'jamie@example.com',
        'visit_type' => 'online_appointment',
        'requested_at' => '2026-12-07 08:00:00',
        'status' => 'pending',
        'queue_number' => null,
    ]);
    $this->assertDatabaseCount('appointments', 0);

    Notification::assertSentOnDemand(
        PatientAppointmentSlotSecuredNotification::class,
        fn (PatientAppointmentSlotSecuredNotification $notification, array $channels): bool => $notification->scheduledAt === 'Monday, December 7 · 8:00 AM'
            && $notification->resendTemplateName() === 'appointment_slot_secured'
            && $notification->resendTemplateVariables(new stdClass) === [
                'PATIENT_NAME' => 'Jamie Marie Rivera',
                'APPOINTMENT_DATE' => 'Monday, December 7, 2026',
                'APPOINTMENT_TIME' => '8:00 AM',
                'STATUS_URL' => $notification->statusUrl,
            ]
            && in_array(ResendTemplateChannel::class, $channels, true)
            && URL::hasValidSignature(Request::create($notification->statusUrl)),
    );
    Notification::assertSentOnDemandTimes(PatientQueueRegisteredNotification::class, 0);
    Notification::assertSentOnDemandTimes(PatientAppointmentConfirmedNotification::class, 0);
});

it('keeps walk-in requests out of the queue until staff review them', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    Notification::fake();
    $response = $this->post(route('patient-check-in.store'), [
        'visit_type' => 'walk_in',
        'first_name' => 'Jamie',
        'middle_name' => 'Marie',
        'last_name' => 'Rivera',
        'email' => 'jamie@example.com',
        'consent_given' => '1',
    ]);

    $statusUrl = $response->headers->get('Location');
    expect($statusUrl)->toBeString();

    $this->get($statusUrl)
        ->assertSee('Verify to view your status')
        ->assertDontSee('reviewing your walk-in request')
        ->assertSeeLivewire(PatientVisitStatus::class);
    Notification::assertSentOnDemandTimes(PatientQueueRegisteredNotification::class, 0);

    $this->assertDatabaseHas('check_ins', [
        'email' => 'jamie@example.com',
        'visit_type' => 'walk_in',
        'status' => 'pending',
        'queue_number' => null,
        'queue_registered_at' => null,
    ]);
});

it('alerts clinic staff when a patient requests the time of an existing appointment', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create([
        'first_name' => 'Jamie',
        'middle_name' => 'Marie',
        'last_name' => 'Rivera',
        'date_of_birth' => '1994-05-12',
    ]);
    Appointment::factory()->for($patient)->create([
        'appointment_code' => 'APT-EXISTING',
        'scheduled_at' => '2026-12-07 08:00:00',
        'appointment_type' => 'General Medical',
        'status' => 'scheduled',
    ]);

    $response = $this->post(route('patient-check-in.store'), [
        'visit_type' => 'online_appointment',
        'clinic_provider_id' => scheduledTestProviderId(),
        'requested_date' => '2026-12-07',
        'requested_time' => '08:00',
        'first_name' => 'Jamie',
        'middle_name' => 'Marie',
        'last_name' => 'Rivera',
        'date_of_birth' => '1994-05-12',
        'email' => 'jamie@example.com',
        'consent_given' => '1',
    ]);

    $response->assertRedirect();
    $checkIn = CheckIn::query()->where('email', 'jamie@example.com')->firstOrFail();
    expect($checkIn->possible_match_patient_id)->toBe($patient->id);
    $notification = $staff->notifications()->firstOrFail();

    expect($notification->type)->toBe(PatientAppointmentDuplicateDetected::class)
        ->and($notification->data['existing_appointment_code'])->toBe('APT-EXISTING')
        ->and($notification->data['match_score'])->toBe(100);

    Livewire::actingAs($staff)->test(UserPresence::class)
        ->assertSee('AI appointment duplicate check')
        ->assertSee('APT-EXISTING')
        ->assertSee('Review patient requests')
        ->call('dismissNotification', $notification->id)
        ->assertDontSee('AI appointment duplicate check');
});

it('detects a repeat pending patient appointment request without flagging another patient at that time', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    CheckIn::factory()->create([
        'first_name' => 'Jamie',
        'middle_name' => 'M.',
        'last_name' => 'Rivera',
        'date_of_birth' => '1994-05-12',
        'visit_type' => 'online_appointment',
        'requested_at' => '2026-12-07 08:00:00',
        'status' => 'pending',
    ]);
    Notification::fake();

    $this->post(route('patient-check-in.store'), [
        'visit_type' => 'online_appointment',
        'clinic_provider_id' => scheduledTestProviderId(),
        'requested_date' => '2026-12-07',
        'requested_time' => '08:00',
        'first_name' => 'Jamie',
        'middle_name' => 'Marie',
        'last_name' => 'Rivera',
        'date_of_birth' => '1994-05-12',
        'email' => 'jamie@example.com',
        'consent_given' => '1',
    ])->assertRedirect();

    $this->post(route('patient-check-in.store'), [
        'visit_type' => 'online_appointment',
        'clinic_provider_id' => scheduledTestProviderId(),
        'requested_date' => '2026-12-07',
        'requested_time' => '08:00',
        'first_name' => 'Taylor',
        'middle_name' => 'Ann',
        'last_name' => 'Santos',
        'date_of_birth' => '1991-04-03',
        'email' => 'taylor@example.com',
        'consent_given' => '1',
    ])->assertRedirect();

    Notification::assertSentTo(
        $staff,
        PatientAppointmentDuplicateDetected::class,
        fn (PatientAppointmentDuplicateDetected $notification, array $channels): bool => $notification->source === 'patient_request'
            && $notification->matchScore === 90
            && in_array('database', $channels, true),
    );
    Notification::assertSentTimes(PatientAppointmentDuplicateDetected::class, 1);
});

it('does not expose a patient visit status page without a valid signature', function () {
    $checkIn = CheckIn::factory()->create([
        'email' => 'private@example.com',
        'first_name' => 'Private',
        'last_name' => 'Patient',
    ]);

    $this->get(route('patient-visits.status', ['checkIn' => $checkIn]))
        ->assertForbidden()
        ->assertDontSee('private@example.com');
});

it('requires an email code before exposing private patient status behind a signed link', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $patient = Patient::factory()->create([
        'email' => 'patient@example.com',
        'first_name' => 'Private',
        'last_name' => 'Patient',
    ]);
    $checkIn = CheckIn::factory()->for($patient)->create([
        'email' => 'patient@example.com',
        'status' => 'scheduled',
        'check_in_date' => '2026-12-07',
        'queue_number' => 42,
        'reason_for_visit' => 'Confidential consultation detail',
    ]);
    Appointment::factory()->for($patient)->create([
        'check_in_id' => $checkIn->id,
        'scheduled_at' => '2026-12-07 10:00:00',
        'status' => 'scheduled',
    ]);

    $statusUrl = URL::temporarySignedRoute(
        'patient-visits.status',
        now()->addDay(),
        ['checkIn' => $checkIn],
    );

    $this->get($statusUrl)
        ->assertOk()
        ->assertSee('Verify to view your status')
        ->assertDontSee('Private Patient')
        ->assertDontSee('patient@example.com')
        ->assertDontSee('10:00 AM')
        ->assertDontSee('Confidential consultation detail')
        ->assertDontSee('Queue #042');
});

it('verifies patient status with a one-time email code bound to that appointment', function () {
    config()->set('services.email_delivery.enabled', true);
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $patient = Patient::factory()->create([
        'email' => 'patient@example.com',
        'first_name' => 'Jamie',
        'last_name' => 'Rivera',
    ]);
    $checkIn = CheckIn::factory()->for($patient)->create([
        'email' => 'patient@example.com',
        'status' => 'scheduled',
        'check_in_date' => '2026-12-07',
        'queue_number' => 7,
    ]);
    Appointment::factory()->for($patient)->create([
        'check_in_id' => $checkIn->id,
        'scheduled_at' => '2026-12-07 10:00:00',
        'status' => 'scheduled',
    ]);
    $verificationCodes = [];
    $recipients = [];
    $sender = Mockery::mock(ResendEmailSender::class);
    $sender->shouldReceive('send')
        ->twice()
        ->withArgs(function (array $payload, string $idempotencyKey) use (&$verificationCodes, &$recipients): bool {
            preg_match('/code is ([0-9]{6})/', $payload['text'], $matches);
            $verificationCodes[] = $matches[1] ?? '';
            $recipients[] = $payload['to'][0] ?? null;

            return $verificationCodes[array_key_last($verificationCodes)] !== ''
                && str_starts_with($idempotencyKey, 'patient-access-verification-');
        })
        ->andReturn(true);
    $this->app->instance(ResendEmailSender::class, $sender);

    $statusUrl = URL::temporarySignedRoute(
        'patient-visits.status',
        now()->addDay(),
        ['checkIn' => $checkIn],
    );
    $challenge = Livewire::test(PatientIdentityVerificationChallenge::class, [
        'subjectType' => 'check_in',
        'subjectId' => $checkIn->id,
    ])->call('sendCode')
        ->assertSet('codeSent', true);

    $challenge->set('verificationCode', $verificationCodes[0] ?? '')
        ->call('verifyCode')
        ->assertHasNoErrors()
        ->assertRedirect();
    expect(app(PatientAppointmentAccess::class)->verifyCode('check_in', $checkIn->id, $verificationCodes[0]))
        ->toBeFalse();

    $this->get($statusUrl)
        ->assertSee('Your appointment is confirmed.')
        ->assertSee('Monday, December 7 · 10:00 AM')
        ->assertDontSee('Queue #007')
        ->assertDontSee('people ahead')
        ->assertDontSee('waiting time');

    $otherPatient = Patient::factory()->create(['email' => 'other@example.com']);
    $otherCheckIn = CheckIn::factory()->for($otherPatient)->create(['email' => 'other@example.com']);
    expect(app(PatientAppointmentAccess::class)->sendCode('check_in', $otherCheckIn->id))
        ->toBeTrue();
    $this->travelTo(new DateTimeImmutable('2026-12-07T00:11:00+00:00'));
    expect(app(PatientAppointmentAccess::class)->verifyCode('check_in', $otherCheckIn->id, (string) ($verificationCodes[1] ?? '')))
        ->toBeFalse();
    expect($recipients)->toBe(['patient@example.com', 'other@example.com']);

    $otherStatusUrl = URL::temporarySignedRoute(
        'patient-visits.status',
        now()->addDay(),
        ['checkIn' => $otherCheckIn],
    );
    $this->get($otherStatusUrl)
        ->assertSee('Verify to view your status')
        ->assertDontSee('other@example.com');
});

it('clears an undelivered patient verification code and logs no sensitive details', function () {
    config()->set('services.email_delivery.enabled', true);
    $patient = Patient::factory()->create(['email' => 'patient@example.com']);
    $sender = Mockery::mock(ResendEmailSender::class);
    $sender->shouldReceive('send')
        ->once()
        ->andThrow(new ErrorException([
            'message' => 'Delivery failed for patient@example.com',
            'type' => 'api_error',
            'code' => 500,
        ]));
    $this->app->instance(ResendEmailSender::class, $sender);
    Log::spy();

    $cacheKey = 'patient-identity.code.'.hash('sha256', implode('|', [
        'patient',
        $patient->id,
        session()->getId(),
    ]));

    expect(app(PatientAppointmentAccess::class)->sendCode('patient', $patient->id))
        ->toBeFalse()
        ->and(Cache::has($cacheKey))->toBeFalse();

    Log::shouldHaveReceived('warning')
        ->once()
        ->with(
            'Patient identity verification email delivery failed.',
            ['subject_type' => 'patient', 'exception' => ErrorException::class],
        );
});

it('limits patient verification code emails to three attempts per hour', function () {
    config()->set('services.email_delivery.enabled', true);
    $patient = Patient::factory()->create(['email' => 'patient@example.com']);
    $sender = Mockery::mock(ResendEmailSender::class);
    $sender->shouldReceive('send')->times(3)->andReturn(true);
    $this->app->instance(ResendEmailSender::class, $sender);

    $access = app(PatientAppointmentAccess::class);

    expect($access->sendCode('patient', $patient->id))->toBeTrue()
        ->and($access->sendCode('patient', $patient->id))->toBeTrue()
        ->and($access->sendCode('patient', $patient->id))->toBeTrue()
        ->and($access->sendCode('patient', $patient->id))->toBeFalse();
});

it('does not consume an OTP while another verification holds the atomic lock', function () {
    config()->set('services.email_delivery.enabled', true);
    $patient = Patient::factory()->create(['email' => 'patient@example.com']);
    $verificationCode = '';
    $sender = Mockery::mock(ResendEmailSender::class);
    $sender->shouldReceive('send')
        ->once()
        ->withArgs(function (array $payload) use (&$verificationCode): bool {
            preg_match('/code is ([0-9]{6})/', $payload['text'], $matches);
            $verificationCode = $matches[1] ?? '';

            return $verificationCode !== '';
        })
        ->andReturn(true);
    $this->app->instance(ResendEmailSender::class, $sender);

    $access = app(PatientAppointmentAccess::class);
    expect($access->sendCode('patient', $patient->id))->toBeTrue();

    $lockName = 'patient-identity.code.'.hash('sha256', implode('|', [
        'patient',
        $patient->id,
        session()->getId(),
    ])).'.consume';
    $lock = Cache::lock($lockName, 10);
    expect($lock->get())->toBeTrue();

    try {
        expect($access->verifyCode('patient', $patient->id, $verificationCode))->toBeFalse();
    } finally {
        $lock->release();
    }

    expect($access->verifyCode('patient', $patient->id, $verificationCode))->toBeTrue()
        ->and($access->verifyCode('patient', $patient->id, $verificationCode))->toBeFalse();
});

it('rejects an online appointment request when its slot fills before submission', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    Appointment::factory()->count(5)->create([
        'scheduled_at' => '2026-12-07 09:00:00',
        'status' => 'scheduled',
    ]);

    $this->from(route('patient-check-in'))
        ->post(route('patient-check-in.store'), [
            'visit_type' => 'online_appointment',
            'clinic_provider_id' => scheduledTestProviderId(),
            'requested_date' => '2026-12-07',
            'requested_time' => '09:00',
            'first_name' => 'Jamie',
            'middle_name' => 'Marie',
            'last_name' => 'Rivera',
            'email' => 'jamie@example.com',
            'consent_given' => '1',
        ])
        ->assertRedirect(route('patient-check-in'))
        ->assertSessionHasErrors([
            'requested_time' => 'That appointment time is no longer available. Please choose another open time.',
        ]);

    $this->assertDatabaseCount('check_ins', 0);
});

it('confirms an online appointment without registering the patient in the queue', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $checkIn = CheckIn::factory()->for($patient)->create([
        'clinic_provider_id' => scheduledTestProviderId(),
        'visit_type' => 'online_appointment',
        'requested_at' => '2026-12-07 08:00:00',
        'check_in_date' => '2026-12-07',
        'status' => 'pending',
    ]);
    Notification::fake();

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerInQueue', $checkIn->id)
        ->assertHasNoErrors()
        ->assertSee('patient is not in today’s queue until arrival');

    expect($checkIn->fresh())
        ->status->toBe('scheduled')
        ->queue_number->toBeNull()
        ->queue_registered_at->toBeNull();
    expect($checkIn->fresh()->check_in_date->toDateString())->toBe('2026-12-07');
    $this->assertDatabaseHas('appointments', [
        'check_in_id' => $checkIn->id,
        'patient_id' => $patient->id,
        'clinic_provider_id' => scheduledTestProviderId(),
        'scheduled_at' => '2026-12-07 08:00:00',
        'appointment_type' => 'General Medical',
        'status' => 'scheduled',
    ]);
    $this->assertDatabaseHas('appointment_slot_locks', [
        'slot_at' => '2026-12-07 08:00:00',
    ]);
    $this->assertDatabaseCount('check_ins', 1);

    $appointmentConfirmation = null;
    Notification::assertSentOnDemand(
        PatientAppointmentConfirmedNotification::class,
        function (PatientAppointmentConfirmedNotification $notification) use (&$appointmentConfirmation): bool {
            $appointmentConfirmation = $notification;

            return true;
        },
    );
    expect($appointmentConfirmation->scheduledAt)->toBe('Monday, December 7 · 8:00 AM')
        ->and($appointmentConfirmation->resendTemplateVariables(new stdClass))->toBe([
            'PATIENT_NAME' => $patient->full_name,
            'APPOINTMENT_DATE' => 'Monday, December 7, 2026',
            'APPOINTMENT_TIME' => '8:00 AM',
            'STATUS_URL' => $appointmentConfirmation->statusUrl,
        ])
        ->and($appointmentConfirmation->via(new stdClass))->toBe([ResendTemplateChannel::class])
        ->and(URL::hasValidSignature(Request::create($appointmentConfirmation->statusUrl)))->toBeTrue();
    Notification::assertSentOnDemandTimes(PatientQueueRegisteredNotification::class, 0);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->set('statusFilter', 'queue')
        ->assertViewHas('checkIns', fn ($checkIns): bool => $checkIns->total() === 0)
        ->set('statusFilter', 'scheduled')
        ->assertSee('Scheduled appointments')
        ->assertSee('Do not add to the queue until the patient arrives.');
});

it('keeps a confirmed appointment reserved when its confirmation email fails', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    config()->set('services.email_delivery.enabled', true);
    config()->set('services.resend.key', 'test-api-key');
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $checkIn = CheckIn::factory()->create([
        'email' => 'jamie@example.com',
        'visit_type' => 'online_appointment',
        'requested_at' => '2026-12-07 10:00:00',
        'status' => 'pending',
        'queue_number' => null,
    ]);
    $sender = Mockery::mock(ResendEmailSender::class);
    $sender->shouldReceive('send')
        ->once()
        ->andThrow(new ResendDeliveryException('delivery unavailable'));
    $this->app->instance(ResendEmailSender::class, $sender);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerInQueue', $checkIn->id)
        ->assertHasNoErrors()
        ->assertSee('confirmation email could not be sent');

    expect($checkIn->fresh()->status)->toBe('scheduled')
        ->and($checkIn->fresh()->queue_number)->toBeNull()
        ->and($checkIn->appointment()->firstOrFail()->status)->toBe('scheduled')
        ->and($checkIn->appointment()->firstOrFail()->scheduled_at->format('Y-m-d H:i:s'))->toBe('2026-12-07 10:00:00');
    $this->assertDatabaseHas('appointment_slot_locks', [
        'slot_at' => '2026-12-07 10:00:00',
    ]);
});

it('does not register an appointment arrival before its scheduled Manila time', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-07T00:00:00+00:00'));
    Notification::fake();
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $checkIn = CheckIn::factory()->for($patient)->create([
        'visit_type' => 'online_appointment',
        'status' => 'scheduled',
        'requested_at' => '2026-12-07 09:30:00',
        'check_in_date' => '2026-12-07',
    ]);
    Appointment::factory()->for($patient)->create([
        'check_in_id' => $checkIn->id,
        'scheduled_at' => '2026-12-07 09:00:00',
        'status' => 'scheduled',
    ]);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerAppointmentArrival', $checkIn->id)
        ->assertHasErrors('appointmentArrival');
    expect($checkIn->fresh())
        ->status->toBe('scheduled')
        ->queue_number->toBeNull();

    $this->travelTo(new DateTimeImmutable('2026-12-07T01:00:00+00:00'));
    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerAppointmentArrival', $checkIn->id)
        ->assertHasNoErrors()
        ->assertSee("Patient arrival registered in today's queue as #001.");
    expect($checkIn->fresh())
        ->status->toBe('registered')
        ->queue_number->toBe(1);
    Notification::assertSentOnDemandTimes(PatientQueueRegisteredNotification::class, 0);
});

it('shows the public patient form logo linking back to the public form', function () {
    $this->get(route('patient-check-in'))
        ->assertSee('href="'.route('patient-check-in').'"', false)
        ->assertDontSee('href="'.route('login').'"', false);
});

it('keeps the live queue cards usable at responsive breakpoints with long patient names', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create([
        'first_name' => str_repeat('Alexandria', 12),
        'middle_name' => null,
        'last_name' => str_repeat('Montgomery', 12),
    ]);
    CheckIn::factory()->for($patient)->create([
        'status' => 'registered',
        'check_in_date' => ClinicTime::today()->toDateString(),
        'queue_number' => 1,
    ]);

    $this->actingAs($staff)
        ->get(route('dashboard'))
        ->assertSee('min-w-0 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm', false)
        ->assertSee('grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5', false)
        ->assertSee('break-words text-sm font-semibold text-slate-900', false)
        ->assertSee(str_repeat('Alexandria', 12).' '.str_repeat('Montgomery', 12));
});

it('lets patients reschedule a confirmed appointment and notifies the patient and staff', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    Notification::fake();
    $staff = User::factory()->create([
        'role' => User::ROLE_CLINIC_STAFF,
        'approval_status' => User::APPROVAL_APPROVED,
        'is_active' => true,
    ]);
    $patient = Patient::factory()->create([
        'email' => 'jamie@example.com',
        'first_name' => 'Jamie',
        'middle_name' => null,
        'last_name' => 'Rivera',
    ]);
    $checkIn = CheckIn::factory()->for($patient)->create([
        'visit_type' => 'online_appointment',
        'status' => 'scheduled',
        'requested_at' => '2026-12-08 09:00:00',
        'check_in_date' => '2026-12-08',
    ]);
    $appointment = Appointment::factory()->for($patient)->create([
        'check_in_id' => $checkIn->id,
        'scheduled_at' => '2026-12-08 09:00:00',
        'status' => 'scheduled',
    ]);
    markPatientAppointmentIdentityVerified('appointment', $appointment->id);

    Livewire::test(PatientAppointmentRescheduler::class, ['appointmentId' => $appointment->id])
        ->call('openReschedule')
        ->set('selectedDate', '2026-12-09')
        ->set('selectedTime', '10:00')
        ->call('reschedule')
        ->assertHasNoErrors()
        ->assertSee('Your appointment was rescheduled and the new time is confirmed.');

    expect($appointment->fresh()->scheduled_at->format('Y-m-d H:i:s'))->toBe('2026-12-09 10:00:00')
        ->and($appointment->fresh()->scheduled_at->timezoneName)->toBe('Asia/Manila')
        ->and($appointment->fresh()->scheduled_at->toISOString())->toBe('2026-12-09T02:00:00.000000Z')
        ->and($appointment->rescheduleHistories()->count())->toBe(1)
        ->and(collect(app(AppointmentAvailability::class)->availableSlots('2026-12-08'))->pluck('time'))->toContain('09:00');
    $this->assertDatabaseHas('appointment_slot_locks', [
        'slot_at' => '2026-12-09 10:00:00',
    ]);
    $this->assertDatabaseHas('check_ins', [
        'id' => $checkIn->id,
        'status' => 'scheduled',
        'queue_number' => null,
    ]);

    Notification::assertSentOnDemand(
        PatientAppointmentConfirmedNotification::class,
        fn (PatientAppointmentConfirmedNotification $notification): bool => $notification->appointmentTime === '10:00 AM'
            && $notification->resendTemplateName() === 'appointment_schedule_confirmed'
            && $notification->resendTemplateVariables(new stdClass) === [
                'PATIENT_NAME' => 'Jamie Rivera',
                'APPOINTMENT_DATE' => 'Wednesday, December 9, 2026',
                'APPOINTMENT_TIME' => '10:00 AM',
                'STATUS_URL' => $notification->statusUrl,
            ]
            && URL::hasValidSignature(Request::create($notification->statusUrl)),
    );
    Notification::assertSentTo(
        $staff,
        AppointmentRescheduledNotification::class,
        fn (AppointmentRescheduledNotification $notification): bool => $notification->appointmentId === $appointment->id
            && $notification->previousScheduledAt === 'Tuesday, December 8 · 9:00 AM'
            && $notification->newScheduledAt === 'Wednesday, December 9 · 10:00 AM',
    );
    $this->actingAs($staff)
        ->get(route('dashboard'))
        ->assertSee('Recent reschedules')
        ->assertSee('Dec 8, 2026 · 9:00 AM')
        ->assertSee('Dec 9, 2026 · 10:00 AM')
        ->assertSee('Patient self-service');

    session()->forget("patient-identity.verified.appointment.{$appointment->id}");

    $this->get(URL::temporarySignedRoute(
        'patient-visits.status',
        now()->addDay(),
        ['checkIn' => $checkIn],
    ))->assertSee('Verify to view your status')
        ->assertSeeLivewire(PatientIdentityVerificationChallenge::class)
        ->assertDontSee('Reschedule Appointment');
});

it('preserves the original appointment when a patient selects an unavailable replacement slot', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $patient = Patient::factory()->create();
    $appointment = Appointment::factory()->for($patient)->create([
        'scheduled_at' => '2026-12-08 09:00:00',
        'status' => 'scheduled',
    ]);
    Appointment::factory()->count(5)->create([
        'scheduled_at' => '2026-12-09 10:00:00',
        'status' => 'scheduled',
    ]);
    markPatientAppointmentIdentityVerified('appointment', $appointment->id);

    Livewire::test(PatientAppointmentRescheduler::class, ['appointmentId' => $appointment->id])
        ->call('openReschedule')
        ->set('selectedDate', '2026-12-09')
        ->set('selectedTime', '10:00')
        ->call('reschedule')
        ->assertHasErrors(['selectedTime']);

    expect($appointment->fresh()->scheduled_at->format('Y-m-d H:i:s'))->toBe('2026-12-08 09:00:00')
        ->and($appointment->rescheduleHistories()->count())->toBe(0);
});

it('returns a cancelled appointment slot to staff availability without deleting its history', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $scheduledCheckIn = CheckIn::factory()->for($patient)->create([
        'status' => 'scheduled',
    ]);
    $cancelledAppointment = Appointment::factory()->for($patient)->for($scheduledCheckIn)->create([
        'scheduled_at' => '2026-12-09 10:00:00',
        'status' => 'scheduled',
    ]);
    Appointment::factory()->count(3)->create([
        'scheduled_at' => '2026-12-09 10:00:00',
        'status' => 'scheduled',
    ]);
    $this->assertDatabaseMissing('appointment_slot_locks', [
        'slot_at' => '2026-12-09 10:00:00',
    ]);

    Livewire::actingAs($staff)->test(Appointments::class)
        ->set('cancellationReason', 'Patient requested a different date.')
        ->call('cancelAppointment', $cancelledAppointment->id)
        ->assertHasNoErrors();

    expect($cancelledAppointment->fresh()->status)->toBe('cancelled')
        ->and($scheduledCheckIn->fresh()->status)->toBe('cancelled')
        ->and(collect(app(AppointmentAvailability::class)->availableSlots('2026-12-09'))->pluck('time'))->toContain('10:00');
    $this->assertModelExists($cancelledAppointment->fresh());
    $this->assertDatabaseCount('appointments', 4);
    $cancellation = $cancelledAppointment->cancellationHistories()->sole();
    expect($cancellation->previous_scheduled_at->format('Y-m-d H:i:s'))->toBe('2026-12-09 10:00:00')
        ->and($cancellation->cancelled_by_user_id)->toBe($staff->id)
        ->and($cancellation->source)->toBe('clinic_staff')
        ->and($cancellation->reason)->toBe('Patient requested a different date.');

    Livewire::actingAs($staff)->test(Appointments::class)
        ->call('cancelAppointment', $cancelledAppointment->id)
        ->assertHasNoErrors();
    expect($cancelledAppointment->cancellationHistories()->count())->toBe(1);
    Livewire::actingAs($staff)->test(CheckIns::class)
        ->set('statusFilter', 'cancelled')
        ->assertSee($scheduledCheckIn->full_name)
        ->assertSee('Appointment cancelled');

    Livewire::actingAs($staff)->test(Appointments::class)
        ->call('openForm')
        ->set('patientId', $patient->id)
        ->set('scheduledAt', '2026-12-09T10:00')
        ->set('provider', 'Clinic Staff')
        ->set('appointmentType', 'General Medical')
        ->set('status', 'scheduled')
        ->call('saveAppointment')
        ->assertHasNoErrors();

    expect(Appointment::query()->where('scheduled_at', '2026-12-09 10:00:00')
        ->where('status', 'scheduled')
        ->count())->toBe(4);
});

it('keeps a queue-registered check-in active when its linked appointment is cancelled', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $queueCheckIn = CheckIn::factory()->for($patient)->create([
        'status' => 'registered',
        'queue_number' => 3,
    ]);
    $appointment = Appointment::factory()->for($patient)->for($queueCheckIn)->create([
        'scheduled_at' => '2026-12-09 10:00:00',
        'status' => 'scheduled',
    ]);

    Livewire::actingAs($staff)->test(Appointments::class)
        ->call('cancelAppointment', $appointment->id)
        ->assertHasNoErrors();

    expect($appointment->fresh()->status)->toBe('cancelled')
        ->and($queueCheckIn->fresh()->status)->toBe('registered');
});

it('cancels the linked scheduled check-in when staff cancels from the appointment editor', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $scheduledCheckIn = CheckIn::factory()->for($patient)->create([
        'status' => 'scheduled',
    ]);
    $appointment = Appointment::factory()->for($patient)->for($scheduledCheckIn)->create([
        'scheduled_at' => '2026-12-09 10:00:00',
        'status' => 'scheduled',
    ]);

    Livewire::actingAs($staff)->test(Appointments::class)
        ->call('editAppointment', $appointment->id)
        ->set('status', 'cancelled')
        ->set('cancellationReason', 'Patient requested cancellation.')
        ->call('saveAppointment')
        ->assertHasNoErrors();

    expect($appointment->fresh()->status)->toBe('cancelled')
        ->and($scheduledCheckIn->fresh()->status)->toBe('cancelled')
        ->and($appointment->cancellationHistories()->count())->toBe(1);
});

it('rejects a stale concurrent reschedule without changing the first replacement', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $patient = Patient::factory()->create();
    $appointment = Appointment::factory()->for($patient)->create([
        'scheduled_at' => '2026-12-08 09:00:00',
        'status' => 'scheduled',
    ]);
    markPatientAppointmentIdentityVerified('appointment', $appointment->id);
    $firstClient = Livewire::test(PatientAppointmentRescheduler::class, ['appointmentId' => $appointment->id]);
    $secondClient = Livewire::test(PatientAppointmentRescheduler::class, ['appointmentId' => $appointment->id]);

    $firstClient
        ->call('openReschedule')
        ->set('selectedDate', '2026-12-09')
        ->set('selectedTime', '10:00')
        ->call('reschedule')
        ->assertHasNoErrors();

    $secondClient
        ->call('openReschedule')
        ->set('selectedDate', '2026-12-10')
        ->set('selectedTime', '11:00')
        ->call('reschedule')
        ->assertHasErrors('rescheduleTime');

    expect($appointment->fresh()->scheduled_at->format('Y-m-d H:i:s'))->toBe('2026-12-09 10:00:00')
        ->and($appointment->rescheduleHistories()->count())->toBe(1);
});

it('rejects malformed reschedule dates before checking slot availability', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $patient = Patient::factory()->create();
    $appointment = Appointment::factory()->for($patient)->create([
        'scheduled_at' => '2026-12-08 09:00:00',
        'status' => 'scheduled',
    ]);
    markPatientAppointmentIdentityVerified('appointment', $appointment->id);

    Livewire::test(PatientAppointmentRescheduler::class, ['appointmentId' => $appointment->id])
        ->call('openReschedule')
        ->set('selectedDate', 'not-a-date')
        ->set('selectedTime', '10:00')
        ->call('reschedule')
        ->assertHasErrors('selectedDate');

    expect($appointment->fresh()->scheduled_at->format('Y-m-d H:i:s'))->toBe('2026-12-08 09:00:00')
        ->and($appointment->rescheduleHistories()->count())->toBe(0);
});

it('rolls back appointment history and schedule changes when rescheduling fails mid-transaction', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $patient = Patient::factory()->create();
    $appointment = Appointment::factory()->for($patient)->create([
        'scheduled_at' => '2026-12-08 09:00:00',
        'status' => 'scheduled',
    ]);
    $availability = Mockery::mock(AppointmentAvailability::class);
    $availability->shouldReceive('reserveIfAvailable')
        ->once()
        ->andReturnUsing(function (Carbon $scheduledAt, Closure $reservation): mixed {
            return DB::transaction(function () use ($reservation): never {
                $reservation();
                throw new RuntimeException('Simulated transaction failure.');
            });
        });
    $this->app->instance(AppointmentAvailability::class, $availability);

    expect(fn () => app(AppointmentRescheduler::class)->reschedule(
        $appointment,
        '2026-12-08 09:00:00',
        '2026-12-09 10:00:00',
        'patient',
    ))->toThrow(RuntimeException::class, 'Simulated transaction failure.');

    expect($appointment->fresh()->scheduled_at->format('Y-m-d H:i:s'))->toBe('2026-12-08 09:00:00')
        ->and(AppointmentRescheduleHistory::query()->count())->toBe(0);
});

it('lets clinic staff schedule general medical appointments in an available slot', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create(['email' => 'jamie@example.com']);
    Notification::fake();

    Livewire::actingAs($staff)->test(Appointments::class)
        ->call('openForm')
        ->assertSee('General Medical')
        ->set('patientId', $patient->id)
        ->set('scheduledAt', '2026-12-07T09:00')
        ->set('provider', 'Clinic Staff')
        ->set('appointmentType', 'General Medical')
        ->set('status', 'scheduled')
        ->call('saveAppointment')
        ->assertHasNoErrors()
        ->assertSee('was created');

    $this->assertDatabaseHas('appointments', [
        'patient_id' => $patient->id,
        'scheduled_at' => '2026-12-07 09:00:00',
        'appointment_type' => 'General Medical',
        'status' => 'scheduled',
    ]);
    $appointment = Appointment::query()->where('patient_id', $patient->id)->firstOrFail();
    expect($appointment->scheduled_at->format('Y-m-d H:i:s'))->toBe('2026-12-07 09:00:00')
        ->and($appointment->scheduled_at->timezoneName)->toBe('Asia/Manila')
        ->and($appointment->scheduled_at->toISOString())->toBe('2026-12-07T01:00:00.000000Z');

    Notification::assertSentOnDemand(
        PatientAppointmentConfirmedNotification::class,
        fn (PatientAppointmentConfirmedNotification $notification, array $channels): bool => $notification->scheduledAt === 'Monday, December 7 · 9:00 AM'
            && URL::hasValidSignature(Request::create($notification->statusUrl))
            && $notification->resendTemplateName() === 'appointment_schedule_confirmed'
            && in_array(ResendTemplateChannel::class, $channels, true),
    );
});

it('edits an appointment using Manila wall-clock time without shifting its slot', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $appointment = Appointment::factory()->for($patient)->create([
        'scheduled_at' => '2026-12-07 09:00:00',
        'status' => 'scheduled',
    ]);

    Livewire::actingAs($staff)->test(Appointments::class)
        ->call('editAppointment', $appointment->id)
        ->assertSet('scheduledAt', '2026-12-07T09:00')
        ->set('notes', 'Updated in Manila time')
        ->call('saveAppointment')
        ->assertHasNoErrors()
        ->assertSee('Appointment details were updated.');

    expect($appointment->fresh()->scheduled_at->format('Y-m-d H:i:s'))->toBe('2026-12-07 09:00:00')
        ->and($appointment->fresh()->notes)->toBe('Updated in Manila time');
});

it('records staff-initiated appointment reschedules and secures the replacement slot', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    Notification::fake();
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create(['email' => 'jamie@example.com']);
    $appointment = Appointment::factory()->for($patient)->create([
        'scheduled_at' => '2026-12-08 09:00:00',
        'status' => 'scheduled',
    ]);

    Livewire::actingAs($staff)->test(Appointments::class)
        ->call('editAppointment', $appointment->id)
        ->set('scheduledAt', '2026-12-09T10:00')
        ->call('saveAppointment')
        ->assertHasNoErrors()
        ->assertSee('Appointment details were updated.');

    expect($appointment->fresh()->scheduled_at->format('Y-m-d H:i:s'))->toBe('2026-12-09 10:00:00')
        ->and($appointment->rescheduleHistories()->count())->toBe(1)
        ->and($appointment->rescheduleHistories()->first()->initiated_by)->toBe('clinic_staff');
    $this->assertDatabaseHas('appointment_slot_locks', [
        'slot_at' => '2026-12-09 10:00:00',
    ]);
});

it('prevents clinic staff from overbooking a full appointment slot', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    Appointment::factory()->count(5)->create([
        'scheduled_at' => '2026-12-07 09:00:00',
        'status' => 'scheduled',
    ]);

    Livewire::actingAs($staff)->test(Appointments::class)
        ->call('openForm')
        ->set('patientId', $patient->id)
        ->set('scheduledAt', '2026-12-07T09:00')
        ->set('provider', 'Clinic Staff')
        ->set('appointmentType', 'General Medical')
        ->set('status', 'scheduled')
        ->call('saveAppointment')
        ->assertHasErrors(['scheduledAt'])
        ->assertSee('That date and time is full or unavailable.');

    $this->assertDatabaseCount('appointments', 5);
});

it('shows reserved appointment capacity for each staff-selected date', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $patient = Patient::factory()->create();
    Appointment::factory()->for($patient)->create([
        'scheduled_at' => '2026-12-07 09:00:00',
        'status' => 'scheduled',
    ]);
    CheckIn::factory()->create([
        'requested_at' => '2026-12-07 09:00:00',
        'visit_type' => 'online_appointment',
        'status' => 'pending',
    ]);

    $nineAm = collect(app(AppointmentAvailability::class)->dailySlots('2026-12-07'))
        ->firstWhere('time', '09:00');

    expect($nineAm)->toMatchArray([
        'reserved' => 2,
        'capacity' => 4,
        'remaining' => 2,
        'past' => false,
        'available' => true,
    ]);

    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    Livewire::actingAs($staff)->test(Appointments::class)
        ->assertSee('Appointment time availability')
        ->assertSee('2 of 4 places reserved this hour')
        ->assertSee('Add walk-in');
});

it('marks appointment slots as past according to Manila time', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-07T00:45:00+00:00'));

    $slots = collect(app(AppointmentAvailability::class)->dailySlots('2026-12-07'));
    $eightAm = $slots->firstWhere('time', '08:00');
    $nineAm = $slots->firstWhere('time', '09:00');

    expect($eightAm)->toMatchArray(['past' => true, 'available' => false])
        ->and($nineAm)->toMatchArray(['past' => false, 'available' => true]);
});

it('opens a walk-in appointment form from an available staff slot', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();

    Livewire::actingAs($staff)->test(Appointments::class)
        ->call('scheduleWalkInAt', '2026-12-07 10:00:00')
        ->assertSet('showForm', true)
        ->assertSet('scheduledAt', '2026-12-07T10:00')
        ->assertSet('appointmentType', 'Walk-in Consultation')
        ->set('patientId', $patient->id)
        ->set('provider', 'Clinic Staff')
        ->call('saveAppointment')
        ->assertHasNoErrors()
        ->assertSee('was created');

    $this->assertDatabaseHas('appointments', [
        'patient_id' => $patient->id,
        'scheduled_at' => '2026-12-07 10:00:00',
        'appointment_type' => 'Walk-in Consultation',
        'status' => 'scheduled',
    ]);
});

it('does not open a walk-in appointment form when the selected slot is full', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    Appointment::factory()->count(5)->create([
        'scheduled_at' => '2026-12-07 10:00:00',
        'status' => 'scheduled',
    ]);
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    Livewire::actingAs($staff)->test(Appointments::class)
        ->call('scheduleWalkInAt', '2026-12-07 10:00:00')
        ->assertHasErrors(['scheduledAt'])
        ->assertSet('showForm', false);
});

it('flags an exact patient and time duplicate and notifies active clinic staff', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $otherStaff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $patient = Patient::factory()->create();
    $existingAppointment = Appointment::factory()->for($patient)->create([
        'appointment_code' => 'APT-EXISTING',
        'scheduled_at' => '2026-12-07 09:00:00',
        'provider' => 'Clinic Staff',
        'appointment_type' => 'General Medical',
        'status' => 'scheduled',
    ]);

    Livewire::actingAs($staff)->test(Appointments::class)
        ->call('openForm')
        ->set('patientId', $patient->id)
        ->set('scheduledAt', '2026-12-07T09:00')
        ->set('provider', 'Clinic Staff')
        ->set('appointmentType', 'General Medical')
        ->call('saveAppointment')
        ->assertHasNoErrors()
        ->assertSee('possible duplicate')
        ->assertSee('staff were notified');

    $newAppointment = Appointment::query()->where('appointment_code', '!=', $existingAppointment->appointment_code)->firstOrFail();
    expect($newAppointment->scheduled_at->toDateTimeString())->toBe('2026-12-07 09:00:00');

    foreach ([$staff, $otherStaff] as $recipient) {
        $notification = $recipient->notifications()->firstOrFail();
        expect($notification->type)->toBe(AppointmentDuplicateDetected::class)
            ->and($notification->data['match_score'])->toBe(100)
            ->and($notification->data['existing_appointment_code'])->toBe('APT-EXISTING');
    }

    expect($admin->notifications()->exists())->toBeFalse();

    Livewire::actingAs($otherStaff)->test(UserPresence::class)
        ->assertSee('AI appointment duplicate check')
        ->call('dismissNotification', $notification->id)
        ->assertDontSee('AI appointment duplicate check');

    expect($otherStaff->notifications()->whereNotNull('read_at')->exists())->toBeTrue();
});

it('does not flag different patients booked at the same available time as duplicates', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $existingPatient = Patient::factory()->create();
    $newPatient = Patient::factory()->create();
    Appointment::factory()->for($existingPatient)->create([
        'scheduled_at' => '2026-12-07 09:00:00',
        'status' => 'scheduled',
    ]);

    Livewire::actingAs($staff)->test(Appointments::class)
        ->call('openForm')
        ->set('patientId', $newPatient->id)
        ->set('scheduledAt', '2026-12-07T09:00')
        ->set('provider', 'Clinic Staff')
        ->set('appointmentType', 'General Medical')
        ->call('saveAppointment')
        ->assertHasNoErrors()
        ->assertSee('was created')
        ->assertDontSee('possible duplicate');

    expect(Appointment::query()->count())->toBe(2)
        ->and($staff->notifications()->count())->toBe(0);
});

it('sends a limited queue-call notification without internal queue estimates', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-07T00:00:00+00:00'));
    Notification::fake();
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $checkIn = CheckIn::factory()->for($patient)->create([
        'email' => 'jamie@example.com',
        'status' => 'registered',
        'check_in_date' => '2026-12-07',
        'queue_number' => 12,
    ]);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('callNextPatient')
        ->assertHasNoErrors()
        ->assertSee('Queue #012 has been called. The patient was notified.');

    expect($checkIn->fresh()->status)->toBe('in_consultation');
    Notification::assertSentOnDemand(
        PatientQueueTurnNotification::class,
        fn (PatientQueueTurnNotification $notification): bool => $notification->queueNumber === 12
            && $notification->patientName === $patient->full_name
            && array_keys($notification->resendTemplateVariables(new stdClass)) === [
                'PATIENT_NAME',
                'QUEUE_NUMBER',
                'CALLED_AT',
                'STATUS_URL',
            ],
    );
});

it('links dentist accounts to provider schedules and exposes their configured public slots', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $dentist = User::factory()->create([
        'role' => User::ROLE_DENTIST,
        'approval_status' => User::APPROVAL_APPROVED,
        'is_active' => true,
    ]);

    Livewire::actingAs($staff)->test(Appointments::class)
        ->set('scheduleProviderUserId', $dentist->id)
        ->call('activateSchedule')
        ->assertHasNoErrors()
        ->set('scheduleDate', '2026-12-14')
        ->set('scheduleStartTime', '09:00')
        ->set('scheduleEndTime', '11:00')
        ->call('saveProviderSchedule')
        ->assertHasNoErrors();

    $provider = ClinicProvider::query()->where('user_id', $dentist->id)->firstOrFail();
    $provider->update(['duty_status' => ClinicProvider::DUTY_ON_DUTY]);
    $this->assertDatabaseHas('provider_schedules', [
        'clinic_provider_id' => $provider->id,
        'scheduled_date' => '2026-12-14 00:00:00',
        'start_time' => '09:00:00',
        'end_time' => '11:00:00',
        'availability_status' => 'available',
    ]);

    $this->get(route('patient-appointments.availability', [
        'date' => '2026-12-14',
        'clinic_provider_id' => $provider->id,
    ]))
        ->assertOk()
        ->assertJsonPath('has_active_schedule', true)
        ->assertJsonPath('slots.0.time', '09:00');
});

it('preselects the scheduled provider and patient when creating a walk-in appointment', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $dentist = User::factory()->create([
        'role' => User::ROLE_DENTIST,
        'approval_status' => User::APPROVAL_APPROVED,
        'is_active' => true,
    ]);
    $provider = ClinicProvider::query()->create([
        'name' => $dentist->name,
        'provider_type' => User::ROLE_DENTIST,
        'is_active' => true,
        'user_id' => $dentist->id,
        'duty_status' => ClinicProvider::DUTY_ON_DUTY,
    ]);
    ProviderSchedule::query()->create([
        'clinic_provider_id' => $provider->id,
        'scheduled_date' => '2026-12-07',
        'start_time' => '09:00:00',
        'end_time' => '11:00:00',
        'availability_status' => 'available',
    ]);
    $patient = Patient::factory()->create();

    Livewire::actingAs($staff)->test(Appointments::class)
        ->set('patientFilter', $patient->id)
        ->set('availabilityProviderFilterId', $provider->id)
        ->call('scheduleWalkInAt', '2026-12-07 10:00:00')
        ->assertSet('showForm', true)
        ->assertSet('patientId', $patient->id)
        ->assertSet('clinicProviderId', $provider->id)
        ->assertSet('physicianUserId', $dentist->id)
        ->assertSet('provider', $dentist->name)
        ->call('saveAppointment')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('appointments', [
        'patient_id' => $patient->id,
        'clinic_provider_id' => $provider->id,
        'physician_user_id' => $dentist->id,
        'scheduled_at' => '2026-12-07 10:00:00',
        'appointment_type' => 'Walk-in Consultation',
    ]);
});

it('assigns an online appointment confirmation to its linked physician or dentist account', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $dentist = User::factory()->create([
        'role' => User::ROLE_DENTIST,
        'approval_status' => User::APPROVAL_APPROVED,
        'is_active' => true,
    ]);
    $provider = ClinicProvider::query()->create([
        'name' => $dentist->name,
        'provider_type' => User::ROLE_DENTIST,
        'is_active' => true,
        'user_id' => $dentist->id,
        'duty_status' => ClinicProvider::DUTY_ON_DUTY,
    ]);
    ProviderSchedule::query()->create([
        'clinic_provider_id' => $provider->id,
        'scheduled_date' => '2026-12-07',
        'start_time' => '09:00:00',
        'end_time' => '11:00:00',
        'availability_status' => 'available',
    ]);
    $checkIn = CheckIn::factory()->create([
        'clinic_provider_id' => $provider->id,
        'visit_type' => 'online_appointment',
        'requested_at' => '2026-12-07 10:00:00',
        'status' => 'pending',
        'queue_number' => null,
    ]);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerInQueue', $checkIn->id)
        ->assertHasNoErrors();

    $appointment = Appointment::query()->where('check_in_id', $checkIn->id)->firstOrFail();
    expect($appointment->clinic_provider_id)->toBe($provider->id)
        ->and($appointment->physician_user_id)->toBe($dentist->id)
        ->and($appointment->patient_id)->toBe($checkIn->fresh()->patient_id);
});

it('estimates an approved online appointment from its requested slot, not the earlier review time', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-07T03:00:00+00:00'));
    $checkIn = CheckIn::factory()->create([
        'visit_type' => 'online_appointment',
        'requested_at' => '2026-12-07 12:00:00',
        'status' => 'registered',
        'check_in_date' => '2026-12-07',
        'queue_number' => 2,
        'queue_registered_at' => '2026-12-06 09:00:00',
        'appointments_due_at_registration' => 0,
        'consultations_in_progress_at_registration' => 0,
    ]);

    $statusUrl = URL::temporarySignedRoute(
        'patient-visits.status',
        now()->addDay(),
        ['checkIn' => $checkIn],
    );

    $this->get($statusUrl)
        ->assertOk()
        ->assertSee('Verify to view your status')
        ->assertDontSee('12:15 PM')
        ->assertDontSee('About 15 minutes remaining')
        ->assertDontSee('queue #2');
});

it('keeps queue registration details staff-only and requires identity verification for patient status', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-07T00:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    CheckIn::factory()->create([
        'status' => 'registered',
        'check_in_date' => '2026-12-07',
        'queue_number' => 1,
        'queue_registered_at' => now(),
    ]);
    $checkIn = CheckIn::factory()->for($patient)->create([
        'email' => 'jamie@example.com',
        'status' => 'pending',
        'visit_type' => 'walk_in',
        'check_in_date' => '2026-12-07',
    ]);
    Notification::fake();

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerInQueue', $checkIn->id)
        ->assertHasNoErrors();

    Notification::assertSentOnDemandTimes(PatientQueueRegisteredNotification::class, 0);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->set('statusFilter', 'queue')
        ->assertSee('1 person ahead');

    $this->get(URL::temporarySignedRoute(
        'patient-visits.status',
        now()->addDay(),
        ['checkIn' => $checkIn->fresh()],
    ))
        ->assertSee('Verify to view your status')
        ->assertDontSee('queue #2')
        ->assertDontSee('1 person ahead')
        ->assertDontSee('About 15 minutes remaining');
});

it('sends one appointment reminder the day before a confirmed appointment', function () {
    config(['app.appointment_reminders_enabled' => true]);
    $this->travelTo(new DateTimeImmutable('2026-12-06T16:30:00+00:00'));
    Notification::fake();
    $patient = Patient::factory()->create([
        'email' => 'jamie@example.com',
        'first_name' => 'Jamie',
        'last_name' => 'Rivera',
    ]);
    $checkIn = CheckIn::factory()->for($patient)->create([
        'email' => 'jamie@example.com',
        'status' => 'registered',
        'queue_number' => 4,
        'check_in_date' => '2026-12-06',
    ]);
    $appointment = Appointment::factory()->for($patient)->create([
        'check_in_id' => $checkIn->id,
        'appointment_code' => 'APT-TOMORROW',
        'scheduled_at' => '2026-12-08 10:30:00',
        'status' => 'scheduled',
    ]);
    Appointment::factory()->for($patient)->create([
        'scheduled_at' => '2026-12-08 11:00:00',
        'status' => 'cancelled',
    ]);

    $this->artisan('app:send-appointment-reminders')
        ->expectsOutput('Processed 1 appointment reminder(s).')
        ->assertSuccessful();

    $reminder = null;
    Notification::assertSentOnDemand(
        PatientAppointmentReminderNotification::class,
        function (PatientAppointmentReminderNotification $notification) use (&$reminder): bool {
            $reminder = $notification;

            return true;
        },
    );
    expect($reminder->appointmentCode)->toBe('APT-TOMORROW')
        ->and($reminder->scheduledAt)->toBe('Tuesday, December 8 · 10:30 AM')
        ->and($reminder->idempotencyKey)->toBe("appointment-reminder-{$appointment->id}-{$appointment->scheduled_at->timestamp}")
        ->and($reminder->resendTemplateName())->toBe('appointment_reminder')
        ->and($reminder->resendTemplateVariables(new stdClass))->toBe([
            'PATIENT_NAME' => $patient->full_name,
            'APPOINTMENT_DATE' => 'Tuesday, December 8, 2026',
            'APPOINTMENT_TIME' => '10:30 AM',
            'STATUS_URL' => $reminder->statusUrl ?? '',
        ])
        ->and($reminder->via(new stdClass))->toBe([ResendTemplateChannel::class]);
    event(new NotificationSent(
        Notification::route('mail', 'jamie@example.com'),
        $reminder,
        ResendTemplateChannel::class,
        true,
    ));
    expect($appointment->fresh()->reminder_sent_at)->not->toBeNull();

    $this->artisan('app:send-appointment-reminders')
        ->expectsOutput('Processed 0 appointment reminder(s).')
        ->assertSuccessful();

    Notification::assertSentOnDemandTimes(PatientAppointmentReminderNotification::class, 1);
});

it('does not send appointment reminders while reminders are disabled', function () {
    config(['app.appointment_reminders_enabled' => false]);
    $this->travelTo(new DateTimeImmutable('2026-12-06T16:30:00+00:00'));
    Notification::fake();
    $patient = Patient::factory()->create(['email' => 'jamie@example.com']);
    $appointment = Appointment::factory()->for($patient)->create([
        'scheduled_at' => '2026-12-08 10:30:00',
        'status' => 'scheduled',
    ]);

    $this->artisan('app:send-appointment-reminders')
        ->expectsOutput('Appointment reminders are disabled.')
        ->assertSuccessful();

    Notification::assertSentOnDemandTimes(PatientAppointmentReminderNotification::class, 0);
    expect($appointment->fresh()->reminder_sent_at)->toBeNull();
});

it('does not send queue registration details through Resend to patients', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-07T00:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $checkIn = CheckIn::factory()->for($patient)->create([
        'email' => 'jamie@example.com',
        'status' => 'pending',
        'visit_type' => 'walk_in',
    ]);
    $sender = Mockery::mock(ResendEmailSender::class);
    $sender->shouldNotReceive('send');
    $this->app->instance(ResendEmailSender::class, $sender);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerInQueue', $checkIn->id)
        ->assertHasNoErrors();
});
