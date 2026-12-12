<div class="healthsync-dashboard">
    @include('livewire.partials.super-admin-navigation', ['active' => 'dashboard'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Super Admin / System overview'])

        <div class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            @if (session('status'))
                <p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('status') }}</p>
            @endif

            <header>
                <p class="text-sm font-semibold uppercase tracking-wide text-blue-700">SYSTEM OVERSIGHT</p>
                <h1 class="mt-1 text-3xl font-semibold tracking-tight text-slate-900">Super Admin dashboard</h1>
                <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">System accounts, security events, and application-level health. This dashboard does not grant access to patient records or clinic workflows.</p>
            </header>

            <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Account overview">
                @foreach ($counts as $label => $count)
                    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="text-sm text-slate-500">{{ $label }}</p>
                        <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $count }}</p>
                    </article>
                @endforeach
            </section>

            <section class="grid grid-cols-1 gap-4 lg:grid-cols-2" aria-label="System health overview">
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h2 class="font-semibold text-slate-900">Database</h2>
                            <p class="mt-1 text-sm text-slate-500">Read-only connectivity check · {{ $monitoring['database']['driver'] }}</p>
                        </div>
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">{{ ucfirst($monitoring['database']['status']) }}</span>
                    </div>
                    <a href="{{ route('super-admin.monitoring') }}" class="mt-4 inline-block text-sm font-semibold text-blue-700">View system monitoring →</a>
                </article>
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="font-semibold text-slate-900">Security events</h2>
                    <p class="mt-1 text-sm text-slate-500">Authentication and account-role actions recorded by this application.</p>
                    <a href="{{ route('super-admin.security') }}" class="mt-4 inline-block text-sm font-semibold text-blue-700">Open Security Center →</a>
                </article>
            </section>

            <nav class="grid grid-cols-1 gap-3 sm:grid-cols-3" aria-label="Super Admin tools">
                <a href="{{ route('super-admin.accounts') }}" class="rounded-xl border border-slate-200 bg-white p-4 text-sm font-semibold text-slate-800 shadow-sm hover:border-blue-300 hover:bg-blue-50">Manage accounts and roles</a>
                <a href="{{ route('super-admin.monitoring') }}" class="rounded-xl border border-slate-200 bg-white p-4 text-sm font-semibold text-slate-800 shadow-sm hover:border-blue-300 hover:bg-blue-50">System monitoring</a>
                <a href="{{ route('super-admin.security') }}" class="rounded-xl border border-slate-200 bg-white p-4 text-sm font-semibold text-slate-800 shadow-sm hover:border-blue-300 hover:bg-blue-50">Security Center and audit log</a>
            </nav>
        </div>
    </main>
</div>
