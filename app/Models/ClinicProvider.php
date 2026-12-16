<?php

namespace App\Models;


use App\Models\Concerns\BelongsToCampus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClinicProvider extends Model
{
    
    use BelongsToCampus;

    public string $campusScopeRelation = 'user';
protected $fillable = [
        'is_present_in_clinic',
        'name',
        'provider_type',
        'is_active',
        'created_by_user_id',
        'user_id',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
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
}
