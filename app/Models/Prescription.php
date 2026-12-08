<?php

namespace App\Models;

use App\Casts\ManilaDateTime;
use Database\Factories\PrescriptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Prescription extends Model
{
    /** @use HasFactory<PrescriptionFactory> */
    use HasFactory;

    protected $fillable = [
        'patient_id',
        'appointment_id',
        'prescribed_by_user_id',
        'medication',
        'assessment',
        'intervention',
        'strength',
        'dosage',
        'route',
        'frequency',
        'duration',
        'instructions',
        'status',
        'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => ManilaDateTime::class,
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function prescribedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prescribed_by_user_id');
    }

    public function medicalSupplyDispenses(): HasMany
    {
        return $this->hasMany(MedicalSupplyDispense::class);
    }
}
