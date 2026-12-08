<?php

namespace App\Livewire;

use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\PatientIdentity;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\SecurityEventRecorder;
use App\Services\StudentIdentityImportParser;
use App\Support\ClinicTime;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentIdentityImport extends Component
{
    use AuthorizesClinicStaff;
    use WithFileUploads;

    public string $identityType = 'student';

    public ?TemporaryUploadedFile $upload = null;

    /**
     * @var list<array{
     *   row_number: int,
     *   school_id: string,
     *   first_name: string,
     *   middle_name: string,
     *   last_name: string,
     *   date_of_birth: string,
     *   program: string,
     *   year_level: string,
     *   section: string,
     *   import_status?: string,
     *   errors?: list<string>
     * }>
     */
    public array $previewRows = [];

    /**
     * @var array{
     *   successful: int,
     *   skipped: int,
     *   failed: int,
     *   records: list<array{row_number: int, status: string, reason: string}>
     * }
     */
    public array $importSummary = [];

    public function preview(StudentIdentityImportParser $parser): void
    {
        $validated = $this->validate([
            'identityType' => ['required', Rule::in(['student', 'employee'])],
            'upload' => ['required', 'file', 'max:5120'],
        ]);
        $extension = strtolower($validated['upload']->getClientOriginalExtension());
        $path = $validated['upload']->getRealPath();

        if (! in_array($extension, ['csv', 'txt', 'xlsx'], true) || ! is_string($path)) {
            $this->addError('upload', 'Upload a readable CSV, TXT, or XLSX file.');

            return;
        }

        try {
            $rows = $this->identityType === 'student'
                ? $parser->parse($path, $extension)
                : $parser->parseEmployees($path, $extension);
        } catch (InvalidArgumentException $exception) {
            $this->addError('upload', $exception->getMessage());

            return;
        }

        if ($rows === []) {
            $this->addError('upload', 'The file contains no identity rows to import.');

            return;
        }

        $this->previewRows = $this->classifyRows($rows, $this->identityType);
        $this->resetValidation('upload');
    }

    public function saveImport(SecurityEventRecorder $events): void
    {
        if ($this->previewRows === []) {
            $this->addError('previewRows', 'Preview a file before confirming an import.');

            return;
        }

        $validated = $this->validate([
            'identityType' => ['required', Rule::in(['student', 'employee'])],
            'previewRows' => ['required', 'array', 'max:500'],
            'previewRows.*' => ['required', 'array'],
            'previewRows.*.row_number' => ['nullable', 'integer', 'min:1'],
            'previewRows.*.school_id' => ['nullable', 'string', 'max:50'],
            'previewRows.*.employee_id' => ['nullable', 'string', 'max:50'],
            'previewRows.*.first_name' => ['nullable', 'string', 'max:100'],
            'previewRows.*.middle_name' => ['nullable', 'string', 'max:100'],
            'previewRows.*.last_name' => ['nullable', 'string', 'max:100'],
            'previewRows.*.date_of_birth' => ['nullable', 'string', 'max:50'],
            'previewRows.*.program' => ['nullable', 'string', 'max:150'],
            'previewRows.*.year_level' => ['nullable', 'string', 'max:50'],
            'previewRows.*.section' => ['nullable', 'string', 'max:100'],
            'previewRows.*.department' => ['nullable', 'string', 'max:150'],
            'previewRows.*.position' => ['nullable', 'string', 'max:150'],
        ]);
        $rows = array_map(fn (array $row): array => [
            'row_number' => (int) ($row['row_number'] ?? 0),
            'school_id' => strtoupper(trim((string) ($row['school_id'] ?? ''))),
            'employee_id' => strtoupper(trim((string) ($row['employee_id'] ?? ''))),
            'first_name' => trim((string) ($row['first_name'] ?? '')),
            'middle_name' => trim((string) ($row['middle_name'] ?? '')),
            'last_name' => trim((string) ($row['last_name'] ?? '')),
            'date_of_birth' => trim((string) ($row['date_of_birth'] ?? '')),
            'program' => trim((string) ($row['program'] ?? '')),
            'year_level' => trim((string) ($row['year_level'] ?? '')),
            'section' => trim((string) ($row['section'] ?? '')),
            'department' => trim((string) ($row['department'] ?? '')),
            'position' => trim((string) ($row['position'] ?? '')),
        ], $validated['previewRows']);
        $classified = $this->classifyRows($rows, $this->identityType);
        $validRows = array_values(array_filter(
            $classified,
            fn (array $row): bool => $row['import_status'] === 'ready',
        ));

        if ($validRows === []) {
            $this->previewRows = $classified;
            $this->importSummary = $this->summarizeRows($classified, false);
            $this->addError('previewRows', 'No new valid identities are available to import.');

            return;
        }

        $identityType = $this->identityType;
        DB::transaction(function () use ($validRows, $classified, $events, $identityType): void {
            foreach ($validRows as $row) {
                $identity = new PatientIdentity([
                    'identity_type' => $identityType,
                    'school_id' => $identityType === 'student' ? $row['school_id'] : null,
                    'employee_id' => $identityType === 'employee' ? $row['employee_id'] : null,
                    'first_name' => $row['first_name'],
                    'middle_name' => $row['middle_name'] ?: null,
                    'last_name' => $row['last_name'],
                    'date_of_birth' => $row['date_of_birth'] ?: null,
                    'program' => $identityType === 'student' ? ($row['program'] ?: null) : null,
                    'year_level' => $identityType === 'student' ? ($row['year_level'] ?: null) : null,
                    'section' => $identityType === 'student' ? ($row['section'] ?: null) : null,
                    'department' => $identityType === 'employee' ? ($row['department'] ?: null) : null,
                    'position' => $identityType === 'employee' ? ($row['position'] ?: null) : null,
                ]);
                $identity->forceFill([
                    'created_by_user_id' => auth()->id(),
                    'updated_by_user_id' => auth()->id(),
                ])->save();
            }

            $metadata = [
                'identity_type' => $identityType,
                'rows_created' => count($validRows),
                'rows_skipped' => count(array_filter(
                    $classified,
                    fn (array $row): bool => $row['import_status'] === 'skipped',
                )),
                'rows_failed' => count(array_filter(
                    $classified,
                    fn (array $row): bool => $row['import_status'] === 'failed',
                )),
            ];
            $events->record(
                SecurityEvent::IDENTITY_IMPORT_COMPLETED,
                actor: auth()->user(),
                metadata: $metadata,
            );

            if ($identityType === 'student') {
                $events->record(
                    SecurityEvent::STUDENT_IDENTITY_IMPORT_COMPLETED,
                    actor: auth()->user(),
                    metadata: $metadata,
                );
            }
        });

        $this->importSummary = $this->summarizeRows($classified, true);
        $this->reset('upload', 'previewRows');
        $this->resetValidation();
        session()->flash(
            'status',
            "{$this->importSummary['successful']} {$identityType} identities imported; {$this->importSummary['skipped']} skipped; {$this->importSummary['failed']} failed.",
        );
    }

    public function discardPreview(): void
    {
        $this->reset('upload', 'previewRows', 'importSummary');
        $this->resetValidation();
    }

    public function downloadStudentTemplate(): StreamedResponse
    {
        return $this->templateDownload(
            'student-identity-import-template.csv',
            "Student Number,First Name,Middle Name,Last Name,Date of Birth,Year Level,Section,Program\n",
        );
    }

    public function downloadEmployeeTemplate(): StreamedResponse
    {
        return $this->templateDownload(
            'employee-identity-import-template.csv',
            "Employee Number,First Name,Middle Name,Last Name,Date of Birth,Department,Position\n",
        );
    }

    private function templateDownload(string $filename, string $headers): StreamedResponse
    {
        return response()->streamDownload(
            static function () use ($headers): void {
                echo $headers;
            },
            $filename,
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    public function render(): View
    {
        return view('livewire.student-identity-import', [
            'yearLevels' => User::STUDENT_YEAR_LEVELS,
        ]);
    }

    /**
     * @param  list<array{
     *   row_number: int,
     *   school_id: string,
     *   first_name: string,
     *   middle_name: string,
     *   last_name: string,
     *   date_of_birth: string,
     *   program: string,
     *   year_level: string,
     *   section: string
     * }>  $rows
     * @return list<array{
     *   row_number: int,
     *   school_id: string,
     *   first_name: string,
     *   middle_name: string,
     *   last_name: string,
     *   date_of_birth: string,
     *   program: string,
     *   year_level: string,
     *   section: string,
     *   import_status: string,
     *   errors: list<string>
     * }>
     */
    private function classifyRows(array $rows, string $identityType): array
    {
        $identityField = $identityType === 'student' ? 'school_id' : 'employee_id';
        $identifiers = array_values(array_unique(array_filter(array_map(
            fn (array $row): string => strtoupper(trim((string) ($row[$identityField] ?? ''))),
            $rows,
        ))));
        $existingIds = PatientIdentity::query()
            ->where('identity_type', $identityType)
            ->whereIn($identityField, $identifiers)
            ->pluck($identityField)
            ->map(fn (string $identifier): string => strtoupper(trim($identifier)))
            ->flip()
            ->all();
        $idCounts = array_count_values(array_filter(array_map(
            fn (array $row): string => strtoupper(trim((string) ($row[$identityField] ?? ''))),
            $rows,
        )));
        $classified = [];

        foreach ($rows as $row) {
            $row = $identityType === 'student'
                ? [
                    'row_number' => (int) ($row['row_number'] ?? 0),
                    'school_id' => strtoupper(trim((string) ($row['school_id'] ?? ''))),
                    'employee_id' => '',
                    'first_name' => trim((string) ($row['first_name'] ?? '')),
                    'middle_name' => trim((string) ($row['middle_name'] ?? '')),
                    'last_name' => trim((string) ($row['last_name'] ?? '')),
                    'date_of_birth' => trim((string) ($row['date_of_birth'] ?? '')),
                    'program' => trim((string) ($row['program'] ?? '')),
                    'year_level' => trim((string) ($row['year_level'] ?? '')) ?: null,
                    'section' => trim((string) ($row['section'] ?? '')) ?: null,
                    'department' => '',
                    'position' => '',
                ]
                : [
                    'row_number' => (int) ($row['row_number'] ?? 0),
                    'school_id' => '',
                    'employee_id' => strtoupper(trim((string) ($row['employee_id'] ?? ''))),
                    'first_name' => trim((string) ($row['first_name'] ?? '')),
                    'middle_name' => trim((string) ($row['middle_name'] ?? '')),
                    'last_name' => trim((string) ($row['last_name'] ?? '')),
                    'date_of_birth' => trim((string) ($row['date_of_birth'] ?? '')) ?: null,
                    'program' => '',
                    'year_level' => null,
                    'section' => '',
                    'department' => trim((string) ($row['department'] ?? '')),
                    'position' => trim((string) ($row['position'] ?? '')),
                ];
            $rules = [
                $identityField => ['required', 'string', 'max:50'],
                'first_name' => ['required', 'string', 'max:100'],
                'middle_name' => ['nullable', 'string', 'max:100'],
                'last_name' => ['required', 'string', 'max:100'],
                'date_of_birth' => [
                    $identityType === 'student' ? 'required' : 'nullable',
                    'date',
                    'before_or_equal:'.ClinicTime::today()->toDateString(),
                ],
            ];
            if ($identityType === 'student') {
                $rules += [
                    'program' => ['nullable', 'string', 'max:150'],
                    'year_level' => ['nullable', 'string', 'max:50'],
                    'section' => ['nullable', 'string', 'max:100'],
                ];
                if ($row['year_level'] !== null) {
                    $rules['year_level'][] = Rule::in(User::STUDENT_YEAR_LEVELS);
                }
            } else {
                $rules += [
                    'department' => ['nullable', 'string', 'max:150'],
                    'position' => ['nullable', 'string', 'max:150'],
                ];
            }

            $validator = Validator::make($row, $rules);
            $errors = array_values($validator->errors()->all());
            $identifier = $row[$identityField];

            if ($identifier !== '' && ($idCounts[$identifier] ?? 0) > 1) {
                $errors[] = 'This identifier appears more than once in the file.';
            } elseif ($identifier !== '' && isset($existingIds[$identifier])) {
                $label = $identityType === 'student' ? 'Student Number' : 'Employee Number';
                $errors[] = "This {$label} already exists in the identity directory.";
            }

            $isInvalid = $validator->errors()->isNotEmpty();
            $isDuplicate = count($errors) > $validator->errors()->count();
            $classified[] = [
                ...$row,
                'import_status' => $isInvalid ? 'failed' : ($isDuplicate ? 'skipped' : 'ready'),
                'errors' => $errors,
            ];
        }

        return $classified;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{
     *   successful: int,
     *   skipped: int,
     *   failed: int,
     *   records: list<array{row_number: int, status: string, reason: string}>
     * }
     */
    private function summarizeRows(array $rows, bool $importReadyRows): array
    {
        $successful = $importReadyRows
            ? count(array_filter($rows, fn (array $row): bool => $row['import_status'] === 'ready'))
            : 0;
        $skipped = count(array_filter($rows, fn (array $row): bool => $row['import_status'] === 'skipped'));
        $failed = count(array_filter($rows, fn (array $row): bool => $row['import_status'] === 'failed'));
        $records = array_map(function (array $row) use ($importReadyRows): array {
            $status = match ($row['import_status']) {
                'ready' => $importReadyRows ? 'Imported' : 'Ready',
                'skipped' => 'Skipped',
                default => 'Failed',
            };

            return [
                'row_number' => (int) $row['row_number'],
                'status' => $status,
                'reason' => $row['errors'] === []
                    ? ($status === 'Imported' ? 'Imported as an unverified identity.' : 'Ready to import.')
                    : implode(' ', $row['errors']),
            ];
        }, $rows);

        return [
            'successful' => $successful,
            'skipped' => $skipped,
            'failed' => $failed,
            'records' => $records,
        ];
    }
}
