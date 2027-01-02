<?php

\Illuminate\Support\Facades\Route::get('/favicon.ico', fn () => response()->file(public_path('healthsyncai-favicon.svg'), ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=86400']));

use App\Http\Controllers\PatientCheckInController;
use App\Http\Controllers\PatientQrCodeController;
use App\Http\Controllers\ProfilePhotoController;
use App\Http\Controllers\StaffActivityExportController;
use App\Livewire\AdminUsers;
use App\Livewire\Appointments;
use App\Livewire\CheckIns;
use App\Livewire\MedicalRecords;
use App\Livewire\MedicalSupplies;
use App\Livewire\PatientIdentityTracker;
use App\Livewire\PatientProfile;
use App\Livewire\Patients;
use App\Livewire\PhysicianConsultations;
use App\Livewire\Prescriptions;
use App\Livewire\StaffActivity;
use App\Livewire\StudentClinicRecords;
use App\Livewire\StudentIdentityImport;
use App\Livewire\SuperAdmin\Accounts;
use App\Livewire\SuperAdmin\Dashboard;
use App\Livewire\SuperAdmin\SecurityCenter;
use App\Livewire\SuperAdmin\SystemMonitoring;
use App\Models\Appointment;
use App\Models\AppointmentRescheduleHistory;
use App\Models\CheckIn;
use App\Models\Patient;
use App\Models\PatientIdentity;
use App\Models\Prescription;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\WaitingTimePredictor;
use App\Services\GeminiService;
use Illuminate\Http\Request;
use App\Support\ClinicTime;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::view('/login', 'auth.login')->name('login');
Route::get('/register', fn () => redirect()->route('login')->with(
    'status',
    'HealthSyncAI accounts can only be created by a Super Admin. Contact your Super Admin for access.',
))->name('register');
Route::get('/patient-check-in', [PatientCheckInController::class, 'showPublic'])
    ->name('patient-check-in');
Route::post('/patient-check-in', [PatientCheckInController::class, 'storePublic'])
    ->middleware('throttle:10,1')
    ->name('patient-check-in.store');
 Route::post('/patient-check-in/ai-intake', function (Request $request, GeminiService $gemini, \App\Services\AppointmentAvailability $availability) {
    try {
    $data = $request->validate([
        'action' => ['required', 'in:chat,summarize'],
        'messages' => ['required', 'array', 'min:1'],
        'messages.*.speaker' => ['required', 'string'],
        'messages.*.text' => ['required', 'string', 'max:1000'],
        'campus' => ['nullable', 'string', 'max:30'],
    ]);

    $transcript = collect($data['messages'])
        ->map(fn (array $m): string => ($m['speaker'] === 'patient' ? 'Visitor: ' : 'Assistant: ') . $m['text'])
        ->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->implode("\n");

    $rawCampus = strtolower(trim((string) ($data['campus'] ?? 'qc')));
    $activeCampusKey = str_contains($rawCampus, 'anti') ? 'antipolo' : 'qc';
    $activeCampusUpper = $activeCampusKey === 'antipolo' ? 'ANTIPOLO' : 'QC';

    $fmtHours = function (string $cKey): string {
        $h = \App\Models\ClinicHoursSetting::forCampus($cKey);
        $wd = $h->weekday_open ? date('g:i A', strtotime($h->weekday_start)) . ' - ' . date('g:i A', strtotime($h->weekday_end)) : 'Closed';
        $sat = $h->saturday_open ? date('g:i A', strtotime($h->saturday_start)) . ' - ' . date('g:i A', strtotime($h->saturday_end)) : 'Closed';
        $ln = date('g:i A', strtotime($h->lunch_start)) . ' - ' . date('g:i A', strtotime($h->lunch_end));
        $sat = $h->saturday_open ? date('g:i A', strtotime($h->saturday_start)) . ' - ' . date('g:i A', strtotime($h->saturday_end)) : 'Closed';
        return 'Mon-Fri ' . $wd . ', Sat ' . $sat . ' (Lunch break: ' . $ln . '; Sunday: Closed)';
    };

    $qcHoursText = $fmtHours('qc');
    $antipoloHoursText = $fmtHours('antipolo');

    $buildCampusContext = function (string $cKey, string $cUpper) use ($availability): string {
            $todayDateStr = \App\Support\ClinicTime::today()->toDateString();
            $todayPostedSchedules = \App\Models\ProviderSchedule::withoutGlobalScopes()
                ->with(['clinicProvider' => fn ($q) => $q->withoutGlobalScopes()])
                ->whereDate('scheduled_date', $todayDateStr)
                ->whereNotIn('availability_status', ['unavailable', 'off', 'cancelled'])
                ->get();

            $presence = \App\Models\User::withoutGlobalScopes()
                ->whereRaw('UPPER(COALESCE(campus, ?)) = ?', ['QC', $cUpper])
                ->whereIn('role', [\App\Models\User::ROLE_PHYSICIAN, \App\Models\User::ROLE_DENTIST, \App\Models\User::ROLE_CLINIC_STAFF])
                ->where('approval_status', \App\Models\User::APPROVAL_APPROVED)
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
                ->map(function ($u) use ($todayPostedSchedules) {
                    $inClinic = (bool) \Illuminate\Support\Facades\DB::table('clinic_providers')
                        ->where('user_id', $u->id)
                        ->value('is_present_in_clinic');

                    $userSchedules = $todayPostedSchedules->filter(
                        fn ($s) => (int) ($s->clinicProvider?->user_id ?? 0) === (int) $u->id
                    );

                    $roleLabel = match ($u->role) {
                        \App\Models\User::ROLE_DENTIST => 'Dentist',
                        \App\Models\User::ROLE_PHYSICIAN => 'Physician',
                        default => 'Nurse / Clinic Staff',
                    };

                    if ($userSchedules->isNotEmpty()) {
                        $hours = $userSchedules->map(fn ($s) => \Carbon\Carbon::parse($s->start_time)->format('g:i A') . ' - ' . \Carbon\Carbon::parse($s->end_time)->format('g:i A'))->implode(', ');
                        return "- {$u->name} ({$roleLabel}): AVAILABLE / SCHEDULED TODAY ({$hours})";
                    }

                    return "- {$u->name} ({$roleLabel}): " . ($inClinic ? 'IN CLINIC (ON DUTY NOW)' : 'NOT SCHEDULED TODAY');
                })
                ->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->implode("\n");
        if ($presence === '') {
            $presence = "- No physicians or dentists currently marked In Clinic.";
        }

        $today = \App\Support\ClinicTime::today();
        $endOfWeek = $today->copy()->addDays(14);
        if ($endOfWeek->lt($today)) {
            $endOfWeek = $today->copy();
        }

        $schedules = \App\Models\ProviderSchedule::withoutGlobalScopes()
            ->with(['clinicProvider' => fn ($q) => $q->withoutGlobalScopes()])
            ->whereBetween('scheduled_date', [$today->toDateString(), $endOfWeek->toDateString()])
            ->whereNotIn('availability_status', ['unavailable', 'off', 'cancelled'])
            ->whereHas('clinicProvider', function ($q) use ($cUpper) {
                $q->withoutGlobalScopes()
                    ->where('is_active', true)
                    ->where(function ($pq) use ($cUpper) {
                        $pq->whereHas('user', fn ($uq) => $uq->withoutGlobalScopes()->whereRaw('UPPER(COALESCE(campus, ?)) = ?', ['QC', $cUpper]))
                           ->orWhere(function ($noUser) use ($cUpper) {
                               $noUser->whereNull('user_id')
                                      ->when($cUpper === 'ANTIPOLO', fn ($q2) => $q2->whereRaw('UPPER(name) LIKE ?', ['%ANTIPOLO%']))
                                      ->when($cUpper === 'QC', fn ($q2) => $q2->whereRaw('UPPER(name) NOT LIKE ?', ['%ANTIPOLO%']));
                           });
                    });
            })
            ->orderBy('scheduled_date')
            ->orderBy('start_time')
            ->get();

        $scheduleLines = $schedules->groupBy(fn ($s) => $s->clinic_provider_id . '|' . $s->scheduled_date->toDateString())
            ->map(function ($provDaySchedules) use ($availability, $cKey) {
                $first = $provDaySchedules->first();
                $date = $first->scheduled_date->toDateString();
                $type = ucfirst($first->clinicProvider->provider_type ?? 'Provider');
                $name = $first->clinicProvider->name ?? $type;
                $shiftStr = $provDaySchedules->map(fn ($s) => \Carbon\Carbon::parse($s->start_time)->format('g:i A') . ' - ' . \Carbon\Carbon::parse($s->end_time)->format('g:i A'))->implode(', ');

                $clinicHrs = \App\Models\ClinicHoursSetting::forCampus($cKey);
                $isSat = \Carbon\Carbon::parse($date)->isSaturday();
                $cStart = substr((string) ($isSat ? ($clinicHrs->saturday_start ?? '08:00') : ($clinicHrs->weekday_start ?? '08:00')), 0, 5);
                $cEnd = substr((string) ($isSat ? ($clinicHrs->saturday_end ?? '17:00') : ($clinicHrs->weekday_end ?? '17:00')), 0, 5);
                    $provMinStart = $provDaySchedules->map(fn ($ps) => substr((string) $ps->start_time, 0, 5))->min();
                    $provMaxEnd = $provDaySchedules->map(fn ($ps) => substr((string) $ps->end_time, 0, 5))->max();
                    if ($provMinStart && $provMinStart < $cStart) { $cStart = $provMinStart; }
                    if ($provMaxEnd && $provMaxEnd > $cEnd) { $cEnd = $provMaxEnd; }
                $lStart = substr((string) ($clinicHrs->lunch_start ?: '12:00'), 0, 5);
                $lEnd = substr((string) ($clinicHrs->lunch_end ?: '13:00'), 0, 5);

                $dailyAll = collect($availability->dailySlots($date, null, null, null, $cKey))->keyBy('time');
                    $candidateTimes = collect();
                    foreach ($provDaySchedules as $ps) {
                        $cursor = \App\Support\ClinicTime::parseAppointment($date . ' ' . $ps->start_time);
                        $endLimit = \App\Support\ClinicTime::parseAppointment($date . ' ' . $ps->end_time);
                        while ($cursor->copy()->addHour()->lessThanOrEqualTo($endLimit)) {
                            $candidateTimes->put($cursor->format('H:i'), $cursor->copy());
                            $cursor->addHour();
                        }
                    }
                    $rawSlots = $candidateTimes->sortKeys()->map(function ($dt, $t) use ($dailyAll, $lStart, $lEnd, $date) {
                        if ($t >= $lStart && $t < $lEnd) return null;
                        $nowManilaSlot = \Carbon\Carbon::now('Asia/Manila');
                        $slotManila = \Carbon\Carbon::parse($date . ' ' . $t, 'Asia/Manila');
                        if ($slotManila->isSunday()) return null;
                        $chRow = \App\Models\ClinicHoursSetting::forCampus($cKey ?? $activeCampusKey ?? 'qc');
                        if ($slotManila->isSaturday()) {
                            if (! ($chRow->saturday_open ?? true)) return null;
                            $cOpen = \Carbon\Carbon::parse($date . ' ' . ($chRow->saturday_start ?? '09:00'), 'Asia/Manila');
                            $cClose = \Carbon\Carbon::parse($date . ' ' . ($chRow->saturday_end ?? '18:00'), 'Asia/Manila');
                        } else {
                            if (! ($chRow->weekday_open ?? true)) return null;
                            $cOpen = \Carbon\Carbon::parse($date . ' ' . ($chRow->weekday_start ?? '08:00'), 'Asia/Manila');
                            $cClose = \Carbon\Carbon::parse($date . ' ' . ($chRow->weekday_end ?? '21:00'), 'Asia/Manila');
                        }
                        if ($slotManila->lt($cOpen) || $slotManila->gte($cClose)) return null;
                    if (app(\App\Services\AppointmentAvailability::class)->isFirstOpeningHourBlockedByCutoff($slotManila, $chRow)) return null;
                        if ($slotManila->lessThanOrEqualTo($nowManilaSlot->copy()->addMinutes(30))) return null;
                        $existing = $dailyAll->get($t);
                        if ($existing && isset($existing['remaining']) && (int) $existing['remaining'] <= 0) return null;
                        return [
                            'time' => $t,
                            'label' => $dt->format('g:i A'),
                            'remaining' => $existing['remaining'] ?? 4,
                        ];
                    });

                $rawSlots = $rawSlots->filter()->values();
                if ($rawSlots->isEmpty()) return null;
                $timesOnly = $rawSlots->pluck('label')->implode(', ');
                $timesWithCounts = $rawSlots->map(function ($slot) {
                    $lbl = ($slot['label'] ?? '') . (! empty($slot['cutoff_reserved']) ? ' [Reserved for Staff Review — Cutoff Rule]' : '');
                    $rem = $slot['remaining'] ?? ($slot['slots_left'] ?? null);
                    return $rem !== null ? "{$lbl} ({$rem} slot" . ((int) $rem === 1 ? '' : 's') . " left)" : $lbl;
                })->implode(', ');

                $dayName = \Carbon\Carbon::parse($date)->format('l, M j, Y');
                if ($timesOnly === '') {
                    $nowRef = \Carbon\Carbon::now('Asia/Manila');
                $isTodayDate = $date === $nowRef->toDateString();
                if ($isTodayDate && $latestShiftEnd && $nowRef->gte($latestShiftEnd->copy()->subMinutes(30))) {
                    return "• {$type} — {$name} | {$dayName} (Duty: {$shiftStr}) | Status: Shift ended / closed for today (current time is {$nowRef->format('g:i A')}; DO NOT offer today—offer the next upcoming date instead)";
                }
                return "• {$type} — {$name} | {$dayName} (Duty: {$shiftStr}) | Status: No remaining slots";
                }
                return "• {$type} — {$name} | {$dayName} (Duty: {$shiftStr}) | Open times: {$timesOnly} | Slot counts (share ONLY if asked): {$timesWithCounts}";
            });

        $scheduleLines = $scheduleLines->filter()->values();
            $schedText = $scheduleLines->isEmpty()
            ? "No physician or dentist schedules are currently posted for this week."
            : $scheduleLines->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->implode("\n");

        return "Live Provider On-Duty Status:\n{$presence}\n\nTHIS WEEK'S Schedules & Available Hours (Current Week Only):\n{$schedText}";
    };

        if ($data['action'] === 'chat') {
        $nowManila = \App\Support\ClinicTime::now();
        $todayStr = $nowManila->format('l, F j, Y');
        $tomorrowStr = $nowManila->copy()->addDay()->format('l, F j, Y');
        $activeCampusName = $activeCampusKey === 'antipolo' ? 'WCC Antipolo Campus' : 'WCC Quezon City (QC) Campus';
        $activeHours = $activeCampusKey === 'antipolo' ? $antipoloHoursText : $qcHoursText;
        $todayScheduleNote = $nowManila->isSunday()
            ? "TODAY ({$todayStr}): Clinic is CLOSED on Sundays."
            : ($nowManila->isSaturday()
                ? "TODAY ({$todayStr}): Today is Saturday — Saturday clinic working hours apply today."
                : "TODAY ({$todayStr}): Today is {$nowManila->format('l')} (Weekday) — Mon–Fri weekday clinic working hours apply today (NOT Saturday).");
        $activeCampusContext = $todayScheduleNote . "\n" . $buildCampusContext($activeCampusKey, $activeCampusUpper);

        $dbProviders = \App\Models\User::withoutGlobalScopes()
            ->whereIn('role', [\App\Models\User::ROLE_PHYSICIAN, \App\Models\User::ROLE_DENTIST])
            ->where('approval_status', \App\Models\User::APPROVAL_APPROVED)
            ->where('is_active', true)
            ->get()
            ->filter(function ($u) use ($activeCampusKey) {
                $rc = strtoupper(trim((string) ($u->campus ?? 'QC')));
                $isAc = in_array($rc, ['AC', 'ANTIPOLO'], true);
                return $activeCampusKey === 'antipolo' ? $isAc : ! $isAc;
            });
        $cpMap = \App\Models\ClinicProvider::withoutGlobalScopes()
            ->whereIn('user_id', $dbProviders->pluck('id'))
            ->get()
            ->keyBy('user_id');
        $presenceLines = [];
        foreach ($dbProviders as $u) {
            $cp = $cpMap->get($u->id);
            $lpRole = (($cp?->provider_type ?? $u->role) === 'dentist') ? 'Dentist' : 'Physician';
            $lpIn = (bool) ($cp?->is_present_in_clinic ?? false);
            $presenceLines[] = "- {$u->name} ({$lpRole}): " . ($lpIn ? 'IN CLINIC RIGHT NOW (PRESENT)' : 'OUT / NOT INSIDE THE CLINIC AT THIS MOMENT');
        }
        $livePresenceContext = $presenceLines !== []
            ? "LIVE REAL-TIME CLINIC DOOR PRESENCE (AUTHORITATIVE RIGHT NOW):\n" . implode("\n", $presenceLines) . "\nSTRICT PRESENCE RULE: If the patient asks whether the doctor or dentist is inside/present in the clinic right now, check LIVE REAL-TIME CLINIC DOOR PRESENCE above. If marked IN CLINIC RIGHT NOW (PRESENT), confirm that they ARE currently present inside the clinic right now! If marked OUT / NOT INSIDE THE CLINIC AT THIS MOMENT, clearly say they are NOT inside the clinic at the moment (currently Out / away), while sharing their posted schedule."
            : '';

        $patientMsgs = collect($data['messages'])
            ->filter(fn ($m) => ($m['speaker'] ?? '') === 'patient')
            ->pluck('text')
            ->values();
        $latestPatientMsg = (string) ($patientMsgs->last() ?? '');
        if ($latestPatientMsg !== '' && preg_match('/\b(\d{1,2})(?::(\d{2}))?\s*(am|pm)\b/i', $latestPatientMsg, $mTopT)) {
            $topH = (int) $mTopT[1];
            $topMin = isset($mTopT[2]) && $mTopT[2] !== '' ? (int) $mTopT[2] : 0;
            $topMer = strtolower($mTopT[3]);
            if ($topMer === 'pm' && $topH < 12) $topH += 12;
            if ($topMer === 'am' && $topH === 12) $topH = 0;
            $topPm = $topH * 60 + $topMin;

            $nowTop = \Carbon\Carbon::now('Asia/Manila');
            $chTop = \App\Models\ClinicHoursSetting::forCampus($activeCampusKey);
            $isSatTop = $nowTop->isSaturday();
            $todayOpenTop = ! $nowTop->isSunday() && ($isSatTop ? (bool) ($chTop->saturday_open ?? true) : (bool) ($chTop->weekday_open ?? true));
            $openTodayTop = \Carbon\Carbon::parse($nowTop->toDateString() . ' ' . ($isSatTop ? ($chTop->saturday_start ?? '09:00') : ($chTop->weekday_start ?? '08:00')), 'Asia/Manila');
            $closeTodayTop = \Carbon\Carbon::parse($nowTop->toDateString() . ' ' . ($isSatTop ? ($chTop->saturday_end ?? '18:00') : ($chTop->weekday_end ?? '21:00')), 'Asia/Manila');
            $isOffShiftTop = ! $todayOpenTop || $nowTop->lt($openTodayTop) || $nowTop->gte($closeTodayTop);

            if ($isOffShiftTop) {
                $targetTop = $nowTop->copy()->startOfDay();
                if (! $todayOpenTop || $nowTop->gte($closeTodayTop)) {
                    do {
                        $targetTop->addDay();
                    } while ($targetTop->isSunday() || ($targetTop->isSaturday() ? ! ($chTop->saturday_open ?? true) : ! ($chTop->weekday_open ?? true)));
                }
                $reqTopDate = $targetTop->toDateString();
                $dateSourceText = $latestPatientMsg;
                if (! preg_match('/\b(today|tomorrow|monday|tuesday|wednesday|thursday|friday|saturday|sunday|january|february|march|april|may|june|july|august|september|october|november|december|jan|feb|mar|apr|jun|jul|aug|sep|sept|oct|nov|dec)\b/i', $latestPatientMsg)) {
                    $allTurns = collect($data['messages'])->pluck('text')->reverse();
                    foreach ($allTurns as $turnTxt) {
                        if (preg_match('/\b((?:january|february|march|april|may|june|july|august|september|october|november|december|jan|feb|mar|apr|jun|jul|aug|sep|sept|oct|nov|dec)\.?\s+\d{1,2}(?:,?\s+\d{4})?|tomorrow|today|monday|tuesday|wednesday|thursday|friday|saturday|sunday)\b/i', (string) $turnTxt)) {
                            $dateSourceText = (string) $turnTxt;
                            break;
                        }
                    }
                }
                if (preg_match('/\btomorrow\b/i', $dateSourceText)) {
                    $reqTopDate = $nowTop->copy()->addDay()->toDateString();
                } elseif (preg_match('/\btoday\b/i', $dateSourceText)) {
                    $reqTopDate = $nowTop->toDateString();
                } elseif (preg_match('/\b((?:january|february|march|april|may|june|july|august|september|october|november|december|jan|feb|mar|apr|jun|jul|aug|sep|sept|oct|nov|dec)\.?\s+\d{1,2}(?:,?\s+\d{4})?)\b/i', $dateSourceText, $mTopDt)) {
                    try {
                        $clTopDt = preg_replace('/\s+/', ' ', trim(str_replace('.', '', $mTopDt[1])));
                        if (! preg_match('/\b20\d{2}\b/', $clTopDt)) {
                            $clTopDt .= ', ' . ($nowTop->month === 12 && str_starts_with(strtolower($clTopDt), 'jan') ? ($nowTop->year + 1) : $nowTop->year);
                        }
                        $reqTopDate = \Carbon\Carbon::parse($clTopDt, 'Asia/Manila')->toDateString();
                    } catch (\Throwable) {}
                } elseif (preg_match('/\b(monday|tuesday|wednesday|thursday|friday|saturday|sunday)\b/i', $dateSourceText, $mTopWd)) {
                    $wdLow = strtolower($mTopWd[1]);
                    $reqTopDate = strtolower($nowTop->format('l')) === $wdLow
                        ? $nowTop->toDateString()
                        : $nowTop->copy()->next($wdLow)->toDateString();
                }

                $tOpenStr = $targetTop->isSaturday() ? ($chTop->saturday_start ?? '09:00') : ($chTop->weekday_start ?? '08:00');
                $tOpenObj = \Carbon\Carbon::parse($targetTop->toDateString() . ' ' . $tOpenStr, 'Asia/Manila');
                $tOpenM = ((int) $tOpenObj->format('H')) * 60 + ((int) $tOpenObj->format('i'));

                if ($reqTopDate === $targetTop->toDateString() && $topPm >= $tOpenM && $topPm < ($tOpenM + 60)) {
                    $origLbl = $tOpenObj->format('g:i A');
                    $nextLbl = $tOpenObj->copy()->addHour()->format('g:i A');
                    return response()->json([
                        'reply' => "Because you are booking off-shift (current time: **{$nowTop->format('g:i A')}**), the first opening hour (**{$origLbl}**) on **{$targetTop->format('l, M j, Y')}** is reserved for clinic staff review and is unavailable—so bookings move starting to the next hour (**{$nextLbl}**).\n\nWhat is your preferred appointment time on **{$targetTop->format('l, M j, Y')}** (from **{$nextLbl}** onward)?",
                    ]);
                }
            }
        }
        $patientMsgText = $latestPatientMsg !== '' ? ($latestPatientMsg . ' ' . $patientMsgs->implode(' ')) : '';
        $extractedSid = null;
        if (preg_match('/\b\d{2}[[:space:]]*-?[[:space:]]*(?:QC|AC|ANT)[[:space:]]*-?[[:space:]]*\d{4,6}\b/i', $patientMsgText, $sidMatch)) {
            $extractedSid = strtoupper(preg_replace('/\s+/', '', $sidMatch[0]));
        } elseif (preg_match('/\b20\d{2}-\d{4,6}\b/', $patientMsgText, $sidMatch)) {
            $extractedSid = $sidMatch[0];
        }

        $matchedPatients = collect();
        $matchedIdentities = collect();
        $historyContext = "CONVERSATIONAL TRIAGE & SPECIALIST ROUTING STYLE: You are HealthSyncAI, a warm, empathetic, conversational clinic intake assistant for World Citi Colleges (WCC). Respond naturally like a real triage nurse—acknowledge the student's exact symptoms in plain, caring language, ask 1-2 helpful follow-up questions (such as how long they've felt it, pain severity 1-10, or any accompanying fever/swelling) when symptoms are brief, and never repeat robotic or identical phrasing across turns. ACCURATE DENTIST VS. PHYSICIAN ROUTING: Always route ANY dental, oral, tooth, gum, jaw, orthodontic/braces, wisdom tooth, cavity, filling/pasta, extraction/bunot, mouth ulcer/singaw, dental abscess, sensitivity, or dental clearance concern to a **Dentist**. Route systemic, respiratory, gastrointestinal, neurological, dermatological, musculoskeletal, eye/ear, urinary, injury/wound, or medical certificate/clearance concerns (such as fever/lagnat, cough/ubo, colds/sipon, sore throat, headache/migraine, dizziness/hilo, stomachache/abdominal pain, nausea/vomiting, diarrhea, skin rash/allergy, sprain/body pain, chest pain, shortness of breath, UTI) to a **Physician**. If a student has both a dental issue and a systemic symptom (like high fever with severe facial swelling), explain clearly whether Dentist or Physician is safer first. STRICT PRIVACY: Never look up, confirm, or deny existing appointments or records in chat. STRICT TIME & SHIFT AWARENESS: Current time is {$nowManila->format('g:i A')} on {$todayStr}. Never offer expired appointment slots or slots within 30 minutes of shift end.";
        $dbRecordContext = "";
        $instHrsRow = null;
    try {
        $instHrsRow = \Illuminate\Support\Facades\DB::table('clinic_hours_settings')
            ->whereIn('campus', $activeCampusKey === 'antipolo' ? ['antipolo', 'ANTIPOLO'] : ['qc', 'QC'])
            ->first();
    } catch (\Throwable) {}
    $instLStart = '12:00 PM';
    $instLEnd = '1:00 PM';
    try {
        if (! empty($instHrsRow?->lunch_start)) $instLStart = \Carbon\Carbon::parse((string) $instHrsRow->lunch_start)->format('g:i A');
        if (! empty($instHrsRow?->lunch_end)) $instLEnd = \Carbon\Carbon::parse((string) $instHrsRow->lunch_end)->format('g:i A');
    } catch (\Throwable) {}
    $instruction = "You are HealthSyncAI, the friendly, intelligent virtual clinic intake assistant for World Citi Colleges (WCC). ACTIVE CAMPUS ({$activeCampusName}) CLINIC HOURS: {$activeHours} (LIVE LUNCH BREAK: {$instLStart} - {$instLEnd} — even if a provider's duty shift spans across the lunch break, online appointments are NEVER allowed during lunch break because the clinic only accommodates urgent walk-in patients at the counter during lunch; also strictly enforce clinic opening/closing and provider duty hours). CAMPUS CLINIC LOCATIONS: WCC Quezon City (QC) Campus Clinic is located at the Main Clinic (960 Aurora Blvd., Quezon City); WCC Antipolo (AC) Campus Clinic is located at the Campus Health Services Clinic, WCC Antipolo. STRICT PRIVACY RULE: NEVER state, confirm, or imply whether a student's name, Student ID, or personal information matched or exists in the clinic database. REQUIRED INTAKE FLOW: Never re-ask for information the user has already provided. Collect all required form fields step by step (1-2 per turn): (1) WCC Student ID (20-QC00000 or 20-AC00000) and Full Name, (2) Specialist (Physician or Dentist) and Symptoms/Reason for visit (if symptom mismatches chosen specialist, explain why the right specialist is needed and switch), (3) Preferred Date & Time from active shifts, (4) Date of Birth, Gender, and Civil Status, (5) Course, (6) Mobile Number and Email Address, (7) Home Address, (8) Emergency Contact Full Name, Relationship, and Mobile Number. Once all required fields (1 through 8) are collected, DO NOT tell the user to click Finish & Fill Form yet—first show a clear bulleted summary of ALL their collected details (Full Name, Student ID, Specialist & Selected Schedule Date/Time, Symptoms, Date of Birth, Gender & Civil Status, Course, Mobile & Email, Home Address, and Emergency Contact) and ask: 'Are all of these details correct? (Reply Yes to confirm, or tell me what to fix.)' Only after the user confirms or fixes any typos, tell them to click Finish & Fill Form below.\n\nACTIVE CAMPUS SCHEDULE & CONTEXT:\n{$activeCampusContext}";
        $dbProviders = \App\Models\User::withoutGlobalScopes()
            ->whereIn('role', [\App\Models\User::ROLE_PHYSICIAN, \App\Models\User::ROLE_DENTIST])
            ->where('approval_status', \App\Models\User::APPROVAL_APPROVED)
            ->where('is_active', true)
            ->get()
            ->filter(function ($u) use ($activeCampusKey) {
                $rc = strtoupper(trim((string) ($u->campus ?? 'QC')));
                $isAc = in_array($rc, ['AC', 'ANTIPOLO'], true);
                return $activeCampusKey === 'antipolo' ? $isAc : ! $isAc;
            });
        $cpMap = \App\Models\ClinicProvider::withoutGlobalScopes()
            ->whereIn('user_id', $dbProviders->pluck('id'))
            ->get()
            ->keyBy('user_id');
        $dbPresenceLines = [];
        foreach ($dbProviders as $u) {
            $cp = $cpMap->get($u->id);
            $roleLabel = (($cp?->provider_type ?? $u->role) === 'dentist') ? 'Dentist' : 'Physician';
            $isPresent = (bool) ($cp?->is_present_in_clinic ?? false);
            $dbPresenceLines[] = "- {$u->name} ({$roleLabel}): " . ($isPresent ? 'IN CLINIC RIGHT NOW (PRESENT)' : 'OUT / NOT INSIDE THE CLINIC AT THIS MOMENT');
        }
        if ($dbPresenceLines !== []) {
            $instruction .= "\n\nLIVE REAL-TIME CLINIC DOOR PRESENCE (AUTHORITATIVE RIGHT NOW):\n"
                . implode("\n", $dbPresenceLines)
                . "\nSTRICT RULE FOR 'IS THE DOCTOR/DENTIST IN THE CLINIC NOW?': "
                . "Even if a provider has an active schedule today, if their LIVE REAL-TIME CLINIC DOOR PRESENCE above says 'OUT / NOT INSIDE THE CLINIC AT THIS MOMENT', you MUST clearly tell the patient that the provider is NOT inside the clinic at the moment (currently Out / away), while letting them know their scheduled hours for today. Only say they are inside the clinic right now if marked 'IN CLINIC RIGHT NOW (PRESENT)'.\n";
        $allCampusProviders = \App\Models\User::withoutGlobalScopes()
            ->whereIn('role', [\App\Models\User::ROLE_PHYSICIAN, \App\Models\User::ROLE_DENTIST])
            ->where('approval_status', \App\Models\User::APPROVAL_APPROVED)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(function ($u) {
                $rc = strtoupper(trim((string) ($u->campus ?? 'QC')));
                $cLabel = in_array($rc, ['AC', 'ANTIPOLO'], true) ? 'WCC Antipolo Campus' : 'WCC Quezon City (QC) Campus';
                $rLabel = $u->role === \App\Models\User::ROLE_DENTIST ? 'Dentist' : 'Physician';
                return "- {$u->name} ({$rLabel}) -> Assigned Campus: {$cLabel}";
            })
            ->implode("\n");
        if ($allCampusProviders !== '') {
            $instruction .= "\nSTRICT PROVIDER ACCOUNT NAME & CAMPUS OWNERSHIP RULE (ALL CAMPUSES):\n"
                . "Always use the exact provider account names listed in the active campus presence list above. NEVER substitute or guess a different person's name for an account (e.g., never call AC DENTIST 'Dr. Avie'). "
                . "If a student asks by name about a doctor or dentist who belongs to a DIFFERENT campus in the directory below, clearly tell them which campus that provider is actually assigned to and list the actual providers on the currently selected campus ({$activeCampusName}).\n"
                . "ALL-CAMPUS PROVIDER DIRECTORY:\n{$allCampusProviders}\n";
        }
        }
        $instruction .= ""
            . "ACTIVE CAMPUS ({$activeCampusName}) LIVE SCHEDULES & SLOTS:\n{$activeCampusContext}\n\n"
            . "STRICT RULES:\n"
            . "1. ONLY talk about {$activeCampusName}. NEVER mention the other campus unless the visitor explicitly asks about it or provides a Student ID from the other campus.\n"
            . "2. CLINIC HOURS: When asked about clinic hours TODAY (or a specific day like tomorrow/Saturday), state ONLY that specific day's hours for {$activeCampusName} (do NOT list other days unless asked for weekly hours). Use **bold** text and • bullets (NEVER use * asterisks). DO NOT list provider schedules or slots unless asked about booking or available schedules.\n"
            . "3. ASK PROVIDER TYPE FIRST: When asked about booking or available schedules WITHOUT specifying Physician or Dentist, ask first whether they need a Physician (Medical) or a Dentist (Dental).\n"
            . "4. CLEAN SCANNABLE SCHEDULE TEMPLATE (THIS WEEK ONLY): Once they specify Physician or Dentist, format the response using this exact clean template (do NOT repeat the shift range alongside the open times, and exclude any fully booked hours):
                4B. CLINIC SCHEDULING CUTOFF RULE: Applies ONLY to the immediate next clinic day (today if before opening while off-shift, or the next open clinic day when booking after closing or on Sunday). NEVER apply or mention off-shift staff-review holds for later dates (such as next week or days after the immediate next clinic day)—for later dates, confirm the opening slot normally without mentioning off-shift holds.
**[Physician or Dentist] — [Provider Name]** ([Campus Name])
• **[Day, Date]**
  Open times: [comma-separated available hours]
Only include remaining slot counts per hour if the visitor explicitly asks how many slots are available. Do NOT list future weeks.\n"
            . "5. STUDENTS ONLY: This portal is strictly for WCC students only. NEVER ask for or mention 'Employee ID', 'employee', 'staff', or 'Department' — always ask for 'Student ID' and 'Program / Course & Year Level'.\n"
            . "6. SAFETY: NEVER diagnose and NEVER prescribe or recommend medications. Keep replies concise and friendly.\n"
            . "7. STRICT PRIVACY, EMAIL UPDATES & VERIFIED RESEND: NEVER display appointment details, schedules, or full email addresses in chat, and NEVER say whether a record exists or does not exist in the clinic database. If a visitor asks to check their appointment, explain clearly that for privacy and security, all appointment updates and schedules are sent directly to their registered email address—and if they did not receive the notification or are unsure which email is on file, ask for ONLY their Full Name and Student ID so you can resend their appointment details to their registered email. STRICT 1-2 QUESTION RULE: Ask for AT MOST 1 or 2 fields per reply in a brief, friendly sentence (never a 3+ item bullet list). Do NOT mention a face mask during regular back-and-forth chat replies; only include the face mask reminder ONCE when wrapping up a new intake.";

        $transcriptLower = strtolower($transcript);
    $hasValidWccId = preg_match_all('/(?<![A-Za-z0-9])(\d{2}-(QC|AC)\d{5})(?![A-Za-z0-9])/i', $transcript, $validIdMatches);
    $hasAnyNumberLikeId = preg_match_all('/(?<![A-Za-z0-9])(\d{2,4}-[A-Za-z0-9]{2,12}|\d{5,12})(?![A-Za-z0-9])/', $transcript, $rawIdMatches);

    if (! $hasValidWccId && $hasAnyNumberLikeId) {
        $latestRawId = end($rawIdMatches[1]);
        return response()->json([
            'reply' => "It looks like {$latestRawId} is not in the official WCC Student ID format. Could you please re-enter your Student ID using 20-QC00000 (for Quezon City Campus) or 20-AC00000 (for Antipolo Campus)?",
        ]);
    }

    $isAskingProvider = (bool) preg_match('/\\b(dr|doctor|dentist|physician|available|availability|on[[:space:]]+duty|in[[:space:]]+clinic|present|who[[:space:]]+is)\\b/i', $transcriptLower);
    $isCheckingAppt = ! $isAskingProvider
        && (bool) preg_match('/\\b(my[[:space:]]+appointment|existing[[:space:]]+appointment|appointment[[:space:]]+status|check[[:space:]]+(my[[:space:]]+)?(appointment|booking|record|status)|verify[[:space:]]+(my[[:space:]]+)?(appointment|booking|record)|look[[:space:]]+up[[:space:]]+(my[[:space:]]+)?(appointment|booking|record)|resend[[:space:]]+(my[[:space:]]+)?(appointment|details|email|notification)|did[[:space:]]+not[[:space:]]+receive[[:space:]]+(my[[:space:]]+)?(appointment|email|notification|code))\\b/i', $transcriptLower)
        && ! preg_match('/\b(book|new\s+appointment|schedule\s+an\s+appointment|make\s+an\s+appointment)\b/i', $transcriptLower);

    if ($isCheckingAppt) {
        if ($hasValidWccId) {
            $providedId = strtoupper(trim(end($validIdMatches[1])));
            $matchedPatient = \App\Models\Patient::withoutGlobalScopes()
                ->whereHas('identity', fn ($q) => $q->whereRaw('UPPER(school_id) = ?', [$providedId]))
                ->first();

            $matchedCheckin = \App\Models\Checkin::withoutGlobalScopes()
                ->whereRaw('UPPER(identity_number) = ?', [$providedId])
                ->latest('id')
                ->first();

            $recordFullName = trim((string) ($matchedPatient?->full_name ?: $matchedCheckin?->full_name ?: ''));
            $recordEmail = trim((string) ($matchedPatient?->email ?: $matchedCheckin?->email ?: ''));

            $nameVerified = false;
            if ($recordFullName !== '') {
                $nameParts = array_values(array_filter(preg_split('/\s+/', strtolower($recordFullName)), fn ($p) => strlen($p) >= 2));
                $matchedParts = 0;
                foreach ($nameParts as $part) {
                    if (str_contains($transcriptLower, $part)) {
                        $matchedParts++;
                    }
                }
                $nameVerified = count($nameParts) >= 2 ? ($matchedParts >= 2) : ($matchedParts >= 1);
            }

            $appt = $matchedPatient
                ? \App\Models\Appointment::withoutGlobalScopes()->where('patient_id', $matchedPatient->id)->latest('id')->first()
                : ($matchedCheckin ? \App\Models\Appointment::withoutGlobalScopes()->where('checkin_id', $matchedCheckin->id)->latest('id')->first() : null);

            if ($nameVerified && ($appt || $matchedCheckin) && $recordEmail !== '' && str_contains($recordEmail, '@')) {
                [$localPart, $domainPart] = explode('@', $recordEmail, 2);
                $len = strlen($localPart);
                if ($len >= 4) {
                    $maskedEmail = substr($localPart, 0, 2) . '****' . substr($localPart, -2) . '@' . $domainPart;
                } elseif ($len >= 2) {
                    $maskedEmail = substr($localPart, 0, 1) . '****' . substr($localPart, -1) . '@' . $domainPart;
                } else {
                    $maskedEmail = '****@' . $domainPart;
                }

                $code = $appt?->appointment_code ?: ($matchedCheckin ? 'CHK-' . $matchedCheckin->id : 'APT-REF');
                $dt = $appt?->scheduled_at ?: ($matchedCheckin?->requested_at ?: $matchedCheckin?->created_at);
                $dateStr = $dt ? \App\Support\ClinicTime::formatAppointment($dt, 'M d, Y') : now('Asia/Manila')->format('M d, Y');
                $timeStr = $dt ? \App\Support\ClinicTime::formatAppointment($dt, 'g:i A') : now('Asia/Manila')->format('g:i A');
                $statusLabel = str((string) ($appt?->status ?: ($matchedCheckin?->status ?: 'Scheduled')))->replace('_', ' ')->title()->toString();
                $campusLabel = str_contains(strtolower((string) ($appt?->campus ?: $matchedCheckin?->campus)), 'anti') ? 'Antipolo Campus Clinic' : 'Quezon City Campus Clinic';

                try {
                    \Illuminate\Support\Facades\Notification::route('mail', $recordEmail)->notify(
                        new \App\Notifications\PatientAppointmentDetailsResentNotification(
                            patientName: $recordFullName,
                            appointmentCode: $code,
                            appointmentDate: $dateStr,
                            appointmentTime: $timeStr,
                            appointmentStatus: $statusLabel,
                            campusName: $campusLabel,
                            statusUrl: route('patient-check-in.create'),
                            idempotencyKey: "resend-details-{$providedId}-" . floor(time() / 60)
                        )
                    );
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Verified appointment resend failed', ['error' => $e->getMessage()]);
                }

                return response()->json([
                    'reply' => "Thank you! For your privacy, we do not display appointment details in chat. We have sent your latest appointment details to your registered email address ({$maskedEmail}). Please check your inbox or spam folder.",
                ]);
            }

            return response()->json([
                'reply' => "For your privacy and security, we cannot confirm or display whether a record matches in our database. If you have an existing appointment under that Full Name and Student ID, details are sent directly to your registered email address—or we can set up a new appointment right here!",
            ]);
        }
    }

    // Urgent / Emergency Medical Notice: never schedule online; direct straight to the clinic counter
    $uCheckMsgs = collect($data['messages'] ?? [])->where('speaker', 'patient')->map(fn ($m) => trim((string) ($m['content'] ?? $m['text'] ?? '')))->filter()->values();
    $uLatest = (string) ($uCheckMsgs->last() ?? '');
    if ($uLatest !== '' && preg_match('/(?<![A-Za-z])(urgent|emergency|severe[[:space:]]+pain|chest[[:space:]]+pain|bleeding|faint|fainting|unconscious|difficulty[[:space:]]+breathing|cant[[:space:]]+breathe|can\'t[[:space:]]+breathe|ambulance|critical)(?![A-Za-z])/i', $uLatest)) {
        return response()->json([
            'reply' => "**URGENT MEDICAL NOTICE:** Please **do not wait for an online appointment**—proceed **directly to the {$activeCampusName} clinic counter immediately**! Our clinic staff accommodates **urgent and emergency students/patients right away** (including during lunch hours).",
        ]);
    }

    // Always validate requested day & time against live clinic hours, lunch break, and provider duty shifts BEFORE Gemini runs
    $preAllMsgs = collect($data['messages'] ?? []);
    $preUserMsgs = $preAllMsgs->where('speaker', 'patient')->map(fn ($m) => trim((string) ($m['content'] ?? $m['text'] ?? '')))->filter()->values();
    $preLatestRaw = (string) ($preUserMsgs->last() ?? '');
    $preAllText = $preUserMsgs->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->implode("\n");
    if ($preLatestRaw !== '' && preg_match('/(?<![0-9])([0-9]{1,2})(?::([0-9]{2}))?[[:space:]]*(am|pm)(?![A-Za-z])/i', $preLatestRaw, $preTimeM)) {
        try {
            $normT = preg_replace('/^([0-9]{1,2})[[:space:]]*(am|pm)$/i', '$1:00 $2', trim($preTimeM[0]));
            $normT = preg_replace('/^([0-9]{1,2}:[0-9]{2})[[:space:]]*(am|pm)$/i', '$1 $2', $normT);
            $pc = \Carbon\Carbon::parse($normT);
            $pm = ((int) $pc->format('H')) * 60 + ((int) $pc->format('i'));

            $liveHrs = null;
            try {
                $cLower = $activeCampusKey === 'antipolo' ? 'antipolo' : 'qc';
                $cUpper = $activeCampusKey === 'antipolo' ? 'ANTIPOLO' : 'QC';
                $liveHrs = \Illuminate\Support\Facades\DB::table('clinic_hours_settings')->where('campus', $cLower)->first()
                    ?? \Illuminate\Support\Facades\DB::table('clinic_hours_settings')->where('campus', $cUpper)->first();
            } catch (\Throwable) {}

            $preDays = [];
            if (preg_match_all('/(?<![A-Za-z])(monday|tuesday|wednesday|thursday|friday|saturday|sunday|tomorrow|today)(?![A-Za-z])/i', $preAllText, $preDayM)) {
                $preDays = array_map('strtolower', $preDayM[1]);
            }
            $adw = count($preDays) > 0 ? end($preDays) : '';
            $rday = $adw === 'today' ? strtolower(\Carbon\Carbon::now('Asia/Manila')->format('l'))
                : ($adw === 'tomorrow' ? strtolower(\Carbon\Carbon::now('Asia/Manila')->addDay()->format('l')) : $adw);
            if ($rday === '' && preg_match('/\b((?:january|february|march|april|may|june|july|august|september|october|november|december|jan|feb|mar|apr|jun|jul|aug|sep|sept|oct|nov|dec)\.?\s+\d{1,2}(?:,?\s+\d{4})?)\b/i', $preAllText, $mPreDt)) {
                try {
                    $nowPre = \Carbon\Carbon::now('Asia/Manila');
                    $clPre = preg_replace('/\\s+/', ' ', trim(str_replace('.', '', $mPreDt[1])));
                    if (! preg_match('/\\b20\\d{2}\\b/', $clPre)) {
                        $clPre .= ', ' . ($nowPre->month === 12 && str_starts_with(strtolower($clPre), 'jan') ? ($nowPre->year + 1) : $nowPre->year);
                    }
                    $rday = strtolower(\Carbon\Carbon::parse($clPre, 'Asia/Manila')->format('l'));
                } catch (\Throwable) {}
            }
            if ($rday === '' && preg_match('/\\b((?:january|february|march|april|may|june|july|august|september|october|november|december|jan|feb|mar|apr|jun|jul|aug|sep|sept|oct|nov|dec)\\.?\\s+\\d{1,2}(?:,?\\s+\\d{4})?)\\b/i', $preAllText, $mPreDt)) {
                try {
                    $nowPre = \Carbon\Carbon::now('Asia/Manila');
                    $clPre = preg_replace('/\\s+/', ' ', trim(str_replace('.', '', $mPreDt[1])));
                    if (! preg_match('/\\b20\\d{2}\\b/', $clPre)) {
                        $clPre .= ', ' . ($nowPre->month === 12 && str_starts_with(strtolower($clPre), 'jan') ? ($nowPre->year + 1) : $nowPre->year);
                    }
                    $rday = strtolower(\Carbon\Carbon::parse($clPre, 'Asia/Manila')->format('l'));
                } catch (\Throwable) {}
            }
            $isSat = $rday === 'saturday';

            $safeTime = function (mixed $rawVal, string $fallback): \Carbon\Carbon {
                try {
                    $v = trim((string) $rawVal);
                    if ($v !== '') {
                        return \Carbon\Carbon::parse($v);
                    }
                } catch (\Throwable) {}
                return \Carbon\Carbon::parse($fallback);
            };

            $openC = $safeTime($isSat ? ($liveHrs?->saturday_start ?? null) : ($liveHrs?->weekday_start ?? null), $isSat ? '09:00' : '08:00');
            $closeC = $safeTime($isSat ? ($liveHrs?->saturday_end ?? null) : ($liveHrs?->weekday_end ?? null), $isSat ? '18:00' : '19:00');
            $openC = $safeTime($isSat ? ($liveHrs?->saturday_start ?? null) : ($liveHrs?->weekday_start ?? null), $isSat ? '09:00' : '08:00');
            $closeC = $safeTime($isSat ? ($liveHrs?->saturday_end ?? null) : ($liveHrs?->weekday_end ?? null), $isSat ? '18:00' : '19:00');
            $openC = $safeTime($isSat ? ($liveHrs?->saturday_start ?? null) : ($liveHrs?->weekday_start ?? null), $isSat ? '09:00' : '08:00');
            $closeC = $safeTime($isSat ? ($liveHrs?->saturday_end ?? null) : ($liveHrs?->weekday_end ?? null), $isSat ? '18:00' : '19:00');
            $lStartC = $safeTime($liveHrs?->lunch_start ?? $liveHrs?->lunch_break_start ?? null, '12:00');
            $lEndC = $safeTime($liveHrs?->lunch_end ?? $liveHrs?->lunch_break_end ?? null, '13:00');

            $openM = ((int) $openC->format('H')) * 60 + ((int) $openC->format('i'));
            $closeM = ((int) $closeC->format('H')) * 60 + ((int) $closeC->format('i'));
            $lStartM = ((int) $lStartC->format('H')) * 60 + ((int) $lStartC->format('i'));
            $lEndM = ((int) $lEndC->format('H')) * 60 + ((int) $lEndC->format('i'));

            $lStartLabel = $lStartC->format('g:i A');
            $lEndLabel = $lEndC->format('g:i A');
            $openLabel = $openC->format('g:i A');
            $closeLabel = $closeC->format('g:i A');

            $preDent = (bool) preg_match('/(?<![A-Za-z])(dentist|dental|tooth|toothache|cavity|ngipin|gum|extraction|cleaning)(?![A-Za-z])/i', $preAllText);
            $preMed = (bool) preg_match('/(?<![A-Za-z])(physician|doctor|medical|fever|headache|cough|cold|lagnat|sakit|pain|ache|dizzy|nausea|rash|allergy|flu|sore|stomach|vomit|diarrhea|med[[:space:]]*cert|clearance)(?![A-Za-z])/i', $preAllText);
            $preType = (function () use ($preUserMsgs) {
                foreach ($preUserMsgs->reverse() as $um) {
                    $hasD = (bool) preg_match('/(?<![A-Za-z])(dentist|dental|tooth|toothache|tootache|cavity|ngipin|gum|extraction|cleaning)(?![A-Za-z])/i', $um);
                    $hasM = (bool) preg_match('/(?<![A-Za-z])(physician|doctor|medical|fever|headache|cough|cold|lagnat|sakit|pain|ache|dizzy|nausea|rash|allergy|flu|sore|stomach|vomit|diarrhea|med[[:space:]]*cert|clearance)(?![A-Za-z])/i', $um);
                    if ($hasD && ! $hasM) return 'Dentist';
                    if ($hasM && ! $hasD) return 'Physician';
                    if ($hasD && ! $hasM) return 'Dentist';
                    if ($hasM && ! $hasD) return 'Physician';
                    if ($hasD) return 'Dentist';
                }
                return 'Physician';
            })();

            if ($pm >= $lStartM && $pm < $lEndM) {
                return response()->json([
                    'reply' => "Online appointments are unavailable during our clinic's **lunch break ({$lStartLabel} – {$lEndLabel})** at **{$activeCampusName}**—even if the **{$preType}**'s shift spans those hours, the clinic only accommodates **urgent cases at the counter** during lunch. Please choose an available time before **{$lStartLabel}** or from **{$lEndLabel}** onward within the **{$preType}** shift!",
                ]);
            }
            if ($pm < $openM || $pm >= $closeM) {
                return response()->json([
                    'reply' => "That time is outside our **{$activeCampusName}** clinic hours (**{$openLabel} – {$closeLabel}**). Please choose a time within clinic hours and the **{$preType}** schedule!",
                ]);
            $nowCutChk = \Carbon\Carbon::now('Asia/Manila');
            $chCutChk = \App\Models\ClinicHoursSetting::forCampus($activeCampusKey);
            $isSatNowChk = $nowCutChk->isSaturday();
            $todayOpenChk = ! $nowCutChk->isSunday() && ($isSatNowChk ? (bool) ($chCutChk->saturday_open ?? true) : (bool) ($chCutChk->weekday_open ?? true));
            $openTodayChk = \Carbon\Carbon::parse($nowCutChk->toDateString() . ' ' . ($isSatNowChk ? ($chCutChk->saturday_start ?? '09:00') : ($chCutChk->weekday_start ?? '08:00')), 'Asia/Manila');
            $closeTodayChk = \Carbon\Carbon::parse($nowCutChk->toDateString() . ' ' . ($isSatNowChk ? ($chCutChk->saturday_end ?? '18:00') : ($chCutChk->weekday_end ?? '21:00')), 'Asia/Manila');
            $isOffShiftNow = ! $todayOpenChk || $nowCutChk->lt($openTodayChk) || $nowCutChk->gte($closeTodayChk);
            if ($isOffShiftNow) {
                $targetDayChk = $nowCutChk->copy()->startOfDay();
                if (! $todayOpenChk || $nowCutChk->gte($closeTodayChk)) {
                    do {
                        $targetDayChk->addDay();
                    } while ($targetDayChk->isSunday() || ($targetDayChk->isSaturday() ? ! ($chCutChk->saturday_open ?? true) : ! ($chCutChk->weekday_open ?? true)));
                }
                $reqDateChk = $targetDayChk->toDateString();
                if (preg_match('/\btomorrow\b/i', $latestPatientMsg)) {
                    $reqDateChk = $nowCutChk->copy()->addDay()->toDateString();
                } elseif (preg_match('/\btoday\b/i', $latestPatientMsg)) {
                    $reqDateChk = $nowCutChk->toDateString();
                } elseif (preg_match('/\b((?:january|february|march|april|may|june|july|august|september|october|november|december|jan|feb|mar|apr|jun|jul|aug|sep|sept|oct|nov|dec)\.?\s+\d{1,2}(?:,?\s+\d{4})?)\b/i', $latestPatientMsg, $mExactDt)) {
                    try {
                        $cleanDt = preg_replace('/\s+/', ' ', trim(str_replace('.', '', $mExactDt[1])));
                        if (! preg_match('/\b20\d{2}\b/', $cleanDt)) {
                            $cleanDt .= ', ' . ($nowCutChk->month === 12 && str_starts_with(strtolower($cleanDt), 'jan') ? ($nowCutChk->year + 1) : $nowCutChk->year);
                        }
                        $reqDateChk = \Carbon\Carbon::parse($cleanDt, 'Asia/Manila')->toDateString();
                    } catch (\Throwable) {}
                } elseif (in_array($rday, ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'], true)) {
                    $reqDateChk = strtolower($nowCutChk->format('l')) === $rday
                        ? $nowCutChk->toDateString()
                        : $nowCutChk->copy()->next($rday)->toDateString();
                }
                $targetOpenStr = $targetDayChk->isSaturday() ? ($chCutChk->saturday_start ?? '09:00') : ($chCutChk->weekday_start ?? '08:00');
                $targetOpenObj = \Carbon\Carbon::parse($targetDayChk->toDateString() . ' ' . $targetOpenStr, 'Asia/Manila');
                $targetOpenM = ((int) $targetOpenObj->format('H')) * 60 + ((int) $targetOpenObj->format('i'));
                if ($reqDateChk === $targetDayChk->toDateString() && $pm >= $targetOpenM && $pm < ($targetOpenM + 60)) {
                    $origOpenLabel = $targetOpenObj->format('g:i A');
                    $availOffSlots = app(\App\Services\AppointmentAvailability::class)->availableSlots($targetDayChk->toDateString(), null, null, null, $activeCampus ?? 'qc');
                $firstAvailSlot = collect($availOffSlots)->first(fn ($s) => ($s['time'] ?? '') > $targetOpenObj->format('H:i'));
                if (! $firstAvailSlot) {
                    return response()->json([
                        'reply' => "Because you are booking off-shift (current time: **{$nowOutChk->format('g:i A')}**), the first opening hour (**{$origOpenLabel}**) on **{$targetDayChk->format('l, M j, Y')}** is reserved for clinic staff review and no later slots remain available on that date. Please pick another date.",
                    ]);
                }
                $nextHourLabel = $firstAvailSlot['label'];
                    return response()->json([
                        'reply' => "Because you are booking off-shift (current time: **{$nowCutChk->format('g:i A')}**), the first opening hour (**{$origOpenLabel}**) on **{$targetDayChk->format('l, M j, Y')}** is reserved for clinic staff review and is unavailable—so bookings move starting to the next hour (**{$nextHourLabel}**).\n\nWhat is your preferred appointment time on **{$targetDayChk->format('l, M j, Y')}** (from **{$nextHourLabel}** onward)?",
                    ]);
                }
            }
            }
            if (! preg_match('/\\b(today|tomorrow|monday|tuesday|wednesday|thursday|friday|saturday|sunday|january|february|march|april|may|june|july|august|september|october|november|december|jan|feb|mar|apr|jun|jul|aug|sep|sept|oct|nov|dec|\\d{1,2}[\\/-]\\d{1,2})\\b/i', $latestPatientMsg)) {
                foreach ($patientMsgs->slice(0, max(0, $patientMsgs->count() - 1))->reverse() as $prevPatMsg) {
                    $prevPatMsg = (string) $prevPatMsg;
                    if (preg_match('/\\b(monday|tuesday|wednesday|thursday|friday|saturday|sunday)\\b/i', $prevPatMsg, $mPrevDay)) {
                        $rday = strtolower($mPrevDay[1]);
                        break;
                    } elseif (preg_match('/\\b((?:january|february|march|april|may|june|july|august|september|october|november|december|jan|feb|mar|apr|jun|jul|aug|sep|sept|oct|nov|dec)\\.?\\s+\\d{1,2}(?:,?\\s+\\d{4})?)\\b/i', $prevPatMsg, $mPrevDate)) {
                        try {
                            $cleanPrevDate = preg_replace('/\\s+/', ' ', trim(str_replace('.', '', $mPrevDate[1])));
                            if (! preg_match('/\\b20\\d{2}\\b/', $cleanPrevDate)) {
                                $cleanPrevDate .= ', ' . ($nowManila->month === 12 && str_starts_with(strtolower($cleanPrevDate), 'jan') ? ($nowManila->year + 1) : $nowManila->year);
                            }
                            $rday = strtolower(\Carbon\Carbon::parse($cleanPrevDate)->format('l'));
                            break;
                        } catch (\Throwable) {}
                    }
                }
            }

            if ($rday !== '') {
                $nowMnlCheck = \Carbon\Carbon::now('Asia/Manila');
                $todayNameMnl = strtolower($nowMnlCheck->format('l'));
                $minLeadMnl = $nowMnlCheck->copy()->addHour();
            $minLeadMins = ((int) $minLeadMnl->format('H')) * 60 + ((int) $minLeadMnl->format('i'));
            if ($rday === $todayNameMnl && ($minLeadMnl->toDateString() !== $nowMnlCheck->toDateString() || $pm < $minLeadMins)) {
                    return response()->json([
                        'reply' => 'Same-day bookings require at least 1 full hour for clinic staff review (current time: ' . $nowMnlCheck->format('g:i A') . '). ' . ((app(\App\Services\AppointmentAvailability::class)->availableSlots($nowMnlCheck->toDateString(), null, null, null, $activeCampus ?? 'qc')[0]['label'] ?? null) ? 'The next available slot today is ' . app(\App\Services\AppointmentAvailability::class)->availableSlots($nowMnlCheck->toDateString(), null, null, null, $activeCampus ?? 'qc')[0]['label'] . '.' : 'No available slots remain today—please choose another upcoming date.')
                    ]);
                }
                $nowMnlCheck = \Carbon\Carbon::now('Asia/Manila');
                $todayNameMnl = strtolower($nowMnlCheck->format('l'));
                $minLeadMnl = $nowMnlCheck->copy()->addHour();
            $minLeadMins = ((int) $minLeadMnl->format('H')) * 60 + ((int) $minLeadMnl->format('i'));
            if ($rday === $todayNameMnl && ($minLeadMnl->toDateString() !== $nowMnlCheck->toDateString() || $pm < $minLeadMins)) {
                    return response()->json([
                        'reply' => 'Same-day bookings require at least 1 full hour for clinic staff review (current time: ' . $nowMnlCheck->format('g:i A') . '). ' . ((app(\App\Services\AppointmentAvailability::class)->availableSlots($nowMnlCheck->toDateString(), null, null, null, $activeCampus ?? 'qc')[0]['label'] ?? null) ? 'The next available slot today is ' . app(\App\Services\AppointmentAvailability::class)->availableSlots($nowMnlCheck->toDateString(), null, null, null, $activeCampus ?? 'qc')[0]['label'] . '.' : 'No available slots remain today—please choose another upcoming date.')
                    ]);
                }
                $schedLines = collect(explode("\n", $activeCampusContext))
                    ->filter(fn ($line) => str_starts_with(trim($line), '• ' . $preType) && ! str_contains($line, 'Shift ended'));
                foreach ($schedLines as $sLine) {
                    if (str_contains(strtolower($sLine), $rday) && preg_match('/\(Duty:[[:space:]]*([0-9:]+[[:space:]]*[AP]M)[[:space:]]*-[[:space:]]*([0-9:]+[[:space:]]*[AP]M)\)/i', $sLine, $dm)) {
                        $sc = \Carbon\Carbon::parse($dm[1]);
                        $ec = \Carbon\Carbon::parse($dm[2]);
                        $sm = ((int) $sc->format('H')) * 60 + ((int) $sc->format('i'));
                        $em = ((int) $ec->format('H')) * 60 + ((int) $ec->format('i'));
                        if ($pm < $sm || $pm >= $em) {
                            return response()->json([
                                'reply' => "That time is outside our **{$preType}** duty schedule on that day (**{$dm[1]} – {$dm[2]}**; clinic hours: **{$openLabel} – {$closeLabel}**). Which time within **{$dm[1]} – {$dm[2]}** works best for you?",
                            ]);
                        }
                        break;
                    }
                }
            }
        } catch (\Throwable) {}
    }

    $aiReply = '';
        $aiReply = '';
        try {
            $aiReply = (string) $gemini->ask($transcript, $instruction);
    } catch (\Throwable) {
        $aiReply = '';
    }
        $aiReply = trim($aiReply);
                // Explicit name lock: only accept real human names, never symptoms or filler words
        $userMsgs = collect($data['messages'] ?? [])->filter(fn ($m) => ($m['speaker'] ?? '') === 'patient')->pluck('text');
        $detectedName = '';
        $lockedName = '';
        foreach ($userMsgs as $mLine) {
            if (preg_match('/\b(?:my\s+name\s+is|i\s+am|i[\'’]?m|im)\s+([a-zA-Z]{2,}(?:\s+[a-zA-Z]{2,}){0,3})/i', $mLine, $mExplicit)) {
                $cand = ucwords(strtolower(trim($mExplicit[1])));
                if (! preg_match('/\b(and|the|for|with|im|iam|having|feeling|experiencing|suffering|getting|not|cavity|toothache|headache|fever|cough|cold|flu|pain|acting|up|sick|dentist|physician|doctor|nurse|clinic|schedule|appointment|here|booking)\b/i', $cand)) {
                    $lockedName = $cand;
                }
            }
        }
        if ($lockedName !== '') {
            $detectedName = $lockedName;
        }
        if (preg_match('/\b(im|iam|having|feeling|experiencing|suffering|getting|not|cavity|toothache|headache|fever|cough|cold|flu|pain|acting|and|the|for|with|dentist|physician|hello|hi|yes|no|ok|okay|friday|monday|tuesday|wednesday|thursday|saturday|sunday|today|tomorrow)\b/i', (string) ($detectedName ?? ''))) {
            $detectedName = $lockedName;
        }
        $firstName = $detectedName !== '' ? explode(' ', trim($detectedName))[0] : 'there';
        if ($aiReply === '') {
        $activeHours = $activeCampusKey === 'antipolo' ? $antipoloHoursText : $qcHoursText;
        $allMsgs = collect($data['messages']);
        $userMsgs = $allMsgs->where('speaker', 'patient')->map(fn ($m) => trim((string) ($m['content'] ?? $m['text'] ?? '')))->filter()->values();
        $lastBotReply = trim((string) ($allMsgs->where('speaker', 'assistant')->map(fn ($m) => trim((string) ($m['content'] ?? $m['text'] ?? '')))->filter()->last() ?? ''));
        $turnIdx = $userMsgs->count();
        $latestRaw = (string) ($userMsgs->last() ?? '');
        $latestMsg = strtolower($latestRaw);
        $allUserText = $userMsgs->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->implode("\n");
        $idPattern = '/(?<![A-Za-z0-9])[0-9]{2}-(QC|AC)[0-9]{5}(?![A-Za-z0-9])/i';
        $hasId = (bool) preg_match($idPattern, $allUserText, $idFound);
        $validCode = $hasId ? strtoupper($idFound[0]) : '';
        $hasActualSymptoms = (bool) preg_match('/(?<![A-Za-z])(toothache|tootache|toothach|tooth[[:space:]]*ache|cavity|gum|ngipin|pasta|bunot|linis|braces?|fever|fver|headache|headach|migraine|cough|caugh|cold|ubo|sipon|lagnat|sakit|pain|ache|dizzy|hilo|nausea|rash|allergy|flu|sore|stomach|stomache|vomit|diarrhea|injury|wound|sprain|swelling|chills|bp|check-?up|consult(?:ation)?|med[[:space:]]*cert|clearance|extraction|cleaning)(?![A-Za-z])/i', $allUserText);
        $latestDental = (bool) preg_match('/(?<![A-Za-z])(dentist|dental|tooth|toothache|cavity|ngipin|gum|extraction|cleaning)(?![A-Za-z])/i', $latestRaw);
        $latestMedical = (bool) preg_match('/(?<![A-Za-z])(physician|doctor|medical|fever|headache|cough|cold|lagnat|sakit|pain|ache|dizzy|nausea|rash|allergy|flu|sore|stomach|vomit|diarrhea|med[[:space:]]*cert|clearance)(?![A-Za-z])/i', $latestRaw);
        $mentionsDental = $latestDental || (bool) preg_match('/(?<![A-Za-z])(dentist|dental|tooth|toothache|cavity|ngipin|gum|extraction|cleaning)(?![A-Za-z])/i', $allUserText);
        $mentionsMedical = $latestMedical || (bool) preg_match('/(?<![A-Za-z])(physician|doctor|medical|fever|headache|cough|cold|lagnat|sakit|pain|ache|dizzy|nausea|rash|allergy|flu|sore|stomach|vomit|diarrhea|med[[:space:]]*cert|clearance)(?![A-Za-z])/i', $allUserText);
        $pickedOneSpecialist = ($latestDental xor $latestMedical) || ($mentionsDental xor $mentionsMedical) || $hasActualSymptoms;
        $targetType = (function () use ($userMsgs, $latestMedical, $latestDental) {
                if ($latestMedical && ! $latestDental) return 'Physician';
                if ($latestDental && ! $latestMedical) return 'Dentist';
                $joined = $userMsgs->implode(" ");
                $allM = (bool) preg_match('/(?<![A-Za-z])(fever|headache|cough|cold|lagnat|sakit|pain|ache|dizzy|nausea|rash|allergy|flu|sore|stomach|vomit|diarrhea|med|certificate|clearance)(?![A-Za-z])/i', $joined);
                $allD = (bool) preg_match('/(?<![A-Za-z])(tooth|toothache|cavity|ngipin|gum|extraction|cleaning)(?![A-Za-z])/i', $joined);
                if ($allM && ! $allD) return 'Physician';
                if ($allD && ! $allM) return 'Dentist';
                if (preg_match('/(?<![A-Za-z])(dentist|dental)(?![A-Za-z])/i', $joined)) return 'Dentist';
                return 'Physician';
            })();
        $hasTimePicked = (bool) preg_match('/(?<![0-9])([0-9]{1,2}:[0-9]{2}|[0-9]{1,2}[[:space:]]*(am|pm))(?![A-Za-z])/i', $allUserText);
        $mentionedDays = [];
        $schedUserText = preg_replace('/.*\b(clinic\s*hours|open|oras)\b.*/i', '', $allUserText);
        if (preg_match_all('/(?<![A-Za-z])(monday|tuesday|wednesday|thursday|friday|saturday|sunday|tomorrow|today)(?![A-Za-z])/i', $schedUserText, $dayMatches)) {
            $mentionedDays = array_map('strtolower', $dayMatches[1]);
        }
        $cleanSchedules = collect(explode("\n", $activeCampusContext))
            ->map(fn ($line) => trim($line))
            ->filter(fn ($line) => str_starts_with(strtolower($line), '• ' . strtolower($targetType)) && ! str_contains(strtolower($line), 'shift ended'))
            ->values()
            ->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->implode("\n");
        $latestDayInvalid = false;
        if (preg_match('/(?<![A-Za-z])(monday|tuesday|wednesday|thursday|friday|saturday|sunday|tomorrow|today)(?![A-Za-z])/i', $latestRaw, $latDayM)) {
            $latDayWord = strtolower($latDayM[1]);
            $resolvedDayName = $latDayWord === 'today' ? strtolower(\Carbon\Carbon::now('Asia/Manila')->format('l'))
                : ($latDayWord === 'tomorrow' ? strtolower(\Carbon\Carbon::now('Asia/Manila')->addDay()->format('l')) : $latDayWord);
            if ($cleanSchedules !== '' && ! str_contains(strtolower($cleanSchedules), $resolvedDayName)) {
                $latestDayInvalid = true;
            }
        }
        $latestTimeInvalidMsg = '';
        $timeToCheck = '';
        if (preg_match('/(?<![0-9])([0-9]{1,2})(?::([0-9]{2}))?[[:space:]]*(am|pm)(?![A-Za-z])/i', $latestRaw, $ltm)) { $timeToCheck = $ltm[0]; }
        elseif (preg_match_all('/(?<![0-9])([0-9]{1,2})(?::([0-9]{2}))?[[:space:]]*(am|pm)(?![A-Za-z])/i', $allUserText, $atm)) { $timeToCheck = end($atm[0]); }
        if ($timeToCheck !== '') {
            try {
                $normTime = preg_replace('/^([0-9]{1,2})[[:space:]]*(am|pm)$/i', '$1:00 $2', trim($timeToCheck));
                $normTime = preg_replace('/^([0-9]{1,2}:[0-9]{2})[[:space:]]*(am|pm)$/i', '$1 $2', $normTime);
                $pc = \Carbon\Carbon::parse($normTime);
                $pm = ((int) $pc->format('H')) * 60 + ((int) $pc->format('i'));

                $liveHrs = null;
                try { $liveHrs = \Illuminate\Support\Facades\DB::table('clinic_hours_settings')->where('campus', $activeCampusKey === 'antipolo' ? 'antipolo' : 'qc')->first() ?? \Illuminate\Support\Facades\DB::table('clinic_hours_settings')->where('campus', $activeCampusKey === 'antipolo' ? 'ANTIPOLO' : 'QC')->first(); } catch (\Throwable) {}
                $adw = count($mentionedDays) > 0 ? end($mentionedDays) : '';
                $rday = $adw === 'today' ? strtolower(\Carbon\Carbon::now('Asia/Manila')->format('l'))
                    : ($adw === 'tomorrow' ? strtolower(\Carbon\Carbon::now('Asia/Manila')->addDay()->format('l')) : $adw);
                $isSat = $rday === 'saturday';

                $safeTime = function (mixed $rawVal, string $fallback): \Carbon\Carbon {
                    try {
                        $v = trim((string) $rawVal);
                        if ($v !== '') {
                            return \Carbon\Carbon::parse($v);
                        }
                    } catch (\Throwable) {}
                    return \Carbon\Carbon::parse($fallback);
                };

                $openC = $safeTime($isSat ? ($liveHrs?->saturday_start ?? null) : ($liveHrs?->weekday_start ?? null), $isSat ? '09:00' : '08:00');
            $closeC = $safeTime($isSat ? ($liveHrs?->saturday_end ?? null) : ($liveHrs?->weekday_end ?? null), $isSat ? '18:00' : '19:00');
            $openC = $safeTime($isSat ? ($liveHrs?->saturday_start ?? null) : ($liveHrs?->weekday_start ?? null), $isSat ? '09:00' : '08:00');
            $closeC = $safeTime($isSat ? ($liveHrs?->saturday_end ?? null) : ($liveHrs?->weekday_end ?? null), $isSat ? '18:00' : '19:00');
            $openC = $safeTime($isSat ? ($liveHrs?->saturday_start ?? null) : ($liveHrs?->weekday_start ?? null), $isSat ? '09:00' : '08:00');
            $closeC = $safeTime($isSat ? ($liveHrs?->saturday_end ?? null) : ($liveHrs?->weekday_end ?? null), $isSat ? '18:00' : '19:00');
            $lStartC = $safeTime($liveHrs?->lunch_start ?? $liveHrs?->lunch_break_start ?? null, '12:00');
                $lEndC = $safeTime($liveHrs?->lunch_end ?? $liveHrs?->lunch_break_end ?? null, '13:00');

                $openM = ((int) $openC->format('H')) * 60 + ((int) $openC->format('i'));
                $closeM = ((int) $closeC->format('H')) * 60 + ((int) $closeC->format('i'));
                $lStartM = ((int) $lStartC->format('H')) * 60 + ((int) $lStartC->format('i'));
                $lEndM = ((int) $lEndC->format('H')) * 60 + ((int) $lEndC->format('i'));

                $lStartLabel = $lStartC->format('g:i A');
                $lEndLabel = $lEndC->format('g:i A');
                $openLabel = $openC->format('g:i A');
                $closeLabel = $closeC->format('g:i A');

                if ($pm >= $lStartM && $pm < $lEndM) {
                    $latestTimeInvalidMsg = "Online appointments are unavailable during our clinic's **lunch break ({$lStartLabel} – {$lEndLabel})** at **{$activeCampusName}**—even if the **{$targetType}**'s shift spans those hours, the clinic only accommodates **urgent cases at the counter** during lunch, {$firstName}. Please choose an available time before **{$lStartLabel}** or from **{$lEndLabel}** onward within the **{$targetType}** shift!";
                } elseif ($pm < $openM || $pm >= $closeM) {
                    $latestTimeInvalidMsg = "That time is outside our **{$activeCampusName}** clinic hours (**{$openLabel} – {$closeLabel}**), {$firstName}. Could you pick a time within clinic hours and the **{$targetType}** schedule?";
                } elseif ($cleanSchedules !== '' && count($mentionedDays) > 0) {
                    $adw = end($mentionedDays);
                    $rday = $adw === 'today' ? strtolower(\Carbon\Carbon::now('Asia/Manila')->format('l')) : ($adw === 'tomorrow' ? strtolower(\Carbon\Carbon::now('Asia/Manila')->addDay()->format('l')) : $adw);
                    foreach (explode("\n", $cleanSchedules) as $sl) {
                        if (str_contains(strtolower($sl), $rday) && preg_match('/\(Duty:[[:space:]]*([0-9:]+[[:space:]]*[AP]M)[[:space:]]*-[[:space:]]*([0-9:]+[[:space:]]*[AP]M)\)/i', $sl, $dm)) {
                            $sc = \Carbon\Carbon::parse($dm[1]); $ec = \Carbon\Carbon::parse($dm[2]);
                            $sm = ((int) $sc->format('H')) * 60 + ((int) $sc->format('i'));
                            $em = ((int) $ec->format('H')) * 60 + ((int) $ec->format('i'));
                            if ($pm < $sm || $pm >= $em) {
                                $latestTimeInvalidMsg = "That time is outside our **{$targetType}** duty schedule on that day (**{$dm[1]} – {$dm[2]}**; clinic hours: **{$activeHours}**), {$firstName}. Which time within **{$dm[1]} – {$dm[2]}** works best for you?";
                            }
                            break;
                        }
                    }
                }
            } catch (\Throwable) {}
        }
        $hasPickedDateOrTime = ! $latestDayInvalid && $latestTimeInvalidMsg === '' && count($mentionedDays) > 0 && $hasTimePicked;
        $detectedName = '';
        foreach ($userMsgs as $umCheck) {
            if (preg_match('/\b(?:my\s+name\s+is|i\s+am|i[\x27’]?m|im)\s+([a-zA-Z]{2,}(?:\s+[a-zA-Z]{2,}){0,3})/i', $umCheck, $explicitMatch)) {
                $candidate = ucwords(strtolower(trim($explicitMatch[1])));
                if (! preg_match('/\b(and|the|for|with|im|iam|having|feeling|experiencing|suffering|getting|not|cavity|toothache|headache|fever|cough|sick|pain|dentist|physician|here|booking)\b/i', $candidate)) {
                    $detectedName = $candidate;
                }
            }
        }
        foreach ($userMsgs as $um) {
            if (preg_match('/\b(?:my\s+name\s+is|i\s+am|i\x27m|im)\s+([A-Z][a-z]+(?:\s+[A-Z][a-z]+){1,3})/i', $um, $nmPhrase)) {
                $detectedName = trim($nmPhrase[1]);
            }
            $cleanUm = trim((string) preg_replace($idPattern, '', $um), " ,.-");
            if ($cleanUm !== '' && ! preg_match('/[0-9@]/', $cleanUm) && ! preg_match('/(?<![A-Za-z])(book|appointment|check|sched|hour|open|dentist|dental|doctor|physician|medical|tooth|toothache|fever|headache|cough|pain|hello|hi|help|yes|no|today|tomorrow|monday|tuesday|wednesday|thursday|friday|saturday|want|need|with|or|an|a|the|to|for|my|i|am|pm|male|female|single|married|street|brgy|barangay|city|mother|father|guardian|urgent|patient|emergency|student|in|at|on|from|where|qc|antipolo|campus|clinic|switch|whats|what|available|options|list|free|open)(?![A-Za-z])/i', $cleanUm)) {
                $words = preg_split('/\s+/', $cleanUm);
                if (in_array(count($words), [2, 3, 4, 5], true)) {
                    if (str_contains($cleanUm, ',')) {
                        [$last, $first] = array_map('trim', explode(',', $cleanUm, 2));
                        $detectedName = trim("{$first} {$last}");
                    } else {
                        $detectedName = $cleanUm;
                    }
                }
            }
        }
        $firstName = $detectedName !== '' ? explode(' ', $detectedName)[0] : '';
        $pickUnique = function (array $variants) use ($turnIdx, $latestRaw, $lastBotReply): string {
            $count = count($variants);
            $start = abs($turnIdx + crc32($latestRaw)) % $count;
            for ($i = 0; $i < $count; $i++) {
                $candidate = $variants[($start + $i) % $count];
                if ($candidate !== $lastBotReply) return $candidate;
            }
            return $variants[0];
        };
        if (str_contains((string) $lastBotReply, 'Are all of these details correct') && preg_match('/^(yes|yep|yeah|correct|all\\s*good|looks\\s*good|confirm|confirmed|ok|okay|done|proceed|tama|oo|none|nothing|no(\\s+changes?)?|wala|that\\x27?s\\s+all|thank\\s+you|thanks)\\b/i', trim($latestMsg))) {
            $aiReply = "Thank you, {$firstName}! All your confirmed details are locked in. Click **Finish & Fill Form** below to populate your form, complete the optional medical history, and submit!";
        } elseif (preg_match('/(?<![A-Za-z])(where|location|located|address|floor|room|saan|nasaan)(?![A-Za-z])/i', $latestMsg)) {
            $locDetail = $activeCampusKey === 'antipolo'
                ? "at the **Campus Health Services Clinic, World Citi Colleges Antipolo**"
                : "at the **Main Clinic (960 Aurora Blvd., Quezon City), World Citi Colleges Quezon City**";
            $aiReply = "Our **{$activeCampusName}** clinic is located {$locDetail}. Walk-in urgent cases are accommodated directly at the clinic counter, or I can help you book a scheduled visit here!";
        } elseif (str_contains($latestMsg, 'hour') || str_contains($latestMsg, 'open') || str_contains($latestMsg, 'oras')) {
            $aiReply = $pickUnique(["At {$activeCampusName}, our clinic operates **{$activeHours}**. Would you like to schedule a consultation with a Physician or Dentist?", "Our **{$activeCampusName}** clinic hours are **{$activeHours}**. Are you looking to book a medical or dental visit?"]);
        } elseif (! $hasId) {
            $ack = $detectedName !== '' ? "Nice to meet you, {$firstName}! " : "I'd be happy to help you set up your appointment! ";
            $aiReply = $pickUnique(["{$ack}Could you share your **WCC Student ID** (`20-QC00000` or `20-AC00000`)?", "{$ack}What is your **WCC Student ID** (format: `20-QC00000` or `20-AC00000`)?"]);
        } elseif ($detectedName === '') {
            $aiReply = $pickUnique(["Thanks for sharing your WCC Student ID (**{$validCode}**)! May I have your **Full Name** next?", "Got your Student ID (**{$validCode}**), thank you! What is your **Full Name**?"]);
        } elseif (! $hasActualSymptoms && ! $pickedOneSpecialist) {
            $aiReply = $pickUnique(["Thank you, {$firstName}! Would you like to book with a **Physician** (medical) or a **Dentist** (dental), and what symptoms bring you in?", "Got it, {$firstName}! Are you scheduling for a **Physician** or a **Dentist**, and what concern would you like checked?"]);
        } elseif (! $hasActualSymptoms) {
            $aiReply = $pickUnique(["Got it, {$firstName}—we'll set this up for a **{$targetType}**. What specific symptoms or reason for visit should I note?", "Understood, {$firstName} (**{$targetType}**). Could you briefly describe what symptoms or concern brings you in?"]);
        } elseif ($hasActualSymptoms && ! $hasPickedDateOrTime) {
            if ($latestTimeInvalidMsg !== '') {
                $aiReply = $latestTimeInvalidMsg;
            } elseif ($latestDayInvalid) {
                $aiReply = $cleanSchedules !== ''
                    ? "We don't have a **{$targetType}** on duty on that day, {$firstName}. Here are the available **{$targetType}** schedules at **{$activeCampusName}**:\n\n{$cleanSchedules}\n\nWhich of those **dates and times** works best for you?"
                    : "There are no **{$targetType}** shifts scheduled on that day at **{$activeCampusName}**. Could you pick another **date and time**?";
            } elseif (preg_match('/\b(sched|schedule|schedules|available|availability|options|list|slots)\b/i', $latestMsg) && $cleanSchedules !== '') {
                $aiReply = "Here are the upcoming **{$targetType}** schedules at **{$activeCampusName}**:\n\n{$cleanSchedules}\n\nWhich **date and time** works best for you?";
            } elseif (count($mentionedDays) > 0 && ! $hasTimePicked) {
                $aiReply = "Got that day, {$firstName}! What **time** during the shift works best for you?";
            } elseif ($hasTimePicked && count($mentionedDays) === 0) {
                $aiReply = $cleanSchedules !== ''
                    ? "Got that time, {$firstName}! Which of these available **days** works best for you?\n\n{$cleanSchedules}"
                    : "Got that time, {$firstName}! Which **date** would you prefer for your visit?";
            } else {
            $priorMsgsText = $userMsgs->slice(0, -1)->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->implode("\n");
            $priorMed = $priorMsgsText !== '' && (bool) preg_match('/(?<![A-Za-z])(physician|doctor|medical)(?![A-Za-z])/i', $priorMsgsText) && ! (bool) preg_match('/(?<![A-Za-z])(dentist|dental)(?![A-Za-z])/i', $priorMsgsText);
            $priorDent = $priorMsgsText !== '' && (bool) preg_match('/(?<![A-Za-z])(dentist|dental)(?![A-Za-z])/i', $priorMsgsText) && ! (bool) preg_match('/(?<![A-Za-z])(physician|doctor|medical)(?![A-Za-z])/i', $priorMsgsText);
            if (preg_match('/^(having|feeling|experiencing|suffering|getting|not|im|iam|and|the|for|with|cavity|toothache|headache|fever|cough|cold|flu|pain|acting)$/i', trim((string) $firstName))) { $firstName = 'there'; }
            $spiel = "Thanks for sharing that, {$firstName}! ";
            if ($targetType === 'Dentist' && $priorMed) $spiel = "Since your concern is dental-related, a **Dentist** is the right specialist to treat that rather than a Physician—so I've switched your booking to our Dental clinic, {$firstName}! ";
            elseif ($targetType === 'Physician' && $priorDent) $spiel = "Since your concern is medical rather than dental, a **Physician** is the right specialist to check on that—so I've switched your booking to our Medical clinic, {$firstName}! ";
            $liveSchedList = (function () use ($activeCampusKey, $targetType, $allUserText) {
                $rows = \App\Models\ProviderSchedule::withoutGlobalScopes()
                    ->whereNotIn('availability_status', ['unavailable', 'off', 'cancelled'])
                    ->whereDate('scheduled_date', '>=', \App\Support\ClinicTime::now()->toDateString())->orderBy('scheduled_date')
                    ->orderBy('start_time')
                    ->get()->filter(function ($s) {
                $nowC = \App\Support\ClinicTime::now();
                $dStr = $s->scheduled_date ? \Carbon\Carbon::parse($s->scheduled_date)->toDateString() : '';
                if ($dStr === '' || $dStr < $nowC->toDateString()) return false;
                if ($dStr === $nowC->toDateString() && $s->end_time) {
                    $endDt = \App\Support\ClinicTime::parseAppointment($dStr . ' ' . $s->end_time);
                    if ($nowC->greaterThanOrEqualTo($endDt)) return false;
                }
                return true;
            });
                $out = [];
                foreach ($rows as $s) {
                if ($s->scheduled_date && $s->scheduled_date->toDateString() === \App\Support\ClinicTime::now()->toDateString() && $s->end_time) {
                    $endLiveDt = \App\Support\ClinicTime::parseAppointment($s->scheduled_date->toDateString() . ' ' . $s->end_time);
                    if (\App\Support\ClinicTime::now()->greaterThanOrEqualTo($endLiveDt)) continue;
                }
                    $cp = \App\Models\ClinicProvider::withoutGlobalScopes()->find($s->clinic_provider_id);
                    if (! $cp) continue;
                    $cpCamp = strtolower((string) ($cp->campus ?? 'qc'));
                    $cpSpec = strtolower(trim(implode(' ', array_filter([$cp->specialty ?? '', $cp->provider_type ?? '', $cp->role ?? '', $cp->name ?? '']))));
                    $cpNorm = str_contains($cpCamp, "antipolo") || $cpCamp === "ac" ? "ac" : "qc";
                    if ($cpNorm !== $activeCampusKey || ! str_contains($cpSpec, strtolower($targetType))) continue;
                    $doc = $cp->name ?: ('Clinic ' . $targetType);
                    $dayLabel = $s->scheduled_date ? \Carbon\Carbon::parse($s->scheduled_date)->format('l, M d, Y') : 'Scheduled Day';
                    $st = $s->start_time ? \Carbon\Carbon::parse($s->start_time)->format('g:i A') : '';
                    $et = $s->end_time ? \Carbon\Carbon::parse($s->end_time)->format('g:i A') : '';
                    $out[] = "• **{$doc}** — {$dayLabel} ({$st} - {$et})";
                }
                $asksMoreWeeks = (bool) preg_match('/\\b(next\\s+week|other\\s+dates?|more\\s+sched|later|january|following\\s+week|next\\s+month)\\b/i', (string) ($allUserText ?? ''));
            if (! $asksMoreWeeks && count($out) > 2) {
                $nowW = \App\Support\ClinicTime::now();
                $thisWeekEnd = $nowW->copy()->endOfWeek(\Carbon\Carbon::SUNDAY)->toDateString();
                $thisWeekRows = array_values(array_filter($out, function ($line) use ($nowW, $thisWeekEnd) {
                    if (preg_match('/([A-Z][a-z]+,\\s+[A-Z][a-z]+\\s+\\d{1,2},\\s+\\d{4})/', $line, $dm)) {
                        $d = \Carbon\Carbon::parse($dm[1])->toDateString();
                        return $d >= $nowW->toDateString() && $d <= $thisWeekEnd;
                    }
                    return false;
                }));
                if (count($thisWeekRows) > 0) {
                    $out = $thisWeekRows;
                } else {
                    $nextWeekEnd = $nowW->copy()->addWeek()->endOfWeek(\Carbon\Carbon::SUNDAY)->toDateString();
                    $nextWeekRows = array_values(array_filter($out, function ($line) use ($nowW, $nextWeekEnd) {
                        if (preg_match('/([A-Z][a-z]+,\\s+[A-Z][a-z]+\\s+\\d{1,2},\\s+\\d{4})/', $line, $dm)) {
                            $d = \Carbon\Carbon::parse($dm[1])->toDateString();
                            return $d >= $nowW->toDateString() && $d <= $nextWeekEnd;
                        }
                        return false;
                    }));
                    if (count($nextWeekRows) > 0) {
                        $out = $nextWeekRows;
                    }
                }
            }
            return implode("\n", $out);
            })();
            $schedToUse = $cleanSchedules !== '' ? $cleanSchedules : $liveSchedList;
            $aiReply = $schedToUse !== '' ? "{$spiel}Here are the upcoming **{$targetType}** schedules at **{$activeCampusName}**:

{$schedToUse}

Which **date and time** works best for you?" : "{$spiel}There are currently no active **{$targetType}** shifts scheduled at **{$activeCampusName}**. Would you like to switch campus or check the other specialist?";
            }
        } elseif (
            (($hasDob = (bool) preg_match('/(?<![0-9])[0-9]{4}-[0-9]{2}-[0-9]{2}(?![0-9])|(?<![0-9])[0-9]{1,2}\/[0-9]{1,2}\/[0-9]{4}(?![0-9])|(january|february|march|april|may|june|july|august|september|october|november|december)[[:space:]]+[0-9]{1,2},?[[:space:]]+[0-9]{4}/i', $allUserText)) | true)
            && (($hasGen = (bool) preg_match('/(?<![A-Za-z])(male|female)(?![A-Za-z])/i', $allUserText)) | true)
            && (($hasCiv = (bool) preg_match('/(?<![A-Za-z])(single|married|widowed)(?![A-Za-z])/i', $allUserText)) | true)
            && (! $hasDob || ! $hasGen || ! $hasCiv)
        ) {
            $missingBio = [];
            if (! $hasDob) $missingBio[] = '**Date of Birth**';
            if (! $hasGen) $missingBio[] = '**Gender** (Male/Female)';
            if (! $hasCiv) $missingBio[] = '**Civil Status** (Single/Married)';
            $bioList = count($missingBio) > 1
                ? implode(', ', array_slice($missingBio, 0, -1)) . ' and ' . end($missingBio)
                : $missingBio[0];
            $prefixBio = ($hasDob || $hasGen || $hasCiv) ? "Got that, {$firstName}! Could you also share your " : "Noted on your schedule, {$firstName}! Next, could you share your ";
            $aiReply = "{$prefixBio}{$bioList}?";
        } elseif (! preg_match('/(?<![A-Za-z])(BS[A-Z]{1,8}|STEM|ABM|HUMSS|GAS|TVL|Nursing|Accountancy|IT|Computer Science|Tourism|Hospitality|Education)(?![A-Za-z])/i', $allUserText)) {
            $aiReply = $pickUnique(["Thank you, {$firstName}! What is your **Course or Strand** (e.g., BSIT, BSN, STEM, ABM)?", "Got it, {$firstName}. Which **Program, Course, or Strand** are you enrolled in?"]);
        } elseif (
            (($hasMob = (bool) preg_match('/(09[0-9]{9}|\+639[0-9]{9})/', $allUserText)) | true)
            && (($hasEm = (bool) preg_match('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', $allUserText)) | true)
            && (! $hasMob || ! $hasEm)
        ) {
            if (! $hasMob && ! $hasEm) {
                $aiReply = "Thanks, {$firstName}! Could you share your **Mobile Number** (`09XXXXXXXXX`) and **Email Address** so we can send your confirmation?";
            } elseif (! $hasMob) {
                $aiReply = "Got your email, {$firstName}! What is your **Mobile Number** (`09XXXXXXXXX`)?";
            } else {
                $aiReply = "Got your mobile number, {$firstName}! What is your **Email Address** so we can send your confirmation?";
            }
        } elseif (! preg_match('/(?<![A-Za-z])(street|st\.|brgy|barangay|city|quezon|antipolo|manila|pasig|marikina|cainta|taytay|subd|village|ave|road)(?![A-Za-z])/i', $allUserText)) {
            $aiReply = $pickUnique(["Got your phone and email, {$firstName}! What is your current **Home Address**?", "Thanks, {$firstName}! Could you share your complete **Home Address** next?"]);
        } elseif (! (preg_match('/(?<![A-Za-z])(mother|father|guardian|sister|brother|spouse|aunt|uncle|emergency)(?![A-Za-z])/i', $allUserText) && preg_match_all('/(09\d{9}|\+639\d{9})/', $allUserText) >= 2)) {
            $aiReply = $pickUnique(["Last required detail, {$firstName}! Who is your **Emergency Contact** (**Full Name, Relationship**, and **Mobile Number**)?", "One final required item, {$firstName}—please share your **Emergency Contact's Name, Relationship, and Mobile Number**."]);
        } elseif (
            preg_match('/(?<![A-Za-z])(change|update|resched|reschedule|edit|different)[[:space:]]+(the[[:space:]]+|my[[:space:]]+)?(time|date|sched|schedule|day|slot|doctor|dentist|physician|specialist)(?![A-Za-z])/i', $latestMsg)
            || ($hasPickedDateOrTime && preg_match('/(?<![A-Za-z])(dentist|dental|physician|doctor)(?![A-Za-z])/i', $latestMsg))
        ) {
            $aiReply = $cleanSchedules !== ''
                ? "Sure thing, {$firstName}! Here are the available **{$targetType}** schedules at **{$activeCampusName}**:\n\n{$cleanSchedules}\n\nWhich new **date and time** would you like to switch to?"
                : "Sure thing, {$firstName}! What new **date and time** would you like to switch to?";
        } elseif (preg_match('/^(yes|yep|yeah|correct|all\s*good|looks\s*good|confirm|confirmed|ok|okay|done|proceed|tama|oo)\b/i', trim($latestMsg))) {
        } elseif (str_contains((string) collect($data['messages'] ?? [])->filter(fn ($m) => ($m['speaker'] ?? '') === 'assistant')->map(fn ($m) => (string) ($m['content'] ?? $m['text'] ?? ''))->last(), 'Are all of these details correct') && preg_match('/^(yes|yep|yeah|correct|all\\s*good|looks\\s*good|confirm|confirmed|ok|okay|done|proceed|tama|oo|none|nothing|no(\\s+changes?)?|wala|that\\x27?s\\s+all|thank\\s+you|thanks)\\b/i', trim($latestMsg))) {
            $fName = explode(' ', trim($detectedName ?: 'Visitor'))[0];
            $aiReply = "Thank you, {$fName}! All your confirmed details are locked in. Click **Finish & Fill Form** below to populate your form, complete the optional medical history, and submit!";
        } elseif (str_contains((string) collect($data['messages'] ?? [])->filter(fn ($m) => ($m['speaker'] ?? '') === 'assistant')->map(fn ($m) => (string) ($m['content'] ?? $m['text'] ?? ''))->last(), 'Are all of these details correct') && preg_match('/^(yes|yep|yeah|correct|all\\s*good|looks\\s*good|confirm|confirmed|ok|okay|done|proceed|tama|oo|none|nothing|no(\\s+changes?)?|wala|that\\x27?s\\s+all|thank\\s+you|thanks)\\b/i', trim($latestMsg))) {
            $fName = explode(' ', trim($detectedName ?: 'Visitor'))[0];
            $aiReply = "Thank you, {$fName}! All your confirmed details are locked in. Click **Finish & Fill Form** below to populate your form, complete the optional medical history, and submit!";
        } elseif (preg_match('/\\b(bring|face\\s*mask|mask|wear|need\\s+to\\s+bring|requirements?)\\b/i', $latestMsg)) {
            $aiReply = "Before entering the clinic, please **always bring and wear a face mask** and bring your **WCC Student ID**, {$firstName}. Whenever you're ready, tap **Finish & Fill Form** below to populate your form and submit!";
            $revSched = '';
            $allAsstMsgs = collect($data['messages'] ?? [])->filter(fn ($m) => ($m['speaker'] ?? '') === 'assistant')->map(fn ($m) => (string) ($m['content'] ?? $m['text'] ?? ''))->values();
            foreach ($allAsstMsgs->reverse() as $am) {
                if (preg_match('/Great! I have selected \*\*([^*]+)\*\* for your \*\*([^*]+)\*\* appointment\./i', $am, $mSel)) {
                    $revSched = $mSel[1] . ' (' . $mSel[2] . ')';
                    break;
                }
            }
            $revName = $detectedName !== '' ? $detectedName : 'Provided';
            $revReviewLines = array_filter([
                "• **Full Name:** {$revName}",
                "• **Student ID:** {$revId}",
                $revSched !== '' ? "• **Schedule:** {$revSched}" : null,
                "• **Date of Birth:** {$revDob}",
                "• **Gender & Civil Status:** {$revGen}, {$revCiv}",
                "• **Course:** {$revCr}",
                "• **Mobile & Email:** {$revMob} | {$revEm}",
                "• **Address:** " . ($hasAddr ? 'Provided' : 'Not provided'),
                "• **Emergency Contact:** " . ($hasEmg ? 'Provided' : 'Not provided'),
            ]);
            $aiReply = "Before we lock everything in, {$firstName}, please review your details for any typos:\n\n" . implode("\n", $revReviewLines) . "\n\nAre all of these details correct? (Reply **Yes** to confirm, or tell me what to fix.)";
        } else {
            $revId = preg_match('/\b(2\d-[A-Za-z]{2}\d{4,6})\b/i', $allUserText, $rmId) ? strtoupper($rmId[1]) : 'Provided';
            $revDob = preg_match('/(?<![0-9])\d{4}-\d{2}-\d{2}(?![0-9])|(?<![0-9])\d{1,2}\/\d{1,2}\/\d{4}(?![0-9])|(january|february|march|april|may|june|july|august|september|october|november|december)\s+\d{1,2},?\s+\d{4}/i', $allUserText, $rmDob) ? $rmDob[0] : 'Provided';
            $revGen = preg_match('/(?<![A-Za-z])(male|female)(?![A-Za-z])/i', $allUserText, $rmGen) ? ucfirst(strtolower($rmGen[1])) : 'Provided';
            $revCiv = preg_match('/(?<![A-Za-z])(single|married|widowed)(?![A-Za-z])/i', $allUserText, $rmCiv) ? ucfirst(strtolower($rmCiv[1])) : 'Provided';
            $revCr = preg_match('/(?<![A-Za-z])(BS[A-Z]{1,6}|AB[A-Z]{1,5}|BSED|BEED|STEM|ABM|HUMSS|GAS|TVL|ICT|Nursing|Accountancy|IT|Computer Science|Tourism|Hospitality|Education)(?![A-Za-z])/i', $allUserText, $rmCr) ? strtoupper($rmCr[1]) : 'Provided';
            preg_match_all('/(09\d{9}|\+639\d{9})/', $allUserText, $rmMobs);
            $revMob = $rmMobs[1][0] ?? 'Provided';
            $revEm = preg_match('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', $allUserText, $rmEm) ? $rmEm[0] : 'Provided';
            if (preg_match('/\\b(change|corrections?|changes?|updates?|edit|fix)\\b/i', $latestMsg) && str_word_count(trim($latestMsg)) <= 8 && ! preg_match('/(@|09\\d{9}|2\\d-|\\bto\\b)/i', $latestMsg)) {
                $aiReply = "Sure, {$firstName}! Please share the corrected detail (for example, your updated **Full Name**, **Course**, **Mobile Number**, or **Email**), and I'll update your summary right away.";
            } else {
            $isUpdateTurn = (bool) preg_match('/\b(change|update|edit|fix|correct|wrong|instead)\b/i', $latestMsg);
            $hdr = $isUpdateTurn ? "Got it, {$firstName}—I've noted your update! Here is your updated summary:" : "Before we wrap up, {$firstName}, please review the details we've gathered:";
            $aiReply = "{$hdr}\n\n"
                . "• **Name:** {$detectedName}\n"
                . "• **WCC Student ID:** {$revId}\n"
                . "• **Campus & Specialist:** {$activeCampusName} — **{$targetType}**\n"
                . "• **Date of Birth / Gender / Civil Status:** {$revDob} | {$revGen} | {$revCiv}\n"
                . "• **Strand / Course:** {$revCr}\n"
                . "• **Mobile & Email:** {$revMob} | {$revEm}\n\n"
                . "**Clinic Reminder:** Always bring and wear a **face mask** before entering the clinic, and bring your **WCC Student ID**.\n\nAre all of these details correct, or would you like to **update anything** right here before clicking **Finish & Fill Form**?";
            }
        }
    }
        return response()->json(['reply' => $aiReply ?: 'How can I help you with your clinic visit today?']);
    }

        $doc = [
            'first_name' => '', 'middle_name' => '', 'last_name' => '',
            'student_id' => '', 'date_of_birth' => '', 'age' => '',
            'gender' => '', 'civil_status' => '', 'strand_course' => '',
            'phone' => '', 'email' => '', 'address' => '',
            'emergency_contact_name' => '', 'emergency_contact_relationship' => '',
            'emergency_contact_number' => '', 'provider_type' => 'physician',
            'date' => '', 'time' => '', 'should_book_online' => true,
        ];
        $doc = [
            'first_name' => '', 'middle_name' => '', 'last_name' => '',
            'student_id' => '', 'date_of_birth' => '', 'age' => '',
            'gender' => '', 'civil_status' => '', 'strand_course' => '',
            'phone' => '', 'email' => '', 'address' => '',
            'emergency_contact_name' => '', 'emergency_contact_relationship' => '',
            'emergency_contact_number' => '', 'provider_type' => 'physician',
            'date' => '', 'time' => '', 'should_book_online' => true,
        ];
        if (($data['action'] ?? '') === 'summarize') {
        $doc = [
            'first_name' => '', 'middle_name' => '', 'last_name' => '',
            'student_id' => '', 'date_of_birth' => '', 'age' => '',
            'gender' => '', 'civil_status' => '', 'strand_course' => '',
            'phone' => '', 'email' => '', 'address' => '',
            'emergency_contact_name' => '', 'emergency_contact_relationship' => '',
            'emergency_contact_number' => '', 'provider_type' => 'physician',
            'date' => '', 'time' => '', 'should_book_online' => true,
        ];
    $pMsgs = collect($data['messages'] ?? [])
            ->filter(fn ($m) => ($m['speaker'] ?? '') === 'patient')
            ->map(fn ($m) => trim((string) ($m['content'] ?? $m['text'] ?? '')))
            ->filter()
            ->values();
        $aMsgs = collect($data['messages'] ?? [])
            ->filter(fn ($m) => ($m['speaker'] ?? '') === 'assistant')
            ->map(fn ($m) => trim((string) ($m['content'] ?? $m['text'] ?? '')))
            ->filter()
            ->values();

        $allTxt = $pMsgs->implode("\n");
        $doc = [
            'first_name' => '', 'middle_name' => '', 'last_name' => '',
            'student_id' => '', 'date_of_birth' => '', 'age' => '',
            'gender' => '', 'civil_status' => '', 'strand_course' => '',
            'phone' => '', 'email' => '', 'address' => '',
            'emergency_contact_name' => '', 'emergency_contact_relationship' => '',
            'emergency_contact_number' => '', 'provider_type' => 'physician',
            'date' => '', 'time' => '', 'should_book_online' => true,
        ];

        $nonNameRx = '/(?<![A-Za-z])(january|february|march|april|may|june|july|august|september|october|november|december|monday|tuesday|wednesday|thursday|friday|saturday|sunday|tomorrow|today|dentist|dental|physician|doctor|toothache|headache|fever|cough|pain|male|female|single|married|widowed|quezon|antipolo|street|brgy|barangay|city|mother|father|parent|guardian|aunt|uncle|sister|brother|friend|person|spouse|bsit|bsn|bsa|bsba|bsed|beed|stem|abm|humss|gas|tvl|ict|yes|none|nothing|thank|thanks|thats|correction|change|update|lowercase|uppercase|email|address|typo|wrong|fix|schedule|time|slot|confirm|confirmed)(?![A-Za-z])/i';

        foreach ($pMsgs as $cm) {
            $cl = trim((string) preg_replace(['/\b\d{2}-[A-Za-z]{2}\d{4,6}\b/i', '/^(my\s+name\s+is|i\s+am|im|name\s*:|update\s+full\s+name\s+to|change\s+name\s+to)\s+/i'], '', $cm), ' ,-');
            if ($cl === '' || preg_match('/[0-9@]/', $cl) || preg_match($nonNameRx, $cl)) {
                continue;
            }
            $wp = preg_split('/\s+/', $cl);
            if (in_array(count($wp), [2, 3, 4], true)) {
                $doc['first_name'] = $wp[0];
                $doc['last_name'] = $wp[count($wp) - 1];
                $doc['middle_name'] = count($wp) > 2 ? implode(' ', array_slice($wp, 1, -1)) : '';
                break;
            }
        }

        if (preg_match_all('/\b\d{2}-[A-Za-z]{2}\d{4,6}\b/i', $allTxt, $mIds) && ! empty($mIds[0])) {
            $doc['student_id'] = strtoupper((string) end($mIds[0]));
        }
        preg_match_all('/(?:09\d{7,10}|\+639\d{7,10})/', $allTxt, $mMobs);
        if (! empty($mMobs[0][0])) {
            $doc['phone'] = $mMobs[0][0];
        }
        if (count($mMobs[0] ?? []) >= 2) {
            $doc['emergency_contact_number'] = (string) end($mMobs[0]);
        }
        if (preg_match_all('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', $allTxt, $mEmp) && ! empty($mEmp[0])) {
            $doc['email'] = (string) end($mEmp[0]);
        }
        if (preg_match_all('/(?<![A-Za-z])(male|female)(?![A-Za-z])/i', $allTxt, $mGens) && ! empty($mGens[1])) {
            $doc['gender'] = ucfirst(strtolower((string) end($mGens[1])));
        }
        if (preg_match_all('/(?<![A-Za-z])(single|married|widowed)(?![A-Za-z])/i', $allTxt, $mCivs) && ! empty($mCivs[1])) {
            $doc['civil_status'] = ucfirst(strtolower((string) end($mCivs[1])));
        }
        if (preg_match_all('/(?<![A-Za-z])(BS[A-Z]{2,6}|AB[A-Z]{1,5}|BEED|BSED|STEM|ABM|HUMSS|GAS|TVL|ICT)(?![A-Za-z])/i', $allTxt, $mCrs) && ! empty($mCrs[1])) {
            $doc['strand_course'] = strtoupper((string) end($mCrs[1]));
        }
        if (preg_match('/(?<![0-9])(?:\d{4}-\d{2}-\d{2}|(?:0?[1-9]|1[0-2])[\/-](?:0?[1-9]|[12]\d|3[01])[\/-]\d{4}|(?:january|february|march|april|may|june|july|august|september|october|november|december|jan|feb|mar|apr|jun|jul|aug|sep|sept|oct|nov|dec)\.?\s+\d{1,2},?\s+\d{4})/i', $allTxt, $mDob)) {
            try {
                $dobClean = preg_replace('/\s+/', ' ', trim(str_replace('.', '', $mDob[0])));
                $dobObj = \Carbon\Carbon::parse($dobClean);
                $doc['date_of_birth'] = $dobObj->toDateString();
                $doc['age'] = (string) $dobObj->age;
            } catch (\Throwable) {}
        }

        foreach ($pMsgs as $cm) {
            if (preg_match('/(?<![A-Za-z])(street|st\.|brgy|barangay|subd|village|city|manila|quezon|antipolo|marikina|pasig|makati|taguig|caloocan|rizal|cainta|taytay)(?![A-Za-z])/i', $cm) && ! preg_match('/(?:09\d{7,10}|\b\d{2}-\d)/', $cm)) {
                $doc['address'] = trim($cm);
            }
            if (preg_match('/(?<![A-Za-z])(mother|father|parent|guardian|aunt|uncle|sister|brother|sibling|spouse|wife|husband|cousin|friend)(?![A-Za-z])/i', $cm, $mRel)) {
                $doc['emergency_contact_relationship'] = ucfirst(strtolower($mRel[1]));
                $ecClean = trim((string) preg_replace(['/\+?639\d{7,10}/', '/\b09\d{7,10}\b/', '/(?<![A-Za-z])(mother|father|parent|guardian|aunt|uncle|sister|brother|sibling|spouse|wife|husband|cousin|friend)(?![A-Za-z])/i', '/[(),\-|]+/'], ' ', $cm));
                $ecClean = trim((string) preg_replace('/\s+/', ' ', $ecClean));
                if ($ecClean !== '') {
                    $doc['emergency_contact_name'] = $ecClean;
                }
            }
        }
        foreach ($aMsgs->reverse() as $am) {
            if ($doc['date'] === '' && preg_match('/([A-Za-z]+,\s+[A-Za-z]+\s+\d{1,2},\s+\d{4})\s+at\s+(\d{1,2}:\d{2}\s*[AP]M)/i', $am, $mAppt)) {
                try {
                    $doc['date'] = \Carbon\Carbon::parse($mAppt[1])->toDateString();
                    $doc['time'] = \Carbon\Carbon::parse($mAppt[2])->format('H:i');
                } catch (\Throwable) {}
            }
            if (preg_match('/Specialist(?:\s*&\s*(?:Selected\s*)?Schedule)?:[^\n]*?\b(Physician|Dentist)\b/i', $am, $mSp)) {
                $doc['provider_type'] = strtolower($mSp[1]);
            }
            if (preg_match('/(?:Mobile\s*&\s*)?Email(?:\s*Address)?:[^\n]*?([A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,})/i', $am, $mRevEm)) {
                $doc['email'] = strtolower(trim($mRevEm[1]));
            }
            if (preg_match('/Home\s*Address:\s*\*{0,2}([^\n*]+)/i', $am, $mRevAddr)) {
                $doc['address'] = trim($mRevAddr[1]);
            } elseif (preg_match('/for your \*\*(Physician|Dentist)\*\* appointment|switched your (?:appointment request|booking) to a \*\*(Physician|Dentist)\*\*/i', $am, $mSp2)) {
                $doc['provider_type'] = strtolower(($mSp2[1] ?? '') !== '' ? $mSp2[1] : ($mSp2[2] ?? 'physician'));
            }
            if (preg_match('/Full Name:\s*\*{0,2}([^\n*]+)/i', $am, $mFn)) {
                $rawFn = trim($mFn[1]);
                if (str_contains($rawFn, ',')) {
                    [$lnPart, $restPart] = array_map('trim', explode(',', $rawFn, 2));
                    $restWords = preg_split('/\s+/', $restPart, -1, PREG_SPLIT_NO_EMPTY);
                    if ($lnPart !== '' && ! empty($restWords)) {
                        $doc['last_name'] = $lnPart;
                        if (count($restWords) >= 3) {
                            $doc['first_name'] = implode(' ', array_slice($restWords, 0, -1));
                            $doc['middle_name'] = $restWords[count($restWords) - 1];
                        } else {
                            $doc['first_name'] = $restWords[0];
                            $doc['middle_name'] = count($restWords) === 2 ? $restWords[1] : '';
                        }
                    }
                } else {
                    $fnParts = preg_split('/\s+/', $rawFn, -1, PREG_SPLIT_NO_EMPTY);
                    if (count($fnParts) >= 4) {
                        $doc['last_name'] = $fnParts[count($fnParts) - 1];
                        $doc['middle_name'] = $fnParts[count($fnParts) - 2];
                        $doc['first_name'] = implode(' ', array_slice($fnParts, 0, -2));
                    } elseif (count($fnParts) >= 2) {
                        $doc['first_name'] = $fnParts[0];
                        $doc['last_name'] = $fnParts[count($fnParts) - 1];
                        $doc['middle_name'] = count($fnParts) === 3 ? $fnParts[1] : '';
                    }
                }
            }
            if (preg_match('/Student ID:\s*\*{0,2}([A-Za-z0-9\-]+)/i', $am, $mSid)) {
                $doc['student_id'] = strtoupper(trim($mSid[1]));
            }
            if (preg_match('/Course(?:\s*[\/&]\s*Strand)?(?:\s*&\s*Year(?:\s*Level)?)?:\s*\*{0,2}([^\n*]+)/i', $am, $mRevCr)) {
                $doc['strand_course'] = trim($mRevCr[1]);
            }
            if (preg_match('/Date of Birth(?:,\s*Gender\s*&\s*Civil\s*Status)?:\s*\*{0,2}([^\n*|]+)/i', $am, $mRevDob)) {
                try {
                    $dobObj2 = \Carbon\Carbon::parse(trim($mRevDob[1]));
                    $doc['date_of_birth'] = $dobObj2->toDateString();
                    $doc['age'] = (string) $dobObj2->age;
                } catch (\Throwable) {}
            }
            if (preg_match('/Mobile\s*&\s*Email:\s*\*{0,2}(09\d{7,10}|\+639\d{7,10})\s*\|\s*([^\s\n*]+)/i', $am, $mMe)) {
                $doc['phone'] = trim($mMe[1]);
                $doc['email'] = trim($mMe[2]);
            }
            if (preg_match('/Emergency Contact:\s*\*{0,2}([^(\n*]+)\(([^)]+)\)\s*(?:\x{2014}|\x{2013}|-)\s*(09\d{7,10}|\+639\d{7,10})/iu', $am, $mRevEc)) {
                $doc['emergency_contact_name'] = trim($mRevEc[1], ' ,-');
                $doc['emergency_contact_relationship'] = ucfirst(strtolower(trim($mRevEc[2])));
                $doc['emergency_contact_number'] = trim($mRevEc[3]);
            }
            if (str_contains($am, 'Are all of these details correct?') || str_contains($am, 'updated summary:')) {
                break;
            }
        }

        $dentalRegex = '/(?<![A-Za-z])(dentist|dental|tooth|teeth|toothache|ngipin|molar|incisor|canine|wisdom\s+tooth|impacted|cavity|cavities|caries|gum|gums|gingivitis|periodontal|bleeding\s+gum|swollen\s+gum|extraction|bunot|filling|pasta|root\s+canal|crown|brace|braces|orthodontic|retainer|wire|bracket|jaw|tmj|mandible|abscess|mouth\s+ulcer|canker\s+sore|singaw|oral|palate|halitosis|bad\s+breath|sensitive\s+tooth|tooth\s+sensitivity|chipped\s+tooth|broken\s+tooth|knocked\s+out\s+tooth|denture|cleaning|prophylaxis|oral\s+exam)(?![A-Za-z])/i';
        $medicalRegex = '/(?<![A-Za-z])(physician|doctor|medical|fever|lagnat|sinat|headache|migraine|ulo|cough|ubo|cold|colds|sipon|flu|trangkaso|sore\s+throat|tonsil|hoarse|dizzy|dizziness|hilo|vertigo|nausea|vomit|vomiting|suka|stomach|stomachache|abdominal|tiyan|acid|gerd|ulcer|diarrhea|constipation|rash|rashes|allergy|allergic|itch|hives|skin|wound|cut|burn|sprain|fracture|muscle|back\s+pain|chest\s+pain|palpitation|shortness\s+of\s+breath|asthma|hplc|earache|ear\s+pain|eye|pink\s+eye|conjunctivitis|uti|urinary|fatigue|weakness|bp|blood\s+pressure|med\s+cert|medical\s+certificate|physical\s+exam)(?![A-Za-z])/i';

        $specLabel = $doc['provider_type'] === 'dentist' ? 'Dentist' : 'Physician';
        $patientDisplay = trim(implode(' ', array_filter([$doc['first_name'], $doc['middle_name'], $doc['last_name']])));
        if ($patientDisplay === '') {
            $patientDisplay = 'Student';
        }
        $idDisplay = $doc['student_id'] !== '' ? " ({$doc['student_id']})" : '';
        if ($doc['strand_course'] !== '') {
            $crClean = trim((string) preg_replace('/\s*\(?\d+(?:st|nd|rd|th)\s*year\)?/i', '', $doc['strand_course']));
            $resolvedCr = \App\Support\CourseAcronymResolver::resolve($crClean, $activeCampusUpper);
            $doc['strand_course'] = $resolvedCr ?: $crClean;
        }

        $concernLine = '';
        foreach ($aMsgs->reverse() as $am) {
            if (preg_match('/Symptoms(?:\s*\/\s*Reason\s*for\s*Visit)?\s*:\s*\*{0,2}([^\n*]+)/i', $am, $mSym)) {
                $concernLine = trim($mSym[1]);
                break;
            }
        }
        if ($concernLine === '') {
            foreach ($pMsgs as $cm) {
                if (preg_match('/^i\s+want\s+to\s+book\s+an\s+appointment/i', trim($cm))) {
                    continue;
                }
                if (preg_match($medicalRegex, $cm) || preg_match($dentalRegex, $cm)) {
                    $cleanSym = trim((string) preg_replace([
                        '/\b\d{2}-[A-Za-z]{2}\d{4,6}\b/i',
                        '/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/',
                        '/(?:\+?639\d{7,10}|\b09\d{7,10}\b)/',
                    ], '', $cm), ' ,.-');
                    $cleanSym = trim((string) preg_replace('/\s+/', ' ', $cleanSym));
                    if ($cleanSym !== '') {
                        $concernLine = $cleanSym;
                        break;
                    }
                }
            }
        }
        if ($concernLine === '') {
            $concernLine = 'General consultation';
        }
        $schedDisplay = ($doc['date'] !== '' && $doc['time'] !== '')
            ? ' on ' . \Carbon\Carbon::parse($doc['date'])->format('l, M j, Y') . ' at ' . \Carbon\Carbon::parse($doc['time'])->format('g:i A')
            : '';

        foreach ($aMsgs->reverse() as $am) {
            if (preg_match('/Specialist(?:\s*&\s*(?:Selected\s*)?Schedule)?:[^\n]*?\b(Physician|Dentist)\b/i', $am, $mFinalSp)) {
                $doc['provider_type'] = strtolower($mFinalSp[1]);
                break;
            }
        }
        foreach ($aMsgs->reverse() as $am) {
            if (preg_match('/Specialist(?:\s*&\s*(?:Selected\s*)?Schedule)?:[^\n]*?\b(Physician|Dentist)\b/i', $am, $mFinalSp)) {
                $doc['provider_type'] = strtolower($mFinalSp[1]);
                break;
            }
        }
        $recSpec = ucfirst($doc['provider_type']);
        $summary = "• Patient: {$patientDisplay}{$idDisplay}\n"
            . "• Chief Concern: {$concernLine}\n"
            . "• Recommended Specialist: {$recSpec} (Scheduled Visit{$schedDisplay})\n"
            . "• Clinic Reminder: Always bring and wear a face mask before entering the clinic and bring your WCC Student ID.";


    }
        return response()->json(['summary' => $summary, 'smart_appointment' => array_merge($doc, ['has_health_card' => false, 'has_existing_record' => false, 'is_emergency_qr_completion' => false])]);
} catch (\Throwable $ex) { return response()->json(["reply" => "ERR: " . $ex->getMessage() . " @ " . basename($ex->getFile()) . ":" . $ex->getLine()]); }
    return response()->json(['reply' => $aiReply ?? 'How can I help you with your clinic visit today?']);
})->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])->name('patient-check-in.ai-intake');

Route::get('/patient-check-in/live-providers', function () {
    $providers = \App\Models\User::withoutGlobalScopes()
        ->whereIn('role', [\App\Models\User::ROLE_PHYSICIAN, \App\Models\User::ROLE_DENTIST])
        ->where('approval_status', \App\Models\User::APPROVAL_APPROVED)
        ->where('is_active', true)
        ->orderBy('name')
        ->get();
    $cpByUser = \App\Models\ClinicProvider::withoutGlobalScopes()
        ->whereIn('user_id', $providers->pluck('id'))
        ->get()
        ->keyBy('user_id');

    $fmtCampusHrs = function (string $c): string {
        try {
            $h = \App\Models\ClinicHoursSetting::forCampus($c);
            $wd = ($h->weekday_open ?? true)
                ? 'Mon–Fri: ' . \Carbon\Carbon::parse((string) ($h->weekday_start ?? '08:00'))->format('g:i A') . ' - ' . \Carbon\Carbon::parse((string) ($h->weekday_end ?? '17:00'))->format('g:i A')
                : 'Mon–Fri: Closed';
            $sat = ($h->saturday_open ?? true)
                ? 'Sat: ' . \Carbon\Carbon::parse((string) ($h->saturday_start ?? '08:00'))->format('g:i A') . ' - ' . \Carbon\Carbon::parse((string) ($h->saturday_end ?? '12:00'))->format('g:i A')
                : 'Sat: Closed';
            return "{$wd} | {$sat}";
        } catch (\Throwable) {
            return 'Mon–Fri: 8:00 AM - 5:00 PM';
        }
    };
    $liveCampusHrsHeader = json_encode(['qc' => $fmtCampusHrs('qc'), 'antipolo' => $fmtCampusHrs('antipolo')]);

    return response()->json($providers->map(function ($u) use ($cpByUser) {
        $rawCampus = strtoupper(trim((string) ($u->campus ?? 'QC')));
        $cp = $cpByUser->get($u->id);
        return [
            'id' => $u->id,
            'name' => $u->name,
            'role_label' => (($cp?->provider_type ?? $u->role) === 'dentist' ? 'Dentist' : 'Physician'),
            'campus' => in_array($rawCampus, ['AC', 'ANTIPOLO'], true) ? 'Antipolo' : 'QC',
            'in_clinic' => (bool) ($cp?->is_present_in_clinic ?? false),
        ];
    })->values())->header('X-Campus-Hours', (string) $liveCampusHrsHeader);
})->name('patient-check-in.live-providers');

Route::get('/patient-appointments/availability', [PatientCheckInController::class, 'availableSlots'])
    ->middleware('throttle:30,1')
    ->name('patient-appointments.availability');
Route::bind('checkIn', fn ($value) => \App\Models\PatientCheckIn::withoutGlobalScopes()->findOrFail($value));
Route::bind('appointment', fn ($value) => \App\Models\Appointment::withoutGlobalScopes()->findOrFail($value));

Route::get('/patient-visits/{checkIn}', [PatientCheckInController::class, 'status'])
    ->middleware('signed')
    ->name('patient-visits.status');
Route::get('/patient-appointments/{appointment}/manage', [PatientCheckInController::class, 'manageAppointment'])
    ->middleware('signed')
    ->name('patient-appointments.manage');
Route::get('/check-in/{patient}', [PatientCheckInController::class, 'show'])
    ->middleware('signed')
    ->name('check-ins.show');
Route::post('/check-in/{patient}', [PatientCheckInController::class, 'store'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name('check-ins.store');

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
])->group(function () {
    Route::get('/users/{user}/profile-photo', ProfilePhotoController::class)
        ->name('profile-photos.show');

    Route::get('/dashboard', function () {
        $user = request()->user();
        $recentActivity = collect();

        if ($user->isStudent()) {
            return redirect()->route('patient-check-in')->with(
                'status',
                'Student accounts do not have an internal workspace. The public patient check-in form remains available without signing in.',
            );
        }

        if ($user->hasWorkspaceAccess() && $user->isSuperAdmin()) {
            return redirect()->route('super-admin.dashboard');
        }


        $stats = [];
        $pendingCheckIns = collect();
        $todayQueue = collect();
        $recentReschedules = collect();

        if ($user->hasWorkspaceAccess() && ($user->isClinicStaff() || $user->isAdmin())) {
            $clinicStats = [
                'Patients' => Patient::query()->count(),
                "Today's appointments" => ClinicTime::whereBusinessDate(Appointment::query(), 'scheduled_at')->count(),
                'Check-ins to review' => CheckIn::query()->where('status', 'pending')->count(),
                'Active prescriptions' => Prescription::query()->where('status', 'active')->count(),
            ];
            $stats = $user->isAdmin()
                ? [
                    'Patients in clinic records' => $clinicStats['Patients'],
                    "Today's appointments" => $clinicStats["Today's appointments"],
                    'Active queue entries' => ClinicTime::whereBusinessDate(
                        CheckIn::query()->whereIn('status', ['registered', 'in_consultation']),
                        'check_in_date',
                    )->count(),
                    'Student identities' => PatientIdentity::query()->where('identity_type', 'student')->count(),
                    'Verified student identities' => PatientIdentity::query()
                        ->where('identity_type', 'student')
                        ->whereNotNull('identity_verified_at')
                        ->count(),
                    'Verified employee identities' => PatientIdentity::query()
                        ->where('identity_type', 'employee')
                        ->whereNotNull('identity_verified_at')
                        ->count(),
                    'Clinic staff accounts' => User::query()->where('role', User::ROLE_CLINIC_STAFF)->count(),
                ]
                : $clinicStats;
            if ($user->isAdmin()) {
            $recentActivity = \App\Models\WorkspaceClickLog::query()
                ->with('user:id,name,role')
                ->where('campus', strtolower((string) ($user->campus ?: 'qc')))
                ->whereIn('role', [\App\Models\User::ROLE_CLINIC_STAFF, \App\Models\User::ROLE_ADMIN])
                ->where('element_label', '!=', 'Clicked div')
                ->where('element_label', '!=', '')
                ->whereRaw("element_label GLOB '*[^0-9]*'")
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(5)
                ->get();
        }

            if ($user->hasWorkspaceAccess() && ($user->isClinicStaff() || $user->isAdmin())) {
                $pendingCheckIns = CheckIn::query()
                    ->with('patient:id,patient_number,first_name,middle_name,last_name')
                    ->where('status', 'pending')
                    ->latest()
                    ->limit(4)
                    ->get();
                $todayQueue = ClinicTime::whereBusinessDate(
                    CheckIn::query()
                        ->with([
                            'patient:id,patient_number,first_name,middle_name,last_name',
                            'patient.identity',
                        ])
                        ->whereIn('status', ['registered', 'in_consultation']),
                    'check_in_date',
                )
                    ->orderBy('queue_number')
                    ->limit(5)
                    ->get();
                $recentReschedules = AppointmentRescheduleHistory::query()
                    ->with([
                        'appointment.patient:id,patient_number,first_name,middle_name,last_name',
                        'rescheduledBy:id,name',
                    ])
                    ->latest('created_at')
                    ->latest('id')
                    ->limit(5)
                    ->get();
            }
        }
        $estimatedQueueWait = 0;
        $waitingTimeModel = null;
        $waitPredictions = collect();

        if ($user->hasWorkspaceAccess() && ($user->isClinicStaff() || $user->isAdmin())) {
            $lastQueueEntry = ClinicTime::whereBusinessDate(
                CheckIn::query()->whereIn('status', ['registered', 'in_consultation']),
                'check_in_date',
            )
                ->orderByDesc('queue_number')
                ->first();
            $predictor = app(WaitingTimePredictor::class);
            $estimatedQueueWait = $lastQueueEntry === null
                ? 0
                : $predictor->estimateRemainingWait($lastQueueEntry)['wait_minutes'];
            $waitingTimeModel = $predictor->modelSummary();
            $waitPredictions = $todayQueue->filter(fn (CheckIn $checkIn): bool => $checkIn->status === 'registered')
                ->mapWithKeys(fn (CheckIn $checkIn): array => [
                    $checkIn->id => $predictor->estimateRemainingWait($checkIn),
                ]);
        }

        return view('dashboard', [
            'stats' => $stats,
            'pendingCheckIns' => $pendingCheckIns,
            'todayQueue' => $todayQueue,
            'recentReschedules' => $recentReschedules,
            'estimatedQueueWait' => $estimatedQueueWait,
            'waitingTimeModel' => $waitingTimeModel,
            'waitPredictions' => $waitPredictions,
            'notifications' => $user->unreadNotifications()->latest()->limit(5)->get(),
            'recentActivity' => $recentActivity,
        ]);
    })->name('dashboard');

    Route::middleware('role:clinic_staff,admin,physician,dentist')->group(function () {
        Route::get('/patients', Patients::class)->name('patients');
        Route::get('/patients/{patient}', PatientProfile::class)->name('patients.show');
        Route::get('/patients/{patient}/student-clinic-records', StudentClinicRecords::class)->name('student-clinic-records');
        Route::get('/patients/{patient}/qr', PatientQrCodeController::class)->name('patients.qr');
    });

    Route::middleware('role:clinic_staff,admin')->group(function () {
        Route::get('/patient-identities', PatientIdentityTracker::class)->name('patient-identities');
        Route::get('/provider-schedules', \App\Livewire\Admin\ProviderSchedules::class)->name('provider-schedules');

        Route::get('/admin/reports/utilization-export', function (\Illuminate\Http\Request $request) {
            $user = $request->user();
            abort_unless($user && ($user->isAdmin() || $user->isSuperAdmin()), 403);
            $campusUpper = strtoupper(trim((string) ($user->campus ?: 'QC')));
            $isSuper = method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin();

            $appointments = \App\Models\Appointment::withoutGlobalScopes()
                ->with(['patient:id,patient_number,first_name,middle_name,last_name', 'physician:id,name'])
                ->when(! $isSuper, fn ($q) => $q->when(! $isSuperAdmin, function ($q) use ($campusUpper) { $q->where(function ($sub) use ($campusUpper) { $sub->whereRaw('UPPER(COALESCE(campus, ?)) = ?', ['QC', $campusUpper])->orWhereRaw('UPPER(COALESCE(campus, ?)) LIKE ?', ['QC', '%' . $campusUpper . '%']); }); }))
                ->orderByDesc('scheduled_at')
                ->limit(2000)
                ->get();

            $filename = 'wcc-' . strtolower($campusUpper) . '-clinic-utilization-report-' . now('Asia/Manila')->format('Y-m-d') . '.csv';

            return response()->streamDownload(function () use ($appointments, $campusUpper) {
                $out = fopen('php://output', 'wb');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Campus', 'Appointment Code', 'Scheduled Date', 'Scheduled Time', 'Patient Number', 'Student / Patient Name', 'Service / Type', 'Assigned Physician / Dentist', 'Status']);
                foreach ($appointments as $appt) {
                    $dateStr = $appt->scheduled_at ? (' ' . $appt->scheduled_at->format('M j, Y')) : '';
                    $timeStr = $appt->scheduled_at ? (' ' . $appt->scheduled_at->format('g:i A')) : '';
                    fputcsv($out, [
                        strtoupper((string) ($appt->campus ?: $campusUpper)),
                        $appt->appointment_code ?? ('APT-' . $appt->id),
                        $dateStr,
                        $timeStr,
                        $appt->patient?->patient_number ?? 'N/A',
                        $appt->patient?->full_name ?? 'Unknown',
                        $appt->appointment_type ?? '',
                        $appt->physician?->name ?? ($appt->provider ?? 'Unassigned'),
                        ucfirst(str_replace('_', ' ', (string) $appt->status)),
                    ]);
                }
                fclose($out);
            }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
        })->name('admin.reports.utilization');

        Route::get('/admin/reports/students-export', function (\Illuminate\Http\Request $request) {
            $user = $request->user();
            abort_unless($user && ($user->isAdmin() || $user->isSuperAdmin()), 403);
            $campusUpper = strtoupper(trim((string) ($user->campus ?: 'QC')));
            $isSuper = method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin();

            $patients = \App\Models\Patient::withoutGlobalScopes()
                ->withCount(['appointments', 'medicalRecords'])
                ->when(! $isSuper, fn ($q) => $q->where(fn ($c) => $c->whereNull('campus')->orWhere('campus', '')->orWhereRaw('UPPER(TRIM(campus)) = ?', [$campusUpper])))
                ->orderBy('id')
                ->get();

            $filename = 'wcc-' . strtolower($campusUpper) . '-student-health-roster-' . now('Asia/Manila')->format('Y-m-d') . '.csv';

            return response()->streamDownload(function () use ($patients, $campusUpper) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Campus', 'Patient Number', 'Student Number', 'Full Name', 'Program / Course', 'Total Appointments', 'Total Medical Records']);
                foreach ($patients as $pat) {
                    fputcsv($out, [
                        strtoupper((string) ($pat->campus ?: $campusUpper)),
                        $pat->patient_number ?? '',
                        $pat->student_number ?? ($pat->school_id ?? ''),
                        $pat->full_name ?? trim(($pat->first_name ?? '') . ' ' . ($pat->last_name ?? '')),
                        $pat->course ?? ($pat->program ?? ($pat->department ?? 'N/A')),
                        $pat->appointments_count ?? 0,
                        $pat->medical_records_count ?? 0,
                    ]);
                }
                fclose($out);
            }, $filename);
        })->name('admin.reports.students');
        Route::get('/patient-identities/import', StudentIdentityImport::class)->name('patient-identities.import');
        Route::get('/appointments', Appointments::class)->name('appointments');
            Route::get('/medical-supplies', MedicalSupplies::class)->name('medical-supplies');
        Route::get('/prescriptions', Prescriptions::class)->name('prescriptions');
        Route::get('/activity', StaffActivity::class)->name('activity');
        Route::get('/activity/export', StaffActivityExportController::class)->name('activity.export');
        Route::get('/check-ins', CheckIns::class)->name('check-ins.index');
        Route::get('/patient-check-in/qr', [PatientQrCodeController::class, 'publicCheckIn'])
            ->name('patient-check-in.qr');
    });

    Route::get('/physician/consultations', PhysicianConsultations::class)
        ->middleware('role:physician,dentist')
        ->name('physician.consultations');

Route::get('/medical-records', MedicalRecords::class)
    ->middleware('role:admin,clinic_staff,physician,dentist')
    ->name('medical-records');

    Route::middleware('role:super_admin')
        ->prefix('super-admin')
        ->name('super-admin.legacy.')
        ->group(function (): void {
            Route::get('/', Dashboard::class)->name('dashboard');
            Route::get('/accounts', Accounts::class)->name('accounts');
            Route::get('/account-details', AdminUsers::class)->name('account-details');
            Route::get('/monitoring', SystemMonitoring::class)->name('monitoring');
            Route::get('/security', SecurityCenter::class)->name('security');
        });


    // Super Admin Workspace Routes
    Route::prefix('super-admin')->name('super-admin.')->group(function () {
        Route::get('/dashboard', \App\Livewire\SuperAdmin\Dashboard::class)->name('dashboard');
        Route::get('/accounts', \App\Livewire\SuperAdmin\Accounts::class)->name('accounts');
        Route::get('/security', \App\Livewire\SuperAdmin\SecurityCenter::class)->name('security');
        Route::get('/monitoring', \App\Livewire\SuperAdmin\SystemMonitoring::class)->name('monitoring');
        Route::get('/security/export', function (\Illuminate\Http\Request $request) {
            $logs = \App\Models\WorkspaceClickLog::query()->with('user:id,name')->latest()->limit(500)->get();
            return response()->streamDownload(function () use ($logs) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['ID', 'User', 'Role', 'Action', 'Element', 'Page URL', 'Timestamp']);
                foreach ($logs as $log) {
                    fputcsv($out, [$log->id, $log->user?->name ?? 'System', $log->role, $log->action_type, $log->element_label, $log->page_url, $log->created_at]);
                }
                fclose($out);
            }, 'security-audit-log.csv');
        })->name('security.export');
    });

    // Workspace Telemetry, Notifications, AI Assistant & Queue Actions
    Route::post('/workspace/track-click', function (\Illuminate\Http\Request $request) {
        $user = $request->user();
        if ($user) {
            \App\Models\WorkspaceClickLog::query()->create([
                'user_id' => $user->id,
                'role' => $user->role,
                'campus' => $user->campus ?? 'qc',
                'action_type' => (string) $request->input('action_type', 'click'),
                'element_label' => mb_substr((string) $request->input('element_label', 'Element'), 0, 255),
                'page_url' => mb_substr((string) $request->input('page_url', '/dashboard'), 0, 255),
            ]);
        }
        return response()->noContent();
    })->name('workspace.track-click');

    Route::get('/workspace/notifications/feed', function (\Illuminate\Http\Request $request) {
        $user = $request->user();
        if (! $user) {
            return response()->json(['notifications' => [], 'unread_count' => 0]);
        }

        $cacheKey = 'seen_notifs_user_' . $user->id;
        $sessionSeen = (array) $request->session()->get($cacheKey, []);
        if ($request->filled('markNotif')) { $sessionSeen[] = (string) $request->input('markNotif'); $request->session()->put($cacheKey, array_unique($sessionSeen)); }
        $cacheSeen = (array) \Illuminate\Support\Facades\Cache::get($cacheKey, []);
        $seenIds = array_unique(array_merge($sessionSeen, $cacheSeen));

        $rawCampus = strtolower(trim((string) ($user->campus ?? 'qc')));
    $campusUpper = match (true) {
        $rawCampus === '' || str_contains($rawCampus, 'qc') || str_contains($rawCampus, 'quezon') => 'QC',
        str_contains($rawCampus, 'antipolo') => 'ANTIPOLO',
        str_contains($rawCampus, 'cal') => 'CAL',
        default => strtoupper($rawCampus),
    };
    $roleStr = strtolower(trim((string) ($user->role ?? '')));
    $isSuperAdmin = (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) || $roleStr === 'super_admin';
    $isAdmin = ! $isSuperAdmin && ((method_exists($user, 'isAdmin') && $user->isAdmin()) || $roleStr === 'admin');
    $isClinicStaff = ! $isSuperAdmin && ! $isAdmin && ((method_exists($user, 'isClinicStaff') && $user->isClinicStaff()) || in_array($roleStr, ['clinic_staff', 'nurse', 'staff'], true));
    $isPhysician = (method_exists($user, 'isPhysician') && $user->isPhysician())
        || (method_exists($user, 'isDentist') && $user->isDentist())
        || in_array($roleStr, ['physician', 'dentist', 'doctor'], true);

    $checkInClass = class_exists(\App\Models\PatientCheckIn::class)
        ? \App\Models\PatientCheckIn::class
        : \App\Models\CheckIn::class;

    $dbItems = $user->notifications()
        ->latest()
        ->limit(30)
        ->get()
        ->map(function ($n) use ($seenIds, $isSuperAdmin, $isClinicStaff, $isPhysician) {
            $data = (array) ($n->data ?? []);
            $type = (string) $n->type;
            $rawUrl = trim((string) ($data['url'] ?? ''));
            $targetId = $data['highlight'] ?? $data['checkin_id'] ?? $data['check_in_id'] ?? $data['appointment_id'] ?? $data['patient_id'] ?? $data['user_id'] ?? $data['schedule_id'] ?? null;

            if (! $targetId && preg_match('/(?:check-?in|highlightCheckIn|appt|appointment)[#=-](\d+)/i', $rawUrl . ' ' . ($data['message'] ?? ''), $tm)) {
                $targetId = (str_contains(strtolower($tm[0]), 'appt') || str_contains(strtolower($tm[0]), 'appoint') ? 'appt-' : 'check-in-') . $tm[1];
            }

            if ($rawUrl === '' || $rawUrl === '#') {
                $rawUrl = match (true) {
                    str_contains($type, 'CheckIn') || str_contains($type, 'QueueTurn') => ($isClinicStaff || $isSuperAdmin) ? url('/check-ins') : url('/dashboard'),
                    str_contains($type, 'StudentIdentit') => ($isClinicStaff || $isSuperAdmin) ? url('/patient-identities') : url('/dashboard'),
                    str_contains($type, 'AccountProfileChange') || str_contains($type, 'AccountDecision') || str_contains($type, 'StaffPassword') => $isSuperAdmin ? url('/super-admin/accounts') : url('/admin/users'),
                    str_contains($type, 'Appointment') || str_contains($type, 'Consultation') => $isPhysician ? url('/physician/consultations') : ($isClinicStaff ? url('/check-ins') : url('/dashboard')),
                    default => url('/dashboard'),
                };
            }

            $sep = str_contains($rawUrl, '?') ? '&' : '?';
            $hlParam = $targetId ? 'highlight=' . urlencode((string) $targetId) . '&' : '';
            $finalUrl = $rawUrl . $sep . $hlParam . 'markNotif=' . urlencode((string) $n->id);
            $isRead = $n->read_at !== null || in_array((string) $n->id, $seenIds, true);

            return [
                'id' => (string) $n->id,
                'title' => $data['title'] ?? 'Clinic Notification',
                'message' => $data['message'] ?? ($data['body'] ?? ''),
                'url' => $finalUrl,
                'is_read' => $isRead,
                'sort_ts' => $n->created_at?->timestamp ?? 0,
                'created_at' => $n->created_at?->diffForHumans(),
            ];
        });

    $roleItems = collect();
    try {
        if ($isClinicStaff) {
            $checkInClass = class_exists(\App\Models\PatientCheckIn::class)
                ? \App\Models\PatientCheckIn::class
                : \App\Models\CheckIn::class;

            $pendingRows = $checkInClass::withoutGlobalScopes()
                ->whereIn('status', ['pending', 'submitted', 'needs_review', 'pending_review', 'unreviewed', 'waiting'])
                ->where(function ($q) use ($campusUpper) {
                    $q->whereRaw('UPPER(COALESCE(campus, ?)) = ?', ['QC', $campusUpper])
                      ->orWhereRaw('UPPER(COALESCE(campus, ?)) LIKE ?', ['QC', '%' . $campusUpper . '%']);
                })
                ->latest()
                ->limit(15)
                ->get();

            $roleItems = $pendingRows->map(function ($ci) use ($seenIds) {
                $notifId = 'pending-checkin-' . $ci->id;
                $name = trim(($ci->first_name ?? '') . ' ' . ($ci->last_name ?? '')) ?: ($ci->patient?->full_name ?? 'Patient');
                $type = ($ci->visit_type ?? '') === 'online_appointment' ? 'online appointment submission' : 'walk-in check-in submission';
                return [
                    'id' => $notifId,
                    'title' => 'Appointment / Check-In Submission',
                    'message' => "{$name} submitted an {$type} awaiting clinic review.",
                    'url' => url('/check-ins?highlight=check-in-' . $ci->id . '&highlightCheckIn=' . $ci->id . '&markNotif=' . urlencode($notifId) . '#check-in-' . $ci->id),
                    'is_read' => in_array($notifId, $seenIds, true),
                    'sort_ts' => $ci->created_at?->timestamp ?? 0,
                    'created_at' => $ci->created_at?->diffForHumans() ?? 'Just now',
                ];
            });
        } elseif ($isPhysician) {
            $roleItems = \App\Models\Appointment::withoutGlobalScopes()
                ->with('patient:id,first_name,middle_name,last_name,patient_number')
                ->where('physician_user_id', $user->id)
                ->where(function ($q) use ($campusUpper) {
                    $q->whereRaw('UPPER(COALESCE(campus, ?)) = ?', ['QC', $campusUpper])
                      ->orWhereRaw('UPPER(COALESCE(campus, ?)) LIKE ?', ['QC', '%' . $campusUpper . '%']);
                })
                ->whereNotIn('status', ['cancelled', 'completed', 'rejected', 'declined', 'no_show'])
                ->latest()
                ->limit(15)
                ->get()
                ->map(function ($appt) use ($seenIds) {
                    $notifId = 'assigned-appt-' . $appt->id;
                    $patientName = $appt->patient?->full_name ?: 'Student/Patient';
                    $sched = $appt->scheduled_at?->format('M d, Y h:i A') ?? '';
                    return [
                        'id' => $notifId,
                        'title' => 'Assigned Consultation',
                        'message' => "{$patientName} ({$appt->appointment_type}) scheduled on {$sched}.",
                        'url' => url('/physician/consultations?highlight=appt-' . $appt->id . '&markNotif=' . urlencode($notifId)),
                        'is_read' => in_array($notifId, $seenIds, true),
                        'sort_ts' => ($appt->updated_at ?? $appt->created_at)?->timestamp ?? 0,
                        'created_at' => $appt->updated_at?->diffForHumans() ?? $appt->created_at?->diffForHumans() ?? 'Just now',
                    ];
                });
        }
    } catch (\Throwable $e) {
        \Illuminate\Support\Facades\Log::warning('Notification feed scoped query error: ' . $e->getMessage());
    }

    $seenDedupKeys = [];
    $merged = $roleItems->concat($dbItems)
        ->sortByDesc(fn ($item) => (int) ($item['sort_ts'] ?? 0))
        ->filter(function ($item) use (&$seenDedupKeys) {
            $id = (string) ($item['id'] ?? '');
            $url = (string) ($item['url'] ?? '');
            $title = strtolower(trim(str_replace(['(Needs Review)', '(needs review)'], '', (string) ($item['title'] ?? ''))));
            $msg = strtolower(trim((string) ($item['message'] ?? '')));

            $targetKey = '';
            if (preg_match('/(pending-checkin|assigned-appt|check-in|checkin|appt|patient|user)-(\d+)/i', $id . ' ' . $url, $m)) {
                $typeNorm = str_contains(strtolower($m[1]), 'checkin') || str_contains(strtolower($m[1]), 'check-in') ? 'checkin' : (str_contains(strtolower($m[1]), 'appt') ? 'appt' : strtolower($m[1]));
                $targetKey = $typeNorm . ':' . $m[2];
            }
            $textKey = $title . '|' . preg_replace('/\s+/', ' ', $msg);

            if (($targetKey !== '' && isset($seenDedupKeys[$targetKey])) || isset($seenDedupKeys[$textKey])) {
                return false;
            }
            if ($targetKey !== '') {
                $seenDedupKeys[$targetKey] = true;
            }
            $seenDedupKeys[$textKey] = true;
            return true;
        })
        ->take(25)
        ->values();

    $unreadOnly = $merged->where('is_read', false)->count();

        return response()->json([
            'notifications' => $merged,
            'unread_count' => $unreadOnly,
        ]);
    })->name('workspace.notifications.feed');

    Route::post('/workspace/notifications/mark-seen', function (\Illuminate\Http\Request $request) {
        $user = $request->user();
        $id = (string) $request->input('id', '');
        if ($user && $id !== '') {
            $cacheKey = 'seen_notifs_user_' . $user->id;
            $seen = array_unique(array_merge(
                (array) $request->session()->get($cacheKey, []),
                (array) \Illuminate\Support\Facades\Cache::get($cacheKey, [])
            ));
            if (! in_array($id, $seen, true)) {
                $seen[] = $id;
            }
            $request->session()->put($cacheKey, $seen);
            $request->session()->save();
            \Illuminate\Support\Facades\Cache::put($cacheKey, $seen, now('Asia/Manila')->addDays(30));

            if (true) {
                $user->unreadNotifications()->where('id', $id)->get()->markAsRead();
            }
        }
        return response()->json(['ok' => true]);
    })->name('workspace.notifications.mark-seen');

Route::get('/workspace/notifications/verify-target', function (\Illuminate\Http\Request $request) {
    $user = $request->user();
    $url = (string) $request->input('url', '');
    $id = (string) $request->input('id', '');
    $combined = $id . ' ' . $url;
    $checkInClass = class_exists(\App\Models\PatientCheckIn::class)
        ? \App\Models\PatientCheckIn::class
        : \App\Models\CheckIn::class;

    // 1. Direct check-in ID in URL or ID (e.g., pending-checkin-66 or highlight=check-in-66)
    if (preg_match('/(?:pending-checkin|check-in|checkin|highlightCheckIn)[=-](\d+)/i', $combined, $m)) {
        $ci = $checkInClass::withoutGlobalScopes()->find((int) $m[1]);
        if (! $ci) {
            return response()->json(['available' => false, 'title' => 'Notification Expired', 'message' => 'This appointment / check-in submission is no longer available or was removed.']);
        }
        $status = strtolower((string) ($ci->status ?? ''));
        if ($status !== '' && ! in_array($status, ['pending', 'submitted', 'needs_review', 'pending_review', 'unreviewed', 'waiting'], true)) {
            $label = in_array($status, ['rejected', 'declined', 'cancelled'], true) ? 'rejected or cancelled' : 'catered (' . ucfirst(str_replace('_', ' ', $status)) . ')';
            return response()->json(['available' => false, 'title' => 'Submission Already Handled', 'message' => "This appointment / check-in submission has already been {$label} by the clinic team."]);
        }
        return response()->json(['available' => true, 'redirect_url' => url('/check-ins?highlight=check-in-' . $ci->id . '&highlightCheckIn=' . $ci->id . '#check-in-' . $ci->id)]);
    }

    // 2. Direct appointment / consultation ID
    if (preg_match('/(?:assigned-appt|appt|appointment_id)[=-](\d+)/i', $combined, $m)) {
        $appt = \App\Models\Appointment::withoutGlobalScopes()->find((int) $m[1]);
        if (! $appt) {
            return response()->json(['available' => false, 'title' => 'Notification Expired', 'message' => 'This appointment is no longer available or has been removed.']);
        }
        $status = strtolower((string) ($appt->status ?? ''));
        if (in_array($status, ['completed', 'cancelled', 'rejected', 'declined', 'no_show'], true)) {
            $label = in_array($status, ['rejected', 'declined', 'cancelled'], true) ? 'rejected or cancelled' : 'catered (' . ucfirst(str_replace('_', ' ', $status)) . ')';
            return response()->json(['available' => false, 'title' => 'Appointment Already Handled', 'message' => "This appointment has already been {$label}."]);
        }
        return response()->json(['available' => true, 'redirect_url' => url('/physician/consultations?highlight=appt-' . $appt->id)]);
    }

    // 3. Database UUID notification
    if ($user && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id)) {
        $dbNotif = $user->notifications()->where('id', $id)->first();
        if (! $dbNotif) {
            return response()->json(['available' => false, 'title' => 'Notification Expired', 'message' => 'This past notification is no longer available.']);
        }
        $data = (array) ($dbNotif->data ?? []);
        $titleStr = (string) ($data['title'] ?? 'Clinic Notification');
        $msgStr = (string) ($data['message'] ?? ($data['body'] ?? ''));

        // If it's a check-in / appointment submission notification, match by ID or patient name in message
        if (str_contains(strtolower($titleStr . ' ' . $msgStr), 'check-in') || str_contains(strtolower($titleStr . ' ' . $msgStr), 'appointment submission')) {
            $linkedId = $data['checkin_id'] ?? $data['check_in_id'] ?? null;
            $ci = $linkedId ? $checkInClass::withoutGlobalScopes()->find((int) $linkedId) : null;
            if (! $ci && preg_match('/^([A-Za-z0-9 .\-]+?)\s+submitted\s+(?:a|an)\s+/i', trim($msgStr), $nm)) {
                $fullName = trim($nm[1]);
                $ci = $checkInClass::withoutGlobalScopes()
                    ->whereRaw("TRIM(COALESCE(first_name,'') || ' ' || COALESCE(last_name,'')) = ?", [$fullName])
                    ->latest()
                    ->first();
            }
            if ($ci) {
                $status = strtolower((string) ($ci->status ?? ''));
                if ($status === '' || in_array($status, ['pending', 'submitted', 'needs_review', 'pending_review', 'unreviewed', 'waiting'], true)) {
                    return response()->json(['available' => true, 'redirect_url' => url('/check-ins?highlight=check-in-' . $ci->id . '&highlightCheckIn=' . $ci->id . '#check-in-' . $ci->id)]);
                }
                $label = in_array($status, ['rejected', 'declined', 'cancelled'], true) ? 'rejected or cancelled' : 'catered (' . ucfirst(str_replace('_', ' ', $status)) . ')';
                return response()->json(['available' => false, 'title' => 'Submission Already Handled', 'message' => "This appointment submission has already been {$label} by the clinic team."]);
            }
        }

        // Otherwise, any past informational/status notice older than 48h or without an active target is expired
        return response()->json([
            'available' => false,
            'title' => 'Notification Expired',
            'message' => "'{$titleStr}' (" . ($dbNotif->created_at?->diffForHumans() ?? 'past notice') . ") has expired and has no active pending item."
        ]);
    }

    return response()->json(['available' => true]);
})->name('workspace.notifications.verify-target');

    Route::post('/workspace/ai-assistant', function (\Illuminate\Http\Request $request, \App\Services\GeminiService $gemini) {
        $prompt = trim((string) $request->input('message', $request->input('prompt', '')));
        if ($prompt === '') {
            return response()->json(['reply' => 'Hey there! How can I help you with clinic operations today?', 'patient_links' => []]);
        }

        $user = $request->user();
        $isSuperAdmin = $user && method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin();
        $isAdmin = $user && method_exists($user, 'isAdmin') && $user->isAdmin();
        $isPhysician = $user && method_exists($user, 'isPhysician') && $user->isPhysician();
        $isClinicStaff = $user && method_exists($user, 'isClinicStaff') && $user->isClinicStaff();

        $roleLabel = match (true) {
            $isSuperAdmin => 'Super Admin',
            $isAdmin => 'Clinic Admin',
            $isPhysician => 'Physician / Dentist',
            $isClinicStaff => 'Clinic Staff / Nurse',
            default => 'Student / Patient',
        };

        $campus = strtolower((string) ($user?->campus ?: 'qc'));
        $campusLabel = $campus === 'antipolo' ? 'Antipolo Campus' : 'Quezon City (QC) Campus';
        $today = \App\Support\ClinicTime::today()->toDateString();

        if ($user && !$isSuperAdmin && preg_match("/\bemergency\b/i", $prompt)) {
            $cleaned = trim((string) preg_replace("/\b(emergency|patient|time[\s-]?in|log|admit|urgent|now|please|for|a|an|the)\b/i", "", $prompt));
            $cleaned = trim((string) preg_replace("/\s+/", " ", $cleaned));

            $patient = null;
            if ($cleaned !== "") {
                $patient = \App\Models\Patient::query()
                    ->where("patient_number", $cleaned)
                    ->orWhereHas("identity", fn ($q) => $q->where("school_id", $cleaned))
                    ->orWhereRaw("TRIM(CONCAT_WS(\" \", first_name, middle_name, last_name)) LIKE ?", ["%" . $cleaned . "%"])
                    ->orWhereRaw("TRIM(CONCAT_WS(\" \", first_name, last_name)) LIKE ?", ["%" . $cleaned . "%"])
                    ->first();
            }

            $emergencyCountToday = \App\Models\CheckIn::query()
                ->whereDate("check_in_date", $today)
                ->where("visit_type", "emergency")
                ->count() + 1;

            if ($patient) {
                $firstName = $patient->first_name;
                $middleName = $patient->middle_name;
                $lastName = $patient->last_name;
                $displayLabel = trim("$firstName $lastName") . ($patient->patient_number ? " ({$patient->patient_number})" : "");
            } elseif ($cleaned !== "") {
                $parts = preg_split("/\s+/", $cleaned, -1, PREG_SPLIT_NO_EMPTY);
                $firstName = $parts[0] ?? "Emergency";
                $middleName = null;
                $lastName = count($parts) > 1 ? implode(" ", array_slice($parts, 1)) : "Patient";
                $displayLabel = trim("$firstName $lastName");
            } else {
                $firstName = "Emergency";
                $middleName = null;
                $lastName = "Walk-In #" . $emergencyCountToday;
                $displayLabel = "Emergency Walk-In #{$emergencyCountToday}";
            }


            if (! $isAdmin && ! $isClinicStaff) {
                return response()->json([
                    "reply" => "Emergency patient time-in is restricted to **Clinic Staff / Nurses** at the front desk.",
                    "patient_links" => [],
                ]);
            }

            $checkin = \App\Models\CheckIn::create([
                "patient_id" => $patient?->id,
                "campus" => $campus,
                "first_name" => $firstName,
                "middle_name" => $middleName,
                "last_name" => $lastName,
                "visit_type" => "emergency",
                "queue_number" => ((int) \App\Models\CheckIn::query()->whereDate("check_in_date", $today)->max("queue_number")) + 1,
                "symptom_concern" => ["Emergency Triage - Immediate Care"],
                "status" => "in_consultation",
                "check_in_date" => $today,
                "time_in_at" => now("Asia/Manila"),
                "reviewed_by_user_id" => $user?->id,
                "reviewed_at" => now("Asia/Manila"),
            ]);

            $timeFormatted = now("Asia/Manila")->format("g:i A");
            $checkinsUrl = \Illuminate\Support\Facades\Route::has("check-ins") ? route("check-ins") : url("/check-ins");

            return response()->json([
                "reply" => "**Emergency Time-In Recorded** for **{$displayLabel}** on **{$campusLabel}** at **{$timeFormatted}** (in consultation). No patient form was required — proceed with immediate care and complete their details later in Patient Check-Ins.",
                "patient_links" => [
                    [
                        "id" => "em-checkin-" . $checkin->id,
                        "name" => "Open Patient Check-Ins & Queue",
                        "url" => $checkinsUrl,
                    ],
                ],
            ]);
        $timeMgmtUrl = \Illuminate\Support\Facades\Route::has('dashboard') ? route('dashboard') . '#clinic-counter-log-section' : url('/dashboard#clinic-counter-log-section');
        array_unshift($patientLinks, ['id' => 'emerg-time-mgmt', 'name' => 'Open Time In & Out Management', 'url' => $timeMgmtUrl]);
        }

        $totalPatients = \App\Models\Patient::query()->count();
        $todayQueueCount = \App\Models\CheckIn::query()->whereDate('created_at', $today)->count();
        $activeInsideCount = \App\Models\CheckIn::query()
            ->whereDate('created_at', $today)
            ->whereNotNull('time_in_at')
            ->whereNull('time_out_at')
            ->count();
        $todayApptsCount = \App\Models\Appointment::query()->whereDate('scheduled_at', $today)->count();

        $lowStockList = \App\Models\MedicalSupply::query()
            ->where('is_active', true)
            ->whereColumn('quantity_on_hand', '<=', 'reorder_level')
            ->get(['name', 'quantity_on_hand', 'reorder_level'])
            ->map(fn ($s) => "{$s->name} ({$s->quantity_on_hand}/{$s->reorder_level})")
            ->implode(', ');

        $userCampusUpper = strtoupper(trim((string) ($user?->campus ?: 'QC')));

        if ($isPhysician && $user) {
            $pWeekStart = \App\Support\ClinicTime::today()->copy()->startOfWeek()->startOfDay();
            $pWeekEnd = \App\Support\ClinicTime::today()->copy()->endOfWeek()->endOfDay();
            $pWeekLabel = $pWeekStart->format('M d') . ' – ' . $pWeekEnd->format('M d, Y');

            $pWeeklyQ = \App\Models\Appointment::query()
                ->where('physician_user_id', $user->id)
                ->whereRaw('UPPER(COALESCE(campus, ?)) = ?', ['QC', $userCampusUpper])
                ->where('status', '!=', 'cancelled')
                ->whereBetween('scheduled_at', [$pWeekStart, $pWeekEnd]);

            $pWeeklyAssigned = (clone $pWeeklyQ)->count();
            $pWeeklyCatered = (clone $pWeeklyQ)->where('status', 'completed')->count();
            $pWeeklyPending = max(0, $pWeeklyAssigned - $pWeeklyCatered);
            $pRate = $pWeeklyAssigned > 0 ? (int) round(($pWeeklyCatered / $pWeeklyAssigned) * 100) : 0;

            if (preg_match('/\b(weekly|catered|catred|cater|treated|finished|workload|completed)\b/i', $prompt)) {
                $cateredAppts = (clone $pWeeklyQ)
                    ->with('patient:id,first_name,middle_name,last_name,patient_number')
                    ->where('status', 'completed')
                    ->orderByDesc('updated_at')
                    ->limit(10)
                    ->get();

                $cateredDetails = $cateredAppts->isEmpty()
                    ? "\n• No students have been marked completed/catered yet this week."
                    : "\n\n**Catered Students This Week:**\n" . $cateredAppts->map(function ($a) {
                        $pName = $a->patient?->full_name ?? 'Student';
                        $pNo = $a->patient?->patient_number ?? '';
                        $when = $a->scheduled_at?->format('D, M d · h:i A') ?? '';
                        return "• **{$pName}**" . ($pNo !== '' ? " ({$pNo})" : '') . " — {$a->appointment_type} ({$when})";
                    })->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->implode("\n");

                $links = [
                    ['id' => 'phys-pat', 'name' => 'Open Patient Health Records', 'url' => route('patients') . '?ai_focus=main-section'],
                    ['id' => 'phys-cons', 'name' => 'Open Assigned Consultations', 'url' => route('physician.consultations') . '?ai_focus=main-section'],
                ];

                return response()->json([
                    'reply' => "**Weekly Catered Summary ({$pWeekLabel} — {$campusLabel})**\n"
                        . "• **Assigned This Week:** {$pWeeklyAssigned} student(s)\n"
                        . "• **Catered / Completed:** {$pWeeklyCatered} ({$pRate}% completion rate)\n"
                        . "• **Pending in Queue:** {$pWeeklyPending} remaining"
                        . $cateredDetails,
                    'patient_links' => $links,
                ]);
            }

            if (preg_match('/\b(duty|schedule|schedules|shift|shifts)\b/i', $prompt)) {
                $pMyShifts = \App\Models\ProviderSchedule::query()
                    ->with('clinicProvider')
                    ->whereHas('clinicProvider', fn ($q) => $q->where('user_id', $user->id)->whereRaw('UPPER(COALESCE(campus, ?)) = ?', ['QC', $userCampusUpper]))
                    ->whereBetween('scheduled_date', [$today, \App\Support\ClinicTime::today()->addDays(14)->toDateString()])
                    ->orderBy('scheduled_date')
                    ->orderBy('start_time')
                    ->get();

                $shiftLines = $pMyShifts->isEmpty()
                    ? "No duty shifts have been assigned to your account on **{$campusLabel}** for the next 14 days yet."
                    : $pMyShifts->map(fn ($s) => "• **{$s->scheduled_date?->format('D, M d, Y')}**: " . substr((string)$s->start_time, 0, 5) . " – " . substr((string)$s->end_time, 0, 5) . " (" . ucfirst((string) ($s->availability_status ?: 'Available')) . ")")->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->implode("\n");

                return response()->json([
                    'reply' => "**Your Admin-Set Duty Schedule ({$campusLabel})**\n{$shiftLines}",
                    'patient_links' => [
                        ['id' => 'phys-sched', 'name' => 'View Full Duty Schedule on Overview', 'url' => route('dashboard') . '?ai_focus=main-section'],
                    ],
                ]);
            }

            if (preg_match('/\b(assigned|consultation|consultations|queue|today)\b/i', $prompt) && ! preg_match('/\b(search|find|lookup|look up|who is|student record|health record)\b/i', $prompt)) {
                $pTodayList = \App\Models\Appointment::query()
                    ->with('patient:id,first_name,middle_name,last_name,patient_number')
                    ->where('physician_user_id', $user->id)
                    ->whereRaw('UPPER(COALESCE(campus, ?)) = ?', ['QC', $userCampusUpper])
                    ->whereNotIn('status', ['cancelled', 'completed'])
                    ->orderBy('scheduled_at')
                    ->limit(10)
                    ->get();

                $queueLines = $pTodayList->isEmpty()
                    ? "You currently have **0 active consultations** assigned in your **{$campusLabel}** queue."
                    : $pTodayList->map(fn ($a) => "• **" . ($a->patient?->full_name ?? 'Student') . "** ({$a->appointment_type}) — " . ($a->scheduled_at?->format('D, M d · h:i A') ?? ''))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->implode("\n");

                return response()->json([
                    'reply' => "**Active Assigned Consultations ({$campusLabel})**\n{$queueLines}",
                    'patient_links' => [
                        ['id' => 'phys-q', 'name' => 'Open Assigned Consultations', 'url' => route('physician.consultations') . '?ai_focus=main-section'],
                    ],
                ]);
            }

            if (preg_match('/\b(how do i search|search a student|health record|patient record)\b/i', $prompt)) {
                return response()->json([
                    'reply' => "To look up a student's **WCC School Health Examination Card** or **Medical Treatment Record** on **{$campusLabel}**, either type the student's **name or Student ID** right here in this chat, or open **Patient records** from your sidebar.",
                    'patient_links' => [
                        ['id' => 'phys-pat', 'name' => 'Open Patient Records', 'url' => route('patients') . '?ai_focus=main-section'],
                    ],
                ]);
            }
        }

        if ($isPhysician && $user) {
            $pWeekStart = \App\Support\ClinicTime::today()->copy()->startOfWeek()->startOfDay();
            $pWeekEnd = \App\Support\ClinicTime::today()->copy()->endOfWeek()->endOfDay();
            $pWeekLabel = $pWeekStart->format('M d') . ' – ' . $pWeekEnd->format('M d, Y');

            $pWeeklyQ = \App\Models\Appointment::query()
                ->where('physician_user_id', $user->id)
                ->whereRaw('UPPER(COALESCE(campus, ?)) = ?', ['QC', $userCampusUpper])
                ->where('status', '!=', 'cancelled')
                ->whereBetween('scheduled_at', [$pWeekStart, $pWeekEnd]);

            $pWeeklyAssigned = (clone $pWeeklyQ)->count();
            $pWeeklyCatered = (clone $pWeeklyQ)->where('status', 'completed')->count();
            $pWeeklyPending = max(0, $pWeeklyAssigned - $pWeeklyCatered);
            $pRate = $pWeeklyAssigned > 0 ? (int) round(($pWeeklyCatered / $pWeeklyAssigned) * 100) : 0;

            if (preg_match('/\b(weekly|catered|workload|completed)\b/i', $prompt)) {
                return response()->json([
                    'reply' => "**Weekly Catered Summary ({$pWeekLabel} — {$campusLabel})**\n"
                        . "• **Assigned This Week:** {$pWeeklyAssigned} student(s)\n"
                        . "• **Catered / Completed:** {$pWeeklyCatered} ({$pRate}% completion rate)\n"
                        . "• **Pending in Queue:** {$pWeeklyPending} remaining\n\n"
                        . ($pWeeklyAssigned === 0
                            ? "You have no assigned consultations recorded for {$campusLabel} this week yet."
                            : "Open **Overview** for your visual workload summary or **Assigned Consultations** to record SOAP notes."),
                    'patient_links' => [
                        ['id' => 'phys-ov', 'name' => 'Open Overview & Weekly Summary', 'url' => route('dashboard') . '?ai_focus=main-section'],
                        ['id' => 'phys-cons', 'name' => 'Open Assigned Consultations', 'url' => route('physician.consultations') . '?ai_focus=main-section'],
                    ],
                ]);
            }

            if (preg_match('/\b(duty|schedule|schedules|shift|shifts)\b/i', $prompt)) {
                $pMyShifts = \App\Models\ProviderSchedule::query()
                    ->with('clinicProvider')
                    ->whereHas('clinicProvider', fn ($q) => $q->where('user_id', $user->id)->whereRaw('UPPER(COALESCE(campus, ?)) = ?', ['QC', $userCampusUpper]))
                    ->whereBetween('scheduled_date', [$today, \App\Support\ClinicTime::today()->addDays(14)->toDateString()])
                    ->orderBy('scheduled_date')
                    ->orderBy('start_time')
                    ->get();

                $shiftLines = $pMyShifts->isEmpty()
                    ? "No duty shifts have been assigned to your account on **{$campusLabel}** for the next 14 days yet."
                    : $pMyShifts->map(fn ($s) => "• **{$s->scheduled_date?->format('D, M d, Y')}**: " . substr((string)$s->start_time, 0, 5) . " – " . substr((string)$s->end_time, 0, 5) . " (" . ucfirst((string) ($s->availability_status ?: 'Available')) . ")")->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->implode("\n");

                return response()->json([
                    'reply' => "**Your Admin-Set Duty Schedule ({$campusLabel})**\n{$shiftLines}",
                    'patient_links' => [
                        ['id' => 'phys-sched', 'name' => 'View Full Duty Schedule on Overview', 'url' => route('dashboard') . '?ai_focus=main-section'],
                    ],
                ]);
            }

            if (preg_match('/\b(assigned|consultation|consultations|queue|today)\b/i', $prompt) && ! preg_match('/\b(search|find|lookup|look up|who is|student record|health record)\b/i', $prompt)) {
                $pTodayList = \App\Models\Appointment::query()
                    ->with('patient:id,first_name,middle_name,last_name,patient_number')
                    ->where('physician_user_id', $user->id)
                    ->whereRaw('UPPER(COALESCE(campus, ?)) = ?', ['QC', $userCampusUpper])
                    ->whereNotIn('status', ['cancelled', 'completed'])
                    ->orderBy('scheduled_at')
                    ->limit(10)
                    ->get();

                $queueLines = $pTodayList->isEmpty()
                    ? "You currently have **0 active consultations** assigned in your **{$campusLabel}** queue."
                    : $pTodayList->map(fn ($a) => "• **" . ($a->patient?->full_name ?? 'Student') . "** ({$a->appointment_type}) — " . ($a->scheduled_at?->format('D, M d · h:i A') ?? ''))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->implode("\n");

                return response()->json([
                    'reply' => "**Active Assigned Consultations ({$campusLabel})**\n{$queueLines}",
                    'patient_links' => [
                        ['id' => 'phys-q', 'name' => 'Open Assigned Consultations', 'url' => route('physician.consultations') . '?ai_focus=main-section'],
                    ],
                ]);
            }

            if (preg_match('/\b(how do i search|search a student|health record|patient record)\b/i', $prompt)) {
                return response()->json([
                    'reply' => "To look up a student's **WCC School Health Examination Card** or **Medical Treatment Record** on **{$campusLabel}**, either type the student's **name or Student ID** right here in this chat, or open **Patient records** from your sidebar.",
                    'patient_links' => [
                        ['id' => 'phys-pat', 'name' => 'Open Patient Records', 'url' => route('patients') . '?ai_focus=main-section'],
                    ],
                ]);
            }
        }
        $scheduleRows = \App\Models\ProviderSchedule::query()
            ->with('clinicProvider')
            ->whereDate('scheduled_date', '>=', $today)
            ->orderBy('scheduled_date')
            ->limit(15)
            ->get();
        $providerIds = $scheduleRows->pluck('user_id')->filter()->unique();
        $providerMap = $providerIds->isNotEmpty()
            ? \App\Models\User::query()->whereIn('id', $providerIds)->pluck('name', 'id')
            : collect();
        $schedulesText = $scheduleRows->map(function ($s) use ($providerMap) {
            $name = $s->clinicProvider?->name ?? $s->provider_name ?? $providerMap->get($s->user_id) ?? 'Clinic Provider';
            return "{$name} on {$s->scheduled_date} ({$s->start_time}–{$s->end_time}, status: {$s->availability_status})";
        })->implode('; ');

        $allowedRoutes = [];
        $regRoute = function (string $label, string $routeName, string $desc) use (&$allowedRoutes) {
            try {
                if (\Illuminate\Support\Facades\Route::has($routeName)) {
                    $url = route($routeName);
                    $sep = str_contains($url, '?') ? '&' : '?';
                    $allowedRoutes[] = ['label' => $label, 'url' => "{$url}{$sep}ai_focus=main-section", 'desc' => $desc];
                }
            } catch (\Throwable $e) {
            }
        };

        if ($isSuperAdmin) {
            $regRoute('Super Admin Overview', 'super-admin.dashboard', 'System-wide overview and analytics');
            $regRoute('Accounts & Profile Approvals', 'super-admin.accounts', 'Approve accounts & accept profile changes for nurses, staff, admins, providers');
            $regRoute('Security Center', 'super-admin.security', 'Security logs and failed login monitoring');
            $regRoute('System Monitoring & Database', 'super-admin.monitoring', 'Database health and system monitoring');
        } elseif ($isAdmin) {
            $regRoute('Clinic Overview & Analytics', 'dashboard', 'Campus overview, 12-day forecast, 6-month records, and recent activity');
            $regRoute('Student Identities & Records', 'patient-identities', 'Student records, imported campus rosters, and student school IDs');
            $regRoute('Provider Schedules', 'provider-schedules', 'Doctor and dentist duty schedules');
            $regRoute('Staff Activity Audit Log', 'activity', 'Full audited log of staff and admin workspace actions');
        } elseif ($isPhysician) {
            $regRoute('Overview & Duty Schedule', 'dashboard', 'Physician/Dentist overview, weekly catered summary, and Admin-set duty schedule');
            $regRoute('Assigned Consultations', 'physician.consultations', 'Assigned student consultations and clinical SOAP note recording');
            $regRoute('Patient Health Records', 'patients', 'Student & patient WCC School Health Examination Cards and Medical Treatment Records');
        } elseif ($isClinicStaff) {
            $regRoute('Clinic Overview', 'dashboard', 'Clinic overview');
            $regRoute('Check-Ins & Queue', 'check-ins', 'Live patient check-ins and queue');
            $regRoute('Appointments', 'appointments', 'Scheduled patient appointments');
            $regRoute('Patient & Student Clinic Records', 'patients', 'Student and patient clinical profiles');
            $regRoute('Student Identities', 'patient-identities', 'Student school IDs and rosters');
            $regRoute('Medical Supplies', 'medical-supplies', 'Supply stock levels and reorder alerts');
        }
        if (preg_match('/\\b(how\\s+(do\\s+i|to|can\\s+i|should\\s+i)|steps\\s+to|guide\\s+(for|to))\\b/i', $prompt) && ! $hasStudentIdDigits) {
            if (preg_match('/\\b(student\\s*identit|roster|csv|upload\\s*student|search\\s*student)\\b/i', $prompt) && ($isAdmin || $isClinicStaff)) {
                $rUrl = \Illuminate\Support\Facades\Route::has('patient-identities') ? route('patient-identities') . '?ai_focus=main-section' : url('/patient-identities');
                return response()->json([
                    'reply' => "To search or manage **Student Identities** on **{$campusLabel}**:\n\n1. Open **Student Identities & Roster** using the button below.\n2. Type the student's **WCC Student ID** (e.g., `24-QC00000`) or **Full Name** in the search bar at the top of the roster.\n3. You can also import updated student lists via CSV or edit individual student records directly on that page.",
                    'patient_links' => [['id' => 'dir-roster', 'name' => 'Open Student Identities & Roster', 'url' => $rUrl]],
                ]);
            }
            $dirLines = collect($allowedRoutes)->map(fn ($r) => "• **{$r['label']}** — {$r['desc']}")->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->implode("\n");
            $dirLinks = collect($allowedRoutes)->map(fn ($r, $idx) => ['id' => 'dir-' . $idx, 'name' => 'Open ' . $r['label'], 'url' => $r['url']])->values()->all();
            return response()->json([
                'reply' => $dirLines !== '' ? "Here are the modules available for your **{$roleLabel}** role on **{$campusLabel}** where you can perform that task:\n\n{$dirLines}" : "Please use your workspace sidebar to navigate your permitted modules.",
                'patient_links' => $dirLinks,
            ]);
        }
        if (preg_match('/\\b(how\\s+(do\\s+i|to|can\\s+i|should\\s+i)|steps\\s+to|guide\\s+(for|to))\\b/i', $prompt) && ! $hasStudentIdDigits) {
            if (preg_match('/\\b(student\\s*identit|roster|csv|upload\\s*student|search\\s*student)\\b/i', $prompt) && ($isAdmin || $isClinicStaff)) {
                $rUrl = \Illuminate\Support\Facades\Route::has('patient-identities') ? route('patient-identities') . '?ai_focus=main-section' : url('/patient-identities');
                return response()->json([
                    'reply' => "To search or manage **Student Identities** on **{$campusLabel}**:\n\n1. Open **Student Identities & Roster** using the button below.\n2. Type the student's **WCC Student ID** (e.g., `24-QC00000`) or **Full Name** in the search bar at the top of the roster.\n3. You can also import updated student lists via CSV or edit individual student records directly on that page.",
                    'patient_links' => [['id' => 'dir-roster', 'name' => 'Open Student Identities & Roster', 'url' => $rUrl]],
                ]);
            }
            $dirLines = collect($allowedRoutes)->map(fn ($r) => "• **{$r['label']}** — {$r['desc']}")->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->implode("\n");
            $dirLinks = collect($allowedRoutes)->map(fn ($r, $idx) => ['id' => 'dir-' . $idx, 'name' => 'Open ' . $r['label'], 'url' => $r['url']])->values()->all();
            return response()->json([
                'reply' => $dirLines !== '' ? "Here are the modules available for your **{$roleLabel}** role on **{$campusLabel}** where you can perform that task:\n\n{$dirLines}" : "Please use your workspace sidebar to navigate your permitted modules.",
                'patient_links' => $dirLinks,
            ]);
        }
        if ($isSuperAdmin && ($isSummaryOrLookup || $hasStudentIdDigits)) {
            return response()->json([
                'reply' => 'As **Super Admin**, your workspace scope is restricted to account approvals, staff/provider profiles, security logs, and system monitoring. Student and patient medical summaries are restricted to authorized **Clinic Admin**, **Clinic Staff**, and assigned **Physicians / Dentists**.',
                'patient_links' => [],
            ]);
        }
        if (preg_match('/\b(where\s+(is|are|do\s+i|should\s+i|can\s+i)|directory|directories|navigate|which\s+page|go\s+to)\b/i', $prompt) && ! $hasStudentIdDigits) {
            $dirLines = collect($allowedRoutes)->map(fn ($r) => "• **{$r['label']}** — {$r['desc']}")->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->implode("\n");
            $dirLinks = collect($allowedRoutes)->map(fn ($r, $idx) => ['id' => 'dir-' . $idx, 'name' => 'Open ' . $r['label'], 'url' => $r['url']])->values()->all();
            if (($isAdmin || $isClinicStaff) && \Illuminate\Support\Facades\Route::has('dashboard')) {
                array_unshift($dirLinks, ['id' => 'dir-time', 'name' => 'Open Time In & Out Management', 'url' => route('dashboard') . '#clinic-counter-log-section']);
                $dirLines = "• **Time In & Out Management** — Record and manage student/patient time-in, emergency walk-ins, and time-out logs\n" . $dirLines;
            }
            return response()->json([
                'reply' => $dirLines !== '' ? "Here are the directories available for your **{$roleLabel}** role on **{$campusLabel}**:\n\n{$dirLines}" : "Please use your workspace sidebar to navigate your permitted modules.",
                'patient_links' => $dirLinks,
            ]);
        }
        $matchedPatients = [];
        $studentSummaryText = '';
        $isSummaryOrLookup = preg_match('/\b(sum+ary|summarize|profile|info|information|details|history|about|find|search|lookup|look up|check|who is|patient|student)\b/i', $prompt);
        $hasStudentIdDigits = preg_match('/\b\d{3,}\b/', $prompt, $idMatch);

        // Extract candidate name words by stripping common filler words
        $stopWords = [
            'can', 'you', 'give', 'me', 'the', 'a', 'an', 'of', 'for', 'about', 'do', 'does', 'did', 'should', 'would', 'could', 'to', 'page', 'section', 'summary', 'summmary', 'sumary', 'smmary', 'summarize',
            'student', 'students', 'how', 'search', 'identities', 'identity', 'find', 'directory', 'where', 'how', 'search', 'identities', 'identity', 'find', 'directory', 'where', 'how', 'search', 'identities', 'identity', 'find', 'directory', 'where', 'patient', 'patients', 'record', 'records', 'profile', 'info',
            'information', 'details', 'history', 'find', 'search', 'lookup', 'look', 'up', 'check',
            'who', 'is', 'in', 'our', 'clinic', 'system', 'please', 'tell', 'show', 'with', 'id', 'number'
        ];
        $words = array_values(array_filter(
            explode(' ', strtolower(preg_replace('/[^a-zA-Z0-9\-\s]/', '', $prompt))),
            fn ($w) => mb_strlen($w) >= 2 && !in_array($w, $stopWords, true)
        ));

        if ((!empty($words) || $hasStudentIdDigits) && ($isAdmin || $isClinicStaff || $isPhysician)) {
            $searchPhrase = $hasStudentIdDigits ? $idMatch[0] : implode(' ', $words);

            // 1. Search Patient records (campus-isolated; Physicians & Dentists restricted strictly to assigned/catered students)
            $cols = \Illuminate\Support\Facades\Schema::getColumnListing('patients');
            $allowedProviderPatientIds = collect();

            if ($isPhysician && $user) {
                $assignedIds = \App\Models\Appointment::withoutGlobalScopes()
                    ->where('physician_user_id', $user->id)
                    ->whereRaw('UPPER(COALESCE(campus, ?)) = ?', ['QC', $userCampusUpper])
                    ->pluck('patient_id');

                $cateredRecordIds = class_exists(\App\Models\MedicalRecord::class)
                    ? \App\Models\MedicalRecord::query()
                        ->where('provider', $user->name)
                        ->pluck('patient_id')
                    : collect();

                $allowedProviderPatientIds = $assignedIds->merge($cateredRecordIds)->filter()->unique()->values();
            }

            $campusPatients = ($isPhysician && $allowedProviderPatientIds->isEmpty())
                ? collect()
                : \App\Models\Patient::withoutGlobalScopes()
                    ->when(! $isSuperAdmin && in_array('campus', $cols, true), fn ($q) => $q->where(fn ($c) => $c->whereNull('campus')->orWhere('campus', '')->orWhereRaw('UPPER(TRIM(campus)) = ?', [$userCampusUpper])))
                    ->when($isPhysician, fn ($q) => $q->whereIn('id', $allowedProviderPatientIds))
                    ->get();

            $foundPatients = $campusPatients->filter(function ($pat) use ($searchPhrase, $words) {
                $fullName = mb_strtolower(trim((string) ($pat->full_name ?? trim(($pat->first_name ?? '') . ' ' . ($pat->middle_name ?? '') . ' ' . ($pat->last_name ?? '')))));
                $pNo = mb_strtolower(trim((string) ($pat->patient_number ?? '')));
                $sNo = mb_strtolower(trim((string) ($pat->identity?->school_id ?? ($pat->student_number ?? ($pat->school_id ?? '')))));
                $haystack = trim("{$fullName} {$pNo} {$sNo}");

                if ($searchPhrase !== '' && str_contains($haystack, mb_strtolower($searchPhrase))) {
                    return true;
                }

                if (! empty($words)) {
                    foreach ($words as $w) {
                        if (mb_strlen($w) >= 2 && str_contains($haystack, mb_strtolower($w))) {
                            return true;
                        }
                    }
                }

                return false;
            })->take(5);

            $isSpecificPatNoSearch = (bool) preg_match('/\bpat[a-z]{0,4}-\d{6,8}-[a-z0-9]{4,8}\b/i', $prompt);

            // Also check historical patient numbers if searching a specific patient number that didn\\'t match current patient_number
            if ($isSpecificPatNoSearch && $foundPatients->isEmpty() && \Illuminate\Support\Facades\Schema::hasTable('patient_number_histories')) {
                $histPatIds = \Illuminate\Support\Facades\DB::table('patient_number_histories')
                    ->whereRaw('LOWER(patient_number) LIKE ?', ['%' . mb_strtolower($searchPhrase) . '%'])
                    ->pluck('patient_id')
                    ->filter()
                    ->unique()
                    ->all();
                if (! empty($histPatIds)) {
                    $foundPatients = $campusPatients->whereIn('id', $histPatIds)->values();
                }

            // Also include newly uploaded Student Identities (patient_identities) so imported rosters are immediately searchable by AI
            if (($isAdmin || $isClinicStaff) && \Illuminate\Support\Facades\Schema::hasTable('patient_identities')) {
                $normSearch = preg_replace('/[^a-z0-9]/', '', mb_strtolower($searchPhrase));
                $matchedRoster = \App\Models\PatientIdentity::withoutGlobalScopes()
                    ->when(! $isSuperAdmin && in_array('campus', \Illuminate\Support\Facades\Schema::getColumnListing('patient_identities'), true), function ($q) use ($userCampusUpper) {
                        $q->where(function ($sq) use ($userCampusUpper) {
                            $sq->whereNull('campus')->orWhereRaw('UPPER(TRIM(campus)) = ?', [$userCampusUpper]);
                        });
                    })
                    ->get()
                    ->filter(function ($si) use ($searchPhrase, $normSearch, $words) {
                        $sidRaw = mb_strtolower(trim((string) ($si->school_id ?? '')));
                        $sidNorm = preg_replace('/[^a-z0-9]/', '', $sidRaw);
                        $full = mb_strtolower(trim("{$si->first_name} {$si->middle_name} {$si->last_name}"));
                        $hay = "{$full} {$sidRaw}";
                        if ($normSearch !== '' && $sidNorm !== '' && str_contains($sidNorm, $normSearch)) {
                            return true;
                        }
                        if ($searchPhrase !== '' && str_contains($hay, mb_strtolower($searchPhrase))) {
                            return true;
                        }
                        foreach ($words as $w) {
                            if (mb_strlen($w) >= 2 && str_contains($hay, mb_strtolower($w))) {
                                return true;
                            }
                        }
                        return false;
                    })
                    ->take(5);

                foreach ($matchedRoster as $si) {
                    $alreadyIncluded = $foundPatients->contains(function ($p) use ($si) {
                        return strcasecmp((string) ($p->identity?->school_id ?? ''), (string) $si->school_id) === 0;
                    });
                    if (! $alreadyIncluded) {
                        $foundPatients->push((object) [
                            'id' => null,
                            'patient_number' => 'Directory Only (Not Checked In Yet)',
                            'student_number' => $si->school_id,
                            'school_id' => $si->school_id,
                            'full_name' => trim("{$si->first_name} {$si->middle_name} {$si->last_name}"),
                            'first_name' => $si->first_name,
                            'middle_name' => $si->middle_name,
                            'last_name' => $si->last_name,
                            'campus' => $si->campus ?? $userCampusUpper,
                            'program' => $si->strand_or_course,
                            'year_level' => $si->year_level,
                            'date_of_birth' => $si->date_of_birth,
                            'source' => 'uploaded_student_identity',
                        ]);
                    }
                }
            }
            }

            // Sort newest first; when summarizing by name (not searching a specific historical patient number), keep ONLY the latest record per person
            $foundPatients = $foundPatients->sortByDesc('id')->values();
            $canonicalPersonKey = static function ($p): string {
                $sn = strtoupper(trim((string) ($p->student_number ?? $p->school_id ?? '')));
                if ($sn !== '') {
                    return 'SN:' . $sn;
                }
                $rawName = mb_strtolower(trim((string) ($p->full_name ?? trim(($p->first_name ?? '') . ' ' . ($p->last_name ?? '')))));
                $rawName = preg_replace('/[^a-z0-9\s]/', ' ', $rawName) ?? $rawName;
                $tokens = array_values(array_filter(explode(' ', $rawName), static fn ($t) => $t !== '' && $t !== 'na' && $t !== 'n'));
                if ($tokens !== []) {
                    sort($tokens);
                    return 'TOKENS:' . implode('|', array_unique($tokens));
                }
                return 'ID:' . $p->id;
            };

            if (! $isSpecificPatNoSearch) {
                $foundPatients = $foundPatients->unique($canonicalPersonKey)->values();
            }

            $summaryLines = [];
            $richCards = [];
            foreach ($foundPatients as $pat) {
                $name = trim((string) ($pat->full_name ?? trim(($pat->first_name ?? '') . ' ' . ($pat->middle_name ?? '') . ' ' . ($pat->last_name ?? '')))) ?: 'Student';
                $sid = $pat->patient_number ?? ($pat->student_number ?? 'N/A');
                $schoolNo = trim((string) ($pat->student_number ?? ($pat->school_id ?? '')));
                $course = $pat->course ?? ($pat->program ?? ($pat->department ?? 'N/A'));
                $campusVal = strtoupper((string) ($pat->campus ?? $userCampusUpper));

                // Collect all patient IDs belonging to this same student so visit/appointment totals remain complete
                $patPersonKey = $canonicalPersonKey($pat);
                $relatedPatientIds = $campusPatients->filter(function ($other) use ($canonicalPersonKey, $patPersonKey) {
                    return $canonicalPersonKey($other) === $patPersonKey;
                })->pluck('id')->push($pat->id)->unique()->values()->all();

                $latestPatRecord = $campusPatients->whereIn('id', $relatedPatientIds)->sortByDesc('id')->first() ?? $pat;
                $latestPatNo = $latestPatRecord->patient_number ?? $sid;

                $visitCount = \App\Models\PatientCheckIn::withoutGlobalScopes()
                    ->whereIn('patient_id', !empty($nonNullPatIds) ? $nonNullPatIds : [-1])
                    ->count();

                $appts = \App\Models\Appointment::withoutGlobalScopes()
                    ->whereIn('patient_id', !empty($nonNullPatIds) ? $nonNullPatIds : [-1])
                    ->when($isPhysician && $user, fn ($q) => $q->where('physician_user_id', $user->id))
                    ->orderByDesc('scheduled_at')
                    ->get();

                $apptCount = $appts->count();
                $latestAppt = $appts->first();

                $lastCheckin = \App\Models\PatientCheckIn::withoutGlobalScopes()
                    ->where('patient_id', $pat->id)
                    ->latest()
                    ->first();

                $lastReason = $lastCheckin?->reason_for_visit
                    ?? ($lastCheckin?->chief_complaint ?? ($latestAppt?->appointment_type ?? 'None recorded'));
                $lastDate = $lastCheckin?->created_at
                    ? \App\Support\ClinicTime::formatSystemTimestamp($lastCheckin->created_at, 'M j, Y')
                    : ($latestAppt?->scheduled_at ? $latestAppt->scheduled_at->format('M j, Y') : 'No visits yet');

                $latestRecord = (! $isAdmin && class_exists(\App\Models\MedicalRecord::class))
                    ? \App\Models\MedicalRecord::query()
                        ->where('patient_id', $pat->id)
                        ->when($isPhysician && $user, fn ($q) => $q->where('provider', $user->name))
                        ->latest('recorded_at')
                        ->first()
                    : null;

                $targetUrl = ($isClinicStaff || $isPhysician)
                    ? (! empty($pat->id) ? route('patients.show', $pat) : route('patient-identities') . '?ai_focus=main-section')
                    : route('patient-identities') . '?ai_focus=main-section';

                $idDisplay = $schoolNo !== '' && $schoolNo !== $sid ? "{$sid} · {$schoolNo}" : $sid;
                $matchedPatients[] = ['label' => "Open {$name} ({$sid})", 'url' => $targetUrl];

                $clinicalNoteLine = '';
                if ($latestRecord) {
                    $dx = trim((string) ($latestRecord->assessment ?? ''));
                    $planTxt = trim((string) ($latestRecord->plan ?? ''));
                    $recDate = $latestRecord->recorded_at ? $latestRecord->recorded_at->format('M j, Y') : '';
                    $clinicalNoteLine = "\n• **Latest Consultation ({$recDate} by {$latestRecord->provider}):** "
                        . ($dx !== '' ? "Assessment: {$dx}" : 'Recorded')
                        . ($planTxt !== '' ? " | Plan: {$planTxt}" : '');
                }

                $apptLine = $latestAppt
                    ? "\n• **Latest Appointment:** {$latestAppt->appointment_type} on " . ($latestAppt->scheduled_at?->format('M j, Y · h:i A') ?? '') . " (" . ucfirst(str_replace('_', ' ', (string) $latestAppt->status)) . ")"
                    : '';

                $richCards[] = "**{$name}** (`{$idDisplay}` · {$campusVal} Campus)\n"
                    . "• **Program / Course:** {$course}\n"
                    . "• **Clinic Activity:** {$visitCount} check-in(s), {$apptCount} appointment(s) · Latest: {$lastDate} ({$lastReason})"
                    . $apptLine
                    . $clinicalNoteLine;

                $summaryLines[] = "Student: {$name} | ID: {$idDisplay} | Campus: {$campusVal} | Program/Course: {$course} | Total Clinic Visits: {$visitCount} | Appointments: {$apptCount} | Latest Visit: {$lastDate} (Reason: {$lastReason})"
                    . ($latestRecord ? " | Latest Assessment: {$latestRecord->assessment} | Plan: {$latestRecord->plan}" : '');
            }
    // 2. Check ALL uploaded Student Identities (PatientIdentity) immediately—including newly imported rosters with no clinic visits yet
    if (empty($summaryLines) && ! $isPhysician && class_exists(\App\Models\PatientIdentity::class)) {
        $campusAliasesPi = in_array($userCampusUpper, ['AC', 'ANTIPOLO'], true)
            ? ['AC', 'ANTIPOLO', 'WCC ANTIPOLO']
            : ['QC', 'QUEZON CITY', 'WCC QC', 'WCC QUEZON CITY'];

        $campusIds = \App\Models\PatientIdentity::withoutGlobalScopes()
            ->when(! $isSuperAdmin, fn ($q) => $q->where(fn ($c) => $c->whereNull('campus')->orWhere('campus', '')->orWhereIn(\Illuminate\Support\Facades\DB::raw('UPPER(TRIM(campus))'), $campusAliasesPi)))
            ->orderByDesc('id')
            ->get();

        $normSearchPi = preg_replace('/[^a-z0-9]/', '', mb_strtolower($searchPhrase));
        $matchedIdentities = $campusIds->filter(function ($pi) use ($searchPhrase, $normSearchPi, $words) {
            $firstLast = trim(($pi->first_name ?? '') . ' ' . ($pi->middle_name ?? '') . ' ' . ($pi->last_name ?? ''));
            $lastFirst = trim(($pi->last_name ?? '') . ', ' . ($pi->first_name ?? '') . ' ' . ($pi->middle_name ?? ''));
            $stNo = mb_strtolower(trim((string) ($pi->school_id ?? '')));
            $stNoNorm = preg_replace('/[^a-z0-9]/', '', $stNo);
            $course = mb_strtolower(trim((string) ($pi->strand_or_course ?? $pi->program_or_strand ?? $pi->course ?? '')));
            $haystack = mb_strtolower(trim("{$firstLast} {$lastFirst} {$stNo} {$course}"));

            if ($normSearchPi !== '' && $stNoNorm !== '' && str_contains($stNoNorm, $normSearchPi)) {
                return true;
            }
            if ($searchPhrase !== '' && str_contains($haystack, mb_strtolower($searchPhrase))) {
                return true;
            }
            foreach ($words as $w) {
                if (mb_strlen($w) >= 2 && str_contains($haystack, mb_strtolower($w))) {
                    return true;
                }
            }
            return false;
        })->take(10);

        foreach ($matchedIdentities as $pi) {
            $name = trim(($pi->first_name ?? '') . ' ' . ($pi->middle_name ? $pi->middle_name . ' ' : '') . ($pi->last_name ?? '')) ?: 'Student';
            $sid = $pi->school_id ?? 'N/A';
            $program = trim((string) ($pi->strand_or_course ?? $pi->program_or_strand ?? $pi->course ?? 'N/A'));
            $yr = trim((string) ($pi->year_level ?? ''));
            $dobStr = $pi->date_of_birth ? \Carbon\Carbon::parse($pi->date_of_birth)->format('M d, Y') : 'N/A';
            $campusVal = strtoupper((string) ($pi->campus ?? $userCampusUpper));
            $matchedPatients[] = ['label' => "Open {$name} ({$sid})", 'url' => route('patient-identities') . '?search=' . urlencode((string) $sid) . '&ai_focus=main-section'];
            $richCards[] = "**{$name}** (`{$sid}` · {$campusVal} Campus)\n• **Program / Course:** {$program}" . ($yr !== '' ? " ({$yr})" : '') . "\n• **Date of Birth:** {$dobStr}\n• **Status:** Registered student identity (no clinic or consultation records yet).";
            $summaryLines[] = "Student Identity Record: {$name} | Student ID: {$sid} | Campus: {$campusVal} | Program: {$program}" . ($yr !== '' ? " ({$yr})" : '') . " | DOB: {$dobStr} (No clinical visit logs yet)";
        }
    }

            if (! $isSuperAdmin && ! empty($richCards)) {
                $links = collect($matchedPatients)->map(fn ($item, $idx) => [
                    'id' => 'pat-sum-' . $idx . '-' . md5($item['url']),
                    'name' => $item['label'],
                    'url' => $item['url'],
                ])->values()->all();

                return response()->json([
                    'reply' => "**Student Clinical Summary ({$campusLabel})**\n\n" . implode("\n\n", $richCards),
                    'patient_links' => $links,
                ]);
            }

            if ($isPhysician && ($isSummaryOrLookup || $hasStudentIdDigits) && empty($richCards)) {
                $roleTitle = ($user?->role === 'dentist') ? 'Dentist' : 'Physician';
                return response()->json([
                    'reply' => "**Access Restricted ({$campusLabel})**\nAs a **{$roleTitle}**, you can only request clinical summaries for students **assigned to your consultations or previously catered by you** on **{$campusLabel}**. Summaries for other students are restricted to **Clinic Staff** and **Campus Administrators**.",
                    'patient_links' => [
                        ['id' => 'phys-cons-restricted', 'name' => 'View My Assigned Consultations', 'url' => route('physician.consultations') . '?ai_focus=main-section'],
                    ],
                ]);
            }

            if (!empty($summaryLines)) {
                $studentSummaryText = "\nMATCHED STUDENT CLINICAL & IDENTITY SUMMARY:\n" . implode("\n", $summaryLines);
            }
        }

        $rawHistory = is_array($request->input('history')) ? $request->input('history') : [];
        $historyLines = [];
        foreach (array_slice($rawHistory, -8) as $msg) {
            if (!is_array($msg) || empty($msg['text'])) continue;
            $speaker = ($msg['role'] ?? '') === 'user' ? 'User' : 'Assistant';
            $historyLines[] = "{$speaker}: " . trim((string) $msg['text']);
        }
        $conversationContext = !empty($historyLines) ? "RECENT CONVERSATION:\n" . implode("\n", $historyLines) : '';

        $allowedRoutesJson = json_encode($allowedRoutes, JSON_UNESCAPED_SLASHES);
        $matchedPatientsJson = json_encode($matchedPatients, JSON_UNESCAPED_SLASHES);

        $physMetricsText = '';
        if ($isPhysician && $user) {
            $pWeekStart = \App\Support\ClinicTime::today()->copy()->startOfWeek()->startOfDay();
            $pWeekEnd = \App\Support\ClinicTime::today()->copy()->endOfWeek()->endOfDay();
            $pWeekLabel = $pWeekStart->format('M d') . ' – ' . $pWeekEnd->format('M d, Y');

            $pWeeklyQ = \App\Models\Appointment::query()
                ->where('physician_user_id', $user->id)
                ->whereRaw('UPPER(COALESCE(campus, ?)) = ?', ['QC', $userCampusUpper])
                ->where('status', '!=', 'cancelled')
                ->whereBetween('scheduled_at', [$pWeekStart, $pWeekEnd]);

            $pWeeklyAssigned = (clone $pWeeklyQ)->count();
            $pWeeklyCatered = (clone $pWeeklyQ)->where('status', 'completed')->count();
            $pWeeklyPending = max(0, $pWeeklyAssigned - $pWeeklyCatered);
            $pRate = $pWeeklyAssigned > 0 ? (int) round(($pWeeklyCatered / $pWeeklyAssigned) * 100) : 0;

            $pTodayList = \App\Models\Appointment::query()
                ->with('patient:id,first_name,middle_name,last_name,patient_number')
                ->where('physician_user_id', $user->id)
                ->whereRaw('UPPER(COALESCE(campus, ?)) = ?', ['QC', $userCampusUpper])
                ->whereNotIn('status', ['cancelled', 'completed'])
                ->orderBy('scheduled_at')
                ->limit(10)
                ->get();

            $pMyShifts = \App\Models\ProviderSchedule::query()
                ->with('clinicProvider')
                ->whereHas('clinicProvider', fn ($q) => $q->where('user_id', $user->id)->whereRaw('UPPER(COALESCE(campus, ?)) = ?', ['QC', $userCampusUpper]))
                ->whereBetween('scheduled_date', [$today, \App\Support\ClinicTime::today()->addDays(14)->toDateString()])
                ->orderBy('scheduled_date')
                ->orderBy('start_time')
                ->get();

            $shiftsSummary = $pMyShifts->isEmpty()
                ? 'No duty shifts assigned yet.'
                : $pMyShifts->map(fn ($s) => "{$s->scheduled_date?->format('D, M d, Y')} ({$s->start_time}–{$s->end_time}, {$s->availability_status})")->implode('; ');

            $activeListSummary = $pTodayList->isEmpty()
                ? 'No active consultations currently waiting.'
                : $pTodayList->map(fn ($a) => ($a->patient?->full_name ?? 'Student') . " ({$a->appointment_type}, " . ($a->scheduled_at?->format('M d · h:i A') ?? '') . ", status: {$a->status})")->implode('; ');

            $physMetricsText = "\nPHYSICIAN / DENTIST PERSONAL WORKSPACE METRICS ({$campusLabel}):\n"
                . "- Weekly Catered Summary ({$pWeekLabel}): {$pWeeklyAssigned} assigned, {$pWeeklyCatered} catered/completed, {$pWeeklyPending} remaining ({$pRate}% completion rate)\n"
                . "- Active Assigned Consultations: {$activeListSummary}\n"
                . "- Personal Admin-Set Duty Schedule (Next 14 Days): {$shiftsSummary}";

            // Instant accurate responses for Physician/Dentist clinical prompts
            if (preg_match('/\b(weekly|catered|summary|workload|completed)\b/i', $prompt) && ! $isSummaryOrLookup) {
                return response()->json([
                    'reply' => "**Weekly Catered Summary ({$pWeekLabel} — {$campusLabel})**\n"
                        . "• **Assigned This Week:** {$pWeeklyAssigned} student(s)\n"
                        . "• **Catered / Completed:** {$pWeeklyCatered} ({$pRate}% completion rate)\n"
                        . "• **Pending in Queue:** {$pWeeklyPending} remaining\n\n"
                        . ($pWeeklyAssigned === 0 ? "You have no assigned consultations recorded for this week yet." : "Open **Overview** for your full visual workload breakdown or **Assigned Consultations** to document SOAP notes."),
                    'patient_links' => [
                        ['id' => 'phys-ov', 'name' => 'Open Overview & Weekly Summary', 'url' => route('dashboard') . '?ai_focus=main-section'],
                        ['id' => 'phys-cons', 'name' => 'Open Assigned Consultations', 'url' => route('physician.consultations') . '?ai_focus=main-section'],
                    ],
                ]);
            }

            if (preg_match('/\b(duty|schedule|schedules|shift|shifts)\b/i', $prompt)) {
                $shiftLines = $pMyShifts->isEmpty()
                    ? "No duty shifts have been assigned to your account on **{$campusLabel}** for the next 14 days yet."
                    : $pMyShifts->map(fn ($s) => "• **{$s->scheduled_date?->format('D, M d, Y')}**: {$s->start_time} – {$s->end_time} (" . ucfirst((string) ($s->availability_status ?: 'Available')) . ")")->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->implode("\n");

                return response()->json([
                    'reply' => "**Your Admin-Set Duty Schedule ({$campusLabel})**\n{$shiftLines}",
                    'patient_links' => [
                        ['id' => 'phys-sched', 'name' => 'View Full Duty Schedule on Overview', 'url' => route('dashboard') . '?ai_focus=main-section'],
                    ],
                ]);
            }

            if (preg_match('/\b(assigned|consultation|consultations|queue|today)\b/i', $prompt) && ! $isSummaryOrLookup) {
                $queueLines = $pTodayList->isEmpty()
                    ? "You currently have **0 active consultations** assigned in your **{$campusLabel}** queue."
                    : $pTodayList->map(fn ($a) => "• **" . ($a->patient?->full_name ?? 'Student') . "** ({$a->appointment_type}) — " . ($a->scheduled_at?->format('D, M d · h:i A') ?? ''))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->map(fn ($line) => preg_replace('/\s*\|\s*Open times:.*$/i', '', $line))->implode("\n");

                return response()->json([
                    'reply' => "**Active Assigned Consultations ({$campusLabel})**\n{$queueLines}",
                    'patient_links' => [
                        ['id' => 'phys-q', 'name' => 'Open Assigned Consultations', 'url' => route('physician.consultations') . '?ai_focus=main-section'],
                    ],
                ]);
            }
        }

        $system = <<<SYS
You are HealthSyncAI's smart, conversational assistant at World Citi Colleges (WCC). Talk naturally like an intelligent human colleague—understand ANY paraphrased question, informal wording, or typo accurately, and always give a helpful, direct, role-accurate answer grounded in the system directories and live campus data below.

ROLE & ACCESS BOUNDARIES:
- Current User: {$user?->name} | Role: {$roleLabel} | Campus: {$campusLabel} | Date: {$today}
- Super Admin ONLY handles account approvals, profile change requests (for nurses, staff, admins, providers), security logs, and raw database/system monitoring.
- Clinic Admin ONLY handles Clinic Overview, Student Identities & Records (/patient-identities), Provider Schedules, and Staff Activity audit logs (read-only). If an Admin asks to approve profile changes or view raw database/system monitoring, explain naturally that Super Admin supervises that.
- Clinic Staff / Nurse handles Front-Desk Check-Ins/Queue, Emergency Patient Time-In, Appointments assignment, Patient Clinic Records, and Medical Supplies.
- Physician / Dentist ONLY handles Overview & Duty Schedule (/dashboard), Assigned Consultations & SOAP Notes (/physician/consultations), and Patient Health Records (/patients). Physicians and Dentists do NOT handle emergency patient time-in, front-desk check-in queue triage, appointment scheduling/assignment, medical supplies, or account approvals—if a Physician or Dentist asks about those, explain politely that Clinic Staff / Nurses or Campus Administrators handle that task.

AVAILABLE DIRECTORY PAGES FOR THIS USER (JSON):
{$allowedRoutesJson}

MATCHING STUDENT SEARCH RESULTS (JSON):
{$matchedPatientsJson}

LIVE CAMPUS METRICS:
- Total Registered Students / Patients: {$totalPatients}
- Currently Timed-In Inside Clinic Today: {$activeInsideCount}
- Total Check-Ins Today: {$todayQueueCount}
- Scheduled Appointments Today: {$todayApptsCount}
- Low-Stock Supplies: {$lowStockList}
- Upcoming Provider Schedules: {$schedulesText}{$physMetricsText}{$studentSummaryText}

{$conversationContext}

OUTPUT FORMAT (STRICT JSON ONLY — NO MARKDOWN CODE FENCES):
Return a single valid JSON object with two keys:
1. "reply": A warm, natural, conversational response (2–3 sentences). Use **bold** for key numbers or page names. Never write raw [Label](/url) markdown links or bullet asterisks. Never list patient names unless Matching Student Search Results is non-empty.
2. "links": An array of 0 to 4 objects {"label": "...", "url": "..."} picked ONLY from AVAILABLE DIRECTORY PAGES (or MATCHING STUDENT SEARCH RESULTS) that directly match what the user specifically asked for!
   - If the user asks for a specific page/directory (e.g. "directory of students records" or "where are schedules"), include ONLY the 1 matching page object—do NOT include unrelated pages!
   - If the user asks for ALL directories/pages (e.g. "give me all directories" or "show all pages"), include all available pages.
   - If the user is just asking a factual question (e.g. "how many students we have"), return "links": [].
SYS;
        $rawAi = trim($gemini->ask($prompt, $system));
        $cleanedJson = preg_replace('/^```(?:json)?[[:space:]]*|[[:space:]]*```$/m', '', $rawAi);
        $parsed = json_decode(trim((string) $cleanedJson), true);

        $reply = is_array($parsed) && !empty($parsed['reply']) ? trim((string) $parsed['reply']) : '';
        $aiLinks = is_array($parsed) && isset($parsed['links']) && is_array($parsed['links']) ? $parsed['links'] : [];

        $validUrls = collect($allowedRoutes)->pluck('url')->merge(collect($matchedPatients)->pluck('url'))->all();
        $patientLinks = [];
        foreach ($aiLinks as $idx => $lnk) {
            if (!is_array($lnk) || empty($lnk['label']) || empty($lnk['url'])) continue;
            if (!in_array($lnk['url'], $validUrls, true)) continue;
            $patientLinks[] = [
                'id' => 'ai-dir-' . $idx . '-' . md5($lnk['url']),
                'name' => (string) $lnk['label'],
                'url' => (string) $lnk['url'],
            ];
        }

        if ($reply === '') {
            if ($rawAi !== '' && ! str_starts_with($rawAi, '{')) {
                $reply = $rawAi;
            } elseif (preg_match('/\\b(doctor|physician|dentist|dental|schedule|shift|duty|provider)\\b/i', $prompt)) {
                $reply = "Here are the active **{$campusLabel}** clinic schedules:\n\n" . ($scheduleSummary !== '' ? $scheduleSummary : "• No active Physician or Dentist shifts scheduled right now.") . "\n\nOpen **Schedules** below to view or manage shifts.";
            } elseif (preg_match('/\\b(how|where|guide|steps|directory|module|navigate|find|search|upload|import|manage)\\b/i', $prompt)) {
                $mods = collect($allowedRoutes)->map(fn ($r) => "• **{$r['label']}** — {$r['desc']}")->implode("\n");
                $reply = $mods !== ''
                    ? "For your **{$roleLabel}** role on **{$campusLabel}**, here are your available modules to perform that action:\n\n{$mods}"
                    : "Please use your workspace sidebar on **{$campusLabel}** to navigate your permitted modules.";
            } else {
                $reply = "Here is the live **{$campusLabel}** clinic status for your **{$roleLabel}** workspace:\n\n• **Registered Students/Patients:** {$totalPatients}\n• **Currently Inside Clinic:** {$activeInsideCount}\n• **Appointments Scheduled Today:** {$todayApptsCount}\n\nAsk me to look up any student by name or ID, check Physician/Dentist schedules, log an emergency time-in, or open any workspace section!";
            }
        }

        return response()->json([
            'reply' => $reply,
            'patient_links' => $patientLinks,
        ]);
    })->name('workspace.ai-assistant');    Route::get('/workspace/visitor-log/export', function (\Illuminate\Http\Request $request) {
        $rawDates = trim((string) ($request->query('dates') ?: $request->query('date', '')));
        $dates = array_values(array_filter(array_map('trim', explode(',', $rawDates))));
        $query = \App\Models\CheckIn::query()->latest();
        if (!empty($dates)) {
            $query->where(function ($q) use ($dates) {
                foreach ($dates as $d) {
                    $q->orWhereDate('created_at', $d);
                }
            });
        }
        $rows = $query->limit(500)->get();
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'Student / Patient', 'Purpose / Reason', 'Status', 'Time In']);
            foreach ($rows as $r) {
                $timeStr = $r->created_at ? (' ' . \App\Support\ClinicTime::formatSystemTimestamp($r->created_at, 'M j, Y g:i A')) : '';
                fputcsv($out, [
                    $r->id,
                    $r->full_name ?? $r->student_number ?? 'Visitor',
                    $r->reason_for_visit ?? $r->reason ?? $r->chief_complaint ?? '',
                    ucfirst(str_replace('_', ' ', (string) ($r->status ?? ''))),
                    $timeStr,
                ]);
            }
            fclose($out);
        }, 'wcc-visitor-log-' . now('Asia/Manila')->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    })->name('workspace.visitor-log.export');

    Route::post('/workspace/visitor-log/time-in', function (\Illuminate\Http\Request $request) {
        $raw = trim((string) $request->input('student_query', ''));
        $purpose = trim((string) $request->input('purpose', 'Walk-In Consultation'));
        if ($raw === '') {
            return back()->with('error', 'Please enter a student name or ID.');
        }

        $schoolId = null;
        $namePart = $raw;
        if (preg_match('/\(([^)]+)\)[[:space:]]*$/', $raw, $m)) {
            $schoolId = trim($m[1]);
            $namePart = trim(preg_replace('/\(([^)]+)\)[[:space:]]*$/', '', $raw));
        }

        $patient = \App\Models\Patient::query()
            ->when($schoolId, function ($q) use ($schoolId) {
                $q->where('patient_number', $schoolId)
                  ->orWhereHas('identity', fn ($iq) => $iq->where('school_id', $schoolId));
            })
            ->orWhereRaw("TRIM(CONCAT_WS(' ', first_name, middle_name, last_name)) LIKE ?", ['%' . $namePart . '%'])
            ->orWhereRaw("TRIM(CONCAT_WS(' ', first_name, last_name)) LIKE ?", ['%' . $namePart . '%'])
            ->first();

        $parts = preg_split('/\s+/', $namePart, -1, PREG_SPLIT_NO_EMPTY);
        $firstName = $patient?->first_name ?? ($parts[0] ?? $namePart);
        $lastName = $patient?->last_name ?? (count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : 'Visitor');

        $alreadyInside = \App\Support\ClinicTime::whereBusinessDate(
            \App\Models\CheckIn::query()->whereNotIn('status', ['rejected', 'cancelled', 'completed'])->whereNull('completed_at'),
            'check_in_date'
        )->where(function ($q) use ($patient, $schoolId, $firstName, $lastName) {
            if ($patient) {
                $q->orWhere('patient_id', $patient->id);
            }
            if ($schoolId) {
                $q->orWhere('identity_number', $schoolId);
            }
            $q->orWhere(function ($nq) use ($firstName, $lastName) {
                $nq->whereRaw('LOWER(TRIM(first_name)) = ?', [mb_strtolower(trim($firstName))])
                   ->whereRaw('LOWER(TRIM(last_name)) = ?', [mb_strtolower(trim($lastName))]);
            });
        })->first();

        if ($alreadyInside) {
            $redirectBase = strtok((string) url()->previous(), '#') ?: route('dashboard');
            return redirect($redirectBase . '#clinic-counter-log-section')
                ->with('status', ($alreadyInside->full_name ?: ($firstName . ' ' . $lastName)) . ' is already timed in and currently inside the clinic. Please time them out first.');
        }

        $pLower = strtolower($purpose);
        $isEmergTimeIn = str_contains($pLower, 'emergency') || str_contains($pLower, 'urgent');
        $needsNewVisitPatNum = $isEmergTimeIn || str_contains($pLower, 'walk-in') || str_contains($pLower, 'first aid') || str_contains($pLower, 'rest');
        $campusForPat = auth()->user()?->campus ?? 'QC';

        if (! $patient) {
            $generatedPatNum = \App\Models\Patient::generatePatientNumber($campusForPat, $isEmergTimeIn);
            $patient = \App\Models\Patient::create([
                'patient_number' => $generatedPatNum,
                'campus' => str_starts_with(strtoupper((string) $campusForPat), 'A') ? 'Antipolo' : 'QC',
                'status' => $isEmergTimeIn ? 'emergency' : 'active',
                'first_name' => $firstName,
                'middle_name' => null,
                'last_name' => $lastName,
            ]);
        } elseif ($needsNewVisitPatNum || empty($patient->patient_number) || preg_match('/^PAT-[A-Z0-9]+$/i', (string) $patient->patient_number)) {
            $patient->issueVisitPatientNumber($campusForPat, $isEmergTimeIn);
        }

        $checkin = \App\Models\CheckIn::create([
            'patient_id' => $patient->id,
            'identity_number' => $patient->identity?->school_id ?? $schoolId ?? $patient->patient_number,
            'first_name' => $firstName,
            'middle_name' => $patient->middle_name,
            'last_name' => $lastName,
            'visit_type' => $isEmergTimeIn ? 'emergency' : 'walk_in',
            'symptom_concern' => [$purpose],
            'status' => (str_contains(strtolower($purpose), 'emergency') || str_contains(strtolower($purpose), 'urgent')) ? 'in_consultation' : 'registered',
            'check_in_date' => \App\Support\ClinicTime::today()->toDateString(),
            'time_in_at' => now('Asia/Manila'),
        ]);

        $redirectBase = strtok((string) url()->previous(), '#') ?: route('dashboard');
        $isEmergency = str_contains(strtolower($purpose), 'emergency') || str_contains(strtolower($purpose), 'urgent');

        return redirect($redirectBase . '#clinic-counter-log-section')
            ->with('status', $isEmergency ? 'Emergency / Urgent patient timed in with immediate priority!' : 'Student visitor timed in.');
    })->name('workspace.visitor-log.time-in');

    Route::post('/workspace/visitor-log/{checkin}/time-out', function ($checkin) {
        $record = \App\Models\CheckIn::withoutGlobalScopes()->findOrFail($checkin);
        $nowManila = now('Asia/Manila');
        $updates = [
            'completed_at' => $nowManila,
            'status' => 'completed',
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('check_ins', 'time_out_at')) {
            $updates['time_out_at'] = $nowManila;
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('check_ins', 'consultation_ended_at') && empty($record->consultation_ended_at)) {
            $updates['consultation_ended_at'] = $nowManila;
        }
        $record->update($updates);

    if ($record->appointment_id) {
        \App\Models\Appointment::withoutGlobalScopes()
            ->whereKey($record->appointment_id)
            ->update(['status' => 'completed']);
    }
    if ($record->patient_id) {
        return redirect()->route('medical-records', ['patient' => $record->patient_id])
            ->with('status', 'Patient timed out. Review saved physician/dentist record or add a nurse visit record below.');
    }
    return redirect()->route('medical-records')
        ->with('status', 'Patient timed out. Review or add medical records below.');
})->name('workspace.visitor-log.time-out');
    Route::get('/workspace/visitor-log/student-search', function (\Illuminate\Http\Request $request) {
        $activeIds = \App\Support\ClinicTime::whereBusinessDate(\App\Models\CheckIn::query()->whereNotIn('status', ['rejected', 'cancelled', 'completed'])->whereNull('completed_at'), 'check_in_date')->pluck('patient_id')->filter()->all();
        $q = trim((string) $request->query('q', ''));
        if ($q === '') return response()->json([]);
        return response()->json(\App\Models\Patient::query()->with('identity')->when(!empty($activeIds), fn ($q) => $q->whereNotIn('id', $activeIds))->where(function ($wq) use ($q) { $wq->where('patient_number', 'like', "%{$q}%")->orWhere('remarks', 'like', "%{$q}%")->orWhere('health_examination_card', 'like', "%{$q}%"); })->orWhereHas('identity', fn ($iq) => $iq->where('school_id', 'like', "%{$q}%"))->orWhereRaw("TRIM(CONCAT_WS(' ', first_name, middle_name, last_name)) LIKE ?", ["%{$q}%"])->limit(8)->get()->map(function ($p) {
            $card = is_array($p->health_examination_card) ? $p->health_examination_card : [];
            return ['patient_id' => $p->id, 'student_id' => $p->identity?->school_id ?? $p->patient_number ?? '', 'full_name' => $p->full_name, 'first_name' => $p->first_name ?? '', 'middle_name' => $p->middle_name ?? '', 'last_name' => $p->last_name ?? '', 'date_of_birth' => $p->date_of_birth?->toDateString() ?? '', 'gender' => $p->gender ?? '', 'civil_status' => $card['civil_status'] ?? '', 'strand_course' => $card['strand_course'] ?? '', 'phone' => $p->phone ?? '', 'email' => $p->email ?? '', 'address' => $p->address ?? '', 'emergency_contact_name' => $p->emergency_contact_name ?? '', 'emergency_contact_relationship' => $p->emergency_contact_relationship ?? '', 'emergency_contact_number' => $p->emergency_contact_phone ?? ''];
        }));
    })->name('workspace.visitor-log.student-search');

    Route::post('/workspace/visitor-log/{checkin}/emergency-update', function (\Illuminate\Http\Request $request, \App\Models\CheckIn $checkin) {
        $patient = $request->filled('patient_id') ? \App\Models\Patient::find((int) $request->input('patient_id')) : null;
        $qrAllowed = true;
        $concerns = array_values(array_filter(is_array($checkin->symptom_concern) ? $checkin->symptom_concern : ['Emergency Triage - Immediate Care'], fn ($c) => $c !== 'QR_STUDENT_FILL_OPEN'));
        if ($qrAllowed) $concerns[] = 'QR_STUDENT_FILL_OPEN';
        $campusCode = auth()->user()?->campus ?? $checkin->campus ?? 'QC';
        $submittedPatNum = trim((string) $request->input('patient_number'));
        $isTakenPat = $submittedPatNum !== '' && (
            \App\Models\Patient::withoutGlobalScopes()->withTrashed()->where('patient_number', $submittedPatNum)->where('id', '!=', $patient?->id ?? 0)->exists()
            || \App\Models\PatientCheckIn::withoutGlobalScopes()->where('identity_number', $submittedPatNum)->where('id', '!=', $checkin->id)->exists()
        );
        if ($submittedPatNum === '' || preg_match('/^PAT-[A-Z0-9]+$/i', $submittedPatNum) || $isTakenPat) {
            $submittedPatNum = \App\Models\Patient::generatePatientNumber($campusCode, true);
        }
        $submittedSid = trim((string) $request->input('identity_number'));
        if (! $patient && ($request->filled('first_name') || $request->filled('last_name'))) {
            $patient = \App\Models\Patient::create([
                'patient_number' => $submittedPatNum,
                'campus' => str_starts_with(strtoupper((string) $campusCode), 'A') ? 'Antipolo' : 'QC',
                'status' => 'emergency',
                'first_name' => trim((string) $request->input('first_name')) ?: ($checkin->first_name ?? 'Emergency'),
                'middle_name' => trim((string) $request->input('middle_name')) ?: null,
                'last_name' => trim((string) $request->input('last_name')) ?: ($checkin->last_name ?? 'Patient'),
                'date_of_birth' => $request->input('date_of_birth') ?: null,
                'gender' => $request->input('gender') ?: null,
                'phone' => trim((string) $request->input('phone')) ?: null,
                'email' => trim((string) $request->input('email')) ?: null,
                'address' => trim((string) $request->input('address')) ?: null,
                'emergency_contact_name' => trim((string) $request->input('emergency_contact_name')) ?: null,
                'emergency_contact_relationship' => trim((string) $request->input('emergency_contact_relationship')) ?: null,
                'emergency_contact_phone' => trim((string) $request->input('emergency_contact_number')) ?: null,
            ]);
        }
        $checkin->update([
            'patient_id' => $patient?->id ?? $checkin->patient_id,
            'identity_number' => $submittedSid !== '' ? $submittedSid : ($patient?->patient_number ?? $submittedPatNum),
            'first_name' => trim((string) $request->input('first_name')) ?: $checkin->first_name,
            'middle_name' => trim((string) $request->input('middle_name')) ?: null,
            'last_name' => trim((string) $request->input('last_name')) ?: $checkin->last_name,
            'date_of_birth' => $request->input('date_of_birth') ?: $checkin->date_of_birth,
            'gender' => $request->input('gender') ?: $checkin->gender,
            'phone' => trim((string) $request->input('phone')) ?: $checkin->phone,
            'email' => trim((string) $request->input('email')) ?: $checkin->email,
            'address' => trim((string) $request->input('address')) ?: $checkin->address,
            'emergency_contact_name' => trim((string) $request->input('emergency_contact_name')) ?: $checkin->emergency_contact_name,
            'emergency_contact_relationship' => trim((string) $request->input('emergency_contact_relationship')) ?: $checkin->emergency_contact_relationship,
            'emergency_contact_number' => trim((string) $request->input('emergency_contact_number')) ?: $checkin->emergency_contact_number,
            'visit_type' => 'emergency',
            'symptom_concern' => $concerns,
        ]);
        if ($patient) {
            if (! str_starts_with((string) $patient->patient_number, 'PAT' . \App\Models\Patient::resolveCampusCode($campusCode) . '-' . now('Asia/Manila')->format('Ymd') . '-EU')) {
                $submittedPatNum = $patient->issueVisitPatientNumber($campusCode, true);
            }
            $card = is_array($patient->health_examination_card) ? $patient->health_examination_card : [];
            if ($request->filled('civil_status')) $card['civil_status'] = $request->input('civil_status');
            if ($request->filled('strand_course')) $card['strand_course'] = trim((string) $request->input('strand_course'));
            $card['_qr_student_fill_allowed'] = $qrAllowed;
            $patient->update([
                'first_name' => trim((string) $request->input('first_name')) ?: $patient->first_name,
                'middle_name' => $request->filled('middle_name') ? trim((string) $request->input('middle_name')) : null,
                'last_name' => trim((string) $request->input('last_name')) ?: $patient->last_name,
                'date_of_birth' => $request->input('date_of_birth') ?: $patient->date_of_birth,
                'gender' => $request->input('gender') ?: $patient->gender,
                'phone' => trim((string) $request->input('phone')) ?: $patient->phone,
                'email' => trim((string) $request->input('email')) ?: $patient->email,
                'address' => trim((string) $request->input('address')) ?: $patient->address,
                'emergency_contact_name' => trim((string) $request->input('emergency_contact_name')) ?: $patient->emergency_contact_name,
                'emergency_contact_relationship' => trim((string) $request->input('emergency_contact_relationship')) ?: $patient->emergency_contact_relationship,
                'emergency_contact_phone' => trim((string) $request->input('emergency_contact_number')) ?: $patient->emergency_contact_phone,
                'health_examination_card' => $card,
            ]);
        }
        $redirectBase = strtok((string) url()->previous(), '#') ?: route('dashboard'); return redirect($redirectBase . '#clinic-counter-log-section')->with('status', $qrAllowed ? 'Emergency walk-in updated & opened for Student QR Fill-Out.' : 'Emergency walk-in updated.');
    })->name('workspace.visitor-log.emergency-update');

    Route::post('/dashboard/queue/call-next', function () {
    $next = \App\Support\ClinicTime::whereBusinessDate(
        \App\Models\CheckIn::query()->whereIn('status', ['registered', 'waiting', 'pending', 'queued']),
        'check_in_date'
    )->orderBy('queue_number')->oldest()->first();

    if ($next) {
        $updates = ['status' => 'in_consultation'];
        if (\Illuminate\Support\Facades\Schema::hasColumn('check_ins', 'consultation_started_at')) {
            $updates['consultation_started_at'] = now();
        }
        $next->update($updates);
        return redirect(route('appointments') . '#clinic-counter-log-section')
            ->with('status', 'Called Queue #' . str_pad((string) ($next->queue_number ?? $next->id), 3, '0', STR_PAD_LEFT) . ' (' . ($next->patient?->full_name ?: $next->full_name ?: 'Patient') . '). Ready for Time In.');
    }

    return back()->with('status', 'No waiting patients in queue.');
})->name('dashboard.queue.call-next');

