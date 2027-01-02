<div class="healthsync-dashboard check-ins-workspace" wire:poll.30s>
    @php $uCampusRaw = strtolower(trim((string) (auth()->user()?->campus ?: session('active_campus', '')))); $uNameRaw = strtolower(trim((string) (auth()->user()?->name ?? ''))); $isAntipolo = in_array($uCampusRaw, ['ac', 'antipolo', 'wcc antipolo', 'antipolo campus'], true) || str_contains($uCampusRaw, 'anti') || str_starts_with($uNameRaw, 'ac '); $qrIsAntipolo = $isAntipolo; @endphp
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
    @if ($notificationNotice)
        <div x-data="{ show: true }" x-show="show" x-transition class="mb-3 flex items-center justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-950 shadow-sm" role="status">
            <span>{{ $notificationNotice }}</span>
            <button type="button" x-on:click="show = false" class="rounded-lg px-2 py-0.5 text-xs font-bold text-amber-800 hover:bg-amber-100">Dismiss</button>
        </div>
    @endif
        </div>
        
        <div role="note" style="display:flex;align-items:center;gap:0.65rem;margin-bottom:1rem;padding:0.75rem 1rem;border-radius:0.75rem;background:#f8fafc;border:1px solid #cbd5e1;border-left:4px solid #0284c7;color:#334155;font-size:0.82rem;"><strong style="color:#0f172a;">Workflow Note:</strong> Queue waiting times are estimates for workflow planning only, not medical judgments. Review patients who may need urgent care using your clinical procedures.</div>
        <section class="directory-panel mb-4" style="padding: 1.35rem 1.5rem;">
            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1.25rem;">
                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 1.25rem; flex: 1; min-width: 280px;">
                    <div style="padding: 0.65rem; background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 0.85rem; flex-shrink: 0;">
                        <img src="{{ route('patient-check-in.qr', ['campus' => $isAntipolo ? 'ANTIPOLO' : 'QC']) }}" width="116" height="116" alt="QR code for the public patient check-in form" style="display: block;">
                    </div>
                    <div style="min-width: 220px; flex: 1;">
                        <span style="display: inline-block; font-size: 0.68rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; padding: 0.18rem 0.6rem; border-radius: 9999px; background-color: #eaf0f8; color: #1c3559;">Online Patient Check-In QR</span>
                        <h3 style="margin: 0.4rem 0 0.25rem 0; font-size: 1.05rem; font-weight: 700; color: #172b4d;">Share or Print the Patient Check-In Poster</h3>
                        <p style="margin: 0; font-size: 0.8rem; color: #475569; line-height: 1.45;">Patients can scan this QR code or open <a class="font-semibold text-blue-700 underline" style="overflow-wrap: anywhere; word-break: break-word;" href="{{ route('patient-check-in', ['campus' => ($qrIsAntipolo ?? false) ? 'Antipolo' : 'QC']) }}" target="_blank">{{ route('patient-check-in', ['campus' => ($qrIsAntipolo ?? false) ? 'Antipolo' : 'QC']) }}</a> without signing in.</p>
                        <p style="margin: 0.3rem 0 0 0; font-size: 0.74rem; color: #64748b;">No separate document needed — click <strong style="color: #172b4d;">Print QR Poster</strong> for a ready-to-post clinic standee sheet.</p>
                    </div>
                </div>
                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.6rem;">
                    <button type="button" onclick="document.body.classList.add('printing-qr-poster'); window.print(); setTimeout(function(){ document.body.classList.remove('printing-qr-poster'); }, 500);" class="primary-button" style="padding: 0.6rem 1.15rem; font-size: 0.8rem;">🖨 Print QR Poster</button>
                </div>
            </div>
        </section>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 1.25rem;">
            <div style="background: #ffffff; border: 1px solid #cbd5e1; border-radius: 0.9rem; padding: 1rem 1.25rem; display: flex; align-items: center; gap: 0.9rem;">
                <span class="stat-icon pending-icon"></span>
                <div><p style="margin: 0; font-size: 0.75rem; font-weight: 600; color: #64748b;">Waiting for review</p><strong style="font-size: 1.5rem; color: #172b4d;">{{ $pendingCount }}</strong></div>
            </div>
            <div style="background: #ffffff; border: 1px solid #cbd5e1; border-radius: 0.9rem; padding: 1rem 1.25rem; display: flex; align-items: center; gap: 0.9rem;">
                <span class="stat-icon calendar-icon"></span>
                <div><p style="margin: 0; font-size: 0.75rem; font-weight: 600; color: #64748b;">Registered today</p><strong style="font-size: 1.5rem; color: #172b4d;">{{ $todayQueueCount }}</strong></div>
            </div>
        </div>

        <div class="checkins-filter-bar">
            <div class="checkins-filter-controls">
                <div class="checkins-filter-group">
                    <label for="checkin-status-filter" class="checkins-filter-label">Show:</label>
                    <select id="checkin-status-filter" wire:model.live="statusFilter" class="filter-select checkins-filter-input">
                        <option value="pending">Needs review</option>
                        <option value="scheduled">Scheduled appointments</option>
                        <option value="queue">Today's queue</option>
                        <option value="rejected">Rejected requests</option>
                        <option value="cancelled">Cancelled appointments</option>
                    </select>
                </div>

                <div class="checkins-filter-group checkins-search-group">
                    <label for="checkin-search-input" class="checkins-filter-label">Search:</label>
                    <div class="checkins-search-box">
                        <input
                            id="checkin-search-input"
                            type="text"
                            wire:model.live.debounce.300ms="search"
                            placeholder="Name, email, phone, ID, or reason..."
                            class="filter-select checkins-filter-input"
                            style="padding-right: 2rem;"
                        />
                        @if (trim($search) !== '')
                            <button
                                type="button"
                                wire:click="$set('search', '')"
                                aria-label="Clear search"
                                style="position: absolute; right: 0.65rem; background: none; border: none; color: #64748b; font-weight: 700; cursor: pointer;"
                            >&times;</button>
                        @endif
                    </div>
                </div>
            </div>
            @if (in_array($statusFilter, ['pending', 'rejected'], true))
                <div class="checkins-bulk-actions" aria-label="Bulk check-in actions">
                    <button type="button" wire:click="selectVisibleCheckIns" class="small-outline-button">Select this page</button>
                    <button type="button" wire:click="clearSelectedCheckIns" class="small-outline-button">Clear selection</button>
                    <button x-on:click.prevent="$dispatch('open-action-confirm', { title: 'Confirm Deletion', message: 'Permanently delete the selected check-in requests? This cannot be undone.', type: 'danger', run: () => $wire.deleteSelectedCheckIns() })" type="button" @disabled(count($selectedCheckInIds) === 0) class="small-outline-button destructive-action disabled:cursor-not-allowed disabled:opacity-50">Delete selected ({{ count($selectedCheckInIds) }})</button>
                </div>
            @endif
        </div>
        @error('selectedCheckInIds')
            <p class="clinical-notice" role="alert">{{ $message }}</p>
        @enderror

        <section class="directory-panel">
            <div class="panel-heading"><div><strong>{{ match ($statusFilter) { 'queue' => 'Live queue', 'scheduled' => 'Scheduled appointments', 'cancelled' => 'Cancelled appointments', default => 'Check-in submissions' } }}</strong><small>{{ $statusFilter === 'scheduled' ? 'Appointments stay scheduled until the patient arrives. Register arrival only after the patient checks in at the clinic.' : ($statusFilter === 'cancelled' ? 'Cancelled appointments remain visible for staff reference.' : 'Review submitted information against the patient’s record before registering in queue.') }}</small></div><span class="record-count">{{ $checkIns->total() }} requests</span></div>
            <style>
        .checkins-filter-bar {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 0.9rem;
            padding: 0.95rem 1.25rem;
            margin-bottom: 1.25rem;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.85rem 1.25rem;
        }
        .checkins-filter-controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.75rem 1.15rem;
            flex: 1 1 420px;
            min-width: 0;
        }
        .checkins-filter-group {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            flex: 1 1 210px;
            min-width: 0;
        }
        .checkins-search-group {
            flex: 2 1 260px;
        }
        .checkins-filter-label {
            font-size: 0.78rem;
            font-weight: 700;
            color: #1e3a5f;
            white-space: nowrap;
            flex-shrink: 0;
        }
        .checkins-filter-input {
            width: 100%;
            min-width: 0 !important;
            background: #f8fafc;
        }
        .checkins-search-box {
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
            min-width: 0;
        }
        .checkins-bulk-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
        }
        .checkins-top-scroll {
            overflow-x: auto;
            overflow-y: hidden;
            height: 14px;
            margin-bottom: 8px;
            border-radius: 9999px;
            background: #e2e8f0;
        }
        .checkins-top-scroll::-webkit-scrollbar {
            height: 10px;
        }
        .checkins-top-scroll::-webkit-scrollbar-thumb {
            background: #64748b;
            border-radius: 9999px;
        }
        .checkins-top-scroll::-webkit-scrollbar-thumb:hover {
            background: #1e3a5f;
        }
        .checkins-table-wrap .table-scroll {
            overflow-x: auto;
            border-radius: 0.75rem;
            border: 1px solid #e2e8f0;
            background: #ffffff;
        }
        .checkins-table-wrap .health-table {
            min-width: 960px;
            width: 100%;
            border-collapse: collapse;
        }
        .checkins-table-wrap .health-table thead th {
            position: sticky;
            top: 0;
            z-index: 10;
            background: #f8fafc;
            border-bottom: 1px solid #cbd5e1;
            padding: 0.8rem 0.9rem;
            font-size: 0.7rem;
            letter-spacing: 0.05em;
            color: #475569;
            white-space: nowrap;
        }
        .checkins-table-wrap .health-table tbody td {
            padding: 0.9rem;
            vertical-align: top;
            border-bottom: 1px solid #f1f5f9;
        }
        .checkins-table-wrap .health-table tbody tr {
            transition: background-color 0.15s ease;
        }
        .checkins-table-wrap .health-table tbody tr:hover {
            background-color: #f1f5f9;
        }
        @media (max-width: 640px) {
            .checkins-filter-bar {
                padding: 0.85rem;
            }
            .checkins-filter-group {
                flex: 1 1 100%;
            }
            .checkins-bulk-actions {
                width: 100%;
            }
            .checkins-bulk-actions button {
                flex: 1 1 auto;
                justify-content: center;
            }
        }
    </style>e>
    <div x-data="{
        syncFromTop() { $refs.mainScroll.scrollLeft = $refs.topScroll.scrollLeft; },
        syncFromMain() { $refs.topScroll.scrollLeft = $refs.mainScroll.scrollLeft; },
        updateWidth() {
            if ($refs.mainScroll && $refs.topInner) {
                $refs.topInner.style.width = $refs.mainScroll.scrollWidth + 'px';
            }
        }
    }" x-init="$nextTick(() => { updateWidth(); new ResizeObserver(() => updateWidth()).observe($refs.mainScroll); })" class="checkins-table-wrap">
        <div x-ref="topScroll" @scroll="syncFromTop()" class="checkins-top-scroll" aria-label="Top horizontal table scrollbar">
            <div x-ref="topInner" style="height: 1px;"></div>
        </div>
        <div x-ref="mainScroll" @scroll="syncFromMain()" class="table-scroll" role="region" aria-label="Scrollable patient check-in table" tabindex="0">
                <table class="health-table">
                    <thead><tr><th><span class="sr-only">SELECT</span></th><th>SUBMITTED</th><th>PATIENT</th><th>CONTACT</th><th>VISIT REASON</th><th>STATUS / QUEUE</th><th>WAIT ESTIMATE</th><th>ACTIONS</th></tr></thead>
                    <tbody>
                        @forelse ($checkIns as $checkIn)
                            <tr id="check-in-{{ $checkIn->id }}" wire:key="check-in-{{ $checkIn->id }}">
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
                                    @if ($checkIn->gender)
                                        <small class="block">Gender: {{ ucfirst($checkIn->gender) }}</small>
                                    @endif
                                    @if ($checkIn->identity_type || $checkIn->identity_number)
                                        <small class="block">Identity: {{ $checkIn->identity_type ? str($checkIn->identity_type)->title() : 'Not specified' }}{{ $checkIn->identity_number ? ' · '.$checkIn->identity_number : '' }}</small>
                                    @endif
                                    @if ($checkIn->patient)
                                        <small class="block">Linked: {{ $checkIn->patient->patient_number }} — {{ $checkIn->patient->full_name }}</small>
                                    @elseif ($checkIn->possibleMatchPatient)
                                        <small class="mt-1 block rounded-md border border-amber-200 bg-amber-50 p-2 text-amber-900" role="alert">
                                            Possible existing patient. A new request was submitted for this patient:
                                            <a class="font-semibold underline" href="{{ route('patients', ['patient' => $checkIn->possibleMatchPatient?->id]) }}">{{ $checkIn->possibleMatchPatient->patient_number }} — {{ $checkIn->possibleMatchPatient->full_name }}</a>
                                            @if ($checkIn->existing_patient_number)
                                                <span class="block">Number entered: {{ $checkIn->existing_patient_number }}. Verify the match before registration.</span>
                                            @endif
                                        </small>
                                    @elseif ($checkIn->existing_patient_number)
                                        <small class="block">
                                            Existing number: {{ $checkIn->existing_patient_number }}
                                            @if ($checkIn->requestedPatient)
                                                · Possible match: <a class="text-blue-700 underline" href="{{ route('patients', ['patient' => $checkIn->requestedPatient?->id]) }}">{{ $checkIn->requestedPatient->full_name }}</a>
                                            @else
                                                · No matching record found
                                            @endif
                                        </small>
                                    @else
                                        <small class="block">New patient request</small>
                                    @endif
                                </td>
                                <td data-label="Contact">{{ $checkIn->phone ?: '—' }}<small class="block">{{ $checkIn->email ?: '' }}</small><small class="block">{{ $checkIn->address ?: '' }}</small></td>
                                <td data-label="Visit reason" style="min-width: 290px; max-width: 380px; white-space: normal; word-break: normal; overflow-wrap: break-word; vertical-align: top;">
                                    @if ($checkIn->reason_for_visit)
                                        <p class="mb-1.5 text-xs leading-5 text-slate-800">{{ $checkIn->reason_for_visit }}</p>
                                    @elseif (! $checkIn->symptom_summary && ! $checkIn->symptom_concern)
                                        <span class="text-xs text-slate-400">Not provided</span>
                                    @endif
                                    @if ($checkIn->symptom_summary)
                                        <div class="mt-2 rounded-lg border border-blue-200 bg-blue-50/70 p-2.5 text-xs leading-relaxed text-slate-800">
                            <p class="text-[11px] font-bold text-slate-700">HealthSyncAI Intake Summary</p>
                            <p class="mt-1.5 whitespace-pre-line text-xs leading-relaxed text-slate-700">{{ $checkIn->symptom_summary }}</p>
                        </div>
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
                                                <button type="button" wire:click="openReviewModal({{ $checkIn->id }})" class="small-outline-button">{{ $checkIn->visit_type === 'online_appointment' ? 'Verify & confirm appointment' : 'Verify & register' }}</button>
                                            @elseif ($checkIn->possibleMatchPatient || $checkIn->requestedPatient)
                                                <button type="button" wire:click="openReviewModal({{ $checkIn->id }})" class="small-outline-button">{{ $checkIn->visit_type === 'online_appointment' ? 'Match & confirm appointment' : 'Match & register' }}</button>
                                            @elseif ($checkIn->existing_patient_number)
                                                <button type="button" wire:click="openReviewModal({{ $checkIn->id }})" class="small-outline-button">{{ $checkIn->visit_type === 'online_appointment' ? 'Create patient & confirm' : 'Register as new patient' }}</button>
                                            @else
                                                <button type="button" wire:click="openReviewModal({{ $checkIn->id }})" class="small-outline-button">{{ $checkIn->visit_type === 'online_appointment' ? 'Create patient & confirm' : 'Create patient & register' }}</button>
                                            @endif
                                        </div>
                                    @elseif ($checkIn->status === 'scheduled' && $statusFilter === 'scheduled')
                                        @php $isDueAppt = $checkIn->appointment && $checkIn->appointment->scheduled_at->lessThanOrEqualTo(\App\Support\ClinicTime::now()); @endphp
                                        @if ($isDueAppt)
                                            <button type="button" wire:click="registerAppointmentArrival({{ $checkIn->id }})" class="small-outline-button">Register arrival in queue</button>
                                        @else
                                            <small>Do not add to the queue until the patient arrives.</small>
                                        @endif
                                    @elseif (in_array($checkIn->status, ['registered', 'in_consultation'], true))
                                        <div class="flex flex-col gap-2">
                                            @if ($checkIn->patient)
                                                <a href="{{ route('patients', ['patient' => ($checkIn->patient)?->id ?? $checkIn->patient]) }}" class="small-outline-button">Open patient record</a>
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
    </div>
            @error('appointmentArrival')
                <p class="clinical-notice" role="alert">{{ $message }}</p>
            @enderror
            @include('livewire.partials.clean-pagination', ['paginator' => $checkIns, 'label' => 'check-ins'])
        </section>
    </main>
    <style>
        #wcc-qr-print-sheet { display: none; }
        @media print {
            @page { margin: 0; size: portrait; }
            html, body { height: 100% !important; overflow: hidden !important; margin: 0 !important; padding: 0 !important; }
            body.printing-qr-poster * { visibility: hidden !important; }
            body.printing-qr-poster #wcc-qr-print-sheet,
            body.printing-qr-poster #wcc-qr-print-sheet * { visibility: visible !important; }
            body.printing-qr-poster #wcc-qr-print-sheet {
                display: flex !important;
                justify-content: center !important;
                align-items: stretch !important;
                position: fixed !important;
                inset: 0 !important;
                width: 100% !important;
                height: 100% !important;
                background: #ffffff !important;
                padding: 0.4in !important;
                box-sizing: border-box !important;
                z-index: 99999 !important;
            }
        }
    </style>

    <div id="wcc-qr-print-sheet" aria-hidden="true">
        <div style="width: 100%; height: 100%; display: flex; flex-direction: column; justify-content: space-between; background: #ffffff; border: 3px solid #1c3559; border-radius: 20px; overflow: hidden; font-family: Inter, system-ui, -apple-system, sans-serif; color: #172b4d; box-sizing: border-box;">
            <div style="background: #1c3559; color: #ffffff; padding: 28px 32px; text-align: center; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                @php($qrIsAntipolo = in_array(strtolower(trim((string) (auth()->user()?->campus ?? session('active_campus', 'qc')))), ['ac', 'antipolo'], true))
                <p style="margin: 0; font-size: 13px; letter-spacing: 0.14em; text-transform: uppercase; color: #bfdbfe; font-weight: 700;">World Citi Colleges — {{ ($qrIsAntipolo ?? false) ? 'Antipolo Campus' : 'Quezon City Campus' }}</p>
                <h1 style="margin: 8px 0 6px 0; font-size: 32px; font-weight: 800; color: #ffffff;">Dental &amp; Medical Clinic</h1>
                <p style="margin: 0; font-size: 16px; color: #dbeafe;">Online Patient Check-In &amp; Consultation Portal</p>
            </div>

            <div style="padding: 24px 36px; text-align: center; flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center;">
                <div style="display: inline-block; padding: 20px; border: 2.5px solid #cbd5e1; border-radius: 24px; background: #ffffff; margin-bottom: 16px;">
                    <img src="{{ route('patient-check-in.qr', ['campus' => $isAntipolo ? 'ANTIPOLO' : 'QC']) }}" width="330" height="330" alt="Patient Check-In QR" style="display: block; width: 330px; height: 330px;">
                </div>
                <div style="margin-bottom: 24px;">
                    <span style="display: inline-block; background: #eaf0f8; color: #1c3559; font-weight: 700; font-size: 15px; padding: 9px 22px; border-radius: 9999px; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                        {{ route('patient-check-in', ['campus' => ($qrIsAntipolo ?? false) ? 'Antipolo' : 'QC']) }}
                    </span>
                </div>
                <div style="width: 100%; text-align: left; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 16px; padding: 20px 26px; box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                    <h2 style="margin: 0 0 14px 0; font-size: 14px; text-transform: uppercase; letter-spacing: 0.06em; color: #1c3559;">How to Check In Online</h2>
                    <div style="display: flex; gap: 14px; align-items: flex-start; margin-bottom: 12px; font-size: 15px; line-height: 1.45;">
                        <span style="background: #1c3559; color: #ffffff; font-weight: 700; width: 26px; height: 26px; border-radius: 9999px; display: inline-flex; align-items: center; justify-content: center; font-size: 13px; flex-shrink: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact;">1</span>
                        <div><strong>Scan the QR Code</strong> using your phone camera to open the WCC Clinic Check-In page.</div>
                    </div>
                    <div style="display: flex; gap: 14px; align-items: flex-start; margin-bottom: 12px; font-size: 15px; line-height: 1.45;">
                        <span style="background: #1c3559; color: #ffffff; font-weight: 700; width: 26px; height: 26px; border-radius: 9999px; display: inline-flex; align-items: center; justify-content: center; font-size: 13px; flex-shrink: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact;">2</span>
                        <div><strong>Fill Out Your Visit Details</strong> with your Student ID, name, and reason for visit.</div>
                    </div>
                    <div style="display: flex; gap: 14px; align-items: flex-start; font-size: 15px; line-height: 1.45;">
                        <span style="background: #1c3559; color: #ffffff; font-weight: 700; width: 26px; height: 26px; border-radius: 9999px; display: inline-flex; align-items: center; justify-content: center; font-size: 13px; flex-shrink: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact;">3</span>
                        <div><strong>Proceed to the Clinic Counter</strong> for verification and your queue number.</div>
                    </div>
                </div>
            </div>

            <div style="background: #eaf0f8; padding: 14px 24px; text-align: center; font-size: 13px; color: #475569; font-weight: 600; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                For urgent medical concerns, please speak directly to clinic staff at the counter immediately.
            </div>
        </div>
    </div>

