<div class="healthsync-dashboard" wire:poll.15s>
    @include('livewire.partials.super-admin-navigation', ['active' => 'dashboard'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Super Admin / System overview'])

        <div class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            @if (session('status'))
                <div wire:key="status-{{ md5((string) session('status') . microtime(true)) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms><p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('status') }}</p></div>
            @endif

            <header class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-wide text-blue-700">SYSTEM OVERSIGHT</p>
                    <h1 class="mt-1 text-3xl font-semibold tracking-tight text-slate-900">Super Admin dashboard</h1>
                    <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">Live system activity, accounts, and application health across Quezon City and Antipolo campuses.</p>
                </div>

                {{-- Multi-Campus Switcher --}}
                <div class="relative z-10 inline-flex shrink-0 rounded-xl border border-slate-200 bg-white p-1 shadow-sm" role="group" aria-label="Filter by campus">
                    <button
                        type="button"
                        wire:click="switchCampus('all')"
                        class="cursor-pointer rounded-lg px-3.5 py-2 text-xs font-semibold transition {{ $selectedCampus === 'all' ? 'bg-[#192f52] text-white' : 'text-slate-700 hover:bg-slate-100' }}"
                    >
                        All Campuses
                    </button>
                    <button
                        type="button"
                        wire:click="switchCampus('qc')"
                        class="cursor-pointer rounded-lg px-3.5 py-2 text-xs font-semibold transition {{ $selectedCampus === 'qc' ? 'bg-[#192f52] text-white' : 'text-slate-700 hover:bg-slate-100' }}"
                    >
                        Quezon City
                    </button>
                    <button
                        type="button"
                        wire:click="switchCampus('antipolo')"
                        class="cursor-pointer rounded-lg px-3.5 py-2 text-xs font-semibold transition {{ $selectedCampus === 'antipolo' ? 'bg-[#192f52] text-white' : 'text-slate-700 hover:bg-slate-100' }}"
                    >
                        Antipolo
                    </button>
                </div>
            </header>

    @include('livewire.partials.ai-category-overview', [
                'title' => 'Multi-Campus System Oversight & Governance',
                'summary' => 'Here is where Super Admin monitors live active sessions across Quezon City and Antipolo campuses, inspects database health, reviews authentication security logs, and manages personnel account approvals.',
                'details' => 'Live campus view: ' . ($selectedCampus === 'all' ? 'All Campuses (QC & Antipolo)
    ' : strtoupper($selectedCampus) . ' Campus') . ' · ' . ($counts['Online now'] ?? 0) . ' user(s) currently active.',
            ])

            <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Account overview">
                @foreach ($counts as $label => $count)
                    @php
                        [$cardStyle, $labelColor, $numColor] = match ($label) {
                            'Online now' => ['background-color: #f0fdf4; border: 1.5px solid #86efac;', '#15803d', '#14532d'],
                            'Administrators' => ['background-color: #eff6ff; border: 1.5px solid #93c5fd;', '#1d4ed8', '#1e3a8a'],
                            'Clinic staff' => ['background-color: #fefce8; border: 1.5px solid #fde047;', '#a16207', '#713f12'],
                            default => ['background-color: #ffffff; border: 1px solid #e2e8f0;', '#64748b', '#0f172a'],
                        };
                    @endphp
                    <article style="{{ $cardStyle }}" class="rounded-2xl p-5 shadow-sm">
                        <p style="color: {{ $labelColor }}; font-weight: 700;" class="text-sm">{{ $label }}</p>
                        <p style="color: {{ $numColor }};" class="mt-2 text-3xl font-semibold">{{ $count }}</p>
                    </article>
                @endforeach
            </section>

            {{-- Currently Active Users (Online Now) --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm" aria-label="Users currently online by campus">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                    <div>
                        <h2 class="flex items-center gap-2 font-semibold text-slate-900">
                            <span class="inline-block size-2.5 rounded-full bg-emerald-500"></span>
                            Currently using the system ({{ $onlineUsers->count() }})
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Users active in the last 10 minutes for
                            <strong>{{ $selectedCampus === 'all' ? 'All Campuses (QC & Antipolo)' : ($selectedCampus === 'qc' ? 'Quezon City Campus' : 'Antipolo Campus') }}</strong>.
                        </p>
                    <a href="{{ route('super-admin.accounts') }}" class="text-xs font-semibold text-blue-700 hover:underline">Manage all accounts →</a>
                </div>

                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead>
                            <tr class="text-xs font-semibold uppercase tracking-wider text-slate-500">
                                <th class="pb-3 pr-4">User</th>
                                <th class="pb-3 pr-4">Role</th>
                                <th class="pb-3 pr-4">Campus</th>
                                <th class="pb-3">Status (Manila Time)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($onlineUsers as $onlineUser)
                                <tr>
                                    <td class="py-3 pr-4">
                                        <p class="font-medium text-slate-900">{{ $onlineUser->name }}</p>
                                        <p class="text-xs text-slate-500">{{ $onlineUser->email }}</p>
                                    </td>
                                    <td class="py-3 pr-4">
                                        <span class="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-[#192f52]">
                                            {{ str($onlineUser->role)->replace('_', ' ')->title() }}
                                        </span>
                                    </td>
                                    <td class="py-3 pr-4">
                                        @php
                                            $uCampus = strtoupper((string) ($onlineUser->campus ?: 'ALL'));
                                            $uBadgeStyle = match ($uCampus) {
                                                'ANTIPOLO' => 'background-color: #fef08a; color: #854d0e; border: 1px solid #eab308;',
                                                'ALL' => 'background-color: #ffffff; color: #0f172a; border: 1.5px solid #0f172a;',
                                                default => 'background-color: #dbeafe; color: #1e40af; border: 1px solid #93c5fd;',
                                            };
                                        @endphp
                                        <span style="display: inline-block; padding: 0.16rem 0.6rem; border-radius: 9999px; font-size: 0.7rem; font-weight: 800; {{ $uBadgeStyle }}">
                                            {{ $uCampus }}
                                        </span>
                                    </td>
                                    <td class="py-3 text-xs font-semibold text-emerald-700">
                                        ● Online · {{ $onlineUser->last_seen_at->timezone('Asia/Manila')->format('h:i A') }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="py-6 text-center text-sm text-slate-500">No users currently active in this campus.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            {{-- Failed Sign-In Attempts Today (Top 5 Preview + Full Security Center Directory Link) --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm" aria-label="Failed sign-in attempts today">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3.5">
                    <div>
                        <p style="margin: 0; font-size: 0.68rem; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; color: #b91c1c;">SECURITY ALERT PREVIEW</p>
                        <h2 class="mt-1 text-base font-bold text-slate-900">Failed sign-in attempts today ({{ $failedAttemptsTodayTotal }})</h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Showing {{ $failedAttemptsToday->count() }} of {{ $failedAttemptsTodayTotal }} failed attempt(s) today.
                            @if ($failedAttemptsTodayTotal > 5)
                                <strong class="text-rose-700">More than 5 attempts detected — open the full Security Center directory to inspect all records.</strong>
                            @endif
                        </p>
                    </div>
                    <a
                        href="{{ route('super-admin.security', ['ai_focus' => 'security-events-section']) }}#security-events-section"
                        style="display: inline-flex; align-items: center; gap: 0.35rem; background-color: #192f52; color: #ffffff; padding: 0.48rem 0.95rem; border-radius: 0.6rem; font-size: 0.78rem; font-weight: 700; text-decoration: none; white-space: nowrap;"
                    >
                        View full Security Center directory →
                    </a>
                </div>

                @if ($failedAttemptsToday->isEmpty())
                    <p class="py-5 text-center text-sm text-slate-500">No failed sign-in attempts recorded today for this campus filter.</p>
                @else
                    <div class="mt-3 overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-left text-sm">
                            <thead>
                                <tr class="text-xs font-semibold uppercase tracking-wider text-slate-500">
                                    <th class="pb-2.5 pr-4">Account</th>
                                    <th class="pb-2.5 pr-4">Role</th>
                                    <th class="pb-2.5 pr-4">Campus</th>
                                    <th class="pb-2.5 pr-4">Recorded Location</th>
                                    <th class="pb-2.5 pr-4">Time Today</th>
                                    <th class="pb-2.5 text-right">Directory</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($failedAttemptsToday as $attempt)
                                    @php
                                        $attBadgeStyle = match ($attempt['campus']) {
                                            'ANTIPOLO' => 'background-color: #fef08a; color: #854d0e; border: 1px solid #eab308;',
                                            'ALL' => 'background-color: #ffffff; color: #0f172a; border: 1.5px solid #0f172a;',
                                            default => 'background-color: #dbeafe; color: #1e40af; border: 1px solid #93c5fd;',
                                        };
                                    @endphp
                                    <tr>
                                        <td class="py-2.5 pr-4 font-semibold text-slate-900">{{ $attempt['name'] }}</td>
                                        <td class="py-2.5 pr-4 text-xs font-medium text-slate-600">{{ $attempt['role'] }}</td>
                                        <td class="py-2.5 pr-4">
                                            <span style="display: inline-block; padding: 0.14rem 0.55rem; border-radius: 9999px; font-size: 0.68rem; font-weight: 800; {{ $attBadgeStyle }}">
                                                {{ $attempt['campus'] }}
                                            </span>
                                        </td>
                                        <td class="py-2.5 pr-4 text-xs">
                                            <div x-data="{ showLoc: false }" style="position: relative; display: inline-block;" @click.outside="showLoc = false">
                                                <button
                                                    type="button"
                                                    @click="showLoc = !showLoc"
                                                    style="background-color: rgba(248, 250, 252, 0.72); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); color: #192f52; border: 1px solid rgba(148, 163, 184, 0.55); border-radius: 9999px; padding: 0.2rem 0.68rem; font-size: 0.7rem; font-weight: 700; cursor: pointer; white-space: nowrap; box-shadow: 0 2px 6px rgba(15, 23, 42, 0.06);"
                                                >
                                                    <span x-text="showLoc ? 'Hide location' : 'See location'">See location</span>
                                                </button>
                                                <div
                                                    x-show="showLoc"
                                                    x-cloak
                                                    style="position: absolute; left: 0; top: calc(100% + 5px); min-width: 240px; background: rgba(255, 255, 255, 0.82); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px); color: #0f172a; border: 1px solid rgba(148, 163, 184, 0.5); border-radius: 0.7rem; padding: 0.65rem 0.85rem; font-size: 0.74rem; line-height: 1.4; box-shadow: 0 12px 28px rgba(15, 23, 42, 0.14); z-index: 40; white-space: normal;"
                                                >
                                                    <p style="margin: 0; font-size: 0.64rem; font-weight: 800; letter-spacing: 0.05em; text-transform: uppercase; color: #1d4ed8;">RECORDED LOCATION</p>
                                                    <p style="margin: 0.2rem 0 0 0; font-weight: 600;">{{ $attempt['location'] }}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="py-2.5 pr-4 text-xs font-semibold text-rose-700">{{ $attempt['time'] }}</td>
                                        <td class="py-2.5 text-right">
                                            <a
                                                href="{{ route('super-admin.security', ['highlight_event' => $attempt['id'], 'ai_focus' => 'security-event-' . $attempt['id']]) }}#security-event-{{ $attempt['id'] }}"
                                                class="text-xs font-bold text-blue-700 hover:underline"
                                            >
                                                Inspect →
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="grid grid-cols-1 gap-4 lg:grid-cols-2" aria-label="System health overview">
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm flex flex-col justify-between">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p style="margin: 0; font-size: 0.68rem; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; color: #64748b;">INFRASTRUCTURE</p>
                            <h2 class="mt-1 text-base font-bold text-slate-900">Database Connectivity</h2>
                            <p class="mt-1 text-sm text-slate-500">Read-only connectivity check · Driver: <strong class="text-slate-700">{{ strtoupper($monitoring['database']['driver']) }}</strong></p>
                        </div>
                        <span style="background-color: #dcfce7; color: #166534; border: 1px solid #86efac; padding: 0.22rem 0.7rem; border-radius: 9999px; font-size: 0.72rem; font-weight: 800;">
                            {{ ucfirst($monitoring['database']['status']) }}
                        </span>
                    </div>
                    <div class="mt-4 pt-3 border-t border-slate-100">
                        <a href="{{ route('super-admin.monitoring') }}" style="display: inline-flex; align-items: center; gap: 0.35rem; background-color: #192f52; color: #ffffff; padding: 0.45rem 0.9rem; border-radius: 0.6rem; font-size: 0.78rem; font-weight: 700; text-decoration: none;">
                            View system monitoring →
                        </a>
                    </div>
                </article>

                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm flex flex-col justify-between">
                    <div>
                        <p style="margin: 0; font-size: 0.68rem; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; color: #64748b;">AUTHENTICATION &amp; ROLES</p>
                        <h2 class="mt-1 text-base font-bold text-slate-900">Security &amp; Login Events</h2>
                        <p class="mt-1 text-sm text-slate-500">Application-recorded sign-ins, failed login attempts, and account-role changes across campuses.</p>
                    </div>
                    <div class="mt-4 pt-3 border-t border-slate-100">
                        <a href="{{ route('super-admin.security') }}" style="display: inline-flex; align-items: center; gap: 0.35rem; background-color: #192f52; color: #ffffff; padding: 0.45rem 0.9rem; border-radius: 0.6rem; font-size: 0.78rem; font-weight: 700; text-decoration: none;">
                            Open Security Center →
                        </a>
                    </div>
                </article>
            </section>
        </div>
    </main>
</div>
