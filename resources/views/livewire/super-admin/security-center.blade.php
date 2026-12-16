<div class="healthsync-dashboard">
    @include('livewire.partials.super-admin-navigation', ['active' => 'security'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Super Admin / Security Center'])

        <div class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header>
                <p class="text-sm font-semibold uppercase tracking-wide text-blue-700">SECURITY</p>
                <h1 class="mt-1 text-3xl font-semibold tracking-tight text-slate-900">Security Center</h1>
                <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">Application-recorded authentication and account-role events. This log is not a tamper-proof external audit service and does not include clinical records.</p>
            </header>

    @include('livewire.partials.ai-category-overview', [
                'title' => 'Authentication Audit & Campus Security Logs',
                'summary' => 'Here is where Super Admin audits sign-ins, failed login attempts, session logouts, and role changes across Quezon City and Antipolo campuses, inspects recorded login locations, and exports CSV compliance reports.',
                'details' => 'Showing ' . $events->total()
    . ' matching security event(s) · Filter by date range, campus, or personnel role.',
            ])

            <section class="grid grid-cols-1 gap-4 sm:grid-cols-3" aria-label="Security summaries">
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-slate-500">Failed sign-ins · 24 hours</p>
                    <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $failedLoginsLast24Hours }}</p>
                </article>
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-slate-500">Role changes · 30 days</p>
                    <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $accountRoleChangesLast30Days }}</p>
                </article>
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-slate-500">Accounts with 2FA configured</p>
                    <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $twoFactorEnabledAccounts }}</p>
                </article>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(185px, 1fr)); gap: 1.15rem; align-items: end;">
                    <label style="display: flex; flex-direction: column; gap: 0.4rem;" class="text-sm font-medium text-slate-700">From Date
                        <input type="date" wire:model="fromDate" class="rounded-lg border-slate-300" style="width: 100%; height: 2.6rem;">
                    </label>
                    <label style="display: flex; flex-direction: column; gap: 0.4rem;" class="text-sm font-medium text-slate-700">To Date
                        <input type="date" wire:model="toDate" class="rounded-lg border-slate-300" style="width: 100%; height: 2.6rem;">
                    </label>
                    <label style="display: flex; flex-direction: column; gap: 0.4rem;" class="text-sm font-medium text-slate-700">Campus
                        <select wire:model="campusFilter" class="rounded-lg border-slate-300" style="width: 100%; padding-right: 2.25rem; height: 2.6rem;">
                            <option value="">All Campuses</option>
                            <option value="qc">Quezon City (QC)</option>
                            <option value="antipolo">Antipolo</option>
                        </select>
                    </label>
                    <label style="display: flex; flex-direction: column; gap: 0.4rem;" class="text-sm font-medium text-slate-700">Role
                        <select wire:model="roleFilter" class="rounded-lg border-slate-300" style="width: 100%; padding-right: 2.25rem; height: 2.6rem;">
                            <option value="">All Roles</option>
                            <option value="super_admin">Super Admin</option>
                            <option value="admin">Admin</option>
                            <option value="physician">Physician</option>
                            <option value="dentist">Dentist</option>
                            <option value="clinic_staff">Clinic Staff</option>
                        </select>
                    </label>
                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.65rem; margin-top: 1.1rem; padding-top: 1rem; border-top: 1px solid #f1f5f9;">
                    <button type="button" wire:click="applyFilters" @click="setTimeout(() => document.getElementById('security-events-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 150)" class="rounded-lg bg-[#192f52] px-4 text-sm font-semibold text-white hover:bg-[#29456c]" style="height: 2.55rem; cursor: pointer; white-space: nowrap;">
                        Apply filters
                    </button>
                    <button type="button" wire:click="resetFilters" class="rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50" style="height: 2.55rem; cursor: pointer; white-space: nowrap;">
                        Today
                    </button>
                    <button type="button" wire:click="showAllDates" class="rounded-lg border border-slate-300 bg-slate-50 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-100" style="height: 2.55rem; cursor: pointer; white-space: nowrap;">
                        All Dates
                    </button>
                </div>
            </section>

            <section id="security-events-section" style="scroll-margin-top: 1.5rem;" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-5 py-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="font-semibold text-slate-900">Recent security &amp; login events</h2>
                        <p class="mt-1 text-sm text-slate-500">Showing 15 events per page ({{ $events->total() }} matching events). Login identifiers are stored only as keyed fingerprints.</p>
                    </div>
                    <a
                        href="{{ route('super-admin.security.export', ['from' => $fromDate, 'to' => $toDate, 'campus' => $campusFilter, 'role' => $roleFilter]) }}"
                        style="background-color: #f0fdf4; border: 1px solid #86efac; color: #166534; padding: 0.48rem 0.95rem; border-radius: 0.6rem; font-size: 0.78rem; font-weight: 700; text-decoration: none; display: inline-flex; align-items: center; gap: 0.35rem; white-space: nowrap;"
                    >
                        ⬇ Download CSV Report
                    </a>
                </div>
                <div class="table-scroll" role="region" aria-label="Scrollable security events table" tabindex="0">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Time</th>
                                <th class="px-5 py-3">Event</th>
                                                                <th class="px-5 py-3">Campus</th>
                                <th class="px-5 py-3">Account Name &amp; Role</th>
                                <th class="px-5 py-3">Location</th>
                                <th class="px-5 py-3">Details</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($events as $event)
                                @php
                                    $fpUser = ($event->subject_fingerprint && isset($usersByFingerprint[$event->subject_fingerprint])) ? $usersByFingerprint[$event->subject_fingerprint] : null;
                                    $resolvedUser = $event->target ?? $event->actor ?? $fpUser;
                                    $rawCampus = $resolvedUser?->campus ?: ($resolvedUser?->isSuperAdmin() ? 'ALL' : 'QC');
                                    $eventCampus = strtoupper((string) $rawCampus);
                                @endphp
                                <tr id="security-event-{{ $event->id }}" wire:key="security-event-{{ $event->id }}" style="scroll-margin-top: 6rem; transition: background-color 1.2s ease; {{ $highlightEventId === $event->id ? 'background-color: #fef08a; box-shadow: inset 4px 0 0 #ca8a04;' : '' }}">
                                    <td class="whitespace-nowrap px-5 py-4 text-slate-600">{{ \App\Support\ClinicTime::formatSystemTimestamp($event->occurred_at, 'M j, Y g:i:s A') }}</td>
                                    <td class="px-5 py-4 font-medium text-slate-900">{{ str($event->event_type)->replace(['.', '_'], ' ')->title() }}</td>
                                                                        <td class="whitespace-nowrap px-5 py-4">
                                        @php
                                            $campusBadgeStyle = match ($eventCampus) {
                                                'ANTIPOLO' => 'background-color: #fef08a; color: #854d0e; border: 1px solid #eab308;',
                                                'ALL' => 'background-color: #ffffff; color: #0f172a; border: 1.5px solid #0f172a;',
                                                default => 'background-color: #dbeafe; color: #1e40af; border: 1px solid #93c5fd;',
                                            };
                                        @endphp
                                        <span style="display: inline-block; padding: 0.18rem 0.6rem; border-radius: 9999px; font-size: 0.7rem; font-weight: 800; {{ $campusBadgeStyle }}">
                                            {{ $eventCampus }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-4">
                                        @php($accountUser = $resolvedUser)
                                        @if ($accountUser)
                                            <div class="font-medium text-slate-900">{{ $accountUser->name }}</div>
                                            <div class="text-xs text-slate-500">{{ $accountUser->roleLabel() }}</div>
                                        @elseif ($event->event_type === \App\Models\SecurityEvent::LOGIN_SUCCEEDED)
                                            Standard sign-in
                                        @elseif ($event->event_type === \App\Models\SecurityEvent::LOGGED_OUT)
                                            Session ended
                                        @elseif ($event->event_type === \App\Models\SecurityEvent::LOGIN_FAILED)
                                            Failed sign-in attempt
                                        @else
                                            Account security update
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-xs">
                                        @php($locText = $event->metadata['location'] ?? 'Localhost · Metro Manila, PH (127.0.0.1)')
                                        <div x-data="{ showLoc: false }" style="position: relative; display: inline-block;" @click.outside="showLoc = false">
                                            <button
                                                type="button"
                                                @click="showLoc = !showLoc"
                                                style="background-color: rgba(248, 250, 252, 0.72); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); color: #192f52; border: 1px solid rgba(148, 163, 184, 0.55); border-radius: 9999px; padding: 0.24rem 0.75rem; font-size: 0.72rem; font-weight: 700; cursor: pointer; white-space: nowrap; box-shadow: 0 2px 6px rgba(15, 23, 42, 0.06);"
                                            >
                                                <span x-text="showLoc ? 'Hide location' : 'See location'">See location</span>
                                            </button>
                                            <div
                                                x-show="showLoc"
                                                x-cloak
                                                style="position: absolute; right: 0; top: calc(100% + 5px); min-width: 240px; background: rgba(255, 255, 255, 0.82); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px); color: #0f172a; border: 1px solid rgba(148, 163, 184, 0.5); border-radius: 0.7rem; padding: 0.65rem 0.85rem; font-size: 0.74rem; line-height: 1.4; box-shadow: 0 12px 28px rgba(15, 23, 42, 0.14); z-index: 40; white-space: normal;"
                                            >
                                                <p style="margin: 0; font-size: 0.64rem; font-weight: 800; letter-spacing: 0.05em; text-transform: uppercase; color: #1d4ed8;">RECORDED LOCATION</p>
                                                <p style="margin: 0.2rem 0 0 0; font-weight: 600;">{{ $locText }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-5 py-4 text-xs text-slate-600">
                                        @if (isset($event->metadata['from_role'], $event->metadata['to_role']))
                                            {{ $event->metadata['from_role'] }} → {{ $event->metadata['to_role'] }}
                                        @elseif (isset($event->metadata['is_active']))
                                            {{ $event->metadata['is_active'] ? 'Account enabled' : 'Account disabled' }}
                                        @elseif (isset($event->metadata['records_removed']))
                                            {{ $event->metadata['records_removed'] }} identities removed;
                                            {{ $event->metadata['records_blocked'] ?? 0 }} linked duplicates retained
                                        @elseif (isset($event->metadata['source']))
                                            {{ str($event->metadata['source'])->replace('_', ' ')->title() }}
                                        @elseif ($event->event_type === \App\Models\SecurityEvent::LOGIN_SUCCEEDED)
                                            Standard sign-in
                                        @elseif ($event->event_type === \App\Models\SecurityEvent::LOGGED_OUT)
                                            Session ended
                                        @elseif ($event->event_type === \App\Models\SecurityEvent::LOGIN_FAILED)
                                            Failed sign-in attempt
                                        @else
                                            Account security update
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-5 py-6 text-sm text-slate-500">No security or login events match the selected date and campus filters.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @include('livewire.partials.clean-pagination', ['paginator' => $events, 'label' => 'events'])
            </section>
        </div>
    </main>
    @if ($highlightEventId)
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var row = document.getElementById('security-event-{{ $highlightEventId }}');
                if (row) {
                    setTimeout(function () {
                        row.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }, 120);
                    setTimeout(function () {
                        row.style.backgroundColor = '';
                        row.style.boxShadow = '';
                    }, 5500);
                }
            });
        </script>
    @endif
</div>
