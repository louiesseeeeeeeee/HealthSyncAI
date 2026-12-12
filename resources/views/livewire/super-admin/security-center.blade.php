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

            <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5">
                <h2 class="font-semibold text-amber-950">Session inventory unavailable</h2>
                <p class="mt-1 text-sm leading-6 text-amber-900">A last-seen timestamp is not proof of an active session. This installation does not yet expose a verified, revocable session inventory.</p>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-5 py-4">
                    <h2 class="font-semibold text-slate-900">Recent security events</h2>
                    <p class="mt-1 text-sm text-slate-500">Latest 100 events. Login identifiers are stored only as keyed fingerprints and are not displayed.</p>
                </div>
                <div class="table-scroll" role="region" aria-label="Scrollable security events table" tabindex="0">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                            <tr><th class="px-5 py-3">Time</th><th class="px-5 py-3">Event</th><th class="px-5 py-3">Actor</th><th class="px-5 py-3">Target</th><th class="px-5 py-3">Details</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($events as $event)
                                <tr wire:key="security-event-{{ $event->id }}">
                                    <td class="whitespace-nowrap px-5 py-4 text-slate-600">{{ \App\Support\ClinicTime::formatSystemTimestamp($event->occurred_at, 'M j, Y g:i:s A') }}</td>
                                    <td class="px-5 py-4 font-medium text-slate-900">{{ str($event->event_type)->replace(['.', '_'], ' ')->title() }}</td>
                                    <td class="px-5 py-4">{{ $event->actor?->name ?: 'System / unknown' }}</td>
                                    <td class="px-5 py-4">
                                        @if ($event->target)
                                            {{ $event->target->name }} <span class="text-xs text-slate-500">· {{ $event->target->roleLabel() }}</span>
                                        @else
                                            —
                                        @endif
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
                                        @else
                                            —
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-5 py-6 text-sm text-slate-500">No security events have been recorded yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>
</div>
