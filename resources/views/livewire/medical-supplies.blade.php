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
                    <label>SKU
                        <input type="text" wire:model="sku" maxlength="100">
                        @error('sku') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <label>Unit
                        <input type="text" wire:model="unit" maxlength="30" required>
                        @error('unit') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <label>Reorder threshold
                        <input type="number" wire:model="reorderLevel" min="0" max="1000000" required>
                        @error('reorderLevel') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <label>Status
                        <select wire:model="isActive" required>
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                        @error('isActive') <small class="clinical-error">{{ $message }}</small> @enderror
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
            <div class="table-scroll" role="region" aria-label="Scrollable medical supplies table" tabindex="0">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead>
                        <tr>
                            <th class="p-3">Supply</th>
                            <th class="p-3">On hand</th>
                            <th class="p-3">Reorder at</th>
                            <th class="p-3">Status</th>
                            <th class="p-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($supplies as $supply)
                            <tr wire:key="supply-{{ $supply->id }}" class="border-t border-slate-100">
                                <td class="p-3">
                                    <strong>{{ $supply->name }}</strong>
                                    <small class="block text-slate-500">{{ $supply->sku ?: 'No SKU' }}</small>
                                </td>
                                <td class="p-3">
                                    {{ $supply->quantity_on_hand }} {{ $supply->unit }}
                                    @if ($supply->quantity_on_hand <= $supply->reorder_level)
                                        <span class="ml-1 rounded-full bg-amber-100 px-2 py-1 text-xs font-medium text-amber-800">Low stock</span>
                                    @endif
                                </td>
                                <td class="p-3">{{ $supply->reorder_level }} {{ $supply->unit }}</td>
                                <td class="p-3">{{ $supply->is_active ? 'Active' : 'Inactive' }}</td>
                                <td class="p-3">
                                    <div class="flex flex-wrap gap-2">
                                        <button class="small-outline-button" type="button" wire:click="editSupply({{ $supply->id }})">Edit</button>
                                        <button class="small-outline-button" type="button" wire:click="prepareRestock({{ $supply->id }})" @disabled(! $supply->is_active)>Restock</button>
                                        <button class="small-outline-button" type="button" wire:click="prepareUsage({{ $supply->id }})" @disabled(! $supply->is_active)>Use</button>
                                        <button class="small-outline-button" type="button" wire:click="showHistory({{ $supply->id }})">History</button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td class="p-4 text-slate-500" colspan="5">No medical supplies have been added.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $supplies->links() }}</div>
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
