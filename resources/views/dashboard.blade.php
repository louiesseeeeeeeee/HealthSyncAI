<x-app-layout>
@php
    $hasClinicalWorkspace = auth()->user()->hasWorkspaceAccess() && (auth()->user()->isClinicStaff() || auth()->user()->isAdmin() || auth()->user()->isPhysician());
@endphp
<div @class(['healthsync-dashboard', 'no-sidebar' => ! $hasClinicalWorkspace])>
    @if ($hasClinicalWorkspace)
        @include('livewire.partials.clinical-navigation', ['active' => 'dashboard'])
    @endif

    <div @class([
        'main-content' => $hasClinicalWorkspace,
        'pending-content' => ! $hasClinicalWorkspace,
    ])>
        @if ($hasClinicalWorkspace)
            @include('livewire.partials.workspace-topbar', ['section' => auth()->user()->isAdmin() ? 'Administration / Clinic overview' : (auth()->user()->isPhysician() ? (auth()->user()->role === \App\Models\User::ROLE_DENTIST ? 'Dentist / Overview' : 'Physician / Overview') : 'Clinic / Overview')])
        @else
            <header class="pending-header">
                <a href="{{ route('login') }}" class="pending-brand"><x-wcc-logo image-class="h-8 w-auto" /> HealthSyncAI</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="small-outline-button destructive-action">Sign out</button>
                </form>
            </header>
        @endif

        <div style="padding-top:20px;" class="mx-auto max-w-7xl space-y-6">
            @if (session('status'))
                <div
                    x-data="{ show: true }"
                    x-init="setTimeout(() => show = false, 2000)"
                    x-show="show"
                    x-transition.opacity.duration.300ms
                    role="status"
                    style="position: fixed; top: 1.25rem; left: 50%; transform: translateX(-50%); z-index: 9999; background: #fefce8; color: #192f52; border: 0; border-radius: 9999px; padding: 0.72rem 1.35rem; font-size: 0.83rem; font-weight: 800; box-shadow: 0 12px 30px rgba(15, 23, 42, 0.18); max-width: calc(100vw - 2rem);"
                >
                    {{ session('status') }}
                </div>
            @endif

            @if (! auth()->user()->hasWorkspaceAccess())
                <section class="rounded-3xl border border-amber-200 bg-amber-50 p-6 sm:p-8">
                    <p class="text-sm font-semibold uppercase tracking-wide text-amber-800">Workspace access is {{ auth()->user()->approval_status }}</p>
                    <h2 class="mt-2 text-2xl font-semibold text-slate-900">
                        @if (auth()->user()->approval_status === \App\Models\User::APPROVAL_PENDING)
                            Your application is awaiting review
                        @elseif (auth()->user()->approval_status === \App\Models\User::APPROVAL_REJECTED)
                            Your application was not accepted
                        @elseif (! auth()->user()->is_active)
                            Your account is inactive
                        @else
                            Your application is awaiting review
                        @endif
                    </h2>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-700">You can sign in to check your application status, but workspace data remains unavailable until an administrator approves and activates your account.</p>
                </section>
            @elseif (auth()->user()->isClinicStaff())
                <section class="rounded-3xl border border-blue-100 bg-white p-6 shadow-sm sm:p-8">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p class="text-sm font-semibold text-blue-700">CLINIC WORKFLOW</p>
                            <h2 class="mt-2 text-2xl font-semibold text-slate-900">Good morning, {{ auth()->user()->first_name ?: auth()->user()->name }}</h2>
                            <p class="mt-2 text-sm text-slate-500">Patient and care-team tools for authorized clinic staff.</p>
                        </div>
                    </div>
                    <div class="mt-7 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        @foreach ($stats as $label => $value)
                            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-5">
                                <p class="text-sm text-slate-500">{{ $label }}</p>
                                <p class="mt-3 text-3xl font-semibold text-slate-900">{{ $value }}</p>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <a href="{{ route('check-ins.index') }}" class="rounded-xl border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700 hover:border-blue-300 hover:bg-blue-50">Review patient check-ins</a>
                        <a href="{{ route('appointments') }}" class="rounded-xl border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700 hover:border-blue-300 hover:bg-blue-50">Appointments and queue</a>
                        <a href="{{ route('patients') }}" class="rounded-xl border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700 hover:border-blue-300 hover:bg-blue-50">Patient records</a>
                        <a href="{{ route('prescriptions') }}" class="rounded-xl border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700 hover:border-blue-300 hover:bg-blue-50">Prescription records</a>
                    </div>
                </section>

                </section>

                <?php
                    $staffCampus = strtolower((string) (auth()->user()->campus ?: 'qc'));
                    try {
                        $staffClinicHours = \Illuminate\Support\Facades\Schema::hasTable('clinic_hours_settings')
                            ? \App\Models\ClinicHoursSetting::forCampus($staffCampus)
                            : null;
                    } catch (\Throwable $e) {
                        $staffClinicHours = null;
                    }
                    $fmtClinicTime = fn (?string $t) => $t
                        ? \Carbon\Carbon::createFromFormat('H:i', substr($t, 0, 5))->format('g:i A')
                        : '—';
                    $todayStr = \App\Support\ClinicTime::today()->toDateString();
                    $endWindowStr = \App\Support\ClinicTime::today()->addDays(13)->toDateString();
                    $upcomingDutySchedules = \App\Models\ProviderSchedule::query()
                        ->with('clinicProvider')
                        ->whereBetween('scheduled_date', [$todayStr, $endWindowStr])
                        ->orderBy('scheduled_date')
                        ->orderBy('start_time')
                        ->limit(12)
                        ->get();
                ?>

                <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                        <div>
                            <span class="inline-block rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold uppercase tracking-wide text-blue-700">
                                {{ strtoupper($staffCampus) }} Campus Schedule Notice
                            </span>
                            <h3 class="mt-1 text-lg font-semibold text-slate-900">
                                Clinic Working Hours &amp; Provider Duty Schedules
                            </h3>
                        </div>
                        <span class="text-xs font-semibold text-slate-500">
                            Synced with Admin Scheduler
                        </span>
                    </div>

                    <div style="margin-top: 1rem; display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 0.75rem;">
                        <div style="border: 1px solid #e2e8f0; background-color: #f8fafc; border-radius: 0.9rem; padding: 0.85rem 1rem;">
                            <p style="margin: 0; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b;">Monday – Friday</p>
                            <p style="margin: 0.3rem 0 0 0; font-size: 0.95rem; font-weight: 700; color: #0f172a;">
                                {{ $staffClinicHours?->weekday_open ? ($fmtClinicTime($staffClinicHours?->weekday_start) . ' – ' . $fmtClinicTime($staffClinicHours?->weekday_end)) : 'Closed' }}
                            </p>
                        </div>
                        <div style="border: 1px solid #e2e8f0; background-color: #f8fafc; border-radius: 0.9rem; padding: 0.85rem 1rem;">
                            <p style="margin: 0; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b;">Saturday</p>
                            <p style="margin: 0.3rem 0 0 0; font-size: 0.95rem; font-weight: 700; color: #0f172a;">
                                {{ $staffClinicHours?->saturday_open ? ($fmtClinicTime($staffClinicHours?->saturday_start) . ' – ' . $fmtClinicTime($staffClinicHours?->saturday_end)) : 'Closed' }}
                            </p>
                        </div>
                        <div style="border: 1px solid #fecaca; background-color: #fef2f2; border-radius: 0.9rem; padding: 0.85rem 1rem;">
                            <p style="margin: 0; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #b91c1c;">Sunday</p>
                            <p style="margin: 0.3rem 0 0 0; font-size: 0.95rem; font-weight: 700; color: #991b1b;">Closed</p>
                        </div>
                        <div style="border: 1px solid #e2e8f0; background-color: #f8fafc; border-radius: 0.9rem; padding: 0.85rem 1rem;">
                            <p style="margin: 0; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b;">Daily Lunch Break</p>
                            <p style="margin: 0.3rem 0 0 0; font-size: 0.95rem; font-weight: 700; color: #0f172a;">
                                {{ ($staffClinicHours?->lunch_start && $staffClinicHours?->lunch_end) ? ($fmtClinicTime($staffClinicHours?->lunch_start) . ' – ' . $fmtClinicTime($staffClinicHours?->lunch_end)) : 'Not set' }}
                            </p>
                        </div>
                    </div>

                    <div class="mt-5" x-data="{ showAllShifts: false }">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; margin-bottom: 0.75rem;">
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-600" style="margin: 0;">
                                Provider Duty Schedules (Today &amp; Next 14 Days)
                            </p>
                            @if ($upcomingDutySchedules->count() > 6)
                                <button
                                    type="button"
                                    @click="showAllShifts = !showAllShifts"
                                    style="font-size: 0.75rem; font-weight: 600; color: #1d4ed8; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 0.5rem; padding: 0.25rem 0.65rem; cursor: pointer;"
                                >
                                    <span x-text="showAllShifts ? 'Show fewer' : 'Show all ({{ $upcomingDutySchedules->count() }})'"></span>
                                </button>
                            @endif
                        </div>
                        @if ($upcomingDutySchedules->isEmpty())
                            <p class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-4 text-sm text-slate-500">
                                No provider duty schedules posted for the next 14 days.
                            </p>
                        @else
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 0.75rem;">
                                @foreach ($upcomingDutySchedules as $idx => $duty)
                                    @php
                                        $isTodayDuty = $duty->scheduled_date?->toDateString() === $todayStr;
                                        $provType = strtolower((string) ($duty->clinicProvider?->provider_type ?? ''));
                                        $roleTag = $provType === 'dentist' ? 'Dentist' : ($provType === 'nurse' ? 'Nurse' : 'Physician');
                                        $statusLabel = ucfirst((string) ($duty->availability_status ?: 'available'));
                                        $isAvailableStatus = strtolower($statusLabel) === 'available';
                                    @endphp
                                    <div
                                        x-show="showAllShifts || {{ $idx >= 6 ? 'false' : 'true' }}"
                                        style="border: 1px solid {{ $isTodayDuty ? '#93c5fd' : '#e2e8f0' }}; background-color: {{ $isTodayDuty ? '#eff6ff' : '#f8fafc' }}; border-radius: 0.9rem; padding: 0.85rem 1rem; display: flex; flex-direction: column; gap: 0.3rem;"
                                    >
                                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                                            <span style="font-size: 0.875rem; font-weight: 700; color: #0f172a;">
                                                {{ $duty->clinicProvider?->name ?? 'Assigned Provider' }}
                                            </span>
                                            <span style="font-size: 0.7rem; font-weight: 700; padding: 0.15rem 0.55rem; border-radius: 9999px; background-color: {{ $isAvailableStatus ? '#dcfce7' : '#fef3c7' }}; color: {{ $isAvailableStatus ? '#166534' : '#92400e' }};">
                                                {{ $statusLabel }}
                                            </span>
                                        </div>
                                        <p style="margin: 0; font-size: 0.78rem; font-weight: 500; color: #475569;">
                                            {{ $roleTag }} · {{ $isTodayDuty ? 'Today, ' : '' }}{{ $duty->scheduled_date?->format('D, M j, Y') }}
                                        </p>
                                        <p style="margin: 0; font-size: 0.8rem; font-weight: 700; color: #1e293b;">
                                            {{ $fmtClinicTime($duty->start_time) }} – {{ $fmtClinicTime($duty->end_time) }}
                                            @if ($duty->reason)
                                                <span style="font-weight: 400; color: #64748b;"> · {{ $duty->reason }}</span>
                                            @endif
                                        </p>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </section>

                @php
                    $hasHealthExamCol = \Illuminate\Support\Facades\Schema::hasColumn('patients', 'health_examination_card');
                    $allPatients = $hasHealthExamCol
                        ? \App\Models\Patient::query()->get(['id', 'health_examination_card'])
                        : \App\Models\Patient::query()->get(['id']);
                    $reqExamKeys = ['cbc', 'drug_test', 'urinalysis', 'physical_exam', 'chest_xray'];
                    $apeCompletedCount = $hasHealthExamCol
                        ? $allPatients->filter(function ($p) use ($reqExamKeys) {
                            $card = is_array($p->health_examination_card) ? $p->health_examination_card : [];
                            $chk = is_array($card['exam_checklist'] ?? null) ? $card['exam_checklist'] : [];
                            return collect($reqExamKeys)->every(fn ($k) => ($chk[$k]['status'] ?? 'incomplete') === 'completed');
                        })->count()
                        : 0;
                    $apePendingCount = max(0, $allPatients->count() - $apeCompletedCount);
                @endphp

                <section style="background: linear-gradient(135deg, #ffffff 0%, #eaf0f8 100%); border: 1px solid #cbd5e1; border-radius: 1.5rem; padding: 1.5rem 1.75rem; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.05);">
                    <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem;">
                        <div style="max-width: 640px;">
                            <span style="display: inline-block; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; padding: 0.22rem 0.65rem; border-radius: 9999px; background-color: #1c3559; color: #ffffff;">
                                Annual Physical Examination (APE)
                            </span>
                            <h3 style="margin: 0.55rem 0 0.25rem 0; font-size: 1.15rem; font-weight: 700; color: #172b4d;">
                                Annual Physical Examination Directory
                            </h3>
                            <p style="margin: 0; font-size: 0.82rem; color: #475569; line-height: 1.5;">
                                Click straight into the directory to log each student's CBC, Drug Test, Routine Urinalysis, Physical Examination, and Chest X-Ray checklist.
                            </p>
                        </div>

                        <a href="{{ route('patients') }}" class="primary-button" style="padding: 0.65rem 1.25rem; font-size: 0.82rem; white-space: nowrap;">
                            Open APE Student Directory →
                        </a>
                    </div>

                    <div style="margin-top: 1.15rem; display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.85rem;">
                        <div style="background: #ffffff; border: 1px solid #cbd5e1; border-radius: 0.85rem; padding: 0.85rem 1rem;">
                            <p style="margin: 0; font-size: 0.72rem; font-weight: 600; color: #64748b;">APE Completed (5/5 Exams)</p>
                            <p style="margin: 0.25rem 0 0 0; font-size: 1.4rem; font-weight: 700; color: #166534;">{{ $apeCompletedCount }} <span style="font-size: 0.78rem; font-weight: 500; color: #64748b;">students</span></p>
                        </div>

                        <div style="background: #ffffff; border: 1px solid #cbd5e1; border-radius: 0.85rem; padding: 0.85rem 1rem;">
                            <p style="margin: 0; font-size: 0.72rem; font-weight: 600; color: #64748b;">Not Yet Complete</p>
                            <p style="margin: 0.25rem 0 0 0; font-size: 1.4rem; font-weight: 700; color: #b45309;">{{ $apePendingCount }} <span style="font-size: 0.78rem; font-weight: 500; color: #64748b;">students</span></p>
                        </div>
                    </div>
                </section>

                @include('partials.student-visitor-log')

                <section id="queue-control-section" style="scroll-margin-top: 1.5rem;" class="grid grid-cols-1 gap-6 lg:grid-cols-[1.4fr_.8fr]">
                    <div class="min-w-0 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h2 class="text-lg font-semibold text-slate-900">Patient check-in review</h2>
                                <p class="mt-1 text-sm text-slate-500">Verify patient details before adding check-ins to the queue.</p>
                            </div>
                            <a href="{{ route('check-ins.index') }}" class="shrink-0 text-sm font-semibold text-[#315d96]">View all</a>
                        </div>
                        <div class="mt-4 divide-y divide-slate-100">
                            @forelse ($pendingCheckIns as $checkIn)
                                <a wire:key="dashboard-check-in-{{ $checkIn->id }}" href="{{ route('check-ins.index') }}" class="flex min-w-0 flex-wrap items-center justify-between gap-4 py-3">
                                    <span class="min-w-0">
                                        <span class="block break-words text-sm font-semibold text-slate-900">{{ $checkIn->full_name }}</span>
                                        <span class="block text-xs text-slate-500">{{ \App\Support\ClinicTime::formatSystemTimestamp($checkIn->created_at, 'h:i A') }} · QR check-in</span>
                                    </span>
                                    <span class="shrink-0 text-sm font-semibold text-[#315d96]">Review →</span>
                                </a>
                            @empty
                                <p class="py-5 text-sm text-slate-500">No check-ins are awaiting review.</p>
                            @endforelse
                        </div>
                    </div>
                                        @php($currentlyCalled = $todayQueue->where('status', 'in_consultation')->sortByDesc('consultation_started_at')->first())
                    @php($waitingInLine = $todayQueue->where('status', 'registered')->sortBy('queue_number')->values())
                    <aside class="rounded-2xl bg-[#192f52] p-6 text-white" style="display: flex; flex-direction: column; justify-content: space-between; gap: 1rem;" >
                        <div>
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;" >
                                <p class="text-xs font-semibold uppercase tracking-wide text-blue-200" style="margin: 0;" >Decision Support &amp; Queue Control</p>
                                <form method="POST" action="{{ route('dashboard.queue.call-next') }}" style="margin: 0;" >
                                    @csrf
                                    <button type="submit" style="background-color: #ffffff; color: #192f52; font-size: 0.75rem; font-weight: 700; padding: 0.45rem 0.85rem; border-radius: 0.55rem; border: 0; cursor: pointer;" >
                                        Call Next Patient →
                                    </button>
                                </form>
                            </div>

                            <div style="margin-top: 0.9rem; padding: 0.85rem 1rem; border-radius: 0.85rem; background-color: rgba(255,255,255,0.1); border: 1px solid rgba(255,255,255,0.18);" >
                                <p style="margin: 0; font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.05em; color: #bfdbfe; font-weight: 700;" >Currently Called Number</p>
                                @if ($currentlyCalled)
                                    <p style="margin: 0.25rem 0 0 0; font-size: 1.75rem; font-weight: 800; line-height: 1.1; color: #ffffff;" >
                                        #{{ str_pad((string) $currentlyCalled->queue_number, 3, '0', STR_PAD_LEFT) }}
                                    </p>
                                    <p style="margin: 0.2rem 0 0 0; font-size: 0.82rem; font-weight: 600; color: #e0f2fe;" >
                                        {{ $currentlyCalled->patient?->full_name ?: $currentlyCalled->full_name }}
                                    </p>
                                @else
                                    <p style="margin: 0.25rem 0 0 0; font-size: 1.15rem; font-weight: 700; color: #e2e8f0;" >None called yet</p>
                                    <p style="margin: 0.15rem 0 0 0; font-size: 0.74rem; color: #cbd5e1;" >Click "Call Next Patient" to call the next number in line.</p>
                                @endif
                            </div>

                            <div style="margin-top: 0.9rem;" >
                                <p style="margin: 0 0 0.45rem 0; font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #bfdbfe;" >
                                    Specific Patient Wait Estimates ({{ $waitingInLine->count() }} waiting)
                                </p>
                                @if ($waitingInLine->isEmpty())
                                    <p style="margin: 0; font-size: 0.76rem; color: #cbd5e1;" >No patients currently waiting in line.</p>
                                @else
                                    <div style="display: flex; flex-direction: column; gap: 0.4rem; max-height: 170px; overflow-y: auto;" >
                                        @foreach ($waitingInLine as $wItem)
                                            @php($wMins = $waitPredictions[$wItem->id]['wait_minutes'] ?? 0)
                                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; padding: 0.45rem 0.65rem; border-radius: 0.55rem; background-color: rgba(255,255,255,0.08); font-size: 0.76rem;" >
                                                <span style="font-weight: 600; color: #ffffff;" >
                                                    #{{ str_pad((string) $wItem->queue_number, 3, '0', STR_PAD_LEFT) }} · {{ $wItem->patient?->full_name ?: $wItem->full_name }}
                                                </span>
                                                <span style="font-weight: 700; color: #fde68a; white-space: nowrap;" >
                                                    ~{{ $wMins }} min wait
                                                </span>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>

                        <p class="border-t border-white/15 pt-3 text-xs leading-5 text-slate-300" style="margin: 0;" >
                            Queue-end total: <strong style="color: #ffffff;" >{{ $estimatedQueueWait }} min</strong> · {{ $waitingTimeModel['training_samples'] }} completed observations.
                        </p>
                    </aside>
                </section>
                <section class="min-w-0 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 id="live-queue-section" class="text-lg font-semibold text-slate-900">Live queue</h2>
                            <p class="mt-1 text-sm text-slate-500">Queue monitoring for today.</p>
                        </div>
                        <a href="{{ route('check-ins.index', ['statusFilter' => 'queue']) }}" class="shrink-0 text-sm font-semibold text-blue-700">Manage queue →</a>
                    </div>
                    <div class="mt-4 grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                        @forelse ($todayQueue as $queueEntry)
                            <article wire:key="dashboard-queue-{{ $queueEntry->id }}" class="min-w-0 rounded-2xl bg-slate-50 p-4">
                                <a href="{{ $queueEntry->patient_id ? route('patients', ['patient' => ($queueEntry->patient_id)?->id ?? $queueEntry->patient_id]) : route('check-ins.index') }}" class="block rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-600">
                                    <p class="text-xs font-semibold text-blue-700">Q-{{ str_pad((string) $queueEntry->queue_number, 3, '0', STR_PAD_LEFT) }}</p>
                                    <p class="mt-2 break-words text-sm font-semibold text-slate-900">{{ $queueEntry->patient?->full_name ?? $queueEntry->full_name }}</p>
                                    <p class="mt-1 text-xs text-slate-500">{{ str($queueEntry->status)->replace('_', ' ')->title() }}</p>
                                    @if ($queueEntry->status === 'registered' && isset($waitPredictions[$queueEntry->id]))
                                        <p class="mt-2 text-xs font-medium text-blue-700">~{{ $waitPredictions[$queueEntry->id]['wait_minutes'] }} min wait</p>
                                    @endif
                                    <span class="mt-3 block text-xs font-semibold text-blue-700">Open patient record →</span>
                                </a>
                                @if ($queueEntry->patient?->identity?->identity_type === 'student' && $queueEntry->patient?->identity->identity_verified_at)
                                    <a href="{{ route('student-clinic-records', $queueEntry->patient) }}" class="mt-3 inline-block text-xs font-semibold text-cyan-800 underline">Student clinic records →</a>
                                @endif
                                @if ($queueEntry->visit_type !== 'online_appointment' && in_array($queueEntry->status, ['registered', 'waiting', 'pending', 'queued', 'in_consultation'], true))
                            <form method="POST" action="{{ route('dashboard.queue.call-one', $queueEntry) }}" style="margin-top: 0.75rem;">
                                @csrf
                                <button type="submit" style="width: 100%; background-color: #192f52; color: #ffffff; font-size: 0.74rem; font-weight: 700; padding: 0.45rem 0.75rem; border-radius: 0.55rem; border: none; cursor: pointer;">
                                    {{ $queueEntry->status === 'in_consultation' ? 'Open in Time-In Log →' : 'Call Patient →' }}
                                </button>
                            </form>
                        @endif
                    </article>
                        @empty
                            <p class="py-4 text-sm text-slate-500">No patients are currently in the queue.</p>
                        @endforelse
                    </div>
                </section>
                @if ($recentReschedules->isNotEmpty())
                    <section class="min-w-0 rounded-3xl border border-amber-200 bg-white p-6 shadow-sm">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h2 class="text-lg font-semibold text-slate-900">Recent reschedules</h2>
                                <p class="mt-1 text-sm text-slate-500">Patient schedule changes for clinic staff to review.</p>
                            </div>
                            <a href="{{ route('appointments') }}" class="shrink-0 text-sm font-semibold text-blue-700">Manage appointments →</a>
                        </div>
                        <div class="mt-4 divide-y divide-slate-100">
                            @foreach ($recentReschedules as $history)
                                <article wire:key="dashboard-reschedule-{{ $history->id }}" class="flex min-w-0 flex-wrap items-start justify-between gap-3 py-3">
                                    <div class="min-w-0">
                                        <p class="break-words text-sm font-semibold text-slate-900">{{ $history->appointment->patient->full_name }}</p>
                                        <p class="mt-1 break-words text-sm text-slate-600">
                                            {{ $history->previous_scheduled_at->format('M j, Y · g:i A') }}
                                            <span aria-hidden="true">→</span>
                                            {{ $history->new_scheduled_at->format('M j, Y · g:i A') }}
                                        </p>
                                        <p class="mt-1 text-xs text-slate-500">
                                            {{ $history->initiated_by === 'patient' ? 'Patient self-service' : 'Clinic staff' }}
                                            · {{ \App\Support\ClinicTime::formatSystemTimestamp($history->created_at, 'M j, Y g:i A') }}
                                        </p>
                                    </div>
                                    <a href="{{ route('appointments', ['patient' => $history->appointment->patient_id]) }}" class="shrink-0 text-sm font-semibold text-blue-700">Open appointment</a>
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endif
            @elseif (auth()->user()->isAdmin())
                <section x-data="{ adminTab: 'summary' }" class="rounded-3xl border border-blue-100 bg-white p-6 shadow-sm sm:p-8">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p class="text-sm font-semibold text-blue-700">ADMINISTRATION</p>
                            <h2 class="mt-2 text-2xl font-semibold text-slate-900">Clinic overview</h2>
                            <p class="mt-2 text-sm text-slate-500">Review school identity totals, clinic capacity, and audited staff activity.</p>
                        </div>
                        <div style="display:flex;flex-wrap:wrap;gap:10px;" class="flex flex-wrap gap-2.5">
                            <a href="{{ route('admin.reports.utilization') }}" style="background-color:#0b2545;color:#ffffff;" class="inline-flex items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-semibold shadow-2xs transition hover:opacity-95">
                                <span>&darr; Utilization Report (CSV)</span>
                            </a>
                            <a href="{{ route('admin.reports.students') }}" style="background-color:#eff6ff;border:1px solid #bfdbfe;color:#1e3a8a;" class="inline-flex items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-semibold transition hover:bg-blue-100">
                                <span>&darr; Student Roster Report (CSV)</span>
                            </a>
                            @if (\Illuminate\Support\Facades\Route::has('activity.export'))
                                <a href="{{ route('activity.export', ['from' => \App\Support\ClinicTime::today()->subDays(30)->toDateString(), 'to' => \App\Support\ClinicTime::today()->toDateString()]) }}" style="background-color:#ffffff;border:1px solid #cbd5e1;color:#334155;" class="inline-flex items-center gap-1.5 rounded-lg px-4 py-2.5 text-sm font-semibold transition hover:bg-slate-50">
                                    <span>&darr; Audit Log (CSV)</span>
                                </a>
                            @endif
                            <a href="{{ route('activity') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Staff activity</a>
                        </div>
                    </div>
                    <p class="mt-6 text-sm text-slate-600">This overview shows aggregate clinic activity only. Patient records and queue details remain restricted to authorized clinic staff.</p>
                    <div class="mt-6">
                        @include('partials.admin-analytics-panel')
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            @foreach ($stats as $label => $value)
                                <div class="rounded-2xl border border-slate-200 bg-slate-50 p-5">
                                    <p class="text-sm text-slate-500">{{ $label }}</p>
                                    <p class="mt-3 text-3xl font-semibold text-slate-900">{{ $value }}</p>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div id="recent-activity-section" style="margin-top: 2rem; border-top: 1px solid #e2e8f0; padding-top: 1.5rem;">
