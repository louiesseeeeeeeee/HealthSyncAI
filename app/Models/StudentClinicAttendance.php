<?php

namespace App\Models;

use App\Casts\ManilaDateTime;
use Database\Factories\StudentClinicAttendanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentClinicAttendance extends Model
{
    /** @use HasFactory<StudentClinicAttendanceFactory> */
    use HasFactory;

    public const VISIT_APPOINTMENT = 'appointment';

    public const VISIT_WALK_IN = 'walk_in';

    protected $fillable = [
        'patient_id',
        'appointment_id',
        'visit_type',
        'time_in_at',
        'time_in_by_user_id',
        'time_out_at',
        'time_out_by_user_id',
        'time_in_corrected_at',
        'time_out_corrected_at',
        'correction_reason',
        'corrected_by_user_id',
        'corrected_at',
    ];

    protected function casts(): array
    {
        return [
            'time_in_at' => ManilaDateTime::class,
            'time_out_at' => ManilaDateTime::class,
            'time_in_corrected_at' => ManilaDateTime::class,
            'time_out_corrected_at' => ManilaDateTime::class,
            'corrected_at' => ManilaDateTime::class,
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function timeInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'time_in_by_user_id');
    }

    public function timeOutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'time_out_by_user_id');
    }

    public function correctedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by_user_id');
    }

    public function correctionHistories(): HasMany
    {
        return $this->hasMany(StudentAttendanceCorrectionHistory::class)
            ->orderBy('corrected_at')
            ->orderBy('id');
    }
}
