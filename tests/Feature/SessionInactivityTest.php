<?php

use App\Http\Middleware\EnforceAuthenticatedInactivity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

it('signs out an authenticated user after ten minutes without activity', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['healthsync_last_activity_at' => now()->subMinutes(11)->timestamp])
        ->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', 'You were signed out after 10 minutes of inactivity. Please sign in again.');

    expect(Auth::guard('web')->guest())->toBeTrue();
});

it('refreshes the inactivity timestamp on authenticated requests before the timeout', function () {
    $user = User::factory()->create();
    $lastActivityAt = now()->subMinutes(9)->timestamp;

    $this->actingAs($user)
        ->withSession(['healthsync_last_activity_at' => $lastActivityAt])
        ->get(route('dashboard'))
        ->assertOk();

    expect(session('healthsync_last_activity_at'))->toBeGreaterThan($lastActivityAt);
    $this->assertAuthenticatedAs($user);
});

it('does not treat automatic Livewire polling as user activity', function () {
    $lastActivityAt = now()->subMinutes(5)->timestamp;
    $session = app('session.store');
    $session->put('healthsync_last_activity_at', $lastActivityAt);
    $request = Request::create('/livewire/update', 'POST', [
        'components' => [[
            'updates' => [],
            'calls' => [['method' => 'heartbeat', 'params' => []]],
        ]],
    ]);
    $route = new Route('POST', '/livewire/update', fn () => null);
    $route->name('livewire.update');
    $request->setRouteResolver(fn () => $route);
    $request->setUserResolver(fn () => User::factory()->make());
    $request->setLaravelSession($session);

    app(EnforceAuthenticatedInactivity::class)->handle(
        $request,
        fn () => new Response,
    );

    expect($session->get('healthsync_last_activity_at'))->toBe($lastActivityAt);
});

it('treats a Livewire action as user activity', function () {
    $lastActivityAt = now()->subMinutes(5)->timestamp;
    $session = app('session.store');
    $session->put('healthsync_last_activity_at', $lastActivityAt);
    $request = Request::create('/livewire/update', 'POST', [
        'components' => [[
            'updates' => [],
            'calls' => [['method' => 'saveUser', 'params' => []]],
        ]],
    ]);
    $route = new Route('POST', '/livewire/update', fn () => null);
    $route->name('livewire.update');
    $request->setRouteResolver(fn () => $route);
    $request->setUserResolver(fn () => User::factory()->make());
    $request->setLaravelSession($session);

    app(EnforceAuthenticatedInactivity::class)->handle(
        $request,
        fn () => new Response,
    );

    expect($session->get('healthsync_last_activity_at'))->toBeGreaterThan($lastActivityAt);
});
