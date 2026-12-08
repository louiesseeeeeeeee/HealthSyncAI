<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentMedicalImportBatch extends Model
{
    public function scheduleReservations(): HasMany
    {
        return $this->hasMany(StudentMedicalScheduleReservation::class);
    }
}
