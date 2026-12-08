<?php

namespace App\Livewire;

use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\PatientIdentity;
use App\Models\SecurityEvent;
use App\Models\StudentClinicAttendance;
use App\Models\StudentRequirement;
use App\Services\SecurityEventRecorder;
use App\Support\ClinicTime;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class StudentClinicRecords extends Component
{
    private const STATUSES = [
        'pending',
        'submitted',
        'verified',
        'not_applicable',
    ];

    use AuthorizesClinicStaff;

    #[Locked]
    public int $patientId = 0;

    #[Locked]
    public int $patientIdentityId = 0;

    #[Locked]
    public ?int $editingRequirementId = null;

    public bool $showForm = false;

    public string $requirementName = '';

    public string $status = 'pending';

    public string $assessment = '';

    public string $intervention = '';

    public string $followUpAt = '';

    public bool $showAttendanceForm = false;

    public string $attendanceVisitType = StudentClinicAttendance::VISIT_WALK_IN;

    public ?int $attendanceAppointmentId = null;

    public ?int $correctionAttendanceId = null;

    public string $correctionTimeIn = '';

    public string $correctionTimeOut = '';

    public string $correctionReason = '';

    public function mount(Patient $patient): void
    {
        $identity = $patient->identity()
            ->where('identity_type', 'student')
            ->whereNotNull('identity_verified_at')
            ->firstOrFail();

        $this->patientId = $patient->id;
        $this->patientIdentityId = $identity->id;
    }

    public function openForm(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function editRequirement(int $requirementId): void
    {
        $requirement = $this->verifiedStudentIdentity()
            ->requirements()
            ->findOrFail($requirementId);

        $this->resetForm();
        $this->editingRequirementId = $requirement->id;
        $this->requirementName = $requirement->requirement_name;
        $this->status = $requirement->status;
        $this->assessment = $requirement->assessment ?? '';
        $this->intervention = $requirement->intervention ?? '';
        $this->followUpAt = $requirement->follow_up_at?->toDateString() ?? '';
        $this->showForm = true;
    }

    public function saveRequirement(SecurityEventRecorder $events): void
    {
        $this->requirementName = trim($this->requirementName);
        $this->assessment = trim($this->assessment);
        $this->intervention = trim($this->intervention);

        $validated = $this->validate([
            'requirementName' => [
                'required',
                'string',
                'max:150',
                Rule::unique('student_requirements', 'requirement_name')
                    ->where(fn (QueryBuilder $query) => $query->where('patient_identity_id', $this->patientIdentityId))
                    ->ignore($this->editingRequirementId),
            ],
            'status' => ['required', Rule::in(self::STATUSES)],
            'assessment' => ['nullable', 'string', 'max:5000'],
            'intervention' => ['nullable', 'string', 'max:5000'],
            'followUpAt' => ['nullable', 'date'],
        ]);

        $wasChanged = DB::transaction(function () use ($validated, $events): bool {
            $identity = $this->verifiedStudentIdentity(forUpdate: true);
            $attributes = [
                'requirement_name' => $validated['requirementName'],
                'status' => $validated['status'],
                'assessment' => $validated['assessment'] ?: null,
                'intervention' => $validated['intervention'] ?: null,
                'follow_up_at' => $validated['followUpAt'] ?: null,
            ];

            if ($this->editingRequirementId === null) {
                $requirement = $identity->requirements()->create([
                    ...$attributes,
                    'created_by_user_id' => auth()->id(),
                    'updated_by_user_id' => auth()->id(),
                ]);
                $this->recordHistory($requirement);
                $this->recordActivity($events);

                return true;
            }

            $requirement = $identity->requirements()
                ->lockForUpdate()
                ->findOrFail($this->editingRequirementId);
            $requirement->fill($attributes);

            if (! $requirement->isDirty([
                'requirement_name',
                'status',
                'assessment',
                'intervention',
                'follow_up_at',
            ])) {
                return false;
            }

            $requirement->forceFill(['updated_by_user_id' => auth()->id()])->save();
            $this->recordHistory($requirement);
            $this->recordActivity($events);

            return true;
        });

        session()->flash(
            'status',
            $wasChanged
                ? ($this->editingRequirementId === null
                    ? 'Requirement was added and its first history entry was recorded.'
                    : 'Requirement updated. Its previous assessment and intervention remain in history.')
                : 'No requirement changes were detected; no duplicate history entry was added.',
        );

        $this->resetForm();
    }

    public function cancelForm(): void
    {
        $this->resetForm();
    }

    public function openAttendanceForm(): void
    {
        if ($this->openAttendance() !== null) {
            $this->addError('attendance', 'This student already has an open clinic attendance record.');

            return;
        }

        $this->reset('attendanceVisitType', 'attendanceAppointmentId');
        $this->attendanceVisitType = StudentClinicAttendance::VISIT_WALK_IN;
        $this->showAttendanceForm = true;
        $this->resetValidation();
    }

    public function cancelAttendanceForm(): void
    {
        $this->showAttendanceForm = false;
        $this->reset('attendanceVisitType', 'attendanceAppointmentId');
        $this->attendanceVisitType = StudentClinicAttendance::VISIT_WALK_IN;
        $this->resetValidation();
    }

    public function timeInStudent(): void
    {
        $validated = $this->validate([
            'attendanceVisitType' => [
                'required',
                Rule::in([
                    StudentClinicAttendance::VISIT_APPOINTMENT,
                    StudentClinicAttendance::VISIT_WALK_IN,
                ]),
            ],
            'attendanceAppointmentId' => ['nullable', 'integer', 'exists:appointments,id'],
        ]);
        $visitType = $validated['attendanceVisitType'];
        $appointmentId = $validated['attendanceAppointmentId'] ?? null;

        if (($visitType === StudentClinicAttendance::VISIT_APPOINTMENT && $appointmentId === null)
            || ($visitType === StudentClinicAttendance::VISIT_WALK_IN && $appointmentId !== null)) {
            throw ValidationException::withMessages([
                'attendanceAppointmentId' => 'Choose an appointment for appointment attendance, or leave it blank for a walk-in.',
            ]);
        }

        DB::transaction(function () use ($visitType, $appointmentId): void {
            Patient::query()->lockForUpdate()->findOrFail($this->patientId);
            $identity = $this->verifiedStudentIdentity(forUpdate: true);

            $openAttendanceExists = StudentClinicAttendance::query()
                ->where('patient_id', $this->patientId)
                ->whereNull('time_out_at')
                ->lockForUpdate()
                ->exists();

            if ($openAttendanceExists) {
                throw ValidationException::withMessages([
                    'attendance' => 'This student already has an open clinic attendance record.',
                ]);
            }

            if ($visitType === StudentClinicAttendance::VISIT_APPOINTMENT) {
                $appointment = Appointment::query()
                    ->whereKey($appointmentId)
                    ->where('patient_id', $this->patientId)
                    ->whereDate('scheduled_at', ClinicTime::today()->toDateString())
                    ->whereIn('status', ['pending', 'scheduled', 'in_progress'])
                    ->lockForUpdate()
                    ->first();

                if ($appointment === null) {
                    throw ValidationException::withMessages([
                        'attendanceAppointmentId' => 'Choose an active appointment for this student on today’s clinic date.',
                    ]);
                }
            }

            StudentClinicAttendance::query()->create([
                'patient_id' => $this->patientId,
                'appointment_id' => $appointmentId,
                'visit_type' => $visitType,
                'time_in_at' => ClinicTime::now(),
                'time_in_by_user_id' => auth()->id(),
            ]);
        }, 5);

        $this->showAttendanceForm = false;
        $this->reset('attendanceAppointmentId');
        session()->flash('status', 'Student arrival recorded with the actual clinic time-in timestamp.');
    }

    public function timeOutStudent(): void
    {
        DB::transaction(function (): void {
            Patient::query()->lockForUpdate()->findOrFail($this->patientId);
            $this->verifiedStudentIdentity(forUpdate: true);
            $attendance = StudentClinicAttendance::query()
                ->where('patient_id', $this->patientId)
                ->whereNull('time_out_at')
                ->lockForUpdate()
                ->first();

            if ($attendance === null) {
                throw ValidationException::withMessages([
                    'attendance' => 'There is no open attendance record to time out.',
                ]);
            }

            $attendance->forceFill([
                'time_out_at' => ClinicTime::now(),
                'time_out_by_user_id' => auth()->id(),
            ])->save();
        }, 5);

        session()->flash('status', 'Student departure recorded with the actual clinic time-out timestamp.');
    }

    public function openAttendanceCorrection(int $attendanceId): void
    {
        $attendance = StudentClinicAttendance::query()
            ->whereKey($attendanceId)
            ->where('patient_id', $this->patientId)
            ->firstOrFail();

        $effectiveTimeIn = $attendance->time_in_corrected_at ?? $attendance->time_in_at;
        $effectiveTimeOut = $attendance->time_out_corrected_at ?? $attendance->time_out_at;
        $this->correctionAttendanceId = $attendance->id;
        $this->correctionTimeIn = $effectiveTimeIn?->format('Y-m-d\TH:i') ?? '';
        $this->correctionTimeOut = $effectiveTimeOut?->format('Y-m-d\TH:i') ?? '';
        $this->correctionReason = '';
        $this->resetValidation();
    }

    public function cancelAttendanceCorrection(): void
    {
        $this->reset('correctionAttendanceId', 'correctionTimeIn', 'correctionTimeOut', 'correctionReason');
        $this->resetValidation();
    }

    public function saveAttendanceCorrection(): void
    {
        $validated = $this->validate([
            'correctionAttendanceId' => ['required', 'integer', 'exists:student_clinic_attendances,id'],
            'correctionTimeIn' => ['required', 'date_format:Y-m-d\TH:i'],
            'correctionTimeOut' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'correctionReason' => ['required', 'string', 'max:1000'],
        ]);
        $timeIn = ClinicTime::parseAppointment($validated['correctionTimeIn']);
        $timeOut = filled($validated['correctionTimeOut'])
            ? ClinicTime::parseAppointment($validated['correctionTimeOut'])
            : null;

        if ($timeOut !== null && $timeOut->lessThan($timeIn)) {
            throw ValidationException::withMessages([
                'correctionTimeOut' => 'The corrected time-out cannot be earlier than the corrected time-in.',
            ]);
        }

        DB::transaction(function () use ($validated, $timeIn, $timeOut): void {
            $attendance = StudentClinicAttendance::query()
                ->whereKey($validated['correctionAttendanceId'])
                ->where('patient_id', $this->patientId)
                ->lockForUpdate()
                ->firstOrFail();
            $timeInBefore = $attendance->time_in_corrected_at ?? $attendance->time_in_at;
            $timeOutBefore = $attendance->time_out_corrected_at ?? $attendance->time_out_at;
            $correctedAt = ClinicTime::now();

            $attendance->correctionHistories()->create([
                'time_in_before' => $timeInBefore,
                'time_out_before' => $timeOutBefore,
                'time_in_after' => $timeIn,
                'time_out_after' => $timeOut,
                'reason' => trim($validated['correctionReason']),
                'corrected_by_user_id' => auth()->id(),
                'corrected_at' => $correctedAt,
            ]);

            $attendance->forceFill([
                'time_in_corrected_at' => $timeIn,
                'time_out_corrected_at' => $timeOut,
                'correction_reason' => trim($validated['correctionReason']),
                'corrected_by_user_id' => auth()->id(),
                'corrected_at' => $correctedAt,
            ])->save();
        }, 5);

        $this->cancelAttendanceCorrection();
        session()->flash('status', 'Attendance timestamps were corrected; the original timestamps and correction reason are preserved.');
    }

    public function render(): View
    {
        $identity = $this->verifiedStudentIdentity();
        $patient = Patient::query()
            ->with('identity:id,patient_id,identity_type,school_id,employee_id,identity_verified_at')
            ->findOrFail($this->patientId);
        $requirements = $identity->requirements()
            ->with([
                'createdBy:id,name',
                'updatedBy:id,name',
                'histories' => fn (HasMany $query) => $query
                    ->with('recordedBy:id,name')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id'),
            ])
            ->orderBy('requirement_name')
            ->orderBy('id')
            ->get();

        return view('livewire.student-clinic-records', [
            'patient' => $patient,
            'identity' => $identity,
            'requirements' => $requirements,
            'statuses' => self::STATUSES,
            'openAttendance' => $this->openAttendance(),
            'attendanceHistory' => StudentClinicAttendance::query()
                ->where('patient_id', $this->patientId)
                ->with([
                    'appointment:id,appointment_code,scheduled_at',
                    'timeInBy:id,name',
                    'timeOutBy:id,name',
                    'correctedBy:id,name',
                    'correctionHistories.correctedBy:id,name',
                ])
                ->orderByDesc('time_in_at')
                ->orderByDesc('id')
                ->limit(50)
                ->get(),
            'todayAppointments' => $this->showAttendanceForm
                ? ClinicTime::whereBusinessDate(
                    Appointment::query()
                        ->where('patient_id', $this->patientId)
                        ->whereIn('status', ['pending', 'scheduled', 'in_progress']),
                    'scheduled_at',
                )
                    ->orderBy('scheduled_at')
                    ->get(['id', 'appointment_code', 'scheduled_at', 'appointment_type', 'status'])
                : collect(),
        ]);
    }

    private function openAttendance(): ?StudentClinicAttendance
    {
        return StudentClinicAttendance::query()
            ->where('patient_id', $this->patientId)
            ->whereNull('time_out_at')
            ->with([
                'appointment:id,appointment_code,scheduled_at',
                'timeInBy:id,name',
            ])
            ->orderByDesc('time_in_at')
            ->first();
    }

    private function verifiedStudentIdentity(bool $forUpdate = false): PatientIdentity
    {
        $query = PatientIdentity::query()
            ->whereKey($this->patientIdentityId)
            ->where('patient_id', $this->patientId)
            ->where('identity_type', 'student')
            ->whereNotNull('identity_verified_at');

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    private function recordHistory(StudentRequirement $requirement): void
    {
        $requirement->histories()->create([
            'patient_identity_id' => $this->patientIdentityId,
            'requirement_name' => $requirement->requirement_name,
            'status' => $requirement->status,
            'assessment' => $requirement->assessment,
            'intervention' => $requirement->intervention,
            'follow_up_at' => $requirement->follow_up_at?->toDateString(),
            'recorded_by_user_id' => auth()->id(),
        ]);
    }

    private function recordActivity(SecurityEventRecorder $events): void
    {
        $events->record(
            SecurityEvent::STUDENT_REQUIREMENT_UPDATED,
            actor: auth()->user(),
            subject: (string) $this->patientIdentityId,
            metadata: ['source' => 'student_clinic_records'],
        );
    }

    private function resetForm(): void
    {
        $this->reset(
            'editingRequirementId',
            'requirementName',
            'status',
            'assessment',
            'intervention',
            'followUpAt',
        );
        $this->status = 'pending';
        $this->showForm = false;
        $this->resetValidation();
    }
}
