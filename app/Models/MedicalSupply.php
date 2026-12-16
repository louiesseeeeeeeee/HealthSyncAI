<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCampus;
use Database\Factories\MedicalSupplyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MedicalSupply extends Model
{
    use BelongsToCampus;
    /** @use HasFactory<MedicalSupplyFactory> */
    use HasFactory;

    public const CATEGORIES = [
        'Medicine',
        'First Aid Supply',
        'Disinfectant / Antiseptic',
        'PPE / Consumables',
        'Diagnostic / Equipment',
    ];

    public const UNITS = [
        'tablets',
        'capsules',
        'sachets',
        'bottles',
        'pads',
        'strips',
        'rolls',
        'sticks',
        'pieces',
        'packs',
    ];

    protected $fillable = [
        'name',
        'category',
        'sku',
        'unit',
        'reorder_level',
        'quantity_on_hand',
        'expiration_date',
        'notes',
        'is_active',
        'campus',
    ];

    protected function casts(): array
    {
        return [
            'reorder_level' => 'integer',
            'quantity_on_hand' => 'integer',
            'expiration_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(MedicalSupplyTransaction::class);
    }
}
