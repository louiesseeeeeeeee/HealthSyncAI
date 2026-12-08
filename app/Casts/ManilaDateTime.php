<?php

namespace App\Casts;

use App\Support\ClinicTime;
use Carbon\Carbon;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;

class ManilaDateTime implements CastsAttributes, SerializesCastableAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value === null ? null : ClinicTime::parseAppointment($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null
            ? null
            : ClinicTime::formatAppointment($value, 'Y-m-d H:i:s');
    }

    public function serialize(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null
            ? null
            : ClinicTime::formatAppointment($value, 'Y-m-d H:i:s');
    }
}
