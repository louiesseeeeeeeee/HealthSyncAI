@php
    $adminCampus = strtolower((string) (auth()->user()?->campus ?: 'qc'));
    $today = \App\Support\ClinicTime::today();

    $hasCheckedInCol = \Illuminate\Support\Facades\Schema::hasColumn('checkins', 'time_in_at');
    $hasCheckedOutCol = \Illuminate\Support\Facades\Schema::hasColumn('checkins', 'completed_at');

    $past7Days = collect(range(-6, 0))->map(function ($offset) use ($today) {
        $day = $today->copy()->addDays($offset);
        $dStr = $day->toDateString();
        $appts = \App\Models\Appointment::query()->whereDate('scheduled_at', $dStr)->count();
        $checkins = \App\Models\Checkin::query()->whereDate('created_at', $dStr)->count();

        return [
            'label' => $day->format('M j'),
            'is_future' => false,
            'appts' => $appts,
            'checkins' => $checkins,
            'projected' => 0,
            'value' => $appts + $checkins,
        ];
    });

    $past7Total = $past7Days->sum('value');
    $past7Appts = $past7Days->sum('appts');
    $past7Checkins = $past7Days->sum('checkins');
    $dailyAvg = round($past7Total / 7, 1);
    $baselinePerDay = max(1, (int) round($dailyAvg));

    $timedInCount = $hasCheckedInCol
        ? \App\Models\Checkin::query()->whereDate('created_at', '>=', $today->copy()->subDays(6)->toDateString())->whereNotNull('time_in_at')->count()
        : $past7Checkins;
    $timedOutCount = $hasCheckedOutCol
        ? \App\Models\Checkin::query()->whereDate('created_at', '>=', $today->copy()->subDays(6)->toDateString())->whereNotNull('completed_at')->count()
        : 0;

    $next5Days = collect(range(1, 5))->map(function ($offset) use ($today, $baselinePerDay) {
        $day = $today->copy()->addDays($offset);
        $dStr = $day->toDateString();
        $scheduledAppts = \App\Models\Appointment::query()->whereDate('scheduled_at', $dStr)->count();
        $projected = max($scheduledAppts, $baselinePerDay);

        return [
            'label' => $day->format('M j'),
            'is_future' => true,
            'appts' => 0,
            'checkins' => 0,
            'projected' => $projected,
            'value' => $projected,
        ];
    });

    $days12 = $past7Days->concat($next5Days);
    $maxVal = max(1, (int) $days12->max('value'));
    $next5Projected = $next5Days->sum('projected');

    $totalSupplies = \App\Models\MedicalSupply::query()->where('is_active', true)->count();
    $lowStockSupplies = \App\Models\MedicalSupply::query()->where('is_active', true)->whereColumn('quantity_on_hand', '<=', 'reorder_level')->count();
    $todayDutyCount = \App\Models\ProviderSchedule::query()
        ->whereDate('scheduled_date', $today->toDateString())
        ->where('availability_status', 'available')
        ->count();
    // Half-Year (Last 6 Months) Student Clinic Records & Monthly Average
    $months6 = collect(range(5, 0))->map(function ($offset) use ($today) {
        $mStart = $today->copy()->startOfMonth()->subMonths($offset);
        $mEnd = $mStart->copy()->endOfMonth();
        $count = \App\Models\Patient::query()
            ->whereBetween('created_at', [$mStart->startOfDay(), $mEnd->endOfDay()])
            ->count();

        return [
            'label' => $mStart->format('M Y'),
            'short' => $mStart->format('M'),
            'count' => $count,
        ];
    });
    $halfYearTotal = $months6->sum('count');
    $halfYearMonthlyAvg = round($halfYearTotal / 6, 1);
    $maxMonthCount = max(1, (int) $months6->max('count'));

    // Dynamic Gemini AI Operational Summary (auto-regenerates whenever any metric changes)
    $analyticsSnapshot = [
        'campus' => strtoupper($adminCampus),
        'date' => $today->toDateString(),
        'past_7_days' => [
            'total_visits' => $past7Total,
            'appointments' => $past7Appts,
            'check_ins' => $past7Checkins,
            'daily_average' => $dailyAvg,
            'daily_breakdown' => $past7Days->map(fn ($d) => ['date' => $d['label'], 'appts' => $d['appts'], 'checkins' => $d['checkins']])->values()->all(),
        ],
        'next_5_days_forecast' => [
            'projected_total' => $next5Projected,
            'daily_forecast' => $next5Days->map(fn ($d) => ['date' => $d['label'], 'projected' => $d['projected']])->values()->all(),
        ],
        'half_year_student_records' => [
            'six_month_total' => $halfYearTotal,
            'monthly_average' => $halfYearMonthlyAvg,
            'monthly_breakdown' => $months6->map(fn ($m) => ['month' => $m['label'], 'records' => $m['count']])->values()->all(),
        ],
        'readiness' => [
            'providers_on_duty_today' => $todayDutyCount,
            'total_active_supplies' => $totalSupplies,
            'low_stock_supplies' => $lowStockSupplies,
        ],
    ];

    $snapshotHash = md5(json_encode($analyticsSnapshot));
    $cacheKey = "admin_ai_summary_{$adminCampus}_{$snapshotHash}";

    $aiGeneratedSummary = \Illuminate\Support\Facades\Cache::remember($cacheKey, now()->addHours(6), function () use ($analyticsSnapshot) {
        try {
            $system = 'You are an expert school clinic operations analyst for HealthSyncAI. Write a concise, insightful 2-to-3 sentence executive operational summary in plain text (no markdown bullets, no asterisks, no headings) interpreting the provided JSON clinic metrics. Highlight traffic trends, upcoming 5-day demand vs. staffing coverage, 6-month student record intake pace, and any supply reorder risks.';
            $prompt = 'Analyze these live campus clinic analytics and generate an adaptive operational summary: ' . json_encode($analyticsSnapshot);
            $reply = trim(app(\App\Services\GeminiService::class)->ask($prompt, $system));
            return $reply !== '' ? $reply : null;
        } catch (\Throwable $e) {
            return null;
        }
    });

    if (blank($aiGeneratedSummary)) {
        \Illuminate\Support\Facades\Cache::forget($cacheKey);
        $aiGeneratedSummary = "Over the past 7 days, the clinic recorded {$past7Total} total visits ({$past7Appts} appointments and {$past7Checkins} check-ins, averaging {$dailyAvg}/day), alongside {$halfYearTotal} student records over the past 6 months ({$halfYearMonthlyAvg}/mo avg). Expect {$next5Projected} projected visits over the next 5 days with {$todayDutyCount} provider(s) on duty today and {$lowStockSupplies} low-stock supply item(s) needing review.";
    }
