<?php

namespace App\Models;

use Database\Factories\StudentRequirementHistoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentRequirementHistory extends Model
{
    /** @use HasFactory<StudentRequirementHistoryFactory> */
    use HasFactory;

    protected $fillable = [
        'student_requirement_id',
        'patient_identity_id',
        'requirement_name',
        'status',
        'assessment',
        'intervention',
        'follow_up_at',
        'recorded_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'follow_up_at' => 'date',
        ];
    }

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(StudentRequirement::class, 'student_requirement_id');
    }

    public function patientIdentity(): BelongsTo
    {
        return $this->belongsTo(PatientIdentity::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }
}
