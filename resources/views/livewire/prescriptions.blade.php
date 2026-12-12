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
        <div class="filter-bar"><input wire:model.live.debounce.300ms="search" type="search" class="filter-select" placeholder="Search medication or patient"></div>
        <section class="directory-panel">
            <div class="panel-heading"><div><strong>Prescription records</strong><small>Access restricted to approved clinic staff.</small></div><span class="record-count">{{ $prescriptions->total() }} records</span></div>
            <div class="table-scroll" role="region" aria-label="Scrollable prescriptions table" tabindex="0">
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
                                <td><button type="button" wire:click="editPrescription({{ $prescription->id }})" class="small-outline-button">Edit</button></td>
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
