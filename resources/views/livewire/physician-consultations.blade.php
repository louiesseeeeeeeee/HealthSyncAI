<div class="healthsync-dashboard">
    @include('livewire.partials.physician-navigation')

    <main class="main-content">
        <div class="workspace-topbar">
            <button
                type="button"
                class="mobile-nav-toggle"
                aria-label="Toggle navigation"
                aria-controls="clinical-navigation"
                :aria-expanded="mobileNavigationOpen ? 'true' : 'false'"
                @click="mobileNavigationOpen = ! mobileNavigationOpen"
            >
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
            <span>Physician / Assigned consultations</span>
            <time datetime="{{ \App\Support\ClinicTime::today()->toDateString() }}">{{ \App\Support\ClinicTime::today()->format('l, d F Y') }}</time>
        </div>

        <div class="mx-auto max-w-7xl space-y-6">
            <header>
                <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Physician workspace</p>
                <h1 class="mt-1 text-xl font-semibold text-slate-900">Assigned consultations</h1>
            </header>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="provider-duty-heading">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Your attendance status</p>
                    <h2 id="provider-duty-heading" class="mt-1 text-lg font-semibold text-slate-900">{{ $clinicProvider->dutyStatusLabel() }}</h2>
                    @if ($clinicProvider->duty_status_changed_at)
                        <p class="mt-1 text-sm text-slate-500">Last changed {{ $clinicProvider->duty_status_changed_at->format('M j, Y g:i A') }}</p>
                    @endif
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="setDutyStatus('{{ \App\Models\ClinicProvider::DUTY_ON_DUTY }}')" class="rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-800">On Duty / Available</button>
                    <button type="button" wire:click="setDutyStatus('{{ \App\Models\ClinicProvider::DUTY_ON_BREAK }}')" class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm font-semibold text-amber-900">On Break</button>
                    <button type="button" wire:click="setDutyStatus('{{ \App\Models\ClinicProvider::DUTY_LUNCH_BREAK }}')" class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm font-semibold text-amber-900">Lunch Break</button>
                    <button type="button" wire:click="setDutyStatus('{{ \App\Models\ClinicProvider::DUTY_UNAVAILABLE }}')" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700">Unavailable</button>
                </div>
            </div>
            @if (! $isScheduledToday)
                <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
                    You are not scheduled for today. Going On Duty will not make you bookable without an active schedule.
                </p>
            @endif
            <p class="mt-3 text-xs leading-5 text-slate-500">
                Break and unavailable statuses remain in effect until you change them or sign out. Lunch time blocks appointments from 12:00 PM to 1:00 PM. Sign out to set your status to Logged Out; an inactivity timeout does not change your duty status.
            </p>
        </section>

        @if (session()->has('status'))
            <p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('status') }}</p>
        @endif

        @if ($selectedAppointment)
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p class="text-sm text-slate-500">Consultation for assigned appointment</p>
                        <h2 class="mt-1 text-lg font-semibold text-slate-900">{{ $selectedAppointment->patient->full_name }}</h2>
                        <p class="text-sm text-slate-600">{{ $selectedAppointment->patient->patient_number }} · {{ $selectedAppointment->scheduled_at->format('d M Y, h:i A') }}</p>
                    </div>
                    <button type="button" wire:click="cancelConsultation" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700">Close</button>
                </div>

                <form class="mt-5 grid gap-4 md:grid-cols-2" wire:submit="saveConsultation">
                    <label class="grid gap-1 text-sm font-medium text-slate-700">Subjective
                        <textarea wire:model="subjective" rows="4" maxlength="10000" required class="rounded-lg border-slate-300"></textarea>
                        @error('subjective') <small class="text-rose-700">{{ $message }}</small> @enderror
                    </label>
                    <label class="grid gap-1 text-sm font-medium text-slate-700">Objective
                        <textarea wire:model="objective" rows="4" maxlength="10000" required class="rounded-lg border-slate-300"></textarea>
                        @error('objective') <small class="text-rose-700">{{ $message }}</small> @enderror
                    </label>
                    <label class="grid gap-1 text-sm font-medium text-slate-700">Assessment
                        <textarea wire:model="assessment" rows="4" maxlength="10000" required class="rounded-lg border-slate-300"></textarea>
                        @error('assessment') <small class="text-rose-700">{{ $message }}</small> @enderror
                    </label>
                    <label class="grid gap-1 text-sm font-medium text-slate-700">Plan
                        <textarea wire:model="plan" rows="4" maxlength="10000" required class="rounded-lg border-slate-300"></textarea>
                        @error('plan') <small class="text-rose-700">{{ $message }}</small> @enderror
                    </label>
                    @error('appointmentId') <p class="text-sm text-rose-700">{{ $message }}</p> @enderror
                    <div class="flex flex-wrap items-center gap-3 md:col-span-2">
                        <button type="submit" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800">Save consultation</button>
                        <p class="text-xs text-slate-500">Saved notes become part of the patient's clinic record and are recorded in the security audit log.</p>
                    </div>
                </form>
            </section>
        @endif

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 class="font-semibold text-slate-900">Appointments assigned to you</h2>
                <p class="mt-1 text-sm text-slate-600">Only appointments assigned by Clinic Staff or an Administrator appear here.</p>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($appointments as $appointment)
                    <article wire:key="physician-appointment-{{ $appointment->id }}" class="flex flex-wrap items-center justify-between gap-4 px-5 py-4">
                        <div>
                            <p class="font-medium text-slate-900">{{ $appointment->patient->full_name }}</p>
                            <p class="text-sm text-slate-600">{{ $appointment->patient->patient_number }} · {{ $appointment->appointment_type }}</p>
                            <p class="text-sm text-slate-500">{{ $appointment->scheduled_at->format('D, d M Y · h:i A') }} · {{ str_replace('_', ' ', ucfirst($appointment->status)) }}</p>
                        </div>
                        <button
                            type="button"
                            wire:click="startConsultation({{ $appointment->id }})"
                            class="rounded-lg bg-blue-700 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-800"
                        >Record consultation</button>
                    </article>
                @empty
                    <p class="px-5 py-8 text-center text-sm text-slate-500">No active appointments are assigned to your account.</p>
                @endforelse
            </div>
            @if ($appointments->hasPages())
                <div class="border-t border-slate-200 px-5 py-4">{{ $appointments->links() }}</div>
            @endif
        </section>
        </div>
    </main>
</div>
