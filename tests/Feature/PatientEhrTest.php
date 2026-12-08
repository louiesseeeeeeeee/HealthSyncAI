<?php

use App\Livewire\CheckIns as CheckInsWorkspace;
use App\Livewire\PatientProfile;
use App\Livewire\Patients;
use App\Models\CheckIn;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\PatientConsent;
use App\Models\PatientVaccination;
use App\Models\User;
use App\Support\ClinicTime;
use Database\Seeders\DemoClinicSeeder;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

it('requires authentication to open patient profiles and QR codes', function () {
    $patient = Patient::factory()->create();

    $this->get(route('patients.show', $patient))
        ->assertRedirect(route('login'));
    $this->get(route('patients.qr', $patient))
        ->assertRedirect(route('login'));
});

it('stores structured patient history and emergency contact information', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(Patients::class)
        ->set('firstName', 'Jamie')
        ->set('middleName', 'Marie')
        ->set('lastName', 'Rivera')
        ->set('medicalHistory', 'DEMO ONLY: Example history.')
        ->set('familyHistory', 'DEMO ONLY: Example family history.')
        ->set('emergencyContactName', 'Demo Contact')
        ->set('emergencyContactRelationship', 'Sibling')
        ->set('emergencyContactPhone', '+63 917 000 0101')
        ->call('savePatient')
        ->assertHasNoErrors();

    $patient = Patient::query()->where('first_name', 'Jamie')->firstOrFail();

    $this->assertDatabaseHas('patients', [
        'id' => $patient->id,
        'medical_history' => 'DEMO ONLY: Example history.',
        'family_history' => 'DEMO ONLY: Example family history.',
        'emergency_contact_name' => 'Demo Contact',
        'emergency_contact_relationship' => 'Sibling',
        'emergency_contact_phone' => '+63 917 000 0101',
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('patients.show', $patient))
        ->assertOk()
        ->assertSee('EHR Profile')
        ->assertSee('DEMO ONLY: Example history.');
});

it('allows clinic staff to register a patient without a middle name', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(Patients::class)
        ->set('firstName', 'Jamie')
        ->set('lastName', 'Rivera')
        ->call('savePatient')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('patients', [
        'first_name' => 'Jamie',
        'middle_name' => null,
        'last_name' => 'Rivera',
    ]);
});

it('does not create a second patient record for the same full name and birth date', function () {
    $this->actingAs(User::factory()->create());
    Patient::factory()->create([
        'patient_number' => 'PAT-4321',
        'first_name' => 'Jamie',
        'middle_name' => 'Marie',
        'last_name' => 'Rivera',
        'date_of_birth' => '1994-05-12',
    ]);

    Livewire::test(Patients::class)
        ->set('firstName', 'Jamie')
        ->set('middleName', 'Marie')
        ->set('lastName', 'Rivera')
        ->set('dateOfBirth', '1994-05-12')
        ->call('savePatient')
        ->assertHasErrors(['firstName']);

    $this->assertDatabaseCount('patients', 1);
});

it('flags pending check-ins when clinic staff adds a matching patient record', function () {
    $staff = User::factory()->create();
    $checkIn = CheckIn::factory()->create([
        'patient_id' => null,
        'first_name' => 'Jamie',
        'middle_name' => 'Marie',
        'last_name' => 'Rivera',
        'date_of_birth' => '1994-05-12',
    ]);

    Livewire::actingAs($staff)->test(Patients::class)
        ->set('firstName', 'Jamie')
        ->set('middleName', 'Marie')
        ->set('lastName', 'Rivera')
        ->set('dateOfBirth', '1994-05-12')
        ->call('savePatient')
        ->assertHasNoErrors();

    $patient = Patient::query()
        ->where('first_name', 'Jamie')
        ->where('middle_name', 'Marie')
        ->where('last_name', 'Rivera')
        ->firstOrFail();
    expect($checkIn->fresh()->possible_match_patient_id)->toBe($patient->id);

    Livewire::actingAs($staff)->test(CheckInsWorkspace::class)
        ->assertSee('Possible existing patient')
        ->assertSee($patient->patient_number);
});

it('allows clinic staff to correct a patient number while preserving uniqueness', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['patient_number' => 'PAT-OLD-100']);
    Patient::factory()->create(['patient_number' => 'PAT-EXISTING-200']);

    Livewire::actingAs($staff)->test(Patients::class)
        ->call('editPatient', $patient->id)
        ->set('patientNumber', 'PAT-CORRECTED-101')
        ->call('savePatient')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('patients', [
        'id' => $patient->id,
        'patient_number' => 'PAT-CORRECTED-101',
    ]);

    Livewire::actingAs($staff)->test(Patients::class)
        ->call('editPatient', $patient->id)
        ->set('patientNumber', 'PAT-EXISTING-200')
        ->call('savePatient')
        ->assertHasErrors(['patientNumber' => 'unique']);
});

