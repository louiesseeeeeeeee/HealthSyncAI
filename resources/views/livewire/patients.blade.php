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
                <button class="small-outline-button" type="button" wire:click="{{ $showDeleted ? 'showActivePatients' : 'showDeletedPatients' }}" style="{{ $showDeleted ? '' : 'background-color: #fef2f2; border-color: #fecaca; color: #b91c1c; font-weight: 700;' }}">
                    {{ $showDeleted ? 'View active patients' : 'Recently removed' }}
                </button>
            </div>
</div>


    @include('livewire.partials.ai-category-overview', [
            'title' => 'Patient Master Directory & WCC School Health Examination Card (QR-CDMC-020)
    ',
            'summary' => 'Here is where the WCC Campus Dental and Medical Clinic — School Health Examination Card is stored and updated. Click any patient and select "Edit patient information" to update their personal profile, family/personal/social history, vaccination records, lab results, yearly physical exam checklist, and clearance sign-off.',
            'details' => 'Live directory status: ' . $filteredPatients->total() . ' total patient records on file.',
        ])

        @if (session()->has('status'))
            <div x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms><div wire:key="status-{{ md5((string) session('status') . microtime(true)) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms><p class="clinical-notice" role="status">{{ session('status') }}</p></div></div>
        @endif

        @if ($showForm && $editingPatientId)
            <section id="patient-form-panel" x-init="$nextTick(() => $el.scrollIntoView({ behavior: 'smooth', block: 'start' }))" style="scroll-margin-top: 1.5rem;" class="directory-panel clinical-form-panel">
                <div class="panel-heading">
                    <strong>{{ $editingPatientId ? 'Edit Patient' : 'Register Patient' }}</strong>
                    <button class="small-outline-button destructive-action" type="button" wire:click="cancelForm">Close</button>

                <form class="clinical-form" wire:submit="savePatient">
                    <div class="clinical-form-grid">
                        @if ($editingPatientId)
                            <div>
                                <strong>Patient number</strong>
                                <p>{{ $patientNumber }}</p>
                            </div>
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
                            <h3 class="mb-2 text-sm font-semibold text-slate-800">Student identity</h3>
                            <p class="mb-3 text-xs text-slate-600">Verify the student identifier against the school source first. Records link only by exact ID; similar names are never used to merge records.</p>
                            <div class="clinical-form-grid">
                                <label>Identity type
                                    <select wire:model.live="identityType">
                                        <option value="">No student identity</option>
                                        <option value="student">Student</option>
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

        <div class="patient-search-row" style="margin: 0.85rem 0 1.25rem;">
            <div style="position: relative; display: flex; align-items: center; width: 100%;">
                <span aria-hidden="true" style="position: absolute; left: 0.95rem; color: #64748b; font-size: 1rem; pointer-events: none; line-height: 1;">&#8981;</span>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search name, record number, or student ID" style="width: 100%; height: 2.85rem; padding: 0 2.5rem 0 2.5rem; font-size: 0.88rem; color: #0f172a; background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 0.75rem; outline: none; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);">
                @if (filled($search))
                    <button type="button" wire:click="$set('search', '')" title="Clear search" style="position: absolute; right: 0.75rem; display: inline-flex; align-items: center; justify-content: center; width: 1.45rem; height: 1.45rem; background: #e2e8f0; color: #334155; border: none; border-radius: 9999px; font-size: 0.85rem; font-weight: 700; cursor: pointer;">&times;</button>
                @endif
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


                <div class="table-scroll" style="overflow-x: visible;" role="region" aria-label="Patient records table" tabindex="0">
                    <table class="health-table" style="min-width: 0; width: 100%;">
                        <thead>
                            <tr>
                                <th><span class="sr-only">Select</span></th>
                                <th style="padding-left: 0.5rem; padding-right: 0.5rem;">Patient / Record no.</th>
                                <th style="padding-left: 0.5rem; padding-right: 0.5rem;">{{ $showDeleted ? 'Removed' : 'Last visit' }}</th>
                                <th style="padding-left: 0.5rem; padding-right: 0.75rem;">{{ $showDeleted ? 'Removal reason' : 'Status' }}</th>
                                @if ($showDeleted) <th></th> @endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($filteredPatients as $patient)
                                <tr id="patient-row-{{ $patient->id }}" @style(['background-color: #dbeafe; outline: 2.5px solid #2563eb;' => (int) ($selectedPatient?->id ?? 0) === (int) $patient->id && request()->filled('patient')]) wire:key="patient-{{ $patient->id }}" @class(['selected-patient-row' => $selectedPatient?->id === $patient->id])>
                                    <td data-label="Select">
                                    </td>
                                    <td data-label="Patient / Record no.">
                                        @if ($showDeleted)
                                            <div>
                                                <strong>{{ trim(preg_replace('/\bN\/?A\b/i', '', (string) $patient->full_name)) }}</strong>
                                                <small class="block">{{ $patient->patient_number }}</small>
                                            </div>
                                        @else
                                            <button class="patient-select-button" type="button" wire:click="selectPatient({{ $patient->id }})">
                                            <strong>{{ trim(preg_replace('/\bN\/?A\b/i', '', (string) $patient->full_name)) }}</strong>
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
                                            @php($card = is_array($patient->health_examination_card) ? $patient->health_examination_card : [])
                                            @php($checklist = is_array($card['exam_checklist'] ?? null) ? $card['exam_checklist'] : [])
                                            @php($requiredKeys = ['cbc', 'drug_test', 'urinalysis', 'physical_exam', 'chest_xray'])
                                            @php($doneCount = collect($requiredKeys)->filter(fn ($k) => ($checklist[$k]['status'] ?? 'incomplete') === 'completed')->count())
                                            @php($isYearlyComplete = $doneCount === count($requiredKeys))
                                            <span style="display: inline-flex; align-items: center; gap: 0.3rem; white-space: nowrap; font-size: 0.72rem; font-weight: 700; padding: 0.22rem 0.65rem; border-radius: 9999px; background-color: {{ $isYearlyComplete ? '#dcfce7' : '#fef3c7' }}; color: {{ $isYearlyComplete ? '#166534' : '#92400e' }};">
                                                {{ $isYearlyComplete ? 'Complete' : 'Not Complete (' . $doneCount . '/5)' }}
                                            </span>
                                        @endif
                                    </td>
                                    @if ($showDeleted)
                                        <td data-label="Actions">
                                            <button class="small-outline-button" type="button" wire:click="restorePatient({{ $patient->id }})">Restore</button>
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="5" class="empty-state">No patient records found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="table-footer" style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 0.9rem 1.25rem; border-top: 1px solid #e2e8f0;">
                    <span style="font-size: 0.78rem; color: #64748b;">Showing {{ $filteredPatients->firstItem() ?? 0 }}–{{ $filteredPatients->lastItem() ?? 0 }} of {{ $filteredPatients->total() }} patients</span>
                    @if ($filteredPatients->hasPages())
                        <div style="display: inline-flex; align-items: center; gap: 0.35rem;">
                            @if ($filteredPatients->onFirstPage())
                                <span style="padding: 0.35rem 0.75rem; border: 1px solid #e2e8f0; border-radius: 0.5rem; font-size: 0.75rem; color: #94a3b8; background: #f8fafc;">← Prev</span>
                            @else
                                <button type="button" wire:click="previousPage" style="padding: 0.35rem 0.75rem; border: 1px solid #cbd5e1; border-radius: 0.5rem; font-size: 0.75rem; font-weight: 600; color: #1c3559; background: #ffffff; cursor: pointer;">← Prev</button>
                            @endif

                            @foreach (range(1, $filteredPatients->lastPage()) as $page)
                                @if ($page === $filteredPatients->currentPage())
                                    <span style="padding: 0.35rem 0.7rem; border-radius: 0.5rem; font-size: 0.75rem; font-weight: 700; color: #ffffff; background: #1c3559;">{{ $page }}</span>
                                @else
                                    <button type="button" wire:click="gotoPage({{ $page }})" style="padding: 0.35rem 0.7rem; border: 1px solid #cbd5e1; border-radius: 0.5rem; font-size: 0.75rem; font-weight: 600; color: #172b4d; background: #ffffff; cursor: pointer;">{{ $page }}</button>
                                @endif
                            @endforeach

                            @if ($filteredPatients->hasMorePages())
                                <button type="button" wire:click="nextPage" style="padding: 0.35rem 0.75rem; border: 1px solid #cbd5e1; border-radius: 0.5rem; font-size: 0.75rem; font-weight: 600; color: #1c3559; background: #ffffff; cursor: pointer;">Next →</button>
                            @else
                                <span style="padding: 0.35rem 0.75rem; border: 1px solid #e2e8f0; border-radius: 0.5rem; font-size: 0.75rem; color: #94a3b8; background: #f8fafc;">Next →</span>
                            @endif
                        </div>
                    @endif
                </div>
            </section>

            <aside class="patient-summary-panel">
                @if ($selectedPatient)
                    <div class="patient-summary-header">
                        <p>Patient summary</p>
                        <h3>{{ trim(preg_replace('/\bN\/?A\b/i', '', (string) $selectedPatient->full_name)) }}</h3>
                        <small>{{ $selectedPatient->patient_number }} · Registered {{ \App\Support\ClinicTime::formatSystemTimestamp($selectedPatient->created_at, 'd M Y') }}</small>
                    </div>

                    <dl class="patient-summary-list">
                        <div><dt>Date of birth</dt><dd>{{ $selectedPatient->date_of_birth?->format('d M Y') ?? 'Not recorded' }}{{ $selectedPatient->date_of_birth ? ' · '.$selectedPatient->date_of_birth->age.' years' : '' }}</dd></div>
                        <div>
                            <dt>Student ID</dt>
                            <dd>
                                @php($savedCard = is_array($selectedPatient->health_examination_card) ? $selectedPatient->health_examination_card : [])
                                @php($studentIdVal = $selectedPatient->identity?->school_id ?: ($selectedPatient->identity?->employee_id ?: ($savedCard['identity_number'] ?? \App\Models\CheckIn::query()->where('patient_id', $selectedPatient->id)->whereNotNull('identity_number')->value('identity_number'))))
                                @if (filled($studentIdVal))
                                    <strong style="color: #172b4d;">{{ $studentIdVal }}</strong>
                                @else
                                    Not recorded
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
                            <a class="primary-button" href="{{ route('patients.show', $selectedPatient) }}">Edit patient information</a>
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
            <div style="height: 4.5rem;" aria-hidden="true"></div>
    </main>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const pid = new URLSearchParams(window.location.search).get('patient');
    if (!pid) return;
    const row = document.getElementById('patient-row-' + pid);
    if (!row) return;
    row.scrollIntoView({ behavior: 'smooth', block: 'center' });
    row.style.boxShadow = '0 0 0 6px rgba(37, 99, 235, 0.2)';
    setTimeout(() => { row.style.boxShadow = ''; }, 6500);
});
</script>
