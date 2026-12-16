@php
    $user = auth()->user();

    $sidebar = match (true) {
        $user->isSuperAdmin() => [
            'ariaLabel' => 'Super Admin navigation',
            'workspace' => 'SYSTEM OVERSIGHT',
            'subtitle' => 'System Oversight',
            'description' => 'Super Admin',
            'navigation' => [
                [
                    'label' => 'System overview',
                    'icon' => '▦',
                    'route' => 'super-admin.dashboard',
                    'active' => 'dashboard',
                ],
                [
                    'heading' => 'Access management',
                    'active' => ['accounts'],
                    'items' => [
                        ['label' => 'Accounts & roles', 'icon' => '▤', 'route' => 'super-admin.accounts', 'active' => 'accounts'],
                    ],
                ],
                [
                    'heading' => 'System operations',
                    'active' => ['monitoring', 'security'],
                    'items' => [
                        ['label' => 'System monitoring', 'icon' => '▧', 'route' => 'super-admin.monitoring', 'active' => 'monitoring'],
                        ['label' => 'Security center', 'icon' => '◆', 'route' => 'super-admin.security', 'active' => 'security'],
                    ],
                ],
            ],
        ],
        ($user->isPhysician() || $user->role === 'dentist') => [
        'ariaLabel' => 'Physician navigation',
        'workspace' => 'CLINICAL WORKSPACE',
        'subtitle' => 'Physician / Dentist',
        'description' => 'Assigned clinical care',
        'navigation' => [
            [
                'label' => 'Overview',
                'icon' => 'm',
                'route' => 'dashboard',
                'active' => 'dashboard',
            ],
            [
                'heading' => 'Patient care',
                'active' => ['physician.consultations', 'patients', 'medical-records'],
                'items' => [
                    ['label' => 'Assigned consultations', 'icon' => 'm', 'route' => 'physician.consultations', 'active' => 'physician.consultations'],
                    ['label' => 'Patient records', 'icon' => 's', 'route' => 'patients', 'active' => 'patients'],
                ['label' => 'Medical records', 'icon' => 'm', 'route' => 'medical-records', 'active' => 'medical-records'],
                ],
            ],
        ],
    ],
    $user->isAdmin() => [
            'ariaLabel' => 'Admin navigation',
            'workspace' => 'ADMIN WORKSPACE',
            'subtitle' => 'Clinical Workflow',
            'description' => 'Health Information System',
            'navigation' => [
                [
                    'label' => 'Clinic overview',
                    'icon' => '▦',
                    'route' => 'dashboard',
                    'active' => 'dashboard',
                ],
                [
                    'heading' => 'Administration',
                    'active' => ['identity-tracker', 'provider-schedules'],
                    'items' => [
                        ['label' => 'Provider schedules', 'icon' => '◫', 'route' => 'provider-schedules', 'active' => 'provider-schedules'],
                        ['label' => 'Student identities', 'icon' => '♙', 'route' => 'patient-identities', 'active' => 'identity-tracker'],
                    ],
                ],
                [
                    'heading' => 'Clinic operations',
                    'active' => ['check-ins', 'appointments', 'medical-supplies'],
                    'items' => [
                        ['label' => 'Patient check-in', 'icon' => '↪', 'route' => 'check-ins.index', 'active' => 'check-ins'],
                        ['label' => 'Appointments & queue', 'icon' => '▣', 'route' => 'appointments', 'active' => 'appointments'],
                        ['label' => 'Medical supplies', 'icon' => '▧', 'route' => 'medical-supplies', 'active' => 'medical-supplies'],
                    ],
                ],
                [
                    'heading' => 'Patient care',
                    'active' => ['patients', 'medical-records', 'prescriptions'],
                    'items' => [
                        ['label' => 'Patient records', 'icon' => '♙', 'route' => 'patients', 'active' => 'patients'],
                        ['label' => 'Medical records', 'icon' => '▤', 'route' => 'medical-records', 'active' => 'medical-records'],
                        ['label' => 'Prescription records', 'icon' => 'Rx', 'route' => 'prescriptions', 'active' => 'prescriptions'],
                    ],
                ],
                [
                    'label' => 'Staff activity',
                    'icon' => '≡',
                    'route' => 'activity',
                    'active' => 'activity',
                ],
            ],
        ],
        default => [
            'ariaLabel' => 'Clinic navigation',
            'workspace' => 'CLINIC WORKSPACE',
            'subtitle' => 'Clinical Workflow',
            'description' => 'Health Information System',
            'navigation' => [
                [
                    'label' => 'Overview',
                    'icon' => '▦',
                    'route' => 'dashboard',
                    'active' => 'dashboard',
                ],
                [
                    'heading' => 'Clinic operations',
                    'active' => ['check-ins', 'appointments', 'medical-supplies'],
                    'items' => [
                        ['label' => 'Patient check-in', 'icon' => '↪', 'route' => 'check-ins.index', 'active' => 'check-ins'],
                        ['label' => 'Appointments & queue', 'icon' => '▣', 'route' => 'appointments', 'active' => 'appointments'],
                        ['label' => 'Medical supplies', 'icon' => '▧', 'route' => 'medical-supplies', 'active' => 'medical-supplies'],
                    ],
                ],
                [
                    'heading' => 'Patient care',
                    'active' => ['patients', 'medical-records', 'prescriptions'],
                    'items' => [
                        ['label' => 'Patient records', 'icon' => '♙', 'route' => 'patients', 'active' => 'patients'],
                        ['label' => 'Medical records', 'icon' => '▤', 'route' => 'medical-records', 'active' => 'medical-records'],
                        ['label' => 'Prescription records', 'icon' => 'Rx', 'route' => 'prescriptions', 'active' => 'prescriptions'],
                    ],
                ],
                [
                    'heading' => 'Identity & activity',
                    'active' => ['identity-tracker', 'activity'],
                    'items' => [
                        ['label' => 'Student identities', 'icon' => '♙', 'route' => 'patient-identities', 'active' => 'identity-tracker'],
                        ['label' => 'My activity', 'icon' => '≡', 'route' => 'activity', 'active' => 'activity'],
                    ],
                ],
            ],
        ],
    };
