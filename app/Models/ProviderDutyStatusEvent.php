<?php

namespace App\Models;

use App\Casts\ManilaDateTime;
use Database\Factories\ProviderDutyStatusEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProviderDutyStatusEvent extends Model
{
    /** @use HasFactory<ProviderDutyStatusEventFactory> */
    use HasFactory;

    public const SOURCE_PROVIDER = 'provider';

    public const SOURCE_STAFF_OVERRIDE = 'staff_override';

    public const SOURCE_EXPLICIT_LOGOUT = 'explicit_logout';

    protected $fillable = [
        'clinic_provider_id',
        'actor_user_id',
        'previous_status',
        'new_status',
        'source',
        'reason',
        'conflicting_appointments_count',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => ManilaDateTime::class,
            'updated_at' => ManilaDateTime::class,
            'conflicting_appointments_count' => 'integer',
        ];
    }

    public function clinicProvider(): BelongsTo
    {
        return $this->belongsTo(ClinicProvider::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function conflicts(): HasMany
    {
        return $this->hasMany(ProviderDutyConflict::class);
    }
}
