<?php

namespace App\Livewire;

use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\AppointmentDuplicateDetected;
use App\Services\AppointmentAvailability;
use App\Services\AppointmentDuplicateDetector;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Appointments extends Component
{
    use AuthorizesClinicStaff;
    use WithPagination;

    public string $viewMode = 'list';

    public string $selectedDate = '';

    #[Url(as: 'patient')]
    public ?int $patientFilter = null;

    public bool $showForm = false;

    public ?int $editingAppointmentId = null;

    public ?int $patientId = null;

    public string $scheduledAt = '';

    public string $provider = '';

    public string $appointmentType = '';

    public string $status = 'scheduled';

    public string $notes = '';

    public function mount(): void
    {
        $this->selectedDate = now()->toDateString();
    }

    public function rules(): array
    {
        return [
            'selectedDate' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function updatedSelectedDate(): void
    {
        $this->validateOnly('selectedDate');
        $this->resetPage();
    }

    public function updatedPatientFilter(): void
    {
        $this->resetPage();
    }

    public function previousDay(): void
    {
        $this->selectedDate = Carbon::parse($this->selectedDate)->subDay()->toDateString();
        $this->resetPage();
    }

    public function nextDay(): void
    {
        $this->selectedDate = Carbon::parse($this->selectedDate)->addDay()->toDateString();
        $this->resetPage();
    }

    public function today(): void
    {
        $this->selectedDate = now()->toDateString();
        $this->resetPage();
    }

    public function openForm(): void
    {
        $this->resetForm();
        $this->patientId = $this->patientFilter;
        $this->appointmentType = 'General Medical';
        $this->scheduledAt = Carbon::parse($this->selectedDate)
            ->setTime(9, 0)
            ->format('Y-m-d\TH:i');
        $this->showForm = true;
    }

    public function editAppointment(int $appointmentId): void
    {
        $appointment = Appointment::findOrFail($appointmentId);

        $this->editingAppointmentId = $appointment->id;
        $this->patientId = $appointment->patient_id;
        $this->scheduledAt = $appointment->scheduled_at->format('Y-m-d\TH:i');
        $this->provider = $appointment->provider;
        $this->appointmentType = $appointment->appointment_type;
        $this->status = $appointment->status;
        $this->notes = $appointment->notes ?? '';
        $this->showForm = true;
    }

    public function saveAppointment(): void
    {
        $existingAppointment = $this->editingAppointmentId === null
            ? null
            : Appointment::findOrFail($this->editingAppointmentId);
        $patientIdRules = ['required', 'integer', 'exists:patients,id'];

        if ($existingAppointment !== null) {
            $patientIdRules[] = Rule::in([$existingAppointment->patient_id]);
        }

        $validated = $this->validate([
            'patientId' => $patientIdRules,
            'scheduledAt' => ['required', 'date'],
            'provider' => ['required', 'string', 'max:150'],
            'appointmentType' => ['required', 'string', 'max:150'],
            'status' => ['required', Rule::in(['pending', 'scheduled', 'in_progress', 'completed', 'cancelled'])],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $availability = app(AppointmentAvailability::class);
        $scheduledAt = Carbon::parse($validated['scheduledAt']);

        if (in_array($validated['status'], ['pending', 'scheduled', 'in_progress'], true)
            && $scheduledAt->isFuture()
            && $availability->isPublicSchedule($scheduledAt)
            && ! $availability->isAvailable($scheduledAt, $existingAppointment?->id)) {
            $this->addError('scheduledAt', 'That date and time is full or unavailable. Choose another open slot.');

            return;
        }

        $duplicateMatch = in_array($validated['status'], ['pending', 'scheduled', 'in_progress'], true)
            ? app(AppointmentDuplicateDetector::class)->findFor(
                (int) $validated['patientId'],
                $scheduledAt,
                $validated['appointmentType'],
                $existingAppointment?->id,
            )
            : null;

        $attributes = [
            'patient_id' => $validated['patientId'],
            'scheduled_at' => $validated['scheduledAt'],
            'provider' => $validated['provider'],
            'appointment_type' => $validated['appointmentType'],
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?: null,
        ];

        if ($existingAppointment === null) {
            $appointment = Appointment::create([
                'appointment_code' => 'APT-'.Str::upper(Str::random(8)),
                ...$attributes,
            ]);

            session()->flash('status', "Appointment {$appointment->appointment_code} was created.");
        } else {
            $existingAppointment->update($attributes);
            $appointment = $existingAppointment;

            session()->flash('status', 'Appointment details were updated.');
        }

        if ($duplicateMatch !== null) {
            $staffRecipients = User::query()
                ->where('role', User::ROLE_CLINIC_STAFF)
                ->where('approval_status', User::APPROVAL_APPROVED)
                ->where('is_active', true)
                ->get();

            Notification::send($staffRecipients, new AppointmentDuplicateDetected(
                patientName: $appointment->patient->full_name,
                patientNumber: $appointment->patient->patient_number,
                scheduledAt: $appointment->scheduled_at->format('M j, Y g:i A'),
                newAppointmentCode: $appointment->appointment_code,
                existingAppointmentCode: $duplicateMatch['appointment']->appointment_code,
                matchScore: $duplicateMatch['match_score'],
                patientId: $appointment->patient_id,
            ));

            session()->flash(
                'status',
                "A possible duplicate was detected (match score: {$duplicateMatch['match_score']}/100); active clinic staff were notified.",
            );
        }

        $this->resetForm();
        $this->resetPage();
    }

    public function cancelAppointment(int $appointmentId): void
    {
        Appointment::findOrFail($appointmentId)->update(['status' => 'cancelled']);
    }

    public function cancelForm(): void
    {
        $this->resetForm();
    }

    public function render(): View
    {
        $appointmentsQuery = Appointment::query()
            ->withCount('medicalRecords')
            ->whereDate('scheduled_at', $this->selectedDate)
            ->when($this->patientFilter, fn ($query) => $query->where('patient_id', $this->patientFilter));

        $totalCount = (clone $appointmentsQuery)->count();
        $pendingCount = (clone $appointmentsQuery)
            ->whereIn('status', ['pending', 'in_progress'])
            ->count();
        $completedCount = (clone $appointmentsQuery)->where('status', 'completed')->count();

        return view('livewire.appointments', [
            'appointments' => (clone $appointmentsQuery)
                ->with('patient:id,patient_number,first_name,middle_name,last_name')
                ->orderBy('scheduled_at')
                ->paginate(15),
            'patients' => Patient::query()->orderBy('last_name')->orderBy('first_name')->get(),
            'totalCount' => $totalCount,
            'pendingCount' => $pendingCount,
            'completedCount' => $completedCount,
        ]);
    }

    private function resetForm(): void
    {
        $this->reset('editingAppointmentId', 'patientId', 'provider', 'appointmentType', 'notes');
        $this->status = 'scheduled';
        $this->scheduledAt = '';
        $this->showForm = false;
        $this->resetValidation();
    }
}
