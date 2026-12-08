<?php

namespace App\Livewire;

use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\SecurityEvent;
use App\Services\SecurityEventRecorder;
use App\Support\ClinicTime;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Prescriptions extends Component
{
    use AuthorizesClinicStaff;
    use WithPagination;

    public string $search = '';

    public bool $showForm = false;

    public ?int $editingPrescriptionId = null;

    #[Url(as: 'patient')]
    public ?int $patientFilter = null;

    public ?int $patientId = null;

    public ?int $appointmentId = null;

    public string $medication = '';

    public string $assessment = '';

    public string $intervention = '';

    public string $issuedAt = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPatientId(): void
    {
        $this->appointmentId = null;
    }

    public function openForm(): void
    {
        $this->resetForm();
        $this->patientId = $this->patientFilter;
        $this->issuedAt = ClinicTime::now()->format('Y-m-d\TH:i');
        $this->showForm = true;
    }

    public function editPrescription(int $prescriptionId): void
    {
        $prescription = Prescription::query()->findOrFail($prescriptionId);
        $this->editingPrescriptionId = $prescription->id;
        $this->patientId = $prescription->patient_id;
        $this->appointmentId = $prescription->appointment_id;
        $this->medication = $prescription->medication;
        $this->assessment = $prescription->assessment ?? '';
        $this->intervention = $prescription->intervention ?? '';
        $this->issuedAt = $prescription->issued_at->format('Y-m-d\TH:i');
        $this->showForm = true;
    }

    public function savePrescription(SecurityEventRecorder $events): void
    {
        $validated = $this->validate([
            'patientId' => ['required', 'integer', 'exists:patients,id'],
            'appointmentId' => [
                'nullable',
                'integer',
                Rule::exists('appointments', 'id')->where('patient_id', $this->patientId),
            ],
            'medication' => ['required', 'string', 'max:150'],
            'assessment' => ['nullable', 'string', 'max:5000'],
            'intervention' => ['nullable', 'string', 'max:5000'],
            'issuedAt' => ['required', 'date'],
        ]);

        $attributes = [
            'patient_id' => $validated['patientId'],
            'appointment_id' => $validated['appointmentId'] ?: null,
            'prescribed_by_user_id' => auth()->id(),
            'medication' => $validated['medication'],
            'assessment' => filled($validated['assessment']) ? trim($validated['assessment']) : null,
            'intervention' => filled($validated['intervention']) ? trim($validated['intervention']) : null,
            'issued_at' => $validated['issuedAt'],
        ];

        $isCreating = $this->editingPrescriptionId === null;
        DB::transaction(function () use ($attributes, $events, $isCreating): void {
            if ($isCreating) {
                Prescription::query()->create($attributes);
            } else {
                Prescription::query()->findOrFail($this->editingPrescriptionId)->update($attributes);
            }

            $events->record(
                $isCreating ? SecurityEvent::PRESCRIPTION_CREATED : SecurityEvent::PRESCRIPTION_UPDATED,
                actor: auth()->user(),
                subject: (string) $attributes['patient_id'],
                metadata: ['source' => 'prescriptions'],
            );
        });

        session()->flash('status', $this->editingPrescriptionId === null
            ? 'Prescription record created.'
            : 'Prescription record updated.');

        $this->resetForm();
        $this->resetPage();
    }

    public function cancelForm(): void
    {
        $this->resetForm();
    }

    public function render(): View
    {
        $search = '%'.$this->search.'%';

        return view('livewire.prescriptions', [
            'prescriptions' => Prescription::query()
                ->with(['patient:id,patient_number,first_name,middle_name,last_name', 'prescribedBy:id,name'])
                ->when($this->patientFilter, fn ($query) => $query->where('patient_id', $this->patientFilter))
                ->when($this->search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                    $query->where('medication', 'like', $search)
                        ->orWhereHas('patient', fn ($query) => $query
                            ->where('patient_number', 'like', $search)
                            ->orWhere('first_name', 'like', $search)
                            ->orWhere('middle_name', 'like', $search)
                            ->orWhere('last_name', 'like', $search));
                }))
                ->orderByDesc('issued_at')
                ->orderByDesc('id')
                ->paginate(15),
            'patients' => Patient::query()->orderBy('last_name')->orderBy('first_name')->get(),
            'appointments' => Appointment::query()
                ->when($this->patientId, fn ($query) => $query->where('patient_id', $this->patientId))
                ->orderByDesc('scheduled_at')
                ->limit(100)
                ->get(),
        ]);
    }

    private function resetForm(): void
    {
        $this->reset(
            'editingPrescriptionId',
            'patientId',
            'appointmentId',
            'medication',
            'assessment',
            'intervention',
        );
        $this->issuedAt = '';
        $this->showForm = false;
        $this->resetValidation();
    }
}
