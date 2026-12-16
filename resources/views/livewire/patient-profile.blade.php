<div class="healthsync-dashboard patient-profile-workspace">
    @include('livewire.partials.clinical-navigation', ['active' => 'patients'])
    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Clinic / Patient records'])
        <div class="page-heading">
            <div>
                <h2>{{ $patient->full_name }}</h2>
                <p>{{ $patient->patient_number }} · {{ strtoupper($patient->campus ?? 'QC') }} Campus · DOB: {{ $patient->date_of_birth?->format('M d, Y') ?: 'Not recorded' }}</p>
            @php($pastNums = is_array($patient->health_examination_card['past_patient_numbers'] ?? null) ? array_values(array_filter($patient->health_examination_card['past_patient_numbers'])) : [])
            @if (! empty($pastNums))
                <div style="margin-top: 0.45rem; display: flex; flex-wrap: wrap; align-items: center; gap: 0.4rem;">
                    <span style="font-size: 0.7rem; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.04em;">Past Visit Numbers:</span>
                    @foreach (array_reverse($pastNums) as $pNum)
                        <span style="font-size: 0.72rem; font-weight: 700; color: #334155; background-color: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 0.45rem; padding: 0.15rem 0.5rem;">{{ $pNum }}</span>
                    @endforeach
                </div>
            @endif
            </div>
            <a href="{{ route('patients') }}" class="small-outline-button">Back to patient records</a>
        </div>
        @if (session()->has('status'))
            <div x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms><div wire:key="status-{{ md5((string) session('status') . microtime(true)) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms><p class="clinical-notice" role="status">{{ session('status') }}</p></div></div>
        @endif
        <section class="directory-panel space-y-6">
            <div class="panel-heading">
                <div>
                    <strong>WCC Campus Dental and Medical Clinic — School Health Examination Card</strong>
                    <small>Form QR-CDMC-020 · Official student &amp; medical examination record</small>
                </div>
                <span class="record-count">QR-CDMC-020</span>
            </div>
            <form wire:submit="saveHealthExaminationCard" class="space-y-6 px-4 pb-5">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <label class="text-xs font-semibold text-slate-700">First Name *<input type="text" wire:model="firstName" required class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-sm"></label>
                    <label class="text-xs font-semibold text-slate-700">Middle Name<input type="text" wire:model="middleName" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-sm"></label>
                    <label class="text-xs font-semibold text-slate-700">Last Name *<input type="text" wire:model="lastName" required class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-sm"></label>
                </div>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <label class="text-xs font-semibold text-slate-700">Age<input type="text" wire:model="age" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                    <label class="text-xs font-semibold text-slate-700">Gender<select wire:model="gender" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"><option value="">Select</option><option value="Female">Female</option><option value="Male">Male</option></select></label>
                    <label class="text-xs font-semibold text-slate-700">Civil Status<select wire:model="civilStatus" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"><option value="">Select</option><option value="Single">Single</option><option value="Married">Married</option><option value="Widowed">Widowed</option></select></label>
                    <label class="text-xs font-semibold text-slate-700">Strand / Course<input type="text" wire:model="strandCourse" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                </div>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <label class="text-xs font-semibold text-slate-700 sm:col-span-2">Home Address<input type="text" wire:model="address" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                    <label class="text-xs font-semibold text-slate-700">Mobile Number<input type="text" wire:model="phone" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
                    <p class="text-xs font-bold uppercase tracking-wider text-[#192f52]">In Case of Emergency, Please Notify</p>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <label class="text-xs font-semibold text-slate-700">Name<input type="text" wire:model="emergencyContactName" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-sm"></label>
                        <label class="text-xs font-semibold text-slate-700">Relationship<input type="text" wire:model="emergencyContactRelationship" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-sm"></label>
                        <label class="text-xs font-semibold text-slate-700">Contact Number<input type="text" wire:model="emergencyContactPhone" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-sm"></label>
                    </div>
                </div>
                <hr style="border: 0; border-top: 2px solid #cbd5e1; margin: 1.5rem 0 1.25rem 0;">