it('allows clinic staff to edit a patient whose middle name is not recorded', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create(['middle_name' => null]);

    Livewire::actingAs($staff)->test(Patients::class)
        ->call('editPatient', $patient->id)
        ->assertSet('showForm', true)
        ->assertSee('Edit Patient')
        ->set('phone', '555-0199')
        ->call('savePatient')
        ->assertHasNoErrors();

    expect($patient->fresh()->phone)->toBe('555-0199');
});

it('prefills a signed patient check-in and keeps its linked identity server controlled', function () {
    $patient = Patient::factory()->create([
        'first_name' => 'Jamie',
        'middle_name' => null,
        'last_name' => 'Rivera',
        'date_of_birth' => '1990-04-12',
        'phone' => '555-0101',
        'email' => 'jamie@example.com',
        'address' => 'Quezon City',
        'gender' => 'Other',
    ]);
    $showUrl = URL::signedRoute('check-ins.show', ['patient' => $patient]);
    session()->put("patient-identity.verified.patient.{$patient->id}", now()->addMinutes(30)->timestamp);

    $this->get($showUrl)
        ->assertOk()
        ->assertSee('value="Jamie"', false)
        ->assertSee('value="Rivera"', false)
        ->assertSee('value="555-0101"', false)
        ->assertSee('value="jamie@example.com"', false)
        ->assertSee('value="Quezon City"', false)
        ->assertSee('readonly', false);

    $this->post(URL::signedRoute('check-ins.store', ['patient' => $patient]), [
        'first_name' => 'Different',
        'middle_name' => 'Tampered',
        'last_name' => 'Identity',
        'date_of_birth' => '1980-01-01',
        'phone' => '555-0199',
        'email' => 'different@example.com',
        'address' => 'Different address',
        'gender' => 'Male',
        'visit_type' => 'walk_in',
        'reason_for_visit' => 'General consultation',
        'consent_given' => '1',
    ])->assertRedirect();

    $this->assertDatabaseHas('check_ins', [
        'patient_id' => $patient->id,
        'first_name' => 'Jamie',
        'middle_name' => null,
        'last_name' => 'Rivera',
        'date_of_birth' => '1990-04-12 00:00:00',
        'phone' => '555-0199',
        'email' => 'different@example.com',
        'address' => 'Different address',
        'gender' => 'Male',
    ]);

    expect($patient->fresh()->phone)->toBe('555-0101')
        ->and($patient->fresh()->email)->toBe('jamie@example.com');
});

it('soft deletes a patient with a reason and allows clinic staff to restore the record', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['patient_number' => 'PAT-REMOVE-100']);

    Livewire::actingAs($staff)->test(Patients::class)
        ->set('removalPatientId', $patient->id)
        ->call('removePatient')
        ->assertHasErrors(['removalReason' => 'required'])
        ->set('removalReason', 'Duplicate patient record')
        ->call('removePatient')
        ->assertHasNoErrors()
        ->call('showDeletedPatients')
        ->assertSee('Recently removed patients')
        ->assertSee('Duplicate patient record');

    $this->assertSoftDeleted('patients', [
        'id' => $patient->id,
        'deletion_reason' => 'Duplicate patient record',
        'deleted_by_user_id' => $staff->id,
    ]);

    Livewire::actingAs($staff)->test(Patients::class)
        ->call('restorePatient', $patient->id);

    $this->assertDatabaseHas('patients', [
        'id' => $patient->id,
        'deleted_at' => null,
        'deletion_reason' => 'Duplicate patient record',
    ]);
});

it('selects and soft deletes multiple patient records with one removal reason', function () {
    $staff = User::factory()->create();
    $firstPatient = Patient::factory()->create(['last_name' => 'Avery']);
    $secondPatient = Patient::factory()->create(['last_name' => 'Baker']);
    $untouchedPatient = Patient::factory()->create(['last_name' => 'Carter']);
    $medicalRecord = MedicalRecord::factory()->for($firstPatient)->create();

    Livewire::actingAs($staff)->test(Patients::class)
        ->assertSee('Select this page')
        ->call('selectVisiblePatients')
        ->assertSet('selectedPatientIds', [
            $firstPatient->id,
            $secondPatient->id,
            $untouchedPatient->id,
        ])
        ->call('beginBulkPatientRemoval')
        ->set('removalReason', 'Spam patient submissions')
        ->call('removeSelectedPatients')
        ->assertHasNoErrors()
        ->assertSee('3 patient record(s) were moved to Recently removed.');

    $this->assertSoftDeleted('patients', [
        'id' => $firstPatient->id,
        'deletion_reason' => 'Spam patient submissions',
        'deleted_by_user_id' => $staff->id,
    ]);
    $this->assertSoftDeleted('patients', [
        'id' => $secondPatient->id,
        'deletion_reason' => 'Spam patient submissions',
        'deleted_by_user_id' => $staff->id,
    ]);
    $this->assertModelExists($untouchedPatient);
    $this->assertModelExists($medicalRecord);
});

