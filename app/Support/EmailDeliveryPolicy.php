<?php

namespace App\Support;

class EmailDeliveryPolicy
{
    public static function isEnabled(?string $setting, ?string $environment): bool
    {
        if ($setting !== null && trim($setting) !== '') {
            return filter_var($setting, FILTER_VALIDATE_BOOLEAN);
        }

        return $environment === 'production';
    }
}