@if ($showReviewModal && ! empty($reviewData))
<div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 p-4" role="dialog" aria-modal="true">
<div class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl">
<div class="flex items-center justify-between border-b border-slate-200 bg-[#192f52] px-6 py-4 text-white">
<div><p class="text-xs font-semibold uppercase tracking-wider text-cyan-200">Staff Verification &amp; Intake Review</p><h3 class="text-lg font-bold">Review Student Submission Before Accepting</h3></div>
<button type="button" wire:click="closeReviewModal" class="rounded-lg p-1.5 text-slate-200 hover:bg-white/10">✕</button>
</div>
<div class="space-y-4 p-6 text-sm">
                    <?php if (!empty($reviewData['is_walk_in'])): ?>
                        <div class="rounded-lg border border-emerald-300 bg-emerald-50/95 px-3 py-2 text-xs">
                            <div class="flex items-start gap-2">
                                <span class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-emerald-600 text-[11px] font-bold text-white">&#10003;</span>
                                <div class="min-w-0 flex-1">
                                    <p class="font-bold text-emerald-950">Walk-In Check-In — Immediate Queue Registration</p>
                                    <p class="mt-0.5 leading-snug text-emerald-900">This submission is set for Walk-In today. Clicking <strong>Confirm &amp; Accept Student</strong> will immediately assign a queue number for today's clinic session.</p>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    

                    <?php if (!empty($reviewData['ai_past_suggestion'])): ?>
                        <div class="rounded-lg border border-amber-300 bg-amber-50/90 px-3 py-2 text-xs">
                            <div class="flex items-start gap-2">
                                <span class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded bg-amber-500 text-[10px] font-bold text-white">AI</span>
                                <div class="min-w-0 flex-1">
                                    <p class="font-bold text-amber-950">{{ $reviewData['ai_past_suggestion']['headline'] ?? '' }}</p>
                                    <p class="mt-0.5 leading-snug text-amber-900">{{ $reviewData['ai_past_suggestion']['advice'] ?? '' }}</p>
                                    <?php if (!empty($reviewData['ai_past_suggestion']['slots'])): ?>
                                        <div class="mt-1.5 flex flex-wrap gap-1">
                                            <?php foreach ($reviewData['ai_past_suggestion']['slots'] as $slot): ?>
                                                <span class="rounded border border-amber-200 bg-white px-1.5 py-0.5 text-[10px] font-semibold text-slate-700">{{ $slot }}</span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
