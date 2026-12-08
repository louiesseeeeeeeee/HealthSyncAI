<div class="healthsync-dashboard">
    @include('livewire.partials.super-admin-navigation', ['active' => 'monitoring'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Super Admin / System monitoring'])

        <div class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header>
                <p class="text-sm font-semibold uppercase tracking-wide text-blue-700">OPERATIONS</p>
                <h1 class="mt-1 text-3xl font-semibold tracking-tight text-slate-900">System monitoring</h1>
                <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">These indicators reflect measurements available to the application process. They do not verify provider-level health, durable-volume configuration, or successful restoration.</p>
            </header>

            <section class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h2 class="font-semibold text-slate-900">Database connectivity</h2>
                            <p class="mt-1 text-sm text-slate-500">Read-only query · Driver: {{ $metrics['database']['driver'] }}</p>
                        </div>
                        <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $metrics['database']['status'] === 'healthy' ? 'bg-emerald-50 text-emerald-800' : 'bg-rose-50 text-rose-800' }}">
                            {{ ucfirst($metrics['database']['status']) }}
                        </span>
                    </div>
                    <p class="mt-4 text-sm text-slate-700">
                        Database size:
                        {{ $metrics['database']['size_bytes'] === null ? 'Unavailable for this driver or permission set' : number_format($metrics['database']['size_bytes'] / 1024 / 1024, 2).' MB' }}
                    </p>
                </article>

                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h2 class="font-semibold text-slate-900">Application storage</h2>
                            <p class="mt-1 text-sm text-slate-500">Bounded scan of the local storage/app directory</p>
                        </div>
                        <span class="rounded-full px-3 py-1 text-xs font-semibold {{ in_array($metrics['storage']['status'], ['healthy', 'warning', 'critical'], true) ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-700' }}">
                            {{ ucfirst($metrics['storage']['status']) }}
                        </span>
                    </div>
                    @if ($metrics['storage']['total_bytes'] !== null)
                        <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                            <div><dt class="text-slate-500">Application files</dt><dd class="font-semibold text-slate-900">{{ number_format($metrics['storage']['used_bytes'] / 1024 / 1024, 2) }} MB</dd></div>
                            <div><dt class="text-slate-500">Filesystem capacity</dt><dd class="font-semibold text-slate-900">{{ number_format($metrics['storage']['total_bytes'] / 1024 / 1024, 2) }} MB</dd></div>
                            <div><dt class="text-slate-500">Filesystem free</dt><dd class="font-semibold text-slate-900">{{ number_format($metrics['storage']['free_bytes'] / 1024 / 1024, 2) }} MB</dd></div>
                            <div><dt class="text-slate-500">Filesystem used</dt><dd class="font-semibold text-slate-900">{{ $metrics['storage']['used_percent'] }}%</dd></div>
                        </dl>
                    @else
                        <p class="mt-4 text-sm text-slate-600">{{ $metrics['storage']['warning'] }}</p>
                    @endif
                    <p class="mt-4 text-xs leading-5 text-slate-500">Filesystem capacity belongs to the host path containing application storage. Persistent-volume status and external object-storage usage are not verified here.</p>
                </article>

                <article class="rounded-2xl border border-amber-200 bg-white p-5 shadow-sm">
                    <h2 class="font-semibold text-slate-900">Backup monitoring</h2>
                    <p class="mt-2 text-sm text-amber-900">{{ $metrics['backups']['message'] }}</p>
                    <p class="mt-2 text-xs text-slate-500">No backup files are scanned and no restoration is claimed.</p>
                </article>

                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="font-semibold text-slate-900">Provider infrastructure</h2>
                    <p class="mt-2 text-sm text-slate-600">{{ $metrics['infrastructure']['message'] }}</p>
                    <p class="mt-2 text-xs text-slate-500">Website availability beyond this successful application request is not measured.</p>
                </article>
            </section>
        </div>
    </main>
</div>
