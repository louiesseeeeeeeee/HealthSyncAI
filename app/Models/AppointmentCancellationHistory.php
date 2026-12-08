<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentCancellationHistory extends Model
{
    protected $fillable = [
        'appointment_id',
        'previous_scheduled_at',
        'cancelled_at',
        'cancelled_by_user_id',
        'source',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'previous_scheduled_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }
}
