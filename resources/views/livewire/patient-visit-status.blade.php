@if (! $verified)
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
        <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Private visit status</p>
        <h1 class="mt-2 text-2xl font-semibold tracking-tight text-slate-900">Verify to view your status</h1>
        <livewire:patient-identity-verification-challenge
            subject-type="check_in"
            :subject-id="$checkInId"
        />
    </section>
@else
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
        <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Visit request</p>
        <h1 class="mt-2 text-2xl font-semibold tracking-tight text-slate-900">{{ $statusMessage }}</h1>

        @if ($checkIn->visit_type === 'online_appointment')
            <p class="mt-3 text-sm leading-6 text-slate-600">
                @if ($checkIn->appointment?->status === 'scheduled')
                    Your appointment is confirmed. Clinic staff will assist you when you arrive.
                @elseif ($checkIn->status === 'pending')
                    Your requested appointment is awaiting clinic staff review. It is not confirmed until staff approve it.
                @else
                    Contact the clinic if you need help with this appointment request.
                @endif
            </p>
        @else
            <p class="mt-3 text-sm leading-6 text-slate-600">
                Clinic staff will assist you with your visit. This page does not display internal clinic queue information.
            </p>
        @endif

        <dl class="mt-6 grid grid-cols-1 gap-4 rounded-xl bg-slate-50 p-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Visit type</dt>
                <dd class="mt-1 text-sm font-semibold text-slate-900">{{ $checkIn->visit_type === 'online_appointment' ? 'Online appointment' : 'Walk-in' }}</dd>
            </div>
            @if ($checkIn->appointment?->status === 'scheduled')
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Confirmed appointment</dt>
                    <dd class="mt-1 text-sm font-semibold text-slate-900">{{ \App\Support\ClinicTime::formatAppointment($checkIn->appointment->scheduled_at, 'l, F j · g:i A') }}</dd>
                </div>
            @elseif ($checkIn->requested_at && $checkIn->status === 'pending')
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Requested appointment</dt>
                    <dd class="mt-1 text-sm font-semibold text-slate-900">{{ \App\Support\ClinicTime::formatAppointment($checkIn->requested_at, 'l, F j · g:i A') }}</dd>
                </div>
            @endif
        </dl>

        @if ($checkIn->status === 'scheduled' && $checkIn->appointment?->status === 'scheduled')
            <div class="mt-6">
                <livewire:patient-appointment-rescheduler
                    :appointment-id="$checkIn->appointment->id"
                    :check-in-id="$checkIn->id"
                />
            </div>
        @endif

        <p class="mt-5 text-xs leading-5 text-slate-500">Appointment times are shown in Manila local time. For urgent medical needs, contact clinic staff directly.</p>
        <a href="{{ route('patient-check-in') }}" class="mt-6 inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-[#192f52] px-5 py-3 text-sm font-semibold text-white hover:bg-[#29456c] sm:w-auto">Return to check-in</a>
    </section>
@endif
