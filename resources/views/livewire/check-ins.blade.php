<div class="healthsync-dashboard check-ins-workspace" wire:poll.30s>
    @include('livewire.partials.clinical-navigation', ['active' => 'check-ins'])
    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Clinic / Patient check-in'])

        <div class="page-heading">
            <div><h2>Patient check-in</h2><p>Review new and returning patient submissions before registering them in today's queue.</p></div>
            @if ($nextPatient)
                <button type="button" wire:click="callNextPatient" class="primary-button">Call next patient</button>
            @else
                <button type="button" disabled class="primary-button opacity-60">No patient waiting</button>
            @endif
        </div>
        @if (session()->has('status')) <p class="clinical-notice" role="status">{{ session('status') }}</p> @endif
        <p class="clinical-notice" role="note">Queue waiting times are estimates for workflow planning only, not medical judgments. Review patients who may need urgent care using your clinical procedures.</p>
        <section class="directory-panel mb-4">
            <div class="panel-heading">
                <div><strong>Share the patient check-in form</strong><small>Patients can submit their information without signing in. Requests appear here for staff review.</small></div>
            </div>
            <div class="clinical-form flex flex-wrap items-center gap-5">
                <img src="{{ route('patient-check-in.qr') }}" width="128" height="128" alt="QR code for the public patient check-in form">
                <div class="min-w-0">
                    <p class="mb-2 text-sm font-semibold">Scan the QR code or share this link:</p>
                    <a class="break-all text-sm font-medium text-blue-700 underline" href="{{ route('patient-check-in') }}">{{ route('patient-check-in') }}</a>
                    <p class="mt-2 text-xs text-slate-500">Returning patients can include their patient number. Staff verify submissions before queue registration.</p>
                </div>
            </div>
        </section>
        <div class="appointment-stats">
            <div class="appointment-stat"><span class="stat-icon pending-icon">↪</span><div><small>Waiting for review</small><strong>{{ $pendingCount }}</strong></div></div>
            <div class="appointment-stat"><span class="stat-icon calendar-icon">▣</span><div><small>Registered today</small><strong>{{ $todayQueueCount }}</strong></div></div>
        </div>
        <div class="filter-bar">
            <label>Show <select wire:model.live="statusFilter" class="filter-select">
                <option value="pending">Needs review</option><option value="scheduled">Scheduled appointments</option><option value="queue">Today's queue</option><option value="rejected">Rejected requests</option><option value="cancelled">Cancelled appointments</option>
            </select></label>
        </div>
        @if (in_array($statusFilter, ['pending', 'rejected'], true))
            <div class="mb-4 flex flex-wrap items-center gap-3" aria-label="Bulk check-in actions">
                <button type="button" wire:click="selectVisibleCheckIns" class="small-outline-button">Select this page</button>
                <button type="button" wire:click="clearSelectedCheckIns" class="small-outline-button">Clear selection</button>
                <button
                    type="button"
                    wire:click="deleteSelectedCheckIns"
                    wire:confirm="Permanently delete the selected check-in requests? This cannot be undone."
                    @disabled(count($selectedCheckInIds) === 0)
                    class="small-outline-button destructive-action disabled:cursor-not-allowed disabled:opacity-50"
                >
                    Delete selected ({{ count($selectedCheckInIds) }})
                </button>
                <span class="text-sm text-slate-500">Only pending and rejected submissions can be deleted.</span>
            </div>
            @error('selectedCheckInIds')
                <p class="clinical-notice" role="alert">{{ $message }}</p>
            @enderror
        @endif
        <section class="directory-panel">
            <div class="panel-heading"><div><strong>{{ match ($statusFilter) { 'queue' => 'Live queue', 'scheduled' => 'Scheduled appointments', 'cancelled' => 'Cancelled appointments', default => 'Check-in submissions' } }}</strong><small>{{ $statusFilter === 'scheduled' ? 'Appointments stay scheduled until the patient arrives. Register arrival only after the patient checks in at the clinic.' : ($statusFilter === 'cancelled' ? 'Cancelled appointments remain visible for staff reference.' : 'Review submitted information against the patient’s record before registering in queue.') }}</small></div><span class="record-count">{{ $checkIns->total() }} requests</span></div>
            <div class="table-scroll" role="region" aria-label="Scrollable patient check-in table" tabindex="0">
                <table class="health-table">
                    <thead><tr><th><span class="sr-only">SELECT</span></th><th>SUBMITTED</th><th>PATIENT</th><th>CONTACT</th><th>VISIT REASON</th><th>STATUS / QUEUE</th><th>WAIT ESTIMATE</th><th>ACTIONS</th></tr></thead>
                    <tbody>
                        @forelse ($checkIns as $checkIn)
                            <tr wire:key="check-in-{{ $checkIn->id }}">
                                <td data-label="Select">
                                    @if (in_array($checkIn->status, ['pending', 'rejected'], true))
                                        <input
                                            type="checkbox"
                                            wire:model="selectedCheckInIds"
                                            value="{{ $checkIn->id }}"
                                            aria-label="Select {{ $checkIn->full_name }} check-in request"
                                            class="rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                                        >
                                    @endif
                                </td>
                                <td data-label="Submitted">{{ \App\Support\ClinicTime::formatSystemTimestamp($checkIn->created_at, 'M d, h:i A') }}</td>
                                <td data-label="Patient" class="break-words">
                                    <strong>{{ $checkIn->full_name }}</strong>
                                    <small class="block">{{ $checkIn->date_of_birth?->format('M d, Y') ?: 'Birth date not provided' }}</small>
                                    @if ($checkIn->identity_type || $checkIn->identity_number)
                                        <small class="block">Identity: {{ $checkIn->identity_type ? str($checkIn->identity_type)->title() : 'Not specified' }}{{ $checkIn->identity_number ? ' · '.$checkIn->identity_number : '' }}</small>
                                    @endif
                                    @if ($checkIn->patient)
                                        <small class="block">Linked: {{ $checkIn->patient->patient_number }} — {{ $checkIn->patient->full_name }}</small>
                                    @elseif ($checkIn->possibleMatchPatient)
                                        <small class="mt-1 block rounded-md border border-amber-200 bg-amber-50 p-2 text-amber-900" role="alert">
                                            Possible existing patient. A new request was submitted for this patient:
                                            <a class="font-semibold underline" href="{{ route('patients.show', $checkIn->possibleMatchPatient) }}">{{ $checkIn->possibleMatchPatient->patient_number }} — {{ $checkIn->possibleMatchPatient->full_name }}</a>
                                            @if ($checkIn->existing_patient_number)
                                                <span class="block">Number entered: {{ $checkIn->existing_patient_number }}. Verify the match before registration.</span>
                                            @endif
                                        </small>
                                    @elseif ($checkIn->existing_patient_number)
                                        <small class="block">
                                            Existing number: {{ $checkIn->existing_patient_number }}
                                            @if ($checkIn->requestedPatient)
                                                · Possible match: <a class="text-blue-700 underline" href="{{ route('patients.show', $checkIn->requestedPatient) }}">{{ $checkIn->requestedPatient->full_name }}</a>
                                            @else
                                                · No matching record found
                                            @endif
                                        </small>
                                    @else
                                        <small class="block">New patient request</small>
                                    @endif
                                </td>
                                <td data-label="Contact">{{ $checkIn->phone ?: '—' }}<small class="block">{{ $checkIn->email ?: '' }}</small><small class="block">{{ $checkIn->address ?: '' }}</small></td>
                                <td data-label="Visit reason">
                                    {{ $checkIn->reason_for_visit ?: 'Not provided' }}
                                    @if ($checkIn->symptom_summary)
                                        <p class="mt-2 whitespace-pre-line rounded-lg bg-blue-50 p-2 text-xs leading-5 text-slate-700">
                                            <strong>Structured concern (not AI)</strong><br>
                                            {{ $checkIn->symptom_summary }}
                                        </p>
                                    @endif
                                    @if ($checkIn->symptom_concern)
                                        <div class="mt-2 rounded-lg bg-blue-50 p-2 text-xs leading-5 text-slate-700">
                                            <strong>Patient-reported concern</strong>
                                            <p class="mt-1">No AI summary was generated. Review the patient's original responses:</p>
                                            @foreach ([
                                                'Main complaint' => 'main_complaint',
                                                'Symptoms' => 'symptoms',
                                                'When it started' => 'started_when',
                                                'Duration (days)' => 'duration_days',
                                                'Severity (patient-reported)' => 'severity',
                                                'Frequency' => 'frequency',
                                                'Other concerns' => 'other_concerns',
                                            ] as $label => $field)
                                                @if (filled(data_get($checkIn->symptom_concern, $field)))
                                                    <p><strong>{{ $label }}:</strong> {{ data_get($checkIn->symptom_concern, $field) }}</p>
                                                @endif
                                            @endforeach
                                        </div>
                                    @endif
                                    @if ($checkIn->gender || $checkIn->height_cm || $checkIn->weight_kg || $checkIn->blood_pressure)
                                        <small class="block">
                                            {{ $checkIn->gender ? 'Gender: '.$checkIn->gender : '' }}
                                            {{ $checkIn->height_cm ? ' · '.$checkIn->height_cm.' cm' : '' }}
                                            {{ $checkIn->weight_kg ? ' · '.$checkIn->weight_kg.' kg' : '' }}
                                        </small>
                                        <small class="block">
                                            {{ $checkIn->blood_pressure ? 'BP '.$checkIn->blood_pressure : '' }}
                                            {{ $checkIn->temperature_c ? ' · '.$checkIn->temperature_c.' C' : '' }}
                                            {{ $checkIn->pulse_rate ? ' · '.$checkIn->pulse_rate.' bpm' : '' }}
                                            {{ $checkIn->respiratory_rate ? ' · '.$checkIn->respiratory_rate.'/min' : '' }}
                                            {{ $checkIn->oxygen_saturation ? ' · '.$checkIn->oxygen_saturation.'% O2' : '' }}
                                        </small>
                                    @endif
                                </td>
                                <td data-label="Status / Queue">{{ str($checkIn->status)->replace('_', ' ')->title() }} @if ($checkIn->queue_number)<small class="block">#{{ str_pad((string) $checkIn->queue_number, 3, '0', STR_PAD_LEFT) }}</small>@endif</td>
                                <td data-label="Wait estimate">
                                    @if ($checkIn->status === 'registered' && isset($waitPredictions[$checkIn->id]))
                                        ~{{ $waitPredictions[$checkIn->id]['wait_minutes'] }} min
                                        <small class="block">
                                            {{ $waitPredictions[$checkIn->id]['is_trained'] ? 'Local model prediction' : 'Initial baseline' }}
                                            · {{ $waitPredictions[$checkIn->id]['training_samples'] }} observations
                                        </small>
                                        <small
                                            class="mt-1 block font-medium text-blue-700"
                                            wire:key="queue-estimate-{{ $checkIn->id }}-{{ $waitPredictions[$checkIn->id]['estimated_at']->timestamp }}"
                                            x-data="{ secondsRemaining: {{ max(0, $waitPredictions[$checkIn->id]['estimated_at']->getTimestamp() - now()->getTimestamp()) }}, interval: null, start() { this.interval = setInterval(() => { this.secondsRemaining = Math.max(0, this.secondsRemaining - 1); if (this.secondsRemaining === 0) clearInterval(this.interval) }, 1000) }, destroy() { clearInterval(this.interval) } }"
                                            x-init="start()"
                                            x-text="secondsRemaining > 0 ? `${Math.floor(secondsRemaining / 60)}m ${String(secondsRemaining % 60).padStart(2, '0')}s remaining` : 'Estimated time reached'"
                                        >
                                            {{ $waitPredictions[$checkIn->id]['wait_minutes'] }} minutes remaining
                                        </small>
                                        <small class="mt-1 block text-slate-600">
                                            @if ($waitPredictions[$checkIn->id]['people_ahead'] === 0)
                                                You are next
                                            @else
                                                {{ $waitPredictions[$checkIn->id]['people_ahead'] }} {{ $waitPredictions[$checkIn->id]['people_ahead'] === 1 ? 'person' : 'people' }} ahead
                                            @endif
                                        </small>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td data-label="Actions">
                                    @if ($checkIn->status === 'pending')
                                        <div class="flex flex-col gap-2">
                                            @if ($checkIn->patient)
                                                <button type="button" wire:click="registerInQueue({{ $checkIn->id }})" class="small-outline-button">{{ $checkIn->visit_type === 'online_appointment' ? 'Verify & confirm appointment' : 'Verify & register' }}</button>
                                            @elseif ($checkIn->possibleMatchPatient || $checkIn->requestedPatient)
                                                <button type="button" wire:click="registerInQueue({{ $checkIn->id }})" class="small-outline-button">{{ $checkIn->visit_type === 'online_appointment' ? 'Match & confirm appointment' : 'Match & register' }}</button>
                                            @elseif ($checkIn->existing_patient_number)
                                                <button type="button" wire:click="registerAsNewPatient({{ $checkIn->id }})" class="small-outline-button">{{ $checkIn->visit_type === 'online_appointment' ? 'Create patient & confirm' : 'Register as new patient' }}</button>
                                            @else
                                                <button type="button" wire:click="registerInQueue({{ $checkIn->id }})" class="small-outline-button">{{ $checkIn->visit_type === 'online_appointment' ? 'Create patient & confirm' : 'Create patient & register' }}</button>
                                            @endif
                                            <button type="button" wire:click="rejectCheckIn({{ $checkIn->id }})" class="small-outline-button destructive-action">Reject</button>
                                        </div>
                                    @elseif ($checkIn->status === 'scheduled' && $statusFilter === 'scheduled')
                                        @if ($checkIn->appointment && $checkIn->appointment->scheduled_at->lessThanOrEqualTo(\App\Support\ClinicTime::now()))
                                            <button type="button" wire:click="registerAppointmentArrival({{ $checkIn->id }})" class="small-outline-button">Register arrival in queue</button>
                                        @else
                                            <small>Do not add to the queue until the patient arrives.</small>
                                        @endif
                                    @elseif (in_array($checkIn->status, ['registered', 'in_consultation'], true))
                                        <div class="flex flex-col gap-2">
                                            @if ($checkIn->patient)
                                                <a href="{{ route('patients.show', $checkIn->patient) }}" class="small-outline-button">Open patient record</a>
                                                @if ($checkIn->patient->identity?->identity_type === 'student' && $checkIn->patient->identity->identity_verified_at)
                                                    <a href="{{ route('student-clinic-records', $checkIn->patient) }}" class="small-outline-button">Student clinic records</a>
                                                @endif
                                            @endif
                                            @if ($checkIn->status === 'registered')
                                                <small>Waiting for next call</small>
                                            @else
                                                <button type="button" wire:click="completePatient({{ $checkIn->id }})" class="small-outline-button">Complete visit</button>
                                            @endif
                                        </div>
                                    @elseif ($checkIn->status === 'rejected')
                                        <small>Reviewed by {{ $checkIn->reviewedBy?->name ?: 'Clinic staff' }}</small>
                                    @else
                                        <small>Appointment cancelled</small>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8">No check-ins in this view.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @error('appointmentArrival')
                <p class="clinical-notice" role="alert">{{ $message }}</p>
            @enderror
            <div class="pagination-wrap">{{ $checkIns->links() }}</div>
        </section>
    </main>
</div>