@if (!empty($reviewData['matched_patient']))
                        <div class="rounded-xl border border-blue-200 bg-blue-50/90 px-4 py-3 text-xs">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="font-extrabold text-blue-950">Existing Patient Record Matched ({{ $reviewData['matched_patient']['patient_number'] }})</p>
                                    <p class="mt-0.5 text-blue-900">Matches <strong>{{ $reviewData['matched_patient']['full_name'] }}</strong> ({{ $reviewData['matched_patient']['program'] }}). Accepting will link this visit directly to their existing record.</p>
                                </div>
                                <a href="{{ $reviewData['matched_patient']['url'] }}" class="shrink-0 rounded-lg bg-blue-600 px-3 py-1.5 text-[11px] font-bold text-white shadow-xs hover:bg-blue-700">
                                    View Profile &rarr;
                                </a>
                            </div>
                        </div>
                    @else
                    @if ($reviewData['identity_found'] && $reviewData['sid_matches'] && $reviewData['name_matches'])
<div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-emerald-900"><p class="font-bold">✓ Verified Match in Student Identities ({{ ($reviewData['campus'] ?? '-') }})</p><p class="mt-0.5 text-xs">Student ID <strong>{{ ($reviewData['official_school_id'] ?? '-') }}</strong> and name match the official campus roster.</p></div>
@elseif ($reviewData['identity_found'])
<div class="rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-amber-900"><p class="font-bold">⚠ Partial Match — Verify Student ID &amp; Details Carefully</p><p class="mt-0.5 text-xs">Roster ID: <strong>{{ ($reviewData['official_school_id'] ?? '-') }}</strong> | Roster Name: <strong>{{ ($reviewData['official_name'] ?? '-') }}</strong></p></div>
@else
<div class="rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-rose-900"><p class="font-bold">✕ Not Found in Student Identities ({{ ($reviewData['campus'] ?? '-') }})</p><p class="mt-0.5 text-xs">Student ID <strong>{{ ($reviewData['submitted_student_id'] ?? '-') }}</strong> was not found in the campus student list. Verify physical school ID before accepting.</p></div>
@endif
                    @endif
                    
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
<div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-1.5">
<p class="text-xs font-bold uppercase tracking-wider text-slate-500">Submitted Form Details</p>
<p><span class="text-slate-500">Full Name:</span> <strong>{{ ($reviewData['full_name'] ?? '-') }}</strong></p>
<p><span class="text-slate-500">Student ID:</span> <strong class="text-blue-800">{{ ($reviewData['submitted_student_id'] ?? '-') }}</strong></p>
<p><span class="text-slate-500">Campus:</span> <strong>{{ ($reviewData['campus'] ?? '-') }}</strong></p>
<p><span class="text-slate-500">Course:</span> <strong>{{ ($reviewData['course'] ?? '-') }}</strong></p>
<p><span class="text-slate-500">Birthdate / Gender:</span> {{ ($reviewData['date_of_birth'] ?? '-') }} • {{ ($reviewData['gender'] ?? '-') }}</p>
<p><span class="text-slate-500">Phone:</span> {{ ($reviewData['phone'] ?? '-') }}</p>
<p><span class="text-slate-500">Email:</span> {{ ($reviewData['email'] ?? '-') }} @if ($reviewData['email_verified']) <span class="ml-1 rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-800">Verified</span> @endif</p>
</div>
<div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-1.5">
<p class="text-xs font-bold uppercase tracking-wider text-slate-500">Student Identities Roster &amp; Visit</p>
<p><span class="text-slate-500">Roster ID:</span> <strong>{{ ($reviewData['official_school_id'] ?? '-') }}</strong></p>
<p><span class="text-slate-500">Roster Name:</span> <strong>{{ ($reviewData['official_name'] ?? '-') }}</strong></p>
<p><span class="text-slate-500">Roster Program:</span> {{ ($reviewData['official_program'] ?? '-') }}</p>
<p><span class="text-slate-500">Year Level:</span> {{ ($reviewData['official_year_level'] ?? '-') }}</p>
<p><span class="text-slate-500">Visit Type:</span> <strong>{{ ($reviewData['visit_type'] ?? '-') }}</strong></p>
<p><span class="text-slate-500">Submitted:</span> <strong>{{ $reviewData['submitted_at'] ?? '—' }}</strong></p>
                        <p><span class="text-slate-500">Schedule:</span> <strong>{{ $reviewData['requested_at'] }}</strong></p>
