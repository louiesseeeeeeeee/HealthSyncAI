<?php

use App\Livewire\Appointments;
use App\Livewire\CheckIns;
use App\Livewire\UserPresence;
use App\Models\Appointment;
use App\Models\CheckIn;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\AppointmentDuplicateDetected;
use App\Notifications\PatientAppointmentDuplicateDetected;
use App\Notifications\PatientQueueTurnNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

it('omits a full slot when pending requests and appointments reach capacity', function () {
    $this->travelTo('2026-12-07 07:00:00');
    $patient = Patient::factory()->create();
    Appointment::factory()->for($patient)->count(2)->create([
        'scheduled_at' => '2026-12-07 09:00:00',
        'status' => 'scheduled',
    ]);
    CheckIn::factory()->count(2)->create([
        'patient_id' => $patient->id,
        'visit_type' => 'online_appointment',
        'requested_at' => '2026-12-07 09:00:00',
        'status' => 'pending',
    ]);

    $response = $this->get(route('patient-appointments.availability', ['date' => '2026-12-07']));

    $response->assertOk()->assertJsonPath('slots.0.time', '08:00');
    expect(collect($response->json('slots'))->pluck('time'))->not->toContain('09:00');
});

it('stores an online appointment request and shows its signed status page', function () {
    $this->travelTo('2026-12-07 07:00:00');

    $response = $this->post(route('patient-check-in.store'), [
        'visit_type' => 'online_appointment',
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
        ->assertSee('Clinic staff are reviewing your request')
        ->assertSee('Online appointment')
        ->assertSee('8:00 AM');

    $this->assertDatabaseHas('check_ins', [
        'email' => 'jamie@example.com',
        'visit_type' => 'online_appointment',
        'requested_at' => '2026-12-07 08:00:00',
        'status' => 'pending',
        'queue_number' => null,
    ]);
    $this->assertDatabaseCount('appointments', 0);
});

it('alerts clinic staff when a patient requests the time of an existing appointment', function () {
    $this->travelTo('2026-12-07 07:00:00');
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
    $this->travelTo('2026-12-07 07:00:00');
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

it('rejects an online appointment request when its slot fills before submission', function () {
    $this->travelTo('2026-12-07 07:00:00');
    Appointment::factory()->count(4)->create([
        'scheduled_at' => '2026-12-07 09:00:00',
        'status' => 'scheduled',
    ]);

    $this->from(route('patient-check-in'))
        ->post(route('patient-check-in.store'), [
            'visit_type' => 'online_appointment',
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

it('creates an appointment and queue number when clinic staff verify an online request', function () {
    $this->travelTo('2026-12-07 07:00:00');
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $checkIn = CheckIn::factory()->for($patient)->create([
        'visit_type' => 'online_appointment',
        'requested_at' => '2026-12-07 08:00:00',
        'check_in_date' => '2026-12-07',
        'status' => 'pending',
    ]);

    Livewire::actingAs($staff)->test(CheckIns::class)
        ->call('registerInQueue', $checkIn->id)
        ->assertHasNoErrors()
        ->assertSee('added to queue #1');

    expect($checkIn->fresh())
        ->status->toBe('registered')
        ->queue_number->toBe(1);
    expect($checkIn->fresh()->check_in_date->toDateString())->toBe('2026-12-07');
    $this->assertDatabaseHas('appointments', [
        'check_in_id' => $checkIn->id,
        'patient_id' => $patient->id,
        'scheduled_at' => '2026-12-07 08:00:00',
        'appointment_type' => 'General Medical',
        'status' => 'scheduled',
    ]);
});

it('lets clinic staff schedule general medical appointments in an available slot', function () {
    $this->travelTo('2026-12-07 07:00:00');
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();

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
});

it('prevents clinic staff from overbooking a full appointment slot', function () {
    $this->travelTo('2026-12-07 07:00:00');
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    Appointment::factory()->count(4)->create([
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

    $this->assertDatabaseCount('appointments', 4);
});

it('flags an exact patient and time duplicate and notifies active clinic staff', function () {
    $this->travelTo('2026-12-07 07:00:00');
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
    $this->travelTo('2026-12-07 07:00:00');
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

it('emails a signed visit-status link when clinic staff call a patient in the queue', function () {
    $this->travelTo('2026-12-07 08:00:00');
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
        ->assertSee('Queue #12 has been called.');

    expect($checkIn->fresh()->status)->toBe('in_consultation');
    Notification::assertSentOnDemand(
        PatientQueueTurnNotification::class,
        fn (PatientQueueTurnNotification $notification, array $channels): bool => $notification->queueNumber === 12
            && in_array('mail', $channels, true)
            && URL::hasValidSignature(Request::create($notification->statusUrl)),
    );
});

it('estimates an approved online appointment from its requested slot, not the earlier review time', function () {
    $this->travelTo('2026-12-07 11:00:00');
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
        ->assertSee('Monday, December 7 · 12:15 PM')
        ->assertSee('About 15 minutes after your appointment slot.');
});
