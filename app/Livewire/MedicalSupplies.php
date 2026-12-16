<?php

namespace App\Livewire;

use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\MedicalSupply;
use App\Services\GeminiService;
use App\Services\MedicalSupplyImportParser;
use App\Models\MedicalSupplyTransaction;
use App\Models\Patient;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MedicalSupplies extends Component
{
    use AuthorizesClinicStaff;
    use WithFileUploads;
    use WithPagination;

    public ?int $editingSupplyId = null;

    public ?int $restockSupplyId = null;

    public ?int $usageSupplyId = null;

    public ?int $historySupplyId = null;

    public string $historyFromDate = '';

    public string $historyToDate = '';

    public string $historyPatientSearch = '';

        public string $searchSupply = '';

    public string $categoryFilter = '';

    public string $expirationFilter = 'all';

    public function updatedSearchSupply(): void
    {
        $this->resetPage('suppliesPage');
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage('suppliesPage');
    }

    public function updatedExpirationFilter(): void
    {
        $this->resetPage('suppliesPage');
    }

    public function resetSupplyFilters(): void
    {
        $this->reset(['searchSupply', 'categoryFilter']);
        $this->expirationFilter = 'all';
        $this->resetPage('suppliesPage');
    }

    public string $name = '';

    public string $category = '';

    public string $expirationDate = '';

    public string $notes = '';

    public string $sku = '';

    public string $unit = 'unit';

    public string $reorderLevel = '0';
    public string $quantityOnHand = '0';

    public string $isActive = '1';

    public string $restockQuantity = '';

    public string $restockNotes = '';

    public string $usageQuantity = '';

    public string $usagePatientNumber = '';
    public string $usagePatientSearch = '';
    public ?int $selectedUsagePatientId = null;

    public string $usageNotes = '';

    public $importFile = null;

    public function downloadSampleSuppliesCsv(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Item Name', 'Category', 'Stock', 'Unit', 'Expiration Date', 'Reorder Threshold', 'Note']);
            fputcsv($out, ['Paracetamol 500mg', 'Medicine', '200', 'tablets', '2027-06-30', '50', '10 tablets per blister strip']);
            fputcsv($out, ['Povidone-Iodine Solution', 'First Aid Supply', '25', 'bottles', '2028-01-15', '10', '100ml per bottle']);
            fclose($out);
        }, 'healthsyncai-supplies-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function importSuppliesCsv(MedicalSupplyImportParser $parser, GeminiService $gemini): void
    {
        $this->validate([
            'importFile' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240'],
        ], [
            'importFile.required' => 'Please choose a file to import.',
            'importFile.mimes' => 'Supported file formats: CSV, TXT, or XLSX.',
        ]);

        $extension = strtolower((string) $this->importFile->getClientOriginalExtension());
        $tempPath = null;
        $path = $this->importFile->getRealPath();

        try {
            if (! is_string($path) || $path === '' || ! is_file($path) || ! is_readable($path)) {
                $tempPath = tempnam(sys_get_temp_dir(), 'sup_imp_');
                if ($tempPath === false) {
                    throw new \RuntimeException('Unable to allocate temporary file for upload.');
                }
                file_put_contents($tempPath, (string) $this->importFile->get());
                $path = $tempPath;
            }
            $parsedItems = $parser->parse($path, $extension, $gemini);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([
                'importFile' => $e->getMessage() ?: 'Unable to parse the uploaded supply file.',
            ]);
        } finally {
            if (is_string($tempPath) && $tempPath !== '' && is_file($tempPath)) {
                @unlink($tempPath);
            }
        }

        if ($parsedItems === []) {
            throw ValidationException::withMessages([
                'importFile' => 'No valid medical supply items were found in the uploaded file.',
            ]);
        }

        $createdCount = 0;
        $restockedCount = 0;

        try {
            DB::transaction(function () use ($parsedItems, &$createdCount, &$restockedCount): void {
            foreach ($parsedItems as $row) {
                $existing = MedicalSupply::query()
                    ->whereRaw('LOWER(name) = ?', [strtolower($row['name'])])
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    $qty = (int) $row['stock'];
                    if ($qty > 0) {
                        $existing->increment('quantity_on_hand', $qty);
                        $existing->transactions()->create([
                            'recorded_by_user_id' => auth()->id(),
                            'movement_type' => 'restock',
                            'quantity' => $qty,
                            'notes' => 'Restocked via AI smart file import.',
                        ]);
                    }
                    $updates = [];
                    if (Schema::hasColumn('medical_supplies', 'expiration_date') && filled($row['expiration_date'] ?? null) && blank($existing->expiration_date)) {
                        $existing->expiration_date = $row['expiration_date'];
                    }
                    if (Schema::hasColumn('medical_supplies', 'category') && filled($row['category']) && blank($existing->category)) {
                        $updates['category'] = $row['category'];
                    }
                    if (filled($row['expiration_date'])) {
                        $updates['expiration_date'] = $row['expiration_date'];
                    }
                    if (filled($row['notes']) && blank($existing->notes)) {
                        $updates['notes'] = $row['notes'];
                    }
                    if ((int) $row['reorder_level'] > 0 && (int) $existing->reorder_level === 0) {
                        $updates['reorder_level'] = (int) $row['reorder_level'];
                    }
                    if ($updates !== []) {
                        $existing->update($updates);
                    }
                    $restockedCount++;
                } else {
                    $qty = (int) $row['stock'];
                    $activeCampus = in_array(strtolower(trim((string) (auth()->user()?->campus ?? session('active_campus', 'qc')))), ['ac', 'antipolo'], true) ? 'AC' : 'QC';
                    $generatedSku = 'SUP-' . $activeCampus . '-' . strtoupper(\Illuminate\Support\Str::random(6));
                    $allowedCols = array_flip(Schema::getColumnListing('medical_supplies'));
                    $payload = array_intersect_key([
                        'campus' => $activeCampus,
                        'name' => $row['name'],
                        'category' => filled($row['category'] ?? null) ? $row['category'] : 'General Supply',
                        'sku' => $generatedSku,
                        'unit' => filled($row['unit'] ?? null) ? $row['unit'] : 'unit',
                        'reorder_level' => max(0, (int) ($row['reorder_level'] ?? 0)),
                        'quantity_on_hand' => max(0, $qty),
                        'expiration_date' => filled($row['expiration_date'] ?? null) ? $row['expiration_date'] : null,
                        'notes' => $row['notes'] ?? null,
                        'is_active' => true,
                    ], $allowedCols);
                    $supply = MedicalSupply::query()->create($payload);

                    if ($qty > 0) {
                        $supply->transactions()->create([
                            'recorded_by_user_id' => auth()->id(),
                            'movement_type' => 'restock',
                            'quantity' => $qty,
                            'notes' => 'Initial stock imported from file.',
                        ]);
                    }
                    $createdCount++;
                }
            }
            });
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([
                'importFile' => 'Import failed: ' . $e->getMessage(),
            ]);
        }

        $this->reset('importFile');
        $this->resetPage('suppliesPage');

        session()->flash('status', "Supplies imported: {$createdCount} new added, {$restockedCount} existing updated.");
    }
    public function editSupply(int $supplyId): void
    {
        $supply = MedicalSupply::query()->findOrFail($supplyId);

        $this->restockSupplyId = null;
        $this->usageSupplyId = null;
        $this->historySupplyId = null;
        $this->editingSupplyId = $supply->id;
        $this->dispatch('scroll-supply-panel', target: 'supply-form-panel');
        $this->dispatch('scroll-supply-panel', target: 'supply-form-panel');
        $this->name = $supply->name;
        $this->category = $supply->category ?? '';
        $this->sku = $supply->sku ?? '';
        $this->unit = in_array(strtolower((string) $supply->unit), MedicalSupply::UNITS, true) ? strtolower((string) $supply->unit) : 'tablets';
        $this->expirationDate = $supply->expiration_date?->format('Y-m-d') ?? '';
        $this->notes = $supply->notes ?? '';
        $this->reorderLevel = (string) $supply->reorder_level;
        $this->quantityOnHand = (string) ($supply->quantity_on_hand ?? 0);
        $this->isActive = $supply->is_active ? '1' : '0';
        $this->resetValidation();
    }

    public function saveSupply(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:100'],
            'sku' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('medical_supplies', 'sku')->ignore($this->editingSupplyId),
            ],
            'unit' => ['required', 'string', Rule::in(MedicalSupply::UNITS)],
            'expirationDate' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
            'reorderLevel' => ['required', 'integer', 'min:0', 'max:1000000'],
            'quantityOnHand' => ['required', 'integer', 'min:0', 'max:1000000'],
            'isActive' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($validated): void {
            $qty = (int) ($validated['quantityOnHand'] ?? 0);
            $attributes = [
                'name' => trim($validated['name']),
                'category' => filled($validated['category'] ?? null) ? trim($validated['category']) : null,
                'sku' => null,
                'unit' => $validated['unit'],
                'expiration_date' => filled($validated['expirationDate'] ?? null) ? $validated['expirationDate'] : null,
                'notes' => filled($validated['notes'] ?? null) ? trim($validated['notes']) : null,
                'reorder_level' => (int) $validated['reorderLevel'],
                'quantity_on_hand' => $qty,
                'is_active' => true,
            ];

            if ($this->editingSupplyId === null) {
                $created = MedicalSupply::query()->create($attributes);
                $created->forceFill(['quantity_on_hand' => $qty])->save();

                if ($qty > 0) {
                    $created->transactions()->create([
                        'recorded_by_user_id' => auth()->id(),
                        'movement_type' => 'restock',
                        'quantity' => $qty,
                        'notes' => 'Initial stock recorded on item creation.',
                    ]);
                }

                return;
            }

            unset($attributes['quantity_on_hand']);
            MedicalSupply::query()->lockForUpdate()->findOrFail($this->editingSupplyId)->update($attributes);
        });

        session()->flash('status', $this->editingSupplyId === null ? 'Medical supply was added.' : 'Medical supply details were updated.');
        $this->resetSupplyForm();
    }

    public function prepareRestock(int $supplyId): void
    {
        MedicalSupply::query()->findOrFail($supplyId);
        $this->resetSupplyForm();
        $this->usageSupplyId = null;
        $this->historySupplyId = null;
        $this->restockSupplyId = $supplyId;
        $this->dispatch('scroll-supply-panel', target: 'supply-restock-panel');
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
        $this->resetSupplyForm();
        $this->restockSupplyId = null;
        $this->historySupplyId = null;
        $this->usageSupplyId = $supplyId;
        $this->dispatch('scroll-supply-panel', target: 'supply-usage-panel');
        $this->usageQuantity = '';
        $this->usagePatientNumber = '';
        $this->usagePatientSearch = '';
        $this->selectedUsagePatientId = null;
        $this->usagePatientSearch = '';
        $this->selectedUsagePatientId = null;
        $this->usagePatientSearch = '';
        $this->selectedUsagePatientId = null;
        $this->usagePatientSearch = '';
        $this->selectedUsagePatientId = null;
        $this->usageNotes = '';
        $this->resetValidation();
    }

    public function selectUsagePatient(int $patientId): void
    {
        $patient = Patient::query()->find($patientId);
        if (! $patient) {
            return;
        }

        $this->selectedUsagePatientId = $patient->id;
        $this->usagePatientNumber = (string) ($patient->patient_number ?? '');
        $idTag = $patient->student_number ?: $patient->patient_number;
        $this->usagePatientSearch = trim($patient->full_name . ($idTag ? " ({$idTag})" : ''));
        $this->resetErrorBag(['usagePatientSearch', 'selectedUsagePatientId']);
    }

    public function updatedUsagePatientSearch(): void
    {
        $this->selectedUsagePatientId = null;
        $this->usagePatientNumber = '';
        $this->usagePatientSearch = '';
        $this->selectedUsagePatientId = null;
        $this->usagePatientSearch = '';
        $this->selectedUsagePatientId = null;
        $this->usagePatientSearch = '';
        $this->selectedUsagePatientId = null;
        }

    public function recordUsage(?int $patientId = null, ?string $patientSearch = null): void
    {
        if ($patientId !== null) {
            $this->selectedUsagePatientId = $patientId;
        }
        if ($patientSearch !== null && trim($patientSearch) !== '') {
            $this->usagePatientSearch = $patientSearch;
        }
        $validated = $this->validate([
            'usageSupplyId' => ['required', 'integer', 'exists:medical_supplies,id'],
            'usageQuantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'usagePatientSearch' => ['required_without:selectedUsagePatientId', 'nullable', 'string', 'max:120'],
            'usageNotes' => ['nullable', 'string', 'max:2000'],
        ], [
            'usagePatientSearch.required' => 'Please search and select a patient name, student number, or patient number.',
        ]);

        $term = trim((string) ($validated['usagePatientSearch'] ?? ''));
        $resolvedPatient = $this->selectedUsagePatientId
            ? Patient::query()->find($this->selectedUsagePatientId)
            : Patient::query()
                ->where(function ($q) use ($term) {
                    $q->where('patient_number', $term)
                      ->orWhere('student_number', $term)
                      ->orWhereRaw("CONCAT_WS(' ', first_name, middle_name, last_name) LIKE ?", ["%{$term}%"])
                      ->orWhereRaw("CONCAT_WS(' ', first_name, last_name) LIKE ?", ["%{$term}%"]);
                })
                ->first();

        if (! $resolvedPatient) {
            throw ValidationException::withMessages([
                'usagePatientSearch' => 'No matching patient found. Select a valid patient from the search suggestions.',
            ]);
        }

        DB::transaction(function () use ($validated, $resolvedPatient): void {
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

            $patient = Patient::query()->find($resolvedPatient->id);
            if ($patient === null) {
                throw ValidationException::withMessages([
                    'usagePatientSearch' => 'The selected patient record is no longer available.',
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
        $this->usagePatientSearch = '';
        $this->selectedUsagePatientId = null;
        $this->usagePatientSearch = '';
        $this->selectedUsagePatientId = null;
        $this->usagePatientSearch = '';
        $this->selectedUsagePatientId = null;
        $this->usagePatientSearch = '';
        $this->selectedUsagePatientId = null;
        $this->usageNotes = '';
        $this->resetValidation();
    }

    public function showHistory(int $supplyId): void
    {
        MedicalSupply::query()->findOrFail($supplyId);
        $this->resetSupplyForm();
        $this->restockSupplyId = null;
        $this->usageSupplyId = null;
        $this->historySupplyId = $supplyId;
        $this->historyFromDate = '';
        $this->historyToDate = '';
        $this->historyPatientSearch = '';
        $this->dispatch('scroll-supply-panel', target: 'supply-history-panel');
        $this->resetPage('transactionsPage');
    }

    public function updatedHistoryFromDate(): void
    {
        $this->resetPage('transactionsPage');
    }

    public function updatedHistoryToDate(): void
    {
        $this->resetPage('transactionsPage');
    }

    public function updatedHistoryPatientSearch(): void
    {
        $this->resetPage('transactionsPage');
    }

    public function resetHistoryFilters(): void
    {
        $this->reset('historyFromDate', 'historyToDate', 'historyPatientSearch');
        $this->resetPage('transactionsPage');
    }

    public function downloadHistoryReport(): StreamedResponse
    {
        $supply = MedicalSupply::query()->findOrFail($this->historySupplyId);

        $runningStock = (int) $supply->quantity_on_hand;
        $balanceMap = [];
        $allMovements = MedicalSupplyTransaction::query()
            ->select(['id', 'movement_type', 'quantity'])
            ->where('medical_supply_id', $supply->id)
            ->orderByDesc('id')
            ->get();

        foreach ($allMovements as $movement) {
            $after = $runningStock;
            $delta = $movement->movement_type === 'restock'
                ? (int) $movement->quantity
                : -((int) $movement->quantity);
            $before = $after - $delta;
            $balanceMap[$movement->id] = ['before' => $before, 'after' => $after];
            $runningStock = $before;
        }

        $query = $this->buildHistoryQuery($supply->id)->orderByDesc('id');
        $slug = \Illuminate\Support\Str::slug($supply->name ?: 'supply');
        $filename = "healthsyncai-{$slug}-history-" . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($query, $balanceMap, $supply): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Supply Name',
                'Date',
                'Time',
                'Type',
                'Quantity',
                'Stock Before',
                'Stock After (Remaining)',
                'Patient Number',
                'Student Number',
                'Patient Name',
                'Recorded By',
                'Notes',
            ]);

            $query->chunk(500, function ($rows) use ($out, $balanceMap, $supply): void {
                foreach ($rows as $row) {
                    $bal = $balanceMap[$row->id] ?? ['before' => '', 'after' => ''];
                    $signedQty = ($row->movement_type === 'restock' ? '+' : '-') . $row->quantity;
                    fputcsv($out, [
                        $supply->name,
                        $row->created_at?->format('M j, Y') ?? '',
                        $row->created_at?->format('g:i:s A') ?? '',
                        ucfirst($row->movement_type),
                        $signedQty,
                        $bal['before'],
                        $bal['after'],
                        $row->patient?->patient_number ?? '',
                        $row->patient?->student_number ?? '',
                        $row->patient?->full_name ?? '',
                        $row->recordedBy?->name ?? '',
                        $row->notes ?? '',
                    ]);
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function buildHistoryQuery(int $supplyId)
    {
        $term = trim($this->historyPatientSearch);

        return MedicalSupplyTransaction::query()
            ->with([
                'patient:id,patient_number,student_number,first_name,middle_name,last_name',
                'recordedBy:id,name',
            ])
            ->where('medical_supply_id', $supplyId)
            ->when($this->historyFromDate !== '', fn ($q) => $q->whereDate('created_at', '>=', $this->historyFromDate))
            ->when($this->historyToDate !== '', fn ($q) => $q->whereDate('created_at', '<=', $this->historyToDate))
            ->when($term !== '', function ($q) use ($term) {
                $q->whereHas('patient', function ($pq) use ($term) {
                    $pq->where('patient_number', 'like', "%{$term}%")
                       ->orWhere('student_number', 'like', "%{$term}%")
                       ->orWhereRaw("CONCAT_WS(' ', first_name, middle_name, last_name) LIKE ?", ["%{$term}%"])
                       ->orWhereRaw("CONCAT_WS(' ', first_name, last_name) LIKE ?", ["%{$term}%"]);
                });
            });
    }

    public function cancelSupplyEdit(): void
    {
        $this->resetSupplyForm();
    }

    public function closeHistory(): void
    {
        $this->historySupplyId = null;
        $this->resetPage('transactionsPage');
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
        $historySupply = $this->historySupplyId === null
            ? null
            : MedicalSupply::query()->find($this->historySupplyId);

        $balanceByTransactionId = [];
        if ($historySupply !== null) {
            $runningStock = (int) $historySupply->quantity_on_hand;
            $allMovements = MedicalSupplyTransaction::query()
                ->select(['id', 'movement_type', 'quantity'])
                ->where('medical_supply_id', $historySupply->id)
                ->orderByDesc('id')
                ->get();

            foreach ($allMovements as $movement) {
                $after = $runningStock;
                $delta = $movement->movement_type === 'restock'
                    ? (int) $movement->quantity
                    : -((int) $movement->quantity);
                $before = $after - $delta;
                $balanceByTransactionId[$movement->id] = [
                    'before' => $before,
                    'after' => $after,
                ];
                $runningStock = $before;
            }
        }

        $transactions = $historySupply === null
            ? collect()
            : $this->buildHistoryQuery($historySupply->id)
                ->orderByDesc('id')
                ->paginate(5, pageName: 'transactionsPage');
        $actionSupplyIds = collect([$this->restockSupplyId, $this->usageSupplyId])
            ->filter()
            ->unique()
            ->values();

        return view('livewire.medical-supplies', [
            'supplies' => MedicalSupply::query()
            ->when(trim($this->searchSupply) !== '', function ($q) {
                $term = '%' . trim($this->searchSupply) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('name', 'like', $term)
                        ->orWhere('notes', 'like', $term);
                });
            })
            ->when(trim($this->categoryFilter) !== '', function ($q) {
                $q->where('category', trim($this->categoryFilter));
            })
            ->when($this->expirationFilter !== 'all', function ($q) {
                if ($this->expirationFilter === 'expired') {
                    $q->whereNotNull('expiration_date')->whereDate('expiration_date', '<', now()->toDateString());
                } elseif ($this->expirationFilter === 'expiring_soon') {
                    $q->whereNotNull('expiration_date')
                        ->whereDate('expiration_date', '>=', now()->toDateString())
                        ->whereDate('expiration_date', '<=', now()->addDays(30)->toDateString());
                } elseif ($this->expirationFilter === 'valid') {
                    $q->whereNotNull('expiration_date')->whereDate('expiration_date', '>', now()->addDays(30)->toDateString());
                } elseif ($this->expirationFilter === 'no_expiry') {
                    $q->whereNull('expiration_date');
                }
            })
            ->orderBy('name')->paginate(20, pageName: 'suppliesPage'),
            'transactions' => $transactions,
            'balanceByTransactionId' => $balanceByTransactionId,
            'actionSupplies' => $actionSupplyIds->isEmpty()
                ? collect()
                : MedicalSupply::query()->whereIn('id', $actionSupplyIds)->get()->keyBy('id'),
            'searchablePatients' => Patient::query()
                ->select(['id', 'patient_number', 'student_number', 'first_name', 'middle_name', 'last_name'])
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get()
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->full_name,
                    'student_number' => (string) ($p->student_number ?? ''),
                    'patient_number' => (string) ($p->patient_number ?? ''),
                ])
                ->values(),
            'searchablePatients' => Patient::query()
                ->select(['id', 'patient_number', 'student_number', 'first_name', 'middle_name', 'last_name'])
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get()
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->full_name,
                    'student_number' => (string) ($p->student_number ?? ''),
                    'patient_number' => (string) ($p->patient_number ?? ''),
                ])
                ->values(),
            'searchablePatients' => Patient::query()
                ->select(['id', 'patient_number', 'student_number', 'first_name', 'middle_name', 'last_name'])
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get()
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->full_name,
                    'student_number' => (string) ($p->student_number ?? ''),
                    'patient_number' => (string) ($p->patient_number ?? ''),
                ])
                ->values(),
            'historySupply' => $historySupply,
        ]);
    }

    private function resetSupplyForm(): void
    {
        $this->reset(['editingSupplyId', 'name', 'sku', 'reorderLevel', 'quantityOnHand']);
        $this->unit = 'pcs';
        $this->quantityOnHand = '0';
        $this->reorderLevel = '0';
        $this->isActive = '1';
        $this->resetValidation();
    }
}
