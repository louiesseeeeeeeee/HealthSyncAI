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
                <div class="view-toggle" style="display: inline-flex; gap: 0.4rem;">
                    <button type="button" wire:click="$set('viewMode', 'list')" @click="setTimeout(() => document.getElementById('appointments-list-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 120)" style="{{ $viewMode === 'list' ? 'background-color: #1c3559; color: #ffffff; border-color: #1c3559;' : 'background-color: #ffffff; color: #172b4d;' }}" @class(['selected' => $viewMode === 'list'])>List View</button>
                    <button type="button" wire:click="$set('viewMode', 'calendar')" @click="setTimeout(() => document.getElementById('appointments-calendar-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 120)" style="{{ $viewMode === 'calendar' ? 'background-color: #1c3559; color: #ffffff; border-color: #1c3559;' : 'background-color: #ffffff; color: #172b4d;' }}" @class(['selected' => $viewMode === 'calendar'])>Calendar View</button>
                </div>
                <button class="primary-button" type="button" wire:click="openForm" @click="setTimeout(() => document.getElementById('schedule-appointment-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 150)">Schedule Appointment</button>
            </div>
        </div>


    @include('livewire.partials.ai-category-overview', [
            'title' => 'Appointments, Monthly Calendar, Hourly Walk-In Slots & Provider Presence',
            'summary' => 'Here is where Clinic Staff toggle each Physician or Dentist as In Clinic or Out, click any date on the Monthly Appointment Calendar to inspect their scheduled hourly slots (4 standard slots per hour, with extra walk-ins allowed)
    , book scheduled appointments, and log Time In / Time Out for arriving patients.',
            'details' => 'Live schedule status: ' . $appointments->total() . ' patient-linked visits listed for ' . \App\Support\ClinicTime::formatAppointment($selectedDate, 'F j, Y') . '.',
        ])

        @if (session()->has('status'))
            <div x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms><div wire:key="status-{{ md5((string) session('status') . microtime(true)) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms><p class="clinical-notice" role="status">{{ session('status') }}</p></div></div>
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

        <section class="directory-panel appointment-slot-panel">
            <div class="panel-heading">
                <div>
                    <strong>Appointment time availability</strong>
                    <small>Provider schedule and hourly capacity for {{ \App\Support\ClinicTime::formatAppointment($selectedDate, 'F d, Y') }}. Pending patient requests count as reserved.</small>
                </div>
                <div class="flex flex-col gap-3 md:flex-row md:items-end">
                </div>
            </div>

            <div style="margin: 1.25rem 1.5rem; display: flex; flex-direction: column; gap: 1rem;">
                <div style="background-color: #eaf0f8; border: 1px solid #cbd5e1; border-radius: 0.9rem; padding: 1.15rem 1.25rem;">
                    <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.5rem; margin-bottom: 0.85rem;">
                        <div>
                            <p style="margin: 0; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #1c3559;">Live Clinic Provider Presence (Shown to Patients Online)</p>
                            <p style="margin: 0.2rem 0 0 0; font-size: 0.78rem; color: #475569;">Toggle whether each Physician or Dentist is currently <strong style="color: #172b4d;">In Clinic</strong> or <strong style="color: #172b4d;">Out</strong> right now.</p>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 0.75rem;">
                        @foreach ($physicians as $doc)
                            @php($cp = $clinicProviders->firstWhere('user_id', $doc->id))
                            @php($isIn = (bool) ($cp?->is_present_in_clinic ?? false))
                            <div wire:key="presence-doc-{{ $doc->id }}" style="background: #ffffff; border: 1px solid {{ $isIn ? '#86efac' : '#e2e8f0' }}; border-radius: 0.75rem; padding: 0.75rem 0.95rem; display: flex; align-items: center; justify-content: space-between; gap: 0.75rem;">
                                <div>
                                    <p style="margin: 0; font-size: 0.84rem; font-weight: 700; color: #172b4d;">{{ $doc->name }}</p>
                                    <p style="margin: 0.15rem 0 0 0; font-size: 0.72rem; color: #64748b;">{{ (($cp?->provider_type ?? $doc->role) === 'dentist' ? 'Dentist' : 'Physician') }}</p>
                                </div>
                                <div style="display: flex; align-items: center; gap: 0.5rem;">
                                    <span style="font-size: 0.7rem; font-weight: 700; padding: 0.2rem 0.55rem; border-radius: 9999px; background-color: {{ $isIn ? '#dcfce7' : '#f1f5f9' }}; color: {{ $isIn ? '#166534' : '#475569' }};">
                                        {{ $isIn ? '● In Clinic' : '○ Out' }}
                                    </span>
                                    <button type="button" wire:click="toggleProviderPresence({{ $doc->id }})" class="small-outline-button" style="{{ $isIn ? 'border-color: #fda4af; color: #9f1239;' : 'background-color: #1c3559; color: #ffffff; border-color: #1c3559;' }}">
                                        {{ $isIn ? 'Mark Out' : 'Mark In' }}
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                            </div>
        </section>

        @if ($showForm)
            <section id="schedule-appointment-section" x-init="$nextTick(() => $el.scrollIntoView({ behavior: 'smooth', block: 'start' }))" class="directory-panel clinical-form-panel">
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
                        <label>Physician / Dentist
                            <select wire:model="clinicProviderId">
                                <option value="">Use any available provider</option>
                                @foreach ($clinicProviders as $clinicProvider)
                                    <option value="{{ $clinicProvider->id }}">{{ $clinicProvider->name }}{{ $clinicProvider->provider_type ? ' · '.ucfirst($clinicProvider->provider_type) : '' }}</option>
                                @endforeach
                            </select>
                            @error('clinicProviderId') <small class="clinical-error">{{ $message }}</small> @enderror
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
                        @if ($aiConversationSummary !== '')
                            <div class="clinical-form-wide" style="padding: 0.65rem 0.85rem; border-radius: 0.6rem; background: #f0f9ff; border: 1px solid #bae6fd; color: #0c4a6e; font-size: 0.8rem; line-height: 1.45;">
                                <strong style="display: block; font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.04em; color: #0284c7; margin-bottom: 0.2rem;">HealthSyncAI Conversation Summary</strong>
                                {{ $aiConversationSummary }}
                            </div>
                        @endif
                        <label class="clinical-form-wide">Notes
                            <textarea wire:model="notes" rows="3" maxlength="5000" placeholder="Clinical notes or HealthSyncAI intake summary..."></textarea>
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

        <div class="filter-bar" style="display: flex; flex-wrap: wrap; align-items: flex-end; gap: 1rem;">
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

        
                <section id="appointments-calendar-section" class="directory-panel" style="padding: 1.35rem 1.5rem; scroll-margin-top: 1.25rem;">
            <div class="panel-heading" style="padding: 0 0 1rem 0;">
                <div>
                    <strong>{{ $calendarMonthLabel }} — Monthly Appointment Calendar &amp; Hourly Walk-In Slots</strong>
                    <small>Click any date on the calendar below to view hourly slots and add walk-ins (4 standard slots per hour; staff may add extra walk-ins).</small>
                </div>
                <span class="record-count">{{ \App\Support\ClinicTime::formatAppointment($selectedDate, 'l, F j, Y') }}</span>
            </div>

            <div style="display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 0.45rem;">
                @foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $dayName)
                    <div style="text-align: center; font-size: 0.72rem; font-weight: 700; color: #475569; padding: 0.35rem 0; text-transform: uppercase;">{{ $dayName }}</div>
                @endforeach

                @foreach ($calendarDays as $cell)
                    <button
                        type="button"
                        wire:click="selectCalendarDate('{{ $cell['date'] }}')"
                        style="display: flex; flex-direction: column; justify-content: space-between; min-height: 4.6rem; padding: 0.5rem; border-radius: 0.7rem; text-align: left; border: {{ $cell['isSelected'] ? '2px solid #1c3559' : '1px solid #e2e8f0' }}; background-color: {{ $cell['isSelected'] ? '#eaf0f8' : ($cell['inMonth'] ? '#ffffff' : '#f8fafc') }}; opacity: {{ $cell['inMonth'] ? '1' : '0.55' }}; cursor: pointer;"
                    >
                        <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                            <span style="font-size: 0.8rem; font-weight: {{ $cell['isSelected'] || $cell['isToday'] ? '700' : '600' }}; color: #172b4d;">{{ $cell['day'] }}</span>
                            @if ($cell['isToday'])
                                <span style="font-size: 0.62rem; font-weight: 700; background: #1c3559; color: #ffffff; padding: 0.1rem 0.4rem; border-radius: 9999px;">Today</span>
                            @endif
                        </div>
                        @if ($cell['count'] > 0)
                            <span @click.stop="$wire.selectCalendarDate('{{ $cell['date'] }}').then(() => { window.highlightAppointmentsSection && window.highlightAppointmentsSection(); })" title="Jump to Appointments for this date" style="display: inline-block; margin-top: 0.35rem; font-size: 0.68rem; font-weight: 600; background: #1c3559; color: #ffffff; padding: 0.15rem 0.45rem; border-radius: 0.35rem; cursor: pointer;">
                                {{ $cell['count'] }} {{ $cell['count'] === 1 ? 'appt' : 'appts' }}
                            </span>
                        @else
                            <span style="font-size: 0.68rem; color: #94a3b8;">—</span>
                        @endif
                    </button>
                @endforeach
            </div>

            <hr style="border: 0; border-top: 2px solid #e2e8f0; margin: 1.35rem 0 1.15rem 0;">

            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem; margin-bottom: 1rem;" >
                <div>
                    <p style="margin: 0; font-size: 0.82rem; font-weight: 700; color: #1c3559;" >
                        Hourly Walk-In &amp; Appointment Slots for {{ \App\Support\ClinicTime::formatAppointment($selectedDate, 'l, F j, Y') }}
                    </p>
                    <p style="margin: 0.15rem 0 0 0; font-size: 0.74rem; color: #64748b;" >
                        Standard capacity is 4 patients per hour. Staff can click <strong style="color: #172b4d;" >+ Add extra walk-in</strong> even when an hour reaches 4/4.
                    </p>
                </div>
                <select wire:model.live="availabilityProviderFilterId" class="filter-select" style="min-width: 240px; background: #f8fafc;" >
                    <option value="">Select a Physician or Dentist to view their hours...</option>
                    @foreach ($clinicProviders as $clinicProvider)
                        <option value="{{ $clinicProvider->id }}">{{ $clinicProvider->name }}</option>
                    @endforeach
                </select>
            </div>

            @if ($dailySlots === [])
                <div style="padding: 1.15rem 1.25rem; border: 1px dashed #cbd5e1; border-radius: 0.85rem; background-color: #f8fafc; text-align: center; font-size: 0.8rem; color: #475569;" >
                    No on-duty provider schedule is active for {{ \App\Support\ClinicTime::formatAppointment($selectedDate, 'F j, Y') }}. Click <strong style="color: #1c3559;" >Mark In</strong> beside any Physician or Dentist above to open hourly slots.
                </div>
            @else
                <div class="appointment-slot-grid" style="margin: 0;" >
                    @foreach ($dailySlots as $slot)
                        @php($canStaffAddWalkIn = ! $slot['past'] && ! $slot['closed'] && $slot['provider_available'])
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
                                    <span class="appointment-slot-badge" style="background: #fef3c7; color: #92400e;" >4/4 Full (Extra Allowed)</span>
                                @else
                                    <span class="appointment-slot-badge">{{ $slot['remaining'] }} open</span>
                                @endif
                            </div>
                            <p>{{ $slot['reserved'] }} of {{ $slot['capacity'] }} places reserved this hour</p>
                            @if ($canStaffAddWalkIn)
                                <button
                                    class="small-outline-button"
                                    type="button"
                                    wire:click="scheduleWalkInAt('{{ $selectedDate }} {{ $slot['time'] }}')"
                                >{{ $slot['remaining'] === 0 ? '+ Add extra walk-in' : 'Add walk-in' }}</button>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        @include('partials.student-visitor-log')

        <script>
    window.highlightAppointmentsSection = function () {
        const el = document.getElementById('appointments-list-section');
        if (!el) return;
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
        el.style.transition = 'box-shadow 0.3s ease, border-color 0.3s ease, background-color 0.3s ease';
        el.style.boxShadow = '0 0 0 4px rgba(37, 99, 235, 0.35), 0 12px 28px rgba(15, 23, 42, 0.12)';
        el.style.borderColor = '#2563eb';
        el.style.backgroundColor = '#eff6ff';
        clearTimeout(window.__apptHighlightTimer);
        window.__apptHighlightTimer = setTimeout(() => {
            el.style.boxShadow = '';
            el.style.borderColor = '';
            el.style.backgroundColor = '';
        }, 5000);
    };
