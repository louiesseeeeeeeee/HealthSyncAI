<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentProfile extends Model
{
    public const VERIFICATION_PENDING = 'pending';

    public const VERIFICATION_VERIFIED = 'verified';

    protected $fillable = [
        'user_id',
        'school_id',
        'first_name',
        'middle_name',
        'last_name',
        'program',
        'year_level',
        'section',
        'verification_status',
        'verified_by_user_id',
        'verified_at',
        'verification_source',
        'verification_note',
        'is_active',
        'deactivated_at',
        'deactivated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }

    public function deactivatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deactivated_by_user_id');
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public function scheduleReservations(): HasMany
    {
        return $this->hasMany(StudentMedicalScheduleReservation::class);
    }
}
