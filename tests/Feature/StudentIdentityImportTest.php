<?php

use App\Livewire\PatientIdentityTracker;
use App\Livewire\StudentIdentityImport;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\PatientIdentity;
use App\Models\Prescription;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\StudentIdentityImportParser;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

it('imports only new CSV rows as unverified identities after explicit confirmation', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $existingIdentity = PatientIdentity::factory()->create([
        'school_id' => '0000444',
        'identity_verified_at' => null,
    ]);
    $patientCount = Patient::query()->count();
    $csv = implode("\n", [
        'Student Number,First Name,Last Name,Date of Birth',
        '0000123,Alex,Santos,2005-04-03',
        '0010001,Duplicate,Student,2004-01-02',
        '0010001,Repeated,Student,2004-01-02',
        '0000444,Existing,Student,2003-05-06',
        '0000333,Missing,,',
    ]);

    $component = Livewire::actingAs($staff)->test(StudentIdentityImport::class)
        ->set('upload', UploadedFile::fake()->createWithContent('students.csv', $csv))
        ->call('preview')
        ->assertHasNoErrors()
        ->assertSee('Student import preview')
        ->assertSee('already exists in the identity directory')
        ->assertSee('appears more than once');

    expect(collect($component->get('previewRows'))->pluck('import_status')->all())
        ->toBe(['ready', 'skipped', 'skipped', 'skipped', 'failed']);
    $this->assertDatabaseCount('patient_identities', 1);

    $component->call('saveImport')->assertHasNoErrors()->assertSee('1 student identities imported; 3 skipped; 1 failed.');
    expect($component->get('importSummary'))->toMatchArray([
        'successful' => 1,
        'skipped' => 3,
        'failed' => 1,
    ]);

    $importedIdentity = PatientIdentity::query()->where('school_id', '0000123')->sole();
    expect($importedIdentity)
        ->identity_type->toBe('student')
        ->first_name->toBe('Alex')
        ->last_name->toBe('Santos')
        ->school_id->toBe('0000123')
        ->identity_verified_at->toBeNull()
        ->patient_id->toBeNull()
        ->created_by_user_id->toBe($staff->id);
    expect($importedIdentity->year_level)->toBeNull()
        ->and($importedIdentity->program)->toBeNull()
        ->and($importedIdentity->section)->toBeNull();
    expect($existingIdentity->fresh()->first_name)->not->toBe('Alex');
    $this->assertDatabaseCount('patients', $patientCount);
    $this->assertDatabaseHas('security_events', [
        'event_type' => SecurityEvent::IDENTITY_IMPORT_COMPLETED,
        'actor_user_id' => $staff->id,
    ]);
    expect(SecurityEvent::query()->where('event_type', SecurityEvent::STUDENT_IDENTITY_IMPORT_COMPLETED)->sole()->metadata)
        ->toMatchArray(['identity_type' => 'student', 'rows_created' => 1, 'rows_skipped' => 3, 'rows_failed' => 1]);
});

it('denies students access to identity imports', function () {
    $student = User::factory()->create(['role' => User::ROLE_STUDENT]);

    $this->actingAs($student)
        ->get(route('patient-identities.import'))
        ->assertForbidden();
});

it('rejects unsupported file types with a clear validation message', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    Livewire::actingAs($staff)->test(StudentIdentityImport::class)
        ->set('upload', UploadedFile::fake()->createWithContent('students.json', '{"students": []}'))
        ->call('preview')
        ->assertHasErrors(['upload'])
        ->assertSee('Upload a readable CSV, TXT, or XLSX file.');

    $this->assertDatabaseCount('patient_identities', 0);
});

