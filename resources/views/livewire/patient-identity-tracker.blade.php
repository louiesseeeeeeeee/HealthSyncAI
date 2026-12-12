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
                <a href="{{ route('patient-identities.import') }}" class="small-outline-button">Import student CSV / XLSX</a>
                @if ($canResolveDuplicates)
                    <button type="button" wire:click="openDuplicateResolver" class="small-outline-button">Resolve duplicates</button>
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

        @if ($showDuplicateResolver)
            <section class="directory-panel space-y-4" aria-labelledby="duplicate-resolver-heading">
                <div class="panel-heading">
                    <div>
                        <strong id="duplicate-resolver-heading">Resolve possible duplicate identities</strong>
                        <small>Student numbers and employee numbers are matched separately after trimming spaces and ignoring letter case. No records are merged automatically.</small>
                    </div>
                    <button type="button" wire:click="closeDuplicateResolver" class="small-outline-button">Close</button>
                </div>

                @error('duplicateKeepIds') <p class="clinical-error" role="alert">{{ $message }}</p> @enderror
                @error('duplicateResolution') <p class="clinical-error" role="alert">{{ $message }}</p> @enderror

                @forelse ($duplicateGroups as $groupKey => $group)
                    <article wire:key="duplicate-group-{{ $groupKey }}" class="rounded-xl border border-slate-200 p-4">
                        <div class="mb-3">
                            <h3 class="font-semibold text-slate-900">{{ $group['label'] }}: {{ $group['identifier'] }}</h3>
                            <p class="text-sm text-slate-600">{{ str($group['type'])->title() }} duplicate group · {{ count($group['record_ids']) }} records</p>
                        </div>

                        <div class="grid grid-cols-1 gap-3 lg:grid-cols-2">
                            @foreach ($group['records'] as $identity)
                                <label
                                    wire:key="duplicate-identity-{{ $identity->id }}"
                                    class="block cursor-pointer rounded-lg border border-slate-200 p-3 {{ $duplicateKeepIds[$groupKey] === (string) $identity->id ? 'border-blue-600 bg-blue-50' : 'border-slate-200' }}"
                                >
                                    <span class="flex items-start gap-3">
                                        <input
                                            type="radio"
                                            name="duplicate-keep-{{ $groupKey }}"
                                            value="{{ $identity->id }}"
                                            wire:model.live="duplicateKeepIds.{{ $groupKey }}"
                                            class="mt-1"
                                            @disabled($showDuplicateReview)
                                        >
                                        <span class="min-w-0">
                                            <span class="block font-semibold text-slate-900">{{ $identity->last_name }}, {{ $identity->first_name }} {{ $identity->middle_name }}</span>
                                            <span class="mt-1 block text-sm text-slate-600">
                                                @if ($identity->identity_type === 'student')
                                                    {{ $identity->program ?: 'Program not recorded' }} · {{ $identity->year_level ?: 'Year level not recorded' }}
                                                @else
                                                    {{ $identity->department ?: 'Department not recorded' }} · {{ $identity->position ?: 'Position not recorded' }}
                                                @endif
                                            </span>
                                            <span class="block text-sm text-slate-600">DOB: {{ $identity->date_of_birth?->format('M d, Y') ?: 'Not recorded' }}</span>
                                            @if ($identity->patient_id !== null)
                                                <span class="mt-1 block text-sm font-medium text-amber-800">Patient link: {{ $identity->patient?->patient_number ?: 'linked patient record' }}</span>
                                            @else
                                                <span class="mt-1 block text-sm text-slate-600">No patient record linked</span>
                                            @endif
                                            @foreach ($identity->duplicate_protection_warnings as $warning)
                                                <span class="mt-1 block text-sm font-medium text-rose-700">{{ $warning }}</span>
                                            @endforeach
                                            @if ($duplicateKeepIds[$groupKey] === (string) $identity->id)
                                                <span class="mt-2 inline-flex rounded-full bg-emerald-100 px-2 py-1 text-xs font-semibold text-emerald-800">Record to keep</span>
                                            @endif
                                        </span>
                                    </span>
                                </label>
                            @endforeach
                        </div>

                        @error("duplicateKeepIds.$groupKey") <p class="clinical-error mt-2" role="alert">{{ $message }}</p> @enderror
                        @if ($showDuplicateReview)
                            <p class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
                                Review: keep identity #{{ $duplicateKeepIds[$groupKey] }}. Other unlinked identities in this group will be permanently deleted. Linked records will be retained and reported.
                            </p>
                        @endif
                    </article>
                @empty
                    <p class="clinical-notice" role="status">No possible duplicate student or employee identifiers remain.</p>
                @endforelse

                @if ($duplicateGroups !== [])
                    <div class="flex flex-wrap gap-2">
                        @if (! $showDuplicateReview)
                            <button type="button" wire:click="reviewDuplicateResolution" class="primary-button">Review selection</button>
                        @else
                            <button
                                type="button"
                                wire:click="resolveDuplicates"
                                wire:confirm="Permanently delete only eligible unlinked duplicate identity records? Linked identities and all clinical records will be preserved."
                                class="small-outline-button destructive-action"
                            >Confirm deletion</button>
                            <button type="button" wire:click="$set('showDuplicateReview', false)" class="small-outline-button">Change selection</button>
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

            <div class="table-scroll" role="region" aria-label="Scrollable student and employee identities table" tabindex="0">
                <table class="health-table">
                    <thead>
                        <tr>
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
                                <td colspan="7">No identity records match this search.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $identities->links() }}</div>
        </section>
    </main>
</div>
