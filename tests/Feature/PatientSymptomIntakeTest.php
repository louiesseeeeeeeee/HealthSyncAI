<?php

use App\Livewire\CheckIns as CheckInsWorkspace;
use App\Models\CheckIn;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

it('stores a sanitized patient-reported summary only after successful application submission', function () {
    $response = $this->post(route('patient-check-in.store'), [
        'visit_type' => 'walk_in',
        'first_name' => 'Jamie',
        'last_name' => 'Rivera',
        'consent_given' => '1',
        'symptom_main_complaint' => 'Headache <script>alert(1)</script>',
        'symptom_symptoms' => 'Mild pain',
        'symptom_started_when' => 'Yesterday morning',
        'symptom_duration_days' => '2',
        'symptom_severity' => '4',
        'symptom_frequency' => 'Once daily',
        'symptom_other_concerns' => 'Nausea',
        'symptom_summary' => 'Forged AI summary',
    ]);

    $response->assertRedirect();
    $checkIn = CheckIn::query()->firstOrFail();

    expect($checkIn->patient_id)->toBeNull()
        ->and($checkIn->symptom_summary)->toBeNull()
        ->and($checkIn->symptom_concern)->toBe([
            'main_complaint' => 'Headache <script>alert(1)</script>',
            'symptoms' => 'Mild pain',
            'started_when' => 'Yesterday morning',
            'duration_days' => 2,
            'severity' => 4,
            'frequency' => 'Once daily',
            'other_concerns' => 'Nausea',
        ]);

    $this->assertDatabaseCount('patients', 0);

    $this->get($response->headers->get('Location'))
        ->assertDontSee('Main complaint:')
        ->assertDontSee('Mild pain');

    Livewire::actingAs(User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]))
        ->test(CheckInsWorkspace::class)
        ->assertSee('No AI summary was generated')
        ->assertSee('Yesterday morning')
        ->assertSee('Headache &lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

it('does not save or flash an incomplete guided intake', function () {
    $response = $this->from(route('patient-check-in'))->post(route('patient-check-in.store'), [
        'visit_type' => 'walk_in',
        'first_name' => 'Jamie',
        'last_name' => 'Rivera',
        'consent_given' => '1',
        'symptom_main_complaint' => 'Headache',
    ]);

    $response->assertRedirect(route('patient-check-in'))
        ->assertSessionHasErrors('symptom_symptoms');

    expect(session()->getOldInput('symptom_main_complaint'))->toBeNull();

    $this->assertDatabaseCount('check_ins', 0);
    $this->assertDatabaseCount('patients', 0);
});

it('adds a submitted summary to the verified patient without duplicating it during staff review', function () {
    $patient = Patient::factory()->create([
        'remarks' => 'Existing staff note.',
    ]);
    session()->put(
        "patient-identity.verified.patient.{$patient->id}",
        now()->addMinutes(30)->timestamp,
    );

    $response = $this->post(URL::signedRoute('check-ins.store', ['patient' => $patient]), [
        'visit_type' => 'walk_in',
        'consent_given' => '1',
        'symptom_main_complaint' => 'Cough',
        'symptom_symptoms' => 'Dry cough',
        'symptom_started_when' => 'Three days ago',
        'symptom_duration_days' => '3',
        'symptom_severity' => '2',
        'symptom_frequency' => 'Several times a day',
    ]);

    $response->assertRedirect();
    $checkIn = CheckIn::query()->firstOrFail();
    $patient = $patient->fresh();

    expect($checkIn->patient_id)->toBe($patient->id)
        ->and($checkIn->symptom_concern['main_complaint'])->toBe('Cough')
        ->and($checkIn->symptom_summary)->toBeNull()
        ->and($patient->remarks)->toBe('Existing staff note.');

    Livewire::actingAs(User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]))
        ->test(CheckInsWorkspace::class)
        ->call('registerInQueue', $checkIn->id)
        ->assertHasNoErrors();

    expect($patient->fresh()->remarks)->toBe('Existing staff note.');
    $this->assertDatabaseCount('patients', 1);
});

it('retains a new applicant concern on the check-in without inventing a summary or remark', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $checkIn = CheckIn::factory()->create([
        'patient_id' => null,
        'symptom_concern' => [
            'main_complaint' => 'Sore throat',
            'symptoms' => 'Pain when swallowing',
            'duration_days' => 2,
            'severity' => 3,
            'frequency' => 'Often',
            'other_concerns' => null,
        ],
        'first_name' => 'Jamie',
        'last_name' => 'Rivera',
    ]);

    Livewire::actingAs($staff)->test(CheckInsWorkspace::class)
        ->assertSee('No AI summary was generated')
        ->assertSee('Sore throat')
        ->call('registerAsNewPatient', $checkIn->id)
        ->assertHasNoErrors();

    $resolvedCheckIn = $checkIn->fresh();
    $patient = Patient::query()->findOrFail($resolvedCheckIn->patient_id);

    expect($resolvedCheckIn->symptom_concern['main_complaint'])->toBe('Sore throat')
        ->and($resolvedCheckIn->symptom_summary)->toBeNull()
        ->and($patient->remarks)->toBeNull();

    $this->assertDatabaseCount('patients', 1);
});

it('limits patient remarks to clinic staff and administrators', function () {
    $patient = Patient::factory()->create([
        'remarks' => '<script>alert(1)</script>'."\n".'Private patient-reported note.',
    ]);

    $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
        ->get(route('patients.show', $patient))
        ->assertSee('Remarks')
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false);

    $this->actingAs(User::factory()->create(['role' => User::ROLE_STUDENT]))
        ->get(route('patients.show', $patient))
        ->assertForbidden();
});

it('refuses to roll back persisted symptom concerns and patient remarks', function () {
    $patient = Patient::factory()->create(['remarks' => 'Keep this clinical note.']);
    $checkIn = CheckIn::factory()->create([
        'symptom_concern' => ['main_complaint' => 'Keep this concern.'],
        'symptom_summary' => 'Keep this summary.',
    ]);
    $migration = require database_path('migrations/2026_12_08_132802_add_symptom_intake_remarks_to_check_ins_and_patients.php');

    expect(fn () => $migration->down())
        ->toThrow(LogicException::class, 'Patient symptom data and remarks are retained');

    expect($patient->fresh()->remarks)->toBe('Keep this clinical note.')
        ->and($checkIn->fresh()->symptom_concern)->toBe(['main_complaint' => 'Keep this concern.'])
        ->and($checkIn->fresh()->symptom_summary)->toBe('Keep this summary.')
        ->and(Schema::hasColumn('patients', 'remarks'))->toBeTrue()
        ->and(Schema::hasColumn('check_ins', 'symptom_concern'))->toBeTrue()
        ->and(Schema::hasColumn('check_ins', 'symptom_summary'))->toBeTrue();
});
