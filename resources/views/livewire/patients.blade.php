<div class="healthsync-dashboard">
    @include('livewire.partials.clinical-navigation', ['active' => 'patients'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Clinic / Patient records'])

        <div class="page-heading">
            <div>
                <h2>Patient records</h2>
                <p>Find, review, and maintain clinic patient information.</p>
            </div>

            <div class="flex flex-wrap gap-2">
                <button class="small-outline-button" type="button" wire:click="{{ $showDeleted ? 'showActivePatients' : 'showDeletedPatients' }}">
                    {{ $showDeleted ? 'View active patients' : 'Recently removed' }}
                </button>
                @unless ($showDeleted)
                    <button class="primary-button" type="button" wire:click="openForm">+ Register Patient</button>
                @endunless
            </div>
        </div>

        @if (app()->environment('local', 'testing'))
            <p class="clinical-notice" role="note">Demo/testing mode: use synthetic records only. Do not enter real patient information.</p>
        @endif

        @if (session()->has('status'))
            <p class="clinical-notice" role="status">{{ session('status') }}</p>
        @endif

        @if ($showForm)
            <section class="directory-panel clinical-form-panel">
                <div class="panel-heading">
                    <strong>{{ $editingPatientId ? 'Edit Patient' : 'Register Patient' }}</strong>
                    <button class="small-outline-button destructive-action" type="button" wire:click="cancelForm">Close</button>
                </div>

                <form class="clinical-form" wire:submit="savePatient">
                    <div class="clinical-form-grid">
                        @if ($editingPatientId)
                            <label>Patient number
                                <input type="text" wire:model="patientNumber" required maxlength="50">
                                @error('patientNumber') <small class="clinical-error">{{ $message }}</small> @enderror
                            </label>
                        @endif
                        <label>First name
                            <input type="text" wire:model="firstName" required maxlength="100">
                            @error('firstName') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Middle name
                            <input type="text" wire:model="middleName" required maxlength="100">
                            @error('middleName') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Last name
                            <input type="text" wire:model="lastName" required maxlength="100">
                            @error('lastName') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Date of birth
                            <input type="date" wire:model="dateOfBirth">
                            @error('dateOfBirth') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Gender
                            <select wire:model="genderInput">
                                <option value="">Not specified</option>
                                <option value="Female">Female</option>
                                <option value="Male">Male</option>
                                <option value="Other">Other</option>
                            </select>
                            @error('genderInput') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Phone
                            <input type="text" wire:model="phone" maxlength="30">
                            @error('phone') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Email
                            <input type="email" wire:model="email" maxlength="255">
                            @error('email') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label class="clinical-form-wide">Address
                            <input type="text" wire:model="address" maxlength="255">
                            @error('address') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Assigned provider
                            <input type="text" wire:model="provider" maxlength="150">
                            @error('provider') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Status
                            <select wire:model="patientStatus" required>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </label>
                        <label>Blood type
                            <select wire:model="bloodType">
                                <option value="">Not recorded</option>
                                @foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $bloodTypeOption)
                                    <option value="{{ $bloodTypeOption }}">{{ $bloodTypeOption }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="clinical-form-wide">Allergies
                            <textarea wire:model="allergies" rows="2" maxlength="5000"></textarea>
                            @error('allergies') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label class="clinical-form-wide">Medical history
                            <textarea wire:model="medicalHistory" rows="3" maxlength="10000"></textarea>
                            @error('medicalHistory') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label class="clinical-form-wide">Family history
                            <textarea wire:model="familyHistory" rows="3" maxlength="10000"></textarea>
                            @error('familyHistory') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Emergency contact name
                            <input type="text" wire:model="emergencyContactName" maxlength="150">
                            @error('emergencyContactName') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Relationship
                            <input type="text" wire:model="emergencyContactRelationship" maxlength="100">
                            @error('emergencyContactRelationship') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Emergency contact phone
                            <input type="text" wire:model="emergencyContactPhone" maxlength="30">
                            @error('emergencyContactPhone') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Height (cm)
                            <input type="number" step="0.1" min="30" max="250" wire:model="heightCm">
                            @error('heightCm') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Weight (kg)
                            <input type="number" step="0.1" min="1" max="500" wire:model="weightKg">
                            @error('weightKg') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>BMI
                            <input type="number" step="0.01" min="5" max="100" wire:model="bmi">
                            @error('bmi') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Blood pressure
                            <input type="text" maxlength="20" placeholder="120/80" wire:model="bloodPressure">
                            @error('bloodPressure') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Temperature (C)
                            <input type="number" step="0.1" min="25" max="45" wire:model="temperatureC">
                            @error('temperatureC') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Pulse (bpm)
                            <input type="number" min="20" max="300" wire:model="pulseRate">
                            @error('pulseRate') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Respiratory rate
                            <input type="number" min="4" max="80" wire:model="respiratoryRate">
                            @error('respiratoryRate') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Oxygen saturation (%)
                            <input type="number" step="0.1" min="50" max="100" wire:model="oxygenSaturation">
                            @error('oxygenSaturation') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                    </div>
                    <div class="clinical-form-actions">
                        <button class="primary-button" type="submit">Save Patient</button>
                        <button class="small-outline-button destructive-action" type="button" wire:click="cancelForm">Cancel</button>
                    </div>
                </form>
            </section>
        @endif

        <div class="patient-search-row">
            <div class="search-box">
                <span>⌕</span>
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search patient name or record number">
            </div>
        </div>

        <div class="patient-records-grid">
            <section class="directory-panel">
                <div class="panel-heading">
                    <div>
                        <strong>{{ $showDeleted ? 'Recently removed patients' : 'Patient directory' }}</strong>
                    </div>
                    <span class="record-count">{{ $filteredPatients->total() }} patients</span>
                </div>

                @unless ($showDeleted)
                    <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-4">
                        <button class="small-outline-button" type="button" wire:click="selectVisiblePatients">Select this page</button>
                        <button class="small-outline-button" type="button" wire:click="clearSelectedPatients">Clear selection</button>
                        <button
                            class="small-outline-button disabled:cursor-not-allowed disabled:opacity-50"
                            type="button"
                            wire:click="beginBulkPatientRemoval"
                            @disabled(count($selectedPatientIds) === 0)
                        >
                            Review removal ({{ count($selectedPatientIds) }})
                        </button>
                        <span class="text-sm text-slate-500">Patient records are moved to Recently removed and can be restored.</span>
                    </div>
                    @error('selectedPatientIds') <p class="clinical-notice" role="alert">{{ $message }}</p> @enderror

                    @if ($showBulkRemovalForm)
                        <form class="m-4 space-y-3 rounded-xl border border-rose-200 bg-rose-50 p-4" wire:submit="removeSelectedPatients">
                            <p class="text-sm text-rose-950">You selected {{ count($selectedPatientIds) }} patient record(s). Add a removal reason before moving them to Recently removed.</p>
                            <label class="block text-sm font-medium text-rose-950">Why are these patient records being removed?
                                <textarea wire:model="removalReason" required minlength="5" maxlength="1000" rows="3" class="mt-1 block w-full rounded-lg border-rose-200 text-sm"></textarea>
                                @error('removalReason') <small class="text-rose-700">{{ $message }}</small> @enderror
                            </label>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    class="rounded-lg bg-rose-700 px-3 py-2 text-sm font-semibold text-white disabled:opacity-50"
                                    type="submit"
                                    wire:confirm="Move the selected patient records to Recently removed? They can be restored later."
                                >Move selected to Recently removed</button>
                                <button class="small-outline-button destructive-action" type="button" wire:click="cancelBulkPatientRemoval">Cancel</button>
                            </div>
                        </form>
                    @endif
                @endunless

                <div class="table-scroll">
                    <table class="health-table">
                        <thead>
                            <tr>
                                <th><span class="sr-only">Select</span></th>
                                <th>Patient / Record no.</th>
                                <th>{{ $showDeleted ? 'Removed' : 'Last visit' }}</th>
                                <th>{{ $showDeleted ? 'Removal reason' : 'Status' }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($filteredPatients as $patient)
                                <tr wire:key="patient-{{ $patient->id }}" @class(['selected-patient-row' => $selectedPatient?->id === $patient->id])>
                                    <td>
                                        @unless ($showDeleted)
                                            <input
                                                type="checkbox"
                                                wire:model="selectedPatientIds"
                                                value="{{ $patient->id }}"
                                                aria-label="Select {{ $patient->full_name }} patient record"
                                                class="rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                                            >
                                        @endunless
                                    </td>
                                    <td>
                                        @if ($showDeleted)
                                            <div>
                                                <strong>{{ $patient->full_name }}</strong>
                                                <small class="block">{{ $patient->patient_number }}</small>
                                            </div>
                                        @else
                                            <button class="patient-select-button" type="button" wire:click="selectPatient({{ $patient->id }})">
                                            <strong>{{ $patient->full_name }}</strong>
                                            <small>{{ $patient->patient_number }}</small>
                                            </button>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($showDeleted)
                                            {{ $patient->deleted_at?->format('d M Y') ?? '—' }}
                                        @elseif ($patient->latestMedicalRecord)
                                            {{ $patient->latestMedicalRecord->recorded_at->format('d M Y') }}
                                        @else
                                            <span class="muted-cell">No visit recorded</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($showDeleted)
                                            <span class="text-sm text-slate-600">{{ $patient->deletion_reason }}</span>
                                        @else
                                            <span class="status-pill {{ $patient->status }}-status">{{ ucfirst($patient->status) }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($showDeleted)
                                            <button class="small-outline-button" type="button" wire:click="restorePatient({{ $patient->id }})">Restore</button>
                                        @else
                                            <a class="patient-view-link" href="{{ route('patients.show', $patient) }}">View <span aria-hidden="true">→</span></a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="empty-state">No patient records found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="table-footer">
                    <span>Showing {{ $filteredPatients->firstItem() ?? 0 }}–{{ $filteredPatients->lastItem() ?? 0 }} of {{ $filteredPatients->total() }} patients</span>
                    {{ $filteredPatients->links() }}
                </div>
            </section>

            <aside class="patient-summary-panel">
                @if ($selectedPatient)
                    <div class="patient-summary-header">
                        <p>Patient summary</p>
                        <h3>{{ $selectedPatient->full_name }}</h3>
                        <small>{{ $selectedPatient->patient_number }} · Registered {{ $selectedPatient->created_at->format('d M Y') }}</small>
                    </div>

                    <dl class="patient-summary-list">
                        <div><dt>Date of birth</dt><dd>{{ $selectedPatient->date_of_birth?->format('d M Y') ?? 'Not recorded' }}{{ $selectedPatient->date_of_birth ? ' · '.$selectedPatient->date_of_birth->age.' years' : '' }}</dd></div>
                        <div><dt>Contact number</dt><dd>{{ $selectedPatient->phone ?? 'Not recorded' }}</dd></div>
                        <div><dt>Address</dt><dd>{{ $selectedPatient->address ?? 'Not recorded' }}</dd></div>
                    </dl>

                    <div class="patient-latest-visit">
                        <small>Latest visit</small>
                        @if ($selectedPatient->latestMedicalRecord)
                            <strong>{{ $selectedPatient->latestMedicalRecord->recorded_at->format('d F Y') }} · {{ $selectedPatient->latestMedicalRecord->title }}</strong>
                        @else
                            <strong>No visit recorded</strong>
                        @endif
                    </div>

                    <div class="patient-summary-actions">
                        @if ($showDeleted)
                            <button class="primary-button" type="button" wire:click="restorePatient({{ $selectedPatient->id }})">Restore patient</button>
                        @else
                            <button class="primary-button" type="button" wire:click="editPatient({{ $selectedPatient->id }})">Edit patient information</button>
                            <a class="primary-button" href="{{ route('prescriptions', ['patient' => $selectedPatient->id]) }}">View prescriptions <span aria-hidden="true">→</span></a>
                            <button class="small-outline-button destructive-action" type="button" wire:click="beginPatientRemoval({{ $selectedPatient->id }})">Remove patient</button>
                        @endif
                    </div>

                    @if (! $showDeleted && $removalPatientId === $selectedPatient->id)
                        <form class="mt-4 space-y-3 rounded-xl border border-rose-200 bg-rose-50 p-4" wire:submit="removePatient">
                            <label class="block text-sm font-medium text-rose-950">Why is this patient record being removed?
                                <textarea wire:model="removalReason" required minlength="5" maxlength="1000" rows="3" class="mt-1 block w-full rounded-lg border-rose-200 text-sm"></textarea>
                                @error('removalReason') <small class="text-rose-700">{{ $message }}</small> @enderror
                            </label>
                            <div class="flex flex-wrap gap-2">
                                <button class="rounded-lg bg-rose-700 px-3 py-2 text-sm font-semibold text-white" type="submit">Move to recently removed</button>
                                <button class="small-outline-button destructive-action" type="button" wire:click="cancelPatientRemoval">Cancel</button>
                            </div>
                        </form>
                    @endif

                    <p class="patient-summary-footnote">Access restricted to authorized clinic personnel.</p>
                @else
                    <p class="empty-state">Select a patient to review their summary.</p>
                @endif
            </aside>
        </div>
    </main>
</div>