it('parses the first XLSX worksheet and preserves a school ID stored as text', function () {
    if (! class_exists(ZipArchive::class)) {
        $this->markTestSkipped('The PHP ZIP extension is required for XLSX parsing.');
    }

    $path = tempnam(sys_get_temp_dir(), 'student-identity-xlsx-');
    $archive = new ZipArchive;
    expect($archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE))->toBeTrue();
    $archive->addFromString('xl/workbook.xml', <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
            <sheets><sheet name="Students" sheetId="1" r:id="rId1"/></sheets>
        </workbook>
        XML);
    $archive->addFromString('xl/_rels/workbook.xml.rels', <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
            <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
        </Relationships>
        XML);
    $archive->addFromString('xl/sharedStrings.xml', <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
            <si><t>Student Number</t></si><si><t>First Name</t></si><si><t>Last Name</t></si><si><t>Date of Birth</t></si>
            <si><t>0000789</t></si><si><t>Jamie</t></si><si><t>Reyes</t></si><si><t>2005-04-03</t></si>
        </sst>
        XML);
    $archive->addFromString('xl/worksheets/sheet1.xml', <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
            <sheetData>
                <row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c><c r="D1" t="s"><v>3</v></c></row>
                <row r="2"><c r="A2" t="s"><v>4</v></c><c r="B2" t="s"><v>5</v></c><c r="C2" t="s"><v>6</v></c><c r="D2" t="s"><v>7</v></c></row>
            </sheetData>
        </worksheet>
        XML);
    $archive->close();

    try {
        $rows = app(StudentIdentityImportParser::class)->parse($path, 'xlsx');

        expect($rows)->toBe([[
            'row_number' => 2,
            'school_id' => '0000789',
            'first_name' => 'Jamie',
            'middle_name' => '',
            'last_name' => 'Reyes',
            'date_of_birth' => '2005-04-03',
            'program' => '',
            'year_level' => '',
            'section' => '',
        ]]);
    } finally {
        unlink($path);
    }
});

it('parses an inline-string XLSX workbook without a shared-strings file', function () {
    if (! class_exists(ZipArchive::class)) {
        $this->markTestSkipped('The PHP ZIP extension is required for XLSX parsing.');
    }

    $path = tempnam(sys_get_temp_dir(), 'student-identity-inline-xlsx-');
    $archive = new ZipArchive;
    expect($archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE))->toBeTrue();
    $archive->addFromString('xl/workbook.xml', <<<'XML'
        <workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
            <sheets><sheet name="Students" sheetId="1" r:id="rId1"/></sheets>
        </workbook>
        XML);
    $archive->addFromString('xl/_rels/workbook.xml.rels', <<<'XML'
        <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
            <Relationship Id="rId1" Target="worksheets/sheet1.xml"/>
        </Relationships>
        XML);
    $archive->addFromString('xl/worksheets/sheet1.xml', <<<'XML'
        <worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
            <sheetData>
                <row r="1"><c r="A1" t="inlineStr"><is><t>Student Number</t></is></c><c r="B1" t="inlineStr"><is><t>First Name</t></is></c><c r="C1" t="inlineStr"><is><t>Last Name</t></is></c><c r="D1" t="inlineStr"><is><t>Date of Birth</t></is></c></row>
                <row r="2"><c r="A2" t="inlineStr"><is><t>0000991</t></is></c><c r="B2" t="inlineStr"><is><t>Jordan</t></is></c><c r="C2" t="inlineStr"><is><t>Cruz</t></is></c><c r="D2" t="inlineStr"><is><t>2004-02-01</t></is></c></row>
            </sheetData>
        </worksheet>
        XML);
    $archive->close();

    try {
        $rows = app(StudentIdentityImportParser::class)->parse($path, 'xlsx');

        expect($rows[0]['school_id'])->toBe('0000991')
            ->and($rows[0]['first_name'])->toBe('Jordan')
            ->and($rows[0]['date_of_birth'])->toBe('2004-02-01');
    } finally {
        unlink($path);
    }
});

it('imports employee identities independently using the supported employee fields', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    PatientIdentity::factory()->create(['school_id' => 'EMP-0007']);
    $csv = "Employee Number,First Name,Last Name\nEMP-0007,Avery,Reyes\n";

    $component = Livewire::actingAs($staff)->test(StudentIdentityImport::class)
        ->set('identityType', 'employee')
        ->set('upload', UploadedFile::fake()->createWithContent('employees.csv', $csv))
        ->call('preview')
        ->assertHasNoErrors();

    expect($component->get('previewRows')[0]['import_status'])->toBe('ready');

    $component->call('saveImport')
        ->assertHasNoErrors()
        ->assertSee('1 employee identities imported; 0 skipped; 0 failed.');

    $employee = PatientIdentity::query()->where('employee_id', 'EMP-0007')->sole();
    expect($employee)
        ->identity_type->toBe('employee')
        ->school_id->toBeNull()
        ->employee_id->toBe('EMP-0007')
        ->date_of_birth->toBeNull()
        ->department->toBeNull()
        ->position->toBeNull();
});

