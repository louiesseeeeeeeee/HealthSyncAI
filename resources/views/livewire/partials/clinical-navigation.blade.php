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
    aria-label="Clinic navigation"
>
    <div class="brand">
        <x-wcc-logo image-class="h-9 w-auto" class="shrink-0" />
        <div>
            <h2>HealthSyncAI</h2>
            <p>Clinical Workflow</p>
            <small>Health Information System</small>
        </div>
    </div>

    <div class="nav-title">{{ auth()->user()->isAdmin() ? 'ADMIN WORKSPACE' : 'CLINIC WORKSPACE' }}</div>

    <nav class="navigation" @click="if ($event.target.closest('a')) mobileNavigationOpen = false">
        @if (auth()->user()->isAdmin())
            <a href="{{ route('dashboard') }}" @if ($active === 'dashboard') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'dashboard'])>
                <span class="nav-icon" aria-hidden="true">▦</span> Clinic overview
            </a>
            <details @if (in_array($active, ['admin', 'identity-tracker'], true)) open @endif>
                <summary class="nav-title cursor-pointer select-none">Administration</summary>
                <a href="{{ route('admin.accounts') }}" @if ($active === 'admin') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'admin'])>
                    <span class="nav-icon" aria-hidden="true">▤</span> User accounts
                </a>
                <a href="{{ route('patient-identities') }}" @if ($active === 'identity-tracker') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'identity-tracker'])>
                    <span class="nav-icon" aria-hidden="true">♙</span> Student &amp; employee identities
                </a>
            </details>
            <details @if (in_array($active, ['check-ins', 'appointments', 'medical-supplies'], true)) open @endif>
                <summary class="nav-title cursor-pointer select-none">Clinic operations</summary>
                <a href="{{ route('check-ins.index') }}" @if ($active === 'check-ins') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'check-ins'])>
                    <span class="nav-icon" aria-hidden="true">↪</span> Patient check-in
                </a>
                <a href="{{ route('appointments') }}" @if ($active === 'appointments') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'appointments'])>
                    <span class="nav-icon" aria-hidden="true">▣</span> Appointments &amp; queue
                </a>
                <a href="{{ route('patient-check-in.qr') }}" class="nav-item">
                    <span class="nav-icon" aria-hidden="true">▦</span> Public check-in QR
                </a>
                <a href="{{ route('medical-supplies') }}" @if ($active === 'medical-supplies') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'medical-supplies'])>
                    <span class="nav-icon" aria-hidden="true">▧</span> Medical supplies
                </a>
            </details>
            <details @if (in_array($active, ['patients', 'medical-records', 'prescriptions'], true)) open @endif>
                <summary class="nav-title cursor-pointer select-none">Patient care</summary>
                <a href="{{ route('patients') }}" @if ($active === 'patients') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'patients'])>
                    <span class="nav-icon" aria-hidden="true">♙</span> Patient records
                </a>
                <a href="{{ route('medical-records') }}" @if ($active === 'medical-records') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'medical-records'])>
                    <span class="nav-icon" aria-hidden="true">▤</span> Medical records
                </a>
                <a href="{{ route('prescriptions') }}" @if ($active === 'prescriptions') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'prescriptions'])>
                    <span class="nav-icon" aria-hidden="true">Rx</span> Prescription records
                </a>
            </details>
            <a href="{{ route('activity') }}" @if ($active === 'activity') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'activity'])>
                <span class="nav-icon" aria-hidden="true">≡</span> Staff activity
            </a>
        @else
            <a href="{{ route('dashboard') }}" @if ($active === 'dashboard') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'dashboard'])>
                <span class="nav-icon" aria-hidden="true">▦</span> Overview
            </a>
            <details @if (in_array($active, ['check-ins', 'appointments', 'medical-supplies'], true)) open @endif>
                <summary class="nav-title cursor-pointer select-none">Clinic operations</summary>
                <a href="{{ route('check-ins.index') }}" @if ($active === 'check-ins') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'check-ins'])>
                    <span class="nav-icon" aria-hidden="true">↪</span> Patient check-in
                </a>
                <a href="{{ route('appointments') }}" @if ($active === 'appointments') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'appointments'])>
                    <span class="nav-icon" aria-hidden="true">▣</span> Appointments &amp; queue
                </a>
                <a href="{{ route('patient-check-in.qr') }}" class="nav-item">
                    <span class="nav-icon" aria-hidden="true">▦</span> Public check-in QR
                </a>
                <a href="{{ route('medical-supplies') }}" @if ($active === 'medical-supplies') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'medical-supplies'])>
                    <span class="nav-icon" aria-hidden="true">▧</span> Medical supplies
                </a>
            </details>
            <details @if (in_array($active, ['patients', 'medical-records', 'prescriptions'], true)) open @endif>
                <summary class="nav-title cursor-pointer select-none">Patient care</summary>
                <a href="{{ route('patients') }}" @if ($active === 'patients') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'patients'])>
                    <span class="nav-icon" aria-hidden="true">♙</span> Patient records
                </a>
                <a href="{{ route('medical-records') }}" @if ($active === 'medical-records') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'medical-records'])>
                    <span class="nav-icon" aria-hidden="true">▤</span> Medical records
                </a>
                <a href="{{ route('prescriptions') }}" @if ($active === 'prescriptions') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'prescriptions'])>
                    <span class="nav-icon" aria-hidden="true">Rx</span> Prescription records
                </a>
            </details>
            <details @if (in_array($active, ['identity-tracker', 'activity'], true)) open @endif>
                <summary class="nav-title cursor-pointer select-none">Identity &amp; activity</summary>
                <a href="{{ route('patient-identities') }}" @if ($active === 'identity-tracker') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'identity-tracker'])>
                    <span class="nav-icon" aria-hidden="true">♙</span> Student &amp; employee identities
                </a>
                <a href="{{ route('activity') }}" @if ($active === 'activity') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'activity'])>
                    <span class="nav-icon" aria-hidden="true">≡</span> My activity
                </a>
            </details>
        @endif
    </nav>

    <div class="sidebar-user">
        <img src="{{ auth()->user()->profile_photo_url }}" alt="Profile photo for {{ auth()->user()->name }}" class="size-10 shrink-0 rounded-full border-2 border-amber-400 object-cover">
        <a href="{{ route('profile.show') }}" class="min-w-0 flex-1 rounded-lg px-2 py-1 text-inherit no-underline hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500" aria-label="Edit profile for {{ auth()->user()->name }}">
            <strong>{{ auth()->user()->name }}</strong>
            <small>{{ auth()->user()->roleLabel() }}</small>
            <span class="block text-xs font-medium text-blue-200">Edit profile</span>
        </a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="destructive-action rounded-md px-2" type="submit" aria-label="Log out">⇥</button>
        </form>
    </div>
</aside>

<livewire:workflow-assistant />
