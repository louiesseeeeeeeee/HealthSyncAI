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
        $user->isPhysician() => [
            'ariaLabel' => 'Physician navigation',
            'workspace' => 'CLINICAL WORKSPACE',
            'subtitle' => 'Physician / Dentist',
            'description' => 'Assigned clinical care',
            'navigation' => [
                [
                    'heading' => 'Patient care',
                    'active' => ['physician.consultations'],
                    'items' => [
                        ['label' => 'Assigned consultations', 'icon' => '▣', 'route' => 'physician.consultations', 'active' => 'physician.consultations'],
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
                    'active' => ['identity-tracker'],
                    'items' => [
                        ['label' => 'Student & employee identities', 'icon' => '♙', 'route' => 'patient-identities', 'active' => 'identity-tracker'],
                    ],
                ],
                [
                    'heading' => 'Clinic operations',
                    'active' => ['check-ins', 'appointments', 'medical-supplies'],
                    'items' => [
                        ['label' => 'Patient check-in', 'icon' => '↪', 'route' => 'check-ins.index', 'active' => 'check-ins'],
                        ['label' => 'Appointments & queue', 'icon' => '▣', 'route' => 'appointments', 'active' => 'appointments'],
                        ['label' => 'Public check-in QR', 'icon' => '▦', 'route' => 'patient-check-in.qr', 'active' => 'patient-check-in.qr'],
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
                        ['label' => 'Public check-in QR', 'icon' => '▦', 'route' => 'patient-check-in.qr', 'active' => 'patient-check-in.qr'],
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
                        ['label' => 'Student & employee identities', 'icon' => '♙', 'route' => 'patient-identities', 'active' => 'identity-tracker'],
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
        <img src="{{ $user->profile_photo_url }}" alt="Profile photo for {{ $user->name }}" class="size-10 shrink-0 rounded-full border-2 border-amber-400 object-cover">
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
</aside>

@if ($user->isSuperAdmin() || $user->isPhysician() || $user->isAdmin() || $user->isClinicStaff())
    <livewire:workflow-assistant />
@endif
