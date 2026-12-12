<div class="healthsync-dashboard student-identity-import-workspace">
    @include('livewire.partials.clinical-navigation', ['active' => 'identity-tracker'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Clinic / Student identity import'])

        <div class="page-heading">
            <div>
                <h2>Import student identities</h2>
                <p>Review and correct a local CSV or Excel worksheet before importing records.</p>
            </div>
            <a href="{{ route('patient-identities') }}" class="small-outline-button">Back to identity directory</a>
        </div>

        @if (session()->has('status'))
            <p class="clinical-notice" role="status">{{ session('status') }}</p>
        @endif

        <section class="directory-panel clinical-form-panel">
            <div class="panel-heading">
                <div>
                    <strong>Choose a CSV, TXT, or XLSX file</strong>
                    <small>Maximum 5 MB and 500 student rows. Processing stays in this application.</small>
                </div>
            </div>

            <form class="clinical-form" wire:submit="preview">
                <label>Student file
                    <input type="file" wire:model="upload" accept=".csv,.txt,.xlsx" required>
                    @error('upload') <small class="clinical-error">{{ $message }}</small> @enderror
                </label>
                <p class="text-sm text-slate-600">
                    Required columns: School ID, First Name, Last Name, and Year Level. Optional columns: Middle Name, Date of Birth, and Program. Format School ID as text in Excel to preserve leading zeroes.
                </p>
                <p class="clinical-notice" role="note">
                    Imports create unverified identity records only. They do not create or merge patient charts, verify school IDs, assign requirements, or add students to a queue. Clinic staff must check each ID against school records before linking it to a patient.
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
                        <strong>Import preview</strong>
                        <small>Correct rows before confirmation. Existing IDs and repeated rows are never overwritten.</small>
                    </div>
                    <span class="record-count">{{ count($previewRows) }} rows</span>
                </div>

                @error('previewRows')
                    <p class="clinical-notice" role="alert">{{ $message }}</p>
                @enderror

                <div class="table-scroll" role="region" aria-label="Scrollable student identity import preview table" tabindex="0">
                    <table class="health-table min-w-[1000px]">
                        <thead>
                            <tr>
                                <th>File row</th>
                                <th>School ID</th>
                                <th>First name</th>
                                <th>Middle name</th>
                                <th>Last name</th>
                                <th>Birth date</th>
                                <th>Program</th>
                                <th>Year level</th>
                                <th>Review</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($previewRows as $index => $row)
                                <tr wire:key="student-import-row-{{ $index }}">
                                    <td data-label="File row">{{ $row['row_number'] ?? $index + 2 }}</td>
                                    <td data-label="School ID">
                                        <input aria-label="School ID, row {{ $index + 2 }}" type="text" maxlength="50" wire:model="previewRows.{{ $index }}.school_id">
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
                                    <td data-label="Birth date">
                                        <input aria-label="Birth date, row {{ $index + 2 }}" type="date" wire:model="previewRows.{{ $index }}.date_of_birth">
                                    </td>
                                    <td data-label="Program">
                                        <input aria-label="Program, row {{ $index + 2 }}" type="text" maxlength="150" wire:model="previewRows.{{ $index }}.program">
                                    </td>
                                    <td data-label="Year level">
                                        <select aria-label="Year level, row {{ $index + 2 }}" wire:model="previewRows.{{ $index }}.year_level">
                                            <option value="">Select</option>
                                            @foreach ($yearLevels as $yearLevel)
                                                <option value="{{ $yearLevel }}">{{ $yearLevel }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td data-label="Review">
                                        @if (($row['errors'] ?? []) !== [])
                                            <span class="text-amber-800">Skipped</span>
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
