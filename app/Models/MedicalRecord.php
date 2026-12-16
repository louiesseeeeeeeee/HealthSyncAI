<?php

namespace App\Models;


use App\Models\Concerns\BelongsToCampus;
use App\Casts\ManilaDateTime;
use Database\Factories\MedicalRecordFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MedicalRecord extends Model
{
    
    use BelongsToCampus;

    public string $campusScopeRelation = 'patient';
/** @use HasFactory<MedicalRecordFactory> */
    use HasFactory;

    protected $fillable = [
        'patient_id',
        'appointment_id',
        'record_number',
        'title',
        'provider',
        'recorded_at',
        'subjective',
        'objective',
        'assessment',
        'plan',
    ];

    protected function casts(): array
    {
        return [
            'recorded_at' => ManilaDateTime::class,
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

    public function labOrders(): HasMany
    {
        return $this->hasMany(LabOrder::class);
    }
}
