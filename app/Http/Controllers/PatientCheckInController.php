<?php

namespace App\Http\Controllers;

use App\Exceptions\ResendDeliveryException;
use App\Models\Appointment;
use App\Models\CheckIn;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\PatientAppointmentDuplicateDetected;
use App\Notifications\PatientAppointmentSlotSecuredNotification;
use App\Services\AppointmentAvailability;
use App\Services\AppointmentDuplicateDetector;
use App\Services\PatientAppointmentAccess;
use App\Support\ClinicTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PatientCheckInController extends Controller
{
    private const SYMPTOM_INTAKE_FIELDS = [
        'symptom_main_complaint',
        'symptom_symptoms',
        'symptom_started_when',
        'symptom_duration_days',
        'symptom_severity',
        'symptom_frequency',
        'symptom_other_concerns',
    ];

    private const REQUIRED_SYMPTOM_INTAKE_FIELDS = [
        'symptom_main_complaint',
        'symptom_symptoms',
        'symptom_started_when',
        'symptom_duration_days',
        'symptom_severity',
        'symptom_frequency',
    ];

    public function showPublic(AppointmentAvailability $availability): View
    {
        return view('check-ins.public', [
            'patient' => null,
            'hourlyCapacity' => $availability->hourlyCapacity(),
        ]);
    }

    public function show(
        Patient $patient,
        PatientAppointmentAccess $access,
        AppointmentAvailability $availability,
    ): View {
        if (! $access->isVerified('patient', $patient->id)) {
            return view('check-ins.identity-verification', ['patientId' => $patient->id]);
        }

        return view('check-ins.public', [
            'patient' => $patient,
            'hourlyCapacity' => $availability->hourlyCapacity(),
        ]);
    }

    public function availableSlots(Request $request, AppointmentAvailability $availability): JsonResponse
    {
        $validated = $request->validate([
            'date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.ClinicTime::today()->toDateString(),
                'before_or_equal:'.ClinicTime::today()->addDays(90)->toDateString(),
            ],
            'campus' => ['nullable', 'string', 'max:30'],
        ]);

        $rawCampus = strtolower(trim((string) ($validated['campus'] ?? 'qc')));
        $campusKey = str_contains($rawCampus, 'anti') ? 'antipolo' : 'qc';

        return response()->json([
            'slots' => $availability->availableSlots($validated['date'], null, null, null, $campusKey),
        ]);
    }

    public function status(CheckIn $checkIn): View
    {
        return view('check-ins.status', ['checkInId' => $checkIn->id]);
    }

    public function manageAppointment(Appointment $appointment): View
    {
        return view('patient-appointments.manage', ['appointmentId' => $appointment->id]);
    }

    public function storePublic(
        Request $request,
        AppointmentAvailability $availability,
        PatientAppointmentAccess $access,
    ): RedirectResponse {
        return $this->submit($request, $availability, $access);
    }

    public function store(
        Request $request,
        Patient $patient,
        AppointmentAvailability $availability,
        PatientAppointmentAccess $access,
    ): RedirectResponse {
        return $this->submit($request, $availability, $access, $patient);
    }

    private function submit(
        Request $request,
        AppointmentAvailability $availability,
        PatientAppointmentAccess $access,
        ?Patient $patient = null,
    ): RedirectResponse {
        abort_if($patient !== null && ! $access->isVerified('patient', $patient->id), 403);

        $isOnlineAppointment = $request->input('visit_type') === 'online_appointment';

        $matchedRecord = $patient;
        if ($matchedRecord === null) {
            $sid = strtoupper(trim((string) $request->input('identity_number', '')));
            $fn = mb_strtolower(trim((string) $request->input('first_name', '')));
            $ln = mb_strtolower(trim((string) $request->input('last_name', '')));
            $idRec = \App\Models\PatientIdentity::query()
                ->when($sid !== '', fn ($q) => $q->whereRaw('UPPER(TRIM(school_id)) = ?', [$sid]))
                ->when($sid === '' && $fn !== '' && $ln !== '', fn ($q) => $q->whereRaw('LOWER(TRIM(first_name)) = ?', [$fn])->whereRaw('LOWER(TRIM(last_name)) = ?', [$ln]))
                ->with('patient')
                ->first();
            $matchedRecord = $idRec?->patient ?? (
                ($fn !== '' && $ln !== '')
                    ? \App\Models\Patient::query()->whereRaw('LOWER(TRIM(first_name)) = ?', [$fn])->whereRaw('LOWER(TRIM(last_name)) = ?', [$ln])->first()
                    : null
            );
        }
        $hasSavedCard = $matchedRecord !== null && is_array($matchedRecord->health_examination_card) && $matchedRecord->health_examination_card !== [];
        if ($matchedRecord !== null && filled($request->input('email')) && blank($matchedRecord->email)) {
            $matchedRecord->update(['email' => trim((string) $request->input('email'))]);
        }
        if ($hasSavedCard || $request->boolean('has_health_card')) {
            $savedCard = is_array($matchedRecord?->health_examination_card) ? $matchedRecord->health_examination_card : [];
            $request->merge([
                'first_name' => $request->input('first_name') ?: $matchedRecord?->first_name,
                'middle_name' => $request->input('middle_name') ?: $matchedRecord?->middle_name,
                'last_name' => $request->input('last_name') ?: $matchedRecord?->last_name,
                'date_of_birth' => $request->input('date_of_birth') ?: ($matchedRecord?->date_of_birth?->toDateString() ?: '2000-01-01'),
                'age' => $request->input('age') ?: ($savedCard['age'] ?? ($matchedRecord?->date_of_birth?->age ?: 18)),
                'gender' => $request->input('gender') ?: ($matchedRecord?->gender ?: 'Female'),
                'civil_status' => $request->input('civil_status') ?: ($savedCard['civil_status'] ?? 'Single'),
                'strand_course' => $request->input('strand_course') ?: ($savedCard['strand_course'] ?? 'College'),
                'email' => $request->input('email') ?: $matchedRecord?->email,
                'phone' => $request->input('phone') ?: ($matchedRecord?->phone ?: 'N/A'),
                'address' => $request->input('address') ?: ($matchedRecord?->address ?: 'On file'),
                'emergency_contact_name' => $request->input('emergency_contact_name') ?: ($matchedRecord?->emergency_contact_name ?: 'On file'),
                'emergency_contact_relationship' => $request->input('emergency_contact_relationship') ?: ($matchedRecord?->emergency_contact_relationship ?: 'On file'),
                'emergency_contact_number' => $request->input('emergency_contact_number') ?: ($matchedRecord?->emergency_contact_phone ?: 'On file'),
                'family_history' => $request->input('family_history') ?: ($savedCard['family_history'] ?? ['others' => ['status' => 'N']]),
                'personal_medical_history' => $request->input('personal_medical_history') ?: ($savedCard['personal_medical_history'] ?? ['last_hospitalization' => 'None']),
                'social_history' => $request->input('social_history') ?: ($savedCard['social_history'] ?? ['smoking' => ['status' => 'N'], 'alcohol' => ['status' => 'N']]),
            ]);
        }

        if ($patient !== null) {
            $request->merge([
                'first_name' => $patient->first_name,
                'middle_name' => $patient->middle_name,
                'last_name' => $patient->last_name,
                'date_of_birth' => $patient->date_of_birth?->toDateString(),
            ]);
        }

               $validated = $request->validate([
            // 1. Ticked Personal & Emergency Details (REQUIRED, except middle_name)
            'first_name' => [Rule::requiredIf($patient === null), 'nullable', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => [Rule::requiredIf($patient === null), 'nullable', 'string', 'max:100'],
            'date_of_birth' => ['required', 'date', 'before_or_equal:'.ClinicTime::today()->toDateString()],
            'age' => ['required', 'integer', 'min:1', 'max:120'],
            'gender' => ['required', 'string', Rule::in(['Female', 'Male'])],
            'civil_status' => ['required', 'string', Rule::in(['Single', 'Married', 'Widowed'])],
            'strand_course' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:255'],

            'emergency_contact_name' => ['required', 'string', 'max:150'],
            'emergency_contact_relationship' => ['required', 'string', 'max:80'],
            'emergency_contact_number' => ['required', 'string', 'max:30'],

            // 2. Ticked Medical History Sections (REQUIRED Y/N answers)
            'family_history' => ['required', 'array'],
            'family_history.*.status' => ['required', Rule::in(['Y', 'N'])],
            'family_history.*.relationship' => ['nullable', 'string', 'max:120'],
            'family_history.*.details' => ['nullable', 'string', 'max:255'],

            'personal_medical_history' => ['required', 'array'],
            'personal_medical_history.*.status' => ['sometimes', 'required', Rule::in(['Y', 'N'])],
            'personal_medical_history.*.details' => ['nullable', 'string', 'max:255'],
            'personal_medical_history.last_hospitalization' => ['required', 'string', 'max:255'],

            'social_history' => ['required', 'array'],
            'social_history.smoking.status' => ['required', Rule::in(['Y', 'N'])],
            'social_history.smoking.age_started' => ['nullable', 'integer', 'min:5', 'max:100'],
            'social_history.smoking.sticks_per_day' => ['nullable', 'string', 'max:50'],
            'social_history.alcohol.status' => ['required', Rule::in(['Y', 'N'])],
            'social_history.alcohol.frequency' => ['nullable', Rule::in(['Occasionally', 'Regular'])],

            // 3. Unticked Sections (OPTIONAL — Authorized staff completes in Edit)
            'laboratory_examinations' => ['nullable', 'array'],
            'laboratory_examinations.*.date' => ['nullable', 'date'],
            'laboratory_examinations.*.result' => ['nullable', 'string', 'max:255'],

            'immunization_record' => ['nullable', 'array'],
            'immunization_record.*.*' => ['nullable', 'date'],

            // 4. Online Appointment & Campus Metadata
            'email' => [Rule::requiredIf($isOnlineAppointment), 'nullable', 'email', 'max:255'],
            'visit_type' => ['nullable', Rule::in(['walk_in', 'online_appointment'])],
            'campus' => ['nullable', Rule::in(['QC', 'Antipolo'])],
            'requested_date' => [
                Rule::requiredIf($isOnlineAppointment),
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:'.ClinicTime::today()->toDateString(),
                'before_or_equal:'.ClinicTime::today()->addDays(90)->toDateString(),
            ],
            'requested_time' => [Rule::requiredIf($isOnlineAppointment), 'nullable', 'date_format:H:i'],
            'consent_given' => ['accepted'],

            // 5. Guided AI Intake Fields
            'symptom_main_complaint' => ['nullable', 'string', 'max:500'],
            'symptom_symptoms' => ['nullable', 'string', 'max:1000'],
            'symptom_started_when' => ['nullable', 'string', 'max:200'],
            'symptom_duration_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'symptom_severity' => ['nullable', 'integer', 'min:0', 'max:10'],
            'symptom_frequency' => ['nullable', 'string', 'max:200'],
            'symptom_other_concerns' => ['nullable', 'string', 'max:1000'],
        ]);

         $validated['campus'] = $validated['campus'] ?? ($patient?->campus ?? 'QC');


        $hasSymptomIntake = collect(self::SYMPTOM_INTAKE_FIELDS)
            ->contains(fn (string $field): bool => filled($validated[$field] ?? null));

        if ($hasSymptomIntake) {
            $missingFields = array_values(array_filter(
                self::REQUIRED_SYMPTOM_INTAKE_FIELDS,
                fn (string $field): bool => blank($validated[$field] ?? null),
            ));

            if ($missingFields !== []) {
                throw ValidationException::withMessages([
                    $missingFields[0] => 'Complete the required guided-intake questions before submitting.',
                ]);
            }
        }

        $symptomConcern = $this->buildSymptomConcern($validated);
        foreach (self::SYMPTOM_INTAKE_FIELDS as $field) {
            unset($validated[$field]);
        }

                if ($patient !== null) {
            $validated = array_replace($validated, [
                'first_name' => $patient->first_name,
                'middle_name' => $patient->middle_name,
                'last_name' => $patient->last_name,
                'date_of_birth' => $patient->date_of_birth?->toDateString(),
            ]);
        }

        else {
            $validated['first_name'] = trim($validated['first_name']);
            $middleName = trim($validated['middle_name'] ?? '');
            $validated['middle_name'] = $middleName !== '' ? $middleName : null;
            $validated['last_name'] = trim($validated['last_name']);
        }

        $visitType = $validated['visit_type'] ?? 'walk_in';
        $requestedAt = null;

        if ($visitType === 'online_appointment') {
            $requestedAt = ClinicTime::parseAppointment(
                $validated['requested_date'].' '.$validated['requested_time'],
            );

            if (! $availability->isAvailable($requestedAt)) {
                return back()
                    ->withErrors(['requested_time' => 'That appointment time is no longer available. Please choose another open time.'])
                    ->withInput($request->except(self::SYMPTOM_INTAKE_FIELDS));
            }
        }

        $possibleMatchPatient = null;
        if ($patient === null && filled($validated['date_of_birth'] ?? null)) {
            $possibleMatchPatient = Patient::query()
                ->matchingIdentity(
                    $validated['first_name'],
                    $validated['middle_name'],
                    $validated['last_name'],
                    $validated['date_of_birth'],
                )
                ->orderBy('id')
                ->first();
        }

        $duplicateMatch = null;
        if ($visitType === 'online_appointment' && $requestedAt !== null) {
            $patientNumber = filled($validated['existing_patient_number'] ?? null)
                ? strtoupper(trim($validated['existing_patient_number']))
                : null;
            $knownPatient = $patient ?? $possibleMatchPatient;

            if ($knownPatient === null && $patientNumber !== null) {
                $knownPatient = Patient::query()
                    ->where('patient_number', $patientNumber)
                    ->first();
            }

            $duplicateMatch = app(AppointmentDuplicateDetector::class)->findForPatientRequest(
                $validated['first_name'],
                $validated['middle_name'] ?? null,
                $validated['last_name'],
                $validated['date_of_birth'] ?? null,
                $knownPatient?->id,
                $patientNumber,
                $requestedAt,
            );
        }

        unset($validated['requested_date'], $validated['requested_time']);

        $checkInAttributes = [
            ...$validated,
            'reason_for_visit' => filled($request->input('reason_for_visit')) ? trim((string) $request->input('reason_for_visit')) : ($validated['reason_for_visit'] ?? null),
            'symptom_concern' => $symptomConcern,
            'symptom_summary' => filled($request->input('symptom_summary')) ? trim((string) $request->input('symptom_summary')) : null,
            'visit_type' => $visitType,
            'requested_at' => $requestedAt,
            'possible_match_patient_id' => $possibleMatchPatient?->id,
            'patient_id' => $patient?->id,
            'status' => 'pending',
            'check_in_date' => ClinicTime::today()->toDateString(),
        ];


        if ($visitType === 'online_appointment' && $requestedAt !== null) {
            $checkIn = $availability->reserveIfAvailable(
                $requestedAt,
                fn (): CheckIn => $this->createCheckIn($checkInAttributes, $patient),
            );

            if ($checkIn === null) {
                return back()
                    ->withErrors(['requested_time' => 'That appointment time is no longer available. Please choose another open time.'])
                    ->withInput($request->except(self::SYMPTOM_INTAKE_FIELDS));
            }
        } else {
            $em = CheckIn::query()->whereDate('check_in_date', ClinicTime::today()->toDateString())->where('visit_type', 'emergency')->whereNull('time_out_at')->where(function ($q) use ($patient, $matchedRecord, $validated) {
                $pid = $patient?->id ?? $matchedRecord?->id;
                if ($pid) $q->where('patient_id', $pid);
                $sid = strtoupper(trim((string) ($validated['identity_number'] ?? '')));
                if ($sid !== '') $q->orWhereRaw('UPPER(TRIM(identity_number)) = ?', [$sid]);
                $fn = mb_strtolower(trim((string) ($validated['first_name'] ?? '')));
                $ln = mb_strtolower(trim((string) ($validated['last_name'] ?? '')));
                if ($fn !== '' && $ln !== '') $q->orWhere(fn ($s) => $s->whereRaw('LOWER(TRIM(first_name)) = ?', [$fn])->whereRaw('LOWER(TRIM(last_name)) = ?', [$ln]));
            })->latest()->first();
            if ($em) {
                $clean = array_values(array_filter(is_array($em->symptom_concern) ? $em->symptom_concern : [], fn ($x) => $x !== 'QR_STUDENT_FILL_OPEN'));
                $em->update([...$checkInAttributes, 'patient_id' => $patient?->id ?? $matchedRecord?->id ?? $em->patient_id, 'visit_type' => 'emergency', 'status' => $em->status ?: 'in_consultation', 'symptom_concern' => $clean]);
                $tp = $patient ?? $matchedRecord;
                if ($tp) {
                    $cd = is_array($tp->health_examination_card) ? $tp->health_examination_card : [];
                    $cd = array_merge($cd, ['civil_status' => $validated['civil_status'] ?? null, 'strand_course' => $validated['strand_course'] ?? null, 'family_history' => $validated['family_history'] ?? [], 'personal_medical_history' => $validated['personal_medical_history'] ?? [], 'social_history' => $validated['social_history'] ?? [], '_qr_student_fill_allowed' => false]);
                    $tp->update(['health_examination_card' => $cd]);
                }
                $checkIn = $em;
            } else {
                $checkIn = $this->createCheckIn($checkInAttributes, $patient);
            }
        }

        if ($duplicateMatch !== null) {
            $staffRecipients = User::query()
                ->where('role', User::ROLE_CLINIC_STAFF)
                ->where('approval_status', User::APPROVAL_APPROVED)
                ->where('is_active', true)
                ->get();

            Notification::send($staffRecipients, new PatientAppointmentDuplicateDetected(
                newCheckInId: $checkIn->id,
                patientName: $checkIn->full_name,
                scheduledAt: ClinicTime::formatAppointment($checkIn->requested_at, 'M j, Y g:i A'),
                matchScore: $duplicateMatch['match_score'],
                source: $duplicateMatch['source'],
                existingAppointmentCode: $duplicateMatch['appointment_code'],
                existingCheckInId: $duplicateMatch['check_in_id'],
            ));
        }

        $statusUrl = URL::temporarySignedRoute(
            'patient-visits.status',
            now()->addDays(30),
            ['checkIn' => $checkIn],
        );

        $emailDeliveryFailed = false;
        if ($visitType === 'online_appointment' && filled($checkIn->email) && $checkIn->requested_at !== null) {
            try {
                Notification::route('mail', $checkIn->email)->notify(
                    new PatientAppointmentSlotSecuredNotification(
                        patientName: $checkIn->full_name,
                        scheduledAt: ClinicTime::formatAppointment($checkIn->requested_at, 'l, F j · g:i A'),
                        appointmentDate: ClinicTime::formatAppointment($checkIn->requested_at, 'l, F j, Y'),
                        appointmentTime: ClinicTime::formatAppointment($checkIn->requested_at, 'g:i A'),
                        statusUrl: $statusUrl,
                        idempotencyKey: "appointment-slot-secured-{$checkIn->id}",
                    ),
                );
            } catch (ResendDeliveryException) {
                $emailDeliveryFailed = true;
            }
        }

        $statusMessage = $visitType === 'online_appointment'
                ? 'Your appointment request was sent to clinic staff for review. It is not confirmed until staff approve it.'
                : 'Your check-in request was sent to the clinic for review. It is not yet a queue registration.';

        if ($emailDeliveryFailed) {
            $statusMessage .= ' The request was saved, but we could not send the email notice. Please contact the clinic for confirmation.';
        }

        return redirect()->to($statusUrl)->with('status', $statusMessage);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function buildSymptomConcern(array $validated): ?array
    {
        if (blank($validated['symptom_main_complaint'] ?? null)) {
            return null;
        }

        return [
            'main_complaint' => $validated['symptom_main_complaint'],
            'symptoms' => $validated['symptom_symptoms'],
            'started_when' => $validated['symptom_started_when'],
            'duration_days' => (int) $validated['symptom_duration_days'],
            'severity' => (int) $validated['symptom_severity'],
            'frequency' => $validated['symptom_frequency'],
            'other_concerns' => $validated['symptom_other_concerns'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createCheckIn(array $attributes, ?Patient $patient): CheckIn
    {
        return DB::transaction(function () use ($attributes, $patient): CheckIn {
            $checkIn = CheckIn::create($attributes);

            if ($patient !== null) {
                Patient::query()
                    ->lockForUpdate()
                    ->findOrFail($patient->id)
                    ->appendCheckInSymptomSummary($checkIn);
            }

            $campus = strtolower((string) ($checkIn->campus ?: "qc"));
        $clinicStaff = \App\Models\User::query()
            ->whereIn("role", ["clinic_staff", "admin"])
            ->where("is_active", true)
            ->whereRaw("LOWER(COALESCE(campus, ?)) = ?", ["qc", $campus])
            ->get();

        if ($clinicStaff->isNotEmpty()) {
            \Illuminate\Support\Facades\Notification::send(
                $clinicStaff,
                new \App\Notifications\NewPatientCheckInNotification($checkIn)
            );
        }

        return $checkIn;
        }, 5);
    }
}
