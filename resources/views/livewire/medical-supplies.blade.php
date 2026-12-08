<div class="healthsync-dashboard">
    @include('livewire.partials.clinical-navigation', ['active' => 'medical-supplies'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Clinic / Medical supplies'])

        <div class="page-heading">
            <div>
                <h2>Medical supplies</h2>
                <p>Manage stock and retain an accountable history of restocks and usage.</p>
            </div>
        </div>

        @if (session()->has('status'))
            <p class="clinical-notice" role="status">{{ session('status') }}</p>
        @endif

        <section class="directory-panel">
            <div class="panel-heading">
                <strong>{{ $editingSupplyId ? 'Edit medical supply' : 'Add medical supply' }}</strong>
            </div>
            <form class="clinical-form" wire:submit="saveSupply">
                <div class="clinical-form-grid">
                    <label>Supply name
                        <input type="text" wire:model="name" maxlength="150" required>
                        @error('name') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <label>Unit
                        <input type="text" wire:model="unit" maxlength="30" required>
                        @error('unit') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <label>Reorder threshold
                        <input type="number" wire:model="reorderLevel" min="0" max="1000000" required>
                        @error('reorderLevel') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                </div>
                <div class="clinical-form-actions">
                    <button class="primary-button" type="submit">{{ $editingSupplyId ? 'Save changes' : 'Add supply' }}</button>
                    @if ($editingSupplyId)
                        <button class="small-outline-button" type="button" wire:click="cancelSupplyEdit">Cancel</button>
                    @endif
                </div>
            </form>
        </section>

        @if ($restockSupplyId && $actionSupplies->has($restockSupplyId))
            @php($restockSupply = $actionSupplies->get($restockSupplyId))
            <section class="directory-panel">
                <div class="panel-heading">
                    <strong>Restock {{ $restockSupply->name }}</strong>
                    <span>Current stock: {{ $restockSupply->quantity_on_hand }} {{ $restockSupply->unit }}</span>
                </div>
                <form class="clinical-form" wire:submit="restockSupply">
                    <div class="clinical-form-grid">
                        <label>Quantity received
                            <input type="number" wire:model="restockQuantity" min="1" max="1000000" required>
                            @error('restockQuantity') <small class="clinical-error">{{ $message }}</small> @enderror
                            @error('restockSupplyId') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label class="clinical-form-wide">Receipt notes
                            <textarea wire:model="restockNotes" rows="2" maxlength="2000"></textarea>
                            @error('restockNotes') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                    </div>
                    <div class="clinical-form-actions">
                        <button class="primary-button" type="submit">Record restock</button>
                        <button class="small-outline-button" type="button" wire:click="cancelRestock">Cancel</button>
                    </div>
                </form>
            </section>
        @endif

        @if ($usageSupplyId && $actionSupplies->has($usageSupplyId))
            @php($usageSupply = $actionSupplies->get($usageSupplyId))
            <section class="directory-panel">
                <div class="panel-heading">
                    <strong>Record usage: {{ $usageSupply->name }}</strong>
                    <span>Available: {{ $usageSupply->quantity_on_hand }} {{ $usageSupply->unit }}</span>
                </div>
                <form class="clinical-form" wire:submit="recordUsage">
                    <div class="clinical-form-grid">
                        <label>Quantity used
                            <input type="number" wire:model="usageQuantity" min="1" max="1000000" required>
                            @error('usageQuantity') <small class="clinical-error">{{ $message }}</small> @enderror
                            @error('usageSupplyId') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Patient record number <span class="font-normal text-slate-400">Optional</span>
                            <input type="text" wire:model="usagePatientNumber" maxlength="50">
                            @error('usagePatientNumber') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label class="clinical-form-wide">Usage notes
                            <textarea wire:model="usageNotes" rows="2" maxlength="2000"></textarea>
                            @error('usageNotes') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                    </div>
                    <div class="clinical-form-actions">
                        <button class="primary-button" type="submit">Record usage</button>
                        <button class="small-outline-button" type="button" wire:click="cancelUsage">Cancel</button>
                    </div>
                </form>
            </section>
        @endif

        <section class="directory-panel">
            <div class="panel-heading">
                <div>
                    <strong>Inventory</strong>
                    <small>Stock quantities change only through recorded restock or usage transactions.</small>
                </div>
                <span class="record-count">{{ $supplies->total() }} supplies</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead>
                        <tr>
                            <th class="p-3">Supply</th>
                            <th class="p-3">On hand</th>
                            <th class="p-3">Reorder at</th>
                            <th class="p-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($supplies as $supply)
                            <tr wire:key="supply-{{ $supply->id }}" class="border-t border-slate-100">
                                <td class="p-3">
                                    <strong>{{ $supply->name }}</strong>
                                </td>
                                <td class="p-3">
                                    {{ $supply->quantity_on_hand }} {{ $supply->unit }}
                                    @if ($supply->quantity_on_hand <= $supply->reorder_level)
                                        <span class="ml-1 rounded-full bg-amber-100 px-2 py-1 text-xs font-medium text-amber-800">Low stock</span>
                                    @endif
                                </td>
                                <td class="p-3">{{ $supply->reorder_level }} {{ $supply->unit }}</td>
                                <td class="p-3">
                                    <div class="flex flex-wrap gap-2">
                                        <button class="small-outline-button" type="button" wire:click="editSupply({{ $supply->id }})">Edit</button>
                                        <button
                                            class="small-outline-button"
                                            type="button"
                                            wire:click="toggleSupplyStatus({{ $supply->id }})"
                                            @if ($supply->is_active)
                                                wire:confirm="Deactivate this supply? Existing stock and usage history will be retained."
                                            @endif
                                        >{{ $supply->is_active ? 'Deactivate' : 'Activate' }}</button>
                                        <button class="small-outline-button" type="button" wire:click="prepareRestock({{ $supply->id }})">Restock</button>
                                        <button class="small-outline-button" type="button" wire:click="prepareUsage({{ $supply->id }})">Use</button>
                                        <button class="small-outline-button" type="button" wire:click="showHistory({{ $supply->id }})">History</button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td class="p-4 text-slate-500" colspan="4">No medical supplies have been added.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $supplies->links() }}</div>
        </section>

        @if ($reversingDispenseId && $usageHistory->getCollection()->firstWhere('id', $reversingDispenseId))
            @php($reversingDispense = $usageHistory->getCollection()->firstWhere('id', $reversingDispenseId))
            <section class="directory-panel">
                <div class="panel-heading">
                    <strong>Reverse supply dispensing</strong>
                </div>
                <p class="mb-4 text-sm text-amber-900">This restores the dispensed quantities to inventory and creates a separate correction record. The original dispensing history will remain unchanged.</p>
                <form class="clinical-form" wire:submit="reverseDispense">
                    <label>Reason for correction
                        <textarea wire:model="reversalReason" rows="3" maxlength="2000" required></textarea>
                        @error('reversalReason') <small class="clinical-error">{{ $message }}</small> @enderror
                        @error('reversingDispenseId') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <div class="clinical-form-actions">
                        <button class="primary-button" type="submit">Confirm reversal</button>
                        <button class="small-outline-button" type="button" wire:click="$set('reversingDispenseId', null)">Cancel</button>
                    </div>
                </form>
            </section>
        @endif

        <section class="directory-panel">
            <div class="panel-heading">
                <div>
                    <strong>Medical Supplies Usage History</strong>
                    <small>Actual dispensed quantities, responsible staff, and corrections are recorded here.</small>
                </div>
                <span class="record-count">{{ $usageHistory->total() }} records</span>
            </div>
            <div class="filter-bar">
                <input wire:model.live.debounce.300ms="usageHistorySearch" type="search" class="filter-select" placeholder="Search patient number or name">
                <label class="text-sm text-slate-600">Date
                    <input wire:model.live="usageHistoryDate" type="date" class="filter-select">
                    @error('usageHistoryDate') <small class="clinical-error">{{ $message }}</small> @enderror
                </label>
                <button class="small-outline-button" type="button" wire:click="$set('usageHistoryDate', '')">Clear date</button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[980px] text-left text-sm">
                    <thead>
                        <tr>
                            <th class="p-3">Patient No.</th>
                            <th class="p-3">Patient Name</th>
                            <th class="p-3">Date</th>
                            <th class="p-3">Supplies Used</th>
                            <th class="p-3">Staff</th>
                            <th class="p-3">Record</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($usageHistory as $dispense)
                            @php($isReversal = $dispense->reversal_of_dispense_id !== null)
                            @php($isReversed = $dispense->reversal !== null)
                            @php($suppliesUsed = $dispense->transactions->map(fn ($transaction) => strtoupper($transaction->supply_name ?? $transaction->supply?->name ?? 'Supply').' ('.$transaction->quantity.') '.($transaction->unit ?? $transaction->supply?->unit ?? ''))->join(', '))
                            <tr wire:key="supply-usage-{{ $dispense->id }}" class="border-t border-slate-100 align-top">
                                <td class="p-3">{{ $dispense->patient_number ?: '—' }}</td>
                                <td class="p-3">{{ $dispense->patient_name ?: '—' }}</td>
                                <td class="p-3">{{ $dispense->dispensed_at->format('M j, Y g:i A') }}</td>
                                <td class="p-3">{{ $suppliesUsed ?: 'No supply lines' }}</td>
                                <td class="p-3">{{ $dispense->dispensedBy?->name ?? $dispense->dispensed_by_name ?? 'Unavailable' }}</td>
                                <td class="p-3">
                                    <strong>{{ $isReversal ? 'Reversal' : ($isReversed ? 'Reversed' : 'Dispensed') }}</strong>
                                    @if ($dispense->notes)
                                        <small class="block">{{ $dispense->notes }}</small>
                                    @endif
                                    @if ($isReversal)
                                        <small class="block">Correction for record #{{ $dispense->reversal_of_dispense_id }}</small>
                                    @elseif ($isReversed)
                                        <small class="block">Reversed by {{ $dispense->reversal->dispensedBy?->name ?? $dispense->reversal->dispensed_by_name ?? 'staff' }} on {{ $dispense->reversal->dispensed_at->format('M j, Y g:i A') }}</small>
                                        <small class="block">{{ $dispense->reversal->notes }}</small>
                                    @else
                                        <button class="small-outline-button mt-2" type="button" wire:click="prepareReversal({{ $dispense->id }})">Correct / reverse</button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td class="p-4 text-slate-500" colspan="6">No supply dispensing records match this search.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $usageHistory->links() }}</div>
        </section>

        @if ($historySupply)
            <section class="directory-panel">
                <div class="panel-heading">
                    <div>
                        <strong>{{ $historySupply->name }} transaction history</strong>
                        <small>Restock and usage entries are retained for stock accountability.</small>
                    </div>
                </div>
                <div class="clinical-form">
                    @forelse ($transactions as $transaction)
                        <article wire:key="supply-transaction-{{ $transaction->id }}" class="rounded-xl border border-slate-200 p-4">
                            <strong>{{ ucfirst($transaction->movement_type) }} {{ $transaction->quantity }} {{ $historySupply->unit }}</strong>
                            <p>{{ $transaction->created_at->format('M j, Y g:i A') }}{{ $transaction->recordedBy ? ' · '.$transaction->recordedBy->name : '' }}</p>
                            @if ($transaction->patient)
                                <p>Patient: {{ $transaction->patient->patient_number }} · {{ $transaction->patient->full_name }}</p>
                            @endif
                            @if ($transaction->notes)
                                <p>{{ $transaction->notes }}</p>
                            @endif
                        </article>
                    @empty
                        <p>No transaction history yet.</p>
                    @endforelse
                    {{ $transactions->links() }}
                </div>
            </section>
        @endif
    </main>
</div>
