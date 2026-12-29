<?php

namespace App\Livewire;

use App\Exceptions\DailyPatientNumberLimitReached;
use App\Exceptions\ResendDeliveryException;
use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\Appointment;
use App\Models\CheckIn as PatientCheckIn;
use App\Models\Patient;
use App\Models\SecurityEvent;
use App\Notifications\PatientAppointmentConfirmedNotification;
use App\Notifications\PatientQueueTurnNotification;
use App\Services\AppointmentAvailability;
use App\Services\DailyPatientNumberAllocator;
use App\Services\DailyQueueNumberAllocator;
use App\Services\SecurityEventRecorder;
use App\Services\WaitingTimePredictor;
use App\Support\ClinicTime;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url as LivewireUrl;
use Livewire\Component;
use Livewire\WithPagination;

class CheckIns extends Component
{
    use AuthorizesClinicStaff;
    use WithPagination;

    #[LivewireUrl]
    public string $statusFilter = 'pending';

    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * @var list<int|string>
     */
    public array $selectedCheckInIds = [];

    public ?string $notificationNotice = null;

    public function updatedStatusFilter(): void
    {
        if (! in_array($this->statusFilter, ['pending', 'scheduled', 'queue', 'rejected', 'cancelled'], true)) {
            $this->statusFilter = 'pending';
        }

        $this->resetPage();
        $this->selectedCheckInIds = [];
    }

    public function selectVisibleCheckIns(): void
    {
        if ($this->normalizedStatusFilter() === 'queue') {
            $this->selectedCheckInIds = [];

            return;
        }

        $this->selectedCheckInIds = $this->checkInsQuery()
            ->paginate(15)
            ->getCollection()
            ->filter(fn (PatientCheckIn $checkIn): bool => in_array($checkIn->status, ['pending', 'rejected'], true))
            ->modelKeys();
    }

    public function mount(): void
    {
        $this->resolveNotificationNotice();
    }

    public function resolveNotificationNotice(): void
    {
        $targetId = (int) (request()->query('highlightCheckIn') ?: request()->query('checkIn') ?: 0);
        if ($targetId <= 0) {
            return;
        }

        $record = \App\Models\CheckIn::withoutGlobalScopes()->find($targetId);
        if (! $record) {
            $this->notificationNotice = 'This notification refers to a request that no longer exists.';
            return;
        }

        $status = strtolower(trim((string) $record->status));
        if ($status === 'completed') {
            $this->notificationNotice = 'This patient request has already been completed.';
        } elseif ($status === 'rejected') {
            $this->notificationNotice = 'This patient request has already been rejected.';
        } elseif ($status === 'cancelled') {
            $this->notificationNotice = 'This patient request has already been cancelled.';
        } elseif (in_array($status, ['registered', 'in_progress', 'serving', 'queued', 'queue'], true)) {
            $this->notificationNotice = 'This patient request has already been accepted and moved to the queue.';
        } elseif ($status === 'scheduled') {
            $this->notificationNotice = 'This request has already been scheduled under Scheduled appointments.';
        }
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

        public function callNextPatient(SecurityEventRecorder $events): void
    {
        $campus = strtolower(auth()->user()->campus ?: 'qc');

        $checkIn = DB::transaction(function () use ($events, $campus): PatientCheckIn {
            $checkIn = ClinicTime::whereBusinessDate(
                PatientCheckIn::query()
                    ->where('campus', $campus)
                    ->where('status', 'registered')
                    ->lockForUpdate(),
                'check_in_date',
            )
                ->orderBy('queue_number')
                ->firstOrFail();


            $checkIn->forceFill([
                'status' => 'in_consultation',
                'reviewed_by_user_id' => auth()->id(),
                'reviewed_at' => now(),
                'called_at' => now(),
            ])->save();
            $events->record(
                SecurityEvent::QUEUE_ENTRY_CALLED,
                actor: auth()->user(),
                subject: (string) ($checkIn->patient_id ?? $checkIn->id),
                metadata: ['source' => 'queue'],
            );

            return $checkIn;
        }, 5);
        $checkIn->loadMissing('patient:id,first_name,middle_name,last_name,email');

        $recipient = $checkIn->patient?->email ?: $checkIn->email;
        $emailDeliveryFailed = false;

        if (filled($recipient)) {
            try {
                Notification::route('mail', $recipient)->notify(new PatientQueueTurnNotification(
                    patientName: $checkIn->patient?->full_name ?: $checkIn->full_name,
                    queueNumber: (int) $checkIn->queue_number,
                    calledAt: ClinicTime::formatSystemTimestamp($checkIn->called_at, 'l, F j · g:i A'),
                    statusUrl: URL::temporarySignedRoute(
                        'patient-visits.status',
                        now()->addDays(30),
                        ['checkIn' => $checkIn],
                    ),
                    idempotencyKey: "queue-turn-called-{$checkIn->id}-{$checkIn->called_at->timestamp}",
                ));
            } catch (\Throwable $mailEx) {
                \Illuminate\Support\Facades\Log::warning('Appointment confirmation email failed', ['error' => $mailEx->getMessage()]);
                $emailDeliveryFailed = true;
            }
        }

        $queueLabel = 'Queue #'.str_pad((string) $checkIn->queue_number, 3, '0', STR_PAD_LEFT).' has been called.';
        session()->flash('status', $emailDeliveryFailed
            ? $queueLabel.' The patient email could not be sent.'
            : ($recipient
                ? $queueLabel.' The patient was notified.'
                : $queueLabel.' No patient email address is on file.'));
    }

    public function completePatient(int $checkInId, SecurityEventRecorder $events): void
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
        $events->record(
            SecurityEvent::QUEUE_ENTRY_COMPLETED,
            actor: auth()->user(),
            subject: (string) ($checkIn->patient_id ?? $checkIn->id),
            metadata: ['source' => 'queue'],
        );

        session()->flash('status', 'Queue #'.str_pad((string) $checkIn->queue_number, 3, '0', STR_PAD_LEFT).' has been completed.');
    }

    public bool $showReviewModal = false;
    public ?int $reviewCheckInId = null;
    /** @var array<string, mixed> */
    public array $reviewData = [];

