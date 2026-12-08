<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

class FailedLoginAttemptTracker
{
    private const DECAY_SECONDS = 86400;

    public function record(User $user): int
    {
        $key = $this->key($user);

        RateLimiter::hit($key, self::DECAY_SECONDS);

        return RateLimiter::attempts($key);
    }

    public function clear(User $user): void
    {
        RateLimiter::clear($this->key($user));
    }

    private function key(User $user): string
    {
        return 'staff-login-failures:'.hash('sha256', (string) $user->getAuthIdentifier());
    }
}
