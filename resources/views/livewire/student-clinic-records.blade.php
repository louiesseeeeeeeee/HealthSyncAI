<div class="healthsync-dashboard student-clinic-records-workspace">
    @include('livewire.partials.clinical-navigation', ['active' => 'patients'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Clinic / Student clinic records'])

        <div class="page-heading">
            <div>
                <h2>Student clinic records</h2>
                <p>{{ $identity->last_name }}, {{ $identity->first_name }} · School ID {{ $identity->school_id }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a class="small-outline-button" href="{{ route('patients', ['patient' => ($patient)?->id ?? $patient]) }}">Patient chart</a>
                <button type="button" wire:click="openForm" class="primary-button">+ Add requirement</button>
            </div>
        </div>

        @if (session()->has('status'))
            <div x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms><div wire:key="status-{{ md5((string) session('status') . microtime(true)) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms><p class="clinical-notice" role="status">{{ session('status') }}</p></div></div>
        @endif

        <p class="clinical-notice" role="note">
            Use requirement names from the school’s current policy. Statuses and follow-up notes support administrative tracking and do not determine clinical eligibility or provide medical judgment.
        </p>

        @if ($showForm)
            <section class="directory-panel clinical-form-panel">
                <div class="panel-heading">
                    <strong>{{ $editingRequirementId ? 'Update requirement' : 'Add requirement' }}</strong>
                    <button class="small-outline-button destructive-action" type="button" wire:click="cancelForm">Close</button>
                </div>

                <form class="clinical-form" wire:submit="saveRequirement">
                    <div class="clinical-form-grid">
                        <label>Requirement name
                            <input type="text" wire:model="requirementName" required maxlength="150">
                            @error('requirementName') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Status
                            <select wire:model="status" required>
                                <option value="pending">Pending</option>
                                <option value="submitted">Submitted</option>
                                <option value="verified">Verified</option>
                                <option value="not_applicable">Not applicable</option>
                            </select>
                            @error('status') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Follow-up date <span class="font-normal text-slate-400">Optional</span>
                            <input type="date" wire:model="followUpAt">
                            @error('followUpAt') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label class="clinical-form-wide">Assessment / review note <span class="font-normal text-slate-400">Optional</span>
                            <textarea wire:model="assessment" rows="3" maxlength="5000"></textarea>
                            @error('assessment') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label class="clinical-form-wide">Intervention / next step <span class="font-normal text-slate-400">Optional</span>
                            <textarea wire:model="intervention" rows="3" maxlength="5000"></textarea>
                            @error('intervention') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                    </div>
                    <div class="clinical-form-actions">
                        <button class="primary-button" type="submit">Save requirement</button>
                        <button class="small-outline-button destructive-action" type="button" wire:click="cancelForm">Cancel</button>
                    </div>
                </form>
            </section>
        @endif

        <section class="directory-panel">
            <div class="panel-heading">
                <div>
                    <strong>Requirements checklist</strong>
                    <small>Every meaningful update is retained with the assessment, next step, date, and staff member.</small>
                </div>
                <span class="record-count">{{ $requirements->count() }} items</span>
            </div>

            <div class="divide-y divide-slate-100">
                @forelse ($requirements as $requirement)
                    <article wire:key="student-requirement-{{ $requirement->id }}" class="space-y-4 p-5">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <h3 class="text-base font-semibold text-slate-900">{{ $requirement->requirement_name }}</h3>
                                <p class="mt-1 text-sm text-slate-600">
                                    Status: <span class="font-medium">{{ str($requirement->status)->replace('_', ' ')->title() }}</span>
                                    · Updated {{ \App\Support\ClinicTime::formatSystemTimestamp($requirement->updated_at, 'M d, Y') }}
                                    @if ($requirement->follow_up_at)
                                        · Follow-up {{ $requirement->follow_up_at->format('M d, Y') }}
                                    @endif
                                </p>
                            </div>
                            <button type="button" wire:click="editRequirement({{ $requirement->id }})" class="small-outline-button">Update</button>
                        </div>

                        @if ($requirement->assessment || $requirement->intervention)
                            <div class="grid gap-4 rounded-lg bg-slate-50 p-4 md:grid-cols-2">
                                @if ($requirement->assessment)
                                    <div>
                                        <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Latest assessment</h4>
                                        <p class="mt-1 whitespace-pre-line text-sm text-slate-800">{{ $requirement->assessment }}</p>
                                    </div>
                                @endif
                                @if ($requirement->intervention)
                                    <div>
                                        <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Next step</h4>
                                        <p class="mt-1 whitespace-pre-line text-sm text-slate-800">{{ $requirement->intervention }}</p>
                                    </div>
                                @endif
                            </div>
                        @endif

                        <details class="rounded-lg border border-slate-200 p-4">
                            <summary class="cursor-pointer text-sm font-semibold text-blue-800">
                                Follow-up history ({{ $requirement->histories->count() }})
                            </summary>
                            <ol class="mt-4 space-y-4">
                                @foreach ($requirement->histories as $history)
                                    <li wire:key="student-requirement-history-{{ $history->id }}" class="border-l-2 border-blue-200 pl-4">
                                        <p class="text-sm font-semibold text-slate-800">
                                            {{ str($history->status)->replace('_', ' ')->title() }}
                                            · {{ \App\Support\ClinicTime::formatSystemTimestamp($history->created_at, 'M d, Y h:i A') }}
                                            · {{ $history->recordedBy?->name ?: 'Staff account unavailable' }}
                                        </p>
                                        @if ($history->follow_up_at)
                                            <p class="mt-1 text-xs text-slate-500">Follow-up: {{ $history->follow_up_at->format('M d, Y') }}</p>
                                        @endif
                                        @if ($history->assessment)
                                            <p class="mt-2 whitespace-pre-line text-sm text-slate-700"><strong>Assessment:</strong> {{ $history->assessment }}</p>
                                        @endif
                                        @if ($history->intervention)
                                            <p class="mt-1 whitespace-pre-line text-sm text-slate-700"><strong>Next step:</strong> {{ $history->intervention }}</p>
                                        @endif
                                    </li>
                                @endforeach
                            </ol>
                        </details>
                    </article>
                @empty
                    <p class="p-5 text-sm text-slate-600">No requirements are recorded for this verified student identity.</p>
                @endforelse
            </div>
        </section>
    </main>
</div>
