<?php

namespace App\Models;

use App\Casts\ManilaDateTime;
use Database\Factories\ProviderDutyConflictFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderDutyConflict extends Model
{
    /** @use HasFactory<ProviderDutyConflictFactory> */
    use HasFactory;

    protected $fillable = [
        'appointment_id',
        'clinic_provider_id',
        'provider_duty_status_event_id',
        'flagged_at',
        'reviewed_at',
        'reviewed_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'flagged_at' => ManilaDateTime::class,
            'reviewed_at' => ManilaDateTime::class,
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function clinicProvider(): BelongsTo
    {
        return $this->belongsTo(ClinicProvider::class);
    }

    public function dutyStatusEvent(): BelongsTo
    {
        return $this->belongsTo(ProviderDutyStatusEvent::class, 'provider_duty_status_event_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}
