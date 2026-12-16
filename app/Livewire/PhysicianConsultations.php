<?php

namespace App\Livewire;

use App\Models\Appointment;
use App\Models\CheckIn;
use App\Models\MedicalRecord;
use App\Models\SecurityEvent;
use App\Services\SecurityEventRecorder;
use App\Support\ClinicTime;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class PhysicianConsultations extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $appointmentId = null;

    public string $subjective = '';

    public string $objective = '';

    public string $assessment = '';

    public string $plan = '';

    public bool $showAiSummary = true;

    public function boot(): void
    {
        $user = auth()->user();

        abort_unless($user?->hasWorkspaceAccess() && $user->isPhysician(), 403);
    }

    public function toggleAiSummary(): void
    {
        $this->showAiSummary = ! $this->showAiSummary;
    }

    public function startConsultation(int $appointmentId): void
    {
        $this->assignedAppointments()->findOrFail($appointmentId);
        $this->resetForm();
        $this->appointmentId = $appointmentId;
    }

    public function cancelConsultation(): void
    {
        $this->resetForm();
    }

    public function isPatientTimedIn(Appointment $appointment): bool
    {
        if (in_array($appointment->status, ['in_progress', 'completed'], true)) {
            return true;
        }

        if ($appointment->checkIn && $appointment->checkIn->time_in_at !== null && $appointment->checkIn->time_out_at === null) {
            return true;
        }

        return CheckIn::query()
            ->where(function (Builder $query) use ($appointment): void {
                $query->where('appointment_id', $appointment->id)
                    ->orWhere(function (Builder $sub) use ($appointment): void {
                        $sub->where('patient_id', $appointment->patient_id)
                            ->whereDate('check_in_date', ClinicTime::today()->toDateString());
                    });
            })
            ->whereNotNull('time_in_at')
            ->whereNull('time_out_at')
            ->exists();
    }

    public function saveConsultation(SecurityEventRecorder $events): void
    {
        $validated = $this->validate([
            'appointmentId' => ['required', 'integer'],
            'subjective' => ['required', 'string', 'max:10000'],
            'objective' => ['required', 'string', 'max:10000'],
            'assessment' => ['required', 'string', 'max:10000'],
            'plan' => ['required', 'string', 'max:10000'],
        ]);
        $physician = auth()->user();

        DB::transaction(function () use ($validated, $physician, $events): void {
            $appointment = $this->assignedAppointments()
                ->with('checkIn')
                ->lockForUpdate()
                ->findOrFail($validated['appointmentId']);

            if ($appointment->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'appointmentId' => 'A cancelled appointment cannot receive a consultation record.',
                ]);
            }

            if (! $this->isPatientTimedIn($appointment)) {
                throw ValidationException::withMessages([
                    'appointmentId' => 'Cannot finish consultation: this student/patient has not timed in yet.',
                ]);
            }

            MedicalRecord::query()->create([
                'patient_id' => $appointment->patient_id,
                'appointment_id' => $appointment->id,
                'record_number' => 'MR-'.Str::upper(Str::random(10)),
                'title' => $physician->role === \App\Models\User::ROLE_DENTIST ? 'Dental Consultation' : 'Physician Consultation',
                'provider' => $physician->name,
                'recorded_at' => now(),
                'subjective' => $validated['subjective'],
                'objective' => $validated['objective'],
                'assessment' => $validated['assessment'],
                'plan' => $validated['plan'],
            ]);

            $appointment->update(['status' => 'completed']);
            $events->record(
                SecurityEvent::PHYSICIAN_CONSULTATION_RECORDED,
                actor: $physician,
                subject: (string) $appointment->patient_id,
                metadata: ['source' => 'physician_workspace'],
            );
        });

        $this->resetForm();
        session()->flash('status', 'Consultation recorded and appointment marked complete.');
    }

    public function render(): View
    {
        $today = ClinicTime::today();
        $weekStart = $today->copy()->startOfWeek()->startOfDay();
        $weekEnd = $today->copy()->endOfWeek()->endOfDay();

        $weeklyQuery = Appointment::query()
            ->where('physician_user_id', auth()->id())
            ->where('status', '!=', 'cancelled')
            ->whereBetween('scheduled_at', [$weekStart, $weekEnd]);

        $weeklyAssignedCount = (clone $weeklyQuery)->count();
        $weeklyCateredCount = (clone $weeklyQuery)->where('status', 'completed')->count();
        $weeklyRemainingCount = max(0, $weeklyAssignedCount - $weeklyCateredCount);

        $topVisitTypes = (clone $weeklyQuery)
            ->selectRaw('appointment_type, COUNT(*) as total')
            ->groupBy('appointment_type')
            ->orderByDesc('total')
            ->limit(3)
            ->pluck('total', 'appointment_type')
            ->all();

        $activeAppointments = $this->assignedAppointments()
            ->with(['patient:id,patient_number,first_name,middle_name,last_name', 'checkIn'])
            ->orderByDesc('scheduled_at')
            ->paginate(15);

        $timedInReadyCount = $activeAppointments->getCollection()
            ->filter(fn (Appointment $appt) => $this->isPatientTimedIn($appt))
            ->count();

        $selectedAppointment = $this->appointmentId === null
            ? null
            : $this->assignedAppointments()
                ->with(['patient:id,patient_number,first_name,middle_name,last_name', 'checkIn'])
                ->find($this->appointmentId);

        $aiSummary = $this->buildWeeklyAiSummary(
            weeklyAssigned: $weeklyAssignedCount,
            weeklyCatered: $weeklyCateredCount,
            weeklyRemaining: $weeklyRemainingCount,
            timedInReady: $timedInReadyCount,
            topVisitTypes: $topVisitTypes,
            weekRangeLabel: $weekStart->format('M d').' – '.$weekEnd->format('M d, Y')
        );

        return view('livewire.physician-consultations', [
            'appointments' => $activeAppointments,
            'selectedAppointment' => $selectedAppointment,
            'selectedAppointmentTimedIn' => $selectedAppointment ? $this->isPatientTimedIn($selectedAppointment) : false,
            'weeklyAssignedCount' => $weeklyAssignedCount,
            'weeklyCateredCount' => $weeklyCateredCount,
            'weeklyRemainingCount' => $weeklyRemainingCount,
            'weekRangeLabel' => $weekStart->format('M d').' – '.$weekEnd->format('M d, Y'),
            'aiSummary' => $aiSummary,
        ]);
    }

    private function buildWeeklyAiSummary(
        int $weeklyAssigned,
        int $weeklyCatered,
        int $weeklyRemaining,
        int $timedInReady,
        array $topVisitTypes,
        string $weekRangeLabel
    ): array {
        $completionRate = $weeklyAssigned > 0 ? (int) round(($weeklyCatered / $weeklyAssigned) * 100) : 0;

        if ($weeklyAssigned === 0) {
            $headline = 'No student consultations assigned yet for this week ('.$weekRangeLabel.').';
            $recommendation = 'Your clinical queue is currently clear. Newly assigned appointments from Clinic Staff or Admin will automatically appear here.';
        } else {
            $typesSummary = collect($topVisitTypes)
                ->map(fn ($count, $type) => "{$type} ({$count})")
                ->implode(', ');

            $headline = "For {$weekRangeLabel}, you have {$weeklyAssigned} assigned ".Str::plural('student', $weeklyAssigned)
                ." ({$weeklyCatered} catered/completed, {$weeklyRemaining} remaining · {$completionRate}% completion rate)."
                .($typesSummary !== '' ? " Primary case mix: {$typesSummary}." : '');

            if ($timedInReady > 0) {
                $recommendation = "{$timedInReady} ".Str::plural('student is', $timedInReady)." already timed in and ready for immediate SOAP documentation.";
            } elseif ($weeklyRemaining > 0) {
                $recommendation = "All {$weeklyRemaining} remaining ".Str::plural('student is', $weeklyRemaining)." still awaiting front-desk Time-In before consultation completion.";
            } else {
                $recommendation = 'All assigned student consultations for this week have been catered and documented.';
            }
        }

        return [
            'headline' => $headline,
            'recommendation' => $recommendation,
            'completion_rate' => $completionRate,
        ];
    }

    private function assignedAppointments(): Builder
    {
        return Appointment::query()
            ->where('physician_user_id', auth()->id())
            ->whereNotIn('status', ['cancelled', 'completed']);
    }

    private function resetForm(): void
    {
        $this->reset('appointmentId', 'subjective', 'objective', 'assessment', 'plan');
        $this->resetValidation();
    }
}
