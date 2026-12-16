<div class="healthsync-dashboard" x-data x-init="window.addEventListener('scroll-activity-history', () => setTimeout(() => document.getElementById('activity-history-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 80))">
    <style>
        .staff-activity-pagination nav[role="navigation"] span,
        .staff-activity-pagination nav[role="navigation"] a,
        .staff-activity-pagination nav[role="navigation"] button {
            white-space: nowrap !important;
            min-width: 2.35rem;
            justify-content: center;
        }
    </style>
    @include('livewire.partials.clinical-navigation', ['active' => 'activity'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Clinic / Staff & Admin activity'])

        <div class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header>
                <p class="text-sm font-semibold uppercase tracking-wide text-blue-700">ACTIVITY LOG</p>
                <h1 class="mt-1 text-3xl font-semibold tracking-tight text-slate-900">Staff &amp; Admin activity</h1>
                <p class="mt-2 text-sm leading-6 text-slate-600">Navigation and button click history for {{ strtoupper(auth()->user()->campus ?: 'QC') }} campus staff and admins. Patient identifiers and clinical notes are excluded.</p>
            </header>

    @include('livewire.partials.ai-category-overview', [
                'title' => 'Staff & Admin Navigation & Click Audit Trail',
                'summary' => 'Here is where Clinic Staff and Admins inspect timestamped sidebar navigation and button click activity across the workspace. Filter by date range or action type, and export a privacy-safe CSV log that excludes all patient identifiers and clinical notes.',
                'details' => 'Audit scope: ' . $events->total()
    . ' matching workspace actions recorded within the selected date window.',
            ])

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap: 0.9rem; align-items: end;">
                    <label class="grid gap-1 text-sm font-medium text-slate-700">From
                        <input type="date" wire:model.live="fromDate" required class="rounded-lg border-slate-300" style="min-height: 2.55rem;">
                        @error('fromDate') <small class="text-rose-700">{{ $message }}</small> @enderror
                    </label>
                    <label class="grid gap-1 text-sm font-medium text-slate-700">To
                        <input type="date" wire:model.live="toDate" required class="rounded-lg border-slate-300" style="min-height: 2.55rem;">
                        @error('toDate') <small class="text-rose-700">{{ $message }}</small> @enderror
                    </label>
                    <label class="grid gap-1 text-sm font-medium text-slate-700">Action Type
                        <select wire:model.live="actionFilter" class="rounded-lg border-slate-300" style="min-width: 195px; padding-right: 2.25rem; min-height: 2.55rem;">
                            <option value="">All Actions</option>
                            <option value="sidebar">Sidebar Navigation</option>
                            <option value="button">Button Clicks</option>
                        </select>
                        @error('actionFilter') <small class="text-rose-700">{{ $message }}</small> @enderror
                    </label>
                    @if (auth()->user()->isAdmin())
                        <label class="grid gap-1 text-sm font-medium text-slate-700">Staff / Admin
                            <select wire:model.live="userFilter" class="rounded-lg border-slate-300" style="min-width: 195px; padding-right: 2.25rem; min-height: 2.55rem;">
                                <option value="">All Staff &amp; Admins</option>
                                @foreach ($staffUsers as $staffUser)
                                    <option value="{{ $staffUser->id }}">
                                        {{ $staffUser->name }} ({{ $staffUser->isAdmin() ? 'Admin' : 'Staff' }})
                                    </option>
                                @endforeach
                            </select>
                            @error('userFilter') <small class="text-rose-700">{{ $message }}</small> @enderror
                        </label>
                    @else
                        <p class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-600" style="min-height: 2.55rem; display: flex; align-items: center;">Showing your activity only.</p>
                    @endif
                    <div style="display: flex; gap: 0.5rem;">
                        <button type="button" wire:click="resetFilters" class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50" style="min-height: 2.55rem; cursor: pointer; white-space: nowrap;">Reset to today</button>
                    </div>
                </div>

                @php
                    $exportFilters = ['from' => $fromDate, 'to' => $toDate];
                    if ($actionFilter !== '') {
                        $exportFilters['action_type'] = $actionFilter;
                    }
                    if (auth()->user()->isAdmin() && $userFilter !== null) {
                        $exportFilters['user_id'] = $userFilter;
                    }
                @endphp
                <div style="margin-top: 1.15rem; padding-top: 0.95rem; border-top: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap;">
                    <a
                        href="{{ route('activity.export', $exportFilters) }}"
                        style="background-color: #f0fdf4; border: 1px solid #86efac; color: #166534;" class="inline-flex items-center gap-1.5 rounded-lg px-4 py-2 text-sm font-bold hover:opacity-90"
                    >Download filtered CSV</a>
                    <p class="text-xs text-slate-500" style="margin: 0;">Date ranges are limited to 90 days. Exports contain only click history and exclude patient or clinical details.</p>
                </div>
            </section>

            @if (session()->has('status'))
        <div
            wire:key="status-{{ md5((string) session('status') . microtime(true)) }}"
            x-data="{ show: true }"
            x-init="setTimeout(() => show = false, 4000)"
            x-show="show"
            x-transition.opacity.duration.300ms
            role="status"
            style="position: fixed; top: 1.25rem; right: 1.5rem; z-index: 9999; display: flex; align-items: center; gap: 0.75rem; max-width: 28rem; background: #f0f9ff; color: #0c2a47; border: 1px solid #7dd3fc; border-radius: 0.85rem; padding: 0.85rem 1.15rem; box-shadow: 0 12px 28px -4px rgba(15, 23, 42, 0.12), 0 4px 10px -2px rgba(15, 23, 42, 0.06); font-size: 0.85rem; font-weight: 600;"
        >
            <span style="width: 8px; height: 8px; border-radius: 9999px; background: #0284c7; flex-shrink: 0;"></span>
            <span style="flex: 1; line-height: 1.45;">{{ session('status') }}</span>
            <button type="button" @click="show = false" aria-label="Dismiss notification" style="display: inline-flex; align-items: center; justify-content: center; width: 1.5rem; height: 1.5rem; background: transparent; border: none; border-radius: 0.4rem; color: #075985; font-size: 1.1rem; line-height: 1; cursor: pointer; flex-shrink: 0;">&times;</button>
        </div>
    @endif

            <section id="activity-history-section" style="scroll-margin-top: 1.5rem;" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-5 py-4">
                    <h2 class="font-semibold text-slate-900">Click &amp; navigation history</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $events->total() }} matching click(s)</p>
                </div>
                <div class="table-scroll" role="region" aria-label="Scrollable staff and admin activity table" tabindex="0">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Time</th>
                                <th class="px-5 py-3">User</th>
                                <th class="px-5 py-3">Type</th>
                                <th class="px-5 py-3">Clicked Element</th>
                                <th class="px-5 py-3">Page</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($events as $event)
                                <tr wire:key="staff-activity-{{ $event->id }}">
                                    <td class="whitespace-nowrap px-5 py-4 text-slate-600">
                                        {{ \App\Support\ClinicTime::formatSystemTimestamp($event->created_at, 'M j, Y g:i:s A') }}
                                    </td>
                                    <td class="px-5 py-4">
                                        <div class="font-medium text-slate-900">{{ $event->user?->name ?? 'Unknown user' }}</div>
                                        <div class="text-xs text-slate-500">{{ $event->role === \App\Models\User::ROLE_ADMIN ? 'Admin' : 'Clinic Staff' }}</div>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4">
                                        @if ($event->action_type === 'sidebar')
                                            <span class="inline-flex items-center rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-medium text-indigo-700">Sidebar</span>
                                        @else
                                            <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700">Button</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-4 font-medium text-slate-900">
                                    @php
                                        $rawLabel = trim((string) ($event->element_label ?? ''));
                                        $rawLabel = preg_replace('/[^\x00-\x7F]/u', ' ', $rawLabel);
                                        $rawLabel = preg_replace('/\b(Rx)\s+/i', '', $rawLabel);
                                        $rawLabel = trim(preg_replace('/\s+/', ' ', $rawLabel));

                                        $knownNodes = [
                                            'Clinic overview', 'ADMINISTRATION', 'Provider schedules', 'Student & employee id',
                                            'Student identity', 'Staff & approvals', 'Clinic reports', 'CLINIC OPERATIONS',
                                            'Patient check-in', 'Appointments & queue', 'Medical supplies', 'PATIENT CARE',
                                            'Patient records', 'Medical records', 'Prescription records', 'Staff activity',
                                            'IDENTITY & ACTIVITY', 'My activity',
                                        ];
                                        foreach ($knownNodes as $node) {
                                            $rawLabel = preg_replace_callback('/(?<=\S)\s+(' . preg_quote($node, '/') . ')/i', fn($m) => ' → ' . $m[1], $rawLabel);
                                        }
                                        $rawLabel = preg_replace_callback('/\b(ADMINISTRATION|CLINIC OPERATIONS|PATIENT CARE|IDENTITY & ACTIVITY)\b/', fn($m) => ucfirst(strtolower($m[1])), $rawLabel);
                                    @endphp
                                    {{ preg_replace('/Student\s*(?:&|&amp;)\s*employee\s*(?:identities|identity|id\.{0,3}|[a-z.]*)/i', 'Student identities', $rawLabel) }}
                                </td>
                                    <td class="px-5 py-4 font-mono text-xs text-slate-500">{{ $event->page_url }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-5 py-8 text-center text-sm text-slate-500">No click history matches these filters.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($events->hasPages())
                    @include('livewire.partials.clean-pagination', ['paginator' => $events, 'label' => 'clicks'])
                @endif
            </section>
        </div>
            <div style="height: 4.5rem;" aria-hidden="true"></div>
    </main>
</div>
