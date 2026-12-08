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
        'symptom_duration_days',
        'symptom_severity',
        'symptom_frequency',
        'symptom_other_concerns',
    ];

    private const REQUIRED_SYMPTOM_INTAKE_FIELDS = [
        'symptom_main_complaint',
        'symptom_symptoms',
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
            'clinic_provider_id' => [
                'nullable',
                'integer',
                Rule::exists('clinic_providers', 'id')->where('is_active', true),
            ],
        ]);

        if (blank($validated['clinic_provider_id'] ?? null)) {
            return response()->json([
                ...$availability->publicProviderAvailability($validated['date']),
                'slots' => [],
            ]);
        }

        $clinicProviderId = (int) $validated['clinic_provider_id'];

        if (! $availability->isPublicBookableProvider($clinicProviderId)) {
            throw ValidationException::withMessages([
                'clinic_provider_id' => 'Select an active Physician or Dentist.',
            ]);
        }

        return response()->json([
            'slots' => $availability->availableSlots(
                $validated['date'],
                clinicProviderId: $clinicProviderId,
            ),
            'has_active_schedule' => $availability->hasActiveSchedule(
                $clinicProviderId,
                $validated['date'],
            ),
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

        if ($patient !== null) {
            $request->merge([
                'first_name' => $patient->first_name,
                'middle_name' => $patient->middle_name,
                'last_name' => $patient->last_name,
                'date_of_birth' => $patient->date_of_birth?->toDateString(),
            ]);
        }

        $validated = $request->validate([
            'first_name' => [Rule::requiredIf($patient === null), 'nullable', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => [Rule::requiredIf($patient === null), 'nullable', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:'.ClinicTime::today()->toDateString()],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => [Rule::requiredIf($isOnlineAppointment), 'nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'existing_patient_number' => ['nullable', 'string', 'max:30'],
            'identity_type' => ['nullable', 'required_with:identity_number', Rule::in(['student', 'employee'])],
            'identity_number' => ['nullable', 'required_with:identity_type', 'string', 'max:100'],
            'visit_type' => ['nullable', Rule::in(['walk_in', 'online_appointment'])],
            'requested_date' => [
                Rule::requiredIf($isOnlineAppointment),
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:'.ClinicTime::today()->toDateString(),
                'before_or_equal:'.ClinicTime::today()->addDays(90)->toDateString(),
            ],
            'requested_time' => [Rule::requiredIf($isOnlineAppointment), 'nullable', 'date_format:H:i'],
            'clinic_provider_id' => [
                Rule::requiredIf($isOnlineAppointment),
                'nullable',
                'integer',
                Rule::exists('clinic_providers', 'id')->where('is_active', true),
            ],
            'consent_given' => ['accepted'],
            'reason_for_visit' => ['nullable', 'string', 'max:2000'],
            'symptom_main_complaint' => ['nullable', 'string', 'max:500'],
            'symptom_symptoms' => ['nullable', 'string', 'max:1000'],
            'symptom_duration_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'symptom_severity' => ['nullable', 'integer', 'min:0', 'max:10'],
            'symptom_frequency' => ['nullable', 'string', 'max:200'],
            'symptom_other_concerns' => ['nullable', 'string', 'max:1000'],
            'gender' => ['nullable', 'string', 'in:Female,Male,Other'],
            'height_cm' => ['nullable', 'numeric', 'min:30', 'max:250'],
            'weight_kg' => ['nullable', 'numeric', 'min:1', 'max:500'],
            'blood_pressure' => ['nullable', 'string', 'max:20'],
            'temperature_c' => ['nullable', 'numeric', 'min:25', 'max:45'],
            'pulse_rate' => ['nullable', 'integer', 'min:20', 'max:300'],
            'respiratory_rate' => ['nullable', 'integer', 'min:4', 'max:80'],
            'oxygen_saturation' => ['nullable', 'numeric', 'min:50', 'max:100'],
        ]);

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
            unset($validated['existing_patient_number']);
            unset($validated['identity_type'], $validated['identity_number']);
        } else {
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
            $clinicProviderId = (int) $validated['clinic_provider_id'];

            if (! $availability->isPublicBookableProvider($clinicProviderId)) {
                return back()
                    ->withErrors([
                        'clinic_provider_id' => 'Select an active Physician or Dentist available on the selected date.',
                    ])
                    ->withInput($request->except(self::SYMPTOM_INTAKE_FIELDS));
            }

            if (! $availability->hasActiveSchedule($clinicProviderId, $requestedAt->toDateString())) {
                return back()
                    ->withErrors([
                        'clinic_provider_id' => 'This provider has no active schedule for the selected date. Contact clinic staff to activate or configure availability.',
                    ])
                    ->withInput($request->except(self::SYMPTOM_INTAKE_FIELDS));
            }

            if (! $availability->isAvailable($requestedAt, clinicProviderId: $clinicProviderId)) {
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
            'symptom_concern' => $symptomConcern,
            'symptom_summary' => null,
            'visit_type' => $visitType,
            'requested_at' => $requestedAt,
            'possible_match_patient_id' => $possibleMatchPatient?->id,
            'existing_patient_number' => ($validated['existing_patient_number'] ?? null)
                ? strtoupper(trim($validated['existing_patient_number']))
                : null,
            'patient_id' => $patient?->id,
            'status' => 'pending',
            'check_in_date' => ClinicTime::today()->toDateString(),
        ];

        if ($visitType === 'online_appointment' && $requestedAt !== null) {
            $checkIn = $availability->reserveIfAvailable(
                $requestedAt,
                fn (): CheckIn => $this->createCheckIn($checkInAttributes, $patient),
                clinicProviderId: (int) $validated['clinic_provider_id'],
            );

            if ($checkIn === null) {
                return back()
                    ->withErrors(['requested_time' => 'That appointment time is no longer available. Please choose another open time.'])
                    ->withInput($request->except(self::SYMPTOM_INTAKE_FIELDS));
            }
        } else {
            $checkIn = $this->createCheckIn($checkInAttributes, $patient);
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

            return $checkIn;
        }, 5);
    }
}