@endphp

<div class="mb-6 rounded-2xl border border-slate-200 bg-slate-50 p-5 sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">PREDICTIVE ANALYTICS SUMMARY</p>
            <h3 class="mt-1 text-lg font-semibold text-slate-900">12-Day Clinic Utilization &amp; Demand Forecast</h3>
        </div>
        <span class="rounded-full border border-blue-200 bg-white px-3 py-1 text-xs font-semibold text-blue-700">
            {{ strtoupper($adminCampus) }} Campus
        </span>
    </div>

    {{-- Polished AI Summary Callout Banner --}}
    <div class="mt-4 overflow-hidden rounded-2xl border border-blue-200 bg-white shadow-xs" style="background: linear-gradient(135deg, #eff6ff 0%, #ffffff 60%);">
        <div class="p-4 sm:p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2.5">
                    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-white shadow-xs" style="background-color: #1d4ed8;">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z" />
                        </svg>
                    </span>
                    <div>
                        <p class="text-sm font-semibold text-slate-900">AI Operational Summary</p>
                        <p class="text-xs text-slate-500">Automated synthesis of 7-day utilization, 5-day forecast &amp; readiness</p>
                    </div>
                </div>
                <span class="inline-flex items-center gap-1.5 rounded-full border border-blue-200 bg-white px-3 py-1 text-xs font-semibold text-blue-700">
                    <span class="h-1.5 w-1.5 rounded-full" style="background-color: #10b981;"></span>
                    Gemini AI · Live Telemetry
                </span>
            </div>

            <p class="mt-3.5 text-sm leading-relaxed text-slate-700">{{ $aiGeneratedSummary }}</p>

            <div class="mt-4 grid grid-cols-1 gap-2.5 border-t border-blue-100 pt-3.5 sm:grid-cols-3">
                <div class="flex items-center justify-between rounded-xl border border-slate-200/80 bg-white/90 px-3 py-2">
                    <span class="inline-flex items-center gap-2 text-xs font-medium text-slate-600">
                        <span class="h-2 w-2 rounded-full" style="background-color: #1d4ed8;"></span>7d Actual Mix
                    </span>
                    <span class="text-xs font-semibold text-slate-900">{{ $past7Appts }} appts · {{ $past7Checkins }} check-ins</span>
                </div>
                <div class="flex items-center justify-between rounded-xl border border-slate-200/80 bg-white/90 px-3 py-2">
                    <span class="inline-flex items-center gap-2 text-xs font-medium text-slate-600">
                        <span class="h-2 w-2 rounded-full" style="background-color: #f59e0b;"></span>5d Outlook
                    </span>
                    <span class="text-xs font-semibold text-blue-700">{{ $next5Projected }} projected ({{ $dailyAvg }}/day)</span>
                </div>
                <div class="flex items-center justify-between rounded-xl border border-slate-200/80 bg-white/90 px-3 py-2">
                    <span class="inline-flex items-center gap-2 text-xs font-medium text-slate-600">
                        <span class="h-2 w-2 rounded-full" style="background-color: {{ $lowStockSupplies > 0 ? '#f59e0b' : '#10b981' }};"></span>Readiness
                    </span>
                    <span class="text-xs font-semibold text-slate-900">{{ $todayDutyCount }} on duty · {{ $lowStockSupplies }} low stock</span>
                </div>
            </div>
        </div>
    </div>

    {{-- 3 White Forecast Metric Cards --}}
    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <p class="text-xs font-medium text-slate-500">Past 7-Day Visits</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ $past7Total }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $past7Appts }} appts · {{ $past7Checkins }} check-ins ({{ $dailyAvg }}/day)</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <p class="text-xs font-medium text-slate-500">5-Day Projected Demand</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ $next5Projected }}</p>
            <p class="mt-1 text-xs text-slate-500">Based on scheduled appts &amp; {{ $dailyAvg }}/day avg</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <p class="text-xs font-medium text-slate-500">Shift &amp; Supply Readiness</p>
            <p class="mt-2 text-2xl font-semibold text-slate-900">{{ $todayDutyCount }} on duty</p>
            <p class="mt-1 text-xs text-slate-500">{{ $lowStockSupplies }} of {{ $totalSupplies }} supplies low/reorder</p>
        </div>
    </div>
    <div class="mt-4 rounded-xl border border-slate-200 bg-white p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm font-semibold text-slate-900">12-Day Actual vs. Projected Visits</p>
            <div class="flex flex-wrap items-center gap-4 text-xs text-slate-600">
                <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background-color: #1d4ed8;"></span>Appointments ({{ $past7Appts }})</span>
                <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background-color: #10b981;"></span>Check-Ins ({{ $past7Checkins }})</span>
                <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background-color: #fcd34d; border: 1px dashed #d97706;"></span>Projected Next 5d ({{ $next5Projected }})</span>
            </div>
        </div>

        <div class="mt-4 flex items-end justify-between gap-2 pt-2" style="height: 155px;">
            @foreach ($days12 as $bar)
                @php
                    $apptPct = round(($bar['appts'] / $maxVal) * 100);
                    $chkPct = round(($bar['checkins'] / $maxVal) * 100);
                    $projPct = max(8, round(($bar['projected'] / $maxVal) * 100));
                    // Half-Year (Last 6 Months) Student Clinic Records & Monthly Average
    $months6 = collect(range(5, 0))->map(function ($offset) use ($today) {
        $mStart = $today->copy()->startOfMonth()->subMonths($offset);
        $mEnd = $mStart->copy()->endOfMonth();
        $count = \App\Models\Patient::query()
            ->whereBetween('created_at', [$mStart->startOfDay(), $mEnd->endOfDay()])
            ->count();

        return [
            'label' => $mStart->format('M Y'),
            'short' => $mStart->format('M'),
            'count' => $count,
        ];
    });
    $halfYearTotal = $months6->sum('count');
    $halfYearMonthlyAvg = round($halfYearTotal / 6, 1);
    $maxMonthCount = max(1, (int) $months6->max('count'));

    // Dynamic Gemini AI Operational Summary (auto-regenerates whenever any metric changes)
    $analyticsSnapshot = [
        'campus' => strtoupper($adminCampus),
        'date' => $today->toDateString(),
        'past_7_days' => [
            'total_visits' => $past7Total,
            'appointments' => $past7Appts,
            'check_ins' => $past7Checkins,
            'daily_average' => $dailyAvg,
            'daily_breakdown' => $past7Days->map(fn ($d) => ['date' => $d['label'], 'appts' => $d['appts'], 'checkins' => $d['checkins']])->values()->all(),
        ],
        'next_5_days_forecast' => [
            'projected_total' => $next5Projected,
            'daily_forecast' => $next5Days->map(fn ($d) => ['date' => $d['label'], 'projected' => $d['projected']])->values()->all(),
        ],
        'half_year_student_records' => [
            'six_month_total' => $halfYearTotal,
            'monthly_average' => $halfYearMonthlyAvg,
            'monthly_breakdown' => $months6->map(fn ($m) => ['month' => $m['label'], 'records' => $m['count']])->values()->all(),
        ],
        'readiness' => [
            'providers_on_duty_today' => $todayDutyCount,
            'total_active_supplies' => $totalSupplies,
            'low_stock_supplies' => $lowStockSupplies,
        ],
    ];

    $snapshotHash = md5(json_encode($analyticsSnapshot));
    $cacheKey = "admin_ai_summary_{$adminCampus}_{$snapshotHash}";

    $aiGeneratedSummary = \Illuminate\Support\Facades\Cache::remember($cacheKey, now()->addHours(6), function () use ($analyticsSnapshot) {
        try {
            $system = 'You are an expert school clinic operations analyst for HealthSyncAI. Write a concise, insightful 2-to-3 sentence executive operational summary in plain text (no markdown bullets, no asterisks, no headings) interpreting the provided JSON clinic metrics. Highlight traffic trends, upcoming 5-day demand vs. staffing coverage, 6-month student record intake pace, and any supply reorder risks.';
            $prompt = 'Analyze these live campus clinic analytics and generate an adaptive operational summary: ' . json_encode($analyticsSnapshot);
            $reply = trim(app(\App\Services\GeminiService::class)->ask($prompt, $system));
            return $reply !== '' ? $reply : null;
        } catch (\Throwable $e) {
            return null;
        }
    });

    if (blank($aiGeneratedSummary)) {
        \Illuminate\Support\Facades\Cache::forget($cacheKey);
        $aiGeneratedSummary = "Over the past 7 days, the clinic recorded {$past7Total} total visits ({$past7Appts} appointments and {$past7Checkins} check-ins, averaging {$dailyAvg}/day), alongside {$halfYearTotal} student records over the past 6 months ({$halfYearMonthlyAvg}/mo avg). Expect {$next5Projected} projected visits over the next 5 days with {$todayDutyCount} provider(s) on duty today and {$lowStockSupplies} low-stock supply item(s) needing review.";
    }
