<?php

use App\Livewire\WorkflowAssistant;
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

it('guides administrators to account management without exposing clinic links', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $this->actingAs($admin);

    Livewire::test(WorkflowAssistant::class)
        ->set('question', 'How do I approve a staff application?')
        ->call('ask')
        ->assertSee('Review applications and manage authorized staff accounts')
        ->assertSee('href="'.route('admin.accounts').'"', false)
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
        ->assertSee('Try asking about account approvals')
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
