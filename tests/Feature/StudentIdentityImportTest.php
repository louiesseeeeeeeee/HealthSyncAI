<?php

use App\Livewire\StudentIdentityImport;
use App\Models\Patient;
use App\Models\PatientIdentity;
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
        'School ID,First Name,Middle Name,Last Name,Date of Birth,Program,Year Level',
        '0000123,Alex,,Santos,2005-04-03,Nursing,First',
        '0010001,Duplicate,,Student,,Nursing,Second',
        '0010001,Repeated,,Student,,Nursing,Second',
        '0000444,Existing,,Student,,Nursing,Third',
        '0000333,Missing,,Year,,Nursing,',
    ]);

    $component = Livewire::actingAs($staff)->test(StudentIdentityImport::class)
        ->set('upload', UploadedFile::fake()->createWithContent('students.csv', $csv))
        ->call('preview')
        ->assertHasNoErrors()
        ->assertSee('Import preview')
        ->assertSee('already exists in the identity directory')
        ->assertSee('appears more than once');

    expect(collect($component->get('previewRows'))->pluck('import_status')->all())
        ->toBe(['ready', 'skipped', 'skipped', 'skipped', 'skipped']);
    $this->assertDatabaseCount('patient_identities', 1);

    $component->call('saveImport')->assertHasNoErrors()->assertSee('1 student identities were imported');

    $importedIdentity = PatientIdentity::query()->where('school_id', '0000123')->sole();
    expect($importedIdentity)
        ->identity_type->toBe('student')
        ->first_name->toBe('Alex')
        ->last_name->toBe('Santos')
        ->school_id->toBe('0000123')
        ->identity_verified_at->toBeNull()
        ->patient_id->toBeNull()
        ->created_by_user_id->toBe($staff->id);
    expect($existingIdentity->fresh()->first_name)->not->toBe('Alex');
    $this->assertDatabaseCount('patients', $patientCount);
    $this->assertDatabaseHas('security_events', [
        'event_type' => SecurityEvent::STUDENT_IDENTITY_IMPORT_COMPLETED,
        'actor_user_id' => $staff->id,
    ]);
    expect(SecurityEvent::query()->where('event_type', SecurityEvent::STUDENT_IDENTITY_IMPORT_COMPLETED)->sole()->metadata)
        ->toMatchArray(['rows_created' => 1, 'rows_skipped' => 4]);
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
            <si><t>School ID</t></si><si><t>First Name</t></si><si><t>Last Name</t></si><si><t>Year Level</t></si>
            <si><t>0000789</t></si><si><t>Jamie</t></si><si><t>Reyes</t></si><si><t>Second</t></si>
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
            'date_of_birth' => '',
            'program' => '',
            'year_level' => 'Second',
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
                <row r="1"><c r="A1" t="inlineStr"><is><t>School ID</t></is></c><c r="B1" t="inlineStr"><is><t>First Name</t></is></c><c r="C1" t="inlineStr"><is><t>Last Name</t></is></c><c r="D1" t="inlineStr"><is><t>Year Level</t></is></c></row>
                <row r="2"><c r="A2" t="inlineStr"><is><t>0000991</t></is></c><c r="B2" t="inlineStr"><is><t>Jordan</t></is></c><c r="C2" t="inlineStr"><is><t>Cruz</t></is></c><c r="D2" t="inlineStr"><is><t>First</t></is></c></row>
            </sheetData>
        </worksheet>
        XML);
    $archive->close();

    try {
        $rows = app(StudentIdentityImportParser::class)->parse($path, 'xlsx');

        expect($rows[0]['school_id'])->toBe('0000991')
            ->and($rows[0]['first_name'])->toBe('Jordan')
            ->and($rows[0]['year_level'])->toBe('First');
    } finally {
        unlink($path);
    }
});

it('accepts UTF-8 BOM headers in CSV imports', function () {
    $path = tempnam(sys_get_temp_dir(), 'student-identity-bom-');
    file_put_contents($path, "\xEF\xBB\xBFSchool ID,First Name,Last Name,Year Level\n0000123,Alex,Santos,First\n");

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
