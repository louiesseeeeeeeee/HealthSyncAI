<div class="healthsync-dashboard">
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
        @if (session()->has('status')) <p class="clinical-notice" role="status">{{ session('status') }}</p> @endif
        @if ($patientFilter)
            <p class="clinical-notice">
                <a href="{{ route('prescriptions') }}">View all prescription records</a>
            </p>
        @endif
        @if ($showForm)
            <section class="directory-panel clinical-form-panel">
                <div class="panel-heading"><strong>{{ $editingPrescriptionId ? 'Edit prescription' : 'New prescription record' }}</strong><button type="button" wire:click="cancelForm" class="small-outline-button destructive-action">Close</button></div>
                <form wire:submit="savePrescription" class="clinical-form">
                    <div class="clinical-form-grid">
                        <label>Patient
                            <select wire:model.live="patientId" required><option value="">Select patient</option>@foreach ($patients as $patient)<option value="{{ $patient->id }}">{{ $patient->patient_number }} — {{ $patient->full_name }}</option>@endforeach</select>
                            @error('patientId') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Related appointment
                            <select wire:model="appointmentId"><option value="">No appointment linked</option>@foreach ($appointments as $appointment)<option value="{{ $appointment->id }}">{{ $appointment->appointment_code }} — {{ $appointment->scheduled_at->format('M d, Y h:i A') }}</option>@endforeach</select>
                            @error('appointmentId') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Medication<input wire:model="medication" maxlength="150" required>@error('medication') <small class="clinical-error">{{ $message }}</small> @enderror</label>
                        <label>Issued at<input type="datetime-local" wire:model="issuedAt" required>@error('issuedAt') <small class="clinical-error">{{ $message }}</small> @enderror</label>
                        <label class="clinical-form-wide">Assessment<textarea wire:model="assessment" rows="3" maxlength="5000"></textarea>@error('assessment') <small class="clinical-error">{{ $message }}</small> @enderror</label>
                        <label class="clinical-form-wide">Intervention<textarea wire:model="intervention" rows="3" maxlength="5000"></textarea>@error('intervention') <small class="clinical-error">{{ $message }}</small> @enderror</label>
                    </div>
                    <div class="clinical-form-actions"><button type="submit" class="primary-button">Save prescription</button><button type="button" wire:click="cancelForm" class="small-outline-button destructive-action">Cancel</button></div>
                </form>
            </section>
        @endif
        @if ($dispensingPrescriptionId)
            <section class="directory-panel">
                <div class="panel-heading">
                    <div>
                        <strong>Record supplies provided</strong>
                        <small>Select each supply and enter the actual quantity given to the patient.</small>
                    </div>
                    <button type="button" class="small-outline-button" wire:click="cancelSupplyDispense">Close</button>
                </div>
                @error('dispensingPrescriptionId') <p class="clinical-error mb-3">{{ $message }}</p> @enderror
                @if ($medicalSupplies->isEmpty())
                    <p class="clinical-notice">No active medical supplies are configured. Add or activate supplies in Medical Supplies before dispensing.</p>
                @else
                    <form wire:submit="dispenseSupplies" class="clinical-form">
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[640px] text-left text-sm">
                                <thead>
                                    <tr>
                                        <th class="p-3">Provided</th>
                                        <th class="p-3">Supply</th>
                                        <th class="p-3">Available</th>
                                        <th class="p-3">Actual quantity</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($medicalSupplies as $supply)
                                        <tr wire:key="dispense-supply-{{ $supply->id }}" class="border-t border-slate-100">
                                            <td class="p-3">
                                                <input type="checkbox" wire:model="dispenseSupplyIds" value="{{ $supply->id }}" aria-label="Mark {{ $supply->name }} as provided">
                                            </td>
                                            <td class="p-3">{{ $supply->name }}</td>
                                            <td class="p-3">{{ $supply->quantity_on_hand }} {{ $supply->unit }}</td>
                                            <td class="p-3">
                                                <input type="number" wire:model="dispenseQuantities.{{ $supply->id }}" min="1" max="1000000" inputmode="numeric" placeholder="Enter quantity">
                                                @error("dispenseQuantities.{$supply->id}") <small class="clinical-error">{{ $message }}</small> @enderror
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @error('dispenseSupplyIds') <small class="clinical-error">{{ $message }}</small> @enderror
                        <p class="text-sm text-slate-600">Inventory is deducted only after you confirm this checklist. Repeated submissions do not create a second active dispensing record.</p>
                        <div class="clinical-form-actions">
                            <button type="submit" class="primary-button">Confirm dispensing</button>
                            <button type="button" wire:click="cancelSupplyDispense" class="small-outline-button">Cancel</button>
                        </div>
                    </form>
                @endif
            </section>
        @endif
        <div class="filter-bar"><input wire:model.live.debounce.300ms="search" type="search" class="filter-select" placeholder="Search medication or patient"></div>
        <section class="directory-panel">
            <div class="panel-heading"><div><strong>Prescription records</strong><small>Access restricted to approved clinic staff.</small></div><span class="record-count">{{ $prescriptions->total() }} records</span></div>
            <div class="table-scroll">
                <table class="health-table">
                    <thead><tr><th>ISSUED</th><th>PATIENT</th><th>MEDICATION</th><th>ASSESSMENT / INTERVENTION</th><th>PRESCRIBED BY</th><th>ACTIONS</th></tr></thead>
                    <tbody>
                        @forelse ($prescriptions as $prescription)
                            <tr wire:key="prescription-{{ $prescription->id }}">
                                <td>{{ $prescription->issued_at->format('M d, Y') }}</td>
                                <td>{{ $prescription->patient->patient_number }} — {{ $prescription->patient->full_name }}</td>
                                <td><strong>{{ $prescription->medication }}</strong></td>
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
                                <td>
                                    @php($activeDispense = $prescription->medicalSupplyDispenses->first(fn ($dispense) => $dispense->reversal_of_dispense_id === null && $dispense->reversal === null))
                                    <div class="flex flex-wrap gap-2">
                                        <button type="button" wire:click="editPrescription({{ $prescription->id }})" class="small-outline-button">Edit</button>
                                        @if ($activeDispense)
                                            <span class="text-xs text-emerald-700">Supplies recorded as provided</span>
                                        @else
                                            <button type="button" wire:click="openSupplyDispense({{ $prescription->id }})" class="small-outline-button">Record supplies provided</button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6">No prescription records found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $prescriptions->links() }}</div>
        </section>
    </main>
</div>
