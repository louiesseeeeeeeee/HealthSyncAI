<div class="healthsync-dashboard" style="background-color:#f4f7fb;">
    @include('livewire.partials.physician-navigation')

    <main class="main-content pb-32" style="background-color:#f4f7fb;">
        <div class="workspace-topbar" style="background-color:rgba(255,255,255,0.92);border-bottom:1px solid #e2e8f0;backdrop-filter:blur(8px);">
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
            <span style="color:#0b2545;font-weight:600;">{{ auth()->user()?->role === \App\Models\User::ROLE_DENTIST ? 'Dentist' : 'Physician' }} / Assigned consultations</span>
            <time style="color:#475569;font-size:13px;" datetime="{{ \App\Support\ClinicTime::today()->toDateString() }}">{{ \App\Support\ClinicTime::today()->format('l, d F Y') }}</time>
        </div>

        <div style="max-width:80rem;margin:0 auto;padding:24px 8px 0 8px;display:flex;flex-direction:column;gap:24px;" class="mx-auto max-w-7xl space-y-6">
            <header style="background:linear-gradient(135deg,#ffffff 0%,#f0f5ff 100%);border:1px solid #dbe4f0;border-top:3px solid #0b2545;" class="flex flex-wrap items-center justify-between gap-4 rounded-2xl px-6 py-5 shadow-sm">
                <div>
                    <div class="flex items-center gap-2">
                        <span style="background-color:#f59e0b;" class="inline-block h-2 w-2 rounded-full"></span>
                        <p style="color:#1e3a8a;" class="text-[11px] font-bold uppercase tracking-widest">World Citi Colleges &bull; {{ auth()->user()?->role === \App\Models\User::ROLE_DENTIST ? 'Dentist Workspace' : 'Physician Workspace' }}</p>
                    </div>
                    <h1 style="color:#0b2545;" class="mt-1 text-2xl font-bold tracking-tight">Assigned consultations</h1>
                    <p class="mt-0.5 text-xs text-slate-500">Review your assigned patient queue and document clinical SOAP notes.</p>
                </div>

                <div style="background-color:#ffffff;border:1px solid #dbe4f0;display:flex;align-items:center;gap:12px;" class="flex items-center gap-3 rounded-xl px-4 py-2.5 shadow-2xs">
                    <div style="background-color:#eff6ff;color:#1d4ed8;" class="flex h-8 w-8 items-center justify-center rounded-lg font-bold text-sm">
                        {{ $appointments->total() }}
                    </div>
                    <div>
                        <p style="color:#0b2545;" class="text-xs font-bold leading-tight">{{ \Illuminate\Support\Str::plural('Appointment', $appointments->total()) }}</p>
                        <p class="text-[11px] text-slate-500">Assigned today</p>
                    </div>
                </div>
            </header>

            @if (session()->has('status'))
                <div wire:key="status-{{ md5((string) session('status') . microtime(true)) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms>
                    <p class="flex items-center gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900 shadow-xs" role="status">
                        <svg class="h-4 w-4 shrink-0 text-emerald-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd" />
                        </svg>
                        <span>{{ session('status') }}</span>
                    </p>
                </div>
            @endif
            @if ($selectedAppointment)
                <section style="background-color:#ffffff;border:1px solid #dbe4f0;" class="overflow-hidden rounded-2xl shadow-sm">
                    <div style="background:linear-gradient(90deg,#0b2545 0%,#163a6b 100%);" class="flex flex-wrap items-center justify-between gap-4 px-6 py-4 text-white">
                        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:14px;" class="flex flex-wrap items-center gap-3.5">
                            <span style="background-color:#f59e0b;color:#0b2545;margin-right:2px;" class="inline-flex items-center rounded-md px-2.5 py-1 text-[11px] font-extrabold uppercase tracking-wider">
                                SOAP Encounter
                            </span>
                            <div>
                                <h2 class="text-lg font-bold tracking-tight text-white">{{ $selectedAppointment->patient->full_name }}</h2>
                                <p class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-blue-100">
                                    <span style="background-color:rgba(255,255,255,0.14);" class="rounded px-2 py-0.5 font-mono font-semibold text-white">{{ $selectedAppointment->patient->patient_number }}</span>
                                    <span>&bull;</span>
                                    <span>{{ $selectedAppointment->appointment_type }}</span>
                                    <span>&bull;</span>
                                    <span>{{ $selectedAppointment->scheduled_at->format('D, d M Y · h:i A') }}</span>
                                    <span>&bull;</span>
                                    @if ($selectedAppointmentTimedIn)
                                        <span style="background-color:#dcfce7;color:#166534;" class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-bold">
                                            &#10003; Timed In
                                        </span>
                                    @else
                                        <span style="background-color:#fee2e2;color:#991b1b;" class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-bold">
                                            &#9888; Not Yet Timed In
                                        </span>
                                    @endif
                                </p>
                            </div>
                        </div>

                        <button
                            type="button"
                            wire:click="cancelConsultation"
                            style="background-color:rgba(255,255,255,0.12);border:1px solid rgba(255,255,255,0.25);color:#ffffff;"
                            class="inline-flex items-center gap-1.5 rounded-xl px-3.5 py-2 text-xs font-semibold transition hover:opacity-90"
                        >
                            &larr; Back to queue
                        </button>
                    </div>

                    <form class="space-y-5 p-6" wire:submit="saveConsultation">
                        @if (! $selectedAppointmentTimedIn)
                            <div style="background-color:#fffbeb;border:1px solid #fcd34d;color:#92400e;" class="flex flex-wrap items-center justify-between gap-3 rounded-xl px-4 py-3 text-xs font-medium">
                                <div class="flex items-center gap-2">
                                    <span style="background-color:#f59e0b;color:#ffffff;" class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full font-bold">!</span>
                                    <span><strong>Student/Patient is not yet timed in.</strong> You can draft the SOAP notes below, but finishing/saving the consultation is locked until Time-In is recorded.</span>
                                </div>
                            </div>
                        @endif
                        <div class="grid gap-5 md:grid-cols-2">
                            <div style="background-color:#f8fafc;border:1px solid #e2e8f0;" class="rounded-xl p-4">
                                <label class="grid gap-2">
                                    <div class="flex items-center justify-between">
                                        <span class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-800">
                                            <span style="background-color:#0b2545;color:#ffffff;position:relative;z-index:10;cursor:pointer;" class="flex h-5 w-5 items-center justify-center rounded-md text-[11px] font-extrabold">S</span>
                                            Subjective <span class="text-rose-600">*</span>
                                        </span>
                                        <span class="text-[11px] text-slate-400">History &amp; Symptoms</span>
                                    </div>
                                    <textarea wire:model="subjective" rows="3" maxlength="10000" required placeholder="Chief complaint, onset, duration, and patient-reported symptoms..." style="background-color:#ffffff;border:1px solid #cbd5e1;" class="rounded-lg px-3.5 py-2.5 text-sm text-slate-900 transition placeholder:text-slate-400 focus:border-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-600/20"></textarea>
                                    @error('subjective') <small class="font-medium text-rose-700">{{ $message }}</small> @enderror
                                </label>
                            </div>

                            <div style="background-color:#f8fafc;border:1px solid #e2e8f0;" class="rounded-xl p-4">
                                <label class="grid gap-2">
                                    <div class="flex items-center justify-between">
                                        <span class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-800">
                                            <span style="background-color:#1d4ed8;color:#ffffff;" class="flex h-5 w-5 items-center justify-center rounded-md text-[11px] font-extrabold">O</span>
                                            Objective <span class="text-rose-600">*</span>
                                        </span>
                                        <span class="text-[11px] text-slate-400">Vitals &amp; Exam</span>
                                    </div>
                                    <textarea wire:model="objective" rows="3" maxlength="10000" required placeholder="Vital signs, physical examination findings, and clinical observations..." style="background-color:#ffffff;border:1px solid #cbd5e1;" class="rounded-lg px-3.5 py-2.5 text-sm text-slate-900 transition placeholder:text-slate-400 focus:border-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-600/20"></textarea>
                                    @error('objective') <small class="font-medium text-rose-700">{{ $message }}</small> @enderror
                                </label>
                            </div>
                            <div style="background-color:#f8fafc;border:1px solid #e2e8f0;" class="rounded-xl p-4">
                                <label class="grid gap-2">
                                    <div class="flex items-center justify-between">
                                        <span class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-800">
                                            <span style="background-color:#d97706;color:#ffffff;" class="flex h-5 w-5 items-center justify-center rounded-md text-[11px] font-extrabold">A</span>
                                            Assessment <span class="text-rose-600">*</span>
                                        </span>
                                        <span class="text-[11px] text-slate-400">Diagnosis</span>
                                    </div>
                                    <textarea wire:model="assessment" rows="3" maxlength="10000" required placeholder="Primary clinical impression, differential, and working diagnosis..." style="background-color:#ffffff;border:1px solid #cbd5e1;" class="rounded-lg px-3.5 py-2.5 text-sm text-slate-900 transition placeholder:text-slate-400 focus:border-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-600/20"></textarea>
                                    @error('assessment') <small class="font-medium text-rose-700">{{ $message }}</small> @enderror
                                </label>
                            </div>

                            <div style="background-color:#f8fafc;border:1px solid #e2e8f0;" class="rounded-xl p-4">
                                <label class="grid gap-2">
                                    <div class="flex items-center justify-between">
                                        <span class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-800">
                                            <span style="background-color:#047857;color:#ffffff;" class="flex h-5 w-5 items-center justify-center rounded-md text-[11px] font-extrabold">P</span>
                                            Plan <span class="text-rose-600">*</span>
                                        </span>
                                        <span class="text-[11px] text-slate-400">Treatment &amp; Follow-up</span>
                                    </div>
                                    <textarea wire:model="plan" rows="3" maxlength="10000" required placeholder="Medications, laboratory orders, patient instructions, and follow-up..." style="background-color:#ffffff;border:1px solid #cbd5e1;" class="rounded-lg px-3.5 py-2.5 text-sm text-slate-900 transition placeholder:text-slate-400 focus:border-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-600/20"></textarea>
                                    @error('plan') <small class="font-medium text-rose-700">{{ $message }}</small> @enderror
                                </label>
                            </div>
                        </div>

                        @error('appointmentId') <p class="text-sm font-medium text-rose-700">{{ $message }}</p> @enderror

                        <div style="border-top:1px solid #e2e8f0;padding-right:96px;position:relative;z-index:10;" class="flex flex-wrap items-center justify-between gap-4 pt-4">
                            <p class="flex items-center gap-1.5 text-xs text-slate-500">
                                <svg class="h-4 w-4 text-slate-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M10 1a4.5 4.5 0 00-4.5 4.5V9H5a2 2 0 00-2 2v6a2 2 0 002 2h10a2 2 0 002-2v-6a2 2 0 00-2-2h-.5V5.5A4.5 4.5 0 0010 1zm3 8V5.5a3 3 0 10-6 0V9h6z" clip-rule="evenodd" />
                                </svg>
                                <span>Saved notes become part of the patient's clinic record and are logged for audit compliance.</span>
                            </p>
                            <div class="flex items-center gap-2.5">
                                <button type="button" wire:click="cancelConsultation" style="background-color:#ffffff;border:1px solid #cbd5e1;color:#334155;" class="rounded-xl px-4 py-2 text-sm font-semibold transition hover:bg-slate-50">
                                    Cancel
                                </button>
                                @if ($selectedAppointmentTimedIn)
                                    <button type="submit" style="background-color:#0b2545;color:#ffffff;position:relative;z-index:10;cursor:pointer;" class="inline-flex items-center gap-2 rounded-xl px-5 py-2 text-sm font-semibold shadow-sm transition">
                                        Save consultation
                                    </button>
                                @else
                                    <button type="button" disabled style="background-color:#cbd5e1;color:#475569;cursor:not-allowed;" class="inline-flex items-center gap-2 rounded-xl px-5 py-2 text-sm font-semibold">
                                        Awaiting Time-In
                                    </button>
                                @endif
                            </div>
                        </div>
                    </form>
                </section>
            @else
            <section style="background-color:#ffffff;border:1px solid #dbe4f0;" class="overflow-hidden rounded-2xl shadow-sm">
                <div style="background-color:#f8fafc;border-bottom:1px solid #e2e8f0;" class="flex flex-wrap items-center justify-between gap-3 px-6 py-4">
                    <div>
                        <h2 style="color:#0b2545;" class="text-base font-bold">Appointments assigned to you</h2>
                        <p class="mt-0.5 text-xs text-slate-500">Only appointments assigned by Clinic Staff or an Administrator appear here.</p>
                    </div>
                    <span style="background-color:#eff6ff;color:#1e3a8a;border:1px solid #bfdbfe;" class="rounded-lg px-2.5 py-1 text-[11px] font-semibold">
                        Ready for consultation
                    </span>
                </div>

                <div class="divide-y divide-slate-100">
                    @forelse ($appointments as $appointment)
                        <article
                            wire:key="physician-appointment-{{ $appointment->id }}"
                            style="border-left:4px solid #0b2545;padding-right:110px;"
                            class="flex flex-wrap items-center justify-between gap-4 px-6 py-4 pr-14 transition hover:bg-slate-50/90"
                        >
                            <div class="space-y-1.5">
                                <div class="flex flex-wrap items-center gap-2.5">
                                    <p style="color:#0b2545;" class="text-[15px] font-bold">{{ $appointment->patient->full_name }}</p>
                                    @php($isTimedIn = $this->isPatientTimedIn($appointment))
                                    <span style="background-color:#fef3c7;color:#92400e;border:1px solid #fde68a;" class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-semibold">
                                        <span style="background-color:#f59e0b;" class="h-1.5 w-1.5 rounded-full"></span>
                                        {{ ucfirst(str_replace('_', ' ', $appointment->status)) }}
                                    </span>
                                    @if ($isTimedIn)
                                        <span style="background-color:#dcfce7;color:#166534;border:1px solid #bbf7d0;" class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-semibold">
                                            &#10003; Timed In
                                        </span>
                                    @else
                                        <span style="background-color:#fee2e2;color:#991b1b;border:1px solid #fecaca;" class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-semibold">
                                            Not Yet Timed In
                                        </span>
                                    @endif
                                </div>

                                <div class="flex flex-wrap items-center gap-2 text-xs text-slate-600">
                                    <span style="background-color:#f1f5f9;color:#0b2545;border:1px solid #e2e8f0;" class="rounded-md px-2 py-0.5 font-mono text-[11px] font-semibold">
                                        {{ $appointment->patient->patient_number }}
                                    </span>
                                    <span style="background-color:#eff6ff;color:#1d4ed8;" class="rounded-md px-2 py-0.5 font-medium">
                                        {{ $appointment->appointment_type }}
                                    </span>
                                    <span class="text-slate-300">&bull;</span>
                                    <span class="font-medium text-slate-600">{{ $appointment->scheduled_at->format('D, d M Y · h:i A') }}</span>
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    wire:click="startConsultation({{ $appointment->id }})"
                                    style="background-color:#0b2545;color:#ffffff;position:relative;z-index:10;cursor:pointer;"
                                    class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold shadow-sm transition hover:opacity-95"
                                >
                                    <span>Record consultation</span>
                                    <span style="color:#fbbf24;">&rarr;</span>
                                </button>
                            </div>
                        </article>
                    @empty
                        <div style="padding:56px 24px;" class="px-6 py-14 text-center">
                            <p style="color:#0b2545;" class="text-sm font-bold">No active appointments are assigned to your account.</p>
                            <p class="mt-1 text-xs text-slate-500">New assignments from Clinic Staff or an Administrator will show up here automatically.</p>
                        </div>
                    @endforelse
                </div>

                @if ($appointments->hasPages())
                    <div style="background-color:#f8fafc;border-top:1px solid #e2e8f0;" class="px-6 py-3">
                        @include('livewire.partials.clean-pagination', ['paginator' => $appointments, 'label' => 'consultations'])
                    </div>
                @endif
            </section>
            @endif
        </div>
    </main>
</div>
