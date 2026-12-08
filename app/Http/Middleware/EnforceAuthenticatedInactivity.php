<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceAuthenticatedInactivity
{
    private const IDLE_TIMEOUT_SECONDS = 600;

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null) {
            return $next($request);
        }

        $lastActivityAt = $request->session()->get('healthsync_last_activity_at');

        if (is_numeric($lastActivityAt)
            && now()->timestamp - (int) $lastActivityAt >= self::IDLE_TIMEOUT_SECONDS) {
            $request->attributes->set('healthsync.logout_reason', 'session_timeout');
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->with('status', 'You were signed out after 10 minutes of inactivity. Please sign in again.');
        }

        if (! $this->isBackgroundLivewirePoll($request)) {
            $request->session()->put('healthsync_last_activity_at', now()->timestamp);
        }

        return $next($request);
    }

    private function isBackgroundLivewirePoll(Request $request): bool
    {
        if (! $request->routeIs('livewire.update')) {
            return false;
        }

        $components = $request->input('components');
        if (! is_array($components) || $components === []) {
            return false;
        }

        foreach ($components as $component) {
            if (! is_array($component) || ! empty($component['updates'])) {
                return false;
            }

            $calls = $component['calls'] ?? [];
            if (! is_array($calls)) {
                return false;
            }

            foreach ($calls as $call) {
                if (! in_array($call['method'] ?? null, ['$refresh', 'heartbeat'], true)) {
                    return false;
                }
            }
        }

        return true;
    }
}
