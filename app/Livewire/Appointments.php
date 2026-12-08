<?php

namespace App\Livewire;

use App\Exceptions\ResendDeliveryException;
use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\Appointment;
use App\Models\AppointmentCancellationHistory;
use App\Models\AppointmentRescheduleHistory;
use App\Models\CheckIn;
use App\Models\ClinicProvider;
use App\Models\Patient;
use App\Models\ProviderDutyConflict;
use App\Models\ProviderDutyStatusEvent;
use App\Models\ProviderSchedule;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Notifications\AppointmentDuplicateDetected;
use App\Notifications\PatientAppointmentConfirmedNotification;
use App\Services\AppointmentAvailability;
use App\Services\AppointmentDuplicateDetector;
use App\Services\ClinicProviderAccountLinker;
use App\Services\ProviderDutyStatusService;
use App\Services\SecurityEventRecorder;
use App\Support\ClinicTime;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL as UrlFacade;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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

    public ?int $clinicProviderId = null;

    public ?int $availabilityProviderFilterId = null;

    public ?int $scheduleProviderId = null;

    public ?int $scheduleProviderUserId = null;

    public ?int $editingProviderScheduleId = null;

    public bool $showProviderSchedule = false;

    public string $scheduleDate = '';

    public string $scheduleStartTime = '08:00';

    public string $scheduleEndTime = '17:00';

    public string $scheduleAvailabilityStatus = 'available';

    public string $scheduleReason = '';

    public ?int $dutyOverrideProviderId = null;

    public string $dutyOverrideStatus = ClinicProvider::DUTY_UNAVAILABLE;

    public string $dutyOverrideReason = '';

    public ?int $physicianUserId = null;

    public string $scheduledAt = '';

    public string $provider = '';

    public string $appointmentType = '';

    public string $status = 'scheduled';

    public string $notes = '';

    public ?int $cancellingAppointmentId = null;

    public string $cancellationReason = '';

    public function mount(): void
    {
        $this->selectedDate = ClinicTime::today()->toDateString();
        $this->scheduleDate = $this->selectedDate;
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
        if (! $this->showProviderSchedule || $this->editingProviderScheduleId === null) {
            $this->scheduleDate = $this->selectedDate;
        }
        $this->resetPage();
    }

    public function activateSchedule(ClinicProviderAccountLinker $providerLinker): void
    {
        $validated = $this->validate([
            'scheduleProviderUserId' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query
                    ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
                    ->where('approval_status', User::APPROVAL_APPROVED)
                    ->where('is_active', true)),
            ],
            'availabilityProviderFilterId' => [
                'nullable',
                'integer',
                Rule::exists('clinic_providers', 'id')->where('is_active', true),
            ],
        ]);
        if (blank($validated['scheduleProviderUserId']) && blank($validated['availabilityProviderFilterId'])) {
            $this->addError('scheduleProviderUserId', 'Select a physician, dentist, or active provider before configuring availability.');

            return;
        }

        $clinicProvider = filled($validated['scheduleProviderUserId'])
            ? $providerLinker->forUser(
                User::query()->findOrFail($validated['scheduleProviderUserId']),
                auth()->user(),
            )
            : ClinicProvider::query()->findOrFail($validated['availabilityProviderFilterId']);

        if (! $clinicProvider->is_active) {
            $this->addError('scheduleProviderUserId', 'This provider is inactive and cannot receive appointments.');

            return;
        }

        $this->scheduleProviderId = $clinicProvider->id;
        $this->scheduleProviderUserId = $clinicProvider->user_id;
        $this->availabilityProviderFilterId = $clinicProvider->id;
        $this->scheduleDate = $this->selectedDate;
        $this->editingProviderScheduleId = null;
        $this->scheduleStartTime = '08:00';
        $this->scheduleEndTime = '17:00';
        $this->scheduleAvailabilityStatus = 'available';
        $this->scheduleReason = '';
        $this->showProviderSchedule = true;
        $this->resetValidation();
    }

    public function editProviderSchedule(int $scheduleId): void
    {
        $schedule = ProviderSchedule::query()
            ->where('clinic_provider_id', $this->scheduleProviderId)
            ->findOrFail($scheduleId);
        $this->editingProviderScheduleId = $schedule->id;
        $this->scheduleDate = $schedule->scheduled_date->toDateString();
        $this->scheduleStartTime = substr($schedule->start_time, 0, 5);
        $this->scheduleEndTime = substr($schedule->end_time, 0, 5);
        $this->scheduleAvailabilityStatus = $schedule->availability_status;
        $this->scheduleReason = $schedule->reason ?? '';
    }

    public function cancelProviderScheduleEdit(): void
    {
        $this->editingProviderScheduleId = null;
        $this->scheduleDate = $this->selectedDate;
        $this->scheduleStartTime = '08:00';
        $this->scheduleEndTime = '17:00';
        $this->scheduleAvailabilityStatus = 'available';
        $this->scheduleReason = '';
        $this->resetValidation();
    }

    public function closeProviderSchedule(): void
    {
        $this->showProviderSchedule = false;
        $this->scheduleProviderId = null;
        $this->scheduleProviderUserId = null;
        $this->cancelProviderScheduleEdit();
    }

    public function saveProviderSchedule(SecurityEventRecorder $events): void
    {
        $existingSchedule = $this->editingProviderScheduleId === null
            ? null
            : ProviderSchedule::query()
                ->where('clinic_provider_id', $this->scheduleProviderId)
                ->findOrFail($this->editingProviderScheduleId);

        $validated = $this->validate([
            'scheduleProviderUserId' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query
                    ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
                    ->where('approval_status', User::APPROVAL_APPROVED)
                    ->where('is_active', true)),
            ],
            'scheduleProviderId' => [
                'required',
                'integer',
                Rule::exists('clinic_providers', 'id')->where('is_active', true),
            ],
            'scheduleDate' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.ClinicTime::today()->toDateString(),
                'before_or_equal:'.ClinicTime::today()->addDays(90)->toDateString(),
                Rule::in($existingSchedule === null
                    ? [$this->scheduleDate]
                    : [$existingSchedule->scheduled_date->toDateString()]),
            ],
            'scheduleStartTime' => ['required', 'date_format:H:i'],
            'scheduleEndTime' => ['required', 'date_format:H:i'],
            'scheduleAvailabilityStatus' => ['required', Rule::in(['available', 'unavailable'])],
            'scheduleReason' => [
                Rule::requiredIf($this->scheduleAvailabilityStatus === 'unavailable'),
                'nullable',
                'string',
                'max:1000',
            ],
        ]);

        if (ClinicTime::parseAppointment($validated['scheduleDate'])->isWeekend()) {
            $this->addError('scheduleDate', 'Provider schedules are limited to weekdays.');

            return;
        }

        if ($validated['scheduleStartTime'] < '08:00'
            || $validated['scheduleEndTime'] > '17:00'
            || $validated['scheduleStartTime'] >= $validated['scheduleEndTime']) {
            $this->addError('scheduleEndTime', 'Availability must be a positive time range between 8:00 AM and 5:00 PM.');

            return;
        }

        $startAt = $validated['scheduleStartTime'].':00';
        $endAt = $validated['scheduleEndTime'].':00';
        $overlapExists = ProviderSchedule::query()
            ->where('clinic_provider_id', $validated['scheduleProviderId'])
            ->whereDate('scheduled_date', $validated['scheduleDate'])
            ->where('start_time', '<', $endAt)
            ->where('end_time', '>', $startAt)
            ->when(
                $this->editingProviderScheduleId !== null,
                fn ($query) => $query->where('id', '!=', $this->editingProviderScheduleId),
            )
            ->exists();

        if ($overlapExists) {
            $this->addError('scheduleStartTime', 'This time range overlaps another provider schedule for the selected date.');

            return;
        }

        if ($existingSchedule !== null
            && ($existingSchedule->start_time !== $startAt
                || $existingSchedule->end_time !== $endAt
                || $existingSchedule->availability_status !== $validated['scheduleAvailabilityStatus'])) {
            if ($this->hasProviderBookings($validated['scheduleProviderId'], $validated['scheduleDate'])) {
                $this->addError('scheduleAvailabilityStatus', 'This provider has bookings or pending requests on this date. Keep the existing availability until those requests are resolved.');

                return;
            }
        }

        DB::transaction(function () use ($validated, $existingSchedule, $startAt, $endAt, $events): void {
            $providerUser = null;
            if (filled($validated['scheduleProviderUserId'] ?? null)) {
                $providerUser = User::query()
                    ->whereKey($validated['scheduleProviderUserId'])
                    ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
                    ->where('approval_status', User::APPROVAL_APPROVED)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if ($providerUser === null) {
                    throw ValidationException::withMessages([
                        'scheduleProviderUserId' => 'This provider is inactive and cannot receive appointments.',
                    ]);
                }
            }

            $provider = ClinicProvider::query()
                ->when(
                    $providerUser !== null,
                    fn ($query) => $query->where('user_id', $providerUser->id),
                    fn ($query) => $query->whereNull('user_id'),
                )
                ->where('is_active', true)
                ->lockForUpdate()
                ->find($validated['scheduleProviderId']);

            if ($provider === null) {
                throw ValidationException::withMessages([
                    'scheduleProviderUserId' => 'Select the same active provider whose schedule is being edited.',
                ]);
            }
            $overlapExists = ProviderSchedule::query()
                ->where('clinic_provider_id', $provider->id)
                ->whereDate('scheduled_date', $validated['scheduleDate'])
                ->where('start_time', '<', $endAt)
                ->where('end_time', '>', $startAt)
                ->when(
                    $this->editingProviderScheduleId !== null,
                    fn ($query) => $query->where('id', '!=', $this->editingProviderScheduleId),
                )
                ->exists();

            if ($overlapExists) {
                throw ValidationException::withMessages([
                    'scheduleStartTime' => 'This time range overlaps another provider schedule for the selected date.',
                ]);
            }

            if ($existingSchedule !== null
                && ($existingSchedule->start_time !== $startAt
                    || $existingSchedule->end_time !== $endAt
                    || $existingSchedule->availability_status !== $validated['scheduleAvailabilityStatus'])
                && $this->hasProviderBookings($provider->id, $validated['scheduleDate'])) {
                throw ValidationException::withMessages([
                    'scheduleAvailabilityStatus' => 'This provider has bookings or pending requests on this date. Keep the existing availability until those requests are resolved.',
                ]);
            }

            $schedule = $existingSchedule === null
                ? new ProviderSchedule
                : ProviderSchedule::query()->lockForUpdate()->findOrFail($existingSchedule->id);
            $schedule->fill([
                'clinic_provider_id' => $provider->id,
                'scheduled_date' => $validated['scheduleDate'],
                'start_time' => $startAt,
                'end_time' => $endAt,
                'availability_status' => $validated['scheduleAvailabilityStatus'],
                'reason' => filled($validated['scheduleReason']) ? trim($validated['scheduleReason']) : null,
            ]);
            $actorField = $existingSchedule === null ? 'created_by_user_id' : 'updated_by_user_id';
            $schedule->forceFill([$actorField => auth()->id()])->save();
            $events->record(
                SecurityEvent::PROVIDER_SCHEDULE_UPDATED,
                actor: auth()->user(),
                subject: (string) $schedule->id,
                metadata: [
                    'provider_id' => $provider->id,
                    'scheduled_date' => $validated['scheduleDate'],
                    'availability_status' => $validated['scheduleAvailabilityStatus'],
                ],
            );
        }, 5);

        $this->editingProviderScheduleId = null;
        $this->scheduleStartTime = '08:00';
        $this->scheduleEndTime = '17:00';
        $this->scheduleAvailabilityStatus = 'available';
        $this->scheduleReason = '';
        $this->resetValidation();
        session()->flash('status', 'Provider availability saved. Public appointment requests now use this active schedule.');
    }

    public function updatedPatientFilter(): void
    {
        $this->resetPage();
    }

    public function updatedAvailabilityProviderFilterId(): void
    {
        $this->showProviderSchedule = false;
        $this->scheduleProviderId = null;
        $this->editingProviderScheduleId = null;
        $this->scheduleDate = $this->selectedDate;
        $this->resetValidation();
    }

    public function previousDay(): void
    {
        $this->selectedDate = ClinicTime::parseAppointment($this->selectedDate)->subDay()->toDateString();
        $this->resetPage();
    }

    public function nextDay(): void
    {
        $this->selectedDate = ClinicTime::parseAppointment($this->selectedDate)->addDay()->toDateString();
        $this->resetPage();
    }

    public function today(): void
    {
        $this->selectedDate = ClinicTime::today()->toDateString();
        $this->resetPage();
    }

    public function openForm(): void
    {
        $this->resetForm();
        $this->patientId = $this->patientFilter;
        $this->clinicProviderId = $this->availabilityProviderFilterId;
        $this->appointmentType = 'General Medical';
        $this->scheduledAt = ClinicTime::parseAppointment($this->selectedDate)
            ->setTime(9, 0)
            ->format('Y-m-d\TH:i');
        $this->showForm = true;
    }

    public function scheduleWalkInAt(string $scheduledAt): void
    {
        $validated = validator(
            ['scheduledAt' => $scheduledAt],
            ['scheduledAt' => ['required', 'date']],
        )->validate();
        $scheduledAt = ClinicTime::parseAppointment($validated['scheduledAt']);

        $availability = app(AppointmentAvailability::class);
        $clinicProvider = $availability->providerForSlot($scheduledAt, $this->availabilityProviderFilterId);

        if ($clinicProvider === null || ! $availability->isAvailable(
            $scheduledAt,
            clinicProviderId: $clinicProvider->id,
        )) {
            $this->addError('scheduledAt', 'That date and time is no longer available. Choose an open slot.');

            return;
        }

        $this->resetForm();
        $this->patientId = $this->patientFilter;
        $this->clinicProviderId = $clinicProvider->id;
        $this->physicianUserId = $clinicProvider->user_id;
        $this->provider = $clinicProvider->name;
        $this->appointmentType = 'Walk-in Consultation';
        $this->scheduledAt = $scheduledAt->format('Y-m-d\TH:i');
        $this->showForm = true;
    }

    public function editAppointment(int $appointmentId): void
    {
        $appointment = Appointment::findOrFail($appointmentId);

        $this->editingAppointmentId = $appointment->id;
        $this->patientId = $appointment->patient_id;
        $this->clinicProviderId = $appointment->clinic_provider_id;
        $this->physicianUserId = $appointment->physician_user_id;
        $this->scheduledAt = $appointment->scheduled_at->format('Y-m-d\TH:i');
        $this->provider = $appointment->provider;
        $this->appointmentType = $appointment->appointment_type;
        $this->status = $appointment->status;
        $this->notes = $appointment->notes ?? '';
        $this->showForm = true;
    }

    public function saveAppointment(
        SecurityEventRecorder $events,
        ClinicProviderAccountLinker $providerLinker,
    ): void {
        $existingAppointment = $this->editingAppointmentId === null
            ? null
            : Appointment::findOrFail($this->editingAppointmentId);
        $previousScheduledAt = $existingAppointment?->scheduled_at?->format('Y-m-d H:i');
        $previousStatus = $existingAppointment?->status;
        $patientIdRules = ['required', 'integer', 'exists:patients,id'];

        if ($existingAppointment !== null) {
            $patientIdRules[] = Rule::in([$existingAppointment->patient_id]);
        }

        $validated = $this->validate([
            'patientId' => $patientIdRules,
            'clinicProviderId' => [
                'nullable',
                'integer',
                Rule::exists('clinic_providers', 'id')->where('is_active', true),
            ],
            'physicianUserId' => [
                'nullable',
                Rule::exists('users', 'id')
                    ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
                    ->where('approval_status', User::APPROVAL_APPROVED)
                    ->where('is_active', true),
            ],
            'scheduledAt' => ['required', 'date'],
            'provider' => ['required', 'string', 'max:150'],
            'appointmentType' => ['required', 'string', 'max:150'],
            'status' => ['required', Rule::in(['pending', 'scheduled', 'in_progress', 'completed', 'cancelled'])],
            'notes' => ['nullable', 'string', 'max:5000'],
            'cancellationReason' => ['nullable', 'string', 'max:1000'],
        ]);

        $availability = app(AppointmentAvailability::class);
        $scheduledAt = ClinicTime::parseAppointment($validated['scheduledAt']);
        $physicianUserId = filled($validated['physicianUserId'])
            ? (int) $validated['physicianUserId']
            : null;
        $clinicProviderId = filled($validated['clinicProviderId'])
            ? (int) $validated['clinicProviderId']
            : null;

        if ($physicianUserId !== null) {
            $physicianUser = User::query()->findOrFail($physicianUserId);
            $linkedProvider = $providerLinker->forUser($physicianUser, auth()->user());

            if (! $linkedProvider->is_active) {
                $this->addError('physicianUserId', 'This provider is inactive and cannot receive appointments.');

                return;
            }

            if ($clinicProviderId !== null && $clinicProviderId !== $linkedProvider->id) {
                $this->addError('clinicProviderId', 'The selected clinic provider must match the assigned physician or dentist.');

                return;
            }

            $clinicProviderId = $linkedProvider->id;
        }

        $scheduledAtChanged = $existingAppointment === null
            || $previousScheduledAt !== $scheduledAt->format('Y-m-d H:i');
        $physicianChanged = $existingAppointment !== null
            && ($existingAppointment->physician_user_id === null ? null : (int) $existingAppointment->physician_user_id)
                !== $physicianUserId;
        $clinicProviderChanged = $existingAppointment !== null
            && ($existingAppointment->clinic_provider_id === null ? null : (int) $existingAppointment->clinic_provider_id)
                !== $clinicProviderId;
        $requiresSlotReservation = in_array($validated['status'], ['pending', 'scheduled', 'in_progress'], true)
            && ($existingAppointment === null
                || ! in_array($previousStatus, ['pending', 'scheduled', 'in_progress'], true)
                || $scheduledAtChanged
                || $physicianChanged
                || $clinicProviderChanged);

        if ($requiresSlotReservation
            && ! $availability->isAvailable(
                $scheduledAt,
                $existingAppointment?->id,
                clinicProviderId: $clinicProviderId,
            )) {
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
            'clinic_provider_id' => $clinicProviderId,
            'physician_user_id' => $validated['physicianUserId'] ?: null,
            'scheduled_at' => ClinicTime::formatAppointment($scheduledAt, 'Y-m-d H:i:s'),
            'provider' => $validated['provider'],
            'appointment_type' => $validated['appointmentType'],
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?: null,
        ];
        $shouldNotifyPatient = $validated['status'] === 'scheduled'
            && ($existingAppointment === null
                || $previousStatus !== 'scheduled'
                || $previousScheduledAt !== $scheduledAt->format('Y-m-d H:i'));
        $shouldResetReminder = $existingAppointment !== null
            && ($previousStatus !== $validated['status']
                || $previousScheduledAt !== $scheduledAt->format('Y-m-d H:i'));

        $saveAppointment = function () use (
            $attributes,
            $existingAppointment,
            $shouldResetReminder,
            $previousScheduledAt,
            $previousStatus,
            $scheduledAt,
            $validated,
            $events,
        ): Appointment {
            if ($existingAppointment === null) {
                $appointment = Appointment::create([
                    'appointment_code' => 'APT-'.Str::upper(Str::random(8)),
                    ...$attributes,
                ]);
                $events->record(
                    SecurityEvent::APPOINTMENT_CREATED,
                    actor: auth()->user(),
                    subject: (string) $appointment->patient_id,
                    metadata: ['source' => 'appointments'],
                );

                return $appointment;
            }

            $linkedCheckIn = $existingAppointment->check_in_id === null
                ? null
                : CheckIn::query()->lockForUpdate()->find($existingAppointment->check_in_id);
            $appointment = Appointment::query()
                ->lockForUpdate()
                ->findOrFail($existingAppointment->id);

            if ($appointment->scheduled_at->format('Y-m-d H:i') !== $previousScheduledAt
                || $appointment->status !== $previousStatus) {
                throw ValidationException::withMessages([
                    'scheduledAt' => 'This appointment changed while you were editing it. Reload and try again.',
                ]);
            }

            if ($appointment->status === 'scheduled'
                && $validated['status'] === 'scheduled'
                && $appointment->scheduled_at->format('Y-m-d H:i') !== $scheduledAt->format('Y-m-d H:i')) {
                AppointmentRescheduleHistory::query()->create([
                    'appointment_id' => $appointment->id,
                    'previous_scheduled_at' => ClinicTime::formatAppointment($appointment->scheduled_at, 'Y-m-d H:i:s'),
                    'new_scheduled_at' => ClinicTime::formatAppointment($scheduledAt, 'Y-m-d H:i:s'),
                    'rescheduled_by_user_id' => auth()->id(),
                    'initiated_by' => 'clinic_staff',
                ]);
            }

            if ($appointment->status !== 'cancelled' && $validated['status'] === 'cancelled') {
                $this->recordCancellation($appointment, $validated['cancellationReason'] ?? null);
                $this->cancelLinkedCheckIn($linkedCheckIn);
            }

            $appointment->update($attributes);
            $events->record(
                SecurityEvent::APPOINTMENT_UPDATED,
                actor: auth()->user(),
                subject: (string) $appointment->patient_id,
                metadata: ['source' => 'appointments'],
            );

            if ($shouldResetReminder) {
                $appointment->forceFill(['reminder_sent_at' => null])->save();
            }

            return $appointment;
        };

        if ($requiresSlotReservation) {
            $appointment = $availability->reserveIfAvailable(
                $scheduledAt,
                $saveAppointment,
                $existingAppointment?->id,
                clinicProviderId: $clinicProviderId,
            );

            if ($appointment === null) {
                $this->addError('scheduledAt', 'That date and time is full or unavailable. Choose another open slot.');

                return;
            }
        } else {
            $appointment = DB::transaction($saveAppointment);
        }

        $statusMessage = $existingAppointment === null
            ? "Appointment {$appointment->appointment_code} was created."
            : 'Appointment details were updated.';
        $emailDeliveryFailed = false;
        $checkIn = $appointment->check_in_id === null ? null : $appointment->checkIn;
        $recipient = $appointment->patient->email ?: $checkIn?->email;

        if ($shouldNotifyPatient && filled($recipient)) {
            $statusUrl = $checkIn === null
                ? UrlFacade::temporarySignedRoute(
                    'patient-appointments.manage',
                    now()->addDays(30),
                    ['appointment' => $appointment],
                )
                : UrlFacade::temporarySignedRoute(
                    'patient-visits.status',
                    now()->addDays(30),
                    ['checkIn' => $checkIn],
                );

            try {
                Notification::route('mail', $recipient)->notify(
                    new PatientAppointmentConfirmedNotification(
                        patientName: $appointment->patient->full_name,
                        scheduledAt: ClinicTime::formatAppointment($appointment->scheduled_at, 'l, F j · g:i A'),
                        appointmentDate: ClinicTime::formatAppointment($appointment->scheduled_at, 'l, F j, Y'),
                        appointmentTime: ClinicTime::formatAppointment($appointment->scheduled_at, 'g:i A'),
                        statusUrl: $statusUrl,
                        idempotencyKey: "appointment-schedule-confirmed-{$appointment->id}-{$appointment->scheduled_at->timestamp}",
                    ),
                );
            } catch (ResendDeliveryException) {
                $emailDeliveryFailed = true;
            }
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
                scheduledAt: ClinicTime::formatAppointment($appointment->scheduled_at, 'M j, Y g:i A'),
                newAppointmentCode: $appointment->appointment_code,
                existingAppointmentCode: $duplicateMatch['appointment']->appointment_code,
                matchScore: $duplicateMatch['match_score'],
                patientId: $appointment->patient_id,
            ));

            $statusMessage = "A possible duplicate was detected (match score: {$duplicateMatch['match_score']}/100); active clinic staff were notified.";
        }

        if ($emailDeliveryFailed) {
            $statusMessage .= ' The appointment was saved, but its confirmation email could not be sent.';
        }

        session()->flash('status', $statusMessage);
        $this->resetForm();
        $this->resetPage();
    }

    public function overrideProviderDutyStatus(ProviderDutyStatusService $dutyStatus): void
    {
        $validated = $this->validate([
            'dutyOverrideProviderId' => [
                'required',
                'integer',
                Rule::exists('clinic_providers', 'id')->where('is_active', true),
            ],
            'dutyOverrideStatus' => [
                'required',
                Rule::in([ClinicProvider::DUTY_ON_DUTY, ClinicProvider::DUTY_UNAVAILABLE]),
            ],
            'dutyOverrideReason' => ['required', 'string', 'max:500'],
        ]);
        $provider = ClinicProvider::query()
            ->whereKey($validated['dutyOverrideProviderId'])
            ->where('is_active', true)
            ->where(function ($query): void {
                $query->whereHas('user', fn ($user) => $user
                    ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
                    ->where('approval_status', User::APPROVAL_APPROVED)
                    ->where('is_active', true))
                    ->orWhere(function ($query): void {
                        $query->whereNull('user_id')
                            ->whereIn(DB::raw('LOWER(provider_type)'), [User::ROLE_PHYSICIAN, User::ROLE_DENTIST]);
                    });
            })
            ->firstOrFail();

        $event = $dutyStatus->setStatus(
            $provider,
            auth()->user(),
            $validated['dutyOverrideStatus'],
            ProviderDutyStatusEvent::SOURCE_STAFF_OVERRIDE,
            $validated['dutyOverrideReason'],
        );

        session()->flash(
            'status',
            $event === null
                ? 'The provider already has that duty status.'
                : 'Provider availability was overridden and recorded in the audit history.'
                    .($event->conflicting_appointments_count > 0
                        ? " {$event->conflicting_appointments_count} future appointment(s) were flagged for review."
                        : ''),
        );
        $this->reset('dutyOverrideReason');
    }

    public function reviewProviderDutyConflict(int $conflictId, ProviderDutyStatusService $dutyStatus): void
    {
        $dutyStatus->markConflictReviewed($conflictId, auth()->user());
        session()->flash('status', 'Provider duty conflict marked as reviewed.');
    }

    public function cancelAppointment(int $appointmentId): void
    {
        $validated = $this->validate([
            'cancellationReason' => ['nullable', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($appointmentId, $validated): void {
            $checkInId = Appointment::query()->whereKey($appointmentId)->value('check_in_id');
            $linkedCheckIn = $checkInId === null
                ? null
                : CheckIn::query()->lockForUpdate()->find($checkInId);
            $appointment = Appointment::query()
                ->lockForUpdate()
                ->findOrFail($appointmentId);

            if ($appointment->status !== 'cancelled') {
                $this->recordCancellation($appointment, $validated['cancellationReason'] ?? null);
                $appointment->update(['status' => 'cancelled']);
                $this->cancelLinkedCheckIn($linkedCheckIn);
            }
        });

        $this->cancellingAppointmentId = null;
        $this->cancellationReason = '';
        $this->resetValidation('cancellationReason');
        session()->flash('status', 'Appointment cancelled. Its time is available for another patient.');
    }

    public function requestCancellation(int $appointmentId): void
    {
        $appointment = Appointment::query()->findOrFail($appointmentId);
        abort_if($appointment->status === 'cancelled', 422);

        $this->cancellingAppointmentId = $appointment->id;
        $this->cancellationReason = '';
    }

    public function cancelCancellationRequest(): void
    {
        $this->cancellingAppointmentId = null;
        $this->cancellationReason = '';
        $this->resetValidation('cancellationReason');
    }

    public function cancelForm(): void
    {
        $this->resetForm();
    }

    public function render(): View
    {
        $appointmentsQuery = ClinicTime::whereBusinessDate(
            Appointment::query()->withCount('medicalRecords'),
            'scheduled_at',
            $this->selectedDate,
        )
            ->when($this->patientFilter, fn ($query) => $query->where('patient_id', $this->patientFilter));

        $totalCount = (clone $appointmentsQuery)->count();
        $pendingCount = (clone $appointmentsQuery)
            ->whereIn('status', ['pending', 'in_progress'])
            ->count();
        $completedCount = (clone $appointmentsQuery)->where('status', 'completed')->count();

        return view('livewire.appointments', [
            'appointments' => (clone $appointmentsQuery)
                ->withCount(['rescheduleHistories', 'cancellationHistories'])
                ->with(['cancellationHistories.cancelledBy:id,name'])
                ->with([
                    'patient:id,patient_number,first_name,middle_name,last_name',
                    'physician:id,name',
                    'clinicProvider:id,name',
                ])
                ->orderBy('scheduled_at')
                ->paginate(15),
            'dailySlots' => app(AppointmentAvailability::class)->dailySlots(
                $this->selectedDate,
                $this->editingAppointmentId,
                clinicProviderId: $this->availabilityProviderFilterId,
            ),
            'patients' => Patient::query()->orderBy('last_name')->orderBy('first_name')->get(),
            'clinicProviders' => ClinicProvider::query()
                ->where('is_active', true)
                ->where(function ($query): void {
                    $query->whereNull('user_id')
                        ->orWhereHas('user', fn ($user) => $user
                            ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
                            ->where('approval_status', User::APPROVAL_APPROVED)
                            ->where('is_active', true));
                })
                ->orderBy('name')
                ->get(['id', 'name', 'provider_type']),
            'dutyProviders' => ClinicProvider::query()
                ->where('is_active', true)
                ->where(function ($query): void {
                    $query->whereHas('user', fn ($user) => $user
                        ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
                        ->where('approval_status', User::APPROVAL_APPROVED)
                        ->where('is_active', true))
                        ->orWhere(function ($query): void {
                            $query->whereNull('user_id')
                                ->whereIn(DB::raw('LOWER(provider_type)'), [User::ROLE_PHYSICIAN, User::ROLE_DENTIST]);
                        });
                })
                ->with('user:id,name,role')
                ->orderBy('name')
                ->get(),
            'providerDutyConflicts' => ProviderDutyConflict::query()
                ->whereNull('reviewed_at')
                ->with([
                    'appointment.patient:id,patient_number,first_name,middle_name,last_name',
                    'clinicProvider:id,name',
                    'dutyStatusEvent:id,new_status,source,reason',
                ])
                ->orderBy('flagged_at')
                ->orderBy('id')
                ->limit(50)
                ->get(),
            'providerSchedules' => $this->showProviderSchedule && $this->scheduleProviderId !== null
                ? ProviderSchedule::query()
                    ->where('clinic_provider_id', $this->scheduleProviderId)
                    ->whereDate('scheduled_date', $this->scheduleDate)
                    ->orderBy('start_time')
                    ->get()
                : collect(),
            'scheduleProvider' => $this->showProviderSchedule && $this->scheduleProviderId !== null
                ? ClinicProvider::query()->find($this->scheduleProviderId)
                : null,
            'physicians' => User::query()
                ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
                ->where('approval_status', User::APPROVAL_APPROVED)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
            'totalCount' => $totalCount,
            'pendingCount' => $pendingCount,
            'completedCount' => $completedCount,
        ]);
    }

    private function resetForm(): void
    {
        $this->reset('editingAppointmentId', 'patientId', 'clinicProviderId', 'physicianUserId', 'provider', 'appointmentType', 'notes', 'cancellationReason');
        $this->status = 'scheduled';
        $this->scheduledAt = '';
        $this->showForm = false;
        $this->resetValidation();
    }

    private function recordCancellation(Appointment $appointment, ?string $reason): void
    {
        AppointmentCancellationHistory::query()->create([
            'appointment_id' => $appointment->id,
            'previous_scheduled_at' => ClinicTime::formatAppointment($appointment->scheduled_at, 'Y-m-d H:i:s'),
            'cancelled_at' => now(),
            'cancelled_by_user_id' => auth()->id(),
            'source' => auth()->user()->isAdmin() ? 'admin' : 'clinic_staff',
            'reason' => filled($reason) ? trim($reason) : null,
        ]);
    }

    private function cancelLinkedCheckIn(?CheckIn $checkIn): void
    {
        if ($checkIn?->status !== 'scheduled') {
            return;
        }

        $checkIn->forceFill([
            'status' => 'cancelled',
            'reviewed_by_user_id' => auth()->id(),
            'reviewed_at' => now(),
        ])->save();
    }

    private function hasProviderBookings(int $providerId, string $date): bool
    {
        return Appointment::query()
            ->where('clinic_provider_id', $providerId)
            ->whereDate('scheduled_at', $date)
            ->whereIn('status', ['pending', 'scheduled', 'in_progress'])
            ->exists()
            || CheckIn::query()
                ->where('clinic_provider_id', $providerId)
                ->whereDate('requested_at', $date)
                ->where('visit_type', 'online_appointment')
                ->where('status', 'pending')
                ->exists();
    }
}
