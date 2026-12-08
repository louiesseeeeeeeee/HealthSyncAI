<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentMedicalScheduleReservation extends Model
{
    protected $fillable = [
        'student_profile_id',
        'clinic_provider_id',
        'student_medical_import_batch_id',
        'scheduled_at',
        'status',
        'assigned_by_user_id',
    ];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime'];
    }

    public function studentProfile(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class);
    }

    public function clinicProvider(): BelongsTo
    {
        return $this->belongsTo(ClinicProvider::class);
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(StudentMedicalImportBatch::class, 'student_medical_import_batch_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }
}
