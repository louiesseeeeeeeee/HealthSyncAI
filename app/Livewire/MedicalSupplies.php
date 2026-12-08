<?php

namespace App\Livewire;

use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\MedicalSupply;
use App\Models\MedicalSupplyTransaction;
use App\Models\Patient;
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

    public string $name = '';

    public string $sku = '';

    public string $unit = 'unit';

    public string $reorderLevel = '0';

    public string $isActive = '1';

    public string $restockQuantity = '';

    public string $restockNotes = '';

    public string $usageQuantity = '';

    public string $usagePatientNumber = '';

    public string $usageNotes = '';

    public function editSupply(int $supplyId): void
    {
        $supply = MedicalSupply::query()->findOrFail($supplyId);

        $this->editingSupplyId = $supply->id;
        $this->name = $supply->name;
        $this->sku = $supply->sku ?? '';
        $this->unit = $supply->unit;
        $this->reorderLevel = (string) $supply->reorder_level;
        $this->isActive = $supply->is_active ? '1' : '0';
        $this->resetValidation();
    }

    public function saveSupply(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'sku' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('medical_supplies', 'sku')->ignore($this->editingSupplyId),
            ],
            'unit' => ['required', 'string', 'max:30'],
            'reorderLevel' => ['required', 'integer', 'min:0', 'max:1000000'],
            'isActive' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($validated): void {
            $attributes = [
                'name' => trim($validated['name']),
                'sku' => filled($validated['sku']) ? trim($validated['sku']) : null,
                'unit' => trim($validated['unit']),
                'reorder_level' => $validated['reorderLevel'],
                'is_active' => $validated['isActive'],
            ];

            if ($this->editingSupplyId === null) {
                MedicalSupply::query()->create($attributes);

                return;
            }

            MedicalSupply::query()->lockForUpdate()->findOrFail($this->editingSupplyId)->update($attributes);
        });

        session()->flash('status', $this->editingSupplyId === null ? 'Medical supply was added.' : 'Medical supply details were updated.');
        $this->resetSupplyForm();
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

        return view('livewire.medical-supplies', [
            'supplies' => MedicalSupply::query()->orderBy('name')->paginate(20, pageName: 'suppliesPage'),
            'transactions' => $transactions,
            'actionSupplies' => $actionSupplyIds->isEmpty()
                ? collect()
                : MedicalSupply::query()->whereIn('id', $actionSupplyIds)->get()->keyBy('id'),
            'historySupply' => $this->historySupplyId === null
                ? null
                : MedicalSupply::query()->find($this->historySupplyId),
        ]);
    }

    private function resetSupplyForm(): void
    {
        $this->reset('editingSupplyId', 'name', 'sku', 'reorderLevel');
        $this->unit = 'unit';
        $this->isActive = '1';
        $this->resetValidation();
    }
}
