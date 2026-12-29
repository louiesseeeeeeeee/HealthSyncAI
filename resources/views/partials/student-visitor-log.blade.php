@php
    $activeInsideLogs = \App\Support\ClinicTime::whereBusinessDate(
        \App\Models\CheckIn::query()->with('patient:id,patient_number,first_name,middle_name,last_name'),
        'check_in_date'
    )
        ->whereNotIn('status', ['rejected', 'cancelled', 'completed'])
        ->whereNull('completed_at')
        ->where(function ($q) {
            $q->whereNotNull('time_in_at')
              ->orWhereIn('status', ['registered', 'in_consultation']);
        })
        ->orderByDesc('time_in_at')
        ->orderBy('queue_number')
        ->get();

    $defaultHistoryDate = \App\Support\ClinicTime::today()->toDateString();
    $activePatientIds = $activeInsideLogs->pluck('patient_id')->filter()->map(fn ($id) => (int) $id)->all();
    $activeIdentityNums = $activeInsideLogs->pluck('identity_number')->filter()->map(fn ($s) => strtolower(trim((string) $s)))->all();
    $activeFullNames = $activeInsideLogs->map(fn ($l) => strtolower(trim((string) ($l->full_name ?: ($l->first_name . ' ' . $l->last_name)))))->filter()->all();
    $isCurrentlyActive = function (?int $pid, ?string $idNum, string $fullName) use ($activePatientIds, $activeIdentityNums, $activeFullNames): bool {
        if ($pid && in_array((int) $pid, $activePatientIds, true)) return true;
        if ($idNum && in_array(strtolower(trim($idNum)), $activeIdentityNums, true)) return true;
        if ($fullName !== '' && in_array(strtolower(trim($fullName)), $activeFullNames, true)) return true;
        return false;
    };
    $directoryCandidates = collect();
    foreach (\App\Models\Patient::query()->with('identity')->orderBy('last_name')->get() as $p) {
        $sid = $p->identity?->school_id ?: $p->patient_number;
        if ($isCurrentlyActive($p->id, $sid, (string) $p->full_name)) continue;
        $directoryCandidates->push([
            'label' => $p->full_name,
            'id_num' => $sid,
            'value' => $sid ?: $p->full_name,
            'search' => strtolower($p->full_name . ' ' . $sid . ' ' . $p->patient_number),
        ]);
    }
    foreach ((class_exists(\App\Models\PatientIdentity::class) ? \App\Models\PatientIdentity::query() : \App\Models\Patient::query()->whereRaw('1=0'))->orderBy('last_name')->get() as $si) {
        $full = trim($si->first_name . ' ' . ($si->middle_name ? $si->middle_name . ' ' : '') . $si->last_name);
        if (! $isCurrentlyActive(null, $si->school_id, $full) && ! $directoryCandidates->contains(fn ($item) => strtolower((string) $item['id_num']) === strtolower((string) $si->school_id))) {
            $directoryCandidates->push([
                'label' => $full,
                'id_num' => $si->school_id,
                'value' => $si->school_id ?: $full,
                'search' => strtolower($full . ' ' . $si->school_id),
            ]);
        }
    }
    $directoryJson = $directoryCandidates->values()->toJson();
    $historyByDate = \App\Models\CheckIn::query()
        ->with('patient:id,patient_number,first_name,middle_name,last_name')
        ->whereNotIn('status', ['rejected', 'cancelled'])
        ->whereNotNull('time_in_at')
        ->whereNotNull('completed_at')
        ->orderByDesc('check_in_date')
        ->orderByDesc('completed_at')
        ->limit(300)
        ->get()
        ->groupBy(fn ($row) => $row->check_in_date?->toDateString() ?? $defaultHistoryDate);
@endphp

<section
    id="clinic-counter-log-section"
    x-data="{
        tab: 'active',
        studentInput: '',
        dropdownOpen: false,
        directory: {{ $directoryJson }},
        get matchingStudents() {
            const q = (this.studentInput || '').trim().toLowerCase();
            if (q.length < 1) return [];
            return this.directory.filter(s => s.search.includes(q)).slice(0, 6);
        },
        datePickerInput: '{{ $defaultHistoryDate }}',
        selectedDates: ['{{ $defaultHistoryDate }}'],
        addDate() {
            const d = (this.datePickerInput || '').trim();
            if (!d || this.selectedDates.includes(d) || this.selectedDates.length >= 5) return;
            this.selectedDates.push(d);
        },
        removeDate(d) {
            if (this.selectedDates.length <= 1) return;
            this.selectedDates = this.selectedDates.filter(item => item !== d);
        },
        resetToday() {
            this.datePickerInput = '{{ $defaultHistoryDate }}';
            this.selectedDates = ['{{ $defaultHistoryDate }}'];
        }
    }"
    style="scroll-margin-top: 5.5rem; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 1.25rem; padding: 1.35rem 1.5rem; margin-bottom: 1.25rem;"
