<?php

namespace App\Models;

use App\Casts\ManilaDateTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentRescheduleHistory extends Model
{
    protected $fillable = [
        'appointment_id',
        'previous_scheduled_at',
        'new_scheduled_at',
        'rescheduled_by_user_id',
        'initiated_by',
    ];

    protected function casts(): array
    {
        return [
            'previous_scheduled_at' => ManilaDateTime::class,
            'new_scheduled_at' => ManilaDateTime::class,
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function rescheduledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rescheduled_by_user_id');
    }
}
