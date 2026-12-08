<?php

namespace App\Models;

use App\Casts\ManilaDateTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class StudentAttendanceCorrectionHistory extends Model
{
    protected $fillable = [
        'student_clinic_attendance_id',
        'time_in_before',
        'time_out_before',
        'time_in_after',
        'time_out_after',
        'reason',
        'corrected_by_user_id',
        'corrected_at',
    ];

    protected function casts(): array
    {
        return [
            'time_in_before' => ManilaDateTime::class,
            'time_out_before' => ManilaDateTime::class,
            'time_in_after' => ManilaDateTime::class,
            'time_out_after' => ManilaDateTime::class,
            'corrected_at' => ManilaDateTime::class,
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Attendance correction history is append-only.'));
        static::deleting(fn () => throw new LogicException('Attendance correction history is append-only.'));
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(StudentClinicAttendance::class, 'student_clinic_attendance_id');
    }

    public function correctedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by_user_id');
    }
}
