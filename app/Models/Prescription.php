<?php

namespace App\Models;


use App\Models\Concerns\BelongsToCampus;
use App\Casts\ManilaDateTime;
use Database\Factories\PrescriptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Prescription extends Model
{
    
    use BelongsToCampus;

    public string $campusScopeRelation = 'patient';
/** @use HasFactory<PrescriptionFactory> */
    use HasFactory;

    protected $fillable = [
        'patient_id',
        'appointment_id',
        'prescribed_by_user_id',
        'medication',
        'assessment',
        'intervention',
        'handed_supplies',
        'handed_supplies',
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
            'handed_supplies' => 'array',
            'handed_supplies' => 'array',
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
}