@endphp

<div
    class="mobile-navigation-backdrop"
    x-cloak
    x-show="mobileNavigationOpen"
    x-transition.opacity
    @click="mobileNavigationOpen = false"
    aria-hidden="true"
></div>

<aside
    id="clinical-navigation"
    class="sidebar"
    :class="{ 'mobile-open': mobileNavigationOpen }"
    aria-label="{{ $sidebar['ariaLabel'] }}"
>
    <div class="brand">
        <x-wcc-logo image-class="h-9 w-auto" class="shrink-0" />
        <div>
            <h2>HealthSyncAI</h2>
            <p>{{ $sidebar['subtitle'] }}</p>
            <small>{{ $sidebar['description'] }}</small>
        </div>
    </div>

    <div class="nav-title">{{ $sidebar['workspace'] }}</div>

    <nav class="navigation" @click="if ($event.target.closest('a')) mobileNavigationOpen = false">
        @foreach ($sidebar['navigation'] as $item)
            @if (isset($item['items']))
                <details @if (in_array($active, $item['active'], true)) open @endif>
                    <summary class="nav-group-heading">
                        <span>{{ $item['heading'] }}</span>
                        <svg class="nav-chevron" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m5 7.5 5 5 5-5" />
                        </svg>
                    </summary>
                    <div class="nav-submenu">
                        @foreach ($item['items'] as $link)
                            <a
                                href="{{ route($link['route']) }}"
                                @if ($active === $link['active']) aria-current="page" @endif
                                @class(['nav-item', 'active' => $active === $link['active']])
                            >
                                <span class="nav-icon" aria-hidden="true">{{ $link['icon'] }}</span>
                                <span class="nav-label">{{ $link['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </details>
            @else
                <a
                    href="{{ route($item['route']) }}"
                    @if ($active === $item['active']) aria-current="page" @endif
                    @class(['nav-item', 'active' => $active === $item['active']])
                >
                    <span class="nav-icon" aria-hidden="true">{{ $item['icon'] }}</span>
                    <span class="nav-label">{{ $item['label'] }}</span>
                </a>
            @endif
        @endforeach
    </nav>

    <div class="sidebar-user">
        @if ($user->profile_photo_path)
            <img src="{{ $user->profile_photo_url }}" alt="Profile photo for {{ $user->name }}" class="size-10 shrink-0 rounded-full border-2 border-amber-400 object-cover">
        @else
            @php
                $navInitials = collect(explode(' ', trim((string) $user->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('') ?: 'U';
            @endphp
            <div aria-hidden="true" style="width: 2.5rem; height: 2.5rem; border-radius: 9999px; background: #192f52; border: 2px solid #fbbf24; color: #ffffff; display: flex; align-items: center; justify-content: center; font-size: 0.82rem; font-weight: 800; flex-shrink: 0;">
                {{ $navInitials }}
            </div>
        @endif
        <a href="{{ route('profile.show') }}" class="sidebar-profile-link" aria-label="Edit profile for {{ $user->name }}">
            <strong>{{ $user->name }}</strong>
            <small>{{ $user->roleLabel() }}</small>
            <span class="sidebar-profile-edit">Edit profile</span>
        </a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="destructive-action rounded-md px-2" type="submit" aria-label="Log out">⇥</button>
        </form>
    </div>
    <button
        type="button"
        class="wcc-sidebar-collapse-btn"
        onclick="window.toggleWccSidebar && window.toggleWccSidebar(true)"
        title="Minimize sidebar"
        aria-label="Minimize sidebar"
        style="position: absolute; right: -0.95rem; top: 50%; transform: translateY(-50%); width: 1.9rem; height: 1.9rem; border-radius: 9999px; background: #ffffff; border: 1.5px solid #cbd5e1; color: #192f52; display: inline-flex; align-items: center; justify-content: center; font-size: 0.85rem; font-weight: 800; cursor: pointer; box-shadow: 0 4px 12px rgba(15, 23, 42, 0.14); z-index: 45;"
    >«</button>
</aside>

<button
    type="button"
    id="wcc-sidebar-expand-btn"
    onclick="window.toggleWccSidebar && window.toggleWccSidebar(false)"
    title="Expand sidebar"
    aria-label="Expand sidebar"
    style="display: none; position: fixed; left: 0.65rem; top: 50%; transform: translateY(-50%); z-index: 50; width: 2.15rem; height: 2.15rem; border-radius: 9999px; background: #192f52; border: 1.5px solid #eab308; color: #ffffff; align-items: center; justify-content: center; font-size: 0.9rem; font-weight: 800; cursor: pointer; box-shadow: 0 6px 16px rgba(15, 23, 42, 0.25);"
>»</button>

<style>
    aside.sidebar {
        overflow: visible !important;
        transition: transform 0.24s ease, width 0.24s ease, margin-left 0.24s ease;
    }
    .healthsync-dashboard .main-content,
    main.main-content {
        transition: margin-left 0.24s ease, width 0.24s ease, max-width 0.24s ease, padding-left 0.24s ease;
    }
    .healthsync-dashboard .workspace-topbar {
        transition: margin-left 0.24s ease, margin-right 0.24s ease, padding-left 0.24s ease;
    }
    html.wcc-sidebar-minimized {
        --hs-sidebar-width: 0px !important;
    }
    html.wcc-sidebar-minimized aside.sidebar {
        transform: translateX(-105%) !important;
        width: 0 !important;
        min-width: 0 !important;
        overflow: hidden !important;
        pointer-events: none !important;
        border-right: 0 !important;
    }
    html.wcc-sidebar-minimized .dashboard-shell,
    html.wcc-sidebar-minimized .workspace-shell,
    html.wcc-sidebar-minimized .app-shell {
        grid-template-columns: 1fr !important;
    }
    html.wcc-sidebar-minimized .healthsync-dashboard .main-content,
    html.wcc-sidebar-minimized main.main-content {
        margin-left: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
        padding-left: 1.75rem !important;
        padding-right: 1.75rem !important;
    }
    html.wcc-sidebar-minimized .healthsync-dashboard .workspace-topbar,
    html.wcc-sidebar-minimized main.main-content .workspace-topbar {
        margin-left: -1.75rem !important;
        margin-right: -1.75rem !important;
        padding-left: 1.75rem !important;
        padding-right: 1.75rem !important;
    }
    html.wcc-sidebar-minimized main.main-content > div > header,
    html.wcc-sidebar-minimized main.main-content header:first-of-type:not(.workspace-topbar) {
        padding-left: 1.75rem !important;
    }
    html.wcc-sidebar-minimized #wcc-sidebar-expand-btn {
        display: inline-flex !important;
    }
    @media (max-width: 900px) {
        .wcc-sidebar-collapse-btn,
        #wcc-sidebar-expand-btn {
            display: none !important;
        }
    }
    .healthsync-dashboard .sidebar-user {
        margin-top: auto !important;
        padding: 0.75rem 0.85rem !important;
        border-top: 1px solid rgba(255, 255, 255, 0.12) !important;
        background: rgba(12, 27, 51, 0.55) !important;
        display: flex !important;
        align-items: center !important;
        gap: 0.65rem !important;
    }
    .healthsync-dashboard .sidebar-profile-link {
        display: flex !important;
        flex-direction: column !important;
        gap: 2px !important;
        flex: 1 1 auto !important;
        min-width: 0 !important;
        padding: 0.4rem 0.55rem !important;
        border-radius: 0.65rem !important;
        background: transparent !important;
        color: #e2e8f0 !important;
        text-decoration: none !important;
        transition: background-color 0.18s ease, transform 0.18s ease !important;
    }
    .healthsync-dashboard .sidebar-profile-link strong {
        color: #ffffff !important;
        font-size: 0.8rem !important;
        font-weight: 700 !important;
        line-height: 1.25 !important;
    }
    .healthsync-dashboard .sidebar-profile-link small {
        color: #93c5fd !important;
        font-size: 0.68rem !important;
        font-weight: 600 !important;
        line-height: 1.25 !important;
    }
    .healthsync-dashboard .sidebar-profile-link .sidebar-profile-edit {
        color: #cbd5e1 !important;
        font-size: 0.68rem !important;
        font-weight: 500 !important;
        line-height: 1.25 !important;
    }
    .healthsync-dashboard .sidebar-profile-link:hover,
    .healthsync-dashboard .sidebar-profile-link:focus-visible {
        background: rgba(255, 255, 255, 0.14) !important;
        color: #ffffff !important;
    }
    .healthsync-dashboard .sidebar-profile-link:hover strong,
    .healthsync-dashboard .sidebar-profile-link:hover small,
    .healthsync-dashboard .sidebar-profile-link:hover .sidebar-profile-edit {
        color: #ffffff !important;
    }
</style>

<script>
    (function () {
        const key = 'wcc_sidebar_minimized';
        window.toggleWccSidebar = function (minimize) {
            const shouldMinimize = typeof minimize === 'boolean'
                ? minimize
                : !document.documentElement.classList.contains('wcc-sidebar-minimized');
            document.documentElement.classList.toggle('wcc-sidebar-minimized', shouldMinimize);
            try { localStorage.setItem(key, shouldMinimize ? '1' : '0'); } catch (e) {}
        };
        try {
            if (localStorage.getItem(key) === '1') {
                document.documentElement.classList.add('wcc-sidebar-minimized');
            }
        } catch (e) {}
    })();
</script>
