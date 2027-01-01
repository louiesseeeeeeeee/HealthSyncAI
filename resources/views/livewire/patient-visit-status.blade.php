<div wire:poll.5s class="mx-auto w-full max-w-2xl">
    @if (! $verified)
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Private Visit Status</p>
            <h1 class="mt-1.5 text-xl font-semibold tracking-tight text-slate-900">Verify to view your status</h1>
            <div class="mt-4">@livewire('patient-identity-verification-challenge', ['subjectType' => 'check_in', 'subjectId' => $checkInId])</div>
        </section>
    @else
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-7 space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Visit & Live Queue</p>
                    <h1 class="mt-1 text-xl font-semibold tracking-tight text-slate-900">{{ $statusMessage }}</h1>
                </div>
                @if ($liveQueue)
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-800">
                        <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-500"></span>Live · {{ $liveQueue['updated_at'] }}
                    </span>
                @endif
            </div>

            @if ($liveQueue && ! in_array($checkIn->status, ['rejected', 'cancelled'], true))
                <div class="rounded-xl border border-blue-100 bg-blue-50/50 p-4 space-y-3">
                    <div class="grid grid-cols-3 gap-2.5 text-center">
                        <div class="rounded-lg bg-white p-2.5 shadow-2xs">
                            <p class="text-[11px] font-medium text-slate-500">Your Queue #</p>
                            <p class="mt-0.5 text-base font-bold text-[#192f52]">{{ $liveQueue['my_number'] }}</p>
                        </div>
                        <div class="rounded-lg bg-white p-2.5 shadow-2xs">
                            <p class="text-[11px] font-medium text-slate-500">Now Serving</p>
                            <p class="mt-0.5 text-base font-bold text-emerald-700">{{ $liveQueue['serving_number'] }}</p>
                        </div>
                        <div class="rounded-lg bg-white p-2.5 shadow-2xs">
                            <p class="text-[11px] font-medium text-slate-500">Ahead / Wait</p>
                            <p class="mt-0.5 text-base font-bold text-slate-900">{{ $liveQueue['ahead_count'] }} <span class="text-xs font-normal text-slate-500">(~{{ $liveQueue['estimated_wait'] }}m)</span></p>
                        </div>
                    </div>
                    <p class="text-xs leading-relaxed text-slate-700">{{ $liveQueue['ai_insight'] }}</p>
                </div>
            @endif

            <dl class="grid grid-cols-1 gap-3 rounded-xl bg-slate-50 p-4 sm:grid-cols-2">
                <div>
                    <dt class="text-[11px] font-medium uppercase tracking-wide text-slate-500">Visit Type</dt>
                    <dd class="mt-0.5 text-sm font-semibold text-slate-900">{{ $checkIn->visit_type === 'online_appointment' ? 'Online appointment' : 'Walk-in' }}</dd>
                </div>
                @if ($checkIn->appointment?->status === 'scheduled')
                    <div>
                        <dt class="text-[11px] font-medium uppercase tracking-wide text-slate-500">Confirmed Appointment</dt>
                        <dd class="mt-0.5 text-sm font-semibold text-slate-900">{{ \App\Support\ClinicTime::formatAppointment($checkIn->appointment->scheduled_at, 'l, F j · g:i A') }}</dd>
                    </div>
                @elseif ($checkIn->requested_at && $checkIn->status === 'pending')
                    <div>
                        <dt class="text-[11px] font-medium uppercase tracking-wide text-slate-500">Requested Appointment</dt>
                        <dd class="mt-0.5 text-sm font-semibold text-slate-900">{{ \App\Support\ClinicTime::formatAppointment($checkIn->requested_at, 'l, F j · g:i A') }}</dd>
                    </div>
                @endif
            </dl>

            @if ($checkIn->status === 'scheduled' && $checkIn->appointment?->status === 'scheduled')
                <div class="pt-1">@livewire('patient-appointment-rescheduler', ['appointmentId' => $checkIn->appointment->id, 'checkInId' => $checkIn->id])</div>
            @endif

            <p class="text-center text-xs text-slate-400">Times shown in Manila local time · Please wear a face mask upon clinic arrival.</p>
        </section>
    @endif
</div>
