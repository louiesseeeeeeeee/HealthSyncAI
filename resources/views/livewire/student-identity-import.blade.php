<div class="healthsync-dashboard student-identity-import-workspace">
    @include('livewire.partials.clinical-navigation', ['active' => 'identity-tracker'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Clinic / Student identity import'])

        <div class="page-heading">
            <div>
                <h2>Student &amp; Employee Identity Import</h2>
                <p>Import either identity type independently. Records are added as unverified identities.</p>
            </div>
            <a href="{{ route('patient-identities') }}" class="small-outline-button">Back to identity directory</a>
        </div>

        @if (session()->has('status'))
            <p class="clinical-notice" role="status">{{ session('status') }}</p>
        @endif

        @if ($importSummary !== [])
            <section class="directory-panel" role="status">
                <div class="panel-heading">
                    <strong>Import summary</strong>
                    <span>Successful: {{ $importSummary['successful'] }} · Skipped: {{ $importSummary['skipped'] }} · Failed: {{ $importSummary['failed'] }}</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="health-table min-w-[600px]">
                        <thead><tr><th>File row</th><th>Result</th><th>Reason</th></tr></thead>
                        <tbody>
                            @foreach ($importSummary['records'] as $record)
                                <tr wire:key="identity-import-result-{{ $loop->index }}">
                                    <td>{{ $record['row_number'] }}</td>
                                    <td>{{ $record['status'] }}</td>
                                    <td>{{ $record['reason'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <section class="directory-panel clinical-form-panel">
            <div class="panel-heading">
                <div>
                    <strong>Choose a CSV, TXT, or XLSX file</strong>
                    <small>Maximum 5 MB and 500 identity rows. Processing stays in this application.</small>
                </div>
            </div>

            <form class="clinical-form" wire:submit="preview">
                <label>Identity type
                    <select wire:model.live="identityType">
                        <option value="student">Student</option>
                        <option value="employee">Employee</option>
                    </select>
                </label>
                <label>{{ ucfirst($identityType) }} file
                    <input type="file" wire:model="upload" accept=".csv,.txt,.xlsx" required>
                    @error('upload') <small class="clinical-error">{{ $message }}</small> @enderror
                </label>
                <p class="text-sm text-slate-600" wire:loading.remove wire:target="identityType">
                    @if ($identityType === 'student')
                        Required student columns: Student Number, First Name, Last Name, and Date of Birth. Middle Name, Year Level, Section, and Program are optional. Format Student Number as text in Excel to preserve leading zeroes.
                    @else
                        Required employee columns: Employee Number, First Name, and Last Name. Middle Name, Date of Birth, Department, and Position are optional. No department or position is fabricated.
                    @endif
                </p>
                <div class="flex flex-wrap gap-2">
                    <button class="small-outline-button" type="button" wire:click="downloadStudentTemplate">Download student template</button>
                    <button class="small-outline-button" type="button" wire:click="downloadEmployeeTemplate">Download employee template</button>
                </div>
                <p class="clinical-notice" role="note">
                    Imports create unverified identity records only. They do not create or merge patient charts, verify identities, or add patients to a queue.
                </p>
                <div class="clinical-form-actions">
                    <button class="primary-button" type="submit" wire:loading.attr="disabled" wire:target="upload,preview">
                        <span wire:loading.remove wire:target="preview">Preview import</span>
                        <span wire:loading wire:target="preview">Reading file…</span>
                    </button>
                </div>
            </form>
        </section>

        @if ($previewRows !== [])
            <section class="directory-panel">
                <div class="panel-heading">
                    <div>
                        <strong>{{ ucfirst($identityType) }} import preview</strong>
                        <small>Correct rows before confirmation. Existing IDs and repeated rows are never overwritten.</small>
                    </div>
                    <span class="record-count">{{ count($previewRows) }} rows</span>
                </div>

                @error('previewRows')
                    <p class="clinical-notice" role="alert">{{ $message }}</p>
                @enderror

                <div class="table-scroll">
                    <table class="health-table min-w-[1000px]">
                        <thead>
                            <tr>
                                <th>File row</th>
                                <th>{{ $identityType === 'student' ? 'Student Number' : 'Employee Number' }}</th>
                                <th>First name</th>
                                <th>Middle name</th>
                                <th>Last name</th>
                                <th>Date of birth</th>
                                @if ($identityType === 'student')
                                    <th>Year level</th>
                                    <th>Section</th>
                                    <th>Program</th>
                                @else
                                    <th>Department</th>
                                    <th>Position</th>
                                @endif
                                <th>Review</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($previewRows as $index => $row)
                                <tr wire:key="student-import-row-{{ $index }}">
                                    <td data-label="File row">{{ $row['row_number'] ?? $index + 2 }}</td>
                                    <td data-label="Identity number">
                                        <input aria-label="Identity number, row {{ $index + 2 }}" type="text" maxlength="50" wire:model="previewRows.{{ $index }}.{{ $identityType === 'student' ? 'school_id' : 'employee_id' }}">
                                    </td>
                                    <td data-label="First name">
                                        <input aria-label="First name, row {{ $index + 2 }}" type="text" maxlength="100" wire:model="previewRows.{{ $index }}.first_name">
                                    </td>
                                    <td data-label="Middle name">
                                        <input aria-label="Middle name, row {{ $index + 2 }}" type="text" maxlength="100" wire:model="previewRows.{{ $index }}.middle_name">
                                    </td>
                                    <td data-label="Last name">
                                        <input aria-label="Last name, row {{ $index + 2 }}" type="text" maxlength="100" wire:model="previewRows.{{ $index }}.last_name">
                                    </td>
                                    <td data-label="Date of birth"><input aria-label="Date of birth, row {{ $index + 2 }}" type="date" wire:model="previewRows.{{ $index }}.date_of_birth" @required($identityType === 'student')></td>
                                    @if ($identityType === 'student')
                                        <td data-label="Year level">
                                            <select aria-label="Year level, row {{ $index + 2 }}" wire:model="previewRows.{{ $index }}.year_level">
                                                <option value="">Optional</option>
                                                @foreach ($yearLevels as $yearLevel)
                                                    <option value="{{ $yearLevel }}">{{ $yearLevel }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td data-label="Section"><input aria-label="Section, row {{ $index + 2 }}" type="text" maxlength="100" wire:model="previewRows.{{ $index }}.section"></td>
                                        <td data-label="Program"><input aria-label="Program, row {{ $index + 2 }}" type="text" maxlength="150" wire:model="previewRows.{{ $index }}.program"></td>
                                    @else
                                        <td data-label="Department"><input aria-label="Department, row {{ $index + 2 }}" type="text" maxlength="150" wire:model="previewRows.{{ $index }}.department"></td>
                                        <td data-label="Position"><input aria-label="Position, row {{ $index + 2 }}" type="text" maxlength="150" wire:model="previewRows.{{ $index }}.position"></td>
                                    @endif
                                    <td data-label="Review">
                                        @if (($row['errors'] ?? []) !== [])
                                            <span class="{{ ($row['import_status'] ?? '') === 'failed' ? 'text-rose-800' : 'text-amber-800' }}">{{ ucfirst($row['import_status'] ?? 'Skipped') }}</span>
                                            @foreach ($row['errors'] as $error)
                                                <small class="clinical-error block">{{ $error }}</small>
                                            @endforeach
                                        @else
                                            <span class="text-emerald-800">Ready</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="clinical-form-actions p-4">
                    <button
                        class="primary-button"
                        type="button"
                        wire:click="saveImport"
                        wire:confirm="Import the ready rows as unverified identities? Existing records will not be changed."
                        wire:loading.attr="disabled"
                    >Confirm import</button>
                    <button class="small-outline-button destructive-action" type="button" wire:click="discardPreview">Discard preview</button>
                </div>
            </section>
        @endif
    </main>
</div>
