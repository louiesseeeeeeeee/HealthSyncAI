<x-guest-layout>
    <main class="min-h-screen bg-slate-50">
        <header class="border-b border-slate-200 bg-white">
            <div class="mx-auto flex max-w-6xl flex-col items-start gap-2 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:px-6">
                <a href="{{ route('patient-check-in') }}" class="flex min-w-0 items-center gap-3 font-semibold tracking-tight text-slate-900">
                    <x-wcc-logo image-class="h-8 w-auto" />
                    <span>HealthSyncAI <span class="ml-2 text-[10px] font-medium uppercase tracking-wide text-slate-500">Clinic portal</span></span>
                </a>
                <span class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Public check-in · No account required</span>
            </div>
        </header>

        <div class="mx-auto grid max-w-6xl grid-cols-1 items-start gap-6 px-4 py-8 sm:px-6 lg:grid-cols-[minmax(0,1.35fr)_minmax(280px,.65fr)] lg:py-12">
        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-8">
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

            <form
                id="patient-check-in-form"
                method="POST"
                action="{{ request()->fullUrl() }}"
                class="mt-7 space-y-5"
                x-data="{
                    visitType: @js(old('visit_type', 'walk_in')),
                    selectedDate: @js(old('requested_date', '')),
                    selectedTime: @js(old('requested_time', '')),
                    selectedProviderId: @js(old('clinic_provider_id', '')),
                    availableProviders: [],
                    availableSlots: [],
                    providerRequestId: 0,
                    slotRequestId: 0,
                    loadingProviders: false,
                    loadingSlots: false,
                    slotError: '',
                    dateFullyBooked: false,
                    availabilityMessage: 'Select a date to view available physicians and dentists.',
                    async loadProviderAvailability(preserveSelection = false) {
                        const requestId = ++this.providerRequestId;
                        this.slotRequestId++;
                        this.loadingProviders = false;
                        this.loadingSlots = false;
                        const previousProviderId = preserveSelection ? String(this.selectedProviderId) : '';
                        const previousTime = preserveSelection ? String(this.selectedTime) : '';
                        this.availableProviders = [];
                        this.availableSlots = [];
                        this.slotError = '';
                        this.dateFullyBooked = false;
                        this.selectedProviderId = previousProviderId;
                        this.selectedTime = previousTime;
                        if (! this.selectedDate) {
                            this.selectedProviderId = '';
                            this.selectedTime = '';
                            this.availabilityMessage = 'Select a date to view available physicians and dentists.';
                            return;
                        }
                        this.loadingProviders = true;
                        try {
                            const params = new URLSearchParams({ date: this.selectedDate });
                            const response = await fetch('{{ route('patient-appointments.availability') }}?' + params.toString(), { headers: { Accept: 'application/json' } });
                            if (! response.ok) throw new Error('Provider availability could not be loaded.');
                            const data = await response.json();
                            if (requestId !== this.providerRequestId) return;
                            this.availableProviders = data.providers;
                            this.dateFullyBooked = data.date_fully_booked;
                            if (! this.availableProviders.length) {
                                this.selectedProviderId = '';
                                this.selectedTime = '';
                                this.availabilityMessage = this.dateFullyBooked
                                    ? 'All appointment capacity is booked on this date. Choose another date.'
                                    : (data.has_active_schedule
                                        ? 'No Physician or Dentist has an open appointment time on this date. Choose another date or ask clinic staff to review availability.'
                                        : 'No Physician or Dentist has a schedule on this date. The date remains selectable; choose another date or ask clinic staff about availability.');
                                return;
                            }
                            this.availabilityMessage = 'Select an available Physician or Dentist to view valid appointment times.';
                            if (previousProviderId && this.availableProviders.some(provider => String(provider.id) === previousProviderId)) {
                                this.selectedProviderId = previousProviderId;
                                await this.loadAvailableSlots(true);
                            }
                        } catch (error) {
                            if (requestId === this.providerRequestId) {
                                this.slotError = 'Could not load provider availability. Please try again.';
                            }
                        } finally {
                            if (requestId === this.providerRequestId) this.loadingProviders = false;
                        }
                    },
                    async loadAvailableSlots(preserveSelection = false) {
                        const requestId = ++this.slotRequestId;
                        this.loadingSlots = false;
                        this.availableSlots = [];
                        this.slotError = '';
                        const previousTime = preserveSelection ? String(this.selectedTime) : '';
                        if (! preserveSelection) this.selectedTime = '';
                        if (! this.selectedDate) {
                            this.availabilityMessage = 'Select a date to view available physicians and dentists.';
                            return;
                        }
                        if (! this.selectedProviderId) {
                            this.availabilityMessage = 'Select an available Physician or Dentist to view valid appointment times.';
                            return;
                        }
                        this.loadingSlots = true;
                        try {
                            const params = new URLSearchParams({
                                date: this.selectedDate,
                                clinic_provider_id: this.selectedProviderId,
                            });
                            const response = await fetch('{{ route('patient-appointments.availability') }}?' + params.toString(), { headers: { Accept: 'application/json' } });
                            if (! response.ok) throw new Error('Availability could not be loaded.');
                            const data = await response.json();
                            if (requestId !== this.slotRequestId) return;
                            this.availableSlots = data.slots;
                            this.selectedTime = this.availableSlots.some(slot => slot.time === previousTime) ? previousTime : '';
                            this.availabilityMessage = this.availableSlots.length
                                ? ''
                                : (data.has_active_schedule
                                    ? 'No appointment times remain for this Physician or Dentist on this date. Choose another provider or date.'
                                    : 'This Physician or Dentist has no active schedule on this date. Choose another date or ask clinic staff to configure availability.');
                        } catch (error) {
                            if (requestId === this.slotRequestId) {
                                this.slotError = 'Could not load appointment times. Please try again.';
                            }
                        } finally {
                            if (requestId === this.slotRequestId) this.loadingSlots = false;
                        }
                    }
                }"
                x-init="if (visitType === 'online_appointment') loadProviderAvailability(true)"
            >
                @csrf
                <input type="hidden" name="symptom_main_complaint">
                <input type="hidden" name="symptom_symptoms">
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
                            <input type="radio" name="visit_type" value="online_appointment" x-model="visitType" @change="visitType = 'online_appointment'; loadProviderAvailability()" class="border-slate-300 text-blue-700 focus:ring-blue-600">
                            Request an online appointment
                        </label>
                    </div>
                    @error('visit_type') <span class="mt-2 block text-sm text-rose-600">{{ $message }}</span> @enderror
                </fieldset>

                <fieldset x-cloak x-show="visitType === 'online_appointment'" class="grid grid-cols-1 gap-4 rounded-2xl border border-blue-100 bg-blue-50/50 p-4 sm:grid-cols-2">
                    <legend class="px-2 text-sm font-semibold text-slate-700">Choose a date, provider, and available time</legend>
                    <label class="text-sm font-medium text-slate-700">Appointment date
                        <input
                            name="requested_date"
                            type="date"
                            x-model="selectedDate"
                            min="{{ \App\Support\ClinicTime::today()->toDateString() }}"
                            max="{{ \App\Support\ClinicTime::today()->addDays(90)->toDateString() }}"
                            @change="loadProviderAvailability()"
                            :required="visitType === 'online_appointment'"
                            class="mt-2 block min-h-11 w-full rounded-xl border-slate-300 text-sm"
                        >
                        @error('requested_date') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Available physician or dentist
                        <select
                            name="clinic_provider_id"
                            x-model="selectedProviderId"
                            @change="loadAvailableSlots()"
                            :required="visitType === 'online_appointment'"
                            :disabled="loadingProviders || !selectedDate || availableProviders.length === 0"
                            class="mt-2 block min-h-11 w-full rounded-xl border-slate-300 text-sm disabled:bg-slate-100"
                        >
                            <option value="" x-text="loadingProviders ? 'Checking availability…' : (!selectedDate ? 'Select a date first' : (availableProviders.length ? 'Select an available physician or dentist' : 'No providers available on this date'))"></option>
                            <template x-for="provider in availableProviders" :key="provider.id">
                                <option :value="provider.id" x-text="`${provider.name} · ${provider.role === 'dentist' ? 'Dentist' : 'Physician'}`"></option>
                            </template>
                        </select>
                        @error('clinic_provider_id') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Time
                        <select
                            name="requested_time"
                            x-model="selectedTime"
                            :required="visitType === 'online_appointment'"
                            :disabled="loadingProviders || loadingSlots || availableSlots.length === 0"
                            class="mt-2 block min-h-11 w-full rounded-xl border-slate-300 text-sm disabled:bg-slate-100"
                        >
                            <option value="" x-text="loadingSlots ? 'Checking availability…' : (availableSlots.length ? 'Select an open time' : 'No times available')"></option>
                            <template x-for="slot in availableSlots" :key="slot.time">
                                <option :value="slot.time" x-text="`${slot.label} — ${slot.remaining} available`"></option>
                            </template>
                        </select>
                        @error('requested_time') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <p class="text-xs leading-5 text-slate-600 sm:col-span-2" x-show="!loadingProviders && !loadingSlots && availabilityMessage" x-text="availabilityMessage"></p>
                    <p class="text-xs text-rose-700 sm:col-span-2" x-show="slotError" x-text="slotError"></p>
                    <p class="text-xs leading-5 text-slate-600 sm:col-span-2">Available times are weekdays, 8:00 AM–4:30 PM, with up to {{ $hourlyCapacity }} appointments per hour. Requests count toward capacity but are not confirmed until clinic staff review them. Provide an email address for appointment updates.</p>
                </fieldset>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <label class="text-sm font-medium text-slate-700">First name
                        <input name="first_name" value="{{ old('first_name', $patient?->first_name) }}" required maxlength="100" autocomplete="given-name" @readonly($patient !== null) class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('first_name') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Middle name <span class="font-normal text-slate-400">Optional</span>
                        <input name="middle_name" value="{{ old('middle_name', $patient?->middle_name) }}" maxlength="100" autocomplete="additional-name" @readonly($patient !== null) class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('middle_name') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Last name
                        <input name="last_name" value="{{ old('last_name', $patient?->last_name) }}" required maxlength="100" autocomplete="family-name" @readonly($patient !== null) class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('last_name') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Date of birth
                        <input name="date_of_birth" type="date" value="{{ old('date_of_birth', $patient?->date_of_birth?->toDateString()) }}" @readonly($patient !== null) class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('date_of_birth') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Phone
                        <input name="phone" type="tel" value="{{ old('phone', $patient?->phone) }}" maxlength="30" autocomplete="tel" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('phone') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Gender
                        <select name="gender" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                            <option value="">Not specified</option>
                            <option value="Female" @selected(old('gender', $patient?->gender) === 'Female')>Female</option>
                            <option value="Male" @selected(old('gender', $patient?->gender) === 'Male')>Male</option>
                            <option value="Other" @selected(old('gender', $patient?->gender) === 'Other')>Other</option>
                        </select>
                        @error('gender') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                </div>
                <label class="block text-sm font-medium text-slate-700">Email <span x-show="visitType === 'online_appointment'" class="font-normal text-slate-500">(required for appointment requests)</span>
                    <input name="email" type="email" value="{{ old('email', $patient?->email) }}" maxlength="255" autocomplete="email" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                    @error('email') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                </label>
                <label class="block text-sm font-medium text-slate-700">Address
                    <input name="address" value="{{ old('address', $patient?->address) }}" maxlength="255" autocomplete="street-address" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                    @error('address') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                </label>
                @unless ($patient)
                    <label class="block text-sm font-medium text-slate-700">Existing patient number <span class="font-normal text-slate-400">Optional for returning patients</span>
                        <input name="existing_patient_number" value="{{ old('existing_patient_number') }}" maxlength="30" autocomplete="off" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        <span class="mt-1 block text-xs font-normal text-slate-500">If you have one, clinic staff can use it to find your existing record.</span>
                        @error('existing_patient_number') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <fieldset class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <legend class="text-sm font-medium text-slate-700">Student or employee ID <span class="font-normal text-slate-400">Optional; provide both fields together</span></legend>
                        <label class="text-sm font-medium text-slate-700">Identity type
                            <select name="identity_type" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                                <option value="">Select type</option>
                                <option value="student" @selected(old('identity_type') === 'student')>Student</option>
                                <option value="employee" @selected(old('identity_type') === 'employee')>Employee</option>
                            </select>
                            @error('identity_type') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                        </label>
                        <label class="text-sm font-medium text-slate-700">Student/employee number
                            <input name="identity_number" value="{{ old('identity_number') }}" maxlength="100" autocomplete="off" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                            @error('identity_number') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                        </label>
                    </fieldset>
                @endunless
                <label class="block text-sm font-medium text-slate-700">Reason for visit <span class="font-normal text-slate-400">Optional</span>
                    <textarea name="reason_for_visit" rows="3" maxlength="2000" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">{{ old('reason_for_visit') }}</textarea>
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
                <label class="flex items-start gap-3 text-sm leading-5 text-slate-600">
                    <input type="checkbox" name="consent_given" value="1" required @checked(old('consent_given')) class="mt-1 rounded border-slate-300 text-blue-700 focus:ring-blue-600">
                    <span>I consent to the clinic using this information for my visit, including any guided-intake answers I submit. The summary will be saved with this request and linked to my patient record when staff verifies it. Only authorized clinic personnel can review it.
                        @error('consent_given') <span class="block text-rose-600">{{ $message }}</span> @enderror
                    </span>
                </label>
                <button type="submit" class="min-h-12 w-full rounded-xl bg-[#192f52] px-4 py-3 font-semibold text-white shadow-sm transition hover:bg-[#29456c] focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-2">Submit for review <span aria-hidden="true">→</span></button>
            </form>
            <p class="mt-5 text-xs leading-5 text-slate-500">Please do not use this form for urgent medical needs. Contact clinic staff directly for urgent assistance.</p>
        </section>

        <aside class="rounded-2xl bg-[#192f52] p-6 text-white shadow-sm sm:p-7">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-blue-200">A simple start to your visit</p>
            <h2 class="mt-2 text-xl font-semibold">How check-in works</h2>
            <ol class="mt-7 space-y-6">
                <li class="flex gap-4">
                    <span class="text-xs font-semibold text-blue-200">01</span>
                    <span><strong class="block text-sm">Submit your details</strong><small class="mt-1 block leading-5 text-blue-100">Complete this secure check-in form.</small></span>
                </li>
                <li class="flex gap-4">
                    <span class="text-xs font-semibold text-blue-200">02</span>
                    <span><strong class="block text-sm">Staff verification</strong><small class="mt-1 block leading-5 text-blue-100">Clinic staff review your information before registration.</small></span>
                </li>
                <li class="flex gap-4">
                    <span class="text-xs font-semibold text-blue-200">03</span>
                    <span><strong class="block text-sm">Join the queue</strong><small class="mt-1 block leading-5 text-blue-100">You’ll be queued after your details are verified.</small></span>
                </li>
            </ol>
            <section
                x-data="{
                    started: false,
                    completed: false,
                    step: 0,
                    answer: '',
                    messages: [],
                    answers: {
                        symptom_main_complaint: '',
                        symptom_symptoms: '',
                        symptom_duration_days: '',
                        symptom_severity: '',
                        symptom_frequency: '',
                        symptom_other_concerns: '',
                    },
                    questions: [
                        { field: 'symptom_main_complaint', prompt: 'What is your main health concern?', input: 'textarea', max: 500, required: true },
                        { field: 'symptom_symptoms', prompt: 'What symptoms are you experiencing?', input: 'textarea', max: 1000, required: true },
                        { field: 'symptom_duration_days', prompt: 'For how many days have you had these concerns?', input: 'number', min: 0, max: 3650, required: true },
                        { field: 'symptom_severity', prompt: 'On a scale from 0 to 10, how severe does it feel to you?', input: 'number', min: 0, max: 10, required: true },
                        { field: 'symptom_frequency', prompt: 'How often does this happen?', input: 'textarea', max: 200, required: true },
                        { field: 'symptom_other_concerns', prompt: 'Is there anything else you want clinic staff to know?', input: 'textarea', max: 1000, required: false },
                    ],
                    start() {
                        this.started = true;
                        this.messages = [{ speaker: 'Guided intake', text: this.questions[0].prompt }];
                    },
                    next() {
                        const question = this.questions[this.step];
                        const response = this.answer.trim();
                        if (!response && question.required) return;
                        this.answers[question.field] = response;
                        if (response) this.messages.push({ speaker: 'You', text: response });
                        this.step++;
                        this.answer = '';
                        if (this.step < this.questions.length) {
                            this.messages.push({ speaker: 'Guided intake', text: this.questions[this.step].prompt });
                            return;
                        }
                        this.completed = true;
                        this.messages.push({ speaker: 'Guided intake', text: 'No AI summary was generated. Your original responses will be included with your check-in only if you submit the application.' });
                        const form = document.getElementById('patient-check-in-form');
                        Object.entries(this.answers).forEach(([name, value]) => {
                            form.elements.namedItem(name).value = value;
                        });
                    },
                    restart() {
                        this.started = false;
                        this.completed = false;
                        this.step = 0;
                        this.answer = '';
                        this.messages = [];
                        Object.keys(this.answers).forEach((name) => {
                            this.answers[name] = '';
                            document.getElementById('patient-check-in-form').elements.namedItem(name).value = '';
                        });
                    },
                }"
                class="mt-7 border-t border-white/15 pt-5"
            >
                <p class="text-[10px] font-semibold uppercase tracking-wide text-blue-200">Guided symptom intake · Not AI</p>
                <p class="mt-2 text-xs leading-5 text-blue-100">No external AI provider is configured, so no AI summary is generated. This local intake does not diagnose or prescribe. Your original responses are not saved unless you submit this application. Leaving without submitting does not create a record.</p>
                <div x-cloak x-show="!started" class="mt-4">
                    <button type="button" x-on:click="start()" class="min-h-10 rounded-xl border border-white/30 px-3 py-2 text-xs font-semibold text-white hover:bg-white/10">Start guided intake</button>
                </div>
                <div x-cloak x-show="started" class="mt-4 space-y-3">
                    <div class="max-h-64 space-y-3 overflow-y-auto rounded-xl border border-white/20 bg-white/5 p-3" role="log" aria-live="polite">
                        <template x-for="(message, index) in messages" :key="index">
                            <div class="rounded-lg bg-white/10 p-2 text-xs leading-5 text-blue-50">
                                <p class="font-semibold text-white" x-text="message.speaker"></p>
                                <p class="whitespace-pre-line break-words" x-text="message.text"></p>
                            </div>
                        </template>
                    </div>
                    <div x-cloak x-show="!completed" class="space-y-2">
                        <label class="block text-sm font-medium text-white" x-text="questions[step]?.prompt"></label>
                        <template x-if="questions[step]?.input === 'number'">
                            <input
                                x-model="answer"
                                type="number"
                                :min="questions[step].min"
                                :max="questions[step].max"
                                required
                                class="block w-full rounded-xl border-white/20 bg-white/10 text-sm text-white placeholder:text-blue-200 focus:border-cyan-200 focus:ring-cyan-200"
                            >
                        </template>
                        <template x-if="questions[step]?.input === 'textarea'">
                            <textarea
                                x-model="answer"
                                :maxlength="questions[step].max"
                                rows="2"
                                class="block w-full rounded-xl border-white/20 bg-white/10 text-sm text-white placeholder:text-blue-200 focus:border-cyan-200 focus:ring-cyan-200"
                            ></textarea>
                        </template>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" x-on:click="next()" class="min-h-10 rounded-xl border border-white/30 px-3 py-2 text-xs font-semibold text-white hover:bg-white/10">Continue</button>
                            <button x-cloak x-show="questions[step]?.required === false" type="button" x-on:click="next()" class="min-h-10 rounded-xl px-3 py-2 text-xs font-semibold text-blue-100 hover:bg-white/10">Skip</button>
                        </div>
                    </div>
                    <div x-cloak x-show="completed" class="space-y-3">
                        <div class="rounded-xl border border-white/20 bg-white/10 p-3 text-xs leading-5 text-blue-50">
                            <p class="font-semibold text-white">No AI summary was generated</p>
                            <p class="mt-2">Your original responses above will be attached to your check-in for authorized clinic staff if you submit the application. No summary will be fabricated.</p>
                        </div>
                        <p class="text-xs leading-5 text-blue-100">For a life-threatening emergency or immediate danger, seek emergency medical attention now. Do not wait for an appointment or a reply. For non-emergency concerns, submit this form for clinic review or request an appointment.</p>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" x-on:click="document.getElementById('patient-check-in-form').scrollIntoView({ behavior: 'smooth' })" class="min-h-10 rounded-xl border border-white/30 px-3 py-2 text-xs font-semibold text-white hover:bg-white/10">Continue to check-in form</button>
                            <button type="button" x-on:click="restart()" class="min-h-10 rounded-xl px-3 py-2 text-xs font-semibold text-blue-100 hover:bg-white/10">Clear intake</button>
                        </div>
                    </div>
                </div>
            </section>
            <div class="mt-7 border-t border-white/15 pt-5 text-xs leading-5 text-blue-100">
                <p>For urgent medical concerns, please speak to clinic staff directly.</p>
                <p class="mt-4 text-blue-200">Your information is visible only to authorized clinic personnel.</p>
            </div>
        </aside>
        </div>
    </main>
</x-guest-layout>
