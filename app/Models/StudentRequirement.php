<?php

namespace App\Models;


use App\Models\Concerns\BelongsToCampus;
use Database\Factories\StudentRequirementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentRequirement extends Model
{
    
    use BelongsToCampus;

    public string $campusScopeRelation = 'patientIdentity';
/** @use HasFactory<StudentRequirementFactory> */
    use HasFactory;

    protected $fillable = [
        'patient_identity_id',
        'requirement_name',
        'status',
        'assessment',
        'intervention',
        'follow_up_at',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'follow_up_at' => 'date',
        ];
    }

    public function patientIdentity(): BelongsTo
    {
        return $this->belongsTo(PatientIdentity::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(StudentRequirementHistory::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}
