<?php

namespace App\Models;

use Database\Factories\MedicalSupplyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MedicalSupply extends Model
{
    /** @use HasFactory<MedicalSupplyFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'sku',
        'unit',
        'reorder_level',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'reorder_level' => 'integer',
            'quantity_on_hand' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(MedicalSupplyTransaction::class);
    }
}
