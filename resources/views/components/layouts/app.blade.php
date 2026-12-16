<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <link rel="icon" type="image/png" href="{{ asset('images/world-citi-colleges-favicon.png') }}">

        <title>{{ $title ?? config('app.name', 'Laravel') }}</title>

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
