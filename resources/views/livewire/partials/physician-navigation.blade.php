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
    aria-label="Physician navigation"
>
    <div class="brand">
        <x-wcc-logo image-class="h-9 w-auto" class="shrink-0" />
        <div>
            <h2>HealthSyncAI</h2>
            <p>Physician / Dentist</p>
            <small>Assigned clinical care</small>
        </div>
    </div>

    <div class="nav-title">CLINICAL WORKSPACE</div>

    <nav class="navigation" @click="if ($event.target.closest('a')) mobileNavigationOpen = false">
        <details open>
            <summary class="nav-title cursor-pointer select-none">Patient care</summary>
            <a href="{{ route('physician.consultations') }}" aria-current="page" class="nav-item active">
                <span class="nav-icon" aria-hidden="true">▣</span> Assigned consultations
            </a>
        </details>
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
