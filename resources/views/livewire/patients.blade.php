<div class="healthsync-dashboard patients-workspace">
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
                        <label>Middle name <span class="font-normal text-slate-400">Optional</span>
                            <input type="text" wire:model="middleName" maxlength="100">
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
                        <section class="clinical-form-wide rounded-xl border border-slate-200 bg-slate-50 p-4">
                            <h3 class="mb-2 text-sm font-semibold text-slate-800">Student / employee identity</h3>
                            <p class="mb-3 text-xs text-slate-600">Verify the identifier against the school or HR source first. Records link only by exact ID; similar names are never used to merge records.</p>
                            <div class="clinical-form-grid">
                                <label>Identity type
                                    <select wire:model.live="identityType">
                                        <option value="">No student/employee identity</option>
                                        <option value="student">Student</option>
                                        <option value="employee">Employee</option>
                                    </select>
                                    @error('identityType') <small class="clinical-error">{{ $message }}</small> @enderror
                                </label>
                                @if ($identityType === 'student')
                                    <label>School ID
                                        <input type="text" wire:model="schoolId" maxlength="50" required>
                                        @error('schoolId') <small class="clinical-error">{{ $message }}</small> @enderror
                                    </label>
                                    <label>Year level
                                        <select wire:model="yearLevel" required>
                                            <option value="">Select year level</option>
                                            @foreach ($yearLevels as $yearLevelOption)
                                                <option value="{{ $yearLevelOption }}">{{ $yearLevelOption }}</option>
                                            @endforeach
                                        </select>
                                        @error('yearLevel') <small class="clinical-error">{{ $message }}</small> @enderror
                                    </label>
                                    <label>Program / course <span class="font-normal text-slate-400">Optional</span>
                                        <input type="text" wire:model="program" maxlength="150">
                                        @error('program') <small class="clinical-error">{{ $message }}</small> @enderror
                                    </label>
                                @elseif ($identityType === 'employee')
                                    <label>Employee ID
                                        <input type="text" wire:model="employeeId" maxlength="50" required>
                                        @error('employeeId') <small class="clinical-error">{{ $message }}</small> @enderror
                                    </label>
                                    <label>Department <span class="font-normal text-slate-400">Optional</span>
                                        <input type="text" wire:model="department" maxlength="150">
                                        @error('department') <small class="clinical-error">{{ $message }}</small> @enderror
                                    </label>
                                    <label>Position <span class="font-normal text-slate-400">Optional</span>
                                        <input type="text" wire:model="position" maxlength="150">
                                        @error('position') <small class="clinical-error">{{ $message }}</small> @enderror
                                    </label>
                                @endif
                            </div>
                        </section>
                        <label>Assigned provider
                            <select wire:model="provider">
                                <option value="">Not assigned</option>
                                @foreach ($providerOptions as $providerOption)
                                    <option value="{{ $providerOption }}">{{ $providerOption }}</option>
                                @endforeach
                            </select>
                            @error('provider') <small class="clinical-error">{{ $message }}</small> @enderror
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
                        <section class="clinical-form-wide rounded-xl border border-slate-200 bg-slate-50 p-4">
                            <h3 class="mb-3 text-sm font-semibold text-slate-800">Body Information</h3>
                            <div class="clinical-form-grid">
                                <label>Height (cm)
                                    <input type="number" step="0.1" min="30" max="250" wire:model.live="heightCm">
                                    @error('heightCm') <small class="clinical-error">{{ $message }}</small> @enderror
                                </label>
                                <label>Weight (kg)
                                    <input type="number" step="0.1" min="1" max="500" wire:model.live="weightKg">
                                    @error('weightKg') <small class="clinical-error">{{ $message }}</small> @enderror
                                </label>
                                <label>BMI
                                    <input type="text" value="{{ $bmi }}" readonly aria-readonly="true">
                                    <small class="text-slate-500">Calculated from height and weight.</small>
                                </label>
                                <label>Blood pressure
                                    <input type="text" maxlength="20" placeholder="120/80" wire:model="bloodPressure">
                                    @error('bloodPressure') <small class="clinical-error">{{ $message }}</small> @enderror
                                </label>
                                <label>Temperature (C)
                                    <input type="number" step="0.1" min="25" max="45" wire:model="temperatureC">
                                    @error('temperatureC') <small class="clinical-error">{{ $message }}</small> @enderror
                                </label>
                            </div>
                        </section>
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
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search name, record number, or school/employee ID">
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
                                    <td data-label="Select">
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
                                    <td data-label="Patient / Record no.">
                                        @if ($showDeleted)
                                            <div>
                                                <strong>{{ $patient->full_name }}</strong>
                                                <small class="block">{{ $patient->patient_number }}</small>
                                            </div>
                                        @else
                                            <button class="patient-select-button" type="button" wire:click="selectPatient({{ $patient->id }})">
                                            <strong>{{ $patient->full_name }}</strong>
                                            <small>{{ $patient->patient_number }}</small>
                                            @if ($patient->identity)
                                                <small class="block">{{ $patient->identity->school_id ?: $patient->identity->employee_id }}</small>
                                            @endif
                                            </button>
                                        @endif
                                    </td>
                                    <td data-label="{{ $showDeleted ? 'Removed' : 'Last visit' }}">
                                        @if ($showDeleted)
                                            {{ $patient->deleted_at ? \App\Support\ClinicTime::formatSystemTimestamp($patient->deleted_at, 'd M Y') : '—' }}
                                        @elseif ($patient->latestMedicalRecord)
                                            {{ $patient->latestMedicalRecord->recorded_at->format('d M Y') }}
                                        @else
                                            <span class="muted-cell">No visit recorded</span>
                                        @endif
                                    </td>
                                    <td data-label="{{ $showDeleted ? 'Removal reason' : 'Status' }}">
                                        @if ($showDeleted)
                                            <span class="text-sm text-slate-600">{{ $patient->deletion_reason }}</span>
                                        @else
                                            <span class="status-pill {{ $patient->status }}-status">{{ ucfirst($patient->status) }}</span>
                                        @endif
                                    </td>
                                    <td data-label="Actions">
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
                        <small>{{ $selectedPatient->patient_number }} · Registered {{ \App\Support\ClinicTime::formatSystemTimestamp($selectedPatient->created_at, 'd M Y') }}</small>
                    </div>

                    <dl class="patient-summary-list">
                        <div><dt>Date of birth</dt><dd>{{ $selectedPatient->date_of_birth?->format('d M Y') ?? 'Not recorded' }}{{ $selectedPatient->date_of_birth ? ' · '.$selectedPatient->date_of_birth->age.' years' : '' }}</dd></div>
                        <div>
                            <dt>Identity</dt>
                            <dd>
                                @if ($selectedPatient->identity)
                                    {{ str($selectedPatient->identity->identity_type)->title() }} · {{ $selectedPatient->identity->school_id ?: $selectedPatient->identity->employee_id }}
                                @else
                                    Not linked
                                @endif
                            </dd>
                        </div>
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
                            @if ($selectedPatient->identity?->identity_type === 'student' && $selectedPatient->identity->identity_verified_at)
                                <a class="primary-button" href="{{ route('student-clinic-records', $selectedPatient) }}">Student clinic records</a>
                            @endif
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
