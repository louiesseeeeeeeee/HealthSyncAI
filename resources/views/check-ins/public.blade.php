<x-guest-layout>
    <main class="min-h-screen bg-slate-50">
        <header class="border-b border-slate-200 bg-white">
            <div class="mx-auto flex max-w-6xl flex-col items-start gap-2 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:px-6">
                <a href="{{ route('login') }}" class="flex min-w-0 items-center gap-3 font-semibold tracking-tight text-slate-900">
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
                method="POST"
                action="{{ request()->fullUrl() }}"
                class="mt-7 space-y-5"
                x-data="{
                    visitType: @js(old('visit_type', 'walk_in')),
                    selectedDate: @js(old('requested_date', today()->toDateString())),
                    selectedTime: @js(old('requested_time', '')),
                    availableSlots: [],
                    loadingSlots: false,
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
            >
                @csrf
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
                            min="{{ today()->toDateString() }}"
                            max="{{ today()->addDays(90)->toDateString() }}"
                            @change="loadAvailableSlots()"
                            :required="visitType === 'online_appointment'"
                            class="mt-2 block min-h-11 w-full rounded-xl border-slate-300 text-sm"
                        >
                        @error('requested_date') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Time
                        <select
                            name="requested_time"
                            x-model="selectedTime"
                            :required="visitType === 'online_appointment'"
                            :disabled="loadingSlots || availableSlots.length === 0"
                            class="mt-2 block min-h-11 w-full rounded-xl border-slate-300 text-sm disabled:bg-slate-100"
                        >
                            <option value="" x-text="loadingSlots ? 'Checking availability…' : (availableSlots.length ? 'Select an open time' : 'No times available')"></option>
                            <template x-for="slot in availableSlots" :key="slot.time">
                                <option :value="slot.time" x-text="`${slot.label} — ${slot.remaining} available`"></option>
                            </template>
                        </select>
                        @error('requested_time') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <p class="text-xs leading-5 text-slate-600 sm:col-span-2" x-show="!loadingSlots && availableSlots.length === 0">No appointment times are available on this date. Choose another weekday. Requests remain subject to clinic staff review.</p>
                    <p class="text-xs text-rose-700 sm:col-span-2" x-show="slotError" x-text="slotError"></p>
                    <p class="text-xs leading-5 text-slate-600 sm:col-span-2">Available times are weekdays, 8:00 AM–4:30 PM, in 30-minute slots, with up to four requests per slot. Requests are not confirmed until clinic staff review them. Please provide an email address so the clinic can notify you when your turn is called.</p>
                </fieldset>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <label class="text-sm font-medium text-slate-700">First name
                        <input name="first_name" value="{{ old('first_name', $patient?->first_name) }}" required maxlength="100" autocomplete="given-name" @readonly($patient !== null) class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('first_name') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Middle name
                        <input name="middle_name" value="{{ old('middle_name', $patient?->middle_name) }}" @required($patient === null) maxlength="100" autocomplete="additional-name" @readonly($patient !== null) class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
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
                        <input name="height_cm" type="number" step="0.1" min="30" max="250" value="{{ old('height_cm', $patient?->height_cm) }}" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('height_cm') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Weight (kg)
                        <input name="weight_kg" type="number" step="0.1" min="1" max="500" value="{{ old('weight_kg', $patient?->weight_kg) }}" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('weight_kg') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Blood pressure
                        <input name="blood_pressure" value="{{ old('blood_pressure', $patient?->blood_pressure) }}" maxlength="20" placeholder="120/80" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('blood_pressure') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Temperature (C)
                        <input name="temperature_c" type="number" step="0.1" min="25" max="45" value="{{ old('temperature_c', $patient?->temperature_c) }}" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('temperature_c') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Pulse (bpm)
                        <input name="pulse_rate" type="number" min="20" max="300" value="{{ old('pulse_rate', $patient?->pulse_rate) }}" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('pulse_rate') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Respiratory rate
                        <input name="respiratory_rate" type="number" min="4" max="80" value="{{ old('respiratory_rate', $patient?->respiratory_rate) }}" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('respiratory_rate') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Oxygen saturation (%)
                        <input name="oxygen_saturation" type="number" step="0.1" min="50" max="100" value="{{ old('oxygen_saturation', $patient?->oxygen_saturation) }}" class="mt-2 block w-full rounded-xl border-slate-300 text-sm">
                        @error('oxygen_saturation') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                    </label>
                    </fieldset>
                </details>
                <label class="flex items-start gap-3 text-sm leading-5 text-slate-600">
                    <input type="checkbox" name="consent_given" value="1" required @checked(old('consent_given')) class="mt-1 rounded border-slate-300 text-blue-700 focus:ring-blue-600">
                    <span>I consent to the clinic using this information for my visit. Clinic staff will review it before queue registration.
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
            <div class="mt-7 border-t border-white/15 pt-5 text-xs leading-5 text-blue-100">
                <p>For urgent medical concerns, please speak to clinic staff directly.</p>
                <p class="mt-4 text-blue-200">Your information is visible only to authorized clinic personnel.</p>
            </div>
        </aside>
        </div>
    </main>
</x-guest-layout>
