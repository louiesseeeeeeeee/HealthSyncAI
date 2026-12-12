<div class="healthsync-dashboard">
    @include('livewire.partials.clinical-navigation', ['active' => 'activity'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Clinic / Staff activity'])

        <div class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header>
                <p class="text-sm font-semibold uppercase tracking-wide text-blue-700">ACTIVITY LOG</p>
                <h1 class="mt-1 text-3xl font-semibold tracking-tight text-slate-900">Staff activity</h1>
                <p class="mt-2 text-sm leading-6 text-slate-600">Audited workflow actions only. Patient identifiers, clinical notes, and prescription details are excluded from this view and CSV exports.</p>
            </header>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <form class="grid grid-cols-1 items-end gap-4 sm:grid-cols-2 lg:grid-cols-4" wire:submit="applyFilters">
                    <label class="grid gap-1 text-sm font-medium text-slate-700">From
                        <input type="date" wire:model="fromDate" required class="rounded-lg border-slate-300">
                        @error('fromDate') <small class="text-rose-700">{{ $message }}</small> @enderror
                    </label>
                    <label class="grid gap-1 text-sm font-medium text-slate-700">To
                        <input type="date" wire:model="toDate" required class="rounded-lg border-slate-300">
                        @error('toDate') <small class="text-rose-700">{{ $message }}</small> @enderror
                    </label>
                    @if (auth()->user()->isAdmin())
                        <label class="grid gap-1 text-sm font-medium text-slate-700">Clinic Staff
                            <select wire:model="userFilter" class="rounded-lg border-slate-300">
                                <option value="">All Clinic Staff</option>
                                @foreach ($staffUsers as $staffUser)
                                    <option value="{{ $staffUser->id }}">{{ $staffUser->name }}</option>
                                @endforeach
                            </select>
                            @error('userFilter') <small class="text-rose-700">{{ $message }}</small> @enderror
                        </label>
                    @else
                        <p class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-600">Showing your activity only.</p>
                    @endif
                    <button type="submit" class="rounded-lg bg-[#192f52] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#29456c]">Apply filters</button>
                </form>

                @php
                    $exportFilters = ['from' => $fromDate, 'to' => $toDate];
                    if (auth()->user()->isAdmin() && $userFilter !== null) {
                        $exportFilters['user_id'] = $userFilter;
                    }
                @endphp
                <a
                    href="{{ route('activity.export', $exportFilters) }}"
                    class="mt-4 inline-flex rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                >Download filtered CSV</a>
                <p class="mt-2 text-xs text-slate-500">Date ranges are limited to 90 days. Exports contain only audited actions and exclude patient or clinical details.</p>
            </section>

            @if (session()->has('status'))
                <p class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900" role="status">{{ session('status') }}</p>
            @endif

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-5 py-4">
                    <h2 class="font-semibold text-slate-900">Audited workflow activity</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $events->total() }} matching event(s)</p>
                </div>
                <div class="table-scroll" role="region" aria-label="Scrollable staff activity table" tabindex="0">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Time</th>
                                <th class="px-5 py-3">Staff member</th>
                                <th class="px-5 py-3">Action</th>
                                <th class="px-5 py-3">Source</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($events as $event)
                                <tr wire:key="staff-activity-{{ $event->id }}">
                                    <td class="whitespace-nowrap px-5 py-4 text-slate-600">{{ \App\Support\ClinicTime::formatSystemTimestamp($event->occurred_at, 'M j, Y g:i:s A') }}</td>
                                    <td class="px-5 py-4">{{ $event->actor?->name ?? 'Unknown staff member' }}</td>
                                    <td class="px-5 py-4 font-medium text-slate-900">{{ str($event->event_type)->afterLast('.')->replace('_', ' ')->title() }}</td>
                                    <td class="px-5 py-4 text-slate-600">{{ str($event->metadata['source'] ?? '')->replace('_', ' ')->title() }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-5 py-8 text-center text-sm text-slate-500">No audited staff activity matches these filters.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($events->hasPages())
                    <div class="border-t border-slate-200 px-5 py-4">{{ $events->links() }}</div>
                @endif
            </section>
        </div>
    </main>
</div>
