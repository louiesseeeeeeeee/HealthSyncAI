<?php

namespace App\Models;

use App\Casts\ManilaDateTime;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClinicProvider extends Model
{
    public const DUTY_ON_DUTY = 'on_duty';

    public const DUTY_ON_BREAK = 'on_break';

    public const DUTY_LUNCH_BREAK = 'lunch_break';

    public const DUTY_UNAVAILABLE = 'unavailable';

    public const DUTY_LOGGED_OUT = 'logged_out';

    public const DUTY_STATUSES = [
        self::DUTY_ON_DUTY,
        self::DUTY_ON_BREAK,
        self::DUTY_LUNCH_BREAK,
        self::DUTY_UNAVAILABLE,
        self::DUTY_LOGGED_OUT,
    ];

    use HasFactory;

    protected $attributes = [
        'duty_status' => self::DUTY_UNAVAILABLE,
    ];

    protected $fillable = [
        'name',
        'provider_type',
        'is_active',
        'created_by_user_id',
        'user_id',
        'duty_status',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'duty_status_changed_at' => ManilaDateTime::class,
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ProviderSchedule::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function scheduleReservations(): HasMany
    {
        return $this->hasMany(StudentMedicalScheduleReservation::class);
    }

    public function dutyStatusEvents(): HasMany
    {
        return $this->hasMany(ProviderDutyStatusEvent::class);
    }

    public function dutyConflicts(): HasMany
    {
        return $this->hasMany(ProviderDutyConflict::class);
    }

    public function dutyStatusLabel(): string
    {
        return match ($this->duty_status) {
            self::DUTY_ON_DUTY => 'On Duty / Available',
            self::DUTY_ON_BREAK => 'On Break',
            self::DUTY_LUNCH_BREAK => 'Lunch Break',
            self::DUTY_LOGGED_OUT => 'Logged Out',
            default => 'Unavailable',
        };
    }
}