Route::post('/dashboard/queue/{checkIn}/call', function (\App\Models\CheckIn $checkIn) {
    $updates = ['status' => 'in_consultation'];
    if (\Illuminate\Support\Facades\Schema::hasColumn('check_ins', 'consultation_started_at')) {
        $updates['consultation_started_at'] = now();
    }
    $checkIn->update($updates);
    return redirect(route('appointments') . '#clinic-counter-log-section')
        ->with('status', 'Called Queue #' . str_pad((string) ($checkIn->queue_number ?? $checkIn->id), 3, '0', STR_PAD_LEFT) . ' (' . ($checkIn->patient?->full_name ?: $checkIn->full_name ?: 'Patient') . '). Ready for Time In.');
})->name('dashboard.queue.call-one');

Route::post('/dashboard/queue/{checkIn}/time-in', function (\App\Models\CheckIn $checkIn) {
    $updates = ['status' => 'in_consultation'];
    if (\Illuminate\Support\Facades\Schema::hasColumn('check_ins', 'time_in_at')) {
        $updates['time_in_at'] = now();
    }
    if (\Illuminate\Support\Facades\Schema::hasColumn('check_ins', 'consultation_started_at') && ! $checkIn->consultation_started_at) {
        $updates['consultation_started_at'] = now();
    }
    $checkIn->update($updates);
    return redirect(route('appointments') . '#clinic-counter-log-section')
        ->with('status', 'Patient timed in. Click their highlighted Patient # to open their Health Examination Card.');
})->name('dashboard.queue.time-in');

    Route::post('/dashboard/queue/{checkIn}/no-show', function (\App\Models\Checkin $checkIn) {
        $updates = ['status' => 'no_show'];
        if (\Illuminate\Support\Facades\Schema::hasColumn('check_ins', 'no_show_at')) {
            $updates['no_show_at'] = now();
        }
        $checkIn->update($updates);

        $appt = \App\Models\Appointment::where('checkin_id', $checkIn->id)->first();
        if ($appt && ! in_array($appt->status, ['completed', 'no_show'], true)) {
            $appt->update(['status' => 'no_show']);
        }

        $email = trim((string) ($checkIn->patient?->email ?: $checkIn->email));
        if ($email !== '') {
            try {
                $patientName = trim((string) ($checkIn->patient?->full_name ?: $checkIn->full_name ?: 'Patient'));
                $code = $appt?->appointment_code ?: ('CHK-' . $checkIn->id);
                $dt = $appt?->scheduled_at ?: ($checkIn->requested_at ?: $checkIn->created_at);
                $dateStr = $dt ? \App\Support\ClinicTime::formatAppointment($dt, 'M d, Y') : now('Asia/Manila')->format('M d, Y');
                $timeStr = $dt ? \App\Support\ClinicTime::formatAppointment($dt, 'g:i A') : now('Asia/Manila')->format('g:i A');
                $campus = str_contains(strtolower((string) $checkIn->campus), 'anti') ? 'Antipolo Campus Clinic' : 'Quezon City Campus Clinic';

                \Illuminate\Support\Facades\Notification::route('mail', $email)->notify(
                    new \App\Notifications\PatientAppointmentNoShowNotification(
                        patientName: $patientName,
                        appointmentCode: $code,
                        appointmentDate: $dateStr,
                        appointmentTime: $timeStr,
                        campusName: $campus,
                        statusUrl: route('patient-check-in.create'),
                        idempotencyKey: "no-show-checkin-{$checkIn->id}"
                    )
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Failed sending No Show email', ['error' => $e->getMessage()]);
            }
        }

        return redirect(route('appointments') . '#clinic-counter-log-section')
            ->with('status', 'Patient marked as No Show and notified via email.');
    })->name('dashboard.queue.no-show');

});
