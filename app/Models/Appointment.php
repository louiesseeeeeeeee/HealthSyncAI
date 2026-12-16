<?php

namespace App\Models;


use App\Models\Concerns\BelongsToCampus;
use App\Casts\ManilaDateTime;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Appointment extends Model
{
    
    use BelongsToCampus;
/** @use HasFactory<AppointmentFactory> */
    use HasFactory;

    protected $fillable = [
        'patient_id',
        'check_in_id',
        'clinic_provider_id',
        'physician_user_id',
        'appointment_code',
        'scheduled_at',
        'provider',
        'appointment_type',
        'status',
        'notes',
        'campus',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => ManilaDateTime::class,
            'reminder_sent_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function checkIn(): BelongsTo
    {
        return $this->belongsTo(CheckIn::class);
    }

    public function physician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'physician_user_id');
    }

    public function clinicProvider(): BelongsTo
    {
        return $this->belongsTo(ClinicProvider::class);
    }

    public function rescheduleHistories(): HasMany
    {
        return $this->hasMany(AppointmentRescheduleHistory::class);
    }

    public function cancellationHistories(): HasMany
    {
        return $this->hasMany(AppointmentCancellationHistory::class);
    }

    public function medicalRecords(): HasMany
    {
        return $this->hasMany(MedicalRecord::class);
    }

    public function labOrders(): HasMany
    {
        return $this->hasMany(LabOrder::class);
    }

    public static function generateCodeForPatient(?Patient $patient, ?string $fallbackName = null, ?string $fallbackStudentId = null): string
    {
        $rawSid = trim((string) ($patient?->identity?->school_id ?: $fallbackStudentId ?: ''));
        $cleanSid = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $rawSid));
        if ($cleanSid === '') {
            $rawPat = trim((string) ($patient?->patient_number ?: ''));
            $cleanSid = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $rawPat));
        }
        if ($cleanSid === '') {
            $cleanSid = now('Asia/Manila')->format('Ymd');
        }

        $nameParts = array_filter([
            trim((string) ($patient?->first_name ?? '')),
            trim((string) ($patient?->middle_name ?? '')),
            trim((string) ($patient?->last_name ?? '')),
        ]);
        $fullName = ! empty($nameParts) ? implode(' ', $nameParts) : trim((string) ($patient?->full_name ?: $fallbackName ?: 'PT'));
        $words = preg_split('/\s+/', $fullName) ?: [];
        $initials = '';
        foreach ($words as $w) {
            $cleanWord = preg_replace('/[^A-Za-z0-9]/', '', $w);
            if ($cleanWord !== '') {
                $initials .= strtoupper($cleanWord[0]);
            }
        }
        if ($initials === '') {
            $initials = 'PT';
        }

        $baseCode = "APT-{$cleanSid}-{$initials}";
        $candidate = $baseCode;
        $suffix = 2;
        while (static::withoutGlobalScopes()->where('appointment_code', $candidate)->exists()) {
            $candidate = "{$baseCode}-{$suffix}";
            $suffix++;
        }

        return $candidate;
    }

}