it('requires a removal reason before bulk removing selected patients', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();

    Livewire::actingAs($staff)->test(Patients::class)
        ->set('selectedPatientIds', [$patient->id])
        ->set('removalReason', '   ')
        ->call('removeSelectedPatients')
        ->assertHasErrors(['removalReason']);

    $this->assertModelExists($patient);
});

it('records a vaccination and a consent decision against the selected patient', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $patient = Patient::factory()->create();

    Livewire::test(PatientProfile::class, ['patient' => $patient])
        ->set('vaccineCategory', 'Routine')
        ->set('vaccineName', 'Influenza')
        ->set('vaccineDose', 'Annual dose')
        ->set('vaccineAdministeredAt', now()->toDateString())
        ->set('vaccineLotNumber', 'LOT-DEMO-001')
        ->set('vaccineNotes', 'Synthetic test record.')
        ->call('recordVaccination')
        ->assertHasNoErrors()
        ->assertDontSee('wire:model="vaccineAdministeredBy"', false)
        ->set('consentType', 'Treatment')
        ->set('consentStatus', 'granted')
        ->set('consentRecordedAt', now()->format('Y-m-d\TH:i'))
        ->set('consentNotes', 'Synthetic test decision.')
        ->call('recordConsent')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('patient_vaccinations', [
        'patient_id' => $patient->id,
        'vaccine_name' => 'Influenza',
        'vaccine_category' => 'Routine',
        'dose' => 'Annual dose',
        'administered_by' => $user->name,
        'lot_number' => 'LOT-DEMO-001',
        'notes' => 'Synthetic test record.',
        'recorded_by_user_id' => $user->id,
    ]);
    $this->assertDatabaseHas('patient_consents', [
        'patient_id' => $patient->id,
        'consent_type' => 'Treatment',
        'form_version' => null,
        'status' => 'granted',
        'notes' => 'Synthetic test decision.',
        'recorded_by_user_id' => $user->id,
    ]);
});

it('requires a valid conditional vaccine detail and records it for COVID and other vaccines', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $patient = Patient::factory()->create();

    Livewire::test(PatientProfile::class, ['patient' => $patient])
        ->set('vaccineCategory', 'COVID-19')
        ->set('vaccineName', 'COVID vaccine')
        ->set('vaccineAdministeredAt', ClinicTime::today()->toDateString())
        ->call('recordVaccination')
        ->assertHasErrors(['vaccineCovidBrand' => 'required']);

    Livewire::test(PatientProfile::class, ['patient' => $patient])
        ->set('vaccineCategory', 'COVID-19')
        ->set('vaccineCovidBrand', 'Pfizer-BioNTech')
        ->set('vaccineName', 'COVID vaccine')
        ->set('vaccineAdministeredAt', ClinicTime::today()->toDateString())
        ->call('recordVaccination')
        ->assertHasNoErrors();

    Livewire::test(PatientProfile::class, ['patient' => $patient])
        ->set('vaccineCategory', 'Other')
        ->set('vaccineName', 'Other vaccine')
        ->set('vaccineAdministeredAt', ClinicTime::today()->toDateString())
        ->call('recordVaccination')
        ->assertHasErrors(['vaccineOtherType' => 'required']);

    Livewire::test(PatientProfile::class, ['patient' => $patient])
        ->set('vaccineCategory', 'Other')
        ->set('vaccineOtherType', 'Varicella')
        ->set('vaccineName', 'Varicella vaccine')
        ->set('vaccineAdministeredAt', ClinicTime::today()->toDateString())
        ->call('recordVaccination')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('patient_vaccinations', [
        'patient_id' => $patient->id,
        'vaccine_category' => 'COVID-19',
        'covid_brand' => 'Pfizer-BioNTech',
        'administered_by' => $user->name,
    ]);
    $this->assertDatabaseHas('patient_vaccinations', [
        'patient_id' => $patient->id,
        'vaccine_category' => 'Other',
        'other_vaccine_type' => 'Varicella',
        'administered_by' => $user->name,
    ]);
});

