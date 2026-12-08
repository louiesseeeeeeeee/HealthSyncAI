<?php

namespace App\Livewire;

use App\Exceptions\ResendDeliveryException;
use App\Models\Appointment;
use App\Models\User;
use App\Notifications\AppointmentRescheduledNotification;
use App\Notifications\PatientAppointmentConfirmedNotification;
use App\Services\AppointmentAvailability;
use App\Services\AppointmentRescheduler;
use App\Services\PatientAppointmentAccess;
use App\Support\ClinicTime;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class PatientAppointmentRescheduler extends Component
{
    #[Locked]
    public int $appointmentId;

    #[Locked]
    public ?int $checkInId = null;

    #[Locked]
    public string $snapshotToken;

    public string $selectedDate = '';

    public string $selectedTime = '';

    public bool $showForm = false;

    public function mount(int $appointmentId, ?int $checkInId = null): void
    {
        $this->appointmentId = $appointmentId;
        $this->checkInId = $checkInId;
        $this->snapshotToken = Str::uuid()->toString();
        $this->selectedDate = ClinicTime::today()->toDateString();
    }

    public function updatedSelectedDate(): void
    {
        $this->selectedTime = '';
        $this->resetValidation('selectedDate', 'selectedTime', 'rescheduleTime');
        $this->validateOnly('selectedDate', [
            'selectedDate' => $this->dateRules(),
        ]);
    }

    public function openReschedule(PatientAppointmentAccess $access): void
    {
        $this->authorizePatientAccess($access);
        abort_unless($this->appointment()->status === 'scheduled', 422);

        $this->selectedDate = ClinicTime::today()->toDateString();
        $this->selectedTime = '';
        $this->showForm = true;
        $this->resetValidation();
    }

    public function closeReschedule(): void
    {
        $this->showForm = false;
        $this->selectedTime = '';
        $this->resetValidation();
    }

    public function reschedule(
        AppointmentRescheduler $rescheduler,
        AppointmentAvailability $availability,
        PatientAppointmentAccess $access,
    ): void {
        $this->authorizePatientAccess($access);
        $this->validate(['selectedDate' => $this->dateRules()]);
        $appointment = $this->appointment();
        $availableTimes = $availability->availableSlots(
            $this->selectedDate,
            $this->appointmentId,
            clinicProviderId: $appointment->clinic_provider_id,
        );
        $validated = $this->validate([
            'selectedTime' => [
                'required',
                'date_format:H:i',
                Rule::in(collect($availableTimes)
                    ->pluck('time')
                    ->all()),
            ],
        ]);

        $expectedScheduledAt = session()->get($this->appointmentSnapshotKey());

        abort_unless(is_string($expectedScheduledAt), 403);

        $previousScheduledAt = $appointment->scheduled_at;
        $newScheduledAt = ClinicTime::parseAppointment($this->selectedDate.' '.$validated['selectedTime']);
        $rescheduledAppointment = $rescheduler->reschedule(
            appointment: $appointment,
            expectedScheduledAt: $expectedScheduledAt,
            newScheduledAt: $newScheduledAt,
            initiatedBy: 'patient',
        );

        if ($rescheduledAppointment === null) {
            $this->addError('rescheduleTime', 'That appointment slot is no longer available. Your current appointment is unchanged.');

            return;
        }

        $previousTime = ClinicTime::formatAppointment($previousScheduledAt, 'l, F j · g:i A');
        $newTime = ClinicTime::formatAppointment($rescheduledAppointment->scheduled_at, 'l, F j · g:i A');
        $statusUrl = $rescheduledAppointment->checkIn !== null
            ? URL::temporarySignedRoute(
                'patient-visits.status',
                now()->addDays(30),
                ['checkIn' => $rescheduledAppointment->checkIn],
            )
            : URL::temporarySignedRoute(
                'patient-appointments.manage',
                now()->addDays(30),
                ['appointment' => $rescheduledAppointment],
            );

        $emailDeliveryFailed = false;
        $recipient = $rescheduledAppointment->patient->email ?: $rescheduledAppointment->checkIn?->email;
        if (filled($recipient)) {
            try {
                Notification::route('mail', $recipient)->notify(
                    new PatientAppointmentConfirmedNotification(
                        patientName: $rescheduledAppointment->patient->full_name,
                        scheduledAt: $newTime,
                        appointmentDate: ClinicTime::formatAppointment($rescheduledAppointment->scheduled_at, 'l, F j, Y'),
                        appointmentTime: ClinicTime::formatAppointment($rescheduledAppointment->scheduled_at, 'g:i A'),
                        statusUrl: $statusUrl,
                        idempotencyKey: "appointment-schedule-confirmed-{$rescheduledAppointment->id}-{$rescheduledAppointment->scheduled_at->timestamp}",
                    ),
                );
            } catch (ResendDeliveryException) {
                $emailDeliveryFailed = true;
            }
        }

        $staffRecipients = User::query()
            ->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_ADMIN])
            ->where('approval_status', User::APPROVAL_APPROVED)
            ->where('is_active', true)
            ->get();

        Notification::send($staffRecipients, new AppointmentRescheduledNotification(
            appointmentId: $rescheduledAppointment->id,
            patientId: $rescheduledAppointment->patient_id,
            patientName: $rescheduledAppointment->patient->full_name,
            previousScheduledAt: $previousTime,
            newScheduledAt: $newTime,
            initiatedBy: 'patient',
        ));

        session()->put(
            $this->appointmentSnapshotKey(),
            $rescheduledAppointment->scheduled_at->format('Y-m-d H:i:s'),
        );
        $this->selectedDate = $rescheduledAppointment->scheduled_at->toDateString();
        $this->selectedTime = $rescheduledAppointment->scheduled_at->format('H:i');
        $this->showForm = false;
        $this->resetValidation();
        session()->flash(
            'status',
            $emailDeliveryFailed
                ? 'Your appointment was rescheduled and confirmed, but the confirmation email could not be sent. Please contact the clinic if you need a copy.'
                : 'Your appointment was rescheduled and the new time is confirmed.',
        );
    }

    public function render(): View
    {
        $access = app(PatientAppointmentAccess::class);
        $verified = $access->isVerified($this->accessSubjectType(), $this->accessSubjectId());
        $appointment = $verified ? $this->appointment() : null;
        $availableSlots = [];

        if ($appointment !== null && ! session()->has($this->appointmentSnapshotKey())) {
            session()->put(
                $this->appointmentSnapshotKey(),
                $appointment->scheduled_at->format('Y-m-d H:i:s'),
            );
        }

        if ($appointment !== null && $this->showForm && $appointment->status === 'scheduled' && $this->selectedDateIsValid()) {
            $availableSlots = app(AppointmentAvailability::class)
                ->availableSlots(
                    $this->selectedDate,
                    $this->appointmentId,
                    clinicProviderId: $appointment->clinic_provider_id,
                );
        }

        return view('livewire.patient-appointment-rescheduler', [
            'verified' => $verified,
            'appointment' => $appointment,
            'availableSlots' => $availableSlots,
            'minimumDate' => ClinicTime::today()->toDateString(),
            'maximumDate' => ClinicTime::today()->addDays(90)->toDateString(),
            'hourlyCapacity' => app(AppointmentAvailability::class)->hourlyCapacity(),
        ]);
    }

    private function appointment(): Appointment
    {
        return Appointment::query()
            ->with(['patient', 'checkIn'])
            ->when($this->checkInId !== null, fn ($query) => $query->where('check_in_id', $this->checkInId))
            ->findOrFail($this->appointmentId);
    }

    /**
     * @return list<string>
     */
    private function dateRules(): array
    {
        return [
            'required',
            'date_format:Y-m-d',
            'after_or_equal:'.ClinicTime::today()->toDateString(),
            'before_or_equal:'.ClinicTime::today()->addDays(90)->toDateString(),
        ];
    }

    private function selectedDateIsValid(): bool
    {
        return validator(
            ['selectedDate' => $this->selectedDate],
            ['selectedDate' => $this->dateRules()],
        )->passes();
    }

    private function authorizePatientAccess(PatientAppointmentAccess $access): void
    {
        abort_unless($access->isVerified($this->accessSubjectType(), $this->accessSubjectId()), 403);
    }

    private function accessSubjectType(): string
    {
        return $this->checkInId === null ? 'appointment' : 'check_in';
    }

    private function accessSubjectId(): int
    {
        return $this->checkInId ?? $this->appointmentId;
    }

    private function appointmentSnapshotKey(): string
    {
        return 'patient-appointment.snapshot.'.$this->appointmentId.'.'.$this->snapshotToken;
    }
}
