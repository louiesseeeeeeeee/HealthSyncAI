<?php

use App\Models\CheckIn;
use App\Models\User;

it('stores public identity details for authorized staff review without exposing them to the patient', function () {
    $this->get(route('patient-check-in'))
        ->assertOk()
        ->assertSee('name="identity_type"', false)
        ->assertSee('name="identity_number"', false);

    $response = $this->post(route('patient-check-in.store'), [
        'first_name' => 'Jamie',
        'last_name' => 'Rivera',
        'identity_type' => 'student',
        'identity_number' => 'SYNTH-STUDENT-100',
        'consent_given' => '1',
    ]);

    $response->assertRedirect();
    $checkIn = CheckIn::query()->firstOrFail();

    expect($checkIn->identity_type)->toBe('student')
        ->and($checkIn->identity_number)->toBe('SYNTH-STUDENT-100');

    $this->get($response->headers->get('Location'))
        ->assertOk()
        ->assertDontSee('SYNTH-STUDENT-100');

    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $this->actingAs($staff)
        ->get(route('check-ins.index'))
        ->assertOk()
        ->assertSee('Identity: Student')
        ->assertSee('SYNTH-STUDENT-100');

    $student = User::factory()->create(['role' => User::ROLE_STUDENT]);
    $this->actingAs($student)
        ->get(route('check-ins.index'))
        ->assertForbidden();
});

it('requires identity type and number together when either is provided', function () {
    $this->from(route('patient-check-in'))
        ->post(route('patient-check-in.store'), [
            'first_name' => 'Jamie',
            'last_name' => 'Rivera',
            'identity_type' => 'employee',
            'consent_given' => '1',
        ])
        ->assertRedirect(route('patient-check-in'))
        ->assertSessionHasErrors('identity_number');

    $this->assertDatabaseCount('check_ins', 0);
});