</script>
<section id="appointments-list-section" class="directory-panel" style="scroll-margin-top: 1.25rem;">
            <div class="panel-heading">
                <div id="appointments-card"><strong>{{ $viewMode === 'list' ? 'Appointments' : 'Appointment Calendar' }}</strong><small>Patient-linked visits for {{ \App\Support\ClinicTime::formatAppointment($selectedDate, 'F d, Y') }}</small></div>
                <span class="record-count">{{ $appointments->total() }} appointments</span>
            </div>

            @if ($viewMode === 'list')
                <div class="table-scroll" role="region" aria-label="Scrollable appointments table" tabindex="0">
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
                                    <td>
                                    <div>{{ $appointment->appointment_type }}</div>
                                    @if (filled($appointment->notes) || filled($appointment->checkIn?->symptom_summary))
                                        <small style="display: block; margin-top: 0.3rem; padding: 0.35rem 0.55rem; border-radius: 0.45rem; background: #f0f9ff; border: 1px solid #bae6fd; color: #0369a1; font-size: 0.72rem; line-height: 1.35; max-width: 240px; white-space: normal; word-break: break-word; overflow-wrap: anywhere;">
                                            <strong>AI Summary:</strong> {{ \Illuminate\Support\Str::limit(str_replace('**', '', trim((string) ($appointment->checkIn?->symptom_summary ?: $appointment->notes))), 95) }}
                                        </small>
                                    @endif
                                </td>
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
                                        @php($linkedCheckIn = \App\Models\CheckIn::query()->where('appointment_id', $appointment->id)->latest('id')->first())
                                        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.35rem; margin-bottom: 0.35rem;" >
                                            @if (in_array($appointment->status, ['pending', 'scheduled'], true))
                                                <button type="button" wire:click="recordAppointmentTimeIn({{ $appointment->id }})" class="small-outline-button" style="background-color: #16a34a; color: #ffffff; border-color: #15803d; font-weight: 700;" >
                                                    Time In
                                                </button>
                                            @elseif ($appointment->status === 'in_progress')
                                                <button type="button" wire:click="recordAppointmentTimeOut({{ $appointment->id }})" class="small-outline-button" style="background-color: #1c3559; color: #ffffff; border-color: #1c3559; font-weight: 700;" >
                                                    Time Out
                                                </button>
                                            @endif
                                            <button class="small-outline-button" type="button" wire:click="editAppointment({{ $appointment->id }})">Edit</button>
                                        </div>
                                        @if ($linkedCheckIn?->checked_in_at)
                                            <small style="display: block; font-size: 0.7rem; font-weight: 600; color: #166534;" >In: {{ \App\Support\ClinicTime::formatSystemTimestamp($linkedCheckIn->checked_in_at, 'h:i A') }}@if($linkedCheckIn->completed_at) · Out: {{ \App\Support\ClinicTime::formatSystemTimestamp($linkedCheckIn->completed_at, 'h:i A') }}@endif</small>
                                        @endif
                                        @if ($appointment->status !== 'cancelled')
                                            @if ($cancellingAppointmentId === $appointment->id)
                                                <form style="display: flex; flex-direction: column; gap: 0.5rem; margin-top: 0.5rem; padding: 0.65rem; border: 1px solid #fecdd3; background-color: #fff1f2; border-radius: 0.75rem; width: 220px; max-width: 100%;" wire:submit="cancelAppointment({{ $appointment->id }})">
                                                    <div style="display: flex; flex-direction: column; gap: 0.25rem;">
                                                        <label for="cancel-reason-{{ $appointment->id }}" style="display: block; font-size: 0.72rem; font-weight: 600; color: #9f1239;">Reason (optional)</label>
                                                        <textarea id="cancel-reason-{{ $appointment->id }}" wire:model="cancellationReason" rows="2" maxlength="1000" placeholder="Enter reason..." style="display: block; width: 100%; box-sizing: border-box; padding: 0.4rem 0.5rem; border: 1px solid #fda4af; border-radius: 0.5rem; background: #ffffff; font-size: 0.75rem; color: #172b4d; resize: vertical;"></textarea>
                                                    </div>
                                                    @error('cancellationReason') <small class="clinical-error">{{ $message }}</small> @enderror
                                                    <div style="display: flex; flex-wrap: wrap; gap: 0.4rem;">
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
                            @php($linkedCheckIn = \App\Models\CheckIn::query()->where('appointment_id', $appointment->id)->latest('id')->first())
                                        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.35rem; margin-bottom: 0.35rem;" >
                                            @if (in_array($appointment->status, ['pending', 'scheduled'], true))
                                                <button type="button" wire:click="recordAppointmentTimeIn({{ $appointment->id }})" class="small-outline-button" style="background-color: #16a34a; color: #ffffff; border-color: #15803d; font-weight: 700;" >
                                                    Time In
                                                </button>
                                            @elseif ($appointment->status === 'in_progress')
                                                <button type="button" wire:click="recordAppointmentTimeOut({{ $appointment->id }})" class="small-outline-button" style="background-color: #1c3559; color: #ffffff; border-color: #1c3559; font-weight: 700;" >
                                                    Time Out
                                                </button>
                                            @endif
                                            <button class="small-outline-button" type="button" wire:click="editAppointment({{ $appointment->id }})">Edit</button>
                                        </div>
                                        @if ($linkedCheckIn?->checked_in_at)
                                            <small style="display: block; font-size: 0.7rem; font-weight: 600; color: #166534;" >In: {{ \App\Support\ClinicTime::formatSystemTimestamp($linkedCheckIn->checked_in_at, 'h:i A') }}@if($linkedCheckIn->completed_at) · Out: {{ \App\Support\ClinicTime::formatSystemTimestamp($linkedCheckIn->completed_at, 'h:i A') }}@endif</small>
                                        @endif
                        </div>
                    @empty
                        <p class="empty-state">No appointments for this date.</p>
                    @endforelse
                </div>
            @endif

            <div class="table-footer">
                <span>Appointment records are connected to patient profiles.</span>
                @include('livewire.partials.clean-pagination', ['paginator' => $appointments, 'label' => 'appointments'])
            </div>
        </section>
    </main>
</div>
