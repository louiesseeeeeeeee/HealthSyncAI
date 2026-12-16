<?php

namespace App\Models;


use App\Models\Concerns\BelongsToCampus;
use Database\Factories\PatientReferralFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientReferral extends Model
{
    
    use BelongsToCampus;

    public string $campusScopeRelation = 'patient';
/** @use HasFactory<PatientReferralFactory> */
    use HasFactory;

    protected $fillable = [
        'patient_id',
        'referred_to',
        'specialty',
        'reason',
        'referred_at',
        'status',
        'notes',
        'recorded_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'referred_at' => 'date',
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
