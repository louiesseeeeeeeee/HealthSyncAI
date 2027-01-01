<div wire:poll.5s class="mx-auto w-full max-w-2xl">
@if (! $verified)
<section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
<p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Private visit status</p>
<h1 class="mt-2 text-2xl font-semibold tracking-tight text-slate-900">Verify to view your status</h1>
<div class="mt-5">@livewire('patient-identity-verification-challenge', ['subjectType' => 'check_in', 'subjectId' => $checkInId])</div>
</section>
@else
<section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
<div class="flex flex-wrap items-center justify-between gap-2">
<p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Visit request &amp; Live Queue</p>
@if ($liveQueue)
<span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-800"><span class="h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-500"></span>Live • {{ $liveQueue['updated_at'] }}</span>
@endif
</div>
<h1 class="mt-2 text-2xl font-semibold tracking-tight text-slate-900">{{ $statusMessage }}</h1>
@if ($liveQueue && ! in_array($checkIn->status, ['rejected', 'cancelled'], true))
<div class="mt-5 rounded-2xl border border-blue-200 bg-gradient-to-br from-blue-50 via-white to-cyan-50 p-4">
<div class="flex items-center justify-between"><span class="text-xs font-bold uppercase tracking-wider text-blue-900">AI Real-Time Clinic Queue ({{ $liveQueue['campus'] }})</span><span class="text-[11px] text-slate-500">Auto-updates every 5s</span></div>
<div class="mt-3 grid grid-cols-3 gap-2.5 text-center">
<div class="rounded-xl border border-blue-100 bg-white p-2.5"><p class="text-[11px] font-medium text-slate-500">Your Queue #</p><p class="mt-0.5 text-lg font-bold text-[#192f52]">{{ $liveQueue['my_number'] }}</p></div>
<div class="rounded-xl border border-blue-100 bg-white p-2.5"><p class="text-[11px] font-medium text-slate-500">Now Serving</p><p class="mt-0.5 text-lg font-bold text-emerald-700">{{ $liveQueue['serving_number'] }}</p></div>
<div class="rounded-xl border border-blue-100 bg-white p-2.5"><p class="text-[11px] font-medium text-slate-500">Ahead / Est. Wait</p><p class="mt-0.5 text-lg font-bold text-slate-900">{{ $liveQueue['ahead_count'] }} <span class="text-xs font-normal text-slate-500">(~{{ $liveQueue['estimated_wait'] }}m)</span></p></div>
</div>
<p class="mt-3 rounded-xl border border-blue-100 bg-white/80 px-3 py-2 text-xs font-medium text-slate-700">✦ {{ $liveQueue['ai_insight'] }}</p>
</div>
@endif
<div class="mt-4 rounded-xl border border-cyan-200 bg-cyan-50/70 p-3.5 text-xs text-cyan-950"><p class="font-semibold">Clinic Health &amp; Safety Reminder</p><p class="mt-0.5">Please wear a <strong>face mask</strong> whenever entering the clinic or attending your clinic appointment.</p></div>
@if ($checkIn->visit_type === 'online_appointment')
<div class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-xs leading-relaxed text-amber-900"><p class="font-semibold text-amber-950">Clinic Review &amp; Opening Hour Policy</p><p class="mt-1">Appointments submitted <strong>off-shift</strong> or within <strong>1 hour before clinic closing</strong> exclude the first opening hour (e.g., <strong>8:00 AM</strong>) on the next clinic day so clinic staff have time to review and accept requests upon opening.</p></div>
@endif
<dl class="mt-5 grid grid-cols-1 gap-4 rounded-xl bg-slate-50 p-4 sm:grid-cols-2">
<div><dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Visit type</dt><dd class="mt-1 text-sm font-semibold text-slate-900">{{ $checkIn->visit_type === 'online_appointment' ? 'Online appointment' : 'Walk-in' }}</dd></div>
@if ($checkIn->appointment?->status === 'scheduled')
<div><dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Confirmed appointment</dt><dd class="mt-1 text-sm font-semibold text-slate-900">{{ \App\Support\ClinicTime::formatAppointment($checkIn->appointment->scheduled_at, 'l, F j · g:i A') }}</dd></div>
@elseif ($checkIn->requested_at && $checkIn->status === 'pending')
<div><dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Requested appointment</dt><dd class="mt-1 text-sm font-semibold text-slate-900">{{ \App\Support\ClinicTime::formatAppointment($checkIn->requested_at, 'l, F j · g:i A') }}</dd></div>
@endif
</dl>
@if ($checkIn->status === 'scheduled' && $checkIn->appointment?->status === 'scheduled')
<div class="mt-6"><livewire:patient-appointment-rescheduler :appointment-id="$checkIn->appointment->id" :check-in-id="$checkIn->id" /></div>
@endif
<p class="mt-5 text-xs leading-5 text-slate-500">Appointment times are shown in Manila local time. For urgent medical needs, contact clinic staff directly.</p>
<a href="{{ route('patient-check-in') }}" class="mt-6 inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-[#192f52] px-6 py-3 text-sm font-semibold text-white hover:bg-[#19456e] sm:w-auto">Return to check-in</a>
                @if(!empty($liveQueueUrl))
                    <a href="{{ $liveQueueUrl }}" class="inline-flex items-center justify-center rounded-xl bg-amber-400 px-5 py-2.5 text-sm font-bold text-slate-900 shadow-sm hover:bg-amber-300 transition">View Live Queue →</a>
                @endif
                <a style="display:none"></a>
</section>
@endif
</div>
