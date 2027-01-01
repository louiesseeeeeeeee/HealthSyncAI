<div wire:poll.5s class="mx-auto w-full max-w-2xl">
    @if (! $verified)
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="bg-gradient-to-r from-[#192f52] to-[#1e40af] px-6 py-5 text-white">
                <p class="text-[11px] font-semibold uppercase tracking-widest text-blue-200">Private Visit Verification</p>
                <h1 class="mt-1 text-xl font-bold tracking-tight">Verify your identity to view live queue</h1>
                <p class="mt-1 text-xs text-blue-100">Enter the verification code sent to your registered email address.</p>
            </div>
            <div class="p-6 sm:p-7">@livewire('patient-identity-verification-challenge', ['subjectType' => 'check_in', 'subjectId' => $checkInId])</div>
        </section>
    @else
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="bg-gradient-to-r from-[#192f52] via-[#1d3b6b] to-[#1e40af] px-6 py-5 text-white">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-[11px] font-semibold uppercase tracking-wider text-blue-100">
                        {{ $liveQueue['campus'] ?? 'Clinic' }} Campus · {{ ucfirst($checkIn->status ?? 'pending') }}
                    </span>
                    @if ($liveQueue)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-400/20 px-3 py-1 text-[11px] font-semibold text-emerald-200">
                            <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-300"></span>Live · {{ $liveQueue['updated_at'] }}
                        </span>
                    @endif
                </div>
                <h1 class="mt-3 text-xl font-bold tracking-tight sm:text-2xl">{{ $statusMessage }}</h1>
                @if ($checkIn->patient)
                    <p class="mt-1 text-xs text-blue-100">Patient: <span class="font-semibold text-white">{{ $checkIn->patient->full_name ?? trim(($checkIn->patient->first_name ?? '') . ' ' . ($checkIn->patient->last_name ?? '')) }}</span></p>
                @endif
            </div>

            <div class="p-6 sm:p-7 space-y-5">
                @if ($liveQueue && ! in_array($checkIn->status, ['rejected', 'cancelled'], true))
                    <div class="rounded-2xl border border-blue-100 bg-gradient-to-br from-blue-50/70 via-white to-slate-50 p-4 sm:p-5 space-y-4">
                        <div class="grid grid-cols-3 gap-3 text-center">
                            <div class="rounded-xl border border-blue-100 bg-white p-3 shadow-2xs">
                                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Your Queue #</p>
                                <p class="mt-1 text-lg font-extrabold text-[#192f52]">{{ $liveQueue['my_number'] }}</p>
                            </div>
                            <div class="rounded-xl border border-emerald-100 bg-white p-3 shadow-2xs">
                                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Now Serving</p>
                                <p class="mt-1 text-lg font-extrabold text-emerald-600">{{ $liveQueue['serving_number'] }}</p>
                            </div>
                            <div class="rounded-xl border border-slate-200/80 bg-white p-3 shadow-2xs">
                                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Ahead / Wait</p>
                                <p class="mt-1 text-lg font-extrabold text-slate-900">{{ $liveQueue['ahead_count'] }} <span class="text-xs font-medium text-slate-500">(~{{ $liveQueue['estimated_wait'] }}m)</span></p>
                            </div>
                        </div>
                        <div class="rounded-xl border border-blue-100/80 bg-white/90 px-4 py-3 text-xs leading-relaxed text-slate-700">
                            {{ $liveQueue['ai_insight'] }}
                        </div>
                    </div>
                @endif

                <dl class="grid grid-cols-1 gap-4 rounded-2xl border border-slate-200/80 bg-slate-50/70 p-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Visit Type</dt>
                        <dd class="mt-1 text-sm font-bold text-slate-900">{{ $checkIn->visit_type === 'online_appointment' ? 'Online Appointment' : 'Walk-In Consultation' }}</dd>
                    </div>
                    @if ($checkIn->appointment?->status === 'scheduled')
                        <div>
                            <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Confirmed Schedule</dt>
                            <dd class="mt-1 text-sm font-bold text-slate-900">{{ \App\Support\ClinicTime::formatAppointment($checkIn->appointment->scheduled_at, 'l, F j · g:i A') }}</dd>
                        </div>
                    @elseif ($checkIn->requested_at && $checkIn->status === 'pending')
                        <div>
                            <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Requested Schedule</dt>
                            <dd class="mt-1 text-sm font-bold text-slate-900">{{ \App\Support\ClinicTime::formatAppointment($checkIn->requested_at, 'l, F j · g:i A') }}</dd>
                        </div>
                    @endif
                </dl>

                @if ($checkIn->status === 'scheduled' && $checkIn->appointment?->status === 'scheduled')
                    <div class="pt-1">@livewire('patient-appointment-rescheduler', ['appointmentId' => $checkIn->appointment->id, 'checkInId' => $checkIn->id])</div>
                @endif

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-4 text-[11px] text-slate-500">
                    <span>Manila Local Time (PST)</span>
                    <span class="font-medium text-slate-600">Face mask required inside clinic premises</span>
                </div>
            </div>
        </section>
    @endif
</div>
