<?php

namespace App\Http\Controllers;

use App\Models\CheckIn;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\PatientAppointmentDuplicateDetected;
use App\Services\AppointmentAvailability;
use App\Services\AppointmentDuplicateDetector;
use App\Services\WaitingTimePredictor;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PatientCheckInController extends Controller
{
    public function showPublic(): View
    {
        return view('check-ins.public', ['patient' => null]);
    }

    public function show(Patient $patient): View
    {
        return view('check-ins.public', ['patient' => $patient]);
    }

    public function availableSlots(Request $request, AppointmentAvailability $availability): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.today()->addDays(90)->toDateString()],
        ]);

        return response()->json([
            'slots' => $availability->availableSlots($validated['date']),
        ]);
    }

    public function status(CheckIn $checkIn, WaitingTimePredictor $predictor): View
    {
        $waitPrediction = null;
        $estimatedAt = null;

        if (in_array($checkIn->status, ['registered', 'in_consultation'], true) && $checkIn->queue_registered_at !== null) {
            $waitPrediction = $predictor->estimateRemainingWait($checkIn);
            $estimatedAt = ($checkIn->requested_at?->isFuture() ? $checkIn->requested_at : now())
                ->copy()
                ->addMinutes($waitPrediction['wait_minutes']);
        }

        return view('check-ins.status', [
            'checkIn' => $checkIn,
            'waitPrediction' => $waitPrediction,
            'estimatedAt' => $estimatedAt,
        ]);
    }

    public function storePublic(Request $request, AppointmentAvailability $availability): RedirectResponse
    {
        return $this->submit($request, $availability);
    }

    public function store(Request $request, Patient $patient, AppointmentAvailability $availability): RedirectResponse
    {
        return $this->submit($request, $availability, $patient);
    }

    private function submit(Request $request, AppointmentAvailability $availability, ?Patient $patient = null): RedirectResponse
    {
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
            'middle_name' => [Rule::requiredIf($patient === null), 'nullable', 'string', 'max:100'],
            'last_name' => [Rule::requiredIf($patient === null), 'nullable', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => [Rule::requiredIf($isOnlineAppointment), 'nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'existing_patient_number' => ['nullable', 'string', 'max:30'],
            'visit_type' => ['nullable', Rule::in(['walk_in', 'online_appointment'])],
            'requested_date' => [
                Rule::requiredIf($isOnlineAppointment),
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:today',
                'before_or_equal:'.today()->addDays(90)->toDateString(),
            ],
            'requested_time' => [Rule::requiredIf($isOnlineAppointment), 'nullable', 'date_format:H:i'],
            'consent_given' => ['accepted'],
            'reason_for_visit' => ['nullable', 'string', 'max:2000'],
            'gender' => ['nullable', 'string', 'in:Female,Male,Other'],
            'height_cm' => ['nullable', 'numeric', 'min:30', 'max:250'],
            'weight_kg' => ['nullable', 'numeric', 'min:1', 'max:500'],
            'blood_pressure' => ['nullable', 'string', 'max:20'],
            'temperature_c' => ['nullable', 'numeric', 'min:25', 'max:45'],
            'pulse_rate' => ['nullable', 'integer', 'min:20', 'max:300'],
            'respiratory_rate' => ['nullable', 'integer', 'min:4', 'max:80'],
            'oxygen_saturation' => ['nullable', 'numeric', 'min:50', 'max:100'],
        ]);

        if ($patient !== null) {
            $validated = array_replace($validated, [
                'first_name' => $patient->first_name,
                'middle_name' => $patient->middle_name,
                'last_name' => $patient->last_name,
                'date_of_birth' => $patient->date_of_birth?->toDateString(),
            ]);
            unset($validated['existing_patient_number']);
        } else {
            $validated['first_name'] = trim($validated['first_name']);
            $validated['middle_name'] = trim($validated['middle_name']);
            $validated['last_name'] = trim($validated['last_name']);
        }

        $visitType = $validated['visit_type'] ?? 'walk_in';
        $requestedAt = null;

        if ($visitType === 'online_appointment') {
            $requestedAt = Carbon::createFromFormat(
                'Y-m-d H:i',
                $validated['requested_date'].' '.$validated['requested_time'],
            );

            if (! $availability->isAvailable($requestedAt)) {
                return back()
                    ->withErrors(['requested_time' => 'That appointment time is no longer available. Please choose another open time.'])
                    ->withInput();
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

        $checkIn = CheckIn::create([
            ...$validated,
            'visit_type' => $visitType,
            'requested_at' => $requestedAt,
            'possible_match_patient_id' => $possibleMatchPatient?->id,
            'existing_patient_number' => ($validated['existing_patient_number'] ?? null)
                ? strtoupper(trim($validated['existing_patient_number']))
                : null,
            'patient_id' => $patient?->id,
            'status' => 'pending',
            'check_in_date' => now()->toDateString(),
        ]);

        if ($duplicateMatch !== null) {
            $staffRecipients = User::query()
                ->where('role', User::ROLE_CLINIC_STAFF)
                ->where('approval_status', User::APPROVAL_APPROVED)
                ->where('is_active', true)
                ->get();

            Notification::send($staffRecipients, new PatientAppointmentDuplicateDetected(
                newCheckInId: $checkIn->id,
                patientName: $checkIn->full_name,
                scheduledAt: $checkIn->requested_at->format('M j, Y g:i A'),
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

        return redirect()->to($statusUrl)->with(
            'status',
            $visitType === 'online_appointment'
                ? 'Your appointment request was sent to clinic staff for review. It is not confirmed until staff approve it.'
                : 'Your check-in request was sent to the clinic for review. It is not yet a queue registration.',
        );
    }
}
