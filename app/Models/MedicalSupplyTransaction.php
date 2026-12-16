<?php

namespace App\Models;


use App\Models\Concerns\BelongsToCampus;
use Database\Factories\MedicalSupplyTransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicalSupplyTransaction extends Model
{
    
    use BelongsToCampus;

    public string $campusScopeRelation = 'supply';
/** @use HasFactory<MedicalSupplyTransactionFactory> */
    use HasFactory;

    protected $fillable = [
        'medical_supply_id',
        'patient_id',
        'recorded_by_user_id',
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
}