<p><span class="text-slate-500">Emergency:</span> {{ ($reviewData['emergency_contact'] ?? '-') }}</p>
</div>
</div>
<div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5">
                        <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Reason for visit / symptoms</p>
                        <?php
        $revAiSummary = trim((string) ($reviewData['ai_intake_summary'] ?? ''));
        $revAiSummary = strcasecmp($revAiSummary, 'Not provided') === 0 ? '' : $revAiSummary;
        $revTypedReason = trim((string) ($reviewData['ai_intake_summary'] ?? ''));
        $revConcern = is_array($reviewData['symptom_concern'] ?? null) ? $reviewData['symptom_concern'] : [];
        $revConcernFields = [
            'Main complaint' => 'main_complaint',
            'Symptoms' => 'symptoms',
            'When it started' => 'started_when',
            'Duration (days)' => 'duration_days',
            'Severity (patient-reported)' => 'severity',
            'Frequency' => 'frequency',
            'Other concerns' => 'other_concerns',
        ];
        $hasRevConcern = collect($revConcernFields)->contains(fn ($key) => filled(data_get($revConcern, $key)));
    ?>

                        @if ($revAiSummary !== '' && $revAiSummary !== 'No symptoms or visit reason provided.')
                            <div class="mt-2 rounded-lg border border-blue-200 bg-blue-50/70 p-3 text-xs leading-relaxed text-slate-800 whitespace-pre-line">
                                <span class="block font-bold text-slate-900 mb-1">HealthSyncAI Intake Summary</span>
                                {{ $revAiSummary }}
                            </div>
                        @endif

                        @if ($revTypedReason !== '' && trim($revTypedReason) !== trim($revAiSummary))
                            <p class="mt-2 text-sm text-slate-800 whitespace-pre-line">{{ $revTypedReason }}</p>
                        @endif

                        <?php if ($hasRevConcern): ?>
                            <div class="mt-2 rounded-lg border border-blue-200 bg-blue-50/70 p-3 text-xs leading-relaxed text-slate-800 space-y-0.5">
                                <span class="block font-bold text-slate-900">Patient-reported concern</span>
                            <span class="block text-[11px] text-slate-500 mb-1.5">No AI summary was generated. Review the patient's original responses:</span>
                                <?php foreach ($revConcernFields as $label => $field): ?>
                                    <?php $revFieldVal = data_get($revConcern, $field); ?>
                                    <?php if (filled($revFieldVal)): ?>
                                        <p><strong>{{ $label }}:</strong> {{ $revFieldVal }}</p>
                                    <?php endif; ?>
                <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                        
                    </div>
