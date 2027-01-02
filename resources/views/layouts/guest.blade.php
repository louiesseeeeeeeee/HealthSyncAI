<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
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
        <link rel="icon" type="image/png" href="{{ asset('images/healthsyncai-favicon.png?v=8') }}">
        <link rel="apple-touch-icon" href="{{ asset('images/healthsyncai-favicon.png?v=8') }}">
        <title>{{ $pageLabel }} · HealthSyncAI</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://bunny.net">
        <link href="https://bunny.net" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <!-- Styles -->
        @livewireStyles
    </head>
    <body>
        <div class="font-sans text-gray-900 antialiased">
            {{ $slot }}
        </div>

        @livewireScripts
        <x-wcc-confirm-modal />
    </body>
</html>
