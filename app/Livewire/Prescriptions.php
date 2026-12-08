<?php

namespace App\Livewire;

use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\Appointment;
use App\Models\MedicalSupply;
use App\Models\MedicalSupplyDispense;
use App\Models\MedicalSupplyTransaction;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\SecurityEvent;
use App\Services\SecurityEventRecorder;
use App\Support\ClinicTime;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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

    public ?int $dispensingPrescriptionId = null;

    /** @var array<int, string> */
    public array $dispenseSupplyIds = [];

    /** @var array<int, string> */
    public array $dispenseQuantities = [];

    public string $dispenseIdempotencyKey = '';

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

    public function openSupplyDispense(int $prescriptionId): void
    {
        $prescription = Prescription::query()
            ->with('medicalSupplyDispenses.reversal')
            ->findOrFail($prescriptionId);

        if ($prescription->medicalSupplyDispenses->contains(
            fn (MedicalSupplyDispense $dispense): bool => $dispense->reversal_of_dispense_id === null
                && $dispense->reversal === null,
        )) {
            throw ValidationException::withMessages([
                'dispensingPrescriptionId' => 'This prescription already has an active supply dispensing record.',
            ]);
        }

        $this->dispensingPrescriptionId = $prescription->id;
        $this->dispenseSupplyIds = [];
        $this->dispenseQuantities = [];
        $this->dispenseIdempotencyKey = (string) Str::uuid();
        $this->resetValidation();
    }

    public function dispenseSupplies(SecurityEventRecorder $events): void
    {
        $validated = $this->validate([
            'dispensingPrescriptionId' => ['required', 'integer', 'exists:prescriptions,id'],
            'dispenseSupplyIds' => ['required', 'array', 'min:1', 'max:100'],
            'dispenseSupplyIds.*' => ['required', 'integer', 'distinct', 'exists:medical_supplies,id'],
            'dispenseIdempotencyKey' => ['required', 'uuid'],
        ]);
        $quantityRules = ['dispenseQuantities' => ['required', 'array']];

        foreach ($validated['dispenseSupplyIds'] as $supplyId) {
            $quantityRules["dispenseQuantities.{$supplyId}"] = ['required', 'integer', 'min:1', 'max:1000000'];
        }

        $validated = array_merge($validated, $this->validate($quantityRules));
        $actor = auth()->user();

        DB::transaction(function () use ($validated, $events, $actor): void {
            $prescription = Prescription::query()
                ->whereKey($validated['dispensingPrescriptionId'])
                ->lockForUpdate()
                ->firstOrFail();
            $activeDispenseExists = MedicalSupplyDispense::query()
                ->where('prescription_id', $prescription->id)
                ->whereNull('reversal_of_dispense_id')
                ->whereDoesntHave('reversal')
                ->exists();

            if ($activeDispenseExists) {
                throw ValidationException::withMessages([
                    'dispensingPrescriptionId' => 'This prescription already has an active supply dispensing record.',
                ]);
            }

            $supplies = MedicalSupply::query()
                ->whereIn('id', $validated['dispenseSupplyIds'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($supplies->count() !== count($validated['dispenseSupplyIds'])) {
                throw ValidationException::withMessages([
                    'dispenseSupplyIds' => 'One or more selected supplies are no longer available.',
                ]);
            }

            foreach ($validated['dispenseSupplyIds'] as $supplyId) {
                $supply = $supplies->get($supplyId);
                $quantity = (int) $validated['dispenseQuantities'][$supplyId];

                if (! $supply->is_active) {
                    throw ValidationException::withMessages([
                        "dispenseQuantities.{$supplyId}" => 'This supply is inactive and cannot be dispensed.',
                    ]);
                }

                if ($supply->quantity_on_hand < $quantity) {
                    throw ValidationException::withMessages([
                        "dispenseQuantities.{$supplyId}" => "Insufficient stock: {$supply->quantity_on_hand} {$supply->unit} available; {$quantity} requested.",
                    ]);
                }
            }

            $patient = Patient::query()->findOrFail($prescription->patient_id);
            $dispense = MedicalSupplyDispense::query()->create([
                'patient_id' => $patient->id,
                'patient_number' => $patient->patient_number,
                'patient_name' => $patient->full_name,
                'prescription_id' => $prescription->id,
                'dispensed_by_user_id' => $actor?->id,
                'dispensed_by_name' => $actor?->name,
                'idempotency_key' => $validated['dispenseIdempotencyKey'],
                'dispensed_at' => now(),
            ]);

            foreach ($validated['dispenseSupplyIds'] as $supplyId) {
                $supply = $supplies->get($supplyId);
                $quantity = (int) $validated['dispenseQuantities'][$supplyId];
                $updatedRows = MedicalSupply::query()
                    ->whereKey($supply->id)
                    ->where('is_active', true)
                    ->where('quantity_on_hand', '>=', $quantity)
                    ->decrement('quantity_on_hand', $quantity);

                if ($updatedRows !== 1) {
                    throw ValidationException::withMessages([
                        "dispenseQuantities.{$supplyId}" => 'Stock changed while dispensing. Refresh the page and confirm the available quantity.',
                    ]);
                }

                MedicalSupplyTransaction::query()->create([
                    'medical_supply_id' => $supply->id,
                    'supply_name' => $supply->name,
                    'unit' => $supply->unit,
                    'patient_id' => $patient->id,
                    'recorded_by_user_id' => $actor?->id,
                    'dispense_id' => $dispense->id,
                    'prescription_id' => $prescription->id,
                    'idempotency_key' => $validated['dispenseIdempotencyKey'].'-'.$supply->id,
                    'movement_type' => 'dispense',
                    'quantity' => $quantity,
                    'notes' => 'Dispensed for prescription #'.$prescription->id,
                ]);
            }

            $events->record(
                SecurityEvent::MEDICAL_SUPPLIES_DISPENSED,
                actor: $actor,
                subject: $patient->patient_number,
                metadata: ['source' => 'prescription-supply-checklist'],
            );
        });

        session()->flash('status', 'Supply quantities were recorded and deducted from inventory.');
        $this->reset('dispensingPrescriptionId', 'dispenseSupplyIds', 'dispenseQuantities', 'dispenseIdempotencyKey');
        $this->resetValidation();
    }

    public function cancelSupplyDispense(): void
    {
        $this->reset('dispensingPrescriptionId', 'dispenseSupplyIds', 'dispenseQuantities', 'dispenseIdempotencyKey');
        $this->resetValidation();
    }

    public function render(): View
    {
        $search = '%'.$this->search.'%';

        return view('livewire.prescriptions', [
            'prescriptions' => Prescription::query()
                ->with([
                    'patient:id,patient_number,first_name,middle_name,last_name',
                    'prescribedBy:id,name',
                    'medicalSupplyDispenses.reversal',
                ])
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
            'medicalSupplies' => MedicalSupply::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),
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
