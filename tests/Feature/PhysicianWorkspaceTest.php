<?php

use App\Livewire\Appointments as ClinicAppointments;
use App\Livewire\PhysicianConsultations;
use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

it('routes active physicians to a separate workspace and denies other roles', function () {
    $physician = User::factory()->create(['role' => User::ROLE_PHYSICIAN]);
    $dentist = User::factory()->create(['role' => User::ROLE_DENTIST]);
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    $this->actingAs($physician)
        ->get(route('dashboard'))
        ->assertRedirect(route('physician.consultations'));

    $this->actingAs($physician)
        ->get(route('physician.consultations'))
        ->assertOk()
        ->assertSee('Appointments assigned to you');

    $this->actingAs($dentist)
        ->get(route('dashboard'))
        ->assertRedirect(route('physician.consultations'));

    $this->actingAs($dentist)
        ->get(route('physician.consultations'))
        ->assertOk()
        ->assertSee('Appointments assigned to you');

    $this->actingAs($physician)
        ->get(route('super-admin.dashboard'))
        ->assertForbidden();

    $this->actingAs($staff)
        ->get(route('physician.consultations'))
        ->assertForbidden();
});

it('allows authorized clinic staff to assign approved dentists to appointments', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $dentist = User::factory()->create(['role' => User::ROLE_DENTIST]);
    $appointment = Appointment::factory()->create([
        'status' => 'completed',
        'physician_user_id' => null,
    ]);

    Livewire::actingAs($staff)
        ->test(ClinicAppointments::class)
        ->call('editAppointment', $appointment->id)
        ->assertSee($dentist->name)
        ->set('physicianUserId', $dentist->id)
        ->call('saveAppointment')
        ->assertHasNoErrors();

    expect($appointment->fresh()->physician_user_id)->toBe($dentist->id);
});

it('allows clinic staff to assign only approved active physicians to appointments', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $physician = User::factory()->create(['role' => User::ROLE_PHYSICIAN]);
    $inactivePhysician = User::factory()->create([
        'role' => User::ROLE_PHYSICIAN,
        'is_active' => false,
    ]);
    $patientAppointment = Appointment::factory()->create([
        'status' => 'completed',
        'physician_user_id' => null,
    ]);

    Livewire::actingAs($staff)
        ->test(ClinicAppointments::class)
        ->call('editAppointment', $patientAppointment->id)
        ->set('physicianUserId', $physician->id)
        ->call('saveAppointment')
        ->assertHasNoErrors();

    expect($patientAppointment->fresh()->physician_user_id)->toBe($physician->id);

    Livewire::actingAs($staff)
        ->test(ClinicAppointments::class)
        ->call('editAppointment', $patientAppointment->id)
        ->set('physicianUserId', $inactivePhysician->id)
        ->call('saveAppointment')
        ->assertHasErrors(['physicianUserId']);

    expect($patientAppointment->fresh()->physician_user_id)->toBe($physician->id);
});

it('limits physicians to assigned appointments and records consultations in the patient chart', function () {
    $physician = User::factory()->create(['role' => User::ROLE_PHYSICIAN]);
    $otherPhysician = User::factory()->create(['role' => User::ROLE_PHYSICIAN]);
    $assignedAppointment = Appointment::factory()->create([
        'physician_user_id' => $physician->id,
        'status' => 'scheduled',
    ]);
    $unassignedAppointment = Appointment::factory()->create([
        'physician_user_id' => $otherPhysician->id,
        'status' => 'scheduled',
    ]);

    Livewire::actingAs($physician)
        ->test(PhysicianConsultations::class)
        ->assertSee($assignedAppointment->patient->patient_number)
        ->assertDontSee($unassignedAppointment->patient->patient_number);

    expect(fn () => Livewire::actingAs($physician)
        ->test(PhysicianConsultations::class)
        ->call('startConsultation', $unassignedAppointment->id))
        ->toThrow(ModelNotFoundException::class);

    Livewire::actingAs($physician)
        ->test(PhysicianConsultations::class)
        ->call('startConsultation', $assignedAppointment->id)
        ->set('subjective', 'Patient reports a mild headache.')
        ->set('objective', 'Alert and oriented; no acute distress.')
        ->set('assessment', 'Tension headache.')
        ->set('plan', 'Hydration and follow-up if symptoms persist.')
        ->call('saveConsultation')
        ->assertHasNoErrors()
        ->assertSee('Consultation recorded');

    expect($assignedAppointment->fresh()->status)->toBe('completed');
    $record = MedicalRecord::query()->sole();
    expect($record->patient_id)->toBe($assignedAppointment->patient_id)
        ->and($record->appointment_id)->toBe($assignedAppointment->id)
        ->and($record->provider)->toBe($physician->name)
        ->and($record->assessment)->toBe('Tension headache.');

    $event = SecurityEvent::query()
        ->where('event_type', SecurityEvent::PHYSICIAN_CONSULTATION_RECORDED)
        ->sole();
    expect($event->actor_user_id)->toBe($physician->id)
        ->and($event->subject_fingerprint)->toBe(hash_hmac(
            'sha256',
            (string) $assignedAppointment->patient_id,
            config('app.key'),
        ))
        ->and($event->metadata)->toBe(['source' => 'physician_workspace']);
});
