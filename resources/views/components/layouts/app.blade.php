<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @php
    $pageLabel = trim($__env->yieldContent('title'));
    if ($pageLabel === '') {
        $rName = request()->route()?->getName() ?? '';
        $pageLabel = match (true) {
            str_contains($rName, 'patient-visits') => 'Patient Visit Status',
            str_contains($rName, 'patient-check-in') => 'Patient Check-In',
            str_contains($rName, 'check-ins') => 'Check-In Submissions',
            str_contains($rName, 'appointments') => 'Appointments & Queue',
            str_contains($rName, 'dashboard') => 'Clinic Overview',
            str_contains($rName, 'supplies') => 'Medical Supplies',
            str_contains($rName, 'staff') => 'Staff Activity',
            str_contains($rName, 'login') => 'Sign In',
            default => ucwords(str_replace(['-', '.', '_'], ' ', trim(request()->path(), '/') ?: 'Clinic Portal')),
        };
    }
@endphp
<link rel="icon" type="image/svg+xml" href="{{ asset('images/healthsyncai-favicon.png?v=6') }}">
<link rel="icon" type="image/png" href="{{ asset('images/healthsyncai-favicon.png?v=6') }}">
<link rel="apple-touch-icon" href="{{ asset('images/healthsyncai-favicon.png?v=6') }}">
        <title>{{ $pageLabel }} · HealthSyncAI</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body
        x-data="{ mobileNavigationOpen: false }"
        @keydown.escape.window="mobileNavigationOpen = false"
    >
        {{ $slot }}

        @auth
            <livewire:user-presence />
        @endauth

        @livewireScripts
        @include('partials.workspace-ai-assistant')
    <x-wcc-confirm-modal />
</body>
</html>