>
    <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem; margin-bottom: 1rem;">
        <div>
            <span style="display: inline-block; font-size: 0.68rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; padding: 0.18rem 0.6rem; border-radius: 9999px; background-color: #eaf0f8; color: #1c3559;">
                Clinic Counter Log
            </span>
            <h3 style="margin: 0.35rem 0 0.15rem 0; font-size: 1.05rem; font-weight: 700; color: #172b4d;">
                Student Time In &amp; Time Out Log
            </h3>
            <p style="margin: 0; font-size: 0.78rem; color: #64748b;">
                Record student arrivals and departures. Scheduled patients show <strong>Not timed in yet</strong> until staff click <strong>Time In</strong>.
            </p>
        </div>

        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem;">
            <button type="button" @click="tab = 'active'" :style="(tab === 'active' ? 'background:#192f52;color:#ffffff;border:1px solid #192f52;' : 'background:#f8fafc;color:#172b4d;border:1px solid #cbd5e1;') + ' border-radius:0.5rem; padding:0.42rem 0.85rem; font-size:0.76rem; font-weight:700; cursor:pointer; white-space:nowrap;'">
                Inside Clinic ({{ $activeInsideLogs->count() }})
            </button>
            <button type="button" @click="tab = 'history'" :style="(tab === 'history' ? 'background:#192f52;color:#ffffff;border:1px solid #192f52;' : 'background:#f8fafc;color:#172b4d;border:1px solid #cbd5e1;') + ' border-radius:0.5rem; padding:0.42rem 0.85rem; font-size:0.76rem; font-weight:700; cursor:pointer; white-space:nowrap;'">
                Daily History Log
            </button>
            <a href="{{ route('workspace.visitor-log.export') }}" style="background: #f0fdf4; color: #166534; border: 1px solid #86efac; border-radius: 0.5rem; padding: 0.42rem 0.85rem; font-size: 0.76rem; font-weight: 700; text-decoration: none; white-space: nowrap;">
                ⬇ Download All CSV
            </a>
        </div>
    </div>

    <div x-show="tab === 'active'">
        @if (auth()->user()?->role !== 'super_admin')
    <form method="POST" action="{{ route('workspace.visitor-log.time-in') }}" style="display: grid; grid-template-columns: minmax(210px, 1.4fr) minmax(200px, 1fr) auto; gap: 0.75rem; align-items: end; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 0.85rem; padding: 0.9rem 1rem; margin-bottom: 1rem;">
        @csrf
        <div style="position: relative;" @click.outside="dropdownOpen = false">
            <label for="visitor_student_query" style="display: block; font-size: 0.72rem; font-weight: 700; color: #1c3559; margin-bottom: 0.28rem;">Student Name or Student ID</label>
            <input id="visitor_student_query" type="text" name="student_query" x-model="studentInput" @focus="dropdownOpen = true" @input="dropdownOpen = true" autocomplete="off" required placeholder="Type student name or ID (e.g. Melissa)..." style="width: 100%; box-sizing: border-box; min-height: 2.4rem; border: 1px solid #cbd5e1; border-radius: 0.55rem; background: #ffffff; padding: 0 0.75rem; font-size: 0.8rem; color: #172b4d;">
            <div x-show="dropdownOpen && matchingStudents.length > 0" x-cloak style="position: absolute; left: 0; right: 0; top: 100%; margin-top: 0.25rem; background: #ffffff; border: 1.5px solid #93c5fd; border-radius: 0.65rem; box-shadow: 0 12px 28px rgba(15, 23, 42, 0.16); z-index: 60; overflow: hidden;">
                <template x-for="st in matchingStudents" :key="st.value + st.label">
                    <button type="button" @click="studentInput = st.label + (st.id_num ? ' (' + st.id_num + ')' : ''); dropdownOpen = false;" style="width: 100%; text-align: left; padding: 0.55rem 0.75rem; border: 0; border-bottom: 1px solid #f1f5f9; background: #ffffff; cursor: pointer; display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                        <span style="font-size: 0.79rem; font-weight: 700; color: #172b4d;" x-text="st.label"></span>
                        <span style="font-size: 0.7rem; font-weight: 600; color: #1c3559; background: #eaf0f8; padding: 0.15rem 0.45rem; border-radius: 9999px;" x-text="st.id_num || 'Student'"></span>
                    </button>
                </template>
            </div>
        </div>
        <div>
            <label for="visitor_purpose" style="display: block; font-size: 0.72rem; font-weight: 700; color: #1c3559; margin-bottom: 0.28rem;">Purpose of Entry</label>
            <select id="visitor_purpose" name="purpose" style="width: 100%; box-sizing: border-box; min-height: 2.4rem; border: 1px solid #cbd5e1; border-radius: 0.55rem; background: #ffffff; padding: 0 0.75rem; font-size: 0.8rem; color: #172b4d;">
                <option value="Emergency / Urgent Case" style="color: #b91c1c; font-weight: 700;">🚨 Emergency / Urgent Case (Immediate Triage)</option>
                <option value="Question / Counter Inquiry" selected>Question / Counter Inquiry (No Appointment)</option>
                <option value="Vital Signs / BP Check">Vital Signs / BP Check</option>
                <option value="Walk-In Consultation">Walk-In Consultation</option>
                <option value="Medical Certificate / Clearance">Medical Certificate / Clearance</option>
                <option value="First Aid / Rest">First Aid / Rest</option>
            </select>
        </div>
        <button type="submit" style="min-height: 2.4rem; background-color: #16a34a; color: #ffffff; border: 1px solid #15803d; border-radius: 0.55rem; padding: 0 1.1rem; font-size: 0.8rem; font-weight: 700; cursor: pointer; white-space: nowrap;">
            + Log Time In
        </button>
    </form>
        @else
            <p style="margin: 0 0 1rem; padding: 0.65rem 0.9rem; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 0.65rem; font-size: 0.8rem; color: #475569;">View-only audit mode: Student Time-In and Time-Out recording is restricted to Clinic Staff.</p>
        @endif
    </div>

    <div x-show="tab === 'active'" style="border: 1px solid #cbd5e1; border-radius: 0.85rem; overflow: hidden;">
        @if ($activeInsideLogs->isEmpty())
            <p style="margin: 0; padding: 1.15rem; text-align: center; font-size: 0.8rem; color: #64748b; background: #f8fafc;">
                No students currently inside the clinic.
            </p>
        @else
            <div style="overflow-x: auto;">
                <table class="health-table" style="width: 100%; font-size: 0.8rem; margin: 0;">
                    <thead>
                        <tr><th>PATIENT #</th><th>STUDENT</th><th>CATEGORY</th><th>PURPOSE</th><th>TIME IN</th><th>ACTION</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($activeInsideLogs as $log)
                            @php
                                $vType = strtolower((string) $log->visit_type);
                                $badgeLabel = match ($vType) {
                                    'emergency' => 'Emergency',
                                    'online_appointment' => 'Scheduled',
                                    'inquiry' => 'Inquiry / Question',
                                    default => 'Walk-In',
                                };
                                $badgeStyle = match ($vType) {
                                    'emergency' => 'background:#fee2e2;color:#991b1b;',
                                    'online_appointment' => 'background:#dbeafe;color:#1e40af;',
                                    'inquiry' => 'background:#fef3c7;color:#92400e;',
                                    default => 'background:#e2e8f0;color:#334155;',
                                };
                            @endphp
                            <tr id="counter-log-{{ $log->id }}">
                                <td>
                                    @php $patNum = $log->patient?->patient_number ?: (str_starts_with((string) $log->identity_number, 'PAT') ? $log->identity_number : null); @endphp
                                    @if ($patNum && $log->patient_id && $log->time_in_at)
                                        <a href="{{ route('patients', ['patient' => ($log->patient_id)?->id ?? $log->patient_id]) }}" title="Open Patient Health Examination Card & Medical Records" style="display: inline-flex; align-items: center; gap: 0.35rem; background-color: #dbeafe; color: #1d4ed8; border: 1.5px solid #93c5fd; padding: 0.25rem 0.6rem; border-radius: 0.5rem; font-size: 0.76rem; font-weight: 800; text-decoration: none; box-shadow: 0 1px 2px rgba(29, 78, 216, 0.12);">
                                            <span>{{ $patNum }}</span>
                                            <span aria-hidden="true">↗</span>
                                        </a>
                                    @elseif ($patNum && $log->patient_id)
                                        <a href="{{ route('patients', ['patient' => ($log->patient_id)?->id ?? $log->patient_id]) }}" style="display: inline-flex; align-items: center; gap: 0.35rem; background-color: #dbeafe; color: #1d4ed8; border: 1.5px solid #93c5fd; padding: 0.25rem 0.6rem; border-radius: 0.5rem; font-size: 0.76rem; font-weight: 800; text-decoration: none; box-shadow: 0 1px 2px rgba(29, 78, 216, 0.12);">{{ $patNum }}</a>
                                    @elseif ($patNum)
                                        <strong>{{ $patNum }}</strong>
                                    @else
                                        <span style="font-size: 0.72rem; font-weight: 600; color: #94a3b8;">Unassigned</span>
                                    @endif
                                </td>
                                <td>
                                    <strong>{{ $log->patient?->full_name ?: $log->full_name }}</strong>
                                    @if ($log->identity_number)
                                        <small style="display: block; color: #64748b;">ID: {{ $log->identity_number }}</small>
                                    @endif
                                </td>
                                <td><span style="display: inline-block; font-size: 0.7rem; font-weight: 700; padding: 0.18rem 0.55rem; border-radius: 9999px; {{ $badgeStyle }}">{{ $badgeLabel }}</span></td>
                                <td>{{ $log->reason_for_visit ?: 'Clinic Visit' }}</td>
                                <td>
                                    @if ($log->time_in_at)
                                        <strong style="color: #166534;">{{ \App\Support\ClinicTime::formatSystemTimestamp($log->time_in_at, 'h:i A') }}</strong>
                                    @else
                                        <span style="font-size: 0.74rem; font-weight: 600; color: #b45309;">Not timed in yet</span>
                                    @endif
                                </td>
                                <td>
                                    @if (! $log->time_in_at)
                                        <form method="POST" action="{{ route('dashboard.queue.time-in', $log) }}" style="margin: 0;">
                                            @csrf
                                            <button type="submit" class="small-outline-button" style="background-color: #16a34a; color: #ffffff; border-color: #15803d; font-weight: 700;">Time In</button>
                                        </form>
                                    @else
                                        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem;">
                                        @if ($vType === 'emergency')<button type="button" onclick="window.wccOpenEmModal(this)" data-id="{{ $log->id }}" data-pid="{{ $log->patient_id }}" data-patnum="{{ $log->patient?->patient_number ?? (str_starts_with((string) $log->identity_number, 'PAT') ? $log->identity_number : '') }}" data-sid="{{ $log->patient?->identity?->school_id ?? (!str_starts_with((string) $log->identity_number, 'PAT') ? $log->identity_number : '') }}" data-fn="{{ $log->patient?->first_name ?? $log->first_name }}" data-mn="{{ $log->patient?->middle_name ?? $log->middle_name }}" data-ln="{{ $log->patient?->last_name ?? $log->last_name }}" data-dob="{{ ($log->patient?->date_of_birth ?? $log->date_of_birth)?->toDateString() }}" data-gender="{{ $log->patient?->gender ?? $log->gender }}" data-cs="{{ is_array($log->patient?->health_examination_card) ? ($log->patient->health_examination_card['civil_status'] ?? '') : '' }}" data-sc="{{ is_array($log->patient?->health_examination_card) ? ($log->patient->health_examination_card['strand_course'] ?? ($log->patient?->identity?->strand_or_course ?? '')) : ($log->patient?->identity?->strand_or_course ?? '') }}" data-phone="{{ $log->patient?->phone ?? $log->phone }}" data-email="{{ $log->patient?->email ?? $log->email }}" data-addr="{{ $log->patient?->address ?? $log->address }}" data-ecn="{{ $log->patient?->emergency_contact_name ?? $log->emergency_contact_name }}" data-ecr="{{ $log->patient?->emergency_contact_relationship ?? $log->emergency_contact_relationship }}" data-ecp="{{ $log->patient?->emergency_contact_phone ?? $log->emergency_contact_number }}" data-qr="{{ in_array('QR_STUDENT_FILL_OPEN', is_array($log->symptom_concern) ? $log->symptom_concern : [], true) ? '1' : '0' }}" class="small-outline-button" style="background:#fef2f2;color:#b91c1c;border-color:#fca5a5;font-weight:700;">Edit</button>@endif
