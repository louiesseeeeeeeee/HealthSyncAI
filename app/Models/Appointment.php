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
}
