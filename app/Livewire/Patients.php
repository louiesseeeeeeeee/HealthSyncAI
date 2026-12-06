<?php

namespace App\Livewire;

use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\CheckIn as PatientCheckIn;
use App\Models\Patient;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class Patients extends Component
{
    use AuthorizesClinicStaff;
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

    public string $patientStatus = 'active';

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

    public string $pulseRate = '';

    public string $respiratoryRate = '';

    public string $oxygenSaturation = '';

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
        $patient = Patient::findOrFail($patientId);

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
        $this->patientStatus = $patient->status;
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
        $this->bmi = $patient->bmi !== null ? (string) $patient->bmi : '';
        $this->bloodPressure = $patient->blood_pressure ?? '';
        $this->temperatureC = $patient->temperature_c !== null ? (string) $patient->temperature_c : '';
        $this->pulseRate = $patient->pulse_rate !== null ? (string) $patient->pulse_rate : '';
        $this->respiratoryRate = $patient->respiratory_rate !== null ? (string) $patient->respiratory_rate : '';
        $this->oxygenSaturation = $patient->oxygen_saturation !== null ? (string) $patient->oxygen_saturation : '';
        $this->showForm = true;
    }

    public function savePatient(): void
    {
        $validated = $this->validate([
            'patientNumber' => [
                $this->editingPatientId === null ? 'nullable' : 'required',
                'string',
                'max:50',
                Rule::unique('patients', 'patient_number')->ignore($this->editingPatientId),
            ],
            'firstName' => ['required', 'string', 'max:100'],
            'middleName' => [$this->editingPatientId === null ? 'required' : 'nullable', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'dateOfBirth' => ['nullable', 'date', 'before_or_equal:today'],
            'genderInput' => ['nullable', Rule::in(['Female', 'Male', 'Other'])],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('patients', 'email')->ignore($this->editingPatientId),
            ],
            'provider' => ['nullable', 'string', 'max:150'],
            'patientStatus' => ['required', Rule::in(['active', 'inactive'])],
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
            'bmi' => ['nullable', 'numeric', 'min:5', 'max:100'],
            'bloodPressure' => ['nullable', 'string', 'max:20'],
            'temperatureC' => ['nullable', 'numeric', 'min:25', 'max:45'],
            'pulseRate' => ['nullable', 'integer', 'min:20', 'max:300'],
            'respiratoryRate' => ['nullable', 'integer', 'min:4', 'max:80'],
            'oxygenSaturation' => ['nullable', 'numeric', 'min:50', 'max:100'],
        ]);

        $firstName = trim($validated['firstName']);
        $middleName = trim($validated['middleName'] ?? '');
        $lastName = trim($validated['lastName']);

        if ($validated['dateOfBirth'] !== null && $validated['dateOfBirth'] !== '') {
            $matchingPatient = Patient::query()
                ->matchingIdentity($firstName, $middleName, $lastName, $validated['dateOfBirth'])
                ->when($this->editingPatientId !== null, fn ($query) => $query->where('id', '!=', $this->editingPatientId))
                ->orderBy('id')
                ->first();

            if ($matchingPatient !== null) {
                $this->addError(
                    'middleName',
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
            'status' => $validated['patientStatus'],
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
            'bmi' => $validated['bmi'] !== null && $validated['bmi'] !== '' ? $validated['bmi'] : null,
            'blood_pressure' => $validated['bloodPressure'] ?: null,
            'temperature_c' => $validated['temperatureC'] !== null && $validated['temperatureC'] !== '' ? $validated['temperatureC'] : null,
            'pulse_rate' => $validated['pulseRate'] !== null && $validated['pulseRate'] !== '' ? $validated['pulseRate'] : null,
            'respiratory_rate' => $validated['respiratoryRate'] !== null && $validated['respiratoryRate'] !== '' ? $validated['respiratoryRate'] : null,
            'oxygen_saturation' => $validated['oxygenSaturation'] !== null && $validated['oxygenSaturation'] !== '' ? $validated['oxygenSaturation'] : null,
        ];

        if ($this->editingPatientId === null) {
            $patient = Patient::create([
                'patient_number' => 'PAT-'.Str::upper(Str::random(8)),
                ...$attributes,
            ]);

            $this->selectedPatientId = $patient->id;
            session()->flash('status', "Patient {$patient->patient_number} was created.");
        } else {
            $attributes['patient_number'] = $validated['patientNumber'];
            $patient = Patient::findOrFail($this->editingPatientId);
            $patient->update($attributes);
            $this->selectedPatientId = $patient->id;

            session()->flash('status', 'Patient details were updated.');
        }

        PatientCheckIn::linkPendingDuplicates($patient);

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
        ]);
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
                        ->orWhere('phone', 'like', $search);
                });
            })
            ->orderBy('last_name')
            ->orderBy('first_name');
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
            'pulseRate',
            'respiratoryRate',
            'oxygenSaturation',
        );
        $this->patientStatus = 'active';
        $this->showForm = false;
        $this->resetValidation();
    }
}