<form method="POST" action="{{ route('workspace.visitor-log.time-out', $log) }}" style="margin: 0;">
                                            @csrf
                                            <button type="submit" class="small-outline-button" style="background-color: #1c3559; color: #ffffff; border-color: #1c3559; font-weight: 700;">Time Out</button>
                                        </form>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div x-show="tab === 'history'" x-cloak>
        <div style="background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 0.85rem; padding: 0.8rem 1rem; margin-bottom: 0.9rem; display: flex; flex-direction: column; gap: 0.6rem;">
            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.6rem;">
                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem;">
                    <label for="history-date-picker" style="font-size: 0.76rem; font-weight: 700; color: #192f52;">Select Date (up to 5):</label>
                    <input id="history-date-picker" type="date" x-model="datePickerInput" style="border: 1px solid #cbd5e1; border-radius: 0.5rem; padding: 0.35rem 0.65rem; font-size: 0.78rem; color: #172b4d; background: #ffffff;">
                    <button type="button" @click="addDate()" :disabled="selectedDates.length >= 5" style="font-size: 0.72rem; font-weight: 700; color: #192f52; background: #eaf0f8; border: 1px solid #93c5fd; border-radius: 0.45rem; padding: 0.34rem 0.65rem; cursor: pointer;">+ Add Date</button>
                    <button type="button" @click="resetToday()" style="font-size: 0.72rem; font-weight: 700; color: #192f52; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 0.45rem; padding: 0.34rem 0.65rem; cursor: pointer;">Today Only</button>
                </div>
                <a :href="'{{ route('workspace.visitor-log.export') }}?dates=' + selectedDates.join(',')" style="font-size: 0.74rem; font-weight: 700; color: #166534; background: #dcfce7; border: 1px solid #86efac; border-radius: 0.45rem; padding: 0.35rem 0.75rem; text-decoration: none;">
                    ⬇ Download Selected CSV (<span x-text="selectedDates.length"></span>)
                </a>
            </div>

            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.4rem;">
                <span style="font-size: 0.7rem; font-weight: 600; color: #64748b;">Showing (<span x-text="selectedDates.length"></span>/5):</span>
                <template x-for="d in selectedDates" :key="d">
                    <span style="display: inline-flex; align-items: center; gap: 0.35rem; background: #192f52; color: #ffffff; font-size: 0.71rem; font-weight: 700; padding: 0.22rem 0.55rem; border-radius: 9999px;">
                        <span x-text="d"></span>
                        <button type="button" x-show="selectedDates.length > 1" @click="removeDate(d)" style="background: transparent; border: 0; color: #fde68a; font-weight: 800; cursor: pointer; padding: 0;">✕</button>
                    </span>
                </template>
            </div>
        </div>

        <div style="display: flex; flex-direction: column; gap: 1rem; margin-top: 0.25rem;">
            <template x-for="selDate in selectedDates" :key="selDate">
                <div style="border: 1px solid #cbd5e1; border-radius: 0.85rem; overflow: hidden; background: #ffffff;">
                    <div style="background: #f0f9ff; padding: 0.65rem 1rem; border-bottom: 1px solid #bae6fd; display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                        <strong style="font-size: 0.82rem; color: #192f52;" x-text="new Date(selDate + 'T00:00:00').toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })"></strong>
                        <a :href="'{{ route('workspace.visitor-log.export') }}?date=' + selDate" style="font-size: 0.72rem; font-weight: 700; color: #166534; background: #dcfce7; border: 1px solid #86efac; border-radius: 0.45rem; padding: 0.25rem 0.65rem; text-decoration: none;">⬇ Download CSV</a>
                    </div>

                    @foreach ($historyByDate as $dateKey => $dayLogs)
                        <div x-show="selDate === '{{ $dateKey }}'" style="overflow-x: auto;">
                            <table class="health-table" style="width: 100%; font-size: 0.78rem; margin: 0;">
                                <thead>
                                    <tr><th>PATIENT #</th><th>STUDENT</th><th>PURPOSE</th><th>TIME IN</th><th>TIME OUT</th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($dayLogs as $hLog)
                                        <tr>
                                            <td>@php $hPatNum = $hLog->patient?->patient_number ?: (str_starts_with((string) $hLog->identity_number, 'PAT') ? $hLog->identity_number : null); @endphp@if($hPatNum)<strong>{{ $hPatNum }}</strong>@else<span style="font-size: 0.72rem; font-weight: 600; color: #94a3b8;">Unassigned</span>@endif</td>
                                            <td><strong>{{ $hLog->patient?->full_name ?: $hLog->full_name }}</strong></td>
                                            <td>{{ $hLog->reason_for_visit ?: 'Clinic Visit' }}</td>
                                            <td style="color: #166534; font-weight: 600;">{{ ($hLog->time_in_at ?? $hLog->created_at) ? \App\Support\ClinicTime::formatSystemTimestamp($hLog->time_in_at ?? $hLog->created_at, 'h:i A') : '-' }}</td>
                                            <td style="color: #1e40af; font-weight: 600;">{{ $hLog->completed_at ? \App\Support\ClinicTime::formatSystemTimestamp($hLog->completed_at, 'h:i A') : '-' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endforeach

                    @php
                        $availableDatesJson = $historyByDate->keys()->values()->toJson();
                    @endphp
                    <div x-show="!({{ $availableDatesJson }}).includes(selDate)" style="padding: 1.15rem; text-align: center; font-size: 0.78rem; color: #64748b; background: #f8fafc;">
                        No completed visitor logs recorded for this date.
                    </div>
                </div>
            </template></div>
</section>

<div id="wcc-em-modal" style="display:none;position:fixed;inset:0;z-index:10050;background:rgba(15,23,42,0.55);align-items:center;justify-content:center;padding:1rem;">
  <div style="background:#fff;width:100%;max-width:740px;max-height:90vh;overflow-y:auto;border-radius:1rem;border:1.5px solid #cbd5e1;padding:1.2rem;">
    <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #e2e8f0;padding-bottom:0.7rem;margin-bottom:0.85rem;">
      <div>
        <span style="background:#fee2e2;color:#b91c1c;font-size:0.68rem;font-weight:800;padding:0.15rem 0.5rem;border-radius:9999px;">EMERGENCY WALK-IN</span>
        <h3 style="margin:0.25rem 0 0;font-size:0.96rem;font-weight:800;color:#192f52;">WCC Campus Dental and Medical Clinic — School Health Examination Card</h3>
      </div>
      <button type="button" onclick="document.getElementById('wcc-em-modal').style.display='none'" style="background:#f1f5f9;border:1px solid #cbd5e1;border-radius:0.5rem;width:1.85rem;height:1.85rem;font-weight:800;cursor:pointer;">✕</button>
    </div>
    <form id="wcc-em-form" method="POST" action="" style="display:flex;flex-direction:column;gap:0.8rem;">
      @csrf
      <input type="hidden" name="patient_id" id="em_pid">
      <input type="hidden" name="qr_student_fill_allowed" id="em_qr" value="1">
      <div style="background:#f8fafc;border:1px solid #cbd5e1;border-radius:0.7rem;padding:0.7rem;position:relative;">
        <label style="display:block;font-size:0.72rem;font-weight:800;color:#192f52;margin-bottom:0.25rem;">Search & Link Student (keeps Emergency status & number)</label>
        <input type="text" id="em_q" oninput="window.wccEmSearch(this.value)" placeholder="Type student name or Student ID..." style="width:100%;border:1px solid #94a3b8;border-radius:0.45rem;padding:0.42rem 0.65rem;font-size:0.79rem;">
        <div id="em_res" style="display:none;position:absolute;left:0.7rem;right:0.7rem;top:3.9rem;background:#fff;border:1.5px solid #38bdf8;border-radius:0.5rem;z-index:30;max-height:160px;overflow-y:auto;"></div>
        <p id="em_badge" style="margin:0.3rem 0 0;font-size:0.7rem;font-weight:700;color:#0369a1;"></p>
      </div>
      
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:0.6rem;">
        <div><label style="font-size:0.7rem;font-weight:700;color:#192f52;">Patient Number (Auto)</label><input name="patient_number" id="em_patnum" readonly style="width:100%;border:1px solid #cbd5e1;background:#f1f5f9;color:#192f52;font-weight:700;border-radius:0.45rem;padding:0.38rem 0.55rem;font-size:0.78rem;"></div>
        <div><label style="font-size:0.7rem;font-weight:700;">Student ID</label><input name="identity_number" id="em_sid" placeholder="e.g. {{ in_array(strtoupper((string) auth()->user()?->campus), ['AC', 'ANTIPOLO'], true) ? '20-AC00000' : '20-QC00000' }}" style="width:100%;border:1px solid #cbd5e1;border-radius:0.45rem;padding:0.38rem 0.55rem;font-size:0.78rem;"></div>
        <div><label style="font-size:0.7rem;font-weight:700;">Last Name</label><input name="last_name" id="em_ln" style="width:100%;border:1px solid #cbd5e1;border-radius:0.45rem;padding:0.38rem 0.55rem;font-size:0.78rem;"></div>
        <div><label style="font-size:0.7rem;font-weight:700;">First Name</label><input name="first_name" id="em_fn" style="width:100%;border:1px solid #cbd5e1;border-radius:0.45rem;padding:0.38rem 0.55rem;font-size:0.78rem;"></div>
        <div><label style="font-size:0.7rem;font-weight:700;">Middle Name</label><input name="middle_name" id="em_mn" style="width:100%;border:1px solid #cbd5e1;border-radius:0.45rem;padding:0.38rem 0.55rem;font-size:0.78rem;"></div>
        <div><label style="font-size:0.7rem;font-weight:700;">Date of Birth</label><input type="date" name="date_of_birth" id="em_dob" style="width:100%;border:1px solid #cbd5e1;border-radius:0.45rem;padding:0.38rem 0.55rem;font-size:0.78rem;"></div>
        <div><label style="font-size:0.7rem;font-weight:700;">Gender</label><select name="gender" id="em_gender" style="width:100%;border:1px solid #cbd5e1;border-radius:0.45rem;padding:0.38rem 0.55rem;font-size:0.78rem;"><option value="">Select</option><option value="Female">Female</option><option value="Male">Male</option></select></div>
        <div><label style="font-size:0.7rem;font-weight:700;">Civil Status</label><select name="civil_status" id="em_cs" style="width:100%;border:1px solid #cbd5e1;border-radius:0.45rem;padding:0.38rem 0.55rem;font-size:0.78rem;"><option value="">Select</option><option value="Single">Single</option><option value="Married">Married</option><option value="Widowed">Widowed</option></select></div>
        <div><label style="font-size:0.7rem;font-weight:700;">Strand / Course</label>@php
  $isAntipoloCampus = str_starts_with(strtoupper((string) (auth()->user()?->campus ?? 'QC')), 'A');
  $wccCourses = $isAntipoloCampus
    ? collect([
        "BS in Accountancy (BSA)",
        "BS in Business Administration – Major in Marketing Management (BSBA)",
        "BS in Criminology (BSCrim)",
        "BS in Entertainment and Multimedia Computing – Major in Game Development (BSEMC)",
        "BS in Hospitality Management – Specialized in Cruise Ship Management (BSHM)",
        "BS in Information Technology – Specialized in Cyber Security, Game Development, Digital Animation, Data Analytics, or Healthcare Information Systems (BSIT)",
        "BS in Nursing (BSN)",
        "BS in Real Estate Management (BSREM)",
        "BS in Tourism Management – Leading to Flight Attendant (BSTM)",
        "BA in Communication – Specialized in Multimedia Arts (BAComm)",
      ])
    : collect([
        "Bachelor of Science in Nursing (BSN)",
        "Bachelor of Science in Medical Technology / Medical Laboratory Science (BSMT / BSMLS)",
        "Bachelor of Science in Radiologic Technology (BSRT)",
        "Bachelor of Science in Physical Therapy (BSPT)",
        "Bachelor of Science in Pharmacy (BSP)",
        "Bachelor of Science in Nutrition and Dietetics (BSND)",
        "Bachelor of Science in Psychology (BS Psych)",
        "Bachelor of Science in Biology (BS Bio)",
        "Bachelor of Science in Tourism Management (BSTM)",
        "Bachelor of Science in Hospitality Management (BSHM)",
        "Bachelor of Science in Information Technology (BSIT)",
        "Bachelor of Science in Business Administration (BSBA)",
        "Bachelor of Science in Real Estate Management (BSREM)",
        "Bachelor of Public Administration (BPA)",
      ]);
@endphp
<select name="strand_course" id="em_sc" style="width:100%;border:1px solid #cbd5e1;border-radius:0.45rem;padding:0.38rem 0.55rem;font-size:0.78rem;background:#ffffff;"><option value="">Select Strand / Course</option>@foreach ($wccCourses as $courseOpt)<option value="{{ $courseOpt }}">{{ $courseOpt }}</option>@endforeach</select></div>
        <div><label style="font-size:0.7rem;font-weight:700;">Mobile Number</label><input name="phone" id="em_phone" style="width:100%;border:1px solid #cbd5e1;border-radius:0.45rem;padding:0.38rem 0.55rem;font-size:0.78rem;"></div>
        <div><label style="font-size:0.7rem;font-weight:700;">Email</label><input name="email" id="em_email" style="width:100%;border:1px solid #cbd5e1;border-radius:0.45rem;padding:0.38rem 0.55rem;font-size:0.78rem;"></div>
        <div style="grid-column:span 2;"><label style="font-size:0.7rem;font-weight:700;">Home Address</label><input name="address" id="em_addr" style="width:100%;border:1px solid #cbd5e1;border-radius:0.45rem;padding:0.38rem 0.55rem;font-size:0.78rem;"></div>
        <div><label style="font-size:0.7rem;font-weight:700;">Emergency Contact</label><input name="emergency_contact_name" id="em_ecn" style="width:100%;border:1px solid #cbd5e1;border-radius:0.45rem;padding:0.38rem 0.55rem;font-size:0.78rem;"></div>
        <div><label style="font-size:0.7rem;font-weight:700;">Relationship</label><input name="emergency_contact_relationship" id="em_ecr" style="width:100%;border:1px solid #cbd5e1;border-radius:0.45rem;padding:0.38rem 0.55rem;font-size:0.78rem;"></div>
        <div><label style="font-size:0.7rem;font-weight:700;">Contact Number</label><input name="emergency_contact_number" id="em_ecp" style="width:100%;border:1px solid #cbd5e1;border-radius:0.45rem;padding:0.38rem 0.55rem;font-size:0.78rem;"></div>
      </div>
      <div style="display:flex;justify-content:flex-end;gap:0.5rem;border-top:1px solid #e2e8f0;padding-top:0.7rem;">
        <button type="button" onclick="document.getElementById('wcc-em-modal').style.display='none'" style="background:#f1f5f9;border:1px solid #cbd5e1;border-radius:0.5rem;padding:0.42rem 0.85rem;font-size:0.77rem;font-weight:700;cursor:pointer;">Cancel</button>
        <button type="submit" style="background:#192f52;color:#fff;border:0;border-radius:0.5rem;padding:0.42rem 1.05rem;font-size:0.77rem;font-weight:700;cursor:pointer;">Save Emergency Record</button>
      </div>
    </form>
  </div>
</div>
<script>

window.wccOpenEmModal=function(btn){const d=btn.dataset;const autoEu='{{ \App\Models\Patient::generatePatientNumber(auth()->user()?->campus, true) }}';const cleanPat=(d.patnum && !/^PAT-[A-Z0-9]+$/i.test(d.patnum))?d.patnum:autoEu;const cleanSid=(d.sid && !/^PAT/i.test(d.sid))?d.sid:'';document.getElementById('wcc-em-form').action='/workspace/visitor-log/'+d.id+'/emergency-update';document.getElementById('em_pid').value=d.pid||'';if(document.getElementById('em_patnum'))document.getElementById('em_patnum').value=cleanPat;if(document.getElementById('em_sid'))document.getElementById('em_sid').value=cleanSid;document.getElementById('em_fn').value=d.fn||'';document.getElementById('em_mn').value=d.mn||'';document.getElementById('em_ln').value=d.ln||'';document.getElementById('em_dob').value=d.dob||'';document.getElementById('em_gender').value=d.gender||'';if(document.getElementById('em_cs'))document.getElementById('em_cs').value=d.cs||'';if(document.getElementById('em_sc')){const scEl=document.getElementById('em_sc');const scVal=d.sc||'';if(scVal && ![...scEl.options].some(o=>o.value===scVal)){const opt=new Option(scVal,scVal,true,true);scEl.add(opt);}scEl.value=scVal;}document.getElementById('em_phone').value=d.phone||'';document.getElementById('em_email').value=d.email||'';document.getElementById('em_addr').value=d.addr||'';document.getElementById('em_ecn').value=d.ecn||'';document.getElementById('em_ecr').value=d.ecr||'';document.getElementById('em_ecp').value=d.ecp||'';document.getElementById('em_qr').value='1';document.getElementById('em_badge').textContent=d.pid?'Linked to Student #'+d.pid+' (Emergency preserved)':'Unlinked Emergency Walk-In';document.getElementById('wcc-em-modal').style.display='flex';};
window.wccEmSearch=async function(q){const box=document.getElementById('em_res');if(!q||q.trim().length<1){box.style.display='none';return;}const r=await fetch('/workspace/visitor-log/student-search?q='+encodeURIComponent(q.trim()));const list=await r.json();box.innerHTML=list.length?'':'<div style="padding:0.5rem;font-size:0.75rem;color:#64748b;">No match</div>';list.forEach(s=>{const b=document.createElement('button');b.type='button';b.style.cssText='width:100%;text-align:left;padding:0.5rem 0.7rem;border:0;border-bottom:1px solid #f1f5f9;background:#fff;cursor:pointer;display:flex;justify-content:space-between;font-size:0.78rem;';b.innerHTML='<b>'+s.full_name+'</b><span>'+(s.student_id||'')+'</span>';b.onclick=()=>{document.getElementById('em_pid').value=s.patient_id||'';if(document.getElementById('em_sid'))document.getElementById('em_sid').value=s.student_id||'';document.getElementById('em_fn').value=s.first_name||'';document.getElementById('em_mn').value=s.middle_name||'';document.getElementById('em_ln').value=s.last_name||'';document.getElementById('em_dob').value=s.date_of_birth||'';document.getElementById('em_gender').value=s.gender||'';document.getElementById('em_cs').value=s.civil_status||'';document.getElementById('em_sc').value=s.strand_course||'';document.getElementById('em_phone').value=s.phone||'';document.getElementById('em_email').value=s.email||'';document.getElementById('em_addr').value=s.address||'';document.getElementById('em_ecn').value=s.emergency_contact_name||'';document.getElementById('em_ecr').value=s.emergency_contact_relationship||'';document.getElementById('em_ecp').value=s.emergency_contact_number||'';document.getElementById('em_badge').textContent='Linked: '+s.full_name+' ('+(s.student_id||'')+')';box.style.display='none';};box.appendChild(b);});box.style.display='block';};
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const params = new URLSearchParams(window.location.search);
    const hlId = params.get('highlightCounterLog');
    if (!hlId) return;
    const row = document.getElementById('counter-log-' + hlId);
    if (!row) return;
    row.scrollIntoView({ behavior: 'smooth', block: 'center' });
    row.style.backgroundColor = '#dbeafe';
    row.style.outline = '2.5px solid #2563eb';
    row.style.boxShadow = '0 0 0 6px rgba(37, 99, 235, 0.2)';
    row.style.transition = 'all 0.3s ease';
    setTimeout(() => {
        row.style.backgroundColor = '';
        row.style.outline = '';
        row.style.boxShadow = '';
    }, 6500);
});
</script>
