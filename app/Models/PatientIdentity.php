<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCampus;

use Database\Factories\PatientIdentityFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PatientIdentity extends Model
{
    /** @use HasFactory<PatientIdentityFactory> */
    use BelongsToCampus;
    use HasFactory;

    protected $fillable = [
        'identity_type',
        'school_id',
        'employee_id',
        'first_name',
        'middle_name',
        'last_name',
        'date_of_birth',
        'program',
        'year_level',
        'department',
        'position',
        'campus',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'identity_verified_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function identityVerifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'identity_verified_by_user_id');
    }

    public function requirements(): HasMany
    {
        return $this->hasMany(StudentRequirement::class);
    }

    public function requirementHistories(): HasMany
    {
        return $this->hasMany(StudentRequirementHistory::class);
    }
}
