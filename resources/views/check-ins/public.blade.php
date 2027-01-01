<x-guest-layout>
    <style>
html, body {
    height: 100dvh !important;
    overflow: hidden !important;
    margin: 0 !important;
    padding: 0 !important;
}
.public-checkin-scroll-root {
    height: calc(100dvh - 4.25rem) !important;
    max-height: calc(100dvh - 4.25rem) !important;
    width: 100% !important;
    overflow-y: auto !important;
    overflow-x: hidden !important;
    scroll-snap-type: none !important;
    scroll-behavior: smooth !important;
    position: relative !important;
    inset: auto !important;
}
.public-checkin-layout { max-width: 52rem; margin: 0 auto; width: 100%; padding: 0 1.25rem; display: flex; flex-direction: column; align-items: center; }
.public-checkin-left-scroll { width: 100%; max-width: 68rem; margin: 0 auto; }
.ai-hero-snap {
    min-height: calc(100dvh - 4.25rem) !important;
    height: calc(100dvh - 4.25rem) !important;
    display: flex !important;
    flex-direction: column !important;
    justify-content: center !important;
    scroll-snap-align: none !important;
    scroll-snap-stop: normal !important;
    padding: 0 0 2.75rem 0 !important;
    box-sizing: border-box !important;
}
.form-section-snap {
    min-height: calc(100dvh - 4.25rem) !important;
    scroll-snap-align: none !important;
    scroll-snap-stop: normal !important;
    margin-top: 1.5rem !important;
    padding-top: 1.5rem !important;
    padding-bottom: 5rem !important;
}
</style>
    

    <main
        id="public-checkin-scroll-root" class="public-checkin-scroll-root bg-slate-50"
        x-data="{
            selectedCampus: @js(old('campus', '')),
        previousCampus: @js(old('campus', '')),
        chooseCampus(campus) {
            const prev = this.previousCampus;
            this.selectedCampus = campus; window.__healthsyncActiveCampus = campus; const inp = document.querySelector('#patient-check-in-form input[name=campus]'); if (inp) { inp.value = campus; inp.dispatchEvent(new Event('change', { bubbles: true })); }
            this.previousCampus = campus;
            if (prev && prev !== campus) {
                window.dispatchEvent(new CustomEvent('healthsync-campus-switched', { detail: { campus, previous: prev } }));
            }
        },
            showSkipToForm: true,
            showClinicSidebar: false,
            liveProviders: [],
            async fetchLiveProviders() {
                try {
                    const res = await fetch('{{ route('patient-check-in.live-providers') }}', { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
                    if (res.ok) {
                        this.liveProviders = await res.json();
                    }
                } catch (e) {}
            },
            updateSkipButton() {
                const form = document.getElementById('patient-check-in-form');
                this.showSkipToForm = form !== null && form.getBoundingClientRect().top > window.innerHeight;
            },
        }"
        x-init="$nextTick(() => { const qCampus = (new URLSearchParams(window.location.search).get('campus') || '').trim().toLowerCase(); if (!selectedCampus && qCampus) { chooseCampus(qCampus.includes('anti') ? 'Antipolo' : 'QC'); } else if (selectedCampus) { chooseCampus(selectedCampus); } updateSkipButton(); }); fetchLiveProviders(); setInterval(() => fetchLiveProviders(), 2000); $watch('selectedCampus', (val, oldVal) => { if (val && oldVal && val !== oldVal) { window.dispatchEvent(new CustomEvent('healthsync-campus-switched', { detail: { campus: val, previous: oldVal } })); } })"
        x-on:scroll.window.passive="updateSkipButton()"
        x-on:healthsync-switch-campus.window="selectedCampus = $event.detail.campus"
    >
        {{-- Campus Selection Popup Modal (Shows before Guided Intake & Form) --}}
        <div
            id="public-campus-modal"
            x-show="selectedCampus === ''"
            x-bind:style="selectedCampus === '' ? 'display: flex; position: fixed; inset: 0; z-index: 99999; align-items: center; justify-content: center; background: rgba(2, 6, 23, 0.75); padding: 1rem; backdrop-filter: blur(4px);' : 'display: none;'"
            style="{{ old('campus') || request()->filled('campus') ? 'display: none;' : 'display: flex; position: fixed; inset: 0; z-index: 99999; align-items: center; justify-content: center; background: rgba(2, 6, 23, 0.75); padding: 1rem; backdrop-filter: blur(4px);' }}"
            class="fixed inset-0 flex items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="public-campus-heading"
        >


            <div class="w-full max-w-md overflow-hidden rounded-3xl border border-blue-100 bg-white shadow-2xl">
                <div class="bg-[#192f52] px-6 py-6 text-center text-white">
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-cyan-200">World Citi Colleges · HealthSyncAI</p>
                    <h2 id="public-campus-heading" class="mt-2 text-2xl font-bold tracking-tight">Select Your Campus</h2>
                    <p class="mt-1 text-sm text-blue-100">Choose your campus clinic before starting intake or booking.</p>
                </div>

                <div class="grid grid-cols-1 gap-3 p-6 sm:grid-cols-2">
                    <button
                        type="button"
                        onclick="window.forceSelectPublicCampus && window.forceSelectPublicCampus('QC')" x-on:click="chooseCampus('QC')"
                        class="flex flex-col items-center justify-center rounded-2xl border-2 border-blue-100 bg-blue-50/50 p-5 text-center transition hover:border-[#192f52] hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-600"
                    >
                        <span class="text-lg font-bold text-[#192f52]">Quezon City</span>
                        <span class="mt-1 text-xs font-medium text-slate-600">WCC QC Campus Clinic</span>
                    </button>

                    <button
                        type="button"
                        onclick="window.forceSelectPublicCampus && window.forceSelectPublicCampus('Antipolo')" x-on:click="chooseCampus('Antipolo')"
                        class="flex flex-col items-center justify-center rounded-2xl border-2 border-blue-100 bg-blue-50/50 p-5 text-center transition hover:border-[#192f52] hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-600"
                    >
                        <span class="text-lg font-bold text-[#192f52]">Antipolo</span>
                        <span class="mt-1 text-xs font-medium text-slate-600">WCC Antipolo Campus Clinic</span>
                    </button>
                </div>
            </div>
        </div>

    

        <header x-cloak x-show="selectedCampus !== ''" class="public-portal-header sticky top-0 z-50 border-b border-slate-200 bg-white">
            

<div class="mx-auto flex max-w-6xl flex-col items-start gap-2 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:px-6">
                <a href="{{ route('patient-check-in') }}" class="flex min-w-0 items-center gap-3 font-semibold tracking-tight text-slate-900">
                    <x-wcc-logo image-class="h-8 w-auto" />
                    <span>HealthSyncAI <span class="ml-2 text-[10px] font-medium uppercase tracking-wide text-slate-500">Clinic portal</span></span>
                </a>
                <div class="public-portal-pills flex flex-wrap items-center gap-3">
                    <button
                        type="button"
                        x-cloak
                        x-show="selectedCampus !== ''"
                        onclick="const m = document.getElementById('public-campus-modal'); if (m) { m.style.display = 'flex'; }" x-on:click="if (selectedCampus) previousCampus = selectedCampus; selectedCampus = ''"
                        class="inline-flex items-center gap-1.5 rounded-full border border-blue-200 bg-blue-50 px-3 py-1 text-xs font-semibold text-[#192f52] hover:bg-blue-100"
                    >
                        <span x-text="selectedCampus === 'QC' ? 'Quezon City Campus' : 'Antipolo Campus'"></span>
                        <span class="text-blue-600 underline">Switch</span>
                    </button>
                    <button
                        type="button"
                        x-on:click="showClinicSidebar = true"
                        style="background: linear-gradient(135deg, #192f52 0%, #2563eb 100%); color: #ffffff; padding: 0.55rem 1.15rem; border-radius: 9999px; font-size: 0.82rem; font-weight: 700; display: inline-flex; align-items: center; gap: 0.5rem; box-shadow: 0 4px 12px rgba(25, 47, 82, 0.22); border: none; cursor: pointer;"
                    >
                        <span style="width: 0.55rem; height: 0.55rem; border-radius: 9999px; background-color: #4ade80; display: inline-block;"></span>
                        <span>Clinic Info &amp; Doctors On Duty</span>
                        <span aria-hidden="true">→</span>
                    </button>
                    
                </div>
            </div>
        </header>



    <div class="w-full px-4 pt-1 sm:px-6">
    
<div class="public-checkin-layout">
        <div class="public-checkin-left-scroll space-y-6">
<div class="ai-hero-snap">


                        
                        <aside
    x-cloak
    x-data="{ atTopSection: true }"
    x-init="const r = document.getElementById('public-checkin-scroll-root'); if (r) { r.addEventListener('scroll', () => { atTopSection = r.scrollTop < (r.clientHeight * 0.45); }, { passive: true }); }"
    x-show="selectedCampus !== '' && atTopSection"
    x-transition:enter="transition-all ease-out duration-500"
    x-transition:enter-start="opacity-0 translate-x-10"
    x-transition:enter-end="opacity-100 translate-x-0"
    x-transition:leave="transition-all ease-in duration-300"
    x-transition:leave-start="opacity-100 translate-x-0"
    x-transition:leave-end="opacity-0 translate-x-10"
    class="healthsync-side-float"
    aria-label="Direct to Check-In Form"
    style="padding: 0.95rem 1.05rem !important; border-radius: 1rem !important; background: rgba(255, 255, 255, 0.97) !important; backdrop-filter: blur(8px) !important; border: 1.5px solid #cbd5e1 !important; box-shadow: 0 16px 32px -8px rgba(15, 23, 42, 0.18) !important;"
>
    <p style="margin: 0 0 0.7rem 0 !important; font-size: 0.76rem !important; line-height: 1.45 !important; color: #334155 !important;">
        <strong style="color: #0f172a !important; display: block !important; margin-bottom: 0.25rem !important; font-size: 0.8rem !important;">Why chat first?</strong>
        Talking with our AI helps clinic staff review your concerns in advance—or you can scroll down anytime to fill out the form directly.
    </p>
    <button
        type="button"
        onclick="const f = document.getElementById('checkin-form-section'); const r = document.getElementById('public-checkin-scroll-root'); if (f && r) { const top = Math.max(0, f.getBoundingClientRect().top - r.getBoundingClientRect().top + r.scrollTop); r.scrollTo({ top, behavior: 'smooth' }); } else if (f) { f.scrollIntoView({ behavior: 'smooth', block: 'start' }); }"
        style="width: 100% !important; display: inline-flex !important; align-items: center !important; justify-content: center !important; gap: 0.4rem !important; padding: 0.5rem 0.9rem !important; border-radius: 9999px !important; background: #102a56 !important; color: #ffffff !important; font-size: 0.78rem !important; font-weight: 700 !important; border: none !important; cursor: pointer !important; box-shadow: 0 6px 14px rgba(16, 42, 86, 0.25) !important; animation: healthsyncFloatDown 1.8s ease-in-out infinite !important;"
    >
        <span>Form</span>
        <span aria-hidden="true" style="font-size: 0.95rem !important; line-height: 1 !important;">↓</span>
    </button>
</aside>
                        @include('check-ins.guided-intake')
                    </div>

        <section id="checkin-form-section" style="scroll-margin-top: 5rem; padding-top: 5.25rem !important;" class="form-section-snap rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-8">
<div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
    <span class="text-xs font-medium text-slate-500">Need help filling this out?</span>
    <button type="button" onclick="const r=document.getElementById('public-checkin-scroll-root'); if(r) r.scrollTo({top:0,behavior:'smooth'});" class="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-800 hover:bg-blue-100">
        ↑ Back to AI Assistant
    </button>
</div>
            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Patient check-in</p>
            <h1 class="mt-2 text-2xl font-semibold tracking-tight text-slate-900 sm:text-3xl">Submit your information</h1>
            <p class="mt-3 text-sm leading-6 text-slate-600">
                @if ($patient)
                    Confirm your saved details and provide information for this visit. Clinic staff will review your check-in before adding you to the queue.
                @else
                    New and returning patients can use this form. Clinic staff will review your details before adding you to the queue. Submitting this form does not register you in the queue.
                @endif
            </p>

            @if (session('status'))
                <p class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800" role="status">{{ session('status') }}</p>
            @endif

            <div class="mt-4 flex items-start gap-2.5 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-xs font-medium text-sky-900">
    <span aria-hidden="true" class="text-base leading-none">😷</span>
    <span><strong>Clinic Health &amp; Safety Reminder:</strong> Please wear a face mask whenever entering the clinic or attending your clinic appointment.</span>
</div>
<form
                id="patient-check-in-form"
                method="POST"
                action="{{ request()->getRequestUri() }}"
                class="mt-7 space-y-5"
                x-data="{
                    hasHealthCard: @js((bool) old('has_health_card', $patient !== null && is_array($patient->health_examination_card) && $patient->health_examination_card !== [])),
            visitType: @js(old('visit_type', 'walk_in')),
                    selectedDate: @js(old('requested_date', \App\Support\ClinicTime::today()->toDateString())),
                    selectedTime: @js(old('requested_time', '')),
                    availableSlots: [],
                    loadingSlots: false,
        aiLockedSchedule: false,
                    slotError: '',
                    async loadAvailableSlots() {
                        this.availableSlots = [];
                        this.slotError = '';
                        if (! this.selectedDate) return;
                        this.loadingSlots = true;
                        try {
                            const response = await fetch('{{ route('patient-appointments.availability') }}?date=' + encodeURIComponent(this.selectedDate), { headers: { Accept: 'application/json' } });
                            if (! response.ok) throw new Error('Availability could not be loaded.');
                            const data = await response.json();
                            this.availableSlots = data.slots;
                        } catch (error) {
                            this.slotError = 'Could not load appointment times. Please try again.';
                        } finally {
                            this.loadingSlots = false;
                        }
                    }
                }"
                x-init="if (visitType === 'online_appointment') loadAvailableSlots()"
            @healthsync-autofill-appointment.window="async (e) => { const d = e.detail || {}; if (d.has_health_card) { hasHealthCard = true; } if (d.should_book_online || d.date || d.time) { visitType = 'online_appointment'; aiLockedSchedule = true; if (d.date) { selectedDate = d.date; } await loadAvailableSlots(); } if (d.time) { await $nextTick(); const norm = String(d.time).trim().slice(0, 5); const match = (availableSlots || []).find(s => String(s.time).startsWith(norm)); selectedTime = match ? match.time : norm; } }"
            >
        

                @csrf
                @if ($errors->any())
                    <div role="alert" class="rounded-2xl border border-rose-300 bg-rose-50 px-4 py-3 text-xs text-rose-900">
                        <p class="font-bold">Please check the following before submitting:</p>
                        <ul class="mt-1 list-disc pl-4 space-y-0.5">
                            @foreach ($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                                <input type="hidden" name="campus" x-model="selectedCampus">
                <input type="hidden" name="symptom_main_complaint">

                <input type="hidden" name="symptom_symptoms">
                <input type="hidden" name="symptom_started_when">
                <input type="hidden" name="symptom_duration_days">
                <input type="hidden" name="symptom_severity">
                <input type="hidden" name="symptom_frequency">
                <input type="hidden" name="symptom_other_concerns">
                <fieldset class="rounded-2xl border border-slate-200 p-4">
                    <legend class="px-2 text-sm font-semibold text-slate-700">How would you like to visit?</legend>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <label class="flex min-h-12 cursor-pointer items-center gap-3 rounded-xl border border-slate-200 px-4 py-3 text-sm text-slate-700">
                            <input type="radio" name="visit_type" value="walk_in" x-model="visitType" @change="visitType = 'walk_in'" class="border-slate-300 text-blue-700 focus:ring-blue-600">
                            Walk-in check-in
                        </label>
                        <label class="flex min-h-12 cursor-pointer items-center gap-3 rounded-xl border border-slate-200 px-4 py-3 text-sm text-slate-700">
                            <input type="radio" name="visit_type" value="online_appointment" x-model="visitType" @change="visitType = 'online_appointment'; loadAvailableSlots()" class="border-slate-300 text-blue-700 focus:ring-blue-600">
                            Request an online appointment
                        </label>
                    </div>
                    @error('visit_type') <span class="mt-2 block text-sm text-rose-600">{{ $message }}</span> @enderror
                </fieldset>

                <fieldset x-cloak x-show="visitType === 'online_appointment'" class="grid grid-cols-1 gap-4 rounded-2xl border border-blue-100 bg-blue-50/50 p-4 sm:grid-cols-2">
                    <legend class="px-2 text-sm font-semibold text-slate-700">Choose an available appointment</legend>
                    <label class="text-sm font-medium text-slate-700">Date
                        <input
                            name="requested_date"
                            type="date"
                            x-model="selectedDate"
                            min="{{ \App\Support\ClinicTime::today()->toDateString() }}"
                            max="{{ \App\Support\ClinicTime::today()->addDays(90)->toDateString() }}"
                            @change="loadAvailableSlots()" :disabled="aiLockedSchedule"
                            :required="visitType === 'online_appointment'"
                            class="mt-2 block min-h-11 w-full rounded-xl border-slate-300 text-sm"
                        >
                        <template x-if="aiLockedSchedule"><input type="hidden" name="requested_date" :value="selectedDate"></template>
                                    @error('requested_date') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Time
                        <select
                            name="requested_time"
                            x-model="selectedTime"
                            :required="visitType === 'online_appointment'"
                            :disabled="aiLockedSchedule || loadingSlots || availableSlots.length === 0"
                            class="mt-2 block min-h-11 w-full rounded-xl border-slate-300 text-sm disabled:bg-slate-100"
                        >
                            <option value="" x-text="loadingSlots ? 'Checking availability…' : (availableSlots.length ? 'Select an open time' : 'No times available')"></option>
                            <template x-for="slot in availableSlots" :key="slot.time">
                                <option :value="slot.time" :disabled="!aiLockedSchedule && !!slot.cutoff_blocked" x-text="slot.cutoff_blocked && !aiLockedSchedule ? `${slot.label} — Reserved for Staff Review (Cutoff Rule)` : `${slot.label} — ${slot.remaining} available`"></option>
                            </template>
                        </select>
                        <template x-if="aiLockedSchedule"><input type="hidden" name="requested_time" :value="selectedTime"></template>
                                    @error('requested_time') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <p class="text-xs leading-5 text-slate-600 sm:col-span-2" x-show="!loadingSlots && availableSlots.length === 0">No appointment times are available on this date. Choose another weekday. Requests remain subject to clinic staff review.</p>
                    <p class="text-xs text-rose-700 sm:col-span-2" x-show="slotError" x-text="slotError"></p>
                    <p class="text-xs leading-5 text-slate-600 sm:col-span-2">Available times are weekdays, 8:00 AM–4:30 PM, with up to {{ $hourlyCapacity }} appointments per hour. Requests count toward capacity but are not confirmed until clinic staff review them. Provide an email address for appointment updates.</p>
                </fieldset>

                <label class="block text-sm font-medium text-slate-700">Reason for visit <span class="font-normal text-slate-400">Optional</span>
                    <input type="hidden" name="symptom_summary" id="ai-symptom-summary-input" value="{{ old('symptom_summary') }}">
                    <textarea name="reason_for_visit" x-ref="reasonForVisit" :disabled="aiLockedSchedule" rows="4" maxlength="4000" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">{{ old('reason_for_visit') }}</textarea>
                                <template x-if="aiLockedSchedule"><input type="hidden" name="reason_for_visit" :value="$refs.reasonForVisit ? $refs.reasonForVisit.value : ''"></template>
                    @error('reason_for_visit') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                </label>
                <details class="rounded-2xl border border-slate-200 p-4">
                    <summary class="cursor-pointer text-sm font-semibold text-slate-700">Basic clinic measurements <span class="font-normal text-slate-400">Optional</span></summary>
                    <fieldset class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <legend class="px-2 text-sm font-semibold text-slate-700">Optional measurements</legend>
                    <label class="text-sm font-medium text-slate-700">Height (cm)
                        <input name="height_cm" type="number" step="0.1" min="30" max="250" value="{{ old('height_cm') }}" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('height_cm') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Weight (kg)
                        <input name="weight_kg" type="number" step="0.1" min="1" max="500" value="{{ old('weight_kg') }}" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('weight_kg') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Blood pressure
                        <input name="blood_pressure" value="{{ old('blood_pressure') }}" maxlength="20" placeholder="120/80" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('blood_pressure') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Temperature (C)
                        <input name="temperature_c" type="number" step="0.1" min="25" max="45" value="{{ old('temperature_c') }}" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('temperature_c') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Pulse (bpm)
                        <input name="pulse_rate" type="number" min="20" max="300" value="{{ old('pulse_rate') }}" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('pulse_rate') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Respiratory rate
                        <input name="respiratory_rate" type="number" min="4" max="80" value="{{ old('respiratory_rate') }}" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('respiratory_rate') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Oxygen saturation (%)
                        <input name="oxygen_saturation" type="number" step="0.1" min="50" max="100" value="{{ old('oxygen_saturation') }}" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('oxygen_saturation') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    </fieldset>
                </details>
                                <div x-cloak x-show="hasHealthCard" class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-xs font-semibold text-emerald-900">✓ WCC School Health Examination Card is already on file. Confirm your Student ID &amp; Name below and submit your visit.</p>
        <button type="button" @click="hasHealthCard = false" class="text-xs font-semibold text-blue-700 underline">Update Health Card Instead</button>
    </div>
    <input type="hidden" name="has_health_card" :value="hasHealthCard ? 1 : 0">
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <label class="text-xs font-semibold text-slate-700">Student ID <span class="text-rose-600">*</span><input type="text" name="identity_number" value="{{ old('identity_number') }}" :disabled="!hasHealthCard" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-sm" required></label>
        <label class="text-xs font-semibold text-slate-700">First Name *<input type="text" name="first_name" value="{{ old('first_name', $patient?->first_name) }}" :disabled="!hasHealthCard" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-sm"></label>
        <label class="text-xs font-semibold text-slate-700">Last Name *<input type="text" name="last_name" value="{{ old('last_name', $patient?->last_name) }}" :disabled="!hasHealthCard" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-sm"></label>
        <label class="text-xs font-semibold text-slate-700">Email Address <span class="text-rose-600">*</span><input type="email" name="email" required value="{{ old('email', $patient?->email) }}" :disabled="!hasHealthCard" placeholder="you@example.com" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-sm"></label>
    </div>
</div>
<div x-show="!hasHealthCard" x-bind:inert="hasHealthCard" x-effect="$el.querySelectorAll('input, select, textarea').forEach(el => { el.disabled = hasHealthCard; if (hasHealthCard) el.removeAttribute('required'); })">
    @include('check-ins.partials.health-examination-card')
</div>

                <label class="flex items-start gap-3 text-sm leading-5 text-slate-600">
                    <input type="checkbox" name="consent_given" value="1" required @checked(old('consent_given')) class="mt-1 rounded border-slate-300 text-blue-700 focus:ring-blue-600">
                    <span>I consent to the clinic using this information for my visit, including any guided-intake answers and health/vaccination records I submit. The summary will be saved with this request and linked to my patient record when staff verifies it. Only authorized clinic personnel can review it.
                        @error('consent_given') <span class="block text-rose-600">{{ $message }}</span> @enderror
                    </span>
                </label>

                <button type="submit" class="min-h-12 w-full rounded-xl bg-[#192f52] px-4 py-3 font-semibold text-white shadow-sm transition hover:bg-[#29456c] focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-2">
                    Submit appointment <span aria-hidden="true">→</span>
                </button>
            </form>
            <p class="mt-5 text-xs leading-5 text-slate-500">Please do not use this form for urgent medical needs. Contact clinic staff directly for urgent assistance.</p>
        </section>

        
                        <div
            x-cloak
            x-show="showClinicSidebar"
            x-on:keydown.escape.window="showClinicSidebar = false"
            style="position: fixed; inset: 0; z-index: 60;"
            role="dialog"
            aria-modal="true"
            aria-label="Clinic Information and Doctors on Duty"
        >
            <div
                x-show="showClinicSidebar"
                x-transition.opacity
                x-on:click="showClinicSidebar = false"
                style="position: fixed; inset: 0; background-color: rgba(15, 23, 42, 0.55); backdrop-filter: blur(2px);"
            ></div>
            <aside
                x-show="showClinicSidebar"
                x-transition:enter="transition ease-out duration-200 transform"
                x-transition:enter-start="translate-x-full"
                x-transition:enter-end="translate-x-0"
                x-transition:leave="transition ease-in duration-150 transform"
                x-transition:leave-start="translate-x-0"
                x-transition:leave-end="translate-x-full"
                style="position: fixed; top: 0; right: 0; bottom: 0; z-index: 61; width: 100%; max-width: 27rem; height: 100dvh; overflow-y: auto; background-color: #f1f5f9; box-shadow: -12px 0 35px rgba(15, 23, 42, 0.25); padding: 1.25rem; display: flex; flex-direction: column; gap: 1.15rem;"
            >
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; padding-bottom: 0.75rem; margin-bottom: 1.15rem; border-bottom: 1px solid #cbd5e1;">
                    <div>
                        <p style="margin: 0; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.08em; color: #64748b; text-transform: uppercase;">WCC Clinic Sidebar</p>
                        <h2 style="margin: 0.1rem 0 0 0; font-size: 1rem; font-weight: 700; color: #192f52;">Doctors, Hours &amp; Guide</h2>
                    </div>
                    <button
                        type="button"
                        x-on:click="showClinicSidebar = false"
                        style="display: inline-flex; align-items: center; justify-content: center; border-radius: 9999px; border: 1px solid #cbd5e1; background-color: #ffffff; color: #1e293b; padding: 0.35rem 0.75rem; font-size: 0.75rem; font-weight: 700; cursor: pointer;"
                    >
                        ✕ Close
                    </button>
                </div>


                        {{-- Live Clinic Provider Presence (In / Out - Real-Time 2s Polling) --}}
            <div style="background-color: #ffffff; border: 1px solid #cbd5e1; color: #172b4d; border-radius: 1rem; box-shadow: 0 1px 3px rgba(15,23,42,0.06); margin-bottom: 1.15rem;">
                <div style="background: linear-gradient(135deg, #1c3559 0%, #122744 100%); color: #ffffff; padding: 0.9rem 1.2rem; border-top-left-radius: 1rem; border-top-right-radius: 1rem;">
                    <p style="letter-spacing: 0.05em; margin: 0; font-size: 0.75rem; font-weight: 800; text-transform: uppercase;">Clinic Doctors &amp; Dentists On Duty</p>
                    <p style="color: #dbeafe; margin: 0.2rem 0 0 0; font-size: 0.72rem;">Live clinic presence updated automatically</p>
                </div>
                <div style="padding: 1rem 1.2rem; display: flex; flex-direction: column; gap: 0.6rem;">
                    <template x-for="prov in liveProviders.filter(p => p.campus === (selectedCampus || 'QC'))" :key="prov.id">
                        <div
                            :style="'display: flex; flex-direction: row; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 0.7rem 0.85rem; border-radius: 0.85rem; transition: all 0.2s ease; ' + (prov.in_clinic ? 'background-color: #f0fdf4; border: 1.5px solid #86efac; box-shadow: 0 2px 6px rgba(22, 163, 74, 0.08);' : 'background-color: #f8fafc; border: 1px solid #e2e8f0;')"
                        >
                            <div style="display: flex; align-items: center; gap: 0.65rem; min-width: 0; flex: 1;">
                                <div
                                    :style="'width: 2.1rem; height: 2.1rem; border-radius: 0.65rem; display: flex; align-items: center; justify-content: center; font-size: 0.8rem; font-weight: 800; flex-shrink: 0; ' + (prov.in_clinic ? 'background-color: #dcfce7; color: #15803d; border: 1px solid #86efac;' : 'background-color: #e2e8f0; color: #475569;')"
                                    x-text="(prov.name || 'D').trim().charAt(0).toUpperCase()"
                                ></div>
                                <div style="min-width: 0; flex: 1;">
                                    <p style="margin: 0; font-size: 0.82rem; font-weight: 700; color: #0f172a; line-height: 1.25; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" x-text="prov.name"></p>
                                    <p style="margin: 0.15rem 0 0 0; font-size: 0.68rem; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: 0.04em;" x-text="prov.role_label"></p>
                                </div>
                            </div>
                            <span
                                :style="'flex-shrink: 0; white-space: nowrap; display: inline-flex; align-items: center; gap: 0.38rem; font-size: 0.7rem; font-weight: 700; padding: 0.28rem 0.72rem; border-radius: 9999px; letter-spacing: 0.01em; ' + (prov.in_clinic ? 'background-color: #16a34a; color: #ffffff; box-shadow: 0 2px 5px rgba(22, 163, 74, 0.25);' : 'background-color: #e2e8f0; color: #475569;')"
                            >
                                <span
                                    :style="'width: 0.45rem; height: 0.45rem; border-radius: 9999px; display: inline-block; ' + (prov.in_clinic ? 'background-color: #bbf7d0;' : 'background-color: #94a3b8;')"
                                ></span>
                                <span x-text="prov.in_clinic ? 'In Clinic' : 'Out'"></span>
                            </span>
                        </div>
                    </template>
                    <p
                        x-show="liveProviders.filter(p => p.campus === (selectedCampus || 'QC')).length === 0"
                        style="margin: 0; font-size: 0.75rem; color: #64748b;"
                    >No active providers listed for this campus.</p>
                </div>
            </div>

                            {{-- 2. Campus-Specific Contact & Official Updates --}}
                <template x-if="selectedCampus === 'Antipolo'">
                    <div style="background-color: #ffffff; border: 1px solid #cbd5e1; color: #172b4d; height: auto !important; overflow: visible !important; margin-bottom: 1.15rem;" class="rounded-2xl shadow-sm">
                        <div style="background: linear-gradient(135deg, #1c3559 0%, #122744 100%); color: #ffffff; padding: 1.1rem 1.3rem; border-top-left-radius: 1rem; border-top-right-radius: 1rem;">
                            <p style="letter-spacing: 0.05em; margin: 0; font-size: 0.78rem;" class="font-bold uppercase">WCC Antipolo Clinic</p>
                            <p style="color: #dbeafe; margin: 0.25rem 0 0 0; font-size: 0.75rem;" class="font-normal">Contact &amp; Official Updates</p>
                        </div>
                        <div style="padding: 1.25rem 1.3rem; display: flex; flex-direction: column; gap: 1.1rem;">
                            <div style="display: flex; flex-direction: column; gap: 0.55rem;">
                                <p style="color: #1c3559; letter-spacing: 0.05em; margin: 0; font-size: 0.72rem;" class="font-bold uppercase">How to Reach Us</p>
                                <p style="color: #334155; margin: 0; font-size: 0.8rem; line-height: 1.45;"><strong style="color: #0f172a;">Facebook / Messenger:</strong> <a href="https://www.facebook.com/profile.php?id=100089281597715" target="_blank" rel="noopener noreferrer" style="color: #1c3559;" class="font-semibold underline">WCC Antipolo Clinic</a></p>
                                <p style="color: #334155; margin: 0; font-size: 0.8rem; line-height: 1.45; word-break: break-word;"><strong style="color: #0f172a;">Email:</strong> <a href="mailto:clinicwccantipolo@gmail.com" style="color: #1c3559;" class="font-semibold underline">clinicwccantipolo@gmail.com</a></p>
                            </div>
                        </div>
                    </div>
                </template>

                <template x-if="selectedCampus !== 'Antipolo'">
                    <div style="background-color: #ffffff; border: 1px solid #cbd5e1; color: #172b4d; height: auto !important; overflow: visible !important; margin-bottom: 1.15rem;" class="rounded-2xl shadow-sm">
                        <div style="background: linear-gradient(135deg, #1c3559 0%, #122744 100%); color: #ffffff; padding: 1.1rem 1.3rem; border-top-left-radius: 1rem; border-top-right-radius: 1rem;">
                            <p style="letter-spacing: 0.05em; margin: 0; font-size: 0.78rem;" class="font-bold uppercase">WCC QC Campus Dental &amp; Medical Clinic</p>
                            <p style="color: #dbeafe; margin: 0.25rem 0 0 0; font-size: 0.75rem;" class="font-normal">Contact &amp; Official Updates</p>
                        </div>
                        <div style="padding: 1.25rem 1.3rem; display: flex; flex-direction: column; gap: 1.1rem;">
                            <div style="display: flex; flex-direction: column; gap: 0.55rem;">
                                <p style="color: #1c3559; letter-spacing: 0.05em; margin: 0; font-size: 0.72rem;" class="font-bold uppercase">How to Reach Us</p>
                                <p style="color: #334155; margin: 0; font-size: 0.8rem; line-height: 1.45;"><strong style="color: #0f172a;">Contact Number:</strong> <a href="tel:09398960296" style="color: #1c3559;" class="font-semibold underline">0939-896-0296</a></p>
                                <p style="color: #334155; margin: 0; font-size: 0.8rem; line-height: 1.45;"><strong style="color: #0f172a;">Facebook / Messenger:</strong> <a href="https://www.facebook.com/cdmc.nurses.len.eda" target="_blank" rel="noopener noreferrer" style="color: #1c3559;" class="font-semibold underline">Cdmc Nurses</a></p>
                                <p style="color: #334155; margin: 0; font-size: 0.8rem; line-height: 1.45; word-break: break-word;"><strong style="color: #0f172a;">Email:</strong> <a href="mailto:campusdentalmedicalclinic@gmail.com" style="color: #1c3559;" class="font-semibold underline">campusdentalmedicalclinic@gmail.com</a></p>
                            </div>
                            <div style="background-color: #f8fafc; border: 1px solid #cbd5e1; padding: 0.95rem 1.1rem; display: flex; flex-direction: column; gap: 0.35rem; height: auto !important;" class="rounded-xl">
                                <p style="color: #1c3559; letter-spacing: 0.05em; margin: 0; font-size: 0.72rem;" class="font-bold uppercase">For the Latest Announcement</p>
                                <p style="color: #0f172a; margin: 0; font-size: 0.8rem; line-height: 1.45;"><strong style="color: #0f172a;">Facebook Page:</strong> <a href="https://www.facebook.com/wccqc.cdmc" target="_blank" rel="noopener noreferrer" style="color: #1c3559;" class="font-semibold underline">WCC QC Campus Dental and Medical Clinic</a></p>
                            </div>
                        </div>
                    </div>
                </template>

                {{-- 3. How Check-In Works --}}
            <div style="background: linear-gradient(160deg, #1c3559 0%, #122744 100%); color: #ffffff; padding: 1.25rem 1.3rem; display: flex; flex-direction: column; gap: 0.9rem;" class="rounded-2xl shadow-sm">
                <div>
                    <p style="color: #93c5fd; letter-spacing: 0.08em; margin: 0;" class="text-[10px] font-bold uppercase">A simple start to your visit</p>
                    <h2 style="margin: 0.25rem 0 0 0;" class="text-base font-bold text-white">How check-in works</h2>
                </div>
                <div style="display: flex; flex-direction: column; gap: 0.75rem;" class="text-xs">
                    <div class="flex items-start gap-2.5">
                        <span style="background-color: rgba(255,255,255,0.14); color: #93c5fd; width: 1.55rem; height: 1.55rem;" class="mt-0.5 inline-flex shrink-0 items-center justify-center rounded-lg text-[11px] font-bold">01</span>
                        <div><p style="margin: 0;" class="font-semibold text-white">Submit your details</p><p style="color: #dbeafe; margin: 0.15rem 0 0 0;" class="leading-4">Complete this secure appointment and check-in form.</p></div>
                    </div>
                    <div class="flex items-start gap-2.5">
                        <span style="background-color: rgba(255,255,255,0.14); color: #93c5fd; width: 1.55rem; height: 1.55rem;" class="mt-0.5 inline-flex shrink-0 items-center justify-center rounded-lg text-[11px] font-bold">02</span>
                        <div><p style="margin: 0;" class="font-semibold text-white">Staff verification</p><p style="color: #dbeafe; margin: 0.15rem 0 0 0;" class="leading-4">Clinic staff review your information before registration.</p></div>
                    </div>
                    <div class="flex items-start gap-2.5">
                        <span style="background-color: rgba(255,255,255,0.14); color: #93c5fd; width: 1.55rem; height: 1.55rem;" class="mt-0.5 inline-flex shrink-0 items-center justify-center rounded-lg text-[11px] font-bold">03</span>
                        <div><p style="margin: 0;" class="font-semibold text-white">Join the queue</p><p style="color: #dbeafe; margin: 0.15rem 0 0 0;" class="leading-4">You will be queued after your details are verified.</p></div>
                    </div>
                </div>
                <p style="border-top: 1px solid rgba(255,255,255,0.16); color: #cbd5e1; margin: 0;" class="pt-2.5 text-[11px]">Your information is visible only to authorized clinic personnel.</p>
            </div>
        </aside>
        </div>
    </div>
</div>
@include('partials.floating-toast')

<!-- Floating Side Helper Card -->

</main>
<script>
(function() {
    let isSnapping = false;
    window.addEventListener('wheel', function(e) {
        const root = document.getElementById('public-checkin-scroll-root');
        const formSec = document.getElementById('checkin-form-section');
        if (!root || !formSec) return;

        if (e.target && e.target.closest && e.target.closest('[x-ref="chatFeed"], .guided-chat-scroll, .overflow-y-auto:not(#public-checkin-scroll-root)')) {
            return;
        }

        const targetTop = Math.max(0, formSec.getBoundingClientRect().top - root.getBoundingClientRect().top + root.scrollTop);

        // On AI Hero -> scroll down snaps cleanly to the form
        if (e.deltaY > 5 && root.scrollTop < targetTop - 20) {
            e.preventDefault();
            if (isSnapping) return;
            isSnapping = true;
            root.scrollTo({ top: targetTop, behavior: 'smooth' });
            setTimeout(() => { isSnapping = false; }, 600);
        }
        // At top edge of the form -> scroll up snaps cleanly back to AI Hero
        else if (e.deltaY < -5 && root.scrollTop > 0 && root.scrollTop <= targetTop + 40) {
            e.preventDefault();
            if (isSnapping) return;
            isSnapping = true;
            root.scrollTo({ top: 0, behavior: 'smooth' });
            setTimeout(() => { isSnapping = false; }, 600);
        }
    }, { passive: false, capture: true });
})();
</script>
<script>
window.forceSelectPublicCampus = function(campus) {
    const m = document.getElementById('public-campus-modal');
    if (m) m.style.display = 'none';
    window.__healthsyncActiveCampus = campus;
    const inp = document.querySelector('#patient-check-in-form input[name=campus]');
    if (inp) { inp.value = campus; inp.dispatchEvent(new Event('change', { bubbles: true })); }
};
document.addEventListener('DOMContentLoaded', function() {
    const q = (new URLSearchParams(window.location.search).get('campus') || '').trim().toLowerCase();
    const m = document.getElementById('public-campus-modal');
    if (q && m) {
        window.forceSelectPublicCampus(q.includes('anti') ? 'Antipolo' : 'QC');
    } else if (m && !@js((bool) old('campus'))) {
        m.style.display = 'flex';
    }
});
</script>
</x-guest-layout>

<style>
footer {
    display: none !important;
}
.healthsync-side-float {
    position: fixed;
    right: 1.5rem;
    top: calc(52% - 5.25rem);
    z-index: 40;
    width: 16.5rem;
    box-sizing: border-box;
}
@media (max-width: 1340px), (pointer: coarse) {
    .public-checkin-scroll-root {
        scroll-snap-type: none !important;
        touch-action: pan-y !important;
        -webkit-overflow-scrolling: touch !important;
        scroll-behavior: smooth !important;
        padding-bottom: 3rem !important;
    }
    .public-portal-header > div {
        padding: 0.55rem 0.85rem !important;
        gap: 0.45rem !important;
    }
    .public-portal-pills {
        width: 100% !important;
        flex-wrap: nowrap !important;
        justify-content: space-between !important;
        gap: 0.4rem !important;
    }
    .public-portal-pills button {
        font-size: 0.7rem !important;
        padding: 0.36rem 0.62rem !important;
        white-space: nowrap !important;
        line-height: 1.2 !important;
    }
    .ai-hero-snap {
        min-height: calc(100dvh - 5.5rem) !important;
        height: auto !important;
        display: flex !important;
        flex-direction: column !important;
        align-items: center !important;
        justify-content: flex-start !important;
        scroll-snap-align: none !important;
        scroll-snap-stop: normal !important;
        scroll-margin-top: 5.5rem !important;
        padding: 0.85rem 0 4.5rem 0 !important;
    }
    .public-checkin-layout {
        padding: 0 0.85rem !important;
    }
    .public-checkin-left-scroll {
        display: flex !important;
        flex-direction: column !important;
        gap: 0.9rem !important;
    }
    .healthsync-side-float {
        position: static !important;
        display: block !important;
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 0 1.05rem 0 !important;
        padding: 0.7rem 0.9rem !important;
        right: auto !important;
        top: auto !important;
        left: auto !important;
        box-shadow: 0 3px 10px rgba(15, 23, 42, 0.05) !important;
    }
    .healthsync-side-float p {
        display: block !important;
        width: 100% !important;
        margin: 0 0 0.5rem 0 !important;
        font-size: 0.72rem !important;
        line-height: 1.4 !important;
    }
    .healthsync-side-float p strong {
        display: inline !important;
        margin-right: 0.35rem !important;
        margin-bottom: 0 !important;
        font-size: 0.75rem !important;
    }
    .healthsync-side-float button {
        display: inline-flex !important;
        width: 100% !important;
        padding: 0.42rem 0.75rem !important;
        font-size: 0.74rem !important;
        animation: none !important;
    }
    .form-section-snap {
        scroll-snap-align: none !important;
        scroll-snap-stop: normal !important;
        scroll-margin-top: 5.5rem !important;
        min-height: calc(100dvh - 5.5rem) !important;
        padding-top: 1.1rem !important;
        padding-bottom: 4rem !important;
    }
}
</style>

