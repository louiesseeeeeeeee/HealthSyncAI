<?php

namespace App\Livewire;

use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\SecurityEvent;
use App\Services\SecurityEventRecorder;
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

    public function boot(): void
    {
        $user = auth()->user();

        abort_unless($user?->hasWorkspaceAccess() && $user->isPhysician(), 403);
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
                ->lockForUpdate()
                ->findOrFail($validated['appointmentId']);

            if ($appointment->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'appointmentId' => 'A cancelled appointment cannot receive a consultation record.',
                ]);
            }

            MedicalRecord::query()->create([
                'patient_id' => $appointment->patient_id,
                'appointment_id' => $appointment->id,
                'record_number' => 'MR-'.Str::upper(Str::random(10)),
                'title' => 'Physician Consultation',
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
        return view('livewire.physician-consultations', [
            'appointments' => $this->assignedAppointments()
                ->with('patient:id,patient_number,first_name,middle_name,last_name')
                ->orderByDesc('scheduled_at')
                ->paginate(15),
            'selectedAppointment' => $this->appointmentId === null
                ? null
                : $this->assignedAppointments()
                    ->with('patient:id,patient_number,first_name,middle_name,last_name')
                    ->find($this->appointmentId),
        ]);
    }

    private function assignedAppointments(): Builder
    {
        return Appointment::query()
            ->where('physician_user_id', auth()->id())
            ->where('status', '!=', 'cancelled');
    }

    private function resetForm(): void
    {
        $this->reset('appointmentId', 'subjective', 'objective', 'assessment', 'plan');
        $this->resetValidation();
    }
}
