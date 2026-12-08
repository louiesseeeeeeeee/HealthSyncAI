<?php

namespace App\Models;

use App\Casts\ManilaDateTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MedicalSupplyDispense extends Model
{
    protected $fillable = [
        'patient_id',
        'patient_number',
        'patient_name',
        'prescription_id',
        'dispensed_by_user_id',
        'dispensed_by_name',
        'reversal_of_dispense_id',
        'idempotency_key',
        'notes',
        'dispensed_at',
    ];

    protected function casts(): array
    {
        return [
            'dispensed_at' => ManilaDateTime::class,
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    public function dispensedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispensed_by_user_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(MedicalSupplyTransaction::class, 'dispense_id');
    }

    public function reversedDispense(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_dispense_id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_dispense_id');
    }
}