@endphp
                <div class="flex h-full flex-1 flex-col items-center justify-end gap-1" title="{{ $bar['label'] }}: {{ $bar['is_future'] ? $bar['projected'] . ' projected' : $bar['appts'] . ' appts, ' . $bar['checkins'] . ' check-ins' }}">
                    <span class="text-xs font-semibold" style="color: {{ $bar['is_future'] ? '#d97706' : '#334155' }};">{{ $bar['value'] }}</span>
                    <div class="flex w-full max-w-[28px] flex-1 flex-col justify-end overflow-hidden rounded-md bg-slate-100">
                        @if ($bar['is_future'])
                            <div class="w-full rounded-t-md" style="height: {{ $projPct }}%; background-color: #fcd34d; border: 1px dashed #d97706;"></div>
                        @else
                            @if ($chkPct > 0)
                                <div class="w-full" style="height: {{ $chkPct }}%; background-color: #10b981;"></div>
                            @endif
                            @if ($apptPct > 0)
                                <div class="w-full" style="height: {{ $apptPct }}%; background-color: #1d4ed8;"></div>
                            @endif
                        @endif
                    </div>
                    <span class="text-xs font-medium text-slate-500">{{ $bar['label'] }}</span>
                </div>
            @endforeach
        </div>

        <div class="mt-4 grid grid-cols-1 gap-3 border-t border-slate-100 pt-3 text-xs text-slate-600 sm:grid-cols-3">
            <div class="flex items-start gap-2 rounded-lg bg-slate-50 p-2.5">
                <span class="mt-0.5 h-2.5 w-2.5 shrink-0 rounded-sm" style="background-color: #1d4ed8;"></span>
                <div>
                    <p class="font-semibold text-slate-800">Appointments (Blue)</p>
                    <p class="mt-0.5 leading-relaxed text-slate-500">All booked appointments scheduled on that date (<span class="font-medium text-slate-700">{{ $past7Appts }}</span> in past 7d).</p>
                </div>
            </div>
            <div class="flex items-start gap-2 rounded-lg bg-slate-50 p-2.5">
                <span class="mt-0.5 h-2.5 w-2.5 shrink-0 rounded-sm" style="background-color: #10b981;"></span>
                <div>
                    <p class="font-semibold text-slate-800">Check-Ins (Green)</p>
                    <p class="mt-0.5 leading-relaxed text-slate-500">
                        Counts all logged check-in entries by date (<span class="font-medium text-slate-700">{{ $past7Checkins }}</span> total:
                        @if ($hasCheckedInCol)
                            <span class="font-medium text-slate-700">{{ $timedInCount }}</span> timed-in{{ $hasCheckedOutCol ? ', ' . $timedOutCount . ' timed-out' : '' }}, includes queued/pending).
                        @else
                            includes both waiting and completed visits).
                        @endif
                    </p>
                </div>
            </div>
            <div class="flex items-start gap-2 rounded-lg bg-slate-50 p-2.5">
                <span class="mt-0.5 h-2.5 w-2.5 shrink-0 rounded-sm" style="background-color: #fcd34d; border: 1px dashed #d97706;"></span>
                <div>
                    <p class="font-semibold text-slate-800">Projected Demand (Amber)</p>
                    <p class="mt-0.5 leading-relaxed text-slate-500">Next 5 days forecast using booked future appointments or the <span class="font-medium text-slate-700">{{ $dailyAvg }}/day</span> baseline average.</p>
                </div>
            </div>
        </div>
    </div>
    {{-- Half-Year (6-Month) Student Clinic Records & Monthly Average --}}
    <div class="mt-4 rounded-xl border border-slate-200 bg-white p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm font-semibold text-slate-900">Half-Year Student Clinic Records (Last 6 Months)</p>
                <p class="mt-0.5 text-xs text-slate-500">Monthly newly registered student records and 6-month average intake.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 font-medium text-slate-700">
                    6-Month Total: <span class="font-semibold text-slate-900">{{ $halfYearTotal }}</span>
                </span>
                <span class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 font-medium text-blue-700">
                    Monthly Average: <span class="font-semibold text-blue-900">{{ $halfYearMonthlyAvg }} / mo</span>
                </span>
            </div>
        </div>

        <div class="mt-4 flex items-end justify-between gap-3 pt-2" style="height: 140px;">
            @foreach ($months6 as $m)
                @php $mPct = $m['count'] > 0 ? max(10, round(($m['count'] / $maxMonthCount) * 100)) : 4; @endphp
                <div class="flex h-full flex-1 flex-col items-center justify-end gap-1.5" title="{{ $m['label'] }}: {{ $m['count'] }} student record(s)">
                    <span class="text-xs font-semibold text-slate-700">{{ $m['count'] }}</span>
                    <div class="flex w-full max-w-[42px] flex-1 flex-col justify-end overflow-hidden rounded-md bg-slate-100">
                        <div class="w-full rounded-t-md" style="height: {{ $mPct }}%; background-color: {{ $m['count'] > 0 ? '#1d4ed8' : '#cbd5e1' }};"></div>
                    </div>
                    <span class="text-xs font-medium text-slate-500">{{ $m['short'] }}</span>
                </div>
            @endforeach
        </div>
    </div>
</div>
