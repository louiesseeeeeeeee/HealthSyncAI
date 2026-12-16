<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrackUserActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        if (auth()->check()) {
            $user = auth()->user();

            try {
                if ($user->last_seen_at === null || $user->last_seen_at->lt(now()->subMinute())) {
                    $user->forceFill(['last_seen_at' => now()])->saveQuietly();
                }
            } catch (\Throwable) {
                // Ignore if last_seen_at column is still reconciling
            }
        }

        return $next($request);
    }
}
