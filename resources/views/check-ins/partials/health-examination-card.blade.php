<div class="space-y-6 rounded-2xl border-2 border-slate-300 bg-slate-50/60 p-5 sm:p-6">
    <div class="flex flex-wrap items-start justify-between gap-2 border-b border-slate-200 pb-4">
        <div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-blue-800">WCC CAMPUS DENTAL AND MEDICAL CLINIC</p>
            <h2 class="mt-0.5 text-lg font-bold text-slate-900">School Health Examination Card</h2>
            <p class="text-xs text-slate-500">Please complete all required personal, emergency, and medical history sections below.</p>
        </div>
        <span class="rounded-md border border-slate-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-600">QR-CDMC-020</span>
    </div>

        {{-- Top Paper Section: Name, Age, Gender, Civil Status, DOB, Strand/Course, Address, Mobile, Student ID & Email --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <label class="text-sm font-medium text-slate-700">Last Name *
            <input name="last_name" type="text" maxlength="100" value="{{ old('last_name', $patient?->last_name) }}" @readonly($patient !== null) required class="mt-1.5 block min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm">
            @error('last_name') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
        </label>
        <label class="text-sm font-medium text-slate-700">First Name *
            <input name="first_name" type="text" maxlength="100" value="{{ old('first_name', $patient?->first_name) }}" @readonly($patient !== null) required class="mt-1.5 block min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm">
            @error('first_name') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
        </label>
        <label class="text-sm font-medium text-slate-700">Middle Name (Optional)
            <input name="middle_name" type="text" maxlength="100" value="{{ old('middle_name', $patient?->middle_name) }}" @readonly($patient !== null) class="mt-1.5 block min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm">
            @error('middle_name') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
        </label>
    </div>

        <div
        class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4"
        x-data="{
            dob: @js(old('date_of_birth', $patient?->date_of_birth?->toDateString() ?? '')),
            age: @js(old('age', $patient?->date_of_birth?->age ?? '')),
            computeAge() {
                if (!this.dob) { this.age = ''; return; }
                const b = new Date(this.dob + 'T00:00:00');
                if (isNaN(b.getTime())) { this.age = ''; return; }
                const today = new Date();
                let years = today.getFullYear() - b.getFullYear();
                const m = today.getMonth() - b.getMonth();
                if (m < 0 || (m === 0 && today.getDate() < b.getDate())) { years--; }
                this.age = years >= 0 ? years : '';
            }
        }"
        x-init="if (dob) computeAge()"
    >
        <label class="text-sm font-medium text-slate-700">Date of Birth *
            <input name="date_of_birth" type="date" x-model="dob" @change="computeAge()" @input="computeAge()" @readonly($patient !== null) required class="mt-1.5 block min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm">
            @error('date_of_birth') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
        </label>
        <label class="text-sm font-medium text-slate-700">Age *
            <input name="age" type="number" min="1" max="120" x-model="age" :readonly="Boolean(dob && age !== '')" :class="(dob && age !== '') ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : 'bg-white'" required class="mt-1.5 block min-h-11 w-full rounded-xl border-slate-300 text-sm">
            @error('age') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
        </label>
        <label class="text-sm font-medium text-slate-700">Gender *
            <select name="gender" required class="mt-1.5 block min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm">
                <option value="">Select gender</option>
                <option value="Female" @selected(old('gender', $patient?->gender) === 'Female')>Female</option>
                <option value="Male" @selected(old('gender', $patient?->gender) === 'Male')>Male</option>
            </select>
            @error('gender') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
        </label>
        <label class="text-sm font-medium text-slate-700">Civil Status *
            <select name="civil_status" required class="mt-1.5 block min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm">
                <option value="">Select status</option>
                @foreach (['Single', 'Married', 'Widowed'] as $cs)
                    <option value="{{ $cs }}" @selected(old('civil_status') === $cs)>{{ $cs }}</option>
                @endforeach
            </select>
            @error('civil_status') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
        </label>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <label class="text-sm font-medium text-slate-700">Strand / Course *
            <input name="strand_course" type="text" maxlength="120" value="{{ old('strand_course') }}" placeholder="e.g., BSN, BSIT, STEM" required class="mt-1.5 block min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm">
            @error('strand_course') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
        </label>
        <label class="text-sm font-medium text-slate-700">Student ID <span class="text-rose-600">*</span>
            <input type="hidden" name="identity_type" value="student">
            <input name="identity_number" type="text" maxlength="100" value="{{ old('identity_number') }}" :placeholder="(typeof selectedCampus !== 'undefined' && selectedCampus === 'Antipolo') ? 'e.g., 20-AC00000' : 'e.g., 20-QC00000'" placeholder="e.g., 20-QC00000" class="mt-1.5 block min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm">
            @error('identity_number') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
        </label>
        <label class="text-sm font-medium text-slate-700">Mobile Number *
            <input name="phone" type="tel" maxlength="30" value="{{ old('phone', $patient?->phone) }}" placeholder="09XXXXXXXXX" required class="mt-1.5 block min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm">
            @error('phone') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
        </label>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <label class="text-sm font-medium text-slate-700">Home Address *
            <input name="address" type="text" maxlength="255" value="{{ old('address', $patient?->address) }}" required class="mt-1.5 block min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm">
            @error('address') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
        </label>
        <label class="text-sm font-medium text-slate-700">Email Address <span x-show="visitType === 'online_appointment'" class="font-normal text-slate-500">(For verification code)</span>
            <input name="email" type="email" maxlength="255" :disabled="hasHealthCard" value="{{ old('email', $patient?->email) }}" :required="visitType === 'online_appointment'" placeholder="you@example.com" class="mt-1.5 block min-h-11 w-full rounded-xl border-slate-300 bg-white text-sm">
            @error('email') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
        </label>
        
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-4 space-y-3">
        <p class="text-xs font-bold uppercase tracking-wide text-slate-700">In Case of Emergency, Please Notify *</p>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <label class="text-sm font-medium text-slate-700">Contact Name *
                <input name="emergency_contact_name" type="text" maxlength="150" value="{{ old('emergency_contact_name') }}" required class="mt-1.5 block min-h-11 w-full rounded-xl border-slate-300 text-sm">
                @error('emergency_contact_name') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
            </label>
            <label class="text-sm font-medium text-slate-700">Relationship *
                <input name="emergency_contact_relationship" type="text" maxlength="80" value="{{ old('emergency_contact_relationship') }}" placeholder="e.g., Mother, Father, Guardian" required class="mt-1.5 block min-h-11 w-full rounded-xl border-slate-300 text-sm">
                @error('emergency_contact_relationship') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
            </label>
            <label class="text-sm font-medium text-slate-700">Contact Number *
                <input name="emergency_contact_number" type="tel" maxlength="30" value="{{ old('emergency_contact_number') }}" placeholder="09XXXXXXXXX" required class="mt-1.5 block min-h-11 w-full rounded-xl border-slate-300 text-sm">
                @error('emergency_contact_number') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
            </label>
        </div>
    </div>

    <hr style="border: 0; border-top: 2px solid #cbd5e1; margin: 1.5rem 0 1.25rem 0;">
<div class="rounded-xl border border-slate-200 bg-white p-4 space-y-3">
        <p class="text-xs font-bold uppercase tracking-wide text-slate-700">Medical History — Family History (Please Check Y / N) *</p>
        @error('family_history') <span class="block text-xs text-rose-600">{{ $message }}</span> @enderror
        <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
            @foreach ([
                'hypertension' => 'Hypertension',
                'heart_disease' => 'Heart Disease',
                'diabetes_mellitus' => 'Diabetes Mellitus',
                'kidney_disease' => 'Kidney Disease',
                'cancer' => 'Cancer',
                'asthma' => 'Asthma',
                'allergy' => 'Allergy',
                'others' => 'Others',
            ] as $fhKey => $fhLabel)
                <div style="{{ $fhKey === 'others' ? 'grid-column: 1 / -1;' : '' }}" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-100 bg-slate-50/70 px-3 py-2">
                    <span class="text-xs font-semibold text-slate-800">{{ $fhLabel }}</span>
                    <div class="flex items-center gap-3">
                        <label class="inline-flex items-center gap-1 text-xs font-medium text-slate-700">
                            <input type="radio" name="family_history[{{ $fhKey }}][status]" value="Y" @checked(old("family_history.{$fhKey}.status") === 'Y') required> Y
                        </label>
                        <label class="inline-flex items-center gap-1 text-xs font-medium text-slate-700">
                            <input type="radio" name="family_history[{{ $fhKey }}][status]" value="N" @checked(old("family_history.{$fhKey}.status", 'N') === 'N') required> N
                        </label>
                        @if ($fhKey === 'others')
                            <input type="text" name="family_history[{{ $fhKey }}][details]" value="{{ old("family_history.{$fhKey}.details") }}" placeholder="Specify condition" class="w-48 sm:w-64 rounded-lg border-slate-300 bg-white px-2.5 py-1 text-xs">
                        @endif
                        <input type="text" name="family_history[{{ $fhKey }}][relationship]" value="{{ old("family_history.{$fhKey}.relationship") }}" placeholder="Relationship" class="w-28 rounded-lg border-slate-300 bg-white px-2 py-1 text-xs">
                    </div>
                </div>
            @endforeach
        </div>
    </div>
        <hr style="border: 0; border-top: 2px solid #cbd5e1; margin: 1.5rem 0 1.25rem 0;">
<div class="rounded-xl border border-slate-200 bg-white p-4 space-y-3">
        <p class="text-xs font-bold uppercase tracking-wide text-slate-700">Personal Medical History (Please Check Y / N) *</p>
        @error('personal_medical_history') <span class="block text-xs text-rose-600">{{ $message }}</span> @enderror
        <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
            @foreach ([
                'hypertension' => 'Hypertension',
                'asthma' => 'Asthma',
                'diabetes_mellitus' => 'Diabetes Mellitus',
                'heart_disease' => 'Heart Disease',
                'allergies' => 'Allergies (if yes, specify)',
                'depression' => 'Depression',
                'seizure' => 'Seizure',
                'anemia' => 'Anemia',
                'surgical_operations' => 'Surgical Operations (specify)',
                'yellowish_discoloration' => 'Yellowish Discoloration of skin/sclera',
                'error_of_refraction' => 'Error of Refraction',
                'pulmonary_tuberculosis' => 'Pulmonary Tuberculosis',
                'bleeding_disorder' => 'Bleeding Disorder',
                'others' => 'Others (pls. specify)',
            ] as $pmKey => $pmLabel)
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-100 bg-slate-50/70 px-3 py-2">
                    <span class="text-xs font-semibold text-slate-800">{{ $pmLabel }}</span>
                    <div class="flex items-center gap-3">
                        <label class="inline-flex items-center gap-1 text-xs font-medium text-slate-700">
                            <input type="radio" name="personal_medical_history[{{ $pmKey }}][status]" value="Y" @checked(old("personal_medical_history.{$pmKey}.status") === 'Y') required> Y
                        </label>
                        <label class="inline-flex items-center gap-1 text-xs font-medium text-slate-700">
                            <input type="radio" name="personal_medical_history[{{ $pmKey }}][status]" value="N" @checked(old("personal_medical_history.{$pmKey}.status", 'N') === 'N') required> N
                        </label>
                        @if (in_array($pmKey, ['allergies', 'surgical_operations', 'others'], true))
                            <input type="text" name="personal_medical_history[{{ $pmKey }}][details]" value="{{ old("personal_medical_history.{$pmKey}.details") }}" placeholder="Specify" class="w-28 rounded-lg border-slate-300 bg-white px-2 py-1 text-xs">
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        <label class="block text-sm font-medium text-slate-700 pt-1">Last Hospitalization (Reason or "None") *
            <input name="personal_medical_history[last_hospitalization]" type="text" maxlength="255" value="{{ old('personal_medical_history.last_hospitalization', 'None') }}" required class="mt-1.5 block min-h-11 w-full rounded-xl border-slate-300 text-sm">
            @error('personal_medical_history.last_hospitalization') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
        </label>
    </div>

    <hr style="border: 0; border-top: 2px solid #cbd5e1; margin: 1.5rem 0 1.25rem 0;">
<div class="rounded-xl border border-slate-200 bg-white p-4 space-y-3">
        <p class="text-xs font-bold uppercase tracking-wide text-slate-700">Social History *</p>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div class="rounded-lg border border-slate-100 bg-slate-50/70 p-3 space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-800">Smoking *</span>
                    <div class="flex items-center gap-3">
                        <label class="inline-flex items-center gap-1 text-xs"><input type="radio" name="social_history[smoking][status]" value="Y" @checked(old('social_history.smoking.status') === 'Y') required> Y</label>
                        <label class="inline-flex items-center gap-1 text-xs"><input type="radio" name="social_history[smoking][status]" value="N" @checked(old('social_history.smoking.status', 'N') === 'N') required> N</label>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <input type="number" name="social_history[smoking][age_started]" min="5" max="100" value="{{ old('social_history.smoking.age_started') }}" placeholder="Age started" class="rounded-lg border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                    <input type="text" name="social_history[smoking][sticks_per_day]" maxlength="50" value="{{ old('social_history.smoking.sticks_per_day') }}" placeholder="Sticks / packs per day" class="rounded-lg border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                </div>
            </div>

            <div class="rounded-lg border border-slate-100 bg-slate-50/70 p-3 space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-800">Drinking Alcohol *</span>
                    <div class="flex items-center gap-3">
                        <label class="inline-flex items-center gap-1 text-xs"><input type="radio" name="social_history[alcohol][status]" value="Y" @checked(old('social_history.alcohol.status') === 'Y') required> Y</label>
                        <label class="inline-flex items-center gap-1 text-xs"><input type="radio" name="social_history[alcohol][status]" value="N" @checked(old('social_history.alcohol.status', 'N') === 'N') required> N</label>
                    </div>
                </div>
                <div class="flex items-center gap-4 pt-1">
                    <label class="inline-flex items-center gap-1.5 text-xs text-slate-700">
                        <input type="radio" name="social_history[alcohol][frequency]" value="Occasionally" @checked(old('social_history.alcohol.frequency') === 'Occasionally')> Occasionally
                    </label>
                    <label class="inline-flex items-center gap-1.5 text-xs text-slate-700">
                        <input type="radio" name="social_history[alcohol][frequency]" value="Regular" @checked(old('social_history.alcohol.frequency') === 'Regular')> Regular
                    </label>
                </div>
            </div>
        </div>
    </div>
    <details class="rounded-xl border border-slate-200 bg-white p-4">
        <summary class="cursor-pointer text-xs font-bold uppercase tracking-wide text-slate-700">Laboratory Examinations &amp; Immunization Record (Optional — Can also be completed by Clinic Staff)</summary>
        <div class="mt-4 space-y-4">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                @foreach ([
                    'chest_xray' => 'Chest X-ray',
                    'urinalysis' => 'Urinalysis',
                    'blood_typing' => 'Blood Typing',
                    'drug_testing' => 'Drug Testing',
                    'cbc' => 'Complete Blood Count',
                    'others' => 'Others (specify)',
                ] as $labKey => $labLabel)
                    <div class="rounded-lg border border-slate-100 bg-slate-50/70 p-2.5 space-y-1.5">
                        <span class="text-xs font-semibold text-slate-800">{{ $labLabel }}</span>
                        <div class="grid grid-cols-2 gap-2">
                            <input type="date" name="laboratory_examinations[{{ $labKey }}][date]" value="{{ old("laboratory_examinations.{$labKey}.date") }}" class="rounded-lg border-slate-300 bg-white px-2 py-1 text-xs">
                            <input type="text" name="laboratory_examinations[{{ $labKey }}][result]" value="{{ old("laboratory_examinations.{$labKey}.result") }}" placeholder="Result" class="rounded-lg border-slate-300 bg-white px-2 py-1 text-xs">
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="space-y-2">
                <p class="text-xs font-semibold text-slate-700">Immunization Record</p>
                @foreach (['covid_vaccine' => 'COVID Vaccine', 'hepa_b' => 'Hepa B Vaccine'] as $vacKey => $vacLabel)
                    <div class="rounded-lg border border-slate-100 bg-slate-50/70 p-2.5">
                        <span class="text-xs font-semibold text-slate-800">{{ $vacLabel }}</span>
                        <div class="mt-1.5 grid grid-cols-2 gap-2 sm:grid-cols-4">
                            <label class="text-[11px] text-slate-600">1st Dose<input type="date" name="immunization_record[{{ $vacKey }}][dose_1]" value="{{ old("immunization_record.{$vacKey}.dose_1") }}" class="mt-0.5 block w-full rounded-lg border-slate-300 bg-white px-2 py-1 text-xs"></label>
                            <label class="text-[11px] text-slate-600">2nd Dose<input type="date" name="immunization_record[{{ $vacKey }}][dose_2]" value="{{ old("immunization_record.{$vacKey}.dose_2") }}" class="mt-0.5 block w-full rounded-lg border-slate-300 bg-white px-2 py-1 text-xs"></label>
                            <label class="text-[11px] text-slate-600">3rd / 1st Booster<input type="date" name="immunization_record[{{ $vacKey }}][dose_3]" value="{{ old("immunization_record.{$vacKey}.dose_3") }}" class="mt-0.5 block w-full rounded-lg border-slate-300 bg-white px-2 py-1 text-xs"></label>
                            <label class="text-[11px] text-slate-600">2nd Booster<input type="date" name="immunization_record[{{ $vacKey }}][dose_4]" value="{{ old("immunization_record.{$vacKey}.dose_4") }}" class="mt-0.5 block w-full rounded-lg border-slate-300 bg-white px-2 py-1 text-xs"></label>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </details>
</div>