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
<link rel="icon" type="image/svg+xml" href="{{ asset('images/healthsyncai-favicon.png?v=8') }}">
<link rel="icon" type="image/png" href="{{ asset('images/healthsyncai-favicon.png?v=8') }}">
<link rel="apple-touch-icon" href="{{ asset('images/healthsyncai-favicon.png?v=8') }}">
        <title>{{ $pageLabel }} · HealthSyncAI</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <!-- Styles -->
        @livewireStyles
    </head>
    <body
        class="font-sans antialiased"
        x-data="{ mobileNavigationOpen: false }"
        @keydown.escape.window="mobileNavigationOpen = false"
    >
        <x-banner />

        <div class="min-h-screen bg-gray-100">
            @unless (request()->routeIs('dashboard'))
                @livewire('navigation-menu')
            @endunless

            <!-- Page Heading -->
            @if (isset($header))
                <header class="bg-white shadow">
                    <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endif

            <!-- Page Content -->
            <main>
                {{ $slot }}
            </main>
        </div>

        @stack('modals')

        @auth
            <livewire:user-presence />
        @endauth

        @livewireScripts

                      @auth
            @if (auth()->user()->hasWorkspaceAccess() && (auth()->user()->isClinicStaff() || auth()->user()->isAdmin()))
                <script>
                    (function () {
                        let lastClickKey = '';
                        let lastClickTime = 0;

                        document.addEventListener('click', function (e) {
                            const target = e.target.closest('button, a, [role="button"], [role="tab"], [wire\\:click], [\\@click], [x-on\\:click]');
                            if (!target || target.hasAttribute('data-no-track')) return;

                            const isSidebar = target.closest('aside, nav, .sidebar, [class*="sidebar"], [class*="navigation"]') !== null;
                            const actionType = isSidebar ? 'sidebar' : 'button';

                            let label = target.getAttribute('data-track-label')
                                || target.getAttribute('aria-label')
                                || target.getAttribute('title')
                                || target.innerText.trim().replace(/\s+/g, ' ');

                            if (!label) {
                                label = target.tagName === 'A' ? (target.getAttribute('href') || 'Link') : 'Icon Button';
                            }

                            if (label.length > 80) {
                                label = label.substring(0, 77) + '...';
                            }

                            // Prevent accidental double-firing on the exact same element within 300ms
                            const now = Date.now();
                            const clickKey = actionType + ':' + label + ':' + window.location.pathname;
                            if (clickKey === lastClickKey && (now - lastClickTime) < 300) return;
                            lastClickKey = clickKey;
                            lastClickTime = now;

                            const formData = new FormData();
                            formData.append('_token', document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}');
                            formData.append('action_type', actionType);
                            formData.append('element_label', label);
                            formData.append('page_url', window.location.pathname);

                            if (navigator.sendBeacon) {
                                navigator.sendBeacon("{{ route('workspace.track-click') }}", formData);
                            } else {
                                fetch("{{ route('workspace.track-click') }}", {
                                    method: 'POST',
                                    body: formData,
                                    keepalive: true
                                }).catch(() => {});
                            }
                        }, true);
                    })();
                </script>
            @endif
        @endauth

    @include('partials.click-tracker')
    @include('partials.workspace-ai-assistant')
    <x-wcc-confirm-modal />
</body>

</html>
