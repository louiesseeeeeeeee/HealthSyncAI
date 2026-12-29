<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

class SecurityEventRecorder
{
    public static function record(string $event, array $context = [], mixed $user = null): void
    {
        try {
            $userId = is_object($user) ? ($user->id ?? null) : (is_numeric($user) ? (int) $user : auth()->id());
            Log::info('SecurityEvent: ' . $event, array_merge(['user_id' => $userId], $context));
        } catch (\Throwable) {
            // Non-blocking audit log
        }
    }

    public static function __callStatic(string $name, array $arguments): void
    {
        try {
            Log::info('SecurityEvent.' . $name, ['args' => $arguments]);
        } catch (\Throwable) {
            // Non-blocking audit log
        }
    }

    public function __call(string $name, array $arguments): void
    {
        self::__callStatic($name, $arguments);
    }
}
