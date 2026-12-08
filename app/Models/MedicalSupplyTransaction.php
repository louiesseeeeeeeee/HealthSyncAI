<?php

namespace App\Models;

use Database\Factories\MedicalSupplyTransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MedicalSupplyTransaction extends Model
{
    /** @use HasFactory<MedicalSupplyTransactionFactory> */
    use HasFactory;

    protected $fillable = [
        'medical_supply_id',
        'supply_name',
        'unit',
        'patient_id',
        'recorded_by_user_id',
        'dispense_id',
        'prescription_id',
        'reversal_of_transaction_id',
        'idempotency_key',
        'movement_type',
        'quantity',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    public function supply(): BelongsTo
    {
        return $this->belongsTo(MedicalSupply::class, 'medical_supply_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    public function dispense(): BelongsTo
    {
        return $this->belongsTo(MedicalSupplyDispense::class, 'dispense_id');
    }

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    public function reversedTransaction(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_transaction_id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_transaction_id');
    }
}
