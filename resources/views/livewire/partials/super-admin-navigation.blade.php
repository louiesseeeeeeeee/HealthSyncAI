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
    aria-label="Super Admin navigation"
>
    <div class="brand">
        <x-wcc-logo image-class="h-9 w-auto" class="shrink-0" />
        <div>
            <h2>HealthSyncAI</h2>
            <p>System Oversight</p>
            <small>Super Admin</small>
        </div>
    </div>

    <div class="nav-title">SYSTEM OVERSIGHT</div>

    <nav class="navigation" @click="if ($event.target.closest('a')) mobileNavigationOpen = false">
        <a href="{{ route('super-admin.dashboard') }}" @if ($active === 'dashboard') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'dashboard'])>
            <span class="nav-icon" aria-hidden="true">▦</span> System overview
        </a>
        <details @if ($active === 'accounts') open @endif>
            <summary class="nav-title cursor-pointer select-none">Access management</summary>
            <a href="{{ route('super-admin.accounts') }}" @if ($active === 'accounts') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'accounts'])>
                <span class="nav-icon" aria-hidden="true">▤</span> Accounts &amp; roles
            </a>
        </details>
        <details @if (in_array($active, ['monitoring', 'security'], true)) open @endif>
            <summary class="nav-title cursor-pointer select-none">System operations</summary>
            <a href="{{ route('super-admin.monitoring') }}" @if ($active === 'monitoring') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'monitoring'])>
                <span class="nav-icon" aria-hidden="true">▧</span> System monitoring
            </a>
            <a href="{{ route('super-admin.security') }}" @if ($active === 'security') aria-current="page" @endif @class(['nav-item', 'active' => $active === 'security'])>
                <span class="nav-icon" aria-hidden="true">◆</span> Security center
            </a>
        </details>
    </nav>

    <div class="sidebar-user">
        <img src="{{ auth()->user()->profile_photo_url }}" alt="Profile photo for {{ auth()->user()->name }}" class="size-10 shrink-0 rounded-full border-2 border-amber-400 object-cover">
        <a href="{{ route('profile.show') }}" class="min-w-0 flex-1 rounded-lg px-2 py-1 text-inherit no-underline hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500" aria-label="Edit profile for {{ auth()->user()->name }}">
            <strong class="block truncate">{{ auth()->user()->name }}</strong>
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
