<div class="healthsync-dashboard">
    @include('livewire.partials.super-admin-navigation', ['active' => 'monitoring'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Super Admin / System monitoring'])

        <div class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-wide text-blue-700">OPERATIONS</p>
                    <h1 class="mt-1 text-3xl font-semibold tracking-tight text-slate-900">System monitoring</h1>
                    <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">Application-level runtime checks for database connectivity, local storage capacity, and backup configuration.</p>
                </div>
                <a href="{{ route('super-admin.dashboard') }}" style="display: inline-flex; align-items: center; gap: 0.4rem; background-color: #192f52; color: #ffffff; padding: 0.55rem 1rem; border-radius: 0.65rem; font-size: 0.8rem; font-weight: 700; text-decoration: none; white-space: nowrap;">
                    ← System overview
                </a>
            </header>

    @include('livewire.partials.ai-category-overview', [
                'title' => 'Application Health & Storage Diagnostics',
                'summary' => 'Here is where Super Admin verifies live database responsiveness, inspects local filesystem usage, and checks whether automated backup monitoring is configured.',
                'details' => 'Database driver: ' . strtoupper((string)
    $metrics['database']['driver']) . ' (' . ucfirst((string) $metrics['database']['status']) . ') · Storage status: ' . ucfirst((string) $metrics['storage']['status']) . '.',
            ])

            <section class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm flex flex-col justify-between">
                    <div>
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <div id="system-database-section" style="scroll-margin-top: 5rem;"></div><p style="margin: 0; font-size: 0.68rem; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; color: #1d4ed8;">DATABASE</p>
                                <h2 class="mt-1 text-base font-bold text-slate-900">Database connectivity</h2>
                                <p class="mt-1 text-sm text-slate-500">Read-only query · Driver: <strong class="text-slate-700">{{ strtoupper((string) $metrics['database']['driver']) }}</strong></p>
                            <span style="{{ $metrics['database']['status'] === 'healthy' ? 'background-color: #dcfce7; color: #166534; border: 1px solid #86efac;' : 'background-color: #fee2e2; color: #991b1b; border: 1px solid #fca5a5;' }} padding: 0.22rem 0.7rem; border-radius: 9999px; font-size: 0.72rem; font-weight: 800;">
                                {{ ucfirst($metrics['database']['status']) }}
                            </span>
                        </div>

                        <div style="margin-top: 1.1rem; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 0.85rem; padding: 0.85rem 1rem;">
                            <p style="margin: 0; font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b;">Database Size</p>
                            <p style="margin: 0.25rem 0 0 0; font-size: 1.15rem; font-weight: 800; color: #0f172a;">
                                {{ $metrics['database']['size_bytes'] === null ? 'Unavailable for this driver or permission set' : number_format($metrics['database']['size_bytes'] / 1024 / 1024, 2).' MB' }}
                            </p>
                        </div>
                    </div>
                </article>

                <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <div id="system-storage-section" style="scroll-margin-top: 5rem;"></div><p style="margin: 0; font-size: 0.68rem; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; color: #15803d;">STORAGE</p>
                            <h2 class="mt-1 text-base font-bold text-slate-900">Application storage</h2>
                            <p class="mt-1 text-sm text-slate-500">Bounded scan of the local storage/app directory</p>
                        </div>
                        <span style="{{ in_array($metrics['storage']['status'], ['healthy', 'warning', 'critical'], true) ? 'background-color: #dcfce7; color: #166534; border: 1px solid #86efac;' : 'background-color: #f1f5f9; color: #334155; border: 1px solid #cbd5e1;' }} padding: 0.22rem 0.7rem; border-radius: 9999px; font-size: 0.72rem; font-weight: 800;">
                            {{ ucfirst($metrics['storage']['status']) }}
                        </span>
                    </div>
                    @if ($metrics['storage']['total_bytes'] !== null)
                        <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 0.7rem 0.9rem;">
                                <dt class="text-xs font-medium text-slate-500">Application files</dt>
                                <dd class="mt-0.5 font-bold text-slate-900">{{ number_format($metrics['storage']['used_bytes'] / 1024 / 1024, 2) }} MB</dd>
                            </div>
                            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 0.7rem 0.9rem;">
                                <dt class="text-xs font-medium text-slate-500">Filesystem capacity</dt>
                                <dd class="mt-0.5 font-bold text-slate-900">{{ number_format($metrics['storage']['total_bytes'] / 1024 / 1024, 2) }} MB</dd>
                            </div>
                            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 0.7rem 0.9rem;">
                                <dt class="text-xs font-medium text-slate-500">Filesystem free</dt>
                                <dd class="mt-0.5 font-bold text-slate-900">{{ number_format($metrics['storage']['free_bytes'] / 1024 / 1024, 2) }} MB</dd>
                            </div>
                            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 0.7rem 0.9rem;">
                                <dt class="text-xs font-medium text-slate-500">Filesystem used</dt>
                                <dd class="mt-0.5 font-bold text-slate-900">{{ $metrics['storage']['used_percent'] }}%</dd>
                            </div>
                        </dl>
                    @else
                        <p class="mt-4 text-sm text-slate-600">{{ $metrics['storage']['warning'] }}</p>
                    @endif
                    <p class="mt-4 text-xs leading-5 text-slate-500">Filesystem capacity belongs to the host path containing application storage. Persistent-volume status and external object-storage usage are not verified here.</p>
                </article>
            </section>
        </div>
    </main>
</div>