it('records referral history with the authenticated staff member', function () {
    $staff = User::factory()->create();
    $this->actingAs($staff);
    $patient = Patient::factory()->create();

    Livewire::test(PatientProfile::class, ['patient' => $patient])
        ->set('referralDestination', 'Demo Community Clinic')
        ->set('referralSpecialty', 'Ophthalmology')
        ->set('referralReason', 'Synthetic referral test.')
        ->set('referralDate', ClinicTime::today()->toDateString())
        ->set('referralNotes', 'DEMO ONLY')
        ->call('recordReferral')
        ->assertHasNoErrors()
        ->assertSee('Patient referral was recorded.');

    $this->assertDatabaseHas('patient_referrals', [
        'patient_id' => $patient->id,
        'referred_to' => 'Demo Community Clinic',
        'specialty' => 'Ophthalmology',
        'reason' => 'Synthetic referral test.',
        'status' => 'referred',
        'recorded_by_user_id' => $staff->id,
    ]);

    $this->get(route('patients.show', $patient))
        ->assertSee('Patient referrals')
        ->assertSee('Demo Community Clinic')
        ->assertSee('DEMO ONLY');
});

it('rejects future patient referrals without creating history', function () {
    $this->actingAs(User::factory()->create());
    $patient = Patient::factory()->create();

    Livewire::test(PatientProfile::class, ['patient' => $patient])
        ->set('referralDestination', 'Demo Community Clinic')
        ->set('referralDate', ClinicTime::today()->addDay()->toDateString())
        ->call('recordReferral')
        ->assertHasErrors(['referralDate' => 'before_or_equal']);

    $this->assertDatabaseCount('patient_referrals', 0);
});

it('rejects future vaccination dates and incomplete consent decisions', function () {
    $this->actingAs(User::factory()->create());
    $patient = Patient::factory()->create();

    Livewire::test(PatientProfile::class, ['patient' => $patient])
        ->set('vaccineName', 'Influenza')
        ->set('vaccineAdministeredAt', ClinicTime::today()->addDay()->toDateString())
        ->call('recordVaccination')
        ->assertHasErrors(['vaccineAdministeredAt' => 'before_or_equal'])
        ->set('vaccineAdministeredAt', ClinicTime::today()->toDateString())
        ->call('recordConsent')
        ->assertHasErrors(['consentType' => 'required'])
        ->set('consentType', 'Treatment')
        ->set('consentStatus', 'unrecognized')
        ->set('consentRecordedAt', now()->format('Y-m-d\TH:i'))
        ->call('recordConsent')
        ->assertHasErrors(['consentStatus' => 'in']);

    $this->assertDatabaseCount('patient_vaccinations', 0);
    $this->assertDatabaseCount('patient_consents', 0);
});

it('escapes free-text EHR data on the patient profile', function () {
    $this->actingAs(User::factory()->create());
    $dangerousText = '<script>alert(1)</script>';
    $patient = Patient::factory()->create([
        'medical_history' => $dangerousText,
        'family_history' => $dangerousText,
        'allergies' => $dangerousText,
        'emergency_contact_name' => $dangerousText,
        'emergency_contact_relationship' => $dangerousText,
        'emergency_contact_phone' => $dangerousText,
    ]);
    PatientVaccination::factory()->for($patient)->create([
        'vaccine_name' => $dangerousText,
        'dose' => $dangerousText,
        'administered_by' => $dangerousText,
        'lot_number' => $dangerousText,
        'notes' => $dangerousText,
    ]);
    PatientConsent::factory()->for($patient)->create([
        'consent_type' => $dangerousText,
        'notes' => $dangerousText,
    ]);

    $this->get(route('patients.show', $patient))
        ->assertOk()
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee($dangerousText, false);
});

it('renders a local QR code for an authenticated patient profile', function () {
    $this->actingAs(User::factory()->create());
    $patient = Patient::factory()->create();

    $this->get(route('patients.qr', $patient))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml')
        ->assertSee('<svg', false);
});

it('seeds synthetic EHR examples idempotently', function () {
    $this->seed(DemoClinicSeeder::class);
    $this->assertDatabaseCount('patient_vaccinations', 1);
    $this->assertDatabaseCount('patient_consents', 1);

    $this->seed(DemoClinicSeeder::class);

    $patient = Patient::query()->where('patient_number', 'PAT-1001')->firstOrFail();

    expect($patient->medical_history)->toContain('DEMO ONLY');
    $this->assertDatabaseCount('patient_vaccinations', 1);
    $this->assertDatabaseCount('patient_consents', 1);
    $this->assertDatabaseCount('patient_referrals', 1);
    $this->assertDatabaseCount('medical_supplies', 1);
    $this->assertDatabaseCount('medical_supply_transactions', 1);
    $this->assertDatabaseHas('medical_supplies', [
        'sku' => 'DEMO-SUP-001',
        'quantity_on_hand' => 20,
    ]);
});

it('does not add demo clinic records when the application is running in production', function () {
    config(['app.env' => 'production']);

    $this->seed(DemoClinicSeeder::class);

    $this->assertDatabaseCount('patients', 0);
    $this->assertDatabaseCount('appointments', 0);
});
