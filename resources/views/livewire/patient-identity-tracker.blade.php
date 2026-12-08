<div class="healthsync-dashboard patient-identities-workspace">
    @include('livewire.partials.clinical-navigation', ['active' => 'identity-tracker'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Clinic / Identity tracker'])

        <div class="page-heading">
            <div>
                <h2>Student & employee identities</h2>
                <p>Maintain a searchable identity source for clinic registration and follow-up.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('patient-identities.import') }}" class="small-outline-button">Import student or employee CSV / XLSX</a>
                @if (auth()->user()?->isAdmin())
                    <button type="button" wire:click="openDuplicateResolution" class="small-outline-button">Resolve duplicates</button>
                @endif
                <button type="button" wire:click="openForm" class="primary-button">+ Add identity</button>
            </div>
        </div>

        @if (session()->has('status'))
            <p class="clinical-notice" role="status">{{ session('status') }}</p>
        @endif

        <p class="clinical-notice" role="note">
            Identifiers are stored as text so leading zeroes are preserved. This tracker does not verify IDs against school or HR records; staff must verify them before linking. Patient links use exact identifiers only, never names.
        </p>

        @if ($showDuplicateResolution && auth()->user()?->isAdmin())
            <section class="directory-panel">
                <div class="panel-heading">
                    <div>
                        <strong>Resolve duplicate identities</strong>
                        <small>Choose exactly one record to retain in each group. Records linked to patients or student history cannot be removed.</small>
                    </div>
                    <button type="button" wire:click="closeDuplicateResolution" class="small-outline-button">Close</button>
                </div>

                @error('duplicateKeepSelections') <p class="clinical-error px-4" role="alert">{{ $message }}</p> @enderror

                @forelse ($duplicateGroups as $groupKey => $group)
                    <article class="border-b border-slate-100 p-4" wire:key="duplicate-group-{{ $groupKey }}">
                        <div class="mb-3">
                            <strong>{{ ucfirst($group['type']) }} duplicate group</strong>
                            <small class="block">{{ $group['criterion'] }}</small>
                        </div>
                        <div class="grid grid-cols-1 gap-3 lg:grid-cols-2">
                            @foreach ($group['records'] as $duplicateIdentity)
                                @php
                                    $hasLinkedRecords = $duplicateIdentity->patient_count > 0
                                        || $duplicateIdentity->requirements_count > 0
                                        || $duplicateIdentity->requirement_histories_count > 0;
                                    $isKept = (int) ($duplicateKeepSelections[$groupKey] ?? 0) === $duplicateIdentity->id;
                                @endphp
                                <label class="rounded-lg border p-4 {{ $isKept ? 'border-blue-600 bg-blue-50' : 'border-slate-200' }}">
                                    <span class="flex items-start gap-3">
                                        <input
                                            type="radio"
                                            name="duplicate-keep-{{ $groupKey }}"
                                            value="{{ $duplicateIdentity->id }}"
                                            wire:model="duplicateKeepSelections.{{ $groupKey }}"
                                            @disabled($showDuplicateConfirmation)
                                            required
                                        >
                                        <span class="min-w-0">
                                            <strong class="block">{{ $duplicateIdentity->last_name }}, {{ $duplicateIdentity->first_name }} {{ $duplicateIdentity->middle_name }}</strong>
                                            <small class="block">{{ $group['type'] === 'student' ? 'Student number' : 'Employee number' }}: {{ $duplicateIdentity->school_id ?: $duplicateIdentity->employee_id ?: 'Not recorded' }}</small>
                                            @if ($group['type'] === 'student')
                                                <small class="block">{{ $duplicateIdentity->program ?: 'Program not recorded' }} · {{ $duplicateIdentity->year_level ?: 'Year not recorded' }} · {{ $duplicateIdentity->section ?: 'Section not recorded' }}</small>
                                            @else
                                                <small class="block">{{ $duplicateIdentity->department ?: 'Department not recorded' }} · {{ $duplicateIdentity->position ?: 'Position not recorded' }}</small>
                                            @endif
                                            <small class="block">Date of birth: {{ $duplicateIdentity->date_of_birth?->format('M d, Y') ?: 'Not recorded' }}</small>
                                            @if ($isKept)
                                                <span class="mt-2 inline-block rounded-full bg-blue-100 px-2 py-1 text-xs font-semibold text-blue-800">Selected record to keep</span>
                                            @elseif ($showDuplicateConfirmation)
                                                <span class="mt-2 inline-block rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800">Selected for removal</span>
                                            @endif
                                            @if ($hasLinkedRecords)
                                                <span class="clinical-notice mt-2 block" role="note">Linked patient or student-history records detected. This identity cannot be removed unless selected as the record to keep.</span>
                                            @endif
                                        </span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @error("duplicateKeepSelections.{$groupKey}") <p class="clinical-error mt-2" role="alert">{{ $message }}</p> @enderror
                    </article>
                @empty
                    <p class="empty-state">No duplicate student or employee identities were detected.</p>
                @endforelse

                @if ($duplicateGroups !== [])
                    <div class="clinical-form-actions p-4">
                        @if ($showDuplicateConfirmation)
                            <button type="button" wire:click="cancelDuplicateReview" class="small-outline-button">Back to selections</button>
                            <button
                                type="button"
                                wire:click="confirmDuplicateResolution"
                                wire:confirm="Permanently remove only the unlinked duplicate identity records selected for removal? This cannot be undone."
                                class="primary-button destructive-action"
                            >Confirm permanent deletion</button>
                        @else
                            <button type="button" wire:click="reviewDuplicateResolution" class="primary-button">Review selections</button>
                        @endif
                    </div>
                @endif
            </section>
        @endif

        @if ($showForm)
            <section class="directory-panel clinical-form-panel">
                <div class="panel-heading">
                    <strong>{{ $editingIdentityId ? 'Edit identity' : 'Add identity' }}</strong>
                    <button class="small-outline-button destructive-action" type="button" wire:click="cancelForm">Close</button>
                </div>

                <form class="clinical-form" wire:submit="saveIdentity">
                    <div class="clinical-form-grid">
                        <label>Identity type
                            <select wire:model.live="identityType">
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
                        @else
                            <label>Employee ID
                                <input type="text" wire:model="employeeId" maxlength="50" required>
                                @error('employeeId') <small class="clinical-error">{{ $message }}</small> @enderror
                            </label>
                        @endif

                        <label>First name
                            <input type="text" wire:model="firstName" maxlength="100" required>
                            @error('firstName') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Middle name <span class="font-normal text-slate-400">Optional</span>
                            <input type="text" wire:model="middleName" maxlength="100">
                            @error('middleName') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Last name
                            <input type="text" wire:model="lastName" maxlength="100" required>
                            @error('lastName') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Date of birth
                            <input type="date" wire:model="dateOfBirth">
                            @error('dateOfBirth') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>

                        @if ($identityType === 'student')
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
                        @else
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

                    <label class="mt-4 flex items-start gap-3 text-sm text-slate-700">
                        <input type="checkbox" wire:model="identityVerified" required class="mt-1 rounded border-slate-300 text-blue-700 focus:ring-blue-600">
                        <span>I checked this {{ $identityType === 'student' ? 'school ID against the school record' : 'employee ID against the HR record' }}.</span>
                    </label>
                    @error('identityVerified') <small class="clinical-error">{{ $message }}</small> @enderror

                    <div class="clinical-form-actions">
                        <button class="primary-button" type="submit">Save identity</button>
                        <button class="small-outline-button destructive-action" type="button" wire:click="cancelForm">Cancel</button>
                    </div>
                </form>
            </section>
        @endif

        <section class="directory-panel">
            <div class="patient-search-row">
                <div class="search-box">
                    <span aria-hidden="true">⌕</span>
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search name, school ID, or employee ID">
                </div>
                <label class="sr-only" for="identity-type-filter">Filter by identity type</label>
                <select id="identity-type-filter" wire:model.live="typeFilter" class="filter-select">
                    <option value="all">All identities</option>
                    <option value="student">Students</option>
                    <option value="employee">Employees</option>
                </select>
            </div>

            <div class="panel-heading">
                <div>
                    <strong>Identity directory</strong>
                    <small>Identity records link to patient charts only when the exact school or employee ID matches.</small>
                </div>
                <span class="record-count">{{ $identities->total() }} identities</span>
            </div>

            <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
                <span class="record-count">{{ count($selectedIdentityIds) }} selected</span>
                <button
                    class="small-outline-button"
                    type="button"
                    wire:click="bulkVerify"
                    wire:confirm="Verify selected pending identity records? Already verified records will be skipped."
                    @disabled($selectedIdentityIds === [])
                >Bulk verify</button>
                <button
                    class="small-outline-button destructive-action"
                    type="button"
                    wire:click="bulkDelete"
                    wire:confirm="Delete only the selected identity records? Patient charts, prescriptions, appointments, and other clinical records will not be deleted."
                    @disabled($selectedIdentityIds === [])
                >Bulk delete</button>
            </div>

            <div class="table-scroll">
                <table class="health-table">
                    <thead>
                        <tr>
                            <th>
                                <label class="sr-only" for="select-all-identities">Select all identities on this page</label>
                                <input id="select-all-identities" type="checkbox" wire:model.live="selectAllOnPage">
                            </th>
                            <th>Identity</th>
                            <th>Type / Identifier</th>
                            <th>Affiliation</th>
                            <th>Verification</th>
                            <th>Patient link</th>
                            <th>Updated</th>
                            <th><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($identities as $identity)
                            <tr wire:key="patient-identity-{{ $identity->id }}">
                                <td data-label="Select">
                                    <input
                                        type="checkbox"
                                        aria-label="Select identity {{ $identity->id }}"
                                        value="{{ $identity->id }}"
                                        wire:model.live="selectedIdentityIds"
                                    >
                                </td>
                                <td data-label="Identity">
                                    <strong>{{ $identity->last_name }}, {{ $identity->first_name }}</strong>
                                    @if ($identity->middle_name)
                                        <small class="block">{{ $identity->middle_name }}</small>
                                    @endif
                                    <small class="block">{{ $identity->date_of_birth?->format('M d, Y') ?: 'Birth date not recorded' }}</small>
                                </td>
                                <td data-label="Type / Identifier">
                                    {{ str($identity->identity_type)->title() }}
                                    <small class="block">{{ $identity->school_id ?: $identity->employee_id }}</small>
                                </td>
                                <td data-label="Affiliation">
                                    @if ($identity->identity_type === 'student')
                                        {{ $identity->program ?: 'Program not recorded' }}
                                        <small class="block">{{ $identity->year_level }}</small>
                                        @if ($identity->section)
                                            <small class="block">Section {{ $identity->section }}</small>
                                        @endif
                                    @else
                                        {{ $identity->department ?: 'Department not recorded' }}
                                        <small class="block">{{ $identity->position ?: '' }}</small>
                                    @endif
                                </td>
                                <td data-label="Verification">
                                    @if ($identity->identity_verified_at)
                                        Verified
                                        <small class="block">{{ \App\Support\ClinicTime::formatSystemTimestamp($identity->identity_verified_at, 'M d, Y') }}</small>
                                        <small class="block">{{ $identity->identityVerifiedBy?->name ?: 'Reviewer unavailable' }}</small>
                                    @else
                                        <span class="text-amber-700">Verification pending</span>
                                    @endif
                                </td>
                                <td data-label="Patient link">
                                    @if ($identity->patient)
                                        <a class="text-blue-700 underline" href="{{ route('patients.show', $identity->patient) }}">
                                            {{ $identity->patient->patient_number }}
                                        </a>
                                    @else
                                        <span class="muted-cell">Not linked</span>
                                    @endif
                                </td>
                                <td data-label="Updated">
                                    {{ \App\Support\ClinicTime::formatSystemTimestamp($identity->updated_at, 'M d, Y') }}
                                </td>
                                <td data-label="Actions">
                                    <button type="button" wire:click="editIdentity({{ $identity->id }})" class="small-outline-button">Edit</button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8">No identity records match this search.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $identities->links() }}</div>
        </section>
    </main>
</div>
