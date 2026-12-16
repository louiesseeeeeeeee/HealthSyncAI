<div class="healthsync-dashboard">
<style>
    .table-scroll table thead th {
        border-bottom: 2px solid #cbd5e1 !important;
        background-color: #f8fafc;
    }
    .table-scroll table tbody tr {
        border-bottom: 1px solid #cbd5e1 !important;
        transition: background-color 0.15s ease;
    }
    .table-scroll table tbody tr:hover {
        background-color: #f8fafc;
    }
    .table-scroll table tbody tr:last-child {
        border-bottom: none !important;
    }
</style>

    @include('livewire.partials.clinical-navigation', ['active' => 'medical-supplies'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Clinic / Medical supplies'])

        <div class="page-heading" style="margin-top: 0.75rem;">
            <div>
                <h2>Medical supplies</h2>
                <p>Manage stock and retain an accountable history of restocks and usage.</p>
            </div>
        </div>

        @include('livewire.partials.ai-category-overview', [
            'title' => 'Medical Supplies, Stock Levels & Reorder Alerts',
            'summary' => 'Here is where Clinic Staff add clinic supplies, record restocks, log patient or counter usage, and monitor reorder thresholds. Any item at or below its reorder threshold automatically triggers a Reorder Attention alert and switches its status to Low Stock or Out of Stock.',
            'details' => 'Inventory status: ' . $supplies->total() . ' total supplies tracked' . (($lowStockSupplies ?? collect())->isNotEmpty() ? ' · ' . $lowStockSupplies->count() . ' currently need reorder attention.' : ' · all items above reorder threshold.'),
        ])

        @if (session()->has('status'))
        <div wire:key="status-{{ md5((string) session('status') . microtime(true)) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms role="status" style="position: fixed; top: 1.25rem; right: 1.5rem; z-index: 9999; display: flex; align-items: center; gap: 0.75rem; max-width: 28rem; background: #f0f9ff; color: #0c2a47; border: 1px solid #7dd3fc; border-radius: 0.85rem; padding: 0.85rem 1.15rem; box-shadow: 0 12px 28px -4px rgba(15, 23, 42, 0.12), 0 4px 10px -2px rgba(15, 23, 42, 0.06); font-size: 0.85rem; font-weight: 600;">
            <span style="width: 8px; height: 8px; border-radius: 9999px; background: #0284c7; flex-shrink: 0;"></span>
            <span style="flex: 1; line-height: 1.45;">{{ session('status') }}</span>
            <button type="button" @click="show = false" aria-label="Dismiss notification" style="display: inline-flex; align-items: center; justify-content: center; width: 1.5rem; height: 1.5rem; background: transparent; border: none; border-radius: 0.4rem; color: #075985; font-size: 1.1rem; line-height: 1; cursor: pointer; flex-shrink: 0;">&times;</button>
        </div>
    @endif

        @if (! $restockSupplyId && ! $usageSupplyId)
                        <section id="supply-form-panel" style="scroll-margin-top: 1.5rem; margin-bottom: 1.5rem;" class="directory-panel">
                <div class="panel-heading" style="display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 0.85rem; border-bottom: 1px solid #e2e8f0;">
                    <div>
                        <strong style="font-size: 1.05rem; color: #0f172a;">{{ $editingSupplyId ? 'Edit medical supply' : 'Add medical supply' }}</strong>
                        <small style="display: block; color: #64748b; margin-top: 0.15rem;">Register a new clinic supply item or bulk-import from an existing CSV tracker.</small>
                    </div>
                </div>

                                    <form class="clinical-form" wire:submit="saveSupply" style="margin-top: 1rem;">
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(185px, 1fr)); gap: 1rem; align-items: start;">
                            <label style="display: block; margin-bottom: 0;">
                                <span style="display: block; font-size: 0.84rem; font-weight: 600; color: #1e293b; margin-bottom: 0.35rem;">Item Name <strong style="color: #dc2626;">*</strong></span>
                                <input type="text" wire:model="name" placeholder="e.g. Paracetamol 500mg" required maxlength="150" style="width: 100%; height: 2.7rem; padding: 0 0.9rem; font-size: 0.875rem; color: #0f172a; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.65rem; outline: none; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);">
                                @error('name') <small class="clinical-error">{{ $message }}</small> @enderror
                            </label>

                            <div x-data="{ customMode: false }" x-init="$watch('$wire.category', val => { if (!val) customMode = false; })" style="display: block; margin-bottom: 0;">
                                <label style="display: block; margin-bottom: 0;">
                                    <span style="display: block; font-size: 0.84rem; font-weight: 600; color: #1e293b; margin-bottom: 0.35rem;">Category</span>
                                    <select
                                        x-show="!customMode"
                                        wire:model="category"
                                        x-on:change="if ($event.target.value === '__custom__') { customMode = true; $wire.set('category', ''); }"
                                        style="width: 100%; height: 2.7rem; padding: 0 0.85rem; font-size: 0.875rem; color: #0f172a; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.65rem; outline: none; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);"
                                    >
                                        <option value="">Select Category</option>
                                        @php($allCatOptions = collect(\App\Models\MedicalSupply::CATEGORIES)->merge($supplyCategories ?? [])->unique()->values())
                                        @foreach ($allCatOptions as $catItem)
                                            <option value="{{ $catItem }}">{{ $catItem }}</option>
                                        @endforeach
                                        <option value="__custom__">+ Other (Type custom category)...</option>
                                    </select>
                                </label>
                                <div x-show="customMode" x-cloak style="display: flex; gap: 0.35rem; align-items: center;">
                                    <input
                                        type="text"
                                        wire:model="category"
                                        placeholder="Enter custom category..."
                                        maxlength="100"
                                        style="width: 100%; height: 2.7rem; padding: 0 0.85rem; font-size: 0.875rem; color: #0f172a; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.65rem; outline: none;"
                                    >
                                    <button
                                        type="button"
                                        x-on:click="customMode = false; $wire.set('category', '');"
                                        title="Back to category list"
                                        style="height: 2.7rem; padding: 0 0.7rem; border-radius: 0.65rem; border: 1px solid #cbd5e1; background: #f8fafc; font-size: 0.78rem; font-weight: 600; color: #475569; cursor: pointer; white-space: nowrap;"
                                    >
                                        List
                                    </button>
                                </div>
                                @error('category') <small class="clinical-error">{{ $message }}</small> @enderror
                            </div>

                            @if (! $editingSupplyId)
                                <label style="display: block; margin-bottom: 0;">
                                    <span style="display: block; font-size: 0.84rem; font-weight: 600; color: #1e293b; margin-bottom: 0.35rem;">Stock <strong style="color: #dc2626;">*</strong></span>
                                    <input type="number" wire:model="quantityOnHand" min="0" max="1000000" required style="width: 100%; height: 2.7rem; padding: 0 0.9rem; font-size: 0.875rem; color: #0f172a; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.65rem; outline: none; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);">
                                    @error('quantityOnHand') <small class="clinical-error">{{ $message }}</small> @enderror
                                </label>
                            @endif

                            <label style="display: block; margin-bottom: 0;">
                                <span style="display: block; font-size: 0.84rem; font-weight: 600; color: #1e293b; margin-bottom: 0.35rem;">Unit <strong style="color: #dc2626;">*</strong></span>
                                <select wire:model="unit" required style="width: 100%; height: 2.7rem; padding: 0 0.85rem; font-size: 0.875rem; color: #0f172a; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.65rem; outline: none; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);">
                                    @foreach (\App\Models\MedicalSupply::UNITS as $unitOption)
                                        <option value="{{ $unitOption }}">{{ ucfirst($unitOption) }}</option>
                                    @endforeach
                                </select>
                                @error('unit') <small class="clinical-error">{{ $message }}</small> @enderror
                            </label>

                            <label style="display: block; margin-bottom: 0;">
                                <span style="display: block; font-size: 0.84rem; font-weight: 600; color: #1e293b; margin-bottom: 0.35rem;">Expiration Date</span>
                                <input type="date" wire:model="expirationDate" style="width: 100%; height: 2.7rem; padding: 0 0.9rem; font-size: 0.875rem; color: #0f172a; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.65rem; outline: none; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);">
                                @error('expirationDate') <small class="clinical-error">{{ $message }}</small> @enderror
                            </label>

                            <label style="display: block; margin-bottom: 0;">
                                <span style="display: block; font-size: 0.84rem; font-weight: 600; color: #1e293b; margin-bottom: 0.35rem;">Reorder Threshold <strong style="color: #dc2626;">*</strong></span>
                                <input type="number" wire:model="reorderLevel" min="0" max="1000000" required style="width: 100%; height: 2.7rem; padding: 0 0.9rem; font-size: 0.875rem; color: #0f172a; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.65rem; outline: none; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);">
                                @error('reorderLevel') <small class="clinical-error">{{ $message }}</small> @enderror
                            </label>

                            <label style="display: block; margin-bottom: 0; grid-column: span 4;">
                                <span style="display: block; font-size: 0.84rem; font-weight: 600; color: #1e293b; margin-bottom: 0.35rem;">Note / Description <span style="font-weight: 400; color: #64748b;">Optional</span></span>
                                <input type="text" wire:model="notes" placeholder="e.g. 100ml per bottle, 10 tablets per strip, sterile individually wrapped" maxlength="255" style="width: 100%; height: 2.7rem; padding: 0 0.9rem; font-size: 0.875rem; color: #0f172a; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.65rem; outline: none; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);">
                                @error('notes') <small class="clinical-error">{{ $message }}</small> @enderror
                            </label>
                        </div>

                    <div class="clinical-form-actions" style="margin-top: 1.25rem; padding-top: 1rem; border-top: 1px solid #f1f5f9; display: flex; align-items: center; justify-content: flex-end; gap: 0.65rem;">
                        <button class="primary-button" type="submit">{{ $editingSupplyId ? 'Save changes' : 'Add supply' }}</button>
                        @if ($editingSupplyId)
                            <button class="small-outline-button" type="button" wire:click="cancelSupplyEdit" style="background-color: #fef2f2; border-color: #fecaca; color: #b91c1c; font-weight: 700;">Cancel</button>
                        @endif
                    </div>
                </form>

                @if (! $editingSupplyId)
                    <div style="padding: 0 1.35rem 1.35rem 1.35rem;"><div style="margin-top: 0.5rem; padding: 1.15rem 1.25rem; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 0.85rem;">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; flex-wrap: wrap;">
                            <div>
                                <strong style="display: block; font-size: 0.88rem; color: #0f172a;">Already have a supply tracker? Smart Import (CSV, TXT, or XLSX)</strong>
                                <small style="display: block; font-size: 0.78rem; color: #64748b; margin-top: 0.15rem;">Columns: <code style="background: #ffffff; border: 1px solid #e2e8f0; padding: 0.1rem 0.35rem; border-radius: 0.3rem; color: #334155;">Item Name, Category, Stock, Unit, Expiration Date, Reorder Threshold, Note</code>. Existing supplies automatically restock.</small>
                            </div>
                            <button type="button" wire:click="downloadSampleSuppliesCsv" class="small-outline-button" style="height: 2.3rem; padding: 0 0.85rem; font-size: 0.78rem; font-weight: 600; background: #ffffff; white-space: nowrap;">Download sample CSV</button>
                        </div>

                        <form wire:submit="importSuppliesCsv" style="margin-top: 0.85rem; display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
                            <input type="file" wire:model="importFile" accept=".csv,.txt,.xlsx" style="flex: 1; min-width: 240px; height: 2.6rem; font-size: 0.82rem; color: #334155; background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 0.65rem; padding: 0.38rem 0.65rem;">
                            <button type="submit" class="small-outline-button" wire:loading.attr="disabled" wire:target="importFile,importSuppliesCsv" style="height: 2.6rem; padding: 0 1.15rem; background-color: #f0fdf4; border-color: #86efac; color: #166534; font-weight: 700; white-space: nowrap;">
                                <span wire:loading.remove wire:target="importFile,importSuppliesCsv">Import supplies</span>
                                <span wire:loading wire:target="importFile,importSuppliesCsv">Uploading...</span>
                            </button>
                        </form>
                        @error('importFile') <small class="clinical-error" style="display: block; margin-top: 0.4rem;">{{ $message }}</small> @enderror
                    </div></div>
                @endif
            </section>
        @endif




        @if ($restockSupplyId && $actionSupplies->has($restockSupplyId))
            @php($restockSupply = $actionSupplies->get($restockSupplyId))
                        <section id="supply-restock-panel" style="scroll-margin-top: 1.5rem; overflow: visible !important;" class="directory-panel">
                <div class="panel-heading" style="display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 0.85rem; border-bottom: 1px solid #e2e8f0;">
                    <div>
                        <strong style="font-size: 1.05rem; color: #0f172a;">Restock {{ $restockSupply->name }}</strong>
                        <small style="display: block; color: #64748b; margin-top: 0.15rem;">Add newly received stock to inventory accountability.</small>
                    </div>
                    <span style="font-size: 0.82rem; font-weight: 700; color: #15803d; background: #f0fdf4; border: 1px solid #bbf7cd; padding: 0.3rem 0.75rem; border-radius: 9999px;">Current stock: {{ $restockSupply->quantity_on_hand }}</span>
                </div>
                <form class="clinical-form" wire:submit="restockSupply" style="margin-top: 1rem;">
                    <div style="display: grid; grid-template-columns: minmax(220px, 280px) 1fr; gap: 1.15rem; align-items: start;">
                        <label style="display: block; margin-bottom: 0;">
                            <span style="display: block; font-size: 0.85rem; font-weight: 600; color: #1e293b; margin-bottom: 0.4rem;">Quantity received <strong style="color: #dc2626;">*</strong></span>
                            <input type="number" wire:model="restockQuantity" min="1" max="1000000" placeholder="e.g. 50" required style="width: 100%; height: 2.75rem; padding: 0 0.9rem; font-size: 0.875rem; color: #0f172a; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.65rem; outline: none; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);">
                            @error('restockQuantity') <small class="clinical-error">{{ $message }}</small> @enderror
                            @error('restockSupplyId') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label style="display: block; margin-bottom: 0;">
                            <span style="display: block; font-size: 0.85rem; font-weight: 600; color: #1e293b; margin-bottom: 0.4rem;">Receipt notes</span>
                            <textarea wire:model="restockNotes" rows="2" maxlength="2000" placeholder="Optional supplier, invoice, or batch notes..." style="width: 100%; min-height: 2.75rem; padding: 0.6rem 0.9rem; font-size: 0.875rem; color: #0f172a; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.65rem; outline: none; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);"></textarea>
                            @error('restockNotes') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                    </div>
                    <div class="clinical-form-actions" style="margin-top: 1rem;">
                        <button class="primary-button" type="submit">Record restock</button>
                        <button class="small-outline-button" type="button" wire:click="cancelRestock" style="background-color: #fef2f2; border-color: #fecaca; color: #b91c1c; font-weight: 700;">Cancel</button>
                    </div>
                </form>
            </section>
        @endif

        @if ($usageSupplyId && $actionSupplies->has($usageSupplyId))
            @php($usageSupply = $actionSupplies->get($usageSupplyId))
            <section id="supply-usage-panel" style="scroll-margin-top: 1.5rem;; overflow: visible !important;" class="directory-panel">
                <div class="panel-heading">
                    <strong>Record usage: {{ $usageSupply->name }}</strong>
                    <span>Available: {{ $usageSupply->quantity_on_hand }}</span>
                </div>
                <form class="clinical-form" @submit.prevent="const el = $el.querySelector('[data-patient-search]'); const box = el ? Alpine.$data(el) : null; $wire.recordUsage(box ? box.selectedId : null, box ? box.query : '');" style="overflow: visible !important;">
                    <div class="clinical-form-grid" style="align-items: start; overflow: visible !important;">
                        <label>Quantity used
                            <input type="number" wire:model="usageQuantity" min="1" max="1000000" required>
                            @error('usageQuantity') <small class="clinical-error">{{ $message }}</small> @enderror
                            @error('usageSupplyId') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>

                        <div
                            wire:ignore
                            data-patient-search x-data="{
                                query: '', selectedId: null, selectedLabel: '', open: false,
                                patients: @js($searchablePatients ?? []),
                                get filtered() {
                                    const q = (this.query || '').toLowerCase().trim();
                                    if (!q) return this.patients.slice(0, 8);
                                    return this.patients.filter(p => (p.name && p.name.toLowerCase().includes(q)) || (p.student_number && p.student_number.toLowerCase().includes(q)) || (p.patient_number && p.patient_number.toLowerCase().includes(q))).slice(0, 8);
                                },
                                pick(p) {
                                    this.selectedId = p.id;
                                    const tag = p.student_number || p.patient_number;
                                    this.query = tag ? `${p.name} (${tag})` : p.name;
                                    this.selectedLabel = this.query;
                                    this.open = false;
                                    $wire.set('selectedUsagePatientId', p.id, false);
                                    $wire.set('usagePatientSearch', this.query, false);
                                },
                                handleInput() {
                                    this.open = true;
                                    if (this.selectedId && this.query !== this.selectedLabel) {
                                        this.selectedId = null; this.selectedLabel = '';
                                        $wire.set('selectedUsagePatientId', null, false);
                                    }
                                    $wire.set('usagePatientSearch', this.query, false);
                                },
                                clearSelection() {
                                    this.query = ''; this.selectedId = null; this.selectedLabel = ''; this.open = true;
                                    $wire.set('selectedUsagePatientId', null, false);
                                    $wire.set('usagePatientSearch', '', false);
                                    this.$nextTick(() => this.$refs.patientInput?.focus());
                                }
                            }"
                            x-init="window.addEventListener('reset-usage-patient-search', () => { query = ''; selectedId = null; selectedLabel = ''; open = false; });"
                            @click.outside="open = false"
                            style="position: relative;"
                        >
                            <label style="display: block; margin-bottom: 0;">
                                <span style="display: block; font-size: 0.85rem; font-weight: 600; color: #1e293b; margin-bottom: 0.4rem;">Patient name, student number, or patient number <strong style="color: #dc2626;">*</strong></span>
                                <div style="position: relative; display: flex; align-items: center;">
                                    <input x-ref="patientInput" type="text" x-model="query" @focus="open = true" @input="handleInput()" placeholder="Type patient name, student no., or patient no..." autocomplete="off" required style="width: 100%; height: 2.75rem; padding: 0 2.4rem 0 0.9rem; font-size: 0.875rem; color: #0f172a; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.65rem; outline: none; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05); transition: border-color 0.15s, box-shadow 0.15s;" onfocus="this.style.borderColor='#1e293b'; this.style.boxShadow='0 0 0 0 3px rgba(30,41,59,0.14)';" onblur="this.style.borderColor='#94a3b8'; this.style.boxShadow='0 1px 2px rgba(15, 23, 42, 0.05)';">
                                    <button x-cloak x-show="(query || '').length > 0" type="button" @click="clearSelection()" title="Clear patient" style="position: absolute; right: 0.65rem; display: inline-flex; align-items: center; justify-content: center; background: #e2e8f0; color: #334155; border: none; border-radius: 9999px; width: 1.4rem; height: 1.4rem; font-size: 0.8rem; font-weight: 700; line-height: 1; cursor: pointer;">&times;</button>
                                </div>
                            </label>
                            <template x-if="selectedId"><small style="display: inline-flex; align-items: center; gap: 0.25rem; margin-top: 0.4rem; font-size: 0.78rem; font-weight: 700; color: #15803d;">&#10003; Patient selected</small></template>
                            

                            <div x-cloak x-show="open && !selectedId && filtered.length > 0" style="position: absolute; left: 0; right: 0; top: 100%; z-index: 50; margin-top: 0.4rem; max-height: 14.5rem; overflow-y: auto; overscroll-behavior: contain; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.75rem; box-shadow: 0 12px 28px -4px rgba(15, 23, 42, 0.16), 0 4px 10px -2px rgba(15, 23, 42, 0.08); padding: 0.35rem; scroll-padding-bottom: 0.5rem;">
                                <template x-for="p in filtered" :key="p.id">
                                    <button type="button" @click="pick(p)" style="display: flex; width: 100%; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 0.65rem 0.75rem; text-align: left; border: none; border-bottom: 1px solid #f1f5f9; border-radius: 0.5rem; background: transparent; cursor: pointer;" onmouseover="this.style.background='#f1f5f9'" onmouseout="this.style.background='transparent'">
                                        <div style="min-width: 0; flex: 1;">
                                            <div style="font-size: 0.86rem; font-weight: 700; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" x-text="p.name"></div>
                                            <div style="font-size: 0.74rem; color: #64748b; margin-top: 0.15rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace;"><span x-show="p.student_number" x-text="'Student No: ' + p.student_number + ' • '"></span><span x-text="'Patient No: ' + (p.patient_number || 'N/A')"></span></div>
                                        </div>
                                        <span style="flex-shrink: 0; font-size: 0.73rem; font-weight: 700; color: #1e293b; background: #f1f5f9; border: 1px solid #e2e8f0; padding: 0.25rem 0.65rem; border-radius: 0.45rem;">Select</span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <div style="grid-column: 1 / -1; margin-top: -0.35rem;">@error('usagePatientSearch') <small class="clinical-error">{{ $message }}</small> @enderror @error('selectedUsagePatientId') <small class="clinical-error">{{ $message }}</small> @enderror</div>
                        <label class="clinical-form-wide">Usage notes
                            <textarea wire:model="usageNotes" rows="2" maxlength="2000"></textarea>
                            @error('usageNotes') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                    </div>
                    <div class="clinical-form-actions">
                        <button class="primary-button" type="submit">Record usage</button>
                        <button class="small-outline-button" type="button" wire:click="cancelUsage" style="background-color: #fef2f2; border-color: #fecaca; color: #b91c1c; font-weight: 700;">Cancel</button>
                    </div>
                </form>
            </section>
        @endif
        @if (($lowStockSupplies ?? collect())->isNotEmpty())
            <div style="background-color: #fef9c3; border: 1.5px solid #facc15; border-left: 5px solid #eab308; border-radius: 0.85rem; padding: 0.85rem 1.15rem; margin-bottom: 1rem;">
                <p style="margin: 0; font-size: 0.86rem; font-weight: 800; color: #854d0e;">⚠️ Reorder Attention Needed ({{ $lowStockSupplies->count() }} {{ $lowStockSupplies->count() === 1 ? 'supply' : 'supplies' }} low on stock)</p>
                <p style="margin: 0.25rem 0 0; font-size: 0.8rem; color: #713f12;">Items at or below reorder threshold: <strong>{{ $lowStockSupplies->map(fn($s) => "{$s->name} ({$s->quantity_on_hand} left)")->implode(', ') }}</strong></p>
            </div>
        @endif

        <section class="directory-panel" style="overflow: visible !important;">
            <div class="panel-heading">
                <div>
                    <strong>Inventory</strong>
                    <small>Stock quantities change only through recorded restock or usage transactions.</small>
                </div>
                <span class="record-count">{{ $supplies->total() }} supplies</span>
            </div>
                    <div style="padding: 0.9rem 1.35rem; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 0.75rem; align-items: end;">
                        <label style="display: block; margin-bottom: 0;">
                            <span style="display: block; font-size: 0.75rem; font-weight: 600; color: #475569; margin-bottom: 0.3rem;">Search Item Name / Note</span>
                            <input type="text" wire:model.live.debounce.300ms="searchSupply" placeholder="Search medicine or supply..." style="width: 100%; height: 2.45rem; padding: 0 0.8rem; font-size: 0.83rem; color: #0f172a; background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 0.6rem; outline: none;">
                        </label>

                        <label style="display: block; margin-bottom: 0;">
                            <span style="display: block; font-size: 0.75rem; font-weight: 600; color: #475569; margin-bottom: 0.3rem;">Category</span>
                            <select wire:model.live="categoryFilter" style="width: 100%; height: 2.45rem; padding: 0 0.75rem; font-size: 0.83rem; color: #0f172a; background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 0.6rem; outline: none;">
                                <option value="">All Categories</option>
                                @foreach (($supplyCategories ?? []) as $catOption)
                                    <option value="{{ $catOption }}">{{ $catOption }}</option>
                                @endforeach
                            </select>
                        </label>

                        <label style="display: block; margin-bottom: 0;">
                            <span style="display: block; font-size: 0.75rem; font-weight: 600; color: #475569; margin-bottom: 0.3rem;">Expiration Status</span>
                            <select wire:model.live="expirationFilter" style="width: 100%; height: 2.45rem; padding: 0 0.75rem; font-size: 0.83rem; color: #0f172a; background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 0.6rem; outline: none;">
                                <option value="all">All Expiration Dates</option>
                                <option value="expiring_soon">Expiring Within 30 Days</option>
                                <option value="expired">Expired</option>
                                <option value="valid">Valid (30+ Days)</option>
                                <option value="no_expiry">No Expiration Date</option>
                            </select>
                        </label>

                        @if ($searchSupply !== '' || $categoryFilter !== '' || $expirationFilter !== 'all')
                            <div style="display: flex; align-items: center;">
                                <button type="button" wire:click="resetSupplyFilters" class="small-outline-button" style="height: 2.45rem; padding: 0 1rem; white-space: nowrap;">
                                    Clear Filters
                                </button>
                            </div>
                        @endif
                    </div>
            <div x-data="{
                syncTop() { this.$refs.bottomScroll.scrollLeft = this.$refs.topScroll.scrollLeft; },
                syncBottom() { this.$refs.topScroll.scrollLeft = this.$refs.bottomScroll.scrollLeft; },
                updateWidth() {
                    if (this.$refs.tbl && this.$refs.topSpacer) {
                        this.$refs.topSpacer.style.width = this.$refs.tbl.scrollWidth + 'px';
                    }
                }
            }" x-init="$nextTick(() => updateWidth())" x-on:resize.window="updateWidth()">
                {{-- Top Horizontal Scrollbar --}}
                <div x-ref="topScroll" x-on:scroll="syncTop()" style="overflow-x: auto; overflow-y: hidden; height: 14px; border-bottom: 1px solid #e2e8f0; background: #f8fafc;">
                    <div x-ref="topSpacer" style="height: 1px;"></div>
                </div>

                <div x-ref="bottomScroll" x-on:scroll="syncBottom()" class="table-scroll" role="region" aria-label="Scrollable medical supplies table" tabindex="0" style="overflow-x: auto; width: 100%; display: block; text-align: left;">
                    <table x-ref="tbl" class="w-full text-left text-sm" style="min-width: 1020px; width: 100%; margin: 0;">
                                                <thead>
                                <tr>
                                    <th class="p-3">Item Name</th>
                                    <th class="p-3">Category</th>
                                    <th class="p-3">Stock</th>
                                    <th class="p-3">Unit</th>
                                    <th class="p-3">Expiration Date</th>
                                    <th class="p-3">Status</th>
                                    <th class="p-3">Actions</th>
                                </tr>
                            </thead>
                    <tbody>
                        @forelse ($supplies as $supply)
                            @php($qty = (int) ($supply->quantity_on_hand ?? 0))
                            @php($reorder = (int) ($supply->reorder_level ?? 0))
                            <tr wire:key="medical-supply-{{ $supply->id }}" class="border-t border-slate-100">
                                <td class="p-3">
                                            <strong>{{ $supply->name }}</strong>
                                            @if (filled($supply->notes))
                                                <span style="display: block; margin-top: 0.15rem; font-size: 0.76rem; color: #64748b;">{{ $supply->notes }}</span>
                                            @endif
                                        </td>
                                        <td class="p-3" style="color: #475569;">{{ $supply->category ?: '—' }}</td>
                                        <td class="p-3">
                                            <strong>{{ $qty }}</strong>
                                            <span style="display: block; font-size: 0.72rem; color: #64748b;">Reorder at {{ $reorder }}</span>
                                        </td>
                                        <td class="p-3">{{ ucfirst((string) ($supply->unit ?: 'pieces')) }}</td>
                                        <td class="p-3">
                                            @if ($supply->expiration_date)
                                                @php($isExpired = $supply->expiration_date->isPast())
                                                @php($isExpiringSoon = ! $isExpired && $supply->expiration_date->lte(now()->addDays(30)))
                                                <span style="{{ $isExpired ? 'color: #b91c1c; font-weight: 700;' : ($isExpiringSoon ? 'color: #b45309; font-weight: 600;' : 'color: #334155;') }}">
                                                    {{ $supply->expiration_date->format('M d, Y') }}
                                                </span>
                                            @else
                                                <span style="color: #94a3b8;">—</span>
                                            @endif
                                        </td>
                                <td class="p-3">
                                    @if ($qty <= 0)
                                        <span style="display: inline-block; padding: 0.22rem 0.65rem; border-radius: 9999px; font-size: 0.72rem; font-weight: 700; background-color: #fef08a; color: #854d0e; border: 1px solid #facc15;">Out of Stock — Reorder Now</span>
                                    @elseif ($qty <= $reorder)
                                        <span style="display: inline-block; padding: 0.22rem 0.65rem; border-radius: 9999px; font-size: 0.72rem; font-weight: 700; background-color: #fef9c3; color: #854d0e; border: 1px solid #fde047;">⚠️ Low Stock — Reorder Needed</span>
                                    @else
                                        <span style="display: inline-block; padding: 0.22rem 0.65rem; border-radius: 9999px; font-size: 0.72rem; font-weight: 700; background-color: #dcfce7; color: #166534; border: 1px solid #86efac;">✓ Stock Okay</span>
                                    @endif
                                </td>
                                <td class="p-3" style="white-space: nowrap;"><div style="display: inline-flex; align-items: center; gap: 0.35rem; flex-wrap: nowrap;">
                                        <button class="small-outline-button" type="button" wire:click="editSupply({{ $supply->id }})" @click="setTimeout(() => document.getElementById('supply-form-panel')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 120)">Edit</button>
                                        <button class="small-outline-button" type="button" wire:click="prepareRestock({{ $supply->id }})" @click="setTimeout(() => document.getElementById('supply-restock-panel')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 120)">Restock</button>
                                        <button class="small-outline-button" type="button" wire:click="prepareUsage({{ $supply->id }})" @click="setTimeout(() => document.getElementById('supply-usage-panel')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 120)">Use</button>
                                        <button class="small-outline-button" type="button" wire:click="showHistory({{ $supply->id }})" @click="setTimeout(() => document.getElementById('supply-history-panel')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 120)">History</button>
                                    </div></td>
                            </tr>
                        @empty
                            <tr><td class="p-4 text-slate-500" colspan="7">No medical supplies have been added.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('livewire.partials.clean-pagination', ['paginator' => $supplies, 'label' => 'supplies'])
        </section>
        @if ($historySupply)
            <section id="supply-history-panel" style="scroll-margin-top: 1.5rem; margin-top: 2rem; margin-bottom: 3.5rem; overflow: visible !important;" class="directory-panel">
                <div class="panel-heading" style="display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; padding-bottom: 0.95rem; border-bottom: 1px solid #e2e8f0;">
                    <div>
                        <strong style="font-size: 1.05rem; color: #0f172a;">{{ $historySupply->name }} transaction history</strong>
                        <small style="display: block; color: #64748b; margin-top: 0.2rem;">Restock and usage entries are retained for stock accountability (5 per page).</small>
                    </div>
                    <div style="display: flex; align-items: center; gap: 0.55rem; flex-wrap: wrap;">
                        <span style="font-size: 0.8rem; font-weight: 700; color: #15803d; background: #f0fdf4; border: 1px solid #bbf7cd; padding: 0.3rem 0.8rem; border-radius: 9999px;">Remaining stock: {{ $historySupply->quantity_on_hand }}</span>
                        <span class="record-count">{{ $transactions->total() }} entries</span>
                        <button type="button" wire:click="closeHistory" class="small-outline-button" style="background-color: #fef2f2; border-color: #fecaca; color: #b91c1c; font-weight: 700;">Close</button>
                    </div>
                </div>

                <div style="margin-top: 1.15rem; padding: 1rem 1.15rem; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 0.85rem; display: grid; grid-template-columns: minmax(150px, 175px) minmax(150px, 175px) 1fr auto; gap: 0.85rem; align-items: end;">
                    <label style="display: block; margin-bottom: 0;">
                        <span style="display: block; font-size: 0.78rem; font-weight: 600; color: #334155; margin-bottom: 0.35rem;">From date</span>
                        <input type="date" wire:model.live="historyFromDate" style="width: 100%; height: 2.6rem; padding: 0 0.75rem; font-size: 0.84rem; color: #0f172a; background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 0.65rem; outline: none;">
                    </label>
                    <label style="display: block; margin-bottom: 0;">
                        <span style="display: block; font-size: 0.78rem; font-weight: 600; color: #334155; margin-bottom: 0.35rem;">To date</span>
                        <input type="date" wire:model.live="historyToDate" style="width: 100%; height: 2.6rem; padding: 0 0.75rem; font-size: 0.84rem; color: #0f172a; background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 0.65rem; outline: none;">
                    </label>
                    <label style="display: block; margin-bottom: 0;">
                        <span style="display: block; font-size: 0.78rem; font-weight: 600; color: #334155; margin-bottom: 0.35rem;">Patient name, student number, or patient number</span>
                        <input type="text" wire:model.live.debounce.300ms="historyPatientSearch" placeholder="Search patient name, student no., or patient no..." style="width: 100%; height: 2.6rem; padding: 0 0.85rem; font-size: 0.84rem; color: #0f172a; background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 0.65rem; outline: none;">
                    </label>
                    <div style="display: flex; align-items: center; gap: 0.5rem;">
                        @if ($historyFromDate !== '' || $historyToDate !== '' || trim($historyPatientSearch) !== '')
                            <button type="button" wire:click="resetHistoryFilters" class="small-outline-button" style="height: 2.6rem; padding: 0 0.9rem; white-space: nowrap;">Reset</button>
                        @endif
                        <button type="button" wire:click="downloadHistoryReport" class="small-outline-button" style="height: 2.6rem; padding: 0 1rem; background-color: #f0fdf4; border-color: #86efac; color: #166534; font-weight: 700; white-space: nowrap;">Download report</button>
                    </div>
                </div>

                <div class="clinical-form" style="display: flex; flex-direction: column; gap: 0.85rem; margin-top: 1.25rem;">
                    @forelse ($transactions as $transaction)
                        <article wire:key="supply-transaction-{{ $transaction->id }}" style="padding: 0.95rem 1.1rem; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 0.8rem;">
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; flex-wrap: wrap;">
                                @php($isRestock = $transaction->movement_type === 'restock')
                                <div style="display: inline-flex; align-items: center; gap: 0.5rem;">
                                    <span style="font-size: 0.78rem; font-weight: 700; padding: 0.22rem 0.65rem; border-radius: 9999px; {{ $isRestock ? 'background-color: #f0fdf4; color: #15803d; border: 1px solid #bbf7cd;' : 'background-color: #fef2f2; color: #b91c1c; border: 1px solid #fecaca;' }}">
                                        {{ ucfirst($transaction->movement_type) }} ({{ $isRestock ? '+' : '-' }}{{ $transaction->quantity }})
                                    </span>
                                </div>
                                @if (isset($balanceByTransactionId[$transaction->id]))
                                    @php($bal = $balanceByTransactionId[$transaction->id])
                                    <span style="font-size: 0.78rem; font-weight: 700; color: #1e293b; background: #ffffff; border: 1px solid #cbd5e1; padding: 0.22rem 0.65rem; border-radius: 9999px;">
                                        {{ $bal['before'] }} &rarr; {{ $bal['after'] }} <span style="color: #15803d;">(Remaining: {{ $bal['after'] }})</span>
                                    </span>
                                @endif
                            </div>
                            <p style="margin: 0.35rem 0 0; font-size: 0.82rem; color: #475569;">{{ $transaction->created_at->format('M j, Y g:i A') }}{{ $transaction->recordedBy ? ' - ' . $transaction->recordedBy->name : '' }}</p>
                            @if ($transaction->patient)
                                <div style="margin-top: 0.45rem; display: inline-flex; align-items: center; flex-wrap: wrap; gap: 0.35rem; background-color: #eff6ff; border: 1px solid #dbeafe; color: #1e3a8a; font-size: 0.8rem; font-weight: 600; padding: 0.3rem 0.65rem; border-radius: 0.5rem;">
                                    <span style="color: #3b82f6; font-weight: 700;">Patient:</span>
                                    <span style="font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: #1e293b;">{{ $transaction->patient->patient_number }}</span>
                                    @if ($transaction->patient->student_number)
                                        <span style="color: #93c5fd;">&bull;</span>
                                        <span>Student No: {{ $transaction->patient->student_number }}</span>
                                    @endif
                                    <span style="color: #93c5fd;">&bull;</span>
                                    <span style="color: #0f172a; font-weight: 700;">{{ $transaction->patient->full_name }}</span>
                                </div>
                            @endif
                            @if ($transaction->notes)
                                <p style="margin: 0.35rem 0 0; font-size: 0.82rem; color: #64748b;">{{ $transaction->notes }}</p>
                            @endif
                        </article>
                    @empty
                        <p style="color: #64748b; font-size: 0.88rem; padding: 0.75rem 0;">No transaction history matches the selected filters.</p>
                    @endforelse
                    <div style="margin-top: 0.4rem;">
                        @include('livewire.partials.clean-pagination', ['paginator' => $transactions, 'label' => 'transactions'])
                    </div>
                </div>
            </section>
        @endif
    </main>
</div>