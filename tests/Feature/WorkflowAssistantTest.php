<?php

use App\Livewire\WorkflowAssistant;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Livewire\Livewire;

it('guides clinic staff to the matching workflow', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(WorkflowAssistant::class)
        ->set('question', 'Where do I review QR check-ins?')
        ->call('ask')
        ->assertSee('Review submitted patient details')
        ->assertSee('href="'.route('check-ins.index').'"', false);
});

it('directs administrators to a super admin for account management without exposing clinic links', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $this->actingAs($admin);

    Livewire::test(WorkflowAssistant::class)
        ->set('question', 'How do I approve a staff application?')
        ->call('ask')
        ->assertSee('System accounts can only be created and managed by a Super Admin')
        ->assertDontSee('href="'.route('super-admin.accounts').'"', false)
        ->assertDontSee(route('patients'), false);
});

it('classifies a paraphrased patient-record request for clinic staff', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]));

    Livewire::test(WorkflowAssistant::class)
        ->set('question', 'Can you help me locate a patient chart?')
        ->call('ask')
        ->assertSee('Search patient records')
        ->assertSee('href="'.route('patients').'"', false);
});

it('routes plural appointment and prescription requests to their staff workspaces', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]));
    $assistant = Livewire::test(WorkflowAssistant::class);

    $assistant->set('question', 'Where do I find appointments and queue?')
        ->call('ask')
        ->assertSet('destinationRoute', 'appointments');

    $assistant->set('question', 'Where can I find prescriptions?')
        ->call('ask')
        ->assertSet('destinationRoute', 'prescriptions');
});

it('does not route administrators to clinic-only patient or prescription pages', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $this->actingAs($admin);

    Livewire::test(WorkflowAssistant::class)
        ->set('question', 'Where can I see medication orders?')
        ->call('ask')
        ->assertSee('This clinic workflow is managed by clinic staff')
        ->assertDontSee(route('prescriptions'), false)
        ->assertDontSee(route('patients'), false);
});

it('keeps unrecognized navigation questions from receiving a guessed destination', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]));

    Livewire::test(WorkflowAssistant::class)
        ->set('question', 'Can you help me?')
        ->call('ask')
        ->assertSet('destinationRoute', null)
        ->assertSee('Try asking about patient check-in');
});

it('opens and closes the assistant panel', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(WorkflowAssistant::class)
        ->assertSet('isOpen', false)
        ->assertDontSee('Not sure where to go?')
        ->call('toggle')
        ->assertSet('isOpen', true)
        ->assertSee('Not sure where to go?')
        ->call('close')
        ->assertSet('isOpen', false)
        ->assertDontSee('Not sure where to go?');
});

it('shows the assistant launcher in the patient registration workspace', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('patients'))
        ->assertSee('AI assistant')
        ->assertSee('Register Patient');
});

it('shows clinic staff the patients scheduled within a requested time window', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-07T03:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $scheduledPatient = Patient::factory()->create([
        'first_name' => 'Morgan',
        'middle_name' => null,
        'last_name' => 'Lee',
    ]);
    $patientAtWindowEnd = Patient::factory()->create([
        'first_name' => 'Avery',
        'middle_name' => null,
        'last_name' => 'Beyond',
    ]);
    Appointment::factory()->for($scheduledPatient)->create([
        'scheduled_at' => '2026-12-07 12:30:00',
        'appointment_type' => 'General Medical',
        'status' => 'scheduled',
    ]);
    Appointment::factory()->for($patientAtWindowEnd)->create([
        'scheduled_at' => '2026-12-07 13:00:00',
        'status' => 'scheduled',
    ]);

    Livewire::actingAs($staff)->test(WorkflowAssistant::class)
        ->set('question', 'Who is scheduled from 12 PM to 1 PM today?')
        ->call('ask')
        ->assertSet('destinationRoute', 'appointments')
        ->assertSee('Morgan Lee')
        ->assertSee('12:30 PM')
        ->assertSee('General Medical')
        ->assertDontSee('Avery Beyond');
});

it('does not disclose scheduled patient names to administrators', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-07T03:00:00+00:00'));
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $patient = Patient::factory()->create([
        'first_name' => 'Private',
        'middle_name' => null,
        'last_name' => 'Patient',
    ]);
    Appointment::factory()->for($patient)->create([
        'scheduled_at' => '2026-12-07 12:30:00',
        'status' => 'scheduled',
    ]);

    Livewire::actingAs($admin)->test(WorkflowAssistant::class)
        ->set('question', 'Who is scheduled from 12 PM to 1 PM today?')
        ->call('ask')
        ->assertSee('This clinic workflow is managed by clinic staff')
        ->assertDontSee('Private Patient')
        ->assertDontSee(route('appointments'), false);
});

it('directs staff account-approval questions to administrators', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    Livewire::actingAs($staff)->test(WorkflowAssistant::class)
        ->set('question', 'How do I approve a staff application?')
        ->call('ask')
        ->assertSee('System accounts can only be created and managed by a Super Admin')
        ->assertDontSee(route('super-admin.accounts'), false);
});

it('returns role-specific workspace navigation links for clinic staff', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    Livewire::actingAs($staff)->test(WorkflowAssistant::class)
        ->set('question', 'How do I navigate my workspace?')
        ->call('ask')
        ->assertSet('destinationRoute', 'dashboard')
        ->assertSee('Patient Check-in')
        ->assertSee('Appointments and queue')
        ->assertSee('href="'.route('patients').'"', false)
        ->assertSee('href="'.route('prescriptions').'"', false);
});

it('makes the navigation assistant available to Super Admins without exposing clinic-only links', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

    $this->actingAs($superAdmin)
        ->get(route('super-admin.dashboard'))
        ->assertOk()
        ->assertSee('AI assistant');

    Livewire::actingAs($superAdmin)->test(WorkflowAssistant::class)
        ->set('question', 'Where can I find the workspace navigation?')
        ->call('ask')
        ->assertSet('destinationRoute', 'super-admin.dashboard')
        ->assertSee('Accounts & roles')
        ->assertSee('System monitoring')
        ->assertSee('Security center')
        ->assertSee('href="'.route('super-admin.accounts').'"', false)
        ->assertDontSee(route('patients'), false)
        ->assertDontSee(route('appointments'), false);
});

it('makes the navigation assistant available to Physicians and Dentists without clinic staff links', function () {
    $physician = User::factory()->create(['role' => User::ROLE_PHYSICIAN]);

    $this->actingAs($physician)
        ->get(route('physician.consultations'))
        ->assertOk()
        ->assertSee('AI assistant');

    Livewire::actingAs($physician)->test(WorkflowAssistant::class)
        ->set('question', 'How do I navigate this workspace?')
        ->call('ask')
        ->assertSet('destinationRoute', 'physician.consultations')
        ->assertSee('Assigned Consultations')
        ->assertSee('href="'.route('physician.consultations').'"', false)
        ->assertDontSee(route('patients'), false)
        ->assertDontSee(route('appointments'), false);
});

it('shows administrators their permitted navigation without linking to clinic-only patient data', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

    Livewire::actingAs($admin)->test(WorkflowAssistant::class)
        ->set('question', 'How do I navigate my workspace?')
        ->call('ask')
        ->assertSet('destinationRoute', 'dashboard')
        ->assertSee('Student & Employee Identities')
        ->assertSee('href="'.route('patient-identities').'"', false)
        ->assertDontSee(route('patients'), false)
        ->assertDontSee(route('prescriptions'), false);
});
