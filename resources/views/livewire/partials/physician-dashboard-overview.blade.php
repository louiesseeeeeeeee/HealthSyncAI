@php
    $physUser = auth()->user();
    $physCampus = strtoupper(trim((string) ($physUser->campus ?: 'QC')));
    $todayDateStr = \App\Support\ClinicTime::today()->toDateString();
    $windowEndStr = \App\Support\ClinicTime::today()->addDays(14)->toDateString();
    $fmtShift = fn (?string $t) => $t ? \Carbon\Carbon::createFromFormat('H:i', substr($t, 0, 5))->format('g:i A') : '--';

    $mySchedules = \App\Models\ProviderSchedule::query()
        ->with('clinicProvider')
        ->whereHas('clinicProvider', fn ($q) => $q->where('user_id', $physUser->id))
        ->whereBetween('scheduled_date', [$todayDateStr, $windowEndStr])
        ->orderBy('scheduled_date')
        ->orderBy('start_time')
        ->get();

    $activeAssignedCount = \App\Models\Appointment::query()
        ->where('physician_user_id', $physUser->id)
        ->whereNotIn('status', ['cancelled', 'completed'])
        ->count();

    $weekStart = \App\Support\ClinicTime::today()->copy()->startOfWeek()->startOfDay();
    $weekEnd = \App\Support\ClinicTime::today()->copy()->endOfWeek()->endOfDay();
    $weekRangeLabel = $weekStart->format('M d') . ' – ' . $weekEnd->format('M d, Y');

    $weeklyQuery = \App\Models\Appointment::query()
        ->where('physician_user_id', $physUser->id)
        ->where('status', '!=', 'cancelled')
        ->whereBetween('scheduled_at', [$weekStart, $weekEnd]);

    $weeklyAssignedCount = (clone $weeklyQuery)->count();
    $weeklyCateredCount = (clone $weeklyQuery)->where('status', 'completed')->count();
    $weeklyRemainingCount = max(0, $weeklyAssignedCount - $weeklyCateredCount);
    $completionRate = $weeklyAssignedCount > 0 ? (int) round(($weeklyCateredCount / $weeklyAssignedCount) * 100) : 0;

    $topVisitTypes = (clone $weeklyQuery)
        ->selectRaw('appointment_type, COUNT(*) as total')
        ->groupBy('appointment_type')
        ->orderByDesc('total')
        ->limit(3)
        ->pluck('total', 'appointment_type')
        ->all();

    $typesSummary = collect($topVisitTypes)->map(fn ($c, $t) => "{$t} ({$c})")->implode(', ');
    $aiWorkloadText = $weeklyAssignedCount === 0
        ? "No student consultations assigned yet for {$weekRangeLabel}. Your clinical queue is currently clear."
        : "For {$weekRangeLabel}, you have {$weeklyAssignedCount} assigned " . \Illuminate\Support\Str::plural('student', $weeklyAssignedCount)
            . " ({$weeklyCateredCount} catered/completed, {$weeklyRemainingCount} remaining · {$completionRate}% completion rate)."
            . ($typesSummary !== '' ? " Primary case mix: {$typesSummary}." : '');
