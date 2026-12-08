<?php

namespace App\Livewire;

use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\Patient;
use App\Models\PatientIdentity;
use App\Models\SecurityEvent;
use App\Models\StudentRequirement;
use App\Services\SecurityEventRecorder;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class StudentClinicRecords extends Component
{
    private const STATUSES = [
        'pending',
        'submitted',
        'verified',
        'not_applicable',
    ];

    use AuthorizesClinicStaff;

    #[Locked]
    public int $patientId = 0;

    #[Locked]
    public int $patientIdentityId = 0;

    #[Locked]
    public ?int $editingRequirementId = null;

    public bool $showForm = false;

    public string $requirementName = '';

    public string $status = 'pending';

    public string $assessment = '';

    public string $intervention = '';

    public string $followUpAt = '';

    public function mount(Patient $patient): void
    {
        $identity = $patient->identity()
            ->where('identity_type', 'student')
            ->whereNotNull('identity_verified_at')
            ->firstOrFail();

        $this->patientId = $patient->id;
        $this->patientIdentityId = $identity->id;
    }

    public function openForm(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function editRequirement(int $requirementId): void
    {
        $requirement = $this->verifiedStudentIdentity()
            ->requirements()
            ->findOrFail($requirementId);

        $this->resetForm();
        $this->editingRequirementId = $requirement->id;
        $this->requirementName = $requirement->requirement_name;
        $this->status = $requirement->status;
        $this->assessment = $requirement->assessment ?? '';
        $this->intervention = $requirement->intervention ?? '';
        $this->followUpAt = $requirement->follow_up_at?->toDateString() ?? '';
        $this->showForm = true;
    }

    public function saveRequirement(SecurityEventRecorder $events): void
    {
        $this->requirementName = trim($this->requirementName);
        $this->assessment = trim($this->assessment);
        $this->intervention = trim($this->intervention);

        $validated = $this->validate([
            'requirementName' => [
                'required',
                'string',
                'max:150',
                Rule::unique('student_requirements', 'requirement_name')
                    ->where(fn (QueryBuilder $query) => $query->where('patient_identity_id', $this->patientIdentityId))
                    ->ignore($this->editingRequirementId),
            ],
            'status' => ['required', Rule::in(self::STATUSES)],
            'assessment' => ['nullable', 'string', 'max:5000'],
            'intervention' => ['nullable', 'string', 'max:5000'],
            'followUpAt' => ['nullable', 'date'],
        ]);

        $wasChanged = DB::transaction(function () use ($validated, $events): bool {
            $identity = $this->verifiedStudentIdentity(forUpdate: true);
            $attributes = [
                'requirement_name' => $validated['requirementName'],
                'status' => $validated['status'],
                'assessment' => $validated['assessment'] ?: null,
                'intervention' => $validated['intervention'] ?: null,
                'follow_up_at' => $validated['followUpAt'] ?: null,
            ];

            if ($this->editingRequirementId === null) {
                $requirement = $identity->requirements()->create([
                    ...$attributes,
                    'created_by_user_id' => auth()->id(),
                    'updated_by_user_id' => auth()->id(),
                ]);
                $this->recordHistory($requirement);
                $this->recordActivity($events);

                return true;
            }

            $requirement = $identity->requirements()
                ->lockForUpdate()
                ->findOrFail($this->editingRequirementId);
            $requirement->fill($attributes);

            if (! $requirement->isDirty([
                'requirement_name',
                'status',
                'assessment',
                'intervention',
                'follow_up_at',
            ])) {
                return false;
            }

            $requirement->forceFill(['updated_by_user_id' => auth()->id()])->save();
            $this->recordHistory($requirement);
            $this->recordActivity($events);

            return true;
        });

        session()->flash(
            'status',
            $wasChanged
                ? ($this->editingRequirementId === null
                    ? 'Requirement was added and its first history entry was recorded.'
                    : 'Requirement updated. Its previous assessment and intervention remain in history.')
                : 'No requirement changes were detected; no duplicate history entry was added.',
        );

        $this->resetForm();
    }

    public function cancelForm(): void
    {
        $this->resetForm();
    }

    public function render(): View
    {
        $identity = $this->verifiedStudentIdentity();
        $patient = Patient::query()
            ->with('identity:id,patient_id,identity_type,school_id,employee_id,identity_verified_at')
            ->findOrFail($this->patientId);
        $requirements = $identity->requirements()
            ->with([
                'createdBy:id,name',
                'updatedBy:id,name',
                'histories' => fn (HasMany $query) => $query
                    ->with('recordedBy:id,name')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id'),
            ])
            ->orderBy('requirement_name')
            ->orderBy('id')
            ->get();

        return view('livewire.student-clinic-records', [
            'patient' => $patient,
            'identity' => $identity,
            'requirements' => $requirements,
            'statuses' => self::STATUSES,
        ]);
    }

    private function verifiedStudentIdentity(bool $forUpdate = false): PatientIdentity
    {
        $query = PatientIdentity::query()
            ->whereKey($this->patientIdentityId)
            ->where('patient_id', $this->patientId)
            ->where('identity_type', 'student')
            ->whereNotNull('identity_verified_at');

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    private function recordHistory(StudentRequirement $requirement): void
    {
        $requirement->histories()->create([
            'patient_identity_id' => $this->patientIdentityId,
            'requirement_name' => $requirement->requirement_name,
            'status' => $requirement->status,
            'assessment' => $requirement->assessment,
            'intervention' => $requirement->intervention,
            'follow_up_at' => $requirement->follow_up_at?->toDateString(),
            'recorded_by_user_id' => auth()->id(),
        ]);
    }

    private function recordActivity(SecurityEventRecorder $events): void
    {
        $events->record(
            SecurityEvent::STUDENT_REQUIREMENT_UPDATED,
            actor: auth()->user(),
            subject: (string) $this->patientIdentityId,
            metadata: ['source' => 'student_clinic_records'],
        );
    }

    private function resetForm(): void
    {
        $this->reset(
            'editingRequirementId',
            'requirementName',
            'status',
            'assessment',
            'intervention',
            'followUpAt',
        );
        $this->status = 'pending';
        $this->showForm = false;
        $this->resetValidation();
    }
}
