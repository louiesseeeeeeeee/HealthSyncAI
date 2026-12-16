<?php

namespace App\Models;


use App\Models\Concerns\BelongsToCampus;
use App\Casts\ManilaDateTime;
use Database\Factories\PatientConsentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientConsent extends Model
{
    
    use BelongsToCampus;

    public string $campusScopeRelation = 'patient';
/** @use HasFactory<PatientConsentFactory> */
    use HasFactory;

    protected $fillable = [
        'patient_id',
        'consent_type',
        'form_version',
        'status',
        'recorded_at',
        'recorded_by_user_id',
        'notes',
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

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }
}
