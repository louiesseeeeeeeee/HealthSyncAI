<?php

namespace App\Livewire;

use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\PatientIdentity;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\SecurityEventRecorder;
use App\Services\GeminiService;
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

class StudentIdentityImport extends Component
{
    use AuthorizesClinicStaff;
    use WithFileUploads;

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
     *   import_status?: string,
     *   errors?: list<string>
     * }>
     */
    public array $previewRows = [];

    public function preview(StudentIdentityImportParser $parser, GeminiService $gemini): void
    {
        $validated = $this->validate([
            'upload' => ['required', 'file', 'max:25600'],
        ]);
        $extension = strtolower($validated['upload']->getClientOriginalExtension());
        if (! in_array($extension, ['csv', 'tsv', 'txt', 'xlsx'], true)) {
            $this->addError('upload', 'Upload a readable CSV, TSV, TXT, or XLSX file.');

            return;
        }

        $tempPath = null;
        $path = $validated['upload']->getRealPath();

        try {
            if (! is_string($path) || $path === '' || ! is_file($path) || ! is_readable($path)) {
                $tempPath = tempnam(sys_get_temp_dir(), 'stu_imp_');
                if ($tempPath === false) {
                    throw new \RuntimeException('Unable to allocate temporary file for upload.');
                }
                file_put_contents($tempPath, (string) $validated['upload']->get());
                $path = $tempPath;
            }

            $rows = $parser->parse(
                $path,
                $extension,
                $gemini,
            );
        } catch (\Throwable $exception) {
            $this->addError('upload', $exception->getMessage() ?: 'Unable to read the uploaded student file.');

            return;
        } finally {
            if (is_string($tempPath) && $tempPath !== '' && is_file($tempPath)) {
                @unlink($tempPath);
            }
        }

        if ($rows === []) {
            $this->addError('upload', 'The file contains no student rows to import.');

            return;
        }

        $this->previewRows = $this->classifyRows($rows);
        $this->resetValidation('upload');
    }

    public function saveImport(SecurityEventRecorder $events): void
    {
        if ($this->previewRows === []) {
            $this->addError('previewRows', 'Preview a file before confirming an import.');

            return;
        }

        $validated = $this->validate([
            'previewRows' => ['required', 'array', 'max:500'],
            'previewRows.*' => ['required', 'array'],
            'previewRows.*.row_number' => ['nullable', 'integer', 'min:1'],
            'previewRows.*.school_id' => ['nullable', 'string', 'max:50'],
            'previewRows.*.first_name' => ['nullable', 'string', 'max:100'],
            'previewRows.*.middle_name' => ['nullable', 'string', 'max:100'],
            'previewRows.*.last_name' => ['nullable', 'string', 'max:100'],
            'previewRows.*.date_of_birth' => ['nullable', 'string', 'max:50'],
            'previewRows.*.program' => ['nullable', 'string', 'max:150'],
            'previewRows.*.year_level' => ['nullable', 'string', 'max:50'],
        ]);
        $rows = array_map(fn (array $row): array => [
            'row_number' => (int) ($row['row_number'] ?? 0),
            'school_id' => strtoupper(trim((string) ($row['school_id'] ?? ''))),
            'first_name' => trim((string) ($row['first_name'] ?? '')),
            'middle_name' => trim((string) ($row['middle_name'] ?? '')),
            'last_name' => trim((string) ($row['last_name'] ?? '')),
            'date_of_birth' => trim((string) ($row['date_of_birth'] ?? '')),
            'program' => trim((string) ($row['program'] ?? '')),
            'year_level' => $this->normalizeImportYearLevel(trim((string) ($row['year_level'] ?? ''))),
        ], $validated['previewRows']);
        $classified = $this->classifyRows($rows);
        $validRows = array_values(array_filter(
            $classified,
            fn (array $row): bool => $row['import_status'] === 'ready',
        ));

        if ($validRows === []) {
            $this->previewRows = $classified;
            $this->addError('previewRows', 'No new valid student identities are available to import.');

            return;
        }

        DB::transaction(function () use ($validRows, $classified, $events): void {
            foreach ($validRows as $row) {
                $identity = new PatientIdentity([
                    'identity_type' => 'student',
                    'school_id' => $row['school_id'],
                    'first_name' => $row['first_name'],
                    'middle_name' => $row['middle_name'] ?: null,
                    'last_name' => $row['last_name'],
                    'date_of_birth' => $row['date_of_birth'] ?: null,
                    'program' => $row['program'] ?: null,
                    'year_level' => $row['year_level'] ?: null,
                ]);
                $identity->forceFill([
                    'campus' => strtoupper(trim((string) (auth()->user()?->campus ?: 'QC'))),
                    'created_by_user_id' => auth()->id(),
                    'updated_by_user_id' => auth()->id(),
                ])->save();
            }

            $events->record(
                SecurityEvent::STUDENT_IDENTITY_IMPORT_COMPLETED,
                actor: auth()->user(),
                metadata: [
                    'rows_created' => count($validRows),
                    'rows_skipped' => count($classified) - count($validRows),
                ],
            );
        });

        $created = count($validRows);
        $skipped = count($classified) - $created;
        $this->reset('upload', 'previewRows');
        $this->resetValidation();
        session()->flash(
            'status',
            "{$created} student identities were imported into the student identity directory. {$skipped} rows were skipped.",
        );
    }


    public function updatedPreviewRows(): void
    {
        if ($this->previewRows !== []) {
            $this->previewRows = $this->classifyRows($this->previewRows);
        }
    }


    public function removeRow(int $index): void
    {
        if (! isset($this->previewRows[$index])) {
            return;
        }

        unset($this->previewRows[$index]);
        $this->previewRows = array_values($this->previewRows);

        if ($this->previewRows === []) {
            $this->reset('upload', 'previewRows');
            $this->resetValidation();
            return;
        }

        $this->previewRows = $this->classifyRows($this->previewRows);
    }

    public function discardPreview(): void
    {
        $this->reset('upload', 'previewRows');
        $this->resetValidation();
    }

    public function render(): View
    {
        if ($this->previewRows !== []) { $this->previewRows = $this->classifyRows($this->previewRows); }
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
     *   year_level: string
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
     *   import_status: string,
     *   errors: list<string>
     * }>
     */
    private function classifyRows(array $rows): array
    {
        $schoolIds = array_values(array_unique(array_filter(array_map(
            fn (array $row): string => strtoupper(trim((string) ($row['school_id'] ?? ''))),
            $rows,
        ))));
        $existingIds = PatientIdentity::query()
            ->whereIn('school_id', $schoolIds)
            ->pluck('school_id')
            ->map(fn (string $schoolId): string => strtoupper(trim($schoolId)))
            ->flip()
            ->all();
        $idCounts = array_count_values(array_filter(array_map(
            fn (array $row): string => strtoupper(trim((string) ($row['school_id'] ?? ''))),
            $rows,
        )));
        $classified = [];

        foreach ($rows as $row) {
            $row = [
                'row_number' => (int) ($row['row_number'] ?? 0),
                'school_id' => strtoupper(trim((string) ($row['school_id'] ?? ''))),
                'first_name' => trim((string) ($row['first_name'] ?? '')),
                'middle_name' => trim((string) ($row['middle_name'] ?? '')),
                'last_name' => trim((string) ($row['last_name'] ?? '')),
                'date_of_birth' => trim((string) ($row['date_of_birth'] ?? '')),
                'program' => trim((string) ($row['program'] ?? '')),
                'year_level' => $this->normalizeImportYearLevel(trim((string) ($row['year_level'] ?? ''))),
            ];
            $validator = Validator::make($row, [
                'school_id' => ['required', 'string', 'max:50'],
                'first_name' => ['required', 'string', 'max:100'],
                'middle_name' => ['nullable', 'string', 'max:100'],
                'last_name' => ['required', 'string', 'max:100'],
                'date_of_birth' => ['nullable', 'date', 'before_or_equal:'.ClinicTime::today()->toDateString()],
                'program' => ['nullable', 'string', 'max:150'],
                'year_level' => ['nullable', 'string', 'max:50'],
            ]);
            $errors = array_values($validator->errors()->all());
            $schoolId = $row['school_id'];
            $campusMismatch = false;
            $rawUserCampus = strtolower(trim((string) (auth()->user()?->campus ?? '')));
            $rawSessCampus = strtolower(trim((string) session('active_campus', '')));
            $activeCampus = in_array($rawUserCampus, ['qc', 'quezon_city', 'quezon city', 'ac', 'antipolo', 'antipolo_city', 'antipolo city'], true)
                ? $rawUserCampus
                : (in_array($rawSessCampus, ['qc', 'quezon_city', 'quezon city', 'ac', 'antipolo', 'antipolo_city', 'antipolo city'], true) ? $rawSessCampus : 'qc');
            $isQcCampus = in_array($activeCampus, ['qc', 'quezon_city', 'quezon city'], true);
            $isAntipoloCampus = in_array($activeCampus, ['ac', 'antipolo', 'antipolo_city', 'antipolo city'], true);

            if ($schoolId !== '') {
                if ($isQcCampus && str_contains($schoolId, '-AC')) {
                    $campusMismatch = true;
                    $errors[] = 'This student ID belongs to Antipolo Campus (-AC), not Quezon City Campus.';
                } elseif ($isAntipoloCampus && str_contains($schoolId, '-QC')) {
                    $campusMismatch = true;
                    $errors[] = 'This student ID belongs to Quezon City Campus (-QC), not Antipolo Campus.';
                }
            }

            $progRaw = trim((string) ($row['program'] ?? ''));
            if ($progRaw !== '') {
                $progNorm = strtolower((string) preg_replace('/[^a-z0-9]+/', ' ', $progRaw));
                $qcAllowed = ['nursing', 'bsn', 'medical technology', 'medical laboratory science', 'bsmt', 'bsmls', 'radiologic technology', 'bsrt', 'physical therapy', 'bspt', 'pharmacy', 'bsp', 'nutrition and dietetics', 'bsnd', 'psychology', 'bs psych', 'biology', 'bs bio'];
                $antipoloAllowed = ['accountancy', 'bsa', 'business administration', 'bsba', 'information technology', 'bsit', 'entertainment and multimedia', 'bsemc', 'hospitality management', 'bshm', 'tourism management', 'bstm', 'nursing', 'bsn', 'criminology', 'bscrim', 'communication', 'ba comm', 'public administration', 'bpa', 'secondary education', 'elementary education', 'bsed', 'beed'];

                $matchesAllowed = function (array $list) use ($progNorm): bool {
                    foreach ($list as $kw) {
                        if (preg_match('/\\b' . preg_quote($kw, '/') . '\\b/', $progNorm)) {
                            return true;
                        }
                    }
                    return false;
                };

                if ($isQcCampus && ! $matchesAllowed($qcAllowed)) {
                    $campusMismatch = true;
                    $errors[] = 'This course does not belong to WCC Quezon City Campus.';
                } elseif ($isAntipoloCampus && ! $matchesAllowed($antipoloAllowed)) {
                    $campusMismatch = true;
                    $errors[] = 'This course does not belong to WCC Antipolo Campus.';
                }
            }

            if ($schoolId !== '' && ($idCounts[$schoolId] ?? 0) > 1) {
                $errors[] = 'This student ID appears more than once in the file.';
            } elseif ($schoolId !== '' && isset($existingIds[$schoolId])) {
                $errors[] = 'This student ID already exists in the identity directory.';
            }

            $status = $errors === [] ? 'ready' : ($campusMismatch ? 'campus_mismatch' : 'skipped');

            $classified[] = [
                ...$row,
                'import_status' => $status,
                'errors' => $errors,
            ];
        }

        return $classified;
    }

    private function normalizeImportYearLevel(string $raw): string
    {
        $v = strtolower(trim($raw));
        return match (true) {
            in_array($v, ['1', '1st', '1st year', '1st yr', 'first', 'first year', 'freshman', 'i'], true) => '1st Year',
            in_array($v, ['2', '2nd', '2nd year', '2nd yr', 'second', 'second year', 'sophomore', 'ii'], true) => '2nd Year',
            in_array($v, ['3', '3rd', '3rd year', '3rd yr', 'third', 'third year', 'junior', 'iii'], true) => '3rd Year',
            in_array($v, ['4', '4th', '4th year', '4th yr', 'fourth', 'fourth year', 'senior', 'iv'], true) => '4th Year',
            in_array($v, ['5', '5th', '5th year', '5th yr', 'fifth', 'fifth year', 'v'], true) => '5th Year',
            default => $raw,
        };
    }
}
