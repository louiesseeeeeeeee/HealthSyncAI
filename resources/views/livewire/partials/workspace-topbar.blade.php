<header class="workspace-topbar" role="banner">
    <div class="workspace-topbar-left">
        <button
            type="button"
            class="mobile-nav-toggle"
            aria-label="Toggle navigation"
            aria-controls="clinical-navigation"
            :aria-expanded="mobileNavigationOpen ? 'true' : 'false'"
            @click="mobileNavigationOpen = ! mobileNavigationOpen"
        >
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
        </button>

        @php
            $segments = array_map('trim', explode('/', $section));
        @endphp

        <nav class="workspace-breadcrumb" aria-label="Breadcrumb">
            @foreach ($segments as $index => $segment)
                @if ($index > 0)
                    <svg class="workspace-breadcrumb-sep" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 3.5L10.5 8 6 12.5" />
                    </svg>
                @endif
                <span class="{{ $loop->last ? 'workspace-breadcrumb-current' : 'workspace-breadcrumb-parent' }}">
                    {{ $segment }}
                </span>
            @endforeach
        </nav>
    </div>

    <div class="workspace-topbar-right">
        <div class="workspace-clock-pill" title="Philippine Standard Time (Asia/Manila)">
            <span class="workspace-clock-dot" aria-hidden="true"></span>
            <time
                datetime="{{ \App\Support\ClinicTime::today()->toDateString() }}"
                x-data="{ nowStr: '{{ \Carbon\Carbon::now('Asia/Manila')->format('l, j F Y · h:i:s A') }}' }"
                x-init="setInterval(() => { const d = new Date(); nowStr = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Manila', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(d) + ' · ' + new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true }).format(d); }, 1000)"
                x-text="nowStr"
            >{{ \Carbon\Carbon::now('Asia/Manila')->format('l, j F Y · h:i:s A') }}</time>
        </div>
    </div>
</header>

@include('partials.floating-toast')
