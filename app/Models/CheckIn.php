<?php

namespace App\Models;


use App\Models\Concerns\BelongsToCampus;
use App\Casts\ManilaDateTime;
use Database\Factories\CheckInFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CheckIn extends Model
{
    
    use BelongsToCampus;
/** @use HasFactory<CheckInFactory> */
    use HasFactory;

           protected $fillable = [
        'email',
        // System & Queue / Appointment Metadata
        'patient_id',
        'possible_match_patient_id',
        'campus',
        'visit_type',
        'requested_at',
        'status',
        'check_in_date',
        'queue_number',
        'reviewed_by_user_id',
        'reviewed_at',
        'queue_registered_at',
        'called_at',
        'time_in_at',
        'time_out_at',
        'completed_at',
        'appointments_due_at_registration',
        'consultations_in_progress_at_registration',

        // Guided AI Intake Summary
        'symptom_concern',
        'symptom_summary',

        // WCC School Health Examination Card (QR-CDMC-020) — Exact Paper Fields
        'last_name',
        'first_name',
        'middle_name',
        'age',
        'gender',
        'civil_status',
        'date_of_birth',
        'strand_course',
        'address',
        'phone',
        'emergency_contact_name',
        'emergency_contact_relationship',
        'emergency_contact_number',
        'family_history',
        'personal_medical_history',
        'social_history',
        'laboratory_examinations',
        'immunization_record',
        'consent_given',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'age' => 'integer',
            'check_in_date' => 'date',
            'reviewed_at' => 'datetime',
            'queue_registered_at' => 'datetime',
            'called_at' => ManilaDateTime::class,
            'time_in_at' => ManilaDateTime::class,
            'time_out_at' => ManilaDateTime::class,
            'completed_at' => ManilaDateTime::class,
            'requested_at' => ManilaDateTime::class,
            'symptom_concern' => 'array',
            'family_history' => 'array',
            'personal_medical_history' => 'array',
            'social_history' => 'array',
            'laboratory_examinations' => 'array',
            'immunization_record' => 'array',
            'appointments_due_at_registration' => 'integer',
            'consultations_in_progress_at_registration' => 'integer',
            'consent_given' => 'boolean',
        ];
    }

    public function recordTimeIn(): void
    {
        if (is_null($this->time_in_at)) {
            $this->update([
                'time_in_at' => now('Asia/Manila'),
            ]);
        }
    }

    public function recordTimeOut(): void
    {
        if (! is_null($this->time_in_at) && is_null($this->time_out_at)) {
            $this->update([
                'time_out_at' => now('Asia/Manila'),
            ]);
        }
    }

  


    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function possibleMatchPatient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'possible_match_patient_id');
    }

    public static function linkPendingDuplicates(Patient $patient, ?int $exceptCheckInId = null): void
    {
        if ($patient->date_of_birth === null) {
            return;
        }

        $query = static::query()
            ->where('status', 'pending')
            ->whereNull('patient_id')
            ->whereNull('possible_match_patient_id')
            ->when($exceptCheckInId !== null, fn ($query) => $query->where('id', '!=', $exceptCheckInId))
            ->whereDate('date_of_birth', $patient->date_of_birth->toDateString())
            ->whereRaw('LOWER(TRIM(first_name)) = ?', [mb_strtolower(trim($patient->first_name))]);

        if (filled($patient->middle_name)) {
            $query->whereRaw('LOWER(TRIM(middle_name)) = ?', [mb_strtolower(trim($patient->middle_name))]);
        } else {
            $query->where(function ($query): void {
                $query->whereNull('middle_name')->orWhere('middle_name', '');
            });
        }

        $query
            ->whereRaw('LOWER(TRIM(last_name)) = ?', [mb_strtolower(trim($patient->last_name))])
            ->update(['possible_match_patient_id' => $patient->id]);
    }

    public function getFullNameAttribute(): string
    {
        return implode(' ', array_filter([
            trim((string) $this->first_name),
            trim((string) $this->middle_name),
            trim((string) $this->last_name),
        ], fn (string $name): bool => $name !== ''));
    }

    public function requestedPatient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'existing_patient_number', 'patient_number');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function appointment(): HasOne
    {
        return $this->hasOne(Appointment::class);
    }
}
