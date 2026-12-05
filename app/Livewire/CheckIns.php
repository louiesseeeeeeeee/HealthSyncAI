<?php

namespace App\Livewire;

use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\Appointment;
use App\Models\CheckIn as PatientCheckIn;
use App\Models\Patient;
use App\Notifications\PatientQueueTurnNotification;
use App\Services\WaitingTimePredictor;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;

class CheckIns extends Component
{
    use AuthorizesClinicStaff;
    use WithPagination;

    public string $statusFilter = 'pending';

    /**
     * @var list<int|string>
     */
    public array $selectedCheckInIds = [];

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
        $this->selectedCheckInIds = [];
    }

    public function selectVisibleCheckIns(): void
    {
        if ($this->statusFilter === 'queue') {
            $this->selectedCheckInIds = [];

            return;
        }

        $this->selectedCheckInIds = $this->checkInsQuery()
            ->paginate(15)
            ->getCollection()
            ->filter(fn (PatientCheckIn $checkIn): bool => in_array($checkIn->status, ['pending', 'rejected'], true))
            ->modelKeys();
    }

    public function clearSelectedCheckIns(): void
    {
        $this->selectedCheckInIds = [];
    }

    public function deleteSelectedCheckIns(): void
    {
        $validated = $this->validate([
            'selectedCheckInIds' => ['required', 'array', 'min:1', 'max:100'],
            'selectedCheckInIds.*' => ['required', 'integer', 'distinct', 'exists:check_ins,id'],
        ], [
            'selectedCheckInIds.required' => 'Select at least one check-in request to delete.',
            'selectedCheckInIds.min' => 'Select at least one check-in request to delete.',
        ]);
        $selectedIds = array_map('intval', $validated['selectedCheckInIds']);

        $deletedCount = DB::transaction(function () use ($selectedIds): int {
            $checkIns = PatientCheckIn::query()
                ->whereIn('id', $selectedIds)
                ->lockForUpdate()
                ->get();

            if ($checkIns->count() !== count($selectedIds)
                || $checkIns->contains(fn (PatientCheckIn $checkIn): bool => ! in_array($checkIn->status, ['pending', 'rejected'], true))) {
                $this->addError('selectedCheckInIds', 'Only pending or rejected submissions can be deleted. No requests were removed.');

                return 0;
            }

            $checkIns->each(fn (PatientCheckIn $checkIn) => $checkIn->delete());

            return $checkIns->count();
        });

        if ($deletedCount === 0) {
            return;
        }

        $this->selectedCheckInIds = [];
        $this->resetPage();
        session()->flash('status', "{$deletedCount} selected check-in request(s) deleted.");
    }

    public function callNextPatient(): void
    {
        $checkIn = PatientCheckIn::query()
            ->where('status', 'registered')
            ->whereDate('check_in_date', today())
            ->orderBy('queue_number')
            ->firstOrFail();

        $checkIn->forceFill([
            'status' => 'in_consultation',
            'reviewed_by_user_id' => auth()->id(),
            'reviewed_at' => now(),
            'called_at' => now(),
        ])->save();

        if (filled($checkIn->email)) {
            $statusUrl = URL::temporarySignedRoute(
                'patient-visits.status',
                now()->addDays(30),
                ['checkIn' => $checkIn],
            );

            Notification::route('mail', $checkIn->email)->notify(new PatientQueueTurnNotification(
                (int) $checkIn->queue_number,
                $checkIn->called_at->format('g:i A'),
                $statusUrl,
            ));
        }

        session()->flash('status', "Queue #{$checkIn->queue_number} has been called.");
    }

    public function completePatient(int $checkInId): void
    {
        $checkIn = PatientCheckIn::query()
            ->where('status', 'in_consultation')
            ->findOrFail($checkInId);

        $checkIn->forceFill([
            'status' => 'completed',
            'reviewed_by_user_id' => auth()->id(),
            'reviewed_at' => now(),
            'completed_at' => now(),
        ])->save();

        session()->flash('status', "Queue #{$checkIn->queue_number} has been completed.");
    }

    public function registerInQueue(int $checkInId): void
    {
        $this->reviewAndRegister($checkInId);
    }

    public function registerAsNewPatient(int $checkInId): void
    {
        $this->reviewAndRegister($checkInId, true);
    }

    private function reviewAndRegister(int $checkInId, bool $createNewPatient = false): void
    {
        $checkIn = PatientCheckIn::query()
            ->where('status', 'pending')
            ->findOrFail($checkInId);
        abort_unless($checkIn->consent_given, 422);
        abort_if($createNewPatient && $checkIn->patient_id !== null, 422);

        $matchedPatient = $this->findMatchingPatient($checkIn);

        if ($createNewPatient && $matchedPatient !== null) {
            $checkIn->forceFill(['possible_match_patient_id' => $matchedPatient->id])->save();
            session()->flash('status', "An existing patient record matches this request ({$matchedPatient->patient_number}). Match and register it to keep one patient record.");

            return;
        }

        if (! $createNewPatient && $checkIn->existing_patient_number !== null && $matchedPatient === null) {
            session()->flash('status', 'No patient record matches the number submitted. Verify the number or create a new patient record before registering this request.');

            return;
        }

        DB::transaction(function () use ($checkIn, $matchedPatient): void {
            $patient = $checkIn->patient;

            if ($patient === null && $matchedPatient !== null) {
                $patient = $matchedPatient;
                $checkIn->patient()->associate($patient);
            }

            if ($patient === null) {
                $patient = Patient::create([
                    'patient_number' => 'PAT-'.Str::upper(Str::random(8)),
                    'first_name' => $checkIn->first_name,
                    'middle_name' => $checkIn->middle_name,
                    'last_name' => $checkIn->last_name,
                    'date_of_birth' => $checkIn->date_of_birth,
                    'phone' => $checkIn->phone,
                    'email' => $checkIn->email,
                    'status' => 'active',
                ]);
                PatientCheckIn::linkPendingDuplicates($patient, $checkIn->id);
                $checkIn->patient()->associate($patient);
            } elseif (blank($patient->middle_name) && filled($checkIn->middle_name)) {
                $patient->update(['middle_name' => trim($checkIn->middle_name)]);
            }

            $queueDate = $checkIn->requested_at?->toDateString() ?? today()->toDateString();
            $lastQueueNumber = PatientCheckIn::query()
                ->whereDate('check_in_date', $queueDate)
                ->whereNotNull('queue_number')
                ->lockForUpdate()
                ->max('queue_number');
            $registeredAt = now();
            $registrationFeatures = app(WaitingTimePredictor::class)->registrationFeatures(
                $registeredAt,
                $queueDate,
            );

            $checkIn->forceFill([
                'status' => 'registered',
                'check_in_date' => $queueDate,
                'queue_number' => ((int) $lastQueueNumber) + 1,
                'patient_id' => $patient->id,
                'reviewed_by_user_id' => auth()->id(),
                'reviewed_at' => $registeredAt,
                'queue_registered_at' => $registeredAt,
                'called_at' => null,
                'completed_at' => null,
                ...$registrationFeatures,
            ])->save();

            $patientAttributes = array_filter([
                'address' => $checkIn->address,
                'gender' => $checkIn->gender,
                'height_cm' => $checkIn->height_cm,
                'weight_kg' => $checkIn->weight_kg,
                'blood_pressure' => $checkIn->blood_pressure,
                'temperature_c' => $checkIn->temperature_c,
                'pulse_rate' => $checkIn->pulse_rate,
                'respiratory_rate' => $checkIn->respiratory_rate,
                'oxygen_saturation' => $checkIn->oxygen_saturation,
            ], fn ($value) => $value !== null && $value !== '');

            if ($checkIn->height_cm !== null && $checkIn->weight_kg !== null) {
                $heightMeters = ((float) $checkIn->height_cm) / 100;
                $patientAttributes['bmi'] = round(((float) $checkIn->weight_kg) / ($heightMeters * $heightMeters), 2);
            }

            if ($patientAttributes !== []) {
                $patient->update($patientAttributes);
            }

            if ($checkIn->visit_type === 'online_appointment' && $checkIn->requested_at !== null) {
                Appointment::query()->updateOrCreate(
                    ['check_in_id' => $checkIn->id],
                    [
                        'patient_id' => $patient->id,
                        'appointment_code' => 'APT-'.Str::upper(Str::random(8)),
                        'scheduled_at' => $checkIn->requested_at,
                        'provider' => 'Clinic Staff',
                        'appointment_type' => 'General Medical',
                        'status' => 'scheduled',
                    ],
                );
            }
        });

        $queueNumber = $checkIn->fresh()->queue_number;
        $patientMatchMessage = $matchedPatient !== null
            ? " Linked to existing patient {$matchedPatient->patient_number}."
            : '';

        session()->flash('status', "Check-in verified and added to queue #{$queueNumber}.{$patientMatchMessage} Estimated wait times are guidance only.");
    }

    private function findMatchingPatient(PatientCheckIn $checkIn): ?Patient
    {
        if ($checkIn->patient !== null) {
            return $checkIn->patient;
        }

        $possibleMatch = $checkIn->possibleMatchPatient;
        if ($possibleMatch !== null) {
            return $possibleMatch;
        }

        if ($checkIn->date_of_birth !== null) {
            $possibleMatch = Patient::query()
                ->matchingIdentity(
                    $checkIn->first_name,
                    $checkIn->middle_name,
                    $checkIn->last_name,
                    $checkIn->date_of_birth->toDateString(),
                )
                ->orderBy('id')
                ->first();

            if ($possibleMatch !== null) {
                return $possibleMatch;
            }
        }

        if ($checkIn->existing_patient_number !== null) {
            return Patient::query()
                ->where('patient_number', $checkIn->existing_patient_number)
                ->first();
        }

        return null;
    }

    public function rejectCheckIn(int $checkInId): void
    {
        $checkIn = PatientCheckIn::query()
            ->where('status', 'pending')
            ->findOrFail($checkInId);

        $checkIn->forceFill([
            'status' => 'rejected',
            'reviewed_by_user_id' => auth()->id(),
            'reviewed_at' => now(),
        ])->save();

        session()->flash('status', 'Check-in request rejected.');
    }

    public function render(): View
    {
        $predictor = app(WaitingTimePredictor::class);
        $nextPatient = PatientCheckIn::query()
            ->where('status', 'registered')
            ->whereDate('check_in_date', today())
            ->orderBy('queue_number')
            ->first();

        $checkIns = $this->checkInsQuery()->paginate(15);
        $waitPredictions = $checkIns->getCollection()
            ->filter(fn (PatientCheckIn $checkIn): bool => $checkIn->status === 'registered')
            ->mapWithKeys(fn (PatientCheckIn $checkIn): array => [
                $checkIn->id => $predictor->estimateRemainingWait($checkIn),
            ]);

        return view('livewire.check-ins', [
            'checkIns' => $checkIns,
            'waitPredictions' => $waitPredictions,
            'pendingCount' => PatientCheckIn::query()->where('status', 'pending')->count(),
            'todayQueueCount' => PatientCheckIn::query()
                ->whereIn('status', ['registered', 'in_consultation'])
                ->whereDate('check_in_date', today())
                ->count(),
            'nextPatient' => $nextPatient,
        ]);
    }

    private function checkInsQuery(): Builder
    {
        return PatientCheckIn::query()
            ->with([
                'patient:id,patient_number,first_name,middle_name,last_name',
                'possibleMatchPatient:id,patient_number,first_name,middle_name,last_name',
                'requestedPatient:id,patient_number,first_name,middle_name,last_name',
                'reviewedBy:id,name',
            ])
            ->when($this->statusFilter === 'queue', fn ($query) => $query->whereIn('status', ['registered', 'in_consultation'])->whereDate('check_in_date', today()))
            ->when(in_array($this->statusFilter, ['pending', 'rejected'], true), fn ($query) => $query->where('status', $this->statusFilter))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderBy('queue_number')
            ->orderByDesc('created_at');
    }
}