it('provides separate downloadable identity import templates', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    Livewire::actingAs($staff)->test(StudentIdentityImport::class)
        ->call('downloadStudentTemplate')
        ->assertFileDownloaded('student-identity-import-template.csv');

    Livewire::actingAs($staff)->test(StudentIdentityImport::class)
        ->call('downloadEmployeeTemplate')
        ->assertFileDownloaded('employee-identity-import-template.csv');
});

it('bulk verifies pending mixed identities and deletes only identity records', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create(['patient_number' => 'PAT-IDENTITY-BULK-001']);
    $pendingStudent = PatientIdentity::factory()->create([
        'identity_type' => 'student',
        'identity_verified_at' => null,
    ]);
    $verifiedEmployee = PatientIdentity::factory()->employee()->create([
        'identity_verified_at' => now(),
        'identity_verified_by_user_id' => $staff->id,
    ]);
    $linkedStudent = PatientIdentity::factory()->create([
        'patient_id' => $patient->id,
        'identity_verified_at' => now(),
        'identity_verified_by_user_id' => $staff->id,
    ]);
    $appointment = Appointment::factory()->for($patient)->create();
    $prescription = Prescription::factory()->for($patient)->create();

    $tracker = Livewire::actingAs($staff)->test(PatientIdentityTracker::class)
        ->set('selectAllOnPage', true);

    expect($tracker->get('selectedIdentityIds'))->toHaveCount(3);

    $tracker->set('selectedIdentityIds', [$pendingStudent->id, $verifiedEmployee->id, 999999])
        ->call('bulkVerify')
        ->assertHasNoErrors()
        ->assertSee('1 verified, 1 already verified, 1 missing or failed');

    expect($pendingStudent->fresh()->identity_verified_at)->not->toBeNull()
        ->and($verifiedEmployee->fresh()->identity_verified_at->toDateTimeString())
        ->toBe($verifiedEmployee->identity_verified_at->toDateTimeString());

    $tracker->set('selectedIdentityIds', [$linkedStudent->id, $verifiedEmployee->id, 999999])
        ->call('bulkDelete')
        ->assertHasNoErrors()
        ->assertSee('2 deleted, 0 retained because linked student records exist, 0 failed, and 1 missing');

    $this->assertDatabaseMissing('patient_identities', ['id' => $linkedStudent->id]);
    $this->assertDatabaseMissing('patient_identities', ['id' => $verifiedEmployee->id]);
    $this->assertDatabaseHas('patients', ['id' => $patient->id]);
    $this->assertDatabaseHas('appointments', ['id' => $appointment->id]);
    $this->assertDatabaseHas('prescriptions', ['id' => $prescription->id]);
});

it('accepts UTF-8 BOM headers in CSV imports', function () {
    $path = tempnam(sys_get_temp_dir(), 'student-identity-bom-');
    file_put_contents($path, "\xEF\xBB\xBFStudent Number,First Name,Last Name,Date of Birth\n0000123,Alex,Santos,2005-04-03\n");

    try {
        $rows = app(StudentIdentityImportParser::class)->parse($path, 'csv');

        expect($rows)->toHaveCount(1)
            ->and($rows[0]['school_id'])->toBe('0000123')
            ->and($rows[0]['first_name'])->toBe('Alex');
    } finally {
        unlink($path);
    }
});

it('rejects oversized uncompressed XLSX entries before extracting their contents', function () {
    if (! class_exists(ZipArchive::class)) {
        $this->markTestSkipped('The PHP ZIP extension is required for XLSX parsing.');
    }

    $path = tempnam(sys_get_temp_dir(), 'student-identity-large-xlsx-');
    $archive = new ZipArchive;
    expect($archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE))->toBeTrue();
    $archive->addFromString('xl/workbook.xml', str_repeat('A', 5_000_001));
    $archive->close();

    try {
        expect(fn () => app(StudentIdentityImportParser::class)->parse($path, 'xlsx'))
            ->toThrow(InvalidArgumentException::class, 'XML file that exceeds the import limit');
    } finally {
        unlink($path);
    }
});
