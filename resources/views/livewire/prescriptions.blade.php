<div class="healthsync-dashboard">
    <style>.no-spin-qty::-webkit-outer-spin-button,.no-spin-qty::-webkit-inner-spin-button{-webkit-appearance:none;margin:0;}.no-spin-qty{-moz-appearance:textfield;appearance:textfield;}</style>
    @include('livewire.partials.clinical-navigation', ['active' => 'prescriptions'])
    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Clinic / Prescription records'])

        <div class="page-heading">
            <div>
                <h2>Prescription records</h2>
                <p>
                    @if ($patientFilter)
                        Showing prescriptions for the selected patient.
                    @else
                        Authorized clinic workspace for maintaining patient-linked prescription records.
                    @endif
                </p>
            </div>
            <button type="button" class="primary-button" wire:click="openForm">Add prescription</button>
        </div>
    @include('livewire.partials.ai-category-overview', [
            'title' => 'Official Clinic Prescription & Medication Log',
            'summary' => 'Here is where Physicians and Dentists issue and maintain patient-linked prescriptions, dosage instructions, and clinical interventions following a consultation.',
            'details' => "Every prescription stays linked to the patient's master record and consultation history for safe clinical tracking.",
        ])

        @if (session()->has('status'))
            <div
                wire:key="status-{{ md5((string) session('status') . microtime(true)) }}"
                x-data="{ show: true }"
                x-init="setTimeout(() => show = false, 4000)"
                x-show="show"
                x-transition.opacity.duration.300ms
                role="status"
                style="position: fixed; top: 1.25rem; right: 1.5rem; z-index: 9999; display: flex; align-items: center; gap: 0.75rem; max-width: 28rem; background: #f0f9ff; color: #0c2a47; border: 1px solid #7dd3fc; border-radius: 0.85rem; padding: 0.85rem 1.15rem; box-shadow: 0 12px 28px -4px rgba(15, 23, 42, 0.12), 0 4px 10px -2px rgba(15, 23, 42, 0.06); font-size: 0.85rem; font-weight: 600;"
            >
                <span style="width: 8px; height: 8px; border-radius: 9999px; background: #0284c7; flex-shrink: 0;"></span>
                <span style="flex: 1; line-height: 1.45;">{{ session('status') }}</span>
                <button type="button" @click="show = false" aria-label="Dismiss notification" style="display: inline-flex; align-items: center; justify-content: center; width: 1.5rem; height: 1.5rem; background: transparent; border: none; border-radius: 0.4rem; color: #075985; font-size: 1.1rem; line-height: 1; cursor: pointer; flex-shrink: 0;">&times;</button>
            </div>
        @endif
        @if ($patientFilter)
            <p class="clinical-notice">
                <a href="{{ route('prescriptions') }}">View all prescription records</a>
            </p>
        @endif
        @if ($showForm)
            @php
                $patientOptions = ($patients ?? collect())->map(fn ($p) => [
                    'id' => $p->id,
                    'label' => $p->patient_number . ' — ' . $p->full_name,
                    'name' => $p->full_name,
                    'patient_number' => (string) ($p->patient_number ?? ''),
                    'student_number' => (string) ($p->student_number ?? ''),
                ])->values();

                $supplyOptions = ($activeSupplies ?? collect())->map(fn ($s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'stock' => (int) $s->quantity_on_hand,
                ])->values();
            @endphp
            <section id="prescription-form-panel" style="scroll-margin-top: 1.5rem; margin-bottom: 1.5rem; overflow: visible !important;" class="directory-panel clinical-form-panel">
                <div class="panel-heading" style="display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding-bottom: 0.85rem; border-bottom: 1px solid #e2e8f0;">
                    <div>
                        <strong style="font-size: 1.05rem; color: #0f172a;">{{ $editingPrescriptionId ? 'Edit prescription' : 'New prescription record' }}</strong>
                        <small style="display: block; color: #64748b; margin-top: 0.15rem;">Review or update medication details, assessment, and clinical intervention.</small>
                    </div>
                </div>
                <form x-data="{ handedList: @js($handedSupplies ?? []) }" @submit.prevent="$wire.savePrescription(JSON.stringify(handedList))" class="clinical-form" style="margin-top: 1rem; overflow: visible !important;">
                    <div class="clinical-form-grid" style="gap: 1rem; overflow: visible !important;">
                                                <div
                            x-data="{
                                open: false,
                                selectedId: @entangle('patientId').live,
                                options: @js($patientOptions),
                                query: '',
                                init() {
                                    const found = this.options.find(o => o.id == this.selectedId);
                                    if (found) this.query = found.label;
                                    this.$watch('selectedId', val => {
                                        const match = this.options.find(o => o.id == val);
                                        this.query = match ? match.label : '';
                                    });
                                },
                                get filtered() {
                                    const q = (this.query || '').toLowerCase().trim();
                                    if (!q) return this.options.slice(0, 10);
                                    return this.options.filter(o => o.label.toLowerCase().includes(q) || o.student_number.toLowerCase().includes(q)).slice(0, 10);
                                },
                                select(opt) {
                                    this.selectedId = opt.id;
                                    this.query = opt.label;
                                    this.open = false;
                                },
                                clear() {
                                    this.selectedId = null;
                                    this.query = '';
                                    this.open = true;
                                }
                            }"
                            @click.outside="open = false"
                            style="position: relative;"
                        >
                            <label style="display: block; margin-bottom: 0;">
                                <span style="display: block; font-size: 0.84rem; font-weight: 600; color: #1e293b; margin-bottom: 0.35rem;">Patient <strong style="color: #dc2626;">*</strong></span>
                                <div style="position: relative; display: flex; align-items: center;">
                                    <input type="text" x-model="query" @focus="open = true" @input="open = true; if (selectedId) selectedId = null;" placeholder="Search patient name, student no., or patient no..." autocomplete="off" required style="width: 100%; height: 2.7rem; padding: 0 2.4rem 0 0.9rem; font-size: 0.875rem; color: #0f172a; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.65rem; outline: none;">
                                    <button x-cloak x-show="(query || '').length > 0" type="button" @click="clear()" title="Clear patient" style="position: absolute; right: 0.65rem; display: inline-flex; align-items: center; justify-content: center; width: 1.4rem; height: 1.4rem; background: #e2e8f0; color: #334155; border: none; border-radius: 9999px; font-size: 0.8rem; font-weight: 700; cursor: pointer;">&times;</button>
                                </div>
                            </label>
                            @error('patientId') <small class="clinical-error">{{ $message }}</small> @enderror

                            <div x-cloak x-show="open && filtered.length > 0" style="position: absolute; left: 0; right: 0; top: 100%; z-index: 60; margin-top: 0.35rem; max-height: 14.5rem; overflow-y: auto; overscroll-behavior: contain; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.75rem; box-shadow: 0 12px 28px -4px rgba(15, 23, 42, 0.16), 0 4px 10px -2px rgba(15, 23, 42, 0.08); padding: 0.35rem;">
                                <template x-for="opt in filtered" :key="opt.id">
                                    <button type="button" @click="select(opt)" style="display: flex; width: 100%; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 0.6rem 0.75rem; text-align: left; border: none; border-bottom: 1px solid #f1f5f9; border-radius: 0.5rem; background: transparent; cursor: pointer;" onmouseover="this.style.background='#f1f5f9'" onmouseout="this.style.background='transparent'">
                                        <div style="min-width: 0; flex: 1;">
                                            <div style="font-size: 0.85rem; font-weight: 700; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" x-text="opt.name"></div>
                                            <div style="font-size: 0.73rem; color: #64748b; margin-top: 0.1rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace;">
                                                <span x-show="opt.student_number" x-text="'Student No: ' + opt.student_number + ' • '"></span>
                                                <span x-text="opt.patient_number"></span>
                                            </div>
                                        </div>
                                        <span style="flex-shrink: 0; font-size: 0.72rem; font-weight: 700; color: #1e293b; background: #f1f5f9; border: 1px solid #e2e8f0; padding: 0.22rem 0.6rem; border-radius: 0.45rem;" x-text="selectedId == opt.id ? 'Selected' : 'Select'"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                        <label style="display: block; margin-bottom: 0;">
                            <span style="display: block; font-size: 0.84rem; font-weight: 600; color: #1e293b; margin-bottom: 0.35rem;">Related appointment</span>
                            <select wire:model="appointmentId" style="width: 100%; height: 2.7rem; padding: 0 0.85rem; font-size: 0.875rem; color: #0f172a; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.65rem; outline: none;">
                                <option value="">No appointment linked</option>
                                @foreach ($appointments as $appointment)
                                    <option value="{{ $appointment->id }}">{{ $appointment->appointment_code }} — {{ $appointment->scheduled_at->format('M d, Y h:i A') }}</option>
                                @endforeach
                            </select>
                            @error('appointmentId') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label style="display: block; margin-bottom: 0;">
                            <span style="display: block; font-size: 0.84rem; font-weight: 600; color: #1e293b; margin-bottom: 0.35rem;">Medication <strong style="color: #dc2626;">*</strong></span>
                            <input wire:model="medication" maxlength="150" required style="width: 100%; height: 2.7rem; padding: 0 0.9rem; font-size: 0.875rem; color: #0f172a; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.65rem; outline: none;">
                            @error('medication') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label style="display: block; margin-bottom: 0;">
                            <span style="display: block; font-size: 0.84rem; font-weight: 600; color: #1e293b; margin-bottom: 0.35rem;">Issued at <strong style="color: #dc2626;">*</strong></span>
                            <input type="datetime-local" wire:model="issuedAt" required style="width: 100%; height: 2.7rem; padding: 0 0.9rem; font-size: 0.875rem; color: #0f172a; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.65rem; outline: none;">
                            @error('issuedAt') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                                                                                                <div
                            x-data="{
                                open: false,
                                query: '',
                                supplies: @js($supplyOptions),
                                get filtered() {
                                    const q = (this.query || '').toLowerCase().trim();
                                    if (!q) return this.supplies;
                                    return this.supplies.filter(s => s.name.toLowerCase().includes(q));
                                },
                                isPicked(id) {
                                    return handedList.some(item => item.supply_id == id);
                                },
                                addSupply(s) {
                                    if (s.stock <= 0) return;
                                    const existing = handedList.find(item => item.supply_id == s.id);
                                    if (existing) {
                                        if (existing.quantity < s.stock) existing.quantity = Number(existing.quantity) + 1;
                                    } else {
                                        handedList = [...handedList, { supply_id: s.id, name: s.name, stock: s.stock, quantity: 1 }];
                                    }
                                    this.query = '';
                                    this.open = false;
                                },
                                removeSupply(index) {
                                    handedList = handedList.filter((_, i) => i !== index);
                                }
                            }"
                            @click.outside="open = false"
                            class="clinical-form-wide"
                            style="padding: 1rem 1.1rem; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 0.8rem; overflow: visible !important;"
                        >
                            <div style="margin-bottom: 0.7rem;">
                                <strong style="display: block; font-size: 0.86rem; color: #0f172a;">Clinic supplies handed to patient (optional)</strong>
                                <small style="display: block; font-size: 0.77rem; color: #64748b; margin-top: 0.1rem;">Click the box below to add 1 or more different supplies dispensed by the physician, dentist, or nurse.</small>
                            </div>

                            <div style="position: relative;">
                                <div style="position: relative; display: flex; align-items: center;">
                                    <input type="text" x-model="query" @focus="open = true" @click="open = true" @input="open = true" placeholder="Click or type to add clinic supply..." autocomplete="off" style="width: 100%; height: 2.65rem; padding: 0 2.3rem 0 0.9rem; font-size: 0.86rem; color: #0f172a; background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 0.65rem; outline: none;">
                                    <button x-cloak x-show="(query || '').length > 0" type="button" @click="query = ''" title="Clear search" style="position: absolute; right: 0.65rem; display: inline-flex; align-items: center; justify-content: center; width: 1.35rem; height: 1.35rem; background: #e2e8f0; color: #334155; border: none; border-radius: 9999px; font-size: 0.78rem; font-weight: 700; cursor: pointer;">&times;</button>
                                </div>

                                <div x-cloak x-show="open && filtered.length > 0" style="position: absolute; left: 0; right: 0; top: 100%; z-index: 60; margin-top: 0.35rem; max-height: 14rem; overflow-y: auto; overscroll-behavior: contain; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.75rem; box-shadow: 0 12px 28px -4px rgba(15, 23, 42, 0.16); padding: 0.35rem; display: flex; flex-direction: column; gap: 0.2rem;">
                                    <template x-for="s in filtered" :key="s.id">
                                        <button type="button" @click="addSupply(s)" :disabled="s.stock <= 0" :style="'display: flex; width: 100%; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 0.55rem 0.75rem; text-align: left; border: none; border-bottom: 1px solid #f1f5f9; border-radius: 0.5rem; background: transparent; ' + (s.stock <= 0 ? 'opacity: 0.5; cursor: not-allowed;' : 'cursor: pointer;')" onmouseover="if(!this.disabled) this.style.background='#f1f5f9'" onmouseout="this.style.background='transparent'">
                                            <span style="font-size: 0.85rem; font-weight: 600; color: #0f172a;" x-text="s.name"></span>
                                            <div style="display: inline-flex; align-items: center; gap: 0.45rem; flex-shrink: 0;">
                                                <span x-show="isPicked(s.id)" style="font-size: 0.7rem; font-weight: 700; padding: 0.16rem 0.5rem; border-radius: 9999px; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe;">Added</span>
                                                <span :style="'font-size: 0.72rem; font-weight: 700; padding: 0.18rem 0.55rem; border-radius: 9999px; ' + (s.stock > 0 ? 'background: #f0fdf4; color: #15803d; border: 1px solid #bbf7cd;' : 'background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca;')" x-text="s.stock > 0 ? (s.stock + ' available') : 'Out of stock'"></span>
                                            </div>
                                        </button>
                                    </template>
                                </div>
                            </div>

                            <div x-cloak x-show="handedList.length > 0" style="margin-top: 1rem; display: flex; flex-direction: column; gap: 0.85rem;">
                                <div style="font-size: 0.76rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #475569;">
                                    Selected supplies to hand over (<span x-text="handedList.length"></span>)
                                </div>
                                                                <template x-for="(item, idx) in handedList" :key="item.supply_id">
                                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; padding: 0.8rem 1rem; margin-bottom: 0.65rem; background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 0.75rem; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);">
                                        <div style="min-width: 0; flex: 1;">
                                            <strong style="display: block; font-size: 0.88rem; color: #0f172a;" x-text="item.name"></strong>
                                            <small style="display: block; font-size: 0.75rem; color: #64748b; margin-top: 0.1rem;" x-text="'Available in stock: ' + item.stock"></small>
                                        </div>
                                        <div style="display: inline-flex; align-items: center; gap: 0.6rem; flex-shrink: 0;">
                                            <div style="display: inline-flex; align-items: center; border: 1.5px solid #cbd5e1; border-radius: 0.55rem; background: #f8fafc; overflow: hidden; height: 2.2rem;">
                                                <button type="button" @click="if (item.quantity > 1) item.quantity = Number(item.quantity) - 1" :disabled="item.quantity <= 1" aria-label="Decrease quantity" style="width: 2rem; height: 100%; border: none; background: transparent; color: #334155; font-size: 1rem; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; justify-content: center;">&minus;</button>
                                                <input type="number" x-model.number="item.quantity" min="1" :max="item.stock" required class="no-spin-qty" aria-label="Quantity" style="width: 2.75rem; height: 100%; margin: 0; padding: 0; border: none; border-left: 1px solid #cbd5e1; border-right: 1px solid #cbd5e1; border-radius: 0; background: #ffffff; font-size: 0.86rem; font-weight: 700; line-height: 2.2rem; color: #0f172a; text-align: center; box-sizing: border-box;">
                                                <button type="button" @click="if (item.quantity < item.stock) item.quantity = Number(item.quantity) + 1" :disabled="item.quantity >= item.stock" aria-label="Increase quantity" style="width: 2rem; height: 100%; border: none; background: transparent; color: #334155; font-size: 1rem; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; justify-content: center;">+</button>
                                            </div>
                                            <button type="button" @click="removeSupply(idx)" title="Remove supply" style="display: inline-flex; align-items: center; justify-content: center; height: 2.2rem; margin: 0; padding: 0 0.75rem; background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; border-radius: 0.55rem; font-size: 0.78rem; font-weight: 700; cursor: pointer; white-space: nowrap;">Remove</button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                            @error('handedSupplies.*') <small class="clinical-error" style="display: block; margin-top: 0.4rem;">{{ $message }}</small> @enderror
                        </div>

                        <label class="clinical-form-wide" style="display: block; margin-bottom: 0;">
                            <span style="display: block; font-size: 0.84rem; font-weight: 600; color: #1e293b; margin-bottom: 0.35rem;">Assessment</span>
                            <textarea wire:model="assessment" rows="3" maxlength="5000" style="width: 100%; padding: 0.65rem 0.9rem; font-size: 0.875rem; color: #0f172a; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.65rem; outline: none;"></textarea>
                            @error('assessment') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label class="clinical-form-wide" style="display: block; margin-bottom: 0;">
                            <span style="display: block; font-size: 0.84rem; font-weight: 600; color: #1e293b; margin-bottom: 0.35rem;">Intervention</span>
                            <textarea wire:model="intervention" rows="3" maxlength="5000" style="width: 100%; padding: 0.65rem 0.9rem; font-size: 0.875rem; color: #0f172a; background: #ffffff; border: 1.5px solid #94a3b8; border-radius: 0.65rem; outline: none;"></textarea>
                            @error('intervention') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                    </div>
                    <div class="clinical-form-actions" style="margin-top: 1rem;">
                        <button type="submit" class="primary-button">Save prescription</button>
                        <button type="button" wire:click="cancelForm" class="small-outline-button" style="background-color: #fef2f2; border-color: #fecaca; color: #b91c1c; font-weight: 700;">Cancel</button>
                    </div>
                </form>
            </section>
        @endif
        <div style="margin: 0 0 1.25rem;">
            <div style="position: relative; display: flex; align-items: center; width: 100%;">
                <span aria-hidden="true" style="position: absolute; left: 0.95rem; color: #64748b; font-size: 1rem; pointer-events: none; line-height: 1;">&#8981;</span>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search medication or patient" style="width: 100%; height: 2.85rem; padding: 0 2.5rem; font-size: 0.88rem; color: #0f172a; background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 0.75rem; outline: none; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);">
                @if (filled($search))
                    <button type="button" wire:click="$set('search', '')" title="Clear search" style="position: absolute; right: 0.75rem; display: inline-flex; align-items: center; justify-content: center; width: 1.45rem; height: 1.45rem; background: #e2e8f0; color: #334155; border: none; border-radius: 9999px; font-size: 0.85rem; font-weight: 700; cursor: pointer;">&times;</button>
                @endif
            </div>
        </div>
        <section class="directory-panel">
            <div class="panel-heading"><div><strong>Prescription records</strong><small>Access restricted to approved clinic staff.</small></div><span class="record-count">{{ $prescriptions->total() }} records</span></div>
            <div class="table-scroll" style="overflow-x: visible;" role="region" aria-label="Prescriptions table" tabindex="0">
                <table class="health-table" style="min-width: 0; width: 100%;">
                    <thead><tr><th>ISSUED</th><th>PATIENT</th><th>MEDICATION</th><th>SUPPLIES HANDED</th><th style="min-width: 240px; width: 32%;">ASSESSMENT / INTERVENTION</th><th>PRESCRIBED BY</th><th>ACTIONS</th></tr></thead>
                    <tbody>
                        @forelse ($prescriptions as $prescription)
                            <tr wire:key="prescription-{{ $prescription->id }}">
                                <td>{{ $prescription->issued_at->format('M d, Y') }}</td>
                                <td>{{ $prescription->patient->patient_number }} — {{ $prescription->patient->full_name }}</td>
                                <td><strong>{{ $prescription->medication }}</strong></td>
                                <td>
                                    @php($handedItems = is_array($prescription->handed_supplies) ? $prescription->handed_supplies : [])
                                    @if (count($handedItems) > 0)
                                        <div style="display: flex; flex-wrap: wrap; gap: 0.35rem;">
                                            @foreach ($handedItems as $hItem)
                                                <span style="display: inline-flex; align-items: center; gap: 0.3rem; font-size: 0.74rem; font-weight: 700; padding: 0.2rem 0.55rem; border-radius: 9999px; background-color: #f0fdf4; border: 1px solid #bbf7cd; color: #15803d;">
                                                    {{ $hItem['name'] ?? 'Supply' }} &times; {{ $hItem['quantity'] ?? 1 }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @else
                                        <span style="color: #94a3b8;">None</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($prescription->assessment)
                                        <small class="block"><strong>Assessment:</strong> {{ $prescription->assessment }}</small>
                                    @elseif ($prescription->instructions)
                                        <small class="block"><strong>Legacy instructions:</strong> {{ $prescription->instructions }}</small>
                                    @endif
                                    @if ($prescription->intervention)
                                        <small class="block"><strong>Intervention:</strong> {{ $prescription->intervention }}</small>
                                    @endif
                                    @if (! $prescription->assessment && ! $prescription->intervention && ! $prescription->instructions)
                                        <span>—</span>
                                    @endif
                                </td>
                                <td>{{ $prescription->prescribedBy->name }}</td>
                                <td><button type="button" wire:click="editPrescription({{ $prescription->id }})" @click="setTimeout(() => document.getElementById('prescription-form-panel')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 120)" class="small-outline-button">Edit</button></td>
                            </tr>
                        @empty
                            <tr><td colspan="7">No prescription records found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('livewire.partials.clean-pagination', ['paginator' => $prescriptions, 'label' => 'prescriptions'])
        </section>
            <div style="height: 4.5rem;" aria-hidden="true"></div>
    </main>
</div>
