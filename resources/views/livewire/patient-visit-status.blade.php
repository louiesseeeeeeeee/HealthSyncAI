<div wire:poll.5s class="mx-auto w-full max-w-xl">
    @if (! $verified)
        <section class="rounded-3xl border border-slate-200/90 bg-white p-6 shadow-sm sm:p-8">
            <span class="inline-flex items-center rounded-full bg-blue-50 px-3 py-1 text-[11px] font-semibold uppercase tracking-wider text-blue-700">
                Private Visit Verification
            </span>
            <h1 class="mt-3 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Verify your identity to view live queue</h1>
            <p class="mt-1.5 text-sm text-slate-500">Enter the verification code sent to your registered email address.</p>
            <div class="mt-6 border-t border-slate-100 pt-6">
                @livewire('patient-identity-verification-challenge', ['subjectType' => 'check_in', 'subjectId' => $checkInId])
            </div>
        </section>
    @else
        @php
            $statusStyle = match ($checkIn->status ?? 'pending') {
                'scheduled' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
                'in_consultation', 'registered' => 'bg-blue-50 text-blue-700 ring-blue-600/20',
                'completed' => 'bg-slate-100 text-slate-700 ring-slate-500/20',
                'rejected', 'cancelled' => 'bg-rose-50 text-rose-700 ring-rose-600/20',
                default => 'bg-amber-50 text-amber-800 ring-amber-600/20',
            };
        @endphp
        <section class="overflow-hidden rounded-3xl border border-slate-200/90 bg-white shadow-sm">
            <div class="h-1.5 w-full bg-gradient-to-r from-[#192f52] via-blue-600 to-emerald-500"></div>

            <div class="p-6 sm:p-8 space-y-6">
                <div class="space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $statusStyle }}">
                                {{ ucfirst(str_replace('_', ' ', $checkIn->status ?? 'pending')) }}
                            </span>
                            <span class="text-xs font-medium text-slate-400">·</span>
                            <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $liveQueue['campus'] ?? 'Clinic' }} Campus</span>
                        </div>
                        @if ($liveQueue)
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">
                                <span class="h-2 w-2 animate-pulse rounded-full bg-emerald-500"></span>Live · {{ $liveQueue['updated_at'] }}
                            </span>
                        @endif
                    </div>

                    <h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">{{ $statusMessage }}</h1>

                    @if ($checkIn->patient)
                        <p class="text-sm text-slate-500">
                            Patient: <span class="font-semibold text-slate-800">{{ $checkIn->patient->full_name ?? trim(($checkIn->patient->first_name ?? '') . ' ' . ($checkIn->patient->last_name ?? '')) }}</span>
                        </p>
                    @endif
                </div>

                @if ($liveQueue && ! in_array($checkIn->status, ['rejected', 'cancelled'], true))
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#192f52] to-blue-800 p-4 text-white shadow-sm">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-blue-200">Your Queue</p>
                                <p class="mt-1.5 text-2xl font-extrabold tracking-tight sm:text-3xl">{{ $liveQueue['my_number'] }}</p>
                                <p class="mt-1 text-[11px] text-blue-200/90">Assigned slot rank</p>
                            </div>

                            <div class="rounded-2xl border border-emerald-200/80 bg-emerald-50/70 p-4">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-emerald-700">Now Serving</p>
                                <p class="mt-1.5 text-2xl font-extrabold tracking-tight text-emerald-900 sm:text-3xl">{{ $liveQueue['serving_number'] }}</p>
                                <p class="mt-1 text-[11px] text-emerald-700/80">Current consultation</p>
                            </div>

                            <div class="rounded-2xl border border-amber-200/80 bg-amber-50/70 p-4">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-amber-800">Ahead / Wait</p>
                                <p class="mt-1.5 text-2xl font-extrabold tracking-tight text-amber-950 sm:text-3xl">
                                    {{ $liveQueue['ahead_count'] }}
                                    <span class="text-sm font-semibold text-amber-800">(~{{ $liveQueue['estimated_wait'] }}m)</span>
                                </p>
                                <p class="mt-1 text-[11px] text-amber-800/80">Estimated wait</p>
                            </div>
                        </div>

                        <p class="rounded-xl bg-blue-50/70 px-4 py-3 text-xs leading-relaxed text-slate-700 ring-1 ring-inset ring-blue-100">
                            {{ $liveQueue['ai_insight'] }}
                        </p>
                    </div>
                @endif

                <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="rounded-2xl border border-slate-200/70 bg-slate-50/70 px-4 py-3.5">
                        <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Visit Type</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-900">{{ $checkIn->visit_type === 'online_appointment' ? 'Online Appointment' : 'Walk-In Consultation' }}</dd>
                    </div>
                    @if ($checkIn->appointment?->status === 'scheduled')
                        <div class="rounded-2xl border border-slate-200/70 bg-slate-50/70 px-4 py-3.5">
                            <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Confirmed Schedule</dt>
                            <dd class="mt-1 text-sm font-semibold text-slate-900">{{ \App\Support\ClinicTime::formatAppointment($checkIn->appointment->scheduled_at, 'l, F j · g:i A') }}</dd>
                        </div>
                    @elseif ($checkIn->requested_at && $checkIn->status === 'pending')
                        <div class="rounded-2xl border border-slate-200/70 bg-slate-50/70 px-4 py-3.5">
                            <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Requested Schedule</dt>
                            <dd class="mt-1 text-sm font-semibold text-slate-900">{{ \App\Support\ClinicTime::formatAppointment($checkIn->requested_at, 'l, F j · g:i A') }}</dd>
                        </div>
                    @endif
                </dl>

                @if ($checkIn->status === 'scheduled' && $checkIn->appointment?->status === 'scheduled')
                    <div class="border-t border-slate-100 pt-5">
                        @livewire('patient-appointment-rescheduler', ['appointmentId' => $checkIn->appointment->id, 'checkInId' => $checkIn->id])
                    </div>
                @endif

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-4 text-[11px] text-slate-400">
                    <span>Manila Local Time (PST)</span>
                    <span class="font-medium text-slate-500">Face mask required inside clinic premises</span>
                </div>
            </div>
        </section>
    @endif
</div>
