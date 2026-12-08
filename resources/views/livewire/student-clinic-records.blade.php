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
                <a class="small-outline-button" href="{{ route('patients.show', $patient) }}">Patient chart</a>
                <button type="button" wire:click="openForm" class="primary-button">+ Add requirement</button>
            </div>
        </div>

        @if (session()->has('status'))
            <p class="clinical-notice" role="status">{{ session('status') }}</p>
        @endif

        <p class="clinical-notice" role="note">
            Use requirement names from the school’s current policy. Statuses and follow-up notes support administrative tracking and do not determine clinical eligibility or provide medical judgment.
        </p>

        <section class="directory-panel" aria-labelledby="student-attendance-heading">
            <div class="panel-heading">
                <div>
                    <strong id="student-attendance-heading">Actual clinic attendance</strong>
                    <small>Time-in/time-out is recorded only when Clinic Staff processes the student's physical arrival and departure. Booking time is kept separately.</small>
                </div>
                @if (! $openAttendance)
                    <button type="button" wire:click="openAttendanceForm" class="primary-button">Time in student</button>
                @else
                    <button type="button" wire:click="timeOutStudent" class="primary-button">Time out student</button>
                @endif
            </div>
            @error('attendance') <p class="clinical-error p-4" role="alert">{{ $message }}</p> @enderror

            @if ($openAttendance)
                <div class="clinical-notice">
                    <strong>Currently in clinic</strong>
                    <span> · {{ $openAttendance->visit_type === \App\Models\StudentClinicAttendance::VISIT_APPOINTMENT ? 'Appointment visit' : 'Walk-in visit' }}</span>
                    <span> · Time-in {{ $openAttendance->time_in_at->format('M d, Y g:i A') }}</span>
                    @if ($openAttendance->appointment)
                        <span> · Appointment {{ $openAttendance->appointment->appointment_code }}</span>
                    @endif
                </div>
            @endif

            @if ($showAttendanceForm)
                <form class="clinical-form" wire:submit="timeInStudent">
                    <div class="clinical-form-grid">
                        <label>Visit type
                            <select wire:model.live="attendanceVisitType" required>
                                <option value="{{ \App\Models\StudentClinicAttendance::VISIT_APPOINTMENT }}">Appointment</option>
                                <option value="{{ \App\Models\StudentClinicAttendance::VISIT_WALK_IN }}">Walk-in</option>
                            </select>
                            @error('attendanceVisitType') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        @if ($attendanceVisitType === \App\Models\StudentClinicAttendance::VISIT_APPOINTMENT)
                            <label>Today's appointment
                                <select wire:model="attendanceAppointmentId" required>
                                    <option value="">Select an appointment</option>
                                    @foreach ($todayAppointments as $appointment)
                                        <option value="{{ $appointment->id }}">
                                            {{ $appointment->appointment_code }} · {{ $appointment->scheduled_at->format('g:i A') }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('attendanceAppointmentId') <small class="clinical-error">{{ $message }}</small> @enderror
                            </label>
                        @endif
                    </div>
                    <div class="clinical-form-actions">
                        <button type="submit" class="primary-button">Record actual arrival</button>
                        <button type="button" wire:click="cancelAttendanceForm" class="small-outline-button destructive-action">Cancel</button>
                    </div>
                </form>
            @endif

            @if ($correctionAttendanceId)
                <form class="clinical-form" wire:submit="saveAttendanceCorrection">
                    <p class="text-sm font-semibold text-slate-800">Correct attendance timestamps</p>
                    <div class="clinical-form-grid">
                        <label>Corrected time-in
                            <input type="datetime-local" wire:model="correctionTimeIn" required>
                            @error('correctionTimeIn') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Corrected time-out
                            <input type="datetime-local" wire:model="correctionTimeOut">
                            @error('correctionTimeOut') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label class="clinical-form-wide">Correction reason
                            <input type="text" wire:model="correctionReason" maxlength="1000" required>
                            @error('correctionReason') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                    </div>
                    <div class="clinical-form-actions">
                        <button type="submit" class="primary-button">Save corrected timestamps</button>
                        <button type="button" wire:click="cancelAttendanceCorrection" class="small-outline-button destructive-action">Cancel</button>
                    </div>
                </form>
            @endif

            <div class="table-scroll">
                <table class="health-table min-w-[760px]">
                    <thead><tr><th>Visit</th><th>Original time-in</th><th>Original time-out</th><th>Effective timestamps</th><th>Staff / correction</th><th>Action</th></tr></thead>
                    <tbody>
                        @forelse ($attendanceHistory as $attendance)
                            <tr wire:key="student-clinic-attendance-{{ $attendance->id }}">
                                <td>
                                    {{ $attendance->visit_type === \App\Models\StudentClinicAttendance::VISIT_APPOINTMENT ? 'Appointment' : 'Walk-in' }}
                                    @if ($attendance->appointment)
                                        <small>{{ $attendance->appointment->appointment_code }} · booked {{ $attendance->appointment->scheduled_at->format('M d, Y g:i A') }}</small>
                                    @endif
                                </td>
                                <td>{{ $attendance->time_in_at->format('M d, Y g:i A') }}</td>
                                <td>{{ $attendance->time_out_at?->format('M d, Y g:i A') ?? 'Still in clinic' }}</td>
                                <td>
                                    @if ($attendance->time_in_corrected_at || $attendance->time_out_corrected_at)
                                        In {{ ($attendance->time_in_corrected_at ?? $attendance->time_in_at)->format('M d, Y g:i A') }}
                                        <br>
                                        Out {{ $attendance->time_out_corrected_at ? $attendance->time_out_corrected_at->format('M d, Y g:i A') : ($attendance->time_out_at ? $attendance->time_out_at->format('M d, Y g:i A') : 'Still in clinic') }}
                                    @else
                                        <span class="text-slate-500">No correction</span>
                                    @endif
                                </td>
                                <td>
                                    In: {{ $attendance->timeInBy?->name ?? 'Staff unavailable' }}
                                    @if ($attendance->timeOutBy)
                                        <br>Out: {{ $attendance->timeOutBy->name }}
                                    @endif
                                    @if ($attendance->corrected_by_user_id)
                                        <br>Corrected: {{ $attendance->corrected_at?->format('M d, Y g:i A') }} · {{ $attendance->correctedBy?->name }}
                                        <br><span class="text-slate-500">{{ $attendance->correction_reason }}</span>
                                    @endif
                                    @foreach ($attendance->correctionHistories as $correction)
                                        <details class="mt-2">
                                            <summary class="cursor-pointer text-xs font-semibold text-blue-800">
                                                Correction {{ $loop->iteration }} · {{ $correction->corrected_at->format('M d, Y g:i A') }}
                                            </summary>
                                            <p class="mt-1 text-xs text-slate-600">
                                                {{ $correction->correctedBy?->name ?? 'Staff unavailable' }}: {{ $correction->reason }}
                                            </p>
                                            <p class="text-xs text-slate-600">
                                                In {{ $correction->time_in_before->format('g:i A') }} → {{ $correction->time_in_after->format('g:i A') }}
                                                · Out {{ $correction->time_out_before?->format('g:i A') ?? 'none' }} → {{ $correction->time_out_after?->format('g:i A') ?? 'none' }}
                                            </p>
                                        </details>
                                    @endforeach
                                </td>
                                <td><button type="button" wire:click="openAttendanceCorrection({{ $attendance->id }})" class="small-outline-button">Correct</button></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-slate-500">No clinic attendance history is recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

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
