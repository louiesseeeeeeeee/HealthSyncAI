<div class="healthsync-dashboard">
    @include('livewire.partials.clinical-navigation', ['active' => 'medical-records'])

    <main class="main-content medical-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Clinic / Patient records'])

        <div class="page-heading">
            <div>
                <h2>Medical Records</h2>
                <p>Full clinical summary of clinic consultations, assessments, and treatments done per patient visit.</p>
            </div>
            <div class="heading-actions">
                <span class="record-count">{{ $recordCount }} records</span>
                <button class="primary-button" type="button" wire:click="openForm">Add Medical Record</button>
            </div>
</div>


    @include('livewire.partials.ai-category-overview', [
            'title' => 'Clinical Consultation & Visit Summary Log (SOAP Notes)
    ',
            'summary' => 'Here is the complete visit-by-visit summary of clinic consultations, examinations, and treatments done per patient encounter. Physicians, Dentists, and Clinic Staff document Subjective, Objective, Assessment, and Plan (SOAP) notes linked to each visit.',
            'details' => 'Live records status: ' . $recordCount . ' completed consultation summaries logged.',
        ])

        @if (session()->has('status'))
            <div x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms><div wire:key="status-{{ md5((string) session('status') . microtime(true)) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms><p class="clinical-notice" role="status">{{ session('status') }}</p></div></div>
        @endif

        @if ($showForm)
            <section class="directory-panel clinical-form-panel">
                <div class="panel-heading">
                    <strong>{{ $editingRecordId ? 'Edit Medical Record' : 'New Medical Record' }}</strong>
                    <button class="small-outline-button destructive-action" type="button" wire:click="cancelForm">Close</button>
                <form class="clinical-form" wire:submit="saveRecord">
                    <div class="clinical-form-grid">
                        <label>Patient
                            <select wire:model.live="patientId" required @disabled($editingRecordId !== null)>
                                <option value="">Select a patient</option>
                                @foreach ($patients as $patient)
                                    <option value="{{ $patient->id }}">{{ $patient->patient_number }} — {{ $patient->full_name }}</option>
                                @endforeach
                            </select>
                            @error('patientId') <small class="clinical-error">{{ $message }}</small> @enderror
                            @if ($editingRecordId !== null)
                                <small>Record patient cannot be changed after creation.</small>
                            @endif
                        </label>
                        <label>Related appointment
                            <select wire:model="appointmentId">
                                <option value="">No linked appointment</option>
                                @foreach ($appointments as $appointment)
                                    <option value="{{ $appointment->id }}">{{ $appointment->appointment_code }} — {{ $appointment->scheduled_at->format('M d, Y h:i A') }}</option>
                                @endforeach
                            </select>
                            @error('appointmentId') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Record title
                            <input type="text" wire:model="recordTitle" required maxlength="150">
                            @error('recordTitle') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Provider
                            <input type="text" wire:model="provider" required maxlength="150">
                            @error('provider') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Recorded at
                            <input type="datetime-local" wire:model="recordedAt" required>
                            @error('recordedAt') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label class="clinical-form-wide">Subjective
                            <textarea wire:model="subjective" rows="3" required maxlength="10000"></textarea>
                            @error('subjective') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label class="clinical-form-wide">Objective
                            <textarea wire:model="objective" rows="3" required maxlength="10000"></textarea>
                            @error('objective') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label class="clinical-form-wide">Assessment
                            <textarea wire:model="assessment" rows="3" required maxlength="10000"></textarea>
                            @error('assessment') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label class="clinical-form-wide">Plan
                            <textarea wire:model="plan" rows="3" required maxlength="10000"></textarea>
                            @error('plan') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                    </div>
                    <div class="clinical-form-actions">
                        <button class="primary-button" type="submit">Save Record</button>
                        <button class="small-outline-button destructive-action" type="button" wire:click="cancelForm">Cancel</button>
                    </div>
                </form>
            </section>
        @endif

        <div class="filter-bar" style="background: #ffffff; border: 1px solid #cbd5e1; border-radius: 0.9rem; padding: 1rem 1.25rem; display: grid; grid-template-columns: minmax(260px, 1.6fr) minmax(220px, 1fr); align-items: end; gap: 1rem;">
            <div style="display: flex; flex-direction: column; gap: 0.35rem;">
                <label for="med-rec-search" style="font-size: 0.75rem; font-weight: 600; color: #334155;">Search Records</label>
                <input id="med-rec-search" type="text" wire:model.live.debounce.300ms="search" placeholder="Search patient, record number, or title..." style="width: 100%; box-sizing: border-box; min-height: 2.5rem; border: 1px solid #cbd5e1; border-radius: 0.6rem; background: #f8fafc; padding: 0 0.85rem; font-size: 0.82rem; color: #172b4d;">
            </div>
            <div style="display: flex; flex-direction: column; gap: 0.35rem;">
                <label for="med-rec-patient" style="font-size: 0.75rem; font-weight: 600; color: #334155;">Patient</label>
                <select id="med-rec-patient" wire:model.live="patientFilter" style="width: 100%; box-sizing: border-box; min-height: 2.5rem; border: 1px solid #cbd5e1; border-radius: 0.6rem; background: #f8fafc; padding: 0 0.75rem; font-size: 0.82rem; color: #172b4d;">
                    <option value="">All patients</option>
                    @foreach ($patients as $patient)
                        <option value="{{ $patient->id }}">{{ $patient->full_name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="records-layout" style="display: grid; grid-template-columns: minmax(290px, 1fr) minmax(0, 1.55fr); gap: 1.25rem; align-items: start;">
            <section class="patient-directory">
                <div class="medical-panel-heading">
                    <strong>Patient Records</strong>
                    <small>{{ $filteredRecords->total() }} matching records</small>
                </div>
                <div class="patient-list">
                    @forelse ($filteredRecords as $record)
                        <button
                            type="button"
                            wire:key="medical-record-{{ $record->id }}"
                            wire:click="selectRecord({{ $record->id }})"
                            @class(['record-patient', 'selected-record' => $selectedRecordId === $record->id])
                        >
                            <span class="record-avatar">♙</span>
                            <span class="record-patient-info">
                                <span class="record-patient-top">
                                    <strong>{{ $record->patient->full_name }}</strong>
                                    <small>{{ $record->record_number }}</small>
                                </span>
                                <span class="record-updated">{{ $record->title }} · {{ $record->recorded_at->format('M d, Y h:i A') }}</span>
                                <span class="record-activity">{{ $record->appointment?->appointment_code ?? 'No linked appointment' }}</span>
                            </span>
                        </button>
                    @empty
                        <div class="no-records">No medical records found.</div>
                    @endforelse
                </div>
                @include('livewire.partials.clean-pagination', ['paginator' => $filteredRecords, 'label' => 'records'])
            </section>

            @if ($selectedRecord)
                <section class="record-preview">
                    <div class="record-preview-header">
                        <div class="preview-patient">
                            <span class="preview-avatar">♙</span>
                            <div>
                                <div class="preview-name">
                                    <strong>{{ $selectedRecord->patient->full_name }}</strong>
                                    <small>{{ $selectedRecord->patient->patient_number }}</small>
                                </div>
                                <p>{{ $selectedRecord->title }} · {{ $selectedRecord->record_number }}</p>
                            </div>
                        </div>
                        <button class="open-record-button" type="button" wire:click="editRecord({{ $selectedRecord->id }})">Edit Record</button>
                    </div>

                    <div class="patient-details">
                        <div><small>AGE</small><strong>{{ $selectedRecord->patient->date_of_birth?->age ?? '—' }}</strong></div>
                        <div><small>SEX</small><strong>{{ $selectedRecord->patient->gender ?? '—' }}</strong></div>
                        <div><small>BLOOD TYPE</small><strong>{{ $selectedRecord->patient->blood_type ?? '—' }}</strong></div>
                        <div><small>ALLERGIES</small><strong class="allergy-value">{{ $selectedRecord->patient->allergies ?: 'None recorded' }}</strong></div>
                    </div>

                    <div class="latest-activity">
                        <small>PROVIDER · {{ $selectedRecord->recorded_at->format('M d, Y h:i A') }}</small>
                        <strong>{{ $selectedRecord->provider }}</strong>
                        @if ($selectedRecord->appointment)
                            <a href="{{ route('appointments', ['patient' => $selectedRecord->patient_id]) }}">Appointment {{ $selectedRecord->appointment->appointment_code }}</a>
                        @endif
                    </div>

                    <div class="clinical-notes">
                        <div class="clinical-heading">
                            <span class="notes-icon">▤</span>
                            <div><strong>Clinical Notes</strong><small>SOAP documentation</small></div>
                        </div>
                        <div class="soap-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0.85rem;">
                            <div class="soap-card"><div class="soap-label"><span>1</span> SUBJECTIVE</div><p>{{ $selectedRecord->subjective }}</p></div>
                            <div class="soap-card"><div class="soap-label"><span>2</span> OBJECTIVE</div><p>{{ $selectedRecord->objective }}</p></div>
                            <div class="soap-card"><div class="soap-label"><span>3</span> ASSESSMENT</div><p>{{ $selectedRecord->assessment }}</p></div>
                            <div class="soap-card"><div class="soap-label"><span>4</span> PLAN</div><p>{{ $selectedRecord->plan }}</p></div>
                        </div>
                    </div>

                </section>
            @else
                <section class="record-preview no-selection" style="background: #ffffff; border: 1px solid #cbd5e1; border-radius: 0.9rem; padding: 2.25rem 1.5rem; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 0.5rem;">
                    <p style="margin: 0; font-size: 0.9rem; font-weight: 700; color: #1c3559;">Clinic Visit Summary Preview</p>
                    <p style="margin: 0; font-size: 0.78rem; color: #64748b; max-width: 340px; line-height: 1.45;">Select a consultation record on the left to review the full summary of what was assessed and done during that clinic visit—or click <strong style="color: #172b4d;">Add Medical Record</strong> above to log a completed visit.</p>
                </section>
            @endif
        </div>
    </main>
</div>
