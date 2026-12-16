<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClinicHoursSetting extends Model
{
    protected $fillable = [
        'campus',
        'weekday_open',
        'weekday_start',
        'weekday_end',
        'saturday_open',
        'saturday_start',
        'saturday_end',
        'lunch_start',
        'lunch_end',
    ];

    protected $casts = [
        'weekday_open' => 'boolean',
        'saturday_open' => 'boolean',
    ];

    public static function forCampus(string $campus = 'qc'): self
    {
        $campus = strtolower($campus ?: 'qc');

        return self::firstOrCreate(
            ['campus' => $campus],
            [
                'weekday_open' => true,
                'weekday_start' => '08:00',
                'weekday_end' => '17:00',
                'saturday_open' => true,
                'saturday_start' => '08:00',
                'saturday_end' => '12:00',
                'lunch_start' => '12:00',
                'lunch_end' => '13:00',
            ]
        );
    }
}
