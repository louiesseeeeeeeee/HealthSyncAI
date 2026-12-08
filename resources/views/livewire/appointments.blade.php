<div class="healthsync-dashboard">
    @include('livewire.partials.clinical-navigation', ['active' => 'appointments'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Clinic / Appointments & queue'])

        <div class="page-heading appointment-heading">
            <div>
                <h2>Appointments &amp; queue</h2>
                <p>Schedule and monitor patient appointments.</p>
            </div>
            <div class="heading-actions">
                <div class="view-toggle">
                    <button type="button" wire:click="$set('viewMode', 'list')" @class(['selected' => $viewMode === 'list'])>List View</button>
                    <button type="button" wire:click="$set('viewMode', 'calendar')" @class(['selected' => $viewMode === 'calendar'])>Calendar View</button>
                </div>
                <button class="primary-button" type="button" wire:click="openForm">Schedule Appointment</button>
            </div>
        </div>

        @if (session()->has('status'))
            <p class="clinical-notice" role="status">{{ session('status') }}</p>
        @endif

        <div class="date-navigation">
            <div>
                <small>SELECTED DATE</small>
                <strong>{{ \App\Support\ClinicTime::formatAppointment($selectedDate, 'l, F d, Y') }}</strong>
            </div>
            <div class="date-buttons">
                <button type="button" wire:click="previousDay" aria-label="Previous day">‹</button>
                <button type="button" wire:click="today">Today</button>
                <button type="button" wire:click="nextDay" aria-label="Next day">›</button>
            </div>
        </div>

        <div class="appointment-stats">
            <div class="appointment-stat"><span class="stat-icon calendar-icon">▣</span><div><small>Today's Total</small><strong>{{ $totalCount }}</strong></div></div>
            <div class="appointment-stat"><span class="stat-icon pending-icon">♧</span><div><small>Pending</small><strong>{{ $pendingCount }}</strong></div></div>
            <div class="appointment-stat"><span class="stat-icon completed-icon">▦</span><div><small>Completed</small><strong>{{ $completedCount }}</strong></div></div>
        </div>

        <section class="directory-panel">
            <div class="panel-heading">
                <div>
                    <strong>Provider duty status</strong>
                    <small>Appointment schedules do not make a provider available. Only providers marked On Duty can receive new bookings.</small>
                </div>
            </div>
            <div class="grid gap-3 p-5 sm:grid-cols-2 xl:grid-cols-3">
                @forelse ($dutyProviders as $dutyProvider)
                    <article wire:key="provider-duty-{{ $dutyProvider->id }}" class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <h3 class="font-semibold text-slate-900">{{ $dutyProvider->user?->name ?? $dutyProvider->name }}</h3>
                                <p class="text-xs text-slate-500">{{ $dutyProvider->user?->roleLabel() ?? str($dutyProvider->provider_type)->title() }}</p>
                            </div>
                            <span @class([
                                'rounded-full px-2.5 py-1 text-xs font-semibold',
                                'bg-emerald-100 text-emerald-800' => $dutyProvider->duty_status === \App\Models\ClinicProvider::DUTY_ON_DUTY,
                                'bg-amber-100 text-amber-800' => in_array($dutyProvider->duty_status, [\App\Models\ClinicProvider::DUTY_ON_BREAK, \App\Models\ClinicProvider::DUTY_LUNCH_BREAK], true),
                                'bg-slate-200 text-slate-700' => ! in_array($dutyProvider->duty_status, [\App\Models\ClinicProvider::DUTY_ON_DUTY, \App\Models\ClinicProvider::DUTY_ON_BREAK, \App\Models\ClinicProvider::DUTY_LUNCH_BREAK], true),
                            ])>{{ $dutyProvider->dutyStatusLabel() }}</span>
                        </div>
                        @if ($dutyProvider->duty_status_changed_at)
                            <p class="mt-2 text-xs text-slate-500">Changed {{ $dutyProvider->duty_status_changed_at->format('M j, Y g:i A') }}</p>
                        @endif
                    </article>
                @empty
                    <p class="text-sm text-slate-600">No active Physician or Dentist provider accounts are configured.</p>
                @endforelse
            </div>
            <form class="clinical-form border-t border-slate-100" wire:submit="overrideProviderDutyStatus">
                <p class="text-sm font-semibold text-slate-800">Manual availability override</p>
                <p class="text-sm text-slate-600">Overrides are audited. Existing appointments are kept and flagged for review if availability is withdrawn.</p>
                <div class="clinical-form-grid">
                    <label>Provider
                        <select wire:model="dutyOverrideProviderId" required>
                            <option value="">Select a Physician or Dentist</option>
                            @foreach ($dutyProviders as $dutyProvider)
                                <option value="{{ $dutyProvider->id }}">{{ $dutyProvider->user?->name ?? $dutyProvider->name }}</option>
                            @endforeach
                        </select>
                        @error('dutyOverrideProviderId') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <label>Override status
                        <select wire:model="dutyOverrideStatus" required>
                            <option value="{{ \App\Models\ClinicProvider::DUTY_ON_DUTY }}">On Duty / Available</option>
                            <option value="{{ \App\Models\ClinicProvider::DUTY_UNAVAILABLE }}">Unavailable</option>
                        </select>
                        @error('dutyOverrideStatus') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                    <label class="clinical-form-wide">Reason for override
                        <input type="text" wire:model="dutyOverrideReason" maxlength="500" required>
                        @error('dutyOverrideReason') <small class="clinical-error">{{ $message }}</small> @enderror
                    </label>
                </div>
                <div class="clinical-form-actions">
                    <button class="primary-button" type="submit">Save audited override</button>
                </div>
            </form>
        </section>

        @if ($providerDutyConflicts->isNotEmpty())
            <section class="directory-panel border-amber-300" aria-labelledby="provider-duty-conflicts-heading">
                <div class="panel-heading">
                    <div>
                        <strong id="provider-duty-conflicts-heading">Provider availability conflicts</strong>
                        <small>These existing appointments were preserved when provider availability changed. Review and resolve each one.</small>
                    </div>
                    <span class="record-count">{{ $providerDutyConflicts->count() }} to review</span>
                </div>
                <div class="divide-y divide-slate-100">
                    @foreach ($providerDutyConflicts as $conflict)
                        <article wire:key="provider-duty-conflict-{{ $conflict->id }}" class="flex flex-wrap items-start justify-between gap-4 p-5">
                            <div>
                                <h3 class="font-semibold text-slate-900">{{ $conflict->appointment?->patient?->full_name ?? 'Patient record unavailable' }}</h3>
                                <p class="text-sm text-slate-600">
                                    {{ $conflict->clinicProvider?->name ?? 'Provider' }}
                                    · {{ $conflict->appointment?->appointment_code ?? 'Appointment' }}
                                    · {{ $conflict->appointment?->scheduled_at?->format('M j, Y g:i A') ?? 'Schedule unavailable' }}
                                </p>
                                <p class="mt-1 text-xs text-amber-800">
                                    Provider status changed to {{ str($conflict->dutyStatusEvent?->new_status ?? 'unavailable')->replace('_', ' ')->title() }}
                                    · flagged {{ $conflict->flagged_at->format('M j, Y g:i A') }}
                                </p>
                            </div>
                            <button class="small-outline-button" type="button" wire:click="reviewProviderDutyConflict({{ $conflict->id }})">Mark reviewed</button>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="directory-panel appointment-slot-panel">
            <div class="panel-heading">
                <div>
                    <strong>Appointment time availability</strong>
                    <small>Hourly capacity for {{ \App\Support\ClinicTime::formatAppointment($selectedDate, 'F d, Y') }}. Pending patient requests count as reserved.</small>
                </div>
                <label>Filter availability by provider
                    <select wire:model.live="availabilityProviderFilterId" class="filter-select">
                        <option value="">Any active provider</option>
                        @foreach ($clinicProviders as $clinicProvider)
                            <option value="{{ $clinicProvider->id }}">{{ $clinicProvider->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Configure schedule for
                    <select wire:model.live="scheduleProviderUserId" class="filter-select">
                        <option value="">Select a physician or dentist</option>
                        @foreach ($physicians as $physician)
                            <option value="{{ $physician->id }}">{{ $physician->name }} · {{ ucfirst($physician->role) }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="primary-button" type="button" wire:click="activateSchedule" @disabled(! $scheduleProviderUserId && ! $availabilityProviderFilterId)>Activate Schedule</button>
            </div>
            @error('scheduleProviderUserId') <p class="clinical-error" role="alert">{{ $message }}</p> @enderror
            @error('availabilityProviderFilterId') <p class="clinical-error" role="alert">{{ $message }}</p> @enderror
            @if ($availabilityProviderFilterId && ! collect($dailySlots)->contains(fn (array $slot): bool => $slot['provider_available']))
                <p class="clinical-notice" role="status">No active provider availability is configured for this date. Choose a physician or dentist above to configure a schedule.</p>
            @endif
            @if ($dailySlots === [])
                <p class="empty-state">No appointment slots are offered on this date.</p>
            @else
                <div class="appointment-slot-grid">
                    @foreach ($dailySlots as $slot)
                        <article @class([
                            'appointment-time-slot',
                            'is-full' => $slot['remaining'] === 0,
                            'is-past' => $slot['past'],
                        ]) wire:key="appointment-slot-{{ $selectedDate }}-{{ $slot['time'] }}">
                            <div class="appointment-time-slot-heading">
                                <strong>{{ $slot['label'] }}</strong>
                                @if ($slot['past'])
                                    <span class="appointment-slot-badge">Past</span>
                                @elseif ($slot['closed'])
                                    <span class="appointment-slot-badge">Lunch break</span>
                                @elseif (! $slot['provider_available'])
                                    <span class="appointment-slot-badge">No provider scheduled</span>
                                @elseif ($slot['remaining'] === 0)
                                    <span class="appointment-slot-badge">Full</span>
                                @else
                                    <span class="appointment-slot-badge">{{ $slot['remaining'] }} open</span>
                                @endif
                            </div>
                            <p>{{ $slot['reserved'] }} of {{ $slot['capacity'] }} places reserved this hour</p>
                            @if ($slot['available'])
                                <button
                                    class="small-outline-button"
                                    type="button"
                                    wire:click="scheduleWalkInAt('{{ $selectedDate }} {{ $slot['time'] }}')"
                                >Add walk-in</button>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        @if ($showProviderSchedule)
            <section class="directory-panel">
                <div class="panel-heading">
                    <div>
                        <strong>{{ $scheduleProvider?->name ?: 'Provider' }} availability</strong>
                        <small>Manage date-specific appointment availability. Public requests use only active provider schedules.</small>
                    </div>
                    <button class="small-outline-button" type="button" wire:click="closeProviderSchedule">Close schedule</button>
                </div>

                @if ($providerSchedules->isEmpty())
                    <p class="clinical-notice">No schedule is configured for {{ \App\Support\ClinicTime::formatAppointment($scheduleDate, 'F d, Y') }}. Add a weekday time range below to activate availability.</p>
                @else
                    <div class="table-scroll">
                        <table class="health-table min-w-[640px]">
                            <thead><tr><th>Date</th><th>Available time</th><th>Status</th><th>Reason</th><th>Action</th></tr></thead>
                            <tbody>
                                @foreach ($providerSchedules as $providerSchedule)
                                    <tr wire:key="provider-schedule-{{ $providerSchedule->id }}">
                                        <td>{{ \App\Support\ClinicTime::formatAppointment($providerSchedule->scheduled_date, 'M j, Y') }}</td>
                                        <td>{{ \App\Support\ClinicTime::formatAppointment($providerSchedule->start_time, 'g:i A') }}–{{ \App\Support\ClinicTime::formatAppointment($providerSchedule->end_time, 'g:i A') }}</td>
                                        <td>{{ ucfirst($providerSchedule->availability_status) }}</td>
                                        <td>{{ $providerSchedule->reason ?: '—' }}</td>
                                        <td><button class="small-outline-button" type="button" wire:click="editProviderSchedule({{ $providerSchedule->id }})">Edit</button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <form class="clinical-form border-t border-slate-100" wire:submit="saveProviderSchedule">
                    <div class="clinical-form-grid">
                        <label>Schedule date
                            <input type="date" wire:model="scheduleDate" min="{{ \App\Support\ClinicTime::today()->toDateString() }}" max="{{ \App\Support\ClinicTime::today()->addDays(90)->toDateString() }}" @disabled($editingProviderScheduleId !== null) required>
                            @error('scheduleDate') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Starts at
                            <input type="time" wire:model="scheduleStartTime" min="08:00" max="16:30" required>
                            @error('scheduleStartTime') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Ends at
                            <input type="time" wire:model="scheduleEndTime" min="08:30" max="17:00" required>
                            @error('scheduleEndTime') <small class="clinical-error">{{ $message }}</small> @enderror
                            <small>End time is exclusive; latest appointment slot begins at 4:30 PM.</small>
                        </label>
                        <label>Availability
                            <select wire:model="scheduleAvailabilityStatus" required>
                                <option value="available">Available</option>
                                <option value="unavailable">Unavailable</option>
                            </select>
                            @error('scheduleAvailabilityStatus') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label class="clinical-form-wide">Reason or note
                            <input type="text" wire:model="scheduleReason" maxlength="1000">
                            @error('scheduleReason') <small class="clinical-error">{{ $message }}</small> @enderror
                            <small>Required for unavailable periods. Existing bookings prevent availability from being withdrawn or moved.</small>
                        </label>
                    </div>
                    <div class="clinical-form-actions">
                        <button class="primary-button" type="submit">{{ $editingProviderScheduleId ? 'Save schedule changes' : 'Save availability' }}</button>
                        @if ($editingProviderScheduleId)
                            <button class="small-outline-button" type="button" wire:click="cancelProviderScheduleEdit">Cancel edit</button>
                        @endif
                    </div>
                </form>
            </section>
        @endif

        @if ($showForm)
            <section class="directory-panel clinical-form-panel">
                <div class="panel-heading">
                    <strong>{{ $editingAppointmentId ? 'Edit Appointment' : 'Schedule Appointment' }}</strong>
                    <button class="small-outline-button destructive-action" type="button" wire:click="cancelForm">Close</button>
                </div>
                <form class="clinical-form" wire:submit="saveAppointment">
                    <p class="clinical-notice" role="note">AI duplicate screening checks the selected patient, appointment time, and type. Possible matches are sent to active clinic staff for review; scheduling capacity rules still apply.</p>
                    <div class="clinical-form-grid">
                        <label>Patient
                            <select wire:model="patientId" required @disabled($editingAppointmentId !== null)>
                                <option value="">Select a patient</option>
                                @foreach ($patients as $patient)
                                    <option value="{{ $patient->id }}">{{ $patient->patient_number }} — {{ $patient->full_name }}</option>
                                @endforeach
                            </select>
                            @error('patientId') <small class="clinical-error">{{ $message }}</small> @enderror
                            @if ($editingAppointmentId !== null)
                                <small>Appointment patient cannot be changed after creation.</small>
                            @endif
                        </label>
                        <label>Date and time
                            <input type="datetime-local" wire:model="scheduledAt" required>
                            @error('scheduledAt') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Provider
                            <input type="text" wire:model="provider" required maxlength="150">
                            @error('provider') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Clinic provider schedule
                            <select wire:model="clinicProviderId">
                                <option value="">Use any available provider</option>
                                @foreach ($clinicProviders as $clinicProvider)
                                    <option value="{{ $clinicProvider->id }}">{{ $clinicProvider->name }}{{ $clinicProvider->provider_type ? ' · '.$clinicProvider->provider_type : '' }}</option>
                                @endforeach
                            </select>
                            @error('clinicProviderId') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Assigned physician (optional)
                            <select wire:model="physicianUserId">
                                <option value="">Not assigned</option>
                                @foreach ($physicians as $physician)
                                    <option value="{{ $physician->id }}">{{ $physician->name }}</option>
                                @endforeach
                            </select>
                            @error('physicianUserId') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                        <label>Appointment type
                            <select wire:model="appointmentType" required>
                                <option value="General Medical">General Medical</option>
                                <option value="General Consultation">General Consultation</option>
                                <option value="Follow-up">Follow-up</option>
                                <option value="Laboratory Review">Laboratory Review</option>
                                <option value="Walk-in Consultation">Walk-in Consultation</option>
                                <option value="Other">Other</option>
                            </select>
                            @error('appointmentType') <small class="clinical-error">{{ $message }}</small> @enderror
                            <small>Use General Medical to schedule a student or patient for a clinic consultation.</small>
                        </label>
                        <label>Status
                            <select wire:model="status" required>
                                <option value="pending">Pending</option>
                                <option value="scheduled">Scheduled</option>
                                <option value="in_progress">In Progress</option>
                                <option value="completed">Completed</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </label>
                        @if ($status === 'cancelled')
                            <label class="clinical-form-wide">Cancellation reason (optional)
                                <textarea wire:model="cancellationReason" rows="2" maxlength="1000"></textarea>
                                @error('cancellationReason') <small class="clinical-error">{{ $message }}</small> @enderror
                            </label>
                        @endif
                        <label class="clinical-form-wide">Notes
                            <textarea wire:model="notes" rows="2" maxlength="5000"></textarea>
                            @error('notes') <small class="clinical-error">{{ $message }}</small> @enderror
                        </label>
                    </div>
                    <div class="clinical-form-actions">
                        <button class="primary-button" type="submit">Save Appointment</button>
                        <button class="small-outline-button destructive-action" type="button" wire:click="cancelForm">Cancel</button>
                    </div>
                </form>
            </section>
        @endif

        <div class="filter-bar">
            <label>Patient
                <select wire:model.live="patientFilter" class="filter-select">
                    <option value="">All patients</option>
                    @foreach ($patients as $patient)
                        <option value="{{ $patient->id }}">{{ $patient->full_name }}</option>
                    @endforeach
                </select>
            </label>
            <input type="date" wire:model.live="selectedDate" class="filter-select" aria-label="Select appointment date">
            @error('selectedDate') <small class="clinical-error">{{ $message }}</small> @enderror
        </div>

        <section class="directory-panel">
            <div class="panel-heading">
                <div><strong>{{ $viewMode === 'list' ? 'Appointments' : 'Appointment Calendar' }}</strong><small>Patient-linked visits for {{ \App\Support\ClinicTime::formatAppointment($selectedDate, 'F d, Y') }}</small></div>
                <span class="record-count">{{ $appointments->total() }} appointments</span>
            </div>

            @if ($viewMode === 'list')
                <div class="table-scroll">
                    <table class="health-table appointment-table">
                        <thead><tr><th>TIME</th><th>PATIENT</th><th>PROVIDER</th><th>TYPE</th><th>STATUS</th><th>LINKED DATA</th><th>ACTIONS</th></tr></thead>
                        <tbody>
                            @forelse ($appointments as $appointment)
                                <tr wire:key="appointment-{{ $appointment->id }}">
                                    <td>
                                        {{ $appointment->scheduled_at->format('h:i A') }}
                                        <br><small>{{ $appointment->appointment_code }}</small>
                                    </td>
                                    <td><a href="{{ route('patients') }}">{{ $appointment->patient->patient_number }} — {{ $appointment->patient->full_name }}</a></td>
                                    <td>
                                        {{ $appointment->provider }}
                                        @if ($appointment->clinicProvider)
                                            <small class="block text-slate-500">Clinic provider: {{ $appointment->clinicProvider->name }}</small>
                                        @endif
                                        @if ($appointment->physician)
                                            <small class="block text-slate-500">Assigned: {{ $appointment->physician->name }}</small>
                                        @endif
                                    </td>
                                    <td>{{ $appointment->appointment_type }}</td>
                                    <td>
                                        <span class="status-pill {{ $appointment->status }}-status">{{ str($appointment->status)->replace('_', ' ')->title() }}</span>
                                        @if ($appointment->reschedule_histories_count > 0)
                                            <small class="mt-1 block font-semibold text-amber-700">Rescheduled</small>
                                        @endif
                                        @if ($appointment->cancellation_histories_count > 0)
                                            <details class="mt-1 text-xs">
                                                <summary class="cursor-pointer font-semibold text-slate-600">Cancellation history</summary>
                                                @foreach ($appointment->cancellationHistories as $history)
                                                    <p class="mt-1">
                                                        {{ \App\Support\ClinicTime::formatAppointment($history->previous_scheduled_at, 'M j, Y g:i A') }}
                                                        cancelled {{ \App\Support\ClinicTime::formatSystemTimestamp($history->cancelled_at, 'M j, Y g:i A') }}
                                                        · {{ $history->source }}
                                                        @if ($history->cancelledBy)
                                                            by {{ $history->cancelledBy->name }}
                                                        @endif
                                                        @if ($history->reason)
                                                            · {{ $history->reason }}
                                                        @endif
                                                    </p>
                                                @endforeach
                                            </details>
                                        @endif
                                    </td>
                                    <td>
                                        <a href="{{ route('medical-records', ['patient' => $appointment->patient_id]) }}">Records ({{ $appointment->medical_records_count }})</a>
                                    </td>
                                    <td>
                                        <button class="small-outline-button" type="button" wire:click="editAppointment({{ $appointment->id }})">Edit</button>
                                        @if ($appointment->status !== 'cancelled')
                                            @if ($cancellingAppointmentId === $appointment->id)
                                                <form class="mt-2 min-w-48 space-y-2" wire:submit="cancelAppointment({{ $appointment->id }})">
                                                    <label class="block text-xs">Reason (optional)
                                                        <textarea wire:model="cancellationReason" rows="2" maxlength="1000" class="w-full rounded border-slate-300 text-xs"></textarea>
                                                    </label>
                                                    @error('cancellationReason') <small class="clinical-error">{{ $message }}</small> @enderror
                                                    <div class="flex flex-wrap gap-2">
                                                        <button class="small-outline-button destructive-action" type="submit">Confirm cancel</button>
                                                        <button class="small-outline-button" type="button" wire:click="cancelCancellationRequest">Keep</button>
                                                    </div>
                                                </form>
                                            @else
                                                <button class="small-outline-button destructive-action" type="button" wire:click="requestCancellation({{ $appointment->id }})">Cancel</button>
                                            @endif
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="empty-state">No appointments for this date.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @else
                <div class="calendar-list">
                    @forelse ($appointments as $appointment)
                        <div class="calendar-event" wire:key="calendar-{{ $appointment->id }}">
                            <strong>{{ $appointment->scheduled_at->format('h:i A') }}</strong>
                            <div>
                                <b>{{ $appointment->patient->full_name }}</b>
                                <small>{{ $appointment->appointment_type }} · {{ $appointment->provider }}</small>
                            </div>
                            <span class="status-pill {{ $appointment->status }}-status">{{ str($appointment->status)->replace('_', ' ')->title() }}</span>
                            @if ($appointment->reschedule_histories_count > 0)
                                <small class="font-semibold text-amber-700">Rescheduled</small>
                            @endif
                            @if ($appointment->cancellation_histories_count > 0)
                                <details class="text-xs">
                                    <summary class="cursor-pointer font-semibold text-slate-600">Cancellation history</summary>
                                    @foreach ($appointment->cancellationHistories as $history)
                                        <p class="mt-1">
                                            {{ \App\Support\ClinicTime::formatAppointment($history->previous_scheduled_at, 'M j, Y g:i A') }}
                                            cancelled {{ \App\Support\ClinicTime::formatSystemTimestamp($history->cancelled_at, 'M j, Y g:i A') }}
                                            · {{ $history->source }}
                                            @if ($history->cancelledBy)
                                                by {{ $history->cancelledBy->name }}
                                            @endif
                                            @if ($history->reason)
                                                · {{ $history->reason }}
                                            @endif
                                        </p>
                                    @endforeach
                                </details>
                            @endif
                            <button class="small-outline-button" type="button" wire:click="editAppointment({{ $appointment->id }})">Edit</button>
                        </div>
                    @empty
                        <p class="empty-state">No appointments for this date.</p>
                    @endforelse
                </div>
            @endif

            <div class="table-footer">
                <span>Appointment records are connected to patient profiles.</span>
                {{ $appointments->links() }}
            </div>
        </section>
    </main>
</div>
