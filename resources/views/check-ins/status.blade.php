<x-guest-layout>
    <main class="min-h-screen bg-slate-50 px-4 py-10 sm:px-6">
        <div class="mx-auto max-w-2xl space-y-6">
            <header class="flex items-center gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
                <x-wcc-logo image-class="h-10 w-auto sm:h-12" />
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-slate-900">HealthSyncAI</p>
                    <p class="text-sm text-slate-500">Patient visit status</p>
                </div>
            </header>

            @if (session('status'))
                <p class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900" role="status">{{ session('status') }}</p>
            @endif

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
                <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Visit request</p>
                <h1 class="mt-2 text-2xl font-semibold tracking-tight text-slate-900">Status: {{ str($checkIn->status)->replace('_', ' ')->title() }}</h1>
                <p class="mt-3 text-sm leading-6 text-slate-600">
                    @if ($checkIn->status === 'pending')
                        Clinic staff are reviewing your request. It is not yet a confirmed appointment or queue registration.
                    @elseif ($checkIn->status === 'rejected')
                        Clinic staff could not accept this request. Please contact the clinic if you need help.
                    @elseif ($checkIn->status === 'in_consultation')
                        Your queue number has been called. Please proceed to the clinic staff.
                    @elseif ($checkIn->status === 'completed')
                        Your clinic visit has been completed.
                    @else
                        Your request was accepted and you are registered in the clinic queue.
                    @endif
                </p>

                <dl class="mt-6 grid grid-cols-1 gap-4 rounded-xl bg-slate-50 p-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Visit type</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-900">{{ $checkIn->visit_type === 'online_appointment' ? 'Online appointment' : 'Walk-in' }}</dd>
                    </div>
                    @if ($checkIn->requested_at)
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Requested appointment</dt>
                            <dd class="mt-1 text-sm font-semibold text-slate-900">{{ $checkIn->requested_at->format('l, F j · g:i A') }}</dd>
                        </div>
                    @endif
                    @if ($checkIn->queue_number)
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Queue number</dt>
                            <dd class="mt-1 text-2xl font-bold text-slate-900">#{{ $checkIn->queue_number }}</dd>
                        </div>
                    @endif
                    @if ($estimatedAt && $checkIn->status === 'registered')
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Estimated time</dt>
                            <dd class="mt-1 text-sm font-semibold text-slate-900">{{ $estimatedAt->format('l, F j · g:i A') }}</dd>
                            <dd class="mt-1 text-xs text-slate-500">
                                About {{ $waitPrediction['wait_minutes'] }} minutes after your appointment slot.
                                {{ $waitPrediction['is_trained'] ? 'Estimate uses local queue history.' : 'Initial estimate while local queue history is collected.' }}
                            </dd>
                        </div>
                    @endif
                </dl>

                <p class="mt-5 text-xs leading-5 text-slate-500">Time estimates are planning guidance and may change with clinic workload. For urgent medical needs, contact clinic staff directly.</p>
                <a href="{{ route('patient-check-in') }}" class="mt-6 inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-[#192f52] px-5 py-3 text-sm font-semibold text-white hover:bg-[#29456c] sm:w-auto">Return to check-in</a>
            </section>
        </div>
    </main>
</x-guest-layout>
