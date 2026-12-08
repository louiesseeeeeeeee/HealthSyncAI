<?php

namespace App\Livewire;

use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\MedicalSupply;
use App\Models\MedicalSupplyDispense;
use App\Models\MedicalSupplyTransaction;
use App\Models\Patient;
use App\Models\SecurityEvent;
use App\Services\SecurityEventRecorder;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class MedicalSupplies extends Component
{
    use AuthorizesClinicStaff;
    use WithPagination;

    public ?int $editingSupplyId = null;

    public ?int $restockSupplyId = null;

    public ?int $usageSupplyId = null;

    public ?int $historySupplyId = null;

    public ?int $reversingDispenseId = null;

    public string $name = '';

    public string $unit = 'unit';

    public string $reorderLevel = '0';

    public string $restockQuantity = '';

    public string $restockNotes = '';

    public string $usageQuantity = '';

    public string $usagePatientNumber = '';

    public string $usageNotes = '';

    public string $usageHistorySearch = '';

    public string $usageHistoryDate = '';

    public string $reversalReason = '';

    public function updatedUsageHistorySearch(): void
    {
        $this->resetPage('usageHistoryPage');
    }

    public function updatedUsageHistoryDate(): void
    {
        $this->resetPage('usageHistoryPage');
        $this->validateOnly('usageHistoryDate', ['nullable', 'date_format:Y-m-d']);
    }

    public function editSupply(int $supplyId): void
    {
        $supply = MedicalSupply::query()->findOrFail($supplyId);

        $this->editingSupplyId = $supply->id;
        $this->name = $supply->name;
        $this->unit = $supply->unit;
        $this->reorderLevel = (string) $supply->reorder_level;
        $this->resetValidation();
    }

    public function saveSupply(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'unit' => ['required', 'string', 'max:30'],
            'reorderLevel' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);

        DB::transaction(function () use ($validated): void {
            $attributes = [
                'name' => trim($validated['name']),
                'unit' => trim($validated['unit']),
                'reorder_level' => $validated['reorderLevel'],
            ];

            if ($this->editingSupplyId === null) {
                MedicalSupply::query()->create($attributes + [
                    'is_active' => true,
                ]);

                return;
            }

            MedicalSupply::query()->lockForUpdate()->findOrFail($this->editingSupplyId)->update($attributes);
        });

        session()->flash('status', $this->editingSupplyId === null ? 'Medical supply was added.' : 'Medical supply details were updated.');
        $this->resetSupplyForm();
    }

    public function toggleSupplyStatus(int $supplyId): void
    {
        $supply = DB::transaction(function () use ($supplyId): MedicalSupply {
            $supply = MedicalSupply::query()->lockForUpdate()->findOrFail($supplyId);
            $supply->update(['is_active' => ! $supply->is_active]);

            return $supply;
        });

        session()->flash(
            'status',
            $supply->is_active
                ? 'Medical supply was activated.'
                : 'Medical supply was deactivated. Its stock and history were retained.',
        );
    }

    public function prepareRestock(int $supplyId): void
    {
        MedicalSupply::query()->findOrFail($supplyId);
        $this->restockSupplyId = $supplyId;
        $this->restockQuantity = '';
        $this->restockNotes = '';
        $this->resetValidation();
    }

    public function restockSupply(): void
    {
        $validated = $this->validate([
            'restockSupplyId' => ['required', 'integer', 'exists:medical_supplies,id'],
            'restockQuantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'restockNotes' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($validated): void {
            $supply = MedicalSupply::query()->lockForUpdate()->findOrFail($validated['restockSupplyId']);

            if (! $supply->is_active) {
                throw ValidationException::withMessages([
                    'restockSupplyId' => 'Activate this supply before adding stock.',
                ]);
            }

            $supply->increment('quantity_on_hand', (int) $validated['restockQuantity']);
            $supply->transactions()->create([
                'recorded_by_user_id' => auth()->id(),
                'movement_type' => 'restock',
                'quantity' => $validated['restockQuantity'],
                'notes' => filled($validated['restockNotes']) ? trim($validated['restockNotes']) : null,
            ]);
        });

        session()->flash('status', 'Stock was added and recorded in the inventory history.');
        $this->restockSupplyId = null;
        $this->restockQuantity = '';
        $this->restockNotes = '';
        $this->resetValidation();
    }

    public function prepareUsage(int $supplyId): void
    {
        MedicalSupply::query()->findOrFail($supplyId);
        $this->usageSupplyId = $supplyId;
        $this->usageQuantity = '';
        $this->usagePatientNumber = '';
        $this->usageNotes = '';
        $this->resetValidation();
    }

    public function recordUsage(): void
    {
        $validated = $this->validate([
            'usageSupplyId' => ['required', 'integer', 'exists:medical_supplies,id'],
            'usageQuantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'usagePatientNumber' => [
                'nullable',
                'string',
                'max:50',
                Rule::exists('patients', 'patient_number')->whereNull('deleted_at'),
            ],
            'usageNotes' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($validated): void {
            $supply = MedicalSupply::query()->lockForUpdate()->findOrFail($validated['usageSupplyId']);

            if (! $supply->is_active) {
                throw ValidationException::withMessages([
                    'usageSupplyId' => 'Activate this supply before recording usage.',
                ]);
            }

            $quantity = (int) $validated['usageQuantity'];
            $updatedRows = MedicalSupply::query()
                ->whereKey($supply->id)
                ->where('is_active', true)
                ->where('quantity_on_hand', '>=', $quantity)
                ->decrement('quantity_on_hand', $quantity);

            if ($updatedRows !== 1) {
                throw ValidationException::withMessages([
                    'usageQuantity' => 'There is not enough stock to record this usage.',
                ]);
            }

            $patient = filled($validated['usagePatientNumber'])
                ? Patient::query()->where('patient_number', $validated['usagePatientNumber'])->first()
                : null;

            if (filled($validated['usagePatientNumber']) && $patient === null) {
                throw ValidationException::withMessages([
                    'usagePatientNumber' => 'The patient record is no longer available.',
                ]);
            }

            $supply->transactions()->create([
                'patient_id' => $patient?->id,
                'recorded_by_user_id' => auth()->id(),
                'movement_type' => 'usage',
                'quantity' => $quantity,
                'notes' => filled($validated['usageNotes']) ? trim($validated['usageNotes']) : null,
            ]);
        });

        session()->flash('status', 'Supply usage was recorded and deducted from stock.');
        $this->usageSupplyId = null;
        $this->usageQuantity = '';
        $this->usagePatientNumber = '';
        $this->usageNotes = '';
        $this->resetValidation();
    }

    public function showHistory(int $supplyId): void
    {
        MedicalSupply::query()->findOrFail($supplyId);
        $this->historySupplyId = $supplyId;
        $this->resetPage('transactionsPage');
    }

    public function cancelSupplyEdit(): void
    {
        $this->resetSupplyForm();
    }

    public function cancelRestock(): void
    {
        $this->reset('restockSupplyId', 'restockQuantity', 'restockNotes');
        $this->resetValidation();
    }

    public function cancelUsage(): void
    {
        $this->reset('usageSupplyId', 'usageQuantity', 'usagePatientNumber', 'usageNotes');
        $this->resetValidation();
    }

    public function prepareReversal(int $dispenseId): void
    {
        $dispense = MedicalSupplyDispense::query()->with('reversal')->findOrFail($dispenseId);

        if ($dispense->reversal_of_dispense_id !== null || $dispense->reversal !== null) {
            throw ValidationException::withMessages([
                'reversingDispenseId' => 'This dispensing record has already been reversed.',
            ]);
        }

        $this->reversingDispenseId = $dispense->id;
        $this->reversalReason = '';
        $this->resetValidation();
    }

    public function reverseDispense(SecurityEventRecorder $events): void
    {
        $validated = $this->validate([
            'reversingDispenseId' => ['required', 'integer', 'exists:medical_supply_dispenses,id'],
            'reversalReason' => ['required', 'string', 'min:3', 'max:2000'],
        ]);
        $actor = auth()->user();

        DB::transaction(function () use ($validated, $events, $actor): void {
            $dispense = MedicalSupplyDispense::query()
                ->whereKey($validated['reversingDispenseId'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($dispense->reversal_of_dispense_id !== null || $dispense->reversal()->exists()) {
                throw ValidationException::withMessages([
                    'reversingDispenseId' => 'This dispensing record has already been reversed.',
                ]);
            }

            $originalTransactions = MedicalSupplyTransaction::query()
                ->where('dispense_id', $dispense->id)
                ->orderBy('medical_supply_id')
                ->lockForUpdate()
                ->get();

            if ($originalTransactions->isEmpty()) {
                throw ValidationException::withMessages([
                    'reversingDispenseId' => 'This dispensing record has no supply transactions to reverse.',
                ]);
            }

            $supplies = MedicalSupply::query()
                ->whereIn('id', $originalTransactions->pluck('medical_supply_id'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $reversal = MedicalSupplyDispense::query()->create([
                'patient_id' => $dispense->patient_id,
                'patient_number' => $dispense->patient_number,
                'patient_name' => $dispense->patient_name,
                'prescription_id' => $dispense->prescription_id,
                'dispensed_by_user_id' => $actor?->id,
                'dispensed_by_name' => $actor?->name,
                'reversal_of_dispense_id' => $dispense->id,
                'idempotency_key' => 'reversal-'.$dispense->id,
                'notes' => trim($validated['reversalReason']),
                'dispensed_at' => now(),
            ]);

            foreach ($originalTransactions as $originalTransaction) {
                $supply = $supplies->get($originalTransaction->medical_supply_id);

                if ($supply === null) {
                    throw ValidationException::withMessages([
                        'reversingDispenseId' => 'A supply in this dispensing record is no longer available.',
                    ]);
                }

                $supply->increment('quantity_on_hand', $originalTransaction->quantity);
                MedicalSupplyTransaction::query()->create([
                    'medical_supply_id' => $supply->id,
                    'supply_name' => $originalTransaction->supply_name ?? $supply->name,
                    'unit' => $originalTransaction->unit ?? $supply->unit,
                    'patient_id' => $dispense->patient_id,
                    'recorded_by_user_id' => $actor?->id,
                    'dispense_id' => $reversal->id,
                    'prescription_id' => $dispense->prescription_id,
                    'reversal_of_transaction_id' => $originalTransaction->id,
                    'idempotency_key' => 'reversal-'.$dispense->id.'-'.$originalTransaction->id,
                    'movement_type' => 'reversal',
                    'quantity' => $originalTransaction->quantity,
                    'notes' => trim($validated['reversalReason']),
                ]);
            }

            $events->record(
                SecurityEvent::MEDICAL_SUPPLY_DISPENSE_REVERSED,
                actor: $actor,
                subject: $dispense->patient_number,
                metadata: ['source' => 'medical-supply-usage-history'],
            );
        });

        session()->flash('status', 'The dispensing was reversed, stock was restored, and the original history was retained.');
        $this->reset('reversingDispenseId', 'reversalReason');
        $this->resetValidation();
    }

    public function render(): View
    {
        $transactions = $this->historySupplyId === null
            ? collect()
            : MedicalSupplyTransaction::query()
                ->with([
                    'patient:id,patient_number,first_name,middle_name,last_name',
                    'recordedBy:id,name',
                ])
                ->where('medical_supply_id', $this->historySupplyId)
                ->latest()
                ->paginate(10, pageName: 'transactionsPage');
        $actionSupplyIds = collect([$this->restockSupplyId, $this->usageSupplyId])
            ->filter()
            ->unique()
            ->values();
        $usageHistory = MedicalSupplyDispense::query()
            ->with([
                'transactions.supply:id,name,unit',
                'dispensedBy:id,name',
                'reversal.dispensedBy:id,name',
                'reversedDispense:id,dispensed_by_user_id,dispensed_by_name,dispensed_at,notes',
            ])
            ->when($this->usageHistorySearch !== '', function ($query): void {
                $search = '%'.trim($this->usageHistorySearch).'%';
                $query->where(function ($query) use ($search): void {
                    $query->where('patient_number', 'like', $search)
                        ->orWhere('patient_name', 'like', $search);
                });
            })
            ->when(
                filled($this->usageHistoryDate)
                    && validator(['date' => $this->usageHistoryDate], ['date' => ['date_format:Y-m-d']])->passes(),
                fn ($query) => $query->whereDate('dispensed_at', $this->usageHistoryDate),
            )
            ->orderByDesc('dispensed_at')
            ->orderByDesc('id')
            ->paginate(15, pageName: 'usageHistoryPage');

        return view('livewire.medical-supplies', [
            'supplies' => MedicalSupply::query()->orderBy('name')->paginate(20, pageName: 'suppliesPage'),
            'transactions' => $transactions,
            'actionSupplies' => $actionSupplyIds->isEmpty()
                ? collect()
                : MedicalSupply::query()->whereIn('id', $actionSupplyIds)->get()->keyBy('id'),
            'historySupply' => $this->historySupplyId === null
                ? null
                : MedicalSupply::query()->find($this->historySupplyId),
            'usageHistory' => $usageHistory,
        ]);
    }

    private function resetSupplyForm(): void
    {
        $this->reset('editingSupplyId', 'name', 'reorderLevel');
        $this->unit = 'unit';
        $this->resetValidation();
    }
}