</div>
<div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-200 bg-slate-50 px-6 py-4">
<button type="button" wire:click="closeReviewModal" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100">Cancel</button>
<button type="button" wire:click="rejectCheckIn({{ ($reviewData['id'] ?? '') }}); closeReviewModal()" class="rounded-xl border border-rose-300 bg-rose-50 px-4 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-100">Decline Request</button>
                    <?php if (!empty($reviewData['is_past_appointment'])): ?>
                        <?php if (!empty($reviewData['ai_past_suggestion']['available_today'])): ?>
                            <button type="button" wire:click="convertPastAppointmentToWalkIn" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-emerald-700">
                                Convert to Walk-In Today
                            </button>
                        <?php endif; ?>
                    <?php else: ?>
                        @if (!empty($reviewData['matched_patient']))
                            <button type="button" wire:click="matchToExistingRecordAndOpenProfile" class="rounded-xl bg-blue-600 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-blue-700">
                                Match to Existing Record
                            </button>
                            <button type="button" wire:click="createSeparateRecordAndTimeIn" class="rounded-xl bg-[#192f52] px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-blue-900">
                                Make Separate Record
                            </button>
                        @else
                            <button type="button" wire:click="confirmAndAcceptReview" class="rounded-xl bg-[#192f52] px-5 py-2 text-xs font-bold text-white shadow-sm hover:bg-blue-900">
                                Confirm &amp; Accept Student
                            </button>
                        @endif
                    <?php endif; ?>
                </div>
</div>
</div>
@endif
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const params = new URLSearchParams(window.location.search);
    const targetId = params.get('highlightCheckIn') || params.get('checkIn');
    if (targetId) {
        const row = document.getElementById('check-in-' + targetId);
        if (row) {
            row.scrollIntoView({ behavior: 'smooth', block: 'center' });
            row.style.transition = 'background-color 0.4s ease, box-shadow 0.4s ease';
            row.style.backgroundColor = '#dbeafe';
            row.style.boxShadow = 'inset 4px 0 0 #0284c7';
            setTimeout(() => {
                row.style.backgroundColor = '';
                row.style.boxShadow = '';
            }, 4500);
        }
    }
});
</script>
