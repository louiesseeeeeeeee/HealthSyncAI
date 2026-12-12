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
use App\Models\ProviderSchedule;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Notifications\AppointmentDuplicateDetected;
use App\Notifications\PatientAppointmentConfirmedNotification;
use App\Services\AppointmentAvailability;
use App\Services\AppointmentDuplicateDetector;
use App\Services\GeminiService;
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

    public ?int $scheduleProviderUserId = null;

    public bool $showProviderScheduleForm = false;

    public string $scheduleStartTime = '';

    public string $scheduleEndTime = '';

    public ?int $physicianUserId = null;

    public string $scheduledAt = '';

    public string $smartAdvice = '';

    public string $provider = '';

    public string $appointmentType = '';

    public string $status = 'scheduled';

    public string $notes = '';

    public ?int $cancellingAppointmentId = null;

    public string $cancellationReason = '';

    public function mount(): void
    {
        $this->selectedDate = ClinicTime::today()->toDateString();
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
    public function generateSmartAppointmentAdvice(): void
    {
        $reason = trim($this->notes);

        if ($reason === '') {
            $this->smartAdvice = 'Please enter the patient\'s symptoms or reason for visit in the Notes field first.';

            return;
        }

        $systemInstruction = "You are a Smart Appointment triage assistant for HealthSyncAI clinic. "
            . "Our clinic has two types of providers: Physicians (medical) and Dentists (dental). "
            . "Given the patient's notes, respond in 3 short bullet points: "
            . "1) Recommended Provider Type (Physician or Dentist) & Appointment Type, "
            . "2) Priority Level (Routine, Soon, or Urgent), and "
            . "3) Quick preparation tip for the patient. Keep it concise.";

        $prompt = "Selected Date: {$this->selectedDate}\n"
            . "Current Appointment Type: " . ($this->appointmentType !== '' ? $this->appointmentType : 'Not selected yet') . "\n"
            . "Patient Notes / Symptoms: {$reason}";

        $this->smartAdvice = app(GeminiService::class)->ask($prompt, $systemInstruction);
    }

    public function activateSchedule(): void
    {
        $validated = $this->validate([
            'scheduleProviderUserId' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query
                    ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
                    ->where('approval_status', User::APPROVAL_APPROVED)
                    ->where('is_active', true)),
            ],
        ]);
        $providerUser = User::query()->findOrFail($validated['scheduleProviderUserId']);
        $clinicProvider = $this->clinicProviderForUser($providerUser);

        if (! $clinicProvider->is_active) {
            $this->addError('scheduleProviderUserId', 'This provider is inactive and cannot receive appointments.');

            return;
        }

        $this->availabilityProviderFilterId = $clinicProvider->id;
        $this->showProviderScheduleForm = true;
        $this->resetValidation(['scheduleStartTime', 'scheduleEndTime']);
    }

    public function saveProviderSchedule(): void
    {
        $validated = $this->validate([
            'selectedDate' => ['required', 'date_format:Y-m-d'],
            'scheduleProviderUserId' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query
                    ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
                    ->where('approval_status', User::APPROVAL_APPROVED)
                    ->where('is_active', true)),
            ],
            'scheduleStartTime' => ['required', 'date_format:H:i'],
            'scheduleEndTime' => ['required', 'date_format:H:i', 'after:scheduleStartTime'],
        ]);
        $scheduleDate = ClinicTime::parseAppointment($validated['selectedDate']);

        if ($scheduleDate->isWeekend()) {
            $this->addError('selectedDate', 'Public appointment schedules can only be activated on weekdays.');

            return;
        }

        $providerUser = User::query()->findOrFail($validated['scheduleProviderUserId']);
        $clinicProvider = $this->clinicProviderForUser($providerUser);

        if (! $clinicProvider->is_active) {
            $this->addError('scheduleProviderUserId', 'This provider is inactive and cannot receive appointments.');

            return;
        }

        $startTime = $validated['scheduleStartTime'].':00';
        $endTime = $validated['scheduleEndTime'].':00';
        $overlapsExistingSchedule = ProviderSchedule::query()
            ->where('clinic_provider_id', $clinicProvider->id)
            ->whereDate('scheduled_date', $scheduleDate->toDateString())
            ->where('availability_status', 'available')
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime)
            ->exists();

        if ($overlapsExistingSchedule) {
            $this->addError('scheduleStartTime', 'This time range overlaps an active schedule for the selected provider.');

            return;
        }

        ProviderSchedule::query()->create([
            'clinic_provider_id' => $clinicProvider->id,
            'scheduled_date' => $scheduleDate->toDateString(),
            'start_time' => $startTime,
            'end_time' => $endTime,
            'availability_status' => 'available',
            'created_by_user_id' => auth()->id(),
            'updated_by_user_id' => auth()->id(),
        ]);

        $this->scheduleStartTime = '';
        $this->scheduleEndTime = '';
        $this->resetValidation(['scheduleStartTime', 'scheduleEndTime', 'selectedDate']);
        session()->flash('status', 'Provider availability was activated for the selected date and time range.');
    }

    public function toggleProviderSchedule(int $scheduleId): void
    {
        $providerUser = User::query()
            ->whereKey($this->scheduleProviderUserId)
            ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
            ->where('approval_status', User::APPROVAL_APPROVED)
            ->where('is_active', true)
            ->firstOrFail();
        $clinicProvider = ClinicProvider::query()
            ->where('user_id', $providerUser->id)
            ->firstOrFail();

        $newStatus = DB::transaction(function () use ($scheduleId, $clinicProvider): string {
            $schedule = ProviderSchedule::query()
                ->whereKey($scheduleId)
                ->where('clinic_provider_id', $clinicProvider->id)
                ->whereDate('scheduled_date', $this->selectedDate)
                ->lockForUpdate()
                ->firstOrFail();
            $newStatus = $schedule->availability_status === 'available' ? 'unavailable' : 'available';

            if ($newStatus === 'available') {
                $overlapsExistingSchedule = ProviderSchedule::query()
                    ->where('clinic_provider_id', $clinicProvider->id)
                    ->whereDate('scheduled_date', $schedule->scheduled_date)
                    ->where('availability_status', 'available')
                    ->where('id', '!=', $schedule->id)
                    ->where('start_time', '<', $schedule->end_time)
                    ->where('end_time', '>', $schedule->start_time)
                    ->exists();

                if ($overlapsExistingSchedule) {
                    throw ValidationException::withMessages([
                        'scheduleStartTime' => 'This schedule overlaps another active time range and cannot be reactivated.',
                    ]);
                }
            }

            $schedule->forceFill([
                'availability_status' => $newStatus,
                'updated_by_user_id' => auth()->id(),
            ])->save();

            return $newStatus;
        });

        $this->resetValidation(['scheduleStartTime', 'scheduleEndTime']);
        session()->flash(
            'status',
            $newStatus === 'available'
                ? 'Provider availability was activated.'
                : 'Provider availability was deactivated. Existing appointments were preserved.',
        );
    }

    public function closeProviderSchedule(): void
    {
        $this->showProviderScheduleForm = false;
        $this->resetValidation(['scheduleProviderUserId', 'scheduleStartTime', 'scheduleEndTime']);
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

    public function saveAppointment(SecurityEventRecorder $events): void
    {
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
                    ->where(fn ($query) => $query
                        ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
                        ->where('approval_status', User::APPROVAL_APPROVED)
                        ->where('is_active', true)),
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
        $scheduleClinicProviderId = $this->scheduleProviderUserId === null
            ? null
            : ClinicProvider::query()->where('user_id', $this->scheduleProviderUserId)->value('id');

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
                ->orderBy('name')
                ->get(['id', 'name', 'provider_type']),
            'physicians' => User::query()
                ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
                ->where('approval_status', User::APPROVAL_APPROVED)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
            'providerSchedules' => $scheduleClinicProviderId === null
                ? collect()
                : ProviderSchedule::query()
                    ->where('clinic_provider_id', $scheduleClinicProviderId)
                    ->whereDate('scheduled_date', $this->selectedDate)
                    ->orderBy('start_time')
                    ->get(),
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

    private function clinicProviderForUser(User $user): ClinicProvider
    {
        return DB::transaction(function () use ($user): ClinicProvider {
            $existingProvider = ClinicProvider::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($existingProvider !== null) {
                return $existingProvider;
            }

            $matchingProviders = ClinicProvider::query()
                ->whereNull('user_id')
                ->where('name', $user->name)
                ->where('provider_type', $user->role)
                ->orderBy('id')
                ->limit(2)
                ->lockForUpdate()
                ->get();

            if ($matchingProviders->count() === 1) {
                $matchingProvider = $matchingProviders->sole();
                $matchingProvider->forceFill(['user_id' => $user->id])->save();

                return $matchingProvider->fresh();
            }

            return ClinicProvider::query()->create([
                'name' => $user->name,
                'provider_type' => $user->role,
                'is_active' => true,
                'created_by_user_id' => auth()->id(),
                'user_id' => $user->id,
            ]);
        });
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
}