<div class="space-y-2">
                    <p class="text-xs font-bold uppercase tracking-wider text-[#192f52]">Family History (Y / N)</p>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        @foreach (['hypertension' => 'Hypertension', 'heart_disease' => 'Heart Disease', 'diabetes_mellitus' => 'Diabetes Mellitus', 'kidney_disease' => 'Kidney Disease', 'cancer' => 'Cancer', 'asthma' => 'Asthma', 'allergy' => 'Allergy', 'others' => 'Others'] as $fhKey => $fhLabel)
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2">
                                <span class="text-xs font-semibold text-slate-800">{{ $fhLabel }}</span>
                                <div class="flex items-center gap-2">
                                    <label class="inline-flex items-center gap-1 text-xs"><input type="radio" wire:model="healthCard.family_history.{{ $fhKey }}.status" value="Y"> Y</label>
                                    <label class="inline-flex items-center gap-1 text-xs"><input type="radio" wire:model="healthCard.family_history.{{ $fhKey }}.status" value="N"> N</label>
                                    @if ($fhKey === 'others')<input type="text" wire:model="healthCard.family_history.{{ $fhKey }}.details" placeholder="Specify" class="w-24 rounded border-slate-300 px-2 py-1 text-xs">@endif
                                    <input type="text" wire:model="healthCard.family_history.{{ $fhKey }}.relationship" placeholder="Relationship" class="w-24 rounded border-slate-300 px-2 py-1 text-xs">
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <hr style="border: 0; border-top: 2px solid #cbd5e1; margin: 1.5rem 0 1.25rem 0;">
<div class="space-y-2">
                    <p class="text-xs font-bold uppercase tracking-wider text-[#192f52]">Personal Medical History (Y / N)</p>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        @foreach (['hypertension' => 'Hypertension', 'asthma' => 'Asthma', 'diabetes_mellitus' => 'Diabetes Mellitus', 'heart_disease' => 'Heart Disease', 'allergies' => 'Allergies (if yes, specify)', 'depression' => 'Depression', 'seizure' => 'Seizure', 'anemia' => 'Anemia', 'surgical_operations' => 'Surgical Operations (specify)', 'yellowish_discoloration' => 'Yellowish Discoloration', 'error_of_refraction' => 'Error of Refraction', 'pulmonary_tuberculosis' => 'Pulmonary Tuberculosis', 'bleeding_disorder' => 'Bleeding Disorder', 'others' => 'Others (pls. specify)'] as $pmKey => $pmLabel)
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2">
                                <span class="text-xs font-semibold text-slate-800">{{ $pmLabel }}</span>
                                <div class="flex items-center gap-2">
                                    <label class="inline-flex items-center gap-1 text-xs"><input type="radio" wire:model="healthCard.personal_medical_history.{{ $pmKey }}.status" value="Y"> Y</label>
                                    <label class="inline-flex items-center gap-1 text-xs"><input type="radio" wire:model="healthCard.personal_medical_history.{{ $pmKey }}.status" value="N"> N</label>
                                    @if (in_array($pmKey, ['allergies', 'surgical_operations', 'others'], true))<input type="text" wire:model="healthCard.personal_medical_history.{{ $pmKey }}.details" placeholder="Specify" class="w-24 rounded border-slate-300 px-2 py-1 text-xs">@endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <label class="block text-xs font-semibold text-slate-700 pt-1">Last Hospitalization (Reason)<input type="text" wire:model="healthCard.personal_medical_history.last_hospitalization" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                </div>
                <hr style="border: 0; border-top: 2px solid #cbd5e1; margin: 1.5rem 0 1.25rem 0;">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 1.25rem; align-items: start;">
                    <div class="space-y-2">
                        <p class="text-xs font-bold uppercase tracking-wider text-[#192f52]">Social History &amp; Immunization</p>
                        <div class="rounded-lg border border-slate-200 bg-white p-3 space-y-2">
                            <div class="flex items-center justify-between text-xs font-semibold"><span>Smoking</span><div class="flex gap-3"><label><input type="radio" wire:model="healthCard.social_history.smoking.status" value="Y"> Y</label><label><input type="radio" wire:model="healthCard.social_history.smoking.status" value="N"> N</label></div></div>
                            <div class="grid grid-cols-2 gap-2"><input type="text" wire:model="healthCard.social_history.smoking.age_started" placeholder="Age started" class="rounded border-slate-300 px-2 py-1 text-xs"><input type="text" wire:model="healthCard.social_history.smoking.sticks_per_day" placeholder="Sticks/day" class="rounded border-slate-300 px-2 py-1 text-xs"></div>
                            <div class="flex items-center justify-between text-xs font-semibold pt-2"><span>Drinking Alcohol</span><div class="flex gap-3"><label><input type="radio" wire:model="healthCard.social_history.alcohol.status" value="Y"> Y</label><label><input type="radio" wire:model="healthCard.social_history.alcohol.status" value="N"> N</label></div></div>
                            <div class="flex gap-4 text-xs"><label><input type="radio" wire:model="healthCard.social_history.alcohol.frequency" value="Occasionally"> Occasionally</label><label><input type="radio" wire:model="healthCard.social_history.alcohol.frequency" value="Regular"> Regular</label></div>
                        </div>
                        @foreach (['covid_vaccine' => 'COVID Vaccine', 'hepa_b' => 'Hepa B Vaccine'] as $vacKey => $vacLabel)
                            <div class="rounded-lg border border-slate-200 bg-white p-3 space-y-1.5">
                                <span class="text-xs font-semibold text-slate-800">{{ $vacLabel }}</span>
                                <div class="grid grid-cols-2 gap-2">
                                    <label class="text-[11px] text-slate-600">1st Dose<input type="date" wire:model="healthCard.immunization_record.{{ $vacKey }}.dose_1" class="mt-0.5 block w-full rounded border-slate-300 px-2 py-1 text-xs"></label>
                                    <label class="text-[11px] text-slate-600">2nd Dose<input type="date" wire:model="healthCard.immunization_record.{{ $vacKey }}.dose_2" class="mt-0.5 block w-full rounded border-slate-300 px-2 py-1 text-xs"></label>
                                    <label class="text-[11px] text-slate-600">3rd / 1st Booster<input type="date" wire:model="healthCard.immunization_record.{{ $vacKey }}.dose_3" class="mt-0.5 block w-full rounded border-slate-300 px-2 py-1 text-xs"></label>
                                    <label class="text-[11px] text-slate-600">2nd Booster<input type="date" wire:model="healthCard.immunization_record.{{ $vacKey }}.dose_4" class="mt-0.5 block w-full rounded border-slate-300 px-2 py-1 text-xs"></label>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="space-y-2">
                        <p class="text-xs font-bold uppercase tracking-wider text-[#192f52]">Laboratory Examinations</p>
                        @foreach (['chest_xray' => 'Chest X-ray', 'urinalysis' => 'Urinalysis', 'blood_typing' => 'Blood Typing', 'drug_testing' => 'Drug Testing', 'cbc' => 'Complete Blood Count', 'others' => 'Others (specify)'] as $labKey => $labLabel)
                            <div class="grid grid-cols-3 items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-1.5">
                                <span class="text-xs font-semibold text-slate-800">{{ $labLabel }}</span>
                                <input type="date" wire:model="healthCard.laboratory_examinations.{{ $labKey }}.date" class="rounded border-slate-300 px-2 py-1 text-xs">
                                <input type="text" wire:model="healthCard.laboratory_examinations.{{ $labKey }}.result" placeholder="Result" class="rounded border-slate-300 px-2 py-1 text-xs">
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="border-t-2 border-slate-300 pt-6 space-y-4">
                    <hr style="border: 0; border-top: 2px solid #cbd5e1; margin: 1.75rem 0 1.5rem 0;">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-[#192f52]">Medical / Nursing Findings (Grade 11 to 4th Year College)</p>
                        <p class="text-xs text-slate-500">Clinic Staff, Physicians, and Dentists can record physical examination findings by year level below.</p>
                    </div>
                    <div class="table-scroll rounded-xl border border-slate-200">
                        <table class="health-table min-w-[1050px] text-xs">
                            <thead>
                                <tr>
                                    <th class="w-48">Examination Item</th>
                                    @foreach ($gradeColumns as $colKey => $colLabel)<th>{{ $colLabel }} Findings</th>@endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($findingRows as $rowKey => $rowLabel)
                                    <tr>
                                        <td class="font-semibold text-slate-800 bg-slate-50">{{ $rowLabel }}</td>
                                        @foreach ($gradeColumns as $colKey => $colLabel)
                                            <td class="p-1.5"><input type="{{ $rowKey === 'date_of_exam' ? 'date' : 'text' }}" wire:model="healthCard.nursing_findings.{{ $rowKey }}.{{ $colKey }}" class="w-full rounded border-slate-300 px-2 py-1 text-xs"></td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                                        <div style="margin: 0.75rem 0.75rem 0.5rem 0.75rem; border: 1px solid #cbd5e1; background-color: #ffffff; border-radius: 0.9rem; padding: 1.25rem 1.4rem; display: flex; flex-direction: column; gap: 0.85rem;" x-data="{}">
                        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.5rem;">
                            <div>
                                <p style="margin: 0; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #1c3559;">Medical Examination Requirements Checklist</p>
                                <p style="margin: 0.2rem 0 0 0; font-size: 0.75rem; color: #64748b;">Mark each required examination as <strong style="color: #172b4d;">Completed</strong> or <strong style="color: #172b4d;">Not Yet Complete</strong> and specify the reason if pending.</p>
                            </div>
                        </div>

                        @php($examItems = [
                            'cbc' => 'Complete Blood Count',
                            'drug_test' => 'Drug Test',
                            'urinalysis' => 'Routine Urinalysis',
                            'physical_exam' => 'Physical Examination',
                            'chest_xray' => 'Chest X-Ray',
                        ])

                        <div style="display: flex; flex-direction: column; gap: 0.55rem;">
                            @foreach ($examItems as $examKey => $examName)
                                @php($isDone = ($healthCard['exam_checklist'][$examKey]['status'] ?? 'incomplete') === 'completed')
                                <div wire:key="exam-check-{{ $examKey }}" style="display: grid; grid-template-columns: minmax(180px, 1.1fr) auto minmax(220px, 1.5fr); align-items: center; gap: 0.85rem; padding: 0.6rem 0.85rem; border-radius: 0.65rem; border: 1px solid {{ $isDone ? '#86efac' : '#e2e8f0' }}; background-color: {{ $isDone ? '#f0fdf4' : '#f8fafc' }};">
                                    <span style="font-size: 0.8rem; font-weight: 700; color: #172b4d;">{{ $examName }}</span>

                                    <div style="display: inline-flex; align-items: center; gap: 0.75rem; font-size: 0.75rem; font-weight: 600;">
                                        <label style="display: inline-flex; align-items: center; gap: 0.3rem; color: #166534; cursor: pointer;">
                                            <input type="radio" wire:model.live="healthCard.exam_checklist.{{ $examKey }}.status" value="completed">
                                            Completed
                                        </label>
                                        <label style="display: inline-flex; align-items: center; gap: 0.3rem; color: #b45309; cursor: pointer;">
                                            <input type="radio" wire:model.live="healthCard.exam_checklist.{{ $examKey }}.status" value="incomplete">
                                            Not Yet Complete
                                        </label>
                                    </div>

                                    <div>
                                        @if (! $isDone)
                                            <input
                                                type="text"
                                                wire:model="healthCard.exam_checklist.{{ $examKey }}.reason"
                                                placeholder="Reason not yet complete (e.g., Pending lab result, To follow)..."
                                                style="width: 100%; box-sizing: border-box; padding: 0.42rem 0.65rem; border: 1px solid #cbd5e1; border-radius: 0.5rem; background: #ffffff; font-size: 0.76rem; color: #172b4d;"
                                            >
                                        @else
                                            <span style="font-size: 0.72rem; font-weight: 600; color: #166534;">✓ Completed</span>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div style="margin: 0.5rem 0.75rem; border: 1px solid #cbd5e1; background-color: #f8fafc; border-radius: 0.9rem; padding: 1.25rem 1.4rem; display: flex; flex-direction: column; gap: 0.9rem;">
                        <p style="margin: 0; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #1c3559;">Medical Clearance &amp; Examiner Sign-Off</p>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 0.65rem;">
                            <label style="display: flex; align-items: center; gap: 0.5rem; border: 1px solid #e2e8f0; background: #ffffff; padding: 0.6rem 0.85rem; border-radius: 0.6rem; font-size: 0.78rem; font-weight: 600; color: #172b4d; cursor: pointer;"><input type="radio" wire:model="healthCard.clearance.status" value="cleared"> Cleared without Restrictions</label>
                            <label style="display: flex; align-items: center; gap: 0.5rem; border: 1px solid #e2e8f0; background: #ffffff; padding: 0.6rem 0.85rem; border-radius: 0.6rem; font-size: 0.78rem; font-weight: 600; color: #172b4d; cursor: pointer;"><input type="radio" wire:model="healthCard.clearance.status" value="cleared_with_recommendations"> Cleared, with recommendations</label>
                            <label style="display: flex; align-items: center; gap: 0.5rem; border: 1px solid #e2e8f0; background: #ffffff; padding: 0.6rem 0.85rem; border-radius: 0.6rem; font-size: 0.78rem; font-weight: 600; color: #172b4d; cursor: pointer;"><input type="radio" wire:model="healthCard.clearance.status" value="not_cleared"> Not Cleared</label>
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0.85rem;">
                            <label style="display: flex; flex-direction: column; gap: 0.3rem; font-size: 0.75rem; font-weight: 600; color: #334155;">Recommendations / Further Evaluation For
                                <input type="text" wire:model="healthCard.clearance.recommendations" placeholder="Optional clinical notes..." style="width: 100%; box-sizing: border-box; padding: 0.5rem 0.65rem; border: 1px solid #cbd5e1; border-radius: 0.55rem; background: #ffffff; font-size: 0.8rem;">
                            </label>
                            <label style="display: flex; flex-direction: column; gap: 0.3rem; font-size: 0.75rem; font-weight: 600; color: #334155;">Sports Clearance
                                <select wire:model="healthCard.clearance.sports" style="width: 100%; box-sizing: border-box; padding: 0.5rem 0.65rem; border: 1px solid #cbd5e1; border-radius: 0.55rem; background: #ffffff; font-size: 0.8rem;"><option value="">Select</option><option value="All Sports">All Sports</option><option value="Certain Sports">Certain Sports</option></select>
                            </label>
                            <label style="display: flex; flex-direction: column; gap: 0.3rem; font-size: 0.75rem; font-weight: 600; color: #334155;">Examined By &amp; Designation
                                <input type="text" wire:model="healthCard.clearance.examined_by" placeholder="Dr. / Nurse Name &amp; Title" style="width: 100%; box-sizing: border-box; padding: 0.5rem 0.65rem; border: 1px solid #cbd5e1; border-radius: 0.55rem; background: #ffffff; font-size: 0.8rem;">
                            </label>
                        </div>
                    </div>
                </div>
                <div class="clinical-form-actions" style="padding: 1rem 1.5rem 1.5rem 1.5rem; display: flex; justify-content: flex-end;"><button type="submit" class="primary-button">Save WCC School Health Examination Card</button></div>
            </form>
        </section>
        <section class="directory-panel space-y-4">
            <div class="panel-heading">
                <div>
                    <strong>Medical Treatment Record</strong>
                    <small>Log clinic visits, chief complaints, treatments done, and attending staff/physician/dentist.</small>
                </div>
            </div>
            <form wire:submit="addTreatmentRow" style="margin: 0.75rem 1.75rem 1.5rem 1.75rem; padding: 1.25rem 1.4rem; border: 1px solid #cbd5e1; border-radius: 0.9rem; background-color: #f8fafc; display: flex; flex-direction: column; gap: 0.9rem;">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(185px, 1fr)); gap: 0.9rem;">
                <label class="text-xs font-semibold text-slate-700">Date *<input type="date" wire:model="newTreatmentDate" required class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs"></label>
                <label class="text-xs font-semibold text-slate-700">Chief Complaint *<input type="text" wire:model="newTreatmentComplaint" placeholder="e.g., Headache" required class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs"></label>
                <label class="text-xs font-semibold text-slate-700">Intervention / Treatment *<input type="text" wire:model="newTreatmentDone" placeholder="e.g., BP check" required class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs"></label>
                <label class="text-xs font-semibold text-slate-700">Remarks<input type="text" wire:model="newTreatmentRemarks" placeholder="Rested" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs"></label>
                <label class="text-xs font-semibold text-slate-700">Attended By *<input type="text" wire:model="newTreatmentAttendedBy" required class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs"></label>
                </div>
                <div style="display: flex; justify-content: flex-end;"><button type="submit" class="primary-button" style="padding: 0.55rem 1.2rem; font-size: 0.8rem;">+ Add Treatment</button></div>
            </form>
            <div class="table-scroll">
                <table class="health-table">
                    <thead><tr><th>Date</th><th>Chief Complaint</th><th>Intervention / Treatment Done</th><th>Remarks</th><th>Attended By (Name/Position)</th><th><span class="sr-only">Remove</span></th></tr></thead>
                    <tbody>
                        @forelse ($healthCard['treatment_records'] ?? [] as $tIdx => $tRow)
                            <tr wire:key="treatment-row-{{ $tIdx }}">
                                <td>{{ $tRow['date'] ?? '—' }}</td>
                                <td>{{ $tRow['chief_complaint'] ?? '—' }}</td>
                                <td>{{ $tRow['treatment_done'] ?? '—' }}</td>
                                <td>{{ $tRow['remarks'] ?: '—' }}</td>
                                <td>{{ $tRow['attended_by'] ?? '—' }}</td>
                                <td><button type="button" wire:click="removeTreatmentRow({{ $tIdx }})" class="small-outline-button destructive-action">Remove</button></td>
                            </tr>
                        @empty
                            <tr><td colspan="6">No treatment entries recorded on this card yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>