<div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem;">
<div>
<p style="font-size: 0.72rem; font-weight: 700; letter-spacing: 0.05em; text-transform: uppercase; color: #1d4ed8;">AUDIT TRAIL</p>
<h3 style="margin-top: 0.2rem; font-size: 1.125rem; font-weight: 600; color: #0f172a;">Recent activity</h3>
<p style="margin-top: 0.15rem; font-size: 0.78rem; color: #64748b;">Latest 5 audited staff and admin actions across the campus workspace.</p>
</div>
<a href="{{ route('activity') }}" style="display: inline-flex; align-items: center; gap: 0.4rem; border-radius: 0.75rem; border: 1px solid #bfdbfe; background-color: #eff6ff; padding: 0.55rem 0.95rem; font-size: 0.78rem; font-weight: 600; color: #1d4ed8; text-decoration: none;">
Open full activity directory <span aria-hidden="true">&rarr;</span>
</a>
</div>

<div style="margin-top: 1rem; overflow: hidden; border-radius: 1rem; border: 1px solid #e2e8f0; background-color: #ffffff;">
@forelse ($recentActivity as $event)
<article wire:key="admin-recent-activity-{{ $event->id }}" style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding: 0.9rem 1.25rem; {{ !$loop->first ? 'border-top: 1px solid #f1f5f9;' : '' }}">
<div style="display: flex; min-width: 0; align-items: center; gap: 0.85rem;">
<div style="min-width: 0;">
<div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.45rem;">
<p style="font-size: 0.875rem; font-weight: 600; color: #0f172a;">{{ $event->user?->name ?? 'Unknown user' }}</p>
<span style="border-radius: 9999px; padding: 2px 9px; font-size: 0.7rem; font-weight: 600; background-color: {{ $event->role === \App\Models\User::ROLE_ADMIN ? '#eff6ff' : '#f1f5f9' }}; color: {{ $event->role === \App\Models\User::ROLE_ADMIN ? '#1d4ed8' : '#475569' }};">
{{ $event->role === \App\Models\User::ROLE_ADMIN ? 'Admin' : 'Clinic Staff' }}
</span>
<span style="border-radius: 9999px; padding: 2px 9px; font-size: 0.7rem; font-weight: 600; background-color: {{ strtolower((string) $event->action_type) === 'sidebar' ? '#eef2ff' : '#f8fafc' }}; color: {{ strtolower((string) $event->action_type) === 'sidebar' ? '#4338ca' : '#475569' }}; border: 1px solid #e2e8f0;">
{{ ucfirst($event->action_type) }}
</span>
</div>
<div style="margin-top: 0.3rem; display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem; font-size: 0.78rem; color: #475569;">
<span style="font-weight: 500; color: #1e293b;">{{ $event->element_label }}</span>
<span style="border-radius: 0.375rem; background-color: #f1f5f9; padding: 1px 7px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 0.72rem; color: #64748b;">{{ $event->page_url }}</span>
</div>
</div>
</div>
<div style="flex-shrink: 0; text-align: right;">
<time style="font-size: 0.75rem; font-weight: 500; color: #64748b;">{{ \App\Support\ClinicTime::formatSystemTimestamp($event->created_at, 'M j, Y · g:i A') }}</time>
</div>
</article>
@empty
<div style="padding: 2rem 1.25rem; text-align: center;">
<p style="font-size: 0.875rem; font-weight: 500; color: #334155;">No recent activity recorded</p>
<p style="margin-top: 0.25rem; font-size: 0.75rem; color: #64748b;">Audited click and navigation events for this campus will appear here.</p>
</div>
@endforelse
</div>
</div>
</section>
            @elseif (auth()->user()->isPhysician())
                @include('livewire.partials.physician-dashboard-overview')
            @endif

            @if ($notifications->isNotEmpty())
                <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="text-lg font-semibold text-slate-900">Messages &amp; alerts</h2>
                    <div class="mt-4 space-y-3">
                        @foreach ($notifications as $notification)
                            <article wire:key="notification-{{ $notification->id }}" class="rounded-xl bg-slate-50 p-4">
                                <p class="text-sm font-semibold text-slate-900">{{ $notification->data['title'] ?? 'Application '.($notification->data['decision'] ?? 'update') }}</p>
                                <p class="mt-1 text-sm leading-6 text-slate-600">{{ $notification->data['message'] ?? '' }}</p>
                                <p class="mt-2 text-xs text-slate-400">{{ $notification->created_at->diffForHumans() }}</p>
                                @if (($notification->data['type'] ?? null) === 'appointment_duplicate' && auth()->user()->isClinicStaff())
                                    <a class="mt-3 inline-block text-sm font-semibold text-blue-700" href="{{ route('appointments') }}">Review appointments →</a>
                                @elseif (($notification->data['type'] ?? null) === 'appointment_rescheduled' && auth()->user()->isClinicStaff())
                                    <a class="mt-3 inline-block text-sm font-semibold text-blue-700" href="{{ route('appointments', ['patient' => $notification->data['patient_id']]) }}">Review rescheduled appointment →</a>
                                @endif
                            </article>
                        @endforeach
                    </div>
                </section>
                @endif
            
        </div>
    </div>
</div>
    <div style="height: 4.5rem;" aria-hidden="true"></div>
    <div style="height: 4.5rem;" aria-hidden="true"></div>
</x-app-layout>