@endphp
<section style="background:linear-gradient(135deg,#ffffff 0%,#f0f5ff 100%);border:1px solid #dbe4f0;border-top:3px solid #0b2545;" class="rounded-3xl p-6 shadow-sm sm:p-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <span style="background-color:#eff6ff;color:#1e3a8a;" class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold uppercase tracking-wider">
                <span style="background-color:#f59e0b;" class="h-2 w-2 rounded-full"></span>
                {{ $physCampus }} Campus &bull; {{ $physUser->role === \App\Models\User::ROLE_DENTIST ? 'Dentist Workspace' : 'Physician Workspace' }}
            </span>
            <h2 style="color:#0b2545;" class="mt-2 text-2xl font-bold tracking-tight">Good morning, {{ $physUser->first_name ?: $physUser->name }}</h2>
            <p class="mt-1 text-sm text-slate-600">View your AI clinical workload summary, Admin-assigned duty schedule, and student health records.</p>
        </div>

        <div style="display:flex;flex-wrap:wrap;gap:12px;" class="flex flex-wrap gap-2.5">
            <a href="{{ route('physician.consultations') }}" style="background-color:#0b2545;color:#ffffff;" class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold shadow-sm transition hover:opacity-95">
                <span>Assigned consultations ({{ $activeAssignedCount }})</span>
                <span style="color:#fbbf24;">&rarr;</span>
            </a>
            <a href="{{ route('patients') }}" style="background-color:#ffffff;border:1px solid #cbd5e1;color:#0b2545;" class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold shadow-2xs transition hover:bg-slate-50">
                <span>Patient records</span>
            </a>
        </div>
    </div>

    <div style="margin-top:24px;background: linear-gradient(135deg, #eff6ff 0%, #ffffff 60%);" class="mt-6 overflow-hidden rounded-2xl border border-blue-200 bg-white shadow-xs">
        <div class="p-4 sm:p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2.5">
                    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-white shadow-xs" style="background-color: #1d4ed8;">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z" />
                        </svg>
                    </span>
                    <div>
                        <p class="text-sm font-semibold text-slate-900">AI Clinical Workload Summary</p>
                        <p class="text-xs text-slate-500">Automated synthesis of weekly assigned students &amp; catered consultations ({{ $weekRangeLabel }})</p>
                    </div>
                </div>
                <span class="inline-flex items-center gap-1.5 rounded-full border border-blue-200 bg-white px-3 py-1 text-xs font-semibold text-blue-700">
                    <span class="h-1.5 w-1.5 rounded-full" style="background-color: #10b981;"></span>
                    Gemini AI &middot; Live Telemetry
                </span>
            </div>

            <p class="mt-3.5 text-sm leading-relaxed text-slate-700">{{ $aiWorkloadText }}</p>

            <div style="margin-top:16px;padding-top:14px;gap:12px;" class="mt-4 grid grid-cols-1 gap-2.5 border-t border-blue-100 pt-3.5 sm:grid-cols-3">
                <div class="flex items-center justify-between rounded-xl border border-slate-200/80 bg-white/90 px-3 py-2">
                    <span class="inline-flex items-center gap-2 text-xs font-medium text-slate-600">
                        <span class="h-2 w-2 rounded-full" style="background-color: #1d4ed8;"></span>
                        Assigned This Week
                    </span>
                    <span class="text-xs font-semibold text-slate-900">{{ $weeklyAssignedCount }} {{ \Illuminate\Support\Str::plural('student', $weeklyAssignedCount) }}</span>
                </div>
                <div class="flex items-center justify-between rounded-xl border border-slate-200/80 bg-white/90 px-3 py-2">
                    <span class="inline-flex items-center gap-2 text-xs font-medium text-slate-600">
                        <span class="h-2 w-2 rounded-full" style="background-color: #10b981;"></span>
                        Catered / Completed
                    </span>
                    <span class="text-xs font-semibold text-emerald-700">{{ $weeklyCateredCount }} catered ({{ $completionRate }}%)</span>
                </div>
                <div class="flex items-center justify-between rounded-xl border border-slate-200/80 bg-white/90 px-3 py-2">
                    <span class="inline-flex items-center gap-2 text-xs font-medium text-slate-600">
                        <span class="h-2 w-2 rounded-full" style="background-color: #f59e0b;"></span>
                        Pending in Queue
                    </span>
                    <span class="text-xs font-semibold text-blue-700">{{ $weeklyRemainingCount }} remaining</span>
                </div>
            </div>
        </div>
    </div>

    <div style="margin-top:1.75rem;border-top:1px solid #dbe4f0;padding-top:1.5rem;">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <p style="color:#1e3a8a;" class="text-xs font-bold uppercase tracking-wider">Synced with Admin Provider Scheduler</p>
                <h3 style="color:#0b2545;" class="mt-0.5 text-lg font-bold">My Duty Schedule (Today &amp; Next 14 Days)</h3>
            </div>
            <span style="background-color:#ffffff;border:1px solid #dbe4f0;color:#0b2545;" class="rounded-lg px-3 py-1 text-xs font-semibold">
                {{ $mySchedules->count() }} {{ \Illuminate\Support\Str::plural('shift', $mySchedules->count()) }} scheduled
            </span>
        </div>

        @if ($mySchedules->isEmpty())
            <div style="margin-top:1rem;background-color:#ffffff;border:1px dashed #cbd5e1;" class="rounded-2xl p-6 text-center">
                <p style="color:#0b2545;" class="text-sm font-bold">No duty shifts assigned yet</p>
                <p class="mt-1 text-xs text-slate-500">Schedules set by your Campus Administrator in Provider Schedules will appear here automatically.</p>
            </div>
        @else
            <div style="margin-top:1rem;display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:16px;">
                @foreach ($mySchedules as $shift)
                    @php
                        $isTodayShift = $shift->scheduled_date?->toDateString() === $todayDateStr;
                        $isAvail = strtolower((string) $shift->availability_status) === 'available';
                    @endphp
                    <div style="background-color:{{ $isTodayShift ? '#eff6ff' : '#ffffff' }};border:1px solid {{ $isTodayShift ? '#93c5fd' : '#e2e8f0' }};border-left:4px solid {{ $isTodayShift ? '#0b2545' : '#94a3b8' }};" class="rounded-xl p-4 shadow-2xs">
                        <div class="flex items-center justify-between gap-2">
                            <span style="color:#0b2545;" class="text-xs font-bold uppercase tracking-wide">
                                {{ $isTodayShift ? 'Today · ' : '' }}{{ $shift->scheduled_date?->format('D, M d, Y') }}
                            </span>
                            <span style="background-color:{{ $isAvail ? '#dcfce7' : '#fef3c7' }};color:{{ $isAvail ? '#166534' : '#92400e' }};" class="rounded-full px-2.5 py-0.5 text-[11px] font-bold">
                                {{ ucfirst((string) ($shift->availability_status ?: 'Available')) }}
                            </span>
                        </div>
                        <p style="color:#0b2545;" class="mt-2 text-base font-extrabold">
                            {{ $fmtShift($shift->start_time) }} &ndash; {{ $fmtShift($shift->end_time) }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $shift->clinicProvider?->name ?? $physUser->name }}
                            @if ($shift->reason)
                                &bull; <span class="font-medium text-slate-700">{{ $shift->reason }}</span>
                            @endif
                        </p>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</section>
