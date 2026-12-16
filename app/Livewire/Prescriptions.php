<?php

namespace App\Livewire;

use App\Models\Appointment;
use App\Models\MedicalSupply;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\SecurityEvent;
use App\Services\SecurityEventRecorder;
use App\Support\ClinicTime;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Prescriptions extends Component
{
    use WithPagination;

    public function bootAuthorizePrescriptions(): void
    {
        $u = auth()->user();
        abort_unless($u?->hasWorkspaceAccess() && ($u->isClinicStaff() || $u->isAdmin() || $u->isPhysician() || $u->role === 'dentist'), 403);
    }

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

    public array $handedSupplies = [];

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
        $existingSupplies = is_array($prescription->handed_supplies) ? $prescription->handed_supplies : [];
        $this->handedSupplies = collect($existingSupplies)->map(function ($item) {
            $sup = MedicalSupply::query()->find((int) ($item['supply_id'] ?? 0));
            return [
                'supply_id' => (int) ($item['supply_id'] ?? 0),
                'name' => (string) ($item['name'] ?? $sup?->name ?? 'Supply'),
                'stock' => (int) ($sup?->quantity_on_hand ?? 0) + (int) ($item['quantity'] ?? 0),
                'quantity' => (int) ($item['quantity'] ?? 1),
            ];
        })->filter(fn ($i) => $i['supply_id'] > 0)->values()->all();
        $this->showForm = true;
    }

    public function savePrescription(SecurityEventRecorder $events, string $handedSuppliesJson = '[]'): void
    {
        $decodedSupplies = json_decode($handedSuppliesJson, true);
        if (is_array($decodedSupplies)) {
            $this->handedSupplies = $decodedSupplies;
        }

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
            'handedSupplies' => ['nullable', 'array'],
            'handedSupplies.*.supply_id' => ['required', 'integer', 'exists:medical_supplies,id'],
            'handedSupplies.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
        ], [
            'handedSupplies.*.quantity.min' => 'Quantity handed must be at least 1.',
        ]);

        $isCreating = $this->editingPrescriptionId === null;
        $handedSummary = null;

        DB::transaction(function () use ($validated, $events, $isCreating, &$handedSummary): void {
            $existingPrescription = $isCreating
                ? null
                : Prescription::query()->lockForUpdate()->findOrFail($this->editingPrescriptionId);

            $previousBySupply = collect(is_array($existingPrescription?->handed_supplies) ? $existingPrescription->handed_supplies : [])
                ->keyBy(fn ($i) => (int) ($i['supply_id'] ?? 0));

            $normalizedStored = [];
            $summaryParts = [];

            foreach (($validated['handedSupplies'] ?? []) as $index => $item) {
                $supplyId = (int) $item['supply_id'];
                $newQty = (int) $item['quantity'];
                $prevQty = (int) ($previousBySupply->get($supplyId)['quantity'] ?? 0);
                $delta = $newQty - $prevQty;

                $supply = MedicalSupply::query()->lockForUpdate()->findOrFail($supplyId);

                if ($delta > 0) {
                    $updated = MedicalSupply::query()
                        ->whereKey($supply->id)
                        ->where('is_active', true)
                        ->where('quantity_on_hand', '>=', $delta)
                        ->decrement('quantity_on_hand', $delta);

                    if ($updated !== 1) {
                        throw ValidationException::withMessages([
                            "handedSupplies.{$index}.quantity" => "Insufficient stock for {$supply->name} (available: {$supply->quantity_on_hand}).",
                        ]);
                    }

                    $supply->transactions()->create([
                        'patient_id' => $validated['patientId'],
                        'recorded_by_user_id' => auth()->id(),
                        'movement_type' => 'usage',
                        'quantity' => $delta,
                        'notes' => 'Handed during prescription: ' . trim($validated['medication']),
                    ]);
                } elseif ($delta < 0) {
                    $refund = abs($delta);
                    $supply->increment('quantity_on_hand', $refund);
                    $supply->transactions()->create([
                        'patient_id' => $validated['patientId'],
                        'recorded_by_user_id' => auth()->id(),
                        'movement_type' => 'restock',
                        'quantity' => $refund,
                        'notes' => 'Returned/adjusted from prescription: ' . trim($validated['medication']),
                    ]);
                }

                $normalizedStored[] = [
                    'supply_id' => $supply->id,
                    'name' => $supply->name,
                    'quantity' => $newQty,
                ];
                $summaryParts[] = "{$newQty} {$supply->name}";
                $previousBySupply->forget($supplyId);
            }

            foreach ($previousBySupply as $removed) {
                $removedId = (int) ($removed['supply_id'] ?? 0);
                $removedQty = (int) ($removed['quantity'] ?? 0);
                if ($removedId > 0 && $removedQty > 0) {
                    $supply = MedicalSupply::query()->lockForUpdate()->find($removedId);
                    if ($supply) {
                        $supply->increment('quantity_on_hand', $removedQty);
                        $supply->transactions()->create([
                            'patient_id' => $validated['patientId'],
                            'recorded_by_user_id' => auth()->id(),
                            'movement_type' => 'restock',
                            'quantity' => $removedQty,
                            'notes' => 'Removed from prescription: ' . trim($validated['medication']),
                        ]);
                    }
                }
            }

            $attributes = [
                'patient_id' => $validated['patientId'],
                'appointment_id' => $validated['appointmentId'] ?: null,
                'prescribed_by_user_id' => auth()->id(),
                'medication' => $validated['medication'],
                'assessment' => filled($validated['assessment']) ? trim($validated['assessment']) : null,
                'intervention' => filled($validated['intervention']) ? trim($validated['intervention']) : null,
                'handed_supplies' => $normalizedStored ?: null,
                'issued_at' => $validated['issuedAt'],
            ];

            if ($isCreating) {
                Prescription::query()->create($attributes);
            } else {
                $existingPrescription->update($attributes);
            }

            if (! empty($summaryParts)) {
                $handedSummary = 'Supplies handed: ' . implode(', ', $summaryParts);
            }

            $events->record(
                $isCreating ? SecurityEvent::PRESCRIPTION_CREATED : SecurityEvent::PRESCRIPTION_UPDATED,
                actor: auth()->user(),
                subject: (string) $attributes['patient_id'],
                metadata: ['source' => 'prescriptions'],
            );
        });

        $baseMsg = $isCreating ? 'Prescription record created.' : 'Prescription record updated.';
        session()->flash('status', $handedSummary ? "{$baseMsg} ({$handedSummary}.)" : $baseMsg);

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
            'activeSupplies' => MedicalSupply::query()->where('is_active', true)->orderBy('name')->get(),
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
            'handedSupplies',
        );
        $this->issuedAt = '';
        $this->showForm = false;
        $this->resetValidation();
    }
}