    public function openReviewModal(int $checkInId): void
    {
        try {
        $checkIn = PatientCheckin::withoutGlobalScopes()->with(['patient.identity', 'appointment'])->find($checkInId);
        if (! $checkIn || (isset($checkIn->status) && strtolower((string) $checkIn->status) !== 'pending')) {
            $this->showReviewModal = false;
            $this->reviewCheckInId = null;
            $campus = strtoupper((string) ($checkIn->campus ?? "QC"));
        $campus = strtoupper((string) ($checkIn->campus ?? "QC"));
        $this->reviewData = [];
            $this->dispatch('wcc-notif-toast', title: 'Notification Already Handled', message: 'This check-in request has already been catered or rejected.');
            return;
        }
        $card = is_array($checkIn->health_examination_card) ? $checkIn->health_examination_card : [];
        $sid = strtoupper(trim((string) ($checkIn->identity_number ?? ($card['student_id'] ?? ''))));
        if ($sid === '' && preg_match('/\\b\\d{2}-(?:QC|AC)\\d{5}\\b/i', (string) ($checkIn->symptom_summary ?? '') . ' ' . (string) ($checkIn->reason_for_visit ?? ''), $sidM)) { $sid = strtoupper($sidM[0]); }
        $campus = strtoupper(trim((string) ($checkIn->campus ?? ($checkIn->patient?->campus ?? 'QC'))));
        $sidRec = null;
        try {
            if ($sid !== '') {
                $sidRec = \App\Models\PatientIdentity::withoutGlobalScopes()
                    ->where('campus', $campus)
                    ->where(function ($q) use ($sid) {
                        $q->whereRaw('UPPER(TRIM(school_id)) = ?', [$sid])
                          ->orWhereRaw('UPPER(TRIM(employee_id)) = ?', [$sid]);
                    })
                    ->first();
            }
            if ($sidRec === null && filled($checkIn->first_name) && filled($checkIn->last_name)) {
                $sidRec = \App\Models\PatientIdentity::withoutGlobalScopes()
                    ->where('campus', $campus)
                    ->whereRaw('LOWER(TRIM(first_name)) = ?', [strtolower(trim((string) $checkIn->first_name))])
                    ->whereRaw('LOWER(TRIM(last_name)) = ?', [strtolower(trim((string) $checkIn->last_name))])
                    ->first();
            }
        } catch (\Throwable) {
            $sidRec = null;
        }

        $this->reviewCheckInId = $checkIn->id;
        $this->reviewData = [
            'id' => $checkIn->id,
            'full_name' => trim(implode(' ', array_filter([$checkIn->first_name, $checkIn->middle_name, $checkIn->last_name]))),
            'submitted_student_id' => $sid !== '' ? $sid : 'Not provided',
            'campus' => $campus,
            'course' => (string) ($card['strand_course'] ?? ($sidRec?->program ?? 'Not specified')),
            'date_of_birth' => filled($checkIn->date_of_birth) ? \Carbon\Carbon::parse($checkIn->date_of_birth)->format('M d, Y') : 'Not provided',
            'gender' => ucfirst((string) ($checkIn->gender ?? 'Not specified')),
            'phone' => (string) ($checkIn->phone ?? 'Not provided'),
            'email' => (string) ($checkIn->email ?? 'Not provided'),
            'email_verified' => ! empty($card['email_verified_at']) || ($checkIn->patient?->identity?->identity_verified_at !== null),
            'visit_type' => $checkIn->visit_type === 'online_appointment' ? 'Online Appointment' : 'Walk-In Check-In',
            'submitted_at' => $checkIn->created_at ? \App\Support\ClinicTime::formatAppointment($checkIn->created_at, 'M d, Y g:i A') : '—',
            'emergency_contact' => trim((string) ($checkIn->emergency_contact_name ?? '')) ?: '-',
            'is_walk_in' => ($checkIn->visit_type ?? '') === 'walk_in',
            'symptom_summary' => trim((string) ($checkIn->symptom_summary ?? $checkIn->reason_for_visit ?? '')) ?: 'No symptoms or visit reason provided.',
            'reason_for_visit' => trim((string) ($checkIn->reason_for_visit ?? $checkIn->symptom_summary ?? '')) ?: 'No symptoms or visit reason provided.',
            'is_walk_in' => ($checkIn->visit_type ?? '') === 'walk_in',
            'symptom_summary' => trim((string) ($checkIn->symptom_summary ?? $checkIn->reason_for_visit ?? '')) ?: 'No symptoms or visit reason provided.',
            'reason_for_visit' => trim((string) ($checkIn->reason_for_visit ?? $checkIn->symptom_summary ?? '')) ?: 'No symptoms or visit reason provided.',
            'requested_at' => $checkIn->requested_at ? \App\Support\ClinicTime::formatAppointment($checkIn->requested_at, 'M d, Y g:i A') : 'Immediate / Walk-In',
            'is_past_appointment' => (function () use ($checkIn) {
                if (($checkIn->visit_type ?? '') === 'walk_in') {
                    return false;
                }
                if ($checkIn->requested_at && \Carbon\Carbon::parse($checkIn->requested_at)->lt(now('Asia/Manila'))) {
                    return true;
                }
                $rawText = (string) ($checkIn->symptom_summary ?? '') . ' ' . (string) ($checkIn->reason_for_visit ?? '');
                if (preg_match('/(20\d{2}-\d{2}-\d{2})/', $rawText, $m)) {
                    try {
                        return \Carbon\Carbon::parse($m[1] . ' 23:59:59', 'Asia/Manila')->lt(now('Asia/Manila'));
                    } catch (\Throwable) {}
                }
                return false;
            })(),
            'ai_past_suggestion' => (function () use ($checkIn) {
                try {
                    if (($checkIn->visit_type ?? '') === 'walk_in') {
                        return null;
                    }
                    $campus = strtoupper((string) ($checkIn->campus ?? 'QC'));
                    $parsedAppt = $checkIn->requested_at ? \Carbon\Carbon::parse($checkIn->requested_at) : null;
                    if (! $parsedAppt) {
                        $rawText = (string) ($checkIn->symptom_summary ?? '') . ' ' . (string) ($checkIn->reason_for_visit ?? '');
                        if (preg_match('/(20\d{2}-\d{2}-\d{2})/', $rawText, $m)) {
                            $parsedAppt = \Carbon\Carbon::parse($m[1] . ' 11:00:00', 'Asia/Manila');
                        }
                    }
                    if (! $parsedAppt || ! $parsedAppt->lt(now('Asia/Manila'))) {
                        return null;
                    }

                    $symptom = trim((string) ($checkIn->symptom_summary ?? $checkIn->reason_for_visit ?? ''));
                    $lowerSymptom = strtolower($symptom);
                    $isDental = str_contains($lowerSymptom, 'dentist')
                        || str_contains($lowerSymptom, 'tooth')
                        || str_contains($lowerSymptom, 'dental')
                        || str_contains($lowerSymptom, 'gum')
                        || str_contains($lowerSymptom, 'molar')
                        || str_contains($lowerSymptom, 'oral');
                    $neededRole = $isDental ? 'dentist' : 'physician';
                    $roleLabel = $isDental ? 'Dentist' : 'Physician';

                    $today = now('Asia/Manila')->toDateString();
                    $allMatching = \Illuminate\Support\Facades\DB::table('provider_schedules')
                        ->leftJoin('clinic_providers', 'provider_schedules.clinic_provider_id', '=', 'clinic_providers.id')
                        ->whereDate('provider_schedules.scheduled_date', '>=', $today)
                        ->whereRaw('LOWER(COALESCE(clinic_providers.provider_type, ?)) = ?', ['physician', $neededRole])
                        ->orderBy('provider_schedules.scheduled_date')
                        ->orderBy('provider_schedules.start_time')
                        ->limit(3)
                        ->select('provider_schedules.*', 'clinic_providers.name as provider_name', 'clinic_providers.provider_type')
                        ->get();

                    $nowTime = now('Asia/Manila')->format('H:i:s');
                    $availableToday = $allMatching->contains(fn ($s) => substr((string) $s->scheduled_date, 0, 10) === $today && (string) $s->end_time > $nowTime);
                    $slots = $allMatching
                        ->map(fn ($s) => ($s->provider_name ?? $roleLabel) . ' • ' . \Carbon\Carbon::parse($s->scheduled_date)->format('M d') . ' (' . substr((string) $s->start_time, 0, 5) . '–' . substr((string) $s->end_time, 0, 5) . ')')
                        ->values()
                        ->all();

                    $formattedReq = $parsedAppt->format('M d, Y g:i A');
                    if ($availableToday) {
                        $advice = "Slot ({$formattedReq}) already passed. {$roleLabel} is on duty today — convert to Walk-In Today if present, or decline.";
                    } else {
                        $nextText = count($slots) > 0 ? 'Next: ' . $slots[0] . '.' : "No {$roleLabel} duty schedule posted yet.";
                        $advice = "Slot ({$formattedReq}) already passed and no {$roleLabel} is available today. Decline this request ({$nextText})";
                    }

                    return [
                        'headline' => "Expired {$roleLabel} Slot ({$formattedReq})",
                        'advice' => $advice,
                        'slots' => $slots,
                        'available_today' => $availableToday,
                    ];
                } catch (\Throwable) {
                    return [
                        'headline' => 'Expired Appointment Slot',
                        'advice' => 'Requested date has passed. Convert to Walk-In Today only if the needed specialist is available, otherwise decline.',
                        'slots' => [],
                        'available_today' => false,
                    ];
                }
            })(),
            'symptom_concern' => $checkIn->symptom_concern,
            'ai_intake_summary' => (function () use ($checkIn) {
                $raw = trim((string) ($checkIn->symptom_summary ?? '')) ?: trim((string) ($checkIn->reason_for_visit ?? ''));
                $lines = array_values(array_unique(array_filter(array_map('trim', preg_split('/
?
/', $raw)))));
                return implode("
", $lines);
            })(),
            'matched_patient' => (function () use ($checkIn) {
                $existing = \App\Models\Patient::withoutGlobalScopes()
                    ->whereRaw('LOWER(TRIM(first_name)) = ?', [strtolower(trim((string) $checkIn->first_name))])
                    ->whereRaw('LOWER(TRIM(last_name)) = ?', [strtolower(trim((string) $checkIn->last_name))])
                    ->when($checkIn->date_of_birth, fn ($q) => $q->whereDate('date_of_birth', $checkIn->date_of_birth))
                    ->first();
                if (! $existing) {
                    return null;
                }
                return [
                    'id' => $existing->id,
                    'patient_number' => $existing->patient_number,
                    'full_name' => $existing->full_name,
                    'program' => $existing->strand_course ?: ($existing->identity?->program ?? 'Registered Patient'),
                    'year_level' => $existing->identity?->year_level ?? '-',
                    'url' => route('patients', ['patient' => $existing->id]),
                ];
            })(),
            'identity_found' => $sidRec !== null,
            'sid_matches' => $sidRec !== null && $sid !== '' && strtoupper(trim((string) $sidRec->school_id)) === $sid,
            'name_matches' => $sidRec !== null && strtolower(trim((string) $sidRec->first_name)) === strtolower(trim((string) $checkIn->first_name)) && strtolower(trim((string) $sidRec->last_name)) === strtolower(trim((string) $checkIn->last_name)),
            'official_school_id' => $sidRec?->school_id ?? 'Not found in Student Identities',
            'official_name' => $sidRec ? trim(implode(' ', array_filter([$sidRec->first_name, $sidRec->middle_name, $sidRec->last_name]))) : '—',
            'official_program' => $sidRec?->program ?? '—',
        'official_year_level' => $sidRec?->year_level ?? '-',
        'mismatches' => (function () use ($sidRec, $sid, $checkIn, $card, $campus) {
            $issues = [];
            if ($sidRec === null) { $issues[] = ['field' => 'School Record', 'submitted' => ($sid !== '' ? $sid : 'No ID') . ' · ' . trim(implode(' ', array_filter([$checkIn->first_name, $checkIn->last_name]))), 'official' => 'Not found in Patient Identities']; return $issues; }
            $offId = strtoupper(trim((string) ($sidRec->school_id ?: ($sidRec->employee_id ?? ''))));
            if ($sid !== '' && $offId !== '' && $sid !== $offId) $issues[] = ['field' => 'Student / Employee ID', 'submitted' => $sid, 'official' => $offId];
            $subN = trim(implode(' ', array_filter([$checkIn->first_name, $checkIn->middle_name, $checkIn->last_name])));
            $offN = trim(implode(' ', array_filter([$sidRec->first_name, $sidRec->middle_name, $sidRec->last_name])));
            if ($subN !== '' && $offN !== '' && (strtolower(trim((string) $sidRec->first_name)) !== strtolower(trim((string) $checkIn->first_name)) || strtolower(trim((string) $sidRec->last_name)) !== strtolower(trim((string) $checkIn->last_name)))) $issues[] = ['field' => 'Full Name', 'submitted' => $subN, 'official' => $offN];
            $subC = trim((string) ($card['strand_course'] ?? '')); $offC = trim((string) ($sidRec->program ?? ''));
            if ($subC !== '' && $offC !== '' && strcasecmp($subC, $offC) !== 0) $issues[] = ['field' => 'Program / Course', 'submitted' => $subC, 'official' => $offC];
            if (filled($checkIn->date_of_birth) && filled($sidRec->date_of_birth)) { $sd = \Carbon\Carbon::parse($checkIn->date_of_birth)->toDateString(); $od = \Carbon\Carbon::parse($sidRec->date_of_birth)->toDateString(); if ($sd !== $od) $issues[] = ['field' => 'Date of Birth', 'submitted' => $sd, 'official' => $od]; }
            $offCamp = strtoupper(trim((string) ($sidRec->campus ?? '')));
            if ($campus !== '' && $offCamp !== '' && $campus !== $offCamp) $issues[] = ['field' => 'Campus', 'submitted' => $campus, 'official' => $offCamp];
            return $issues;
        })(),
        ];
        $this->showReviewModal = true;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('openReviewModal failed: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            $this->dispatch('wcc-notif-toast', title: 'Review Modal Error', message: $e->getMessage() . ' (line ' . $e->getLine() . ')');
        }
    }

    public function closeReviewModal(): void
    {
        $this->showReviewModal = false;
        $this->reviewCheckInId = null;
        $this->reviewData = [];
    }

    public function convertPastAppointmentToWalkIn(
        \App\Services\SecurityEventRecorder $events,
        \App\Services\DailyPatientNumberAllocator $patientNumbers
    ): void {
        if ($this->reviewCheckInId === null) {
            return;
        }
        $checkIn = PatientCheckIn::withoutGlobalScopes()->find($this->reviewCheckInId);
        if (! $checkIn) {
            $this->closeReviewModal();
            return;
        }
        $checkIn->forceFill([
            'visit_type' => 'walk_in',
            'requested_at' => \App\Support\ClinicTime::now(),
        ])->save();

        $id = $this->reviewCheckInId;
        $this->closeReviewModal();
        $this->reviewAndRegister($id, $events, $patientNumbers, true);
    }

    public function matchToExistingRecordAndOpenProfile(
        \App\Services\SecurityEventRecorder $events
    ): void {
        if ($this->reviewCheckInId === null || empty($this->reviewData['matched_patient']['id'])) {
            return;
        }
        $checkIn = \App\Models\PatientCheckIn::withoutGlobalScopes()->find($this->reviewCheckInId);
        $patient = \App\Models\Patient::withoutGlobalScopes()->find((int) $this->reviewData['matched_patient']['id']);
        if (! $checkIn || ! $patient) {
            $this->closeReviewModal();
            return;
        }

        $checkIn->forceFill([
            'patient_id' => $patient->id,
            'status' => 'registered',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now('Asia/Manila'),
        ])->save();

        $events->record('checkin.matched_existing_patient', [
            'check_in_id' => $checkIn->id,
            'patient_id' => $patient->id,
        ]);

        $this->closeReviewModal();
        session()->flash('status', "Matched submission to existing record {$patient->patient_number} ({$patient->full_name}) and cleared pending check-in.");
        $this->redirect(route('patients', ['patient' => $patient->id]));
    }

    public function createSeparateRecordAndTimeIn(
        \App\Services\SecurityEventRecorder $events,
        \App\Services\DailyPatientNumberAllocator $patientNumbers
    ): void {
        if ($this->reviewCheckInId === null) {
            return;
        }
        $checkIn = \App\Models\PatientCheckIn::withoutGlobalScopes()->find($this->reviewCheckInId);
        if (! $checkIn) {
            $this->closeReviewModal();
            return;
        }

        $campus = strtoupper((string) ($checkIn->campus ?: 'QC'));
        $patientNumber = $patientNumbers->nextForCampus($campus, now('Asia/Manila'));
        $newPatient = \App\Models\Patient::create([
            'campus' => $campus,
            'patient_number' => $patientNumber,
            'first_name' => $checkIn->first_name,
            'last_name' => $checkIn->last_name,
            'date_of_birth' => $checkIn->date_of_birth,
            'gender' => $checkIn->gender,
            'phone' => $checkIn->phone,
            'email' => $checkIn->email,
            'strand_course' => $checkIn->course,
        ]);

        $checkIn->forceFill([
            'patient_id' => $newPatient->id,
            'status' => 'registered',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now('Asia/Manila'),
        ])->save();

        $events->record('checkin.created_separate_patient', [
            'check_in_id' => $checkIn->id,
            'patient_id' => $newPatient->id,
        ]);

        $this->closeReviewModal();
        session()->flash('status', "Created separate patient record {$newPatient->patient_number} ({$newPatient->full_name}). Ready for Time In.");
        $this->redirect(route('dashboard') . '?highlightCounterLog=' . $checkIn->id . '#clinic-counter-log-section');
    }

    public function confirmAndAcceptReview(
        \App\Services\SecurityEventRecorder $events,
        \App\Services\DailyPatientNumberAllocator $patientNumbers
    ): void {
        if ($this->reviewCheckInId === null) {
            return;
        }
        if (! empty($this->reviewData['is_past_appointment'])) {
            session()->flash('status_error', 'Cannot accept an appointment whose requested schedule is already in the past. Use "Convert to Walk-In Today" or "Decline Request".');
            return;
        }
        if (! empty($this->reviewData['is_past_appointment'])) {
            session()->flash('status_error', 'Cannot accept an appointment whose requested schedule is already in the past. Use "Convert to Walk-In Today" or "Decline Request".');
            return;
        }
        $id = $this->reviewCheckInId;
        $this->closeReviewModal();
        $this->reviewAndRegister($id, $events, $patientNumbers, true);
    }

    public function registerInQueue(
        int $checkInId,
        SecurityEventRecorder $events,
        DailyPatientNumberAllocator $patientNumbers,
    ): void {
        $this->reviewAndRegister($checkInId, $events, $patientNumbers);
    }

    public function registerAsNewPatient(
        int $checkInId,
        SecurityEventRecorder $events,
        DailyPatientNumberAllocator $patientNumbers,
    ): void {
        $this->reviewAndRegister($checkInId, $events, $patientNumbers, true);
    }

        public function registerAppointmentArrival(
        int $checkInId,
        SecurityEventRecorder $events,
        DailyPatientNumberAllocator $patientNumbers,
    ): void {
        $queueDate = ClinicTime::today()->toDateString();
        $checkIn = DB::transaction(function () use ($checkInId, $queueDate, $events, $patientNumbers): PatientCheckIn {
            $checkIn = PatientCheckIn::query()
                ->where('status', 'scheduled')
                ->lockForUpdate()
                ->findOrFail($checkInId);
            $appointment = $checkIn->appointment()->lockForUpdate()->firstOrFail();

            if ($appointment->status !== 'scheduled'
                || $appointment->scheduled_at->greaterThan(ClinicTime::now())) {
                throw ValidationException::withMessages([
                    'appointmentArrival' => 'This appointment is not due for arrival registration yet.',
                ]);
            }

            $campus = strtolower($checkIn->campus ?: (auth()->user()->campus ?: 'qc'));
            $queueNumber = app(DailyQueueNumberAllocator::class)->nextNumber($queueDate, $campus);
            $visitPatientNumber = $patientNumbers->formatForVisit($campus, $queueDate, $queueNumber);

            if ($checkIn->patient_id !== null) {
                Patient::query()
                    ->whereKey($checkIn->patient_id)
                    ->update([
                        'patient_number' => $visitPatientNumber,
                        'campus' => $campus,
                    ]);
            }

            $registeredAt = now();
            $registrationFeatures = app(WaitingTimePredictor::class)->registrationFeatures($registeredAt, $queueDate);

            $checkIn->forceFill([
                'status' => 'registered',
                'campus' => $campus,
                'check_in_date' => $queueDate,
                'queue_number' => $queueNumber,
                'reviewed_by_user_id' => auth()->id(),
                'reviewed_at' => $registeredAt,
                'queue_registered_at' => $registeredAt,
                'called_at' => null,
                'completed_at' => null,
                ...$registrationFeatures,
            ])->save();
            $events->record(
                SecurityEvent::QUEUE_ENTRY_REGISTERED,
                actor: auth()->user(),
                subject: (string) ($checkIn->patient_id ?? $checkIn->id),
                metadata: ['source' => 'appointment_arrival', 'visit_number' => $visitPatientNumber],
            );

            return $checkIn;
        }, 5);

        session()->flash('status', "Patient arrival registered in today's queue as #".str_pad((string) $checkIn->queue_number, 4, '0', STR_PAD_LEFT).'.');
    }


    private function reviewAndRegister(
        int $checkInId,
        SecurityEventRecorder $events,
        DailyPatientNumberAllocator $patientNumbers,
        bool $createNewPatient = false,
    ): void {
        $checkIn = PatientCheckIn::query()
            ->where('status', 'pending')
            ->find($checkInId);
        if (! $checkIn || (isset($checkIn->status) && strtolower((string) $checkIn->status) !== 'pending')) {
            $this->showReviewModal = false;
            $this->reviewCheckInId = null;
            $this->reviewData = [];
            $this->dispatch('wcc-notif-toast', title: 'Notification Already Handled', message: 'This check-in request has already been catered or rejected.');
            return;
        }
        abort_unless($checkIn->consent_given, 422);
        abort_if($createNewPatient && $checkIn->patient_id !== null, 422);

        $matchedPatient = $this->findMatchingPatient($checkIn);

        

        if (! $createNewPatient && $checkIn->existing_patient_number !== null && $matchedPatient === null) {
            session()->flash('status', 'No patient record matches the number submitted. Verify the number or create a new patient record before registering this request.');

            return;
        }

        if ($checkIn->visit_type === 'online_appointment') {
            try {
                $this->confirmAppointment($checkIn, $matchedPatient, $events, $patientNumbers);
                if ($this->getErrorBag()->isEmpty()) {
                    $this->redirect(route('appointments') . '#appointments-card');
                }
            } catch (DailyPatientNumberLimitReached) {
            session()->flash('status', 'This check-in remains pending because today’s patient-number limit was reached. No patient record or appointment was created. Please try again tomorrow.');
            return;
        } catch (\Throwable $confirmEx) {
            \Illuminate\Support\Facades\Log::error('CheckIn confirmAppointment failed', ['error' => $confirmEx->getMessage(), 'file' => $confirmEx->getFile(), 'line' => $confirmEx->getLine()]);
            session()->flash('status', 'Unable to confirm request: ' . $confirmEx->getMessage() . ' (' . basename($confirmEx->getFile()) . ':' . $confirmEx->getLine() . ')');
            return;
        }
        if (false) {
                session()->flash(
                    'status',
                    'This check-in remains pending because today’s patient-number limit was reached. No patient record or appointment was created. Please try again tomorrow.',
                );
            }

            return;
        }

                try {
            $registeredCheckIn = DB::transaction(function () use ($checkIn, $matchedPatient, $events, $patientNumbers): PatientCheckIn {
                $queueDate = ClinicTime::today()->toDateString();
                $checkIn = PatientCheckIn::query()
                    ->where('status', 'pending')
                    ->lockForUpdate()
                    ->findOrFail($checkIn->id);
                $campus = strtolower($checkIn->campus ?: (auth()->user()->campus ?: 'qc'));
                $queueNumber = app(DailyQueueNumberAllocator::class)->nextNumber($queueDate, $campus);
                $patient = $this->resolvePatient($checkIn, $matchedPatient, $patientNumbers, $queueDate, $queueNumber);
                $this->syncPatientInformation($checkIn, $patient);
                $registeredAt = now();
                $registrationFeatures = app(WaitingTimePredictor::class)->registrationFeatures($registeredAt, $queueDate);

                $checkIn->forceFill([
                    'status' => 'registered',
                    'campus' => $campus,
                    'check_in_date' => $queueDate,
                    'queue_number' => $queueNumber,
                    'patient_id' => $patient->id,
                    'reviewed_by_user_id' => auth()->id(),
                    'reviewed_at' => $registeredAt,
                    'queue_registered_at' => $registeredAt,
                    'called_at' => null,
                    'completed_at' => null,
                    ...$registrationFeatures,
                ])->save();
                $events->record(
                    SecurityEvent::QUEUE_ENTRY_REGISTERED,
                    actor: auth()->user(),
                    subject: (string) $patient->id,
                    metadata: ['source' => 'check_in_review', 'visit_number' => $patient->patient_number],
                );

                return $checkIn;
            }, 5);

        } catch (DailyPatientNumberLimitReached) {
            session()->flash('status', 'This check-in remains pending because today’s patient-number limit was reached. No patient record or appointment was created. Please try again tomorrow.');
            return;
        } catch (\Throwable $confirmEx) {
            \Illuminate\Support\Facades\Log::error('CheckIn confirmAppointment failed', ['error' => $confirmEx->getMessage(), 'file' => $confirmEx->getFile(), 'line' => $confirmEx->getLine()]);
            session()->flash('status', 'Unable to confirm request: ' . $confirmEx->getMessage() . ' (' . basename($confirmEx->getFile()) . ':' . $confirmEx->getLine() . ')');
            return;
        }
        if (false) {
            session()->flash(
                'status',
                'This check-in remains pending because today’s patient-number limit was reached. No patient or queue entry was created. Please try again tomorrow.',
            );

            return;
        }

        $queueNumber = $registeredCheckIn->queue_number;
        $patientMatchMessage = $matchedPatient !== null
            ? " Linked to existing patient {$matchedPatient->patient_number}."
            : '';

        session()->flash('status', 'Check-in verified and added to queue #'.str_pad((string) $queueNumber, 3, '0', STR_PAD_LEFT).".{$patientMatchMessage}");
        $this->redirect(route('dashboard') . '?highlightCounterLog=' . $registeredCheckIn->id . '#clinic-counter-log-section');
    }

    private function confirmAppointment(
        PatientCheckIn $checkIn,
        ?Patient $matchedPatient,
        SecurityEventRecorder $events,
        DailyPatientNumberAllocator $patientNumbers,
    ): void {
        if ($checkIn->requested_at === null) {
            $this->addError('appointment', 'This appointment request has no requested date and time.');

            return;
        }

        $requestedAt = ClinicTime::parseAppointment($checkIn->requested_at);
        $existingAppointmentId = Appointment::query()
            ->where('check_in_id', $checkIn->id)
            ->value('id');
        $appointment = app(AppointmentAvailability::class)->reserveIfAvailable(
            $requestedAt,
            function () use ($checkIn, $matchedPatient, $requestedAt, $events, $patientNumbers): Appointment {
                $lockedCheckIn = PatientCheckIn::query()
                    ->where('status', 'pending')
                    ->lockForUpdate()
                    ->findOrFail($checkIn->id);

                if ($lockedCheckIn->visit_type !== 'online_appointment'
                    || $lockedCheckIn->requested_at === null
                    || ! $lockedCheckIn->requested_at->equalTo($requestedAt)) {
                    throw ValidationException::withMessages([
                        'appointment' => 'This appointment request has changed. Refresh the page before confirming it.',
                    ]);
                }

                $patient = $this->resolvePatient($lockedCheckIn, $matchedPatient, $patientNumbers);
                $this->syncPatientInformation($lockedCheckIn, $patient);
                $appointment = Appointment::query()
                    ->where('check_in_id', $lockedCheckIn->id)
                    ->lockForUpdate()
                    ->first() ?? new Appointment;
                $isNewAppointment = ! $appointment->exists;
                $appointment->forceFill([
                    'patient_id' => $patient->id,
                    'check_in_id' => $lockedCheckIn->id,
                    'appointment_code' => $appointment->appointment_code ?: \App\Models\Appointment::generateCodeForPatient($patient, $checkIn->full_name, $checkIn->identity_number),
                    'scheduled_at' => ClinicTime::formatAppointment($requestedAt, 'Y-m-d H:i:s'),
                    'provider' => 'Clinic Staff',
                    'appointment_type' => 'General Medical',
                    'status' => 'scheduled',
                ])->save();
                $events->record(
                    $isNewAppointment ? SecurityEvent::APPOINTMENT_CREATED : SecurityEvent::APPOINTMENT_UPDATED,
                    actor: auth()->user(),
                    subject: (string) $patient->id,
                    metadata: ['source' => 'check_in_review'],
                );

                $lockedCheckIn->forceFill([
                    'status' => 'scheduled',
                    'patient_id' => $patient->id,
                    'reviewed_by_user_id' => auth()->id(),
                    'reviewed_at' => now(),
                    'queue_number' => null,
                    'queue_registered_at' => null,
                    'called_at' => null,
                    'completed_at' => null,
                ])->save();

                return $appointment->fresh(['patient', 'checkIn']);
            },
            $existingAppointmentId === null ? null : (int) $existingAppointmentId,
            $checkIn->id,
        );

        if ($appointment === null) {
            $this->addError('appointment', 'That requested appointment slot is no longer available. The request remains pending.');

            return;
        }

        $confirmedCheckIn = $appointment->checkIn ?? $checkIn;
        $statusUrl = URL::temporarySignedRoute(
            'patient-visits.status',
            now()->addDays(30),
            ['checkIn' => $confirmedCheckIn],
        );

        $emailDeliveryFailed = false;
        $recipient = $appointment->patient->email ?: $confirmedCheckIn->email;
        if (filled($recipient)) {
            try {
                Notification::route('mail', $recipient)->notify(
                    new PatientAppointmentConfirmedNotification(
                        patientName: $appointment->patient->full_name,
                        scheduledAt: ClinicTime::formatAppointment($appointment->scheduled_at, 'l, F j · g:i A'),
                        appointmentDate: ClinicTime::formatAppointment($appointment->scheduled_at, 'l, F j, Y'),
                        appointmentTime: ClinicTime::formatAppointment($appointment->scheduled_at, 'g:i A'),
                        statusUrl: $statusUrl,
                        idempotencyKey: "appointment-schedule-confirmed-{$appointment->id}-{\Carbon\Carbon::parse($appointment->scheduled_at)->timestamp}",
                    ),
                );
            } catch (\Throwable $mailEx) {
                \Illuminate\Support\Facades\Log::warning('Appointment confirmation email failed', ['error' => $mailEx->getMessage()]);
                $emailDeliveryFailed = true;
            }
        }

        $statusMessage = 'Appointment confirmed for '.ClinicTime::formatAppointment($appointment->scheduled_at, 'l, F j · g:i A').'. The patient is not in today’s queue until arrival.';
        if ($emailDeliveryFailed) {
            $statusMessage .= ' The appointment is saved, but the confirmation email could not be sent.';
        }

        session()->flash('status', $statusMessage);
    }

        private function resolvePatient(
        PatientCheckIn $checkIn,
        ?Patient $matchedPatient,
        DailyPatientNumberAllocator $patientNumbers,
        ?string $visitDate = null,
        ?int $queueNumber = null,
    ): Patient {
        $campus = strtolower($checkIn->campus ?: (auth()->user()->campus ?: 'qc'));
        $effectiveDate = $visitDate ?? ClinicTime::today()->toDateString();
        $visitPatientNumber = $queueNumber !== null
            ? $patientNumbers->formatForVisit($campus, $effectiveDate, $queueNumber)
            : $patientNumbers->nextNumber($campus, $effectiveDate);

        $patientId = $checkIn->patient_id ?? $matchedPatient?->id;
        $patient = $patientId === null
            ? null
            : Patient::withoutGlobalScopes()->lockForUpdate()->findOrFail($patientId);

        if ($patient === null) {
            $patient = Patient::create([
                'patient_number' => $visitPatientNumber,
                'campus' => $campus,
                'first_name' => $checkIn->first_name,
                'middle_name' => $checkIn->middle_name,
                'last_name' => $checkIn->last_name,
                'date_of_birth' => $checkIn->date_of_birth,
                'phone' => $checkIn->phone,
                'email' => $checkIn->email,
                'status' => 'active',
            ]);
            PatientCheckIn::linkPendingDuplicates($patient, $checkIn->id);
        } else {
            $updates = [
                'patient_number' => $visitPatientNumber,
                'campus' => $campus,
            ];
            if (blank($patient->middle_name) && filled($checkIn->middle_name)) {
                $updates['middle_name'] = trim($checkIn->middle_name);
            }
            $patient->update($updates);
        }

        $checkIn->forceFill(['patient_id' => $patient->id])->save();
        $patient->appendCheckInSymptomSummary($checkIn);

        $patient->loadMissing('identity');
        $patient->loadMissing('identity');
        return $patient;
    }


    private function syncPatientInformation(PatientCheckIn $checkIn, Patient $patient): void
    {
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

        $existingCard = is_array($patient->health_examination_card) ? $patient->health_examination_card : [];
        $mergedCard = array_replace_recursive($existingCard, array_filter([
            'age' => $checkIn->age,
            'civil_status' => $checkIn->civil_status,
            'strand_course' => $checkIn->strand_course,
            'family_history' => $checkIn->family_history,
            'personal_medical_history' => $checkIn->personal_medical_history,
            'social_history' => $checkIn->social_history,
            'laboratory_examinations' => $checkIn->laboratory_examinations,
            'immunization_record' => $checkIn->immunization_record,
        ], fn ($v) => $v !== null && $v !== []));

        $cardUpdates = array_filter([
            'emergency_contact_name' => $checkIn->emergency_contact_name,
            'emergency_contact_relationship' => $checkIn->emergency_contact_relationship,
            'emergency_contact_phone' => $checkIn->emergency_contact_number,
            'allergies' => $checkIn->personal_medical_history['allergies']['details'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        if ($mergedCard !== []) {
            $cardUpdates['health_examination_card'] = $mergedCard;
        }

        if ($cardUpdates !== []) {
            $patient->update($cardUpdates);
        }
    }

        private function findMatchingPatient(PatientCheckIn $checkIn): ?Patient
    {
        if ($checkIn->patient !== null) {
            return $checkIn->patient;
        }

        if ($checkIn->possibleMatchPatient !== null) {
            return $checkIn->possibleMatchPatient;
        }

        $firstName = strtolower(trim((string) $checkIn->first_name));
        $lastName = strtolower(trim((string) $checkIn->last_name));
        $identityNumber = strtoupper(trim((string) ($checkIn->identity_number ?? '')));

        // 1. Match against imported Student / Employee Identity Directory
        $identity = \App\Models\PatientIdentity::query()
            ->when($identityNumber !== '', fn ($q) => $q->whereRaw('UPPER(TRIM(COALESCE(school_id, employee_id, ""))) = ?', [$identityNumber]))
            ->when($identityNumber === '' && $firstName !== '' && $lastName !== '', function ($q) use ($firstName, $lastName): void {
                $q->whereRaw('LOWER(TRIM(first_name)) = ?', [$firstName])
                  ->whereRaw('LOWER(TRIM(last_name)) = ?', [$lastName]);
            })
            ->with('patient')
            ->first();

        if ($identity !== null) {
            if ($identity->patient !== null) {
                return $identity->patient;
            }

            // Student exists in official directory but has no Patient chart yet: create & link automatically
            $campus = strtolower($checkIn->campus ?: (auth()->user()?->campus ?: 'qc'));
            $initialNumber = app(\App\Services\DailyPatientNumberAllocator::class)
                ->nextNumber($campus, ClinicTime::today()->toDateString());

            $patient = Patient::create([
                'patient_number' => $initialNumber,
                'campus' => $campus,
                'first_name' => $identity->first_name,
                'middle_name' => $identity->middle_name ?: $checkIn->middle_name,
                'last_name' => $identity->last_name,
                'date_of_birth' => $identity->date_of_birth ?? $checkIn->date_of_birth,
                'phone' => $checkIn->phone,
                'email' => $checkIn->email,
                'status' => 'active',
            ]);

            $identity->forceFill(['patient_id' => $patient->id])->save();

            return $patient;
        }

        // 2. Match existing Patient record by exact First + Last name (case-insensitive)
        if ($firstName !== '' && $lastName !== '') {
            $nameMatch = Patient::query()
                ->whereRaw('LOWER(TRIM(first_name)) = ?', [$firstName])
                ->whereRaw('LOWER(TRIM(last_name)) = ?', [$lastName])
                ->when($checkIn->date_of_birth !== null, fn ($q) => $q->whereDate('date_of_birth', $checkIn->date_of_birth->toDateString()))
                ->orderBy('id')
                ->first();

            if ($nameMatch !== null) {
                return $nameMatch;
            }
        }

        if ($checkIn->existing_patient_number !== null) {
            return Patient::query()
                ->where('patient_number', $checkIn->existing_patient_number)
                ->first();
        }

        return null;
    }


    public function rejectCheckIn(int $checkInId, SecurityEventRecorder $events): void
    {
        $checkIn = PatientCheckIn::query()
            ->where('status', 'pending')
            ->find($checkInId);
        if (! $checkIn || (isset($checkIn->status) && strtolower((string) $checkIn->status) !== 'pending')) {
            $this->showReviewModal = false;
            $this->reviewCheckInId = null;
            $this->reviewData = [];
            $this->dispatch('wcc-notif-toast', title: 'Notification Already Handled', message: 'This check-in request has already been catered or rejected.');
            return;
        }

        $checkIn->forceFill([
            'status' => 'rejected',
            'reviewed_by_user_id' => auth()->id(),
            'reviewed_at' => now(),
        ])->save();
        $events->record(
            SecurityEvent::CHECK_IN_REJECTED,
            actor: auth()->user(),
            subject: (string) ($checkIn->patient_id ?? $checkIn->id),
            metadata: ['source' => 'check_in_rejected'],
        );

        $this->showReviewModal = false;
        $this->reviewCheckInId = null;
        $this->reviewData = [];
        session()->flash('status', 'Check-in request rejected.');
    }
    public ?int $editingCheckInId = null;
public array $editCardForm = [];

public function openEditHealthCard(int $checkInId): void
{
    $checkIn = (\App\Models\CheckIn::withoutGlobalScopes()->find($checkInId) ?? (function () {
            foreach (['showReviewModal', 'reviewingCheckInId', 'selectedCheckInId', 'activeCheckInId', 'showActionModal', 'confirmingAction'] as $prop) {
                if (property_exists($this, $prop)) {
                    $this->$prop = is_bool($this->$prop) ? false : null;
                }
            }
            $this->dispatch('wcc-notif-toast', title: 'Request Already Handled', message: 'This check-in request has already been catered or rejected.');
            throw new \Illuminate\Validation\ValidationException(\Illuminate\Support\Facades\Validator::make([], []));
        })());
    $this->editingCheckInId = $checkIn->id;

    $this->editCardForm = [
        'last_name' => $checkIn->last_name ?? '',
        'first_name' => $checkIn->first_name ?? '',
        'middle_name' => $checkIn->middle_name ?? '',
        'date_of_birth' => $checkIn->date_of_birth?->format('Y-m-d') ?? '',
        'age' => $checkIn->age ?? '',
        'gender' => $checkIn->gender ?? '',
        'civil_status' => $checkIn->civil_status ?? '',
        'strand_course' => $checkIn->strand_course ?? '',
        'phone' => $checkIn->phone ?? '',
        'address' => $checkIn->address ?? '',
        'emergency_contact_name' => $checkIn->emergency_contact_name ?? '',
        'emergency_contact_relationship' => $checkIn->emergency_contact_relationship ?? '',
        'emergency_contact_number' => $checkIn->emergency_contact_number ?? '',
        'family_history' => $checkIn->family_history ?? [],
        'personal_medical_history' => $checkIn->personal_medical_history ?? [],
        'social_history' => $checkIn->social_history ?? [],
        'laboratory_examinations' => $checkIn->laboratory_examinations ?? [],
        'immunization_record' => $checkIn->immunization_record ?? [],
    ];
}

public function saveHealthCard(): void
{
    if ($this->editingCheckInId === null) {
        return;
    }

    $validated = $this->validate([
        'editCardForm.last_name' => ['required', 'string', 'max:100'],
        'editCardForm.first_name' => ['required', 'string', 'max:100'],
        'editCardForm.middle_name' => ['nullable', 'string', 'max:100'],
        'editCardForm.date_of_birth' => ['nullable', 'date'],
        'editCardForm.age' => ['nullable', 'integer', 'min:1', 'max:120'],
        'editCardForm.gender' => ['nullable', 'in:Male,Female'],
        'editCardForm.civil_status' => ['nullable', 'in:Single,Married,Widowed'],
        'editCardForm.strand_course' => ['nullable', 'string', 'max:120'],
        'editCardForm.phone' => ['nullable', 'string', 'max:30'],
        'editCardForm.address' => ['nullable', 'string', 'max:255'],
        'editCardForm.emergency_contact_name' => ['nullable', 'string', 'max:150'],
        'editCardForm.emergency_contact_relationship' => ['nullable', 'string', 'max:80'],
        'editCardForm.emergency_contact_number' => ['nullable', 'string', 'max:30'],
        'editCardForm.family_history' => ['nullable', 'array'],
        'editCardForm.personal_medical_history' => ['nullable', 'array'],
        'editCardForm.social_history' => ['nullable', 'array'],
        'editCardForm.laboratory_examinations' => ['nullable', 'array'],
        'editCardForm.immunization_record' => ['nullable', 'array'],
    ]);

    $checkIn = (\App\Models\CheckIn::withoutGlobalScopes()->find($this->editingCheckInId) ?? (function () {
            foreach (['showReviewModal', 'reviewingCheckInId', 'selectedCheckInId', 'activeCheckInId', 'showActionModal', 'confirmingAction'] as $prop) {
                if (property_exists($this, $prop)) {
                    $this->$prop = is_bool($this->$prop) ? false : null;
                }
            }
            $this->dispatch('wcc-notif-toast', title: 'Request Already Handled', message: 'This check-in request has already been catered or rejected.');
            throw new \Illuminate\Validation\ValidationException(\Illuminate\Support\Facades\Validator::make([], []));
        })());
    $data = $validated['editCardForm'];
    $data['middle_name'] = filled($data['middle_name'] ?? null) ? trim($data['middle_name']) : null;

    $checkIn->update($data);

    $this->editingCheckInId = null;
    $this->editCardForm = [];
    session()->flash('status', "School Health Examination Card updated for {$checkIn->full_name}.");
}

public function closeEditHealthCard(): void
{
    $this->editingCheckInId = null;
    $this->editCardForm = [];
}

public function markTimeIn(int $checkInId): void
{
    $checkIn = (\App\Models\CheckIn::withoutGlobalScopes()->find($checkInId) ?? (function () {
            foreach (['showReviewModal', 'reviewingCheckInId', 'selectedCheckInId', 'activeCheckInId', 'showActionModal', 'confirmingAction'] as $prop) {
                if (property_exists($this, $prop)) {
                    $this->$prop = is_bool($this->$prop) ? false : null;
                }
            }
            $this->dispatch('wcc-notif-toast', title: 'Request Already Handled', message: 'This check-in request has already been catered or rejected.');
            throw new \Illuminate\Validation\ValidationException(\Illuminate\Support\Facades\Validator::make([], []));
        })());
    $checkIn->recordTimeIn();
    session()->flash('status', "Time In logged for {$checkIn->full_name} at " . now('Asia/Manila')->format('h:i A'));
    
}

public function markTimeOut(int $checkInId): void
{
    $checkIn = (\App\Models\CheckIn::withoutGlobalScopes()->find($checkInId) ?? (function () {
            foreach (['showReviewModal', 'reviewingCheckInId', 'selectedCheckInId', 'activeCheckInId', 'showActionModal', 'confirmingAction'] as $prop) {
                if (property_exists($this, $prop)) {
                    $this->$prop = is_bool($this->$prop) ? false : null;
                }
            }
            $this->dispatch('wcc-notif-toast', title: 'Request Already Handled', message: 'This check-in request has already been catered or rejected.');
            throw new \Illuminate\Validation\ValidationException(\Illuminate\Support\Facades\Validator::make([], []));
        })());

    if (is_null($checkIn->time_in_at)) {
        session()->flash('error', 'Record Time In first before Time Out.');
        return;
    }

    $checkIn->recordTimeOut();
    session()->flash('status', "Time Out logged for {$checkIn->full_name} at " . now('Asia/Manila')->format('h:i A'));
}
    public function render(): View
    {
        try {
        $predictor = app(WaitingTimePredictor::class);
        $nextPatient = ClinicTime::whereBusinessDate(
            PatientCheckIn::query()->where('status', 'registered'),
            'check_in_date',
        )
            ->orderBy('queue_number')
            ->first();

        if (trim($this->search) !== '') {
                $needle = mb_strtolower(trim($this->search));
                $matched = $this->checkInsQuery()->get()->filter(function ($ci) use ($needle) {
                    $haystack = mb_strtolower(implode(' ', array_filter([
                        (string) ($ci->first_name ?? ''),
                        (string) ($ci->middle_name ?? ''),
                        (string) ($ci->last_name ?? ''),
                        (string) ($ci->phone ?? ''),
                        (string) ($ci->email ?? ''),
                        (string) ($ci->symptom_summary ?? ''),
                        (string) ($ci->reason_for_visit ?? ''),
                    ])));
                    return str_contains($haystack, $needle);
                })->values();
                $page = \Illuminate\Pagination\Paginator::resolveCurrentPage();
                $perPage = 15;
                $checkIns = new \Illuminate\Pagination\LengthAwarePaginator(
                    $matched->forPage($page, $perPage)->values(),
                    $matched->count(),
                    $perPage,
                    $page,
                    ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath()]
                );
            } else {
                $checkIns = $this->checkInsQuery()->paginate(15);
            }
        $waitPredictions = $checkIns->getCollection()
            ->filter(fn (PatientCheckIn $checkIn): bool => $checkIn->status === 'registered')
            ->mapWithKeys(function (PatientCheckIn $checkIn) use ($predictor): array {
                try {
                    $prediction = $predictor->estimateRemainingWait($checkIn);
                } catch (\Throwable) {
                    $prediction = ['wait_minutes' => 10, 'people_ahead' => 0];
                }
                $estimatedFrom = $checkIn->requested_at?->isFuture() ? $checkIn->requested_at : ClinicTime::now();
                $prediction['estimated_at'] = $estimatedFrom->copy()->addMinutes($prediction['wait_minutes']);
                $prediction['people_ahead'] = $predictor->peopleAhead($checkIn);

                return [$checkIn->id => $prediction];
            });

        return view('livewire.check-ins', [
            'checkIns' => $checkIns,
            'waitPredictions' => $waitPredictions,
            'pendingCount' => PatientCheckIn::query()->where('status', 'pending')->count(),
            'todayQueueCount' => ClinicTime::whereBusinessDate(
                PatientCheckIn::query()->when(trim($this->search) !== '', function ($query) {
                $term = '%' . trim($this->search) . '%';
                $op = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $query->where(function ($sub) use ($term, $op) {
                    $sub->where('first_name', $op, $term)
                        ->orWhere('last_name', $op, $term)
                        ->orWhere('email', $op, $term)
                        ->orWhere('phone', $op, $term)
                        ->orWhere('reason_for_visit', $op, $term)
                        ->orWhere('symptom_summary', $op, $term);
                });
            })
            ->whereIn('status', ['registered', 'in_consultation']),
                'check_in_date',
            )
                ->count(),
            'nextPatient' => $nextPatient,
            'statusFilter' => $this->normalizedStatusFilter(),
        ]);
        } catch (\Throwable $e) {
            return view('livewire.check-ins', [
                'checkIns' => new \Illuminate\Pagination\LengthAwarePaginator([], 0, 15),
                'waitPredictions' => collect(),
                'pendingCount' => 0,
                'todayQueueCount' => 0,
                'nextPatient' => null,
                'statusFilter' => 'pending',
                'qrIsAntipolo' => strtoupper((string) (auth()->user()?->campus ?? 'QC')) === 'AC',
                'renderError' => $e->getMessage(),
            ]);
        }
    }

    private function checkInsQuery(): Builder
    {
        $statusFilter = $this->normalizedStatusFilter();

        return PatientCheckIn::query()
            ->with([
                'appointment:id,check_in_id,scheduled_at,status',
                'patient:id,patient_number,first_name,middle_name,last_name',
                'patient.identity',
                'possibleMatchPatient:id,patient_number,first_name,middle_name,last_name',
                'requestedPatient:id,patient_number,first_name,middle_name,last_name',
                'reviewedBy:id,name',
            ])
            ->when($statusFilter === 'queue', fn ($query) => ClinicTime::whereBusinessDate(
                $query->whereIn('status', ['registered', 'in_consultation']),
                'check_in_date',
            ))
            ->whereIn('status', $statusFilter === 'queue'
                ? ['registered', 'in_consultation']
                : [$statusFilter])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderBy('queue_number')
            ->orderByDesc('created_at');
    }

    private function normalizedStatusFilter(): string
    {
        return in_array($this->statusFilter, ['pending', 'scheduled', 'queue', 'rejected', 'cancelled'], true)
            ? $this->statusFilter
            : 'pending';
    }



    public function exception(\Throwable $e, $stopPropagation): void
    {
        \Illuminate\Support\Facades\Log::error('CheckIns Livewire error', ['msg' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
        session()->flash('status', 'Action failed: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
        $stopPropagation();
    }
}
