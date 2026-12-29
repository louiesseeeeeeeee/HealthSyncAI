<?php

namespace App\Livewire;

use App\Exceptions\DailyPatientNumberLimitReached;
use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\CheckIn as PatientCheckIn;
use App\Models\Patient;
use App\Models\PatientIdentity;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\DailyPatientNumberAllocator;
use App\Services\SecurityEventRecorder;
use App\Support\ClinicTime;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class Patients extends Component
{
    public function bootAuthorizePatients(): void { $u = auth()->user(); abort_unless($u?->hasWorkspaceAccess() && ($u->isClinicStaff() || $u->isAdmin() || $u->isPhysician() || $u->role === 'dentist'), 403); }
    use WithPagination;

    public string $search = '';

    public ?int $selectedPatientId = null;

    public bool $showForm = false;

    public bool $showDeleted = false;

    /**
     * @var list<int|string>
     */
    public array $selectedPatientIds = [];

    public bool $showBulkRemovalForm = false;

    public ?int $editingPatientId = null;

    public ?int $removalPatientId = null;

    public string $removalReason = '';

    public string $patientNumber = '';

    public string $firstName = '';

    public string $middleName = '';

    public string $lastName = '';

    public string $dateOfBirth = '';

    public string $genderInput = '';

    public string $phone = '';

    public string $email = '';

    public string $provider = '';

    public string $bloodType = '';

    public string $allergies = '';

    public string $medicalHistory = '';

    public string $familyHistory = '';

    public string $emergencyContactName = '';

    public string $emergencyContactRelationship = '';

    public string $emergencyContactPhone = '';

    public string $address = '';

    public string $heightCm = '';

    public string $weightKg = '';

    public string $bmi = '';

    public string $bloodPressure = '';

    public string $temperatureC = '';

    public string $identityType = '';

    public string $schoolId = '';

    public string $employeeId = '';

    public string $program = '';

    public string $yearLevel = '';

    public string $department = '';

    public string $position = '';

    public function updatedHeightCm(): void
    {
        $this->updateBmi();
    }

    public function updatedWeightKg(): void
    {
        $this->updateBmi();
    }

    public function updatedIdentityType(): void
    {
        if ($this->identityType === 'student') {
            $this->employeeId = '';
            $this->department = '';
            $this->position = '';
        } elseif ($this->identityType === 'employee') {
            $this->schoolId = '';
            $this->program = '';
            $this->yearLevel = '';
        } else {
            $this->schoolId = '';
            $this->employeeId = '';
            $this->program = '';
            $this->yearLevel = '';
            $this->department = '';
            $this->position = '';
        }

        $this->resetValidation([
            'identityType',
            'schoolId',
            'employeeId',
            'program',
            'yearLevel',
            'department',
            'position',
        ]);
    }

        public function mount(): void
    {
        $patientId = request()->integer('patient') ?: request()->integer('highlightPatient');
        if ($patientId > 0) {
            $target = Patient::query()->find($patientId);
            if ($target) {
                $this->selectedPatientId = $target->id;
                $this->search = (string) ($target->patient_number ?: $target->last_name ?: '');
            }
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->selectedPatientIds = [];
        $this->showBulkRemovalForm = false;
    }

    public function openForm(): void
    {
        $this->resetForm();
        $this->showDeleted = false;
        $this->showForm = true;
    }

    public function showDeletedPatients(): void
    {
        $this->showDeleted = true;
        $this->selectedPatientId = null;
        $this->selectedPatientIds = [];
        $this->showBulkRemovalForm = false;
        $this->resetPage();
    }

    public function showActivePatients(): void
    {
        $this->showDeleted = false;
        $this->selectedPatientId = null;
        $this->selectedPatientIds = [];
        $this->showBulkRemovalForm = false;
        $this->resetPage();
    }

    public function selectVisiblePatients(): void
    {
        if ($this->showDeleted) {
            $this->selectedPatientIds = [];

            return;
        }

        $this->selectedPatientIds = $this->patientQuery()
            ->paginate(6)
            ->getCollection()
            ->modelKeys();
    }

    public function clearSelectedPatients(): void
    {
        $this->selectedPatientIds = [];
        $this->showBulkRemovalForm = false;
        $this->removalReason = '';
        $this->resetValidation();
    }

    public function beginBulkPatientRemoval(): void
    {
        $this->removalPatientId = null;
        $this->removalReason = '';
        $this->showBulkRemovalForm = true;
        $this->resetValidation();
    }

    public function removeSelectedPatients(): void
    {
        $this->removalReason = trim($this->removalReason);
        $validated = $this->validate([
            'selectedPatientIds' => ['required', 'array', 'min:1', 'max:100'],
            'selectedPatientIds.*' => ['required', 'integer', 'distinct', 'exists:patients,id'],
            'removalReason' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'selectedPatientIds.required' => 'Select at least one patient record to remove.',
            'selectedPatientIds.min' => 'Select at least one patient record to remove.',
        ]);
        $selectedIds = array_map('intval', $validated['selectedPatientIds']);
        $reason = trim($validated['removalReason']);

        $removedCount = DB::transaction(function () use ($selectedIds, $reason): int {
            $patients = Patient::query()
                ->whereIn('id', $selectedIds)
                ->lockForUpdate()
                ->get();

            if ($patients->count() !== count($selectedIds)) {
                $this->addError('selectedPatientIds', 'One or more selected patient records are no longer active. No records were removed.');

                return 0;
            }

            foreach ($patients as $patient) {
                $patient->forceFill([
                    'deletion_reason' => $reason,
                    'deleted_by_user_id' => auth()->id(),
                ])->save();
                $patient->delete();
            }

            return $patients->count();
        });

        if ($removedCount === 0) {
            return;
        }

        $this->selectedPatientIds = [];
        $this->selectedPatientId = null;
        $this->showBulkRemovalForm = false;
        $this->removalReason = '';
        $this->resetPage();
        session()->flash('status', "{$removedCount} patient record(s) were moved to Recently removed. They can be restored.");
    }

    public function selectPatient(int $patientId): void
    {
        $this->selectedPatientId = Patient::query()->findOrFail($patientId)->id;
    }

    public function editPatient(int $patientId): void
    {
        $patient = Patient::query()->with('identity')->findOrFail($patientId);

        $this->selectedPatientId = $patient->id;
        $this->editingPatientId = $patient->id;
        $this->patientNumber = $patient->patient_number;
        $this->firstName = $patient->first_name;
        $this->middleName = $patient->middle_name ?? '';
        $this->lastName = $patient->last_name;
        $this->dateOfBirth = $patient->date_of_birth?->toDateString() ?? '';
        $this->genderInput = $patient->gender ?? '';
        $this->phone = $patient->phone ?? '';
        $this->email = $patient->email ?? '';
        $this->provider = $patient->provider ?? '';
        $this->bloodType = $patient->blood_type ?? '';
        $this->allergies = $patient->allergies ?? '';
        $this->medicalHistory = $patient->medical_history ?? '';
        $this->familyHistory = $patient->family_history ?? '';
        $this->emergencyContactName = $patient->emergency_contact_name ?? '';
        $this->emergencyContactRelationship = $patient->emergency_contact_relationship ?? '';
        $this->emergencyContactPhone = $patient->emergency_contact_phone ?? '';
        $this->address = $patient->address ?? '';
        $this->heightCm = $patient->height_cm !== null ? (string) $patient->height_cm : '';
        $this->weightKg = $patient->weight_kg !== null ? (string) $patient->weight_kg : '';
        $this->updateBmi();
        if ($this->bmi === '' && $patient->bmi !== null) {
            $this->bmi = (string) $patient->bmi;
        }
        $this->bloodPressure = $patient->blood_pressure ?? '';
        $this->temperatureC = $patient->temperature_c !== null ? (string) $patient->temperature_c : '';
        $this->identityType = $patient->identity?->identity_type ?? '';
        $this->schoolId = $patient->identity?->school_id ?? '';
        $this->employeeId = $patient->identity?->employee_id ?? '';
        $this->program = $patient->identity?->program ?? '';
        $this->yearLevel = $patient->identity?->year_level ?? '';
        $this->department = $patient->identity?->department ?? '';
        $this->position = $patient->identity?->position ?? '';
        $this->showForm = true;
    }

    public function savePatient(
        SecurityEventRecorder $events,
        DailyPatientNumberAllocator $patientNumbers,
    ): void {
        $this->schoolId = strtoupper(trim($this->schoolId));
        $this->employeeId = strtoupper(trim($this->employeeId));

        $validated = $this->validate([
            'firstName' => ['required', 'string', 'max:100'],
            'middleName' => ['nullable', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'dateOfBirth' => ['nullable', 'date', 'before_or_equal:'.ClinicTime::today()->toDateString()],
            'genderInput' => ['nullable', Rule::in(['Female', 'Male', 'Other'])],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('patients', 'email')->ignore($this->editingPatientId),
            ],
            'provider' => ['nullable', 'string', 'max:150', Rule::in($this->providerOptions())],
            'bloodType' => ['nullable', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
            'allergies' => ['nullable', 'string', 'max:5000'],
            'medicalHistory' => ['nullable', 'string', 'max:10000'],
            'familyHistory' => ['nullable', 'string', 'max:10000'],
            'emergencyContactName' => ['nullable', 'string', 'max:150'],
            'emergencyContactRelationship' => ['nullable', 'string', 'max:100'],
            'emergencyContactPhone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'heightCm' => ['nullable', 'numeric', 'min:30', 'max:250'],
            'weightKg' => ['nullable', 'numeric', 'min:1', 'max:500'],
            'bloodPressure' => ['nullable', 'string', 'max:20'],
            'temperatureC' => ['nullable', 'numeric', 'min:25', 'max:45'],
            'identityType' => ['nullable', Rule::in(['student', 'employee'])],
            'schoolId' => [
                'nullable',
                'string',
                'max:50',
                Rule::requiredIf($this->identityType === 'student'),
                Rule::prohibitedIf($this->identityType !== 'student'),
            ],
            'employeeId' => [
                'nullable',
                'string',
                'max:50',
                Rule::requiredIf($this->identityType === 'employee'),
                Rule::prohibitedIf($this->identityType !== 'employee'),
            ],
            'program' => [
                'nullable',
                'string',
                'max:150',
                Rule::prohibitedIf($this->identityType !== 'student'),
            ],
            'yearLevel' => [
                'nullable',
                Rule::requiredIf($this->identityType === 'student'),
                Rule::prohibitedIf($this->identityType !== 'student'),
                Rule::in(User::STUDENT_YEAR_LEVELS),
            ],
            'department' => [
                'nullable',
                'string',
                'max:150',
                Rule::prohibitedIf($this->identityType !== 'employee'),
            ],
            'position' => [
                'nullable',
                'string',
                'max:150',
                Rule::prohibitedIf($this->identityType !== 'employee'),
            ],
        ]);

        $firstName = trim($validated['firstName']);
        $middleName = filled($validated['middleName'] ?? null) ? trim($validated['middleName']) : null;
        $lastName = trim($validated['lastName']);

        if ($validated['dateOfBirth'] !== null && $validated['dateOfBirth'] !== '') {
            $matchingPatient = Patient::query()
                ->matchingIdentity($firstName, $middleName, $lastName, $validated['dateOfBirth'])
                ->when($this->editingPatientId !== null, fn ($query) => $query->where('id', '!=', $this->editingPatientId))
                ->orderBy('id')
                ->first();

            if ($matchingPatient !== null) {
                $this->addError(
                    'firstName',
                    "A patient with this name and date of birth already has record {$matchingPatient->patient_number}. Review that record instead of creating a duplicate.",
                );

                return;
            }
        }

        $attributes = [
            'first_name' => $firstName,
            'middle_name' => $middleName,
            'last_name' => $lastName,
            'date_of_birth' => $validated['dateOfBirth'] ?: null,
            'gender' => $validated['genderInput'] ?: null,
            'phone' => $validated['phone'] ?: null,
            'email' => $validated['email'] ?: null,
            'provider' => $validated['provider'] ?: null,
            'blood_type' => $validated['bloodType'] ?: null,
            'allergies' => $validated['allergies'] ?: null,
            'medical_history' => $validated['medicalHistory'] ?: null,
            'family_history' => $validated['familyHistory'] ?: null,
            'emergency_contact_name' => $validated['emergencyContactName'] ?: null,
            'emergency_contact_relationship' => $validated['emergencyContactRelationship'] ?: null,
            'emergency_contact_phone' => $validated['emergencyContactPhone'] ?: null,
            'address' => $validated['address'] ?: null,
            'height_cm' => $validated['heightCm'] !== null && $validated['heightCm'] !== '' ? $validated['heightCm'] : null,
            'weight_kg' => $validated['weightKg'] !== null && $validated['weightKg'] !== '' ? $validated['weightKg'] : null,
            'bmi' => $this->calculateBmi($validated['heightCm'], $validated['weightKg']),
            'blood_pressure' => $validated['bloodPressure'] ?: null,
            'temperature_c' => $validated['temperatureC'] !== null && $validated['temperatureC'] !== '' ? $validated['temperatureC'] : null,
        ];

        $isCreating = $this->editingPatientId === null;
        try {
            $result = DB::transaction(function () use ($attributes, $validated, $events, $isCreating, $patientNumbers): array {
                if ($this->editingPatientId === null) {
                    $patient = Patient::create([
                        'patient_number' => $patientNumbers->nextNumber(),
                        ...$attributes,
                    ]);
                } else {
                    $patient = Patient::query()->lockForUpdate()->findOrFail($this->editingPatientId);

                    if (
                        $attributes['bmi'] === null
                        && $attributes['height_cm'] === null
                        && $attributes['weight_kg'] === null
                        && $patient->height_cm === null
                        && $patient->weight_kg === null
                    ) {
                        $attributes['bmi'] = $patient->bmi;
                    }

                    $patient->update($attributes);
                }

                $identityLinkStatus = $this->linkPatientIdentity($patient, $validated);
                PatientCheckIn::linkPendingDuplicates($patient);
                $events->record(
                    $isCreating ? SecurityEvent::PATIENT_CREATED : SecurityEvent::PATIENT_UPDATED,
                    actor: auth()->user(),
                    subject: (string) $patient->id,
                    metadata: ['source' => 'patient_records'],
                );

                return [
                    'patient' => $patient,
                    'identityLinkStatus' => $identityLinkStatus,
                ];
            });
        } catch (DailyPatientNumberLimitReached) {
            $this->addError(
                'firstName',
                'No patient was created because today’s patient-number limit has been reached. Please try again tomorrow.',
            );

            return;
        }
        $patient = $result['patient'];
        $identityLinkStatus = $result['identityLinkStatus'];

        $this->selectedPatientId = $patient->id;
        session()->flash(
            'status',
            ($this->editingPatientId === null
                ? "Patient {$patient->patient_number} was created."
                : 'Patient details were updated.').match ($identityLinkStatus) {
                    'pending' => ' The identity is not yet verified and remains unlinked. Verify it in the identity tracker, then edit this patient to link the records.',
                    'conflict' => ' The exact identifier is already linked to another patient; no link was made and the records were not merged.',
                    default => '',
                },
        );

        $this->resetForm();
        $this->resetPage();
    }

    public function beginPatientRemoval(int $patientId): void
    {
        Patient::query()->findOrFail($patientId);
        $this->showBulkRemovalForm = false;
        $this->selectedPatientIds = [];
        $this->removalPatientId = $patientId;
        $this->removalReason = '';
        $this->resetValidation();
    }

    public function removePatient(): void
    {
        $validated = $this->validate([
            'removalPatientId' => ['required', 'integer', 'exists:patients,id'],
            'removalReason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        $patient = Patient::query()->findOrFail($validated['removalPatientId']);
        $patient->forceFill([
            'deletion_reason' => trim($validated['removalReason']),
            'deleted_by_user_id' => auth()->id(),
        ])->save();
        $patient->delete();

        $this->selectedPatientId = null;
        $this->removalPatientId = null;
        $this->selectedPatientIds = array_values(array_diff($this->selectedPatientIds, [$patient->id]));
        $this->removalReason = '';
        session()->flash('status', "Patient {$patient->patient_number} was moved to Recently removed. The record can be restored.");
    }

    public function restorePatient(int $patientId): void
    {
        $patient = Patient::onlyTrashed()->findOrFail($patientId);
        $patient->restore();

        $this->selectedPatientId = null;
        $this->selectedPatientIds = [];
        session()->flash('status', "Patient {$patient->patient_number} was restored.");
    }

    public function cancelPatientRemoval(): void
    {
        $this->reset('removalPatientId', 'removalReason', 'showBulkRemovalForm');
        $this->resetValidation();
    }

    public function cancelBulkPatientRemoval(): void
    {
        $this->showBulkRemovalForm = false;
        $this->removalReason = '';
        $this->resetValidation();
    }

    public function cancelForm(): void
    {
        $this->resetForm();
    }

    public function render(): View
    {
        $patients = $this->patientQuery()->paginate(6);
        $selectedPatient = $patients->getCollection()->firstWhere('id', $this->selectedPatientId)
            ?? $patients->first();

        return view('livewire.patients', [
            'filteredPatients' => $patients,
            'selectedPatient' => $selectedPatient,
            'showDeleted' => $this->showDeleted,
            'providerOptions' => $this->providerOptions(),
            'yearLevels' => User::STUDENT_YEAR_LEVELS,
        ]);
    }

    /**
     * @return list<string>
     */
    private function providerOptions(): array
    {
        $providerNames = User::query()
            ->where('role', User::ROLE_CLINIC_STAFF)
            ->where('approval_status', User::APPROVAL_APPROVED)
            ->where('is_active', true)
            ->orderBy('name')
            ->pluck('name')
            ->all();

        if ($this->editingPatientId !== null) {
            $existingProvider = Patient::query()->whereKey($this->editingPatientId)->value('provider');

            if (is_string($existingProvider) && $existingProvider !== '' && ! in_array($existingProvider, $providerNames, true)) {
                array_unshift($providerNames, $existingProvider);
            }
        }

        return array_values(array_unique($providerNames));
    }

    private function calculateBmi(mixed $heightCm, mixed $weightKg): ?string
    {
        if (! is_numeric($heightCm) || ! is_numeric($weightKg) || (float) $heightCm <= 0) {
            return null;
        }

        $heightMeters = (float) $heightCm / 100;

        return number_format((float) $weightKg / ($heightMeters * $heightMeters), 2, '.', '');
    }

    private function updateBmi(): void
    {
        $this->bmi = $this->calculateBmi($this->heightCm, $this->weightKg) ?? '';
    }

    private function patientQuery(): Builder
    {
        return Patient::query()
            ->when($this->showDeleted, fn ($query) => $query->onlyTrashed())
            ->with(['latestMedicalRecord' => fn ($query) => $query->select(
                'medical_records.id',
                'medical_records.patient_id',
                'medical_records.title',
                'medical_records.recorded_at',
            )])
            ->when($this->search !== '', function ($query) {
                $search = '%'.$this->search.'%';

                $query->where(function ($query) use ($search) {
                    $query->where('patient_number', 'like', $search)
                        ->orWhere('first_name', 'like', $search)
                        ->orWhere('middle_name', 'like', $search)
                        ->orWhere('last_name', 'like', $search)
                        ->orWhere('phone', 'like', $search)
                        ->orWhereHas('identity', function (Builder $query) use ($search): void {
                            $query->where('school_id', 'like', $search)
                                ->orWhere('employee_id', 'like', $search);
                        });
                });
            })
            ->with('identity')
            ->orderBy('last_name')
            ->orderBy('first_name');
    }

    /**
     * @param  array{
     *     identityType: ?string,
     *     schoolId: ?string,
     *     employeeId: ?string,
     *     firstName: string,
     *     middleName: ?string,
     *     lastName: string,
     *     dateOfBirth: ?string,
     *     program: ?string,
     *     yearLevel: ?string,
     *     department: ?string,
     *     position: ?string
     * }  $validated
     */
    private function linkPatientIdentity(Patient $patient, array $validated): string
    {
        $currentIdentity = PatientIdentity::query()
            ->where('patient_id', $patient->id)
            ->lockForUpdate()
            ->first();

        if (! in_array($validated['identityType'], ['student', 'employee'], true)) {
            if ($currentIdentity !== null) {
                throw ValidationException::withMessages([
                    'identityType' => 'This patient has a linked identity. Keep its type selected to preserve the exact-identifier link.',
                ]);
            }

            return 'none';
        }

        $identifierField = $validated['identityType'] === 'student' ? 'school_id' : 'employee_id';
        $formIdentifierField = $validated['identityType'] === 'student' ? 'schoolId' : 'employeeId';
        $matchingIdentity = PatientIdentity::query()
            ->where('identity_type', $validated['identityType'])
            ->where($identifierField, $validated[$formIdentifierField])
            ->lockForUpdate()
            ->first();

        if ($currentIdentity !== null && $currentIdentity->id !== $matchingIdentity?->id) {
            throw ValidationException::withMessages([
                'identityType' => 'This patient already has a linked identity. Update that identity record instead of changing its link here.',
            ]);
        }

        if ($matchingIdentity?->patient_id !== null && $matchingIdentity->patient_id !== $patient->id) {
            return 'conflict';
        }

        $isNewIdentity = $matchingIdentity === null;

        if ($matchingIdentity === null) {
            $matchingIdentity = new PatientIdentity([
                'identity_type' => $validated['identityType'],
                'school_id' => $validated['identityType'] === 'student' ? $validated['schoolId'] : null,
                'employee_id' => $validated['identityType'] === 'employee' ? $validated['employeeId'] : null,
                'first_name' => $patient->first_name,
                'middle_name' => $patient->middle_name,
                'last_name' => $patient->last_name,
                'date_of_birth' => $patient->date_of_birth?->toDateString(),
                'program' => filled($validated['program']) ? trim($validated['program']) : null,
                'year_level' => $validated['yearLevel'],
                'department' => filled($validated['department']) ? trim($validated['department']) : null,
                'position' => filled($validated['position']) ? trim($validated['position']) : null,
            ]);
        }

        if ($matchingIdentity->identity_verified_at === null) {
            if ($matchingIdentity->patient_id === $patient->id) {
                return 'pending';
            }

            $matchingIdentity->forceFill([
                'patient_id' => null,
                'updated_by_user_id' => auth()->id(),
                ...($isNewIdentity ? ['created_by_user_id' => auth()->id()] : []),
            ])->save();

            return 'pending';
        }

        $matchingIdentity->forceFill([
            'patient_id' => $patient->id,
            'updated_by_user_id' => auth()->id(),
            ...($isNewIdentity ? ['created_by_user_id' => auth()->id()] : []),
        ])->save();

        return 'linked';
    }

    private function resetForm(): void
    {
        $this->reset(
            'editingPatientId',
            'patientNumber',
            'firstName',
            'middleName',
            'lastName',
            'dateOfBirth',
            'genderInput',
            'phone',
            'email',
            'provider',
            'bloodType',
            'allergies',
            'medicalHistory',
            'familyHistory',
            'emergencyContactName',
            'emergencyContactRelationship',
            'emergencyContactPhone',
            'address',
            'heightCm',
            'weightKg',
            'bmi',
            'bloodPressure',
            'temperatureC',
            'identityType',
            'schoolId',
            'employeeId',
            'program',
            'yearLevel',
            'department',
            'position',
        );
        $this->showForm = false;
        $this->resetValidation();
    }
}
