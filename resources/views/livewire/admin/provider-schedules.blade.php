<div class="pb-28 healthsync-dashboard">
    @include('livewire.partials.clinical-navigation', ['active' => 'provider-schedules'])

    <main class="main-content pb-32">
        @include('livewire.partials.workspace-topbar', ['section' => 'Administration / Provider schedules'])

        <div class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-wide text-blue-700">CLINIC SCHEDULER &amp; HOURS</p>
                    <h1 class="mt-1 text-3xl font-semibold tracking-tight text-slate-900">Physician, Dentist &amp; Nurse Schedules</h1>
                    <p class="mt-2 text-sm leading-6 text-slate-600">
                        Configure Mon–Fri &amp; Saturday clinic hours (Sundays are closed) and assign fixed duty schedules for {{ strtoupper(auth()->user()->campus ?: 'QC') }} campus providers.
                    </p>
                </div>
                <button
                    type="button"
                    wire:click="$toggle('showAddProvider')"
                    class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                >
                    {{ $showAddProvider ? 'Close Provider Form' : '+ Add Provider / Nurse' }}
                </button>
            </header>
            @if (session()->has('status') || session()->has('status_error'))
                @php
                    $isErrorToast = session()->has('status_error');
                    $toastMsg = $isErrorToast ? session('status_error') : session('status');
                    $toastStyle = $isErrorToast
                        ? 'background-color: #fef2f2; color: #991b1b; border: 1px solid #fecaca;'
                        : 'background-color: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0;';
                    $btnColor = $isErrorToast ? '#b91c1c' : '#047857';
                @endphp
                <div
                    wire:key="status-toast-{{ md5($toastMsg . microtime()) }}"
                    x-data="{ show: true }"
                    x-init="setTimeout(() => show = false, 5000)"
                    x-show="show"
                    x-transition:enter="transition ease-out duration-200"
                    x-transition:enter-start="opacity-0 translate-y-2"
                    x-transition:enter-end="opacity-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-200"
                    x-transition:leave-start="opacity-100 translate-y-0"
                    x-transition:leave-end="opacity-0 -translate-y-2"
                    style="position: fixed; top: 1.25rem; right: 1.25rem; z-index: 99999; {{ $toastStyle }} padding: 0.75rem 1rem; border-radius: 0.75rem; box-shadow: 0 10px 25px rgba(15, 23, 42, 0.14); display: flex; align-items: center; gap: 0.75rem; font-size: 0.875rem; font-weight: 600;"
                    role="status"
                >
                    <span>{{ $toastMsg }}</span>
                    <button type="button" @click="show = false" aria-label="Dismiss notification" style="background: transparent; border: 0; color: {{ $btnColor }}; font-size: 1.1rem; line-height: 1; cursor: pointer; padding: 0.15rem 0.35rem;">&times;</button>
                </div>
            @endif

            {{-- Clinic Working Hours Setter (Weekdays, Saturday, Sunday Closed) --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">Clinic Working Hours</h2>
                        <p class="text-xs text-slate-500">HealthSyncAI &amp; online booking automatically use these hours. Sundays are permanently closed.</p>
                    </div>
                </div>

                <form wire:submit="saveClinicHours" class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-4">
                    {{-- Weekdays (Mon–Fri) --}}
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-semibold text-slate-900">Mon – Fri</span>
                            <label class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-700">
                                <input type="checkbox" wire:model.live="weekday_open" class="rounded border-slate-300 text-blue-700">
                                Open
                            </label>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="grid gap-1 text-xs font-medium text-slate-700">
                                Open
                                <input type="time" wire:model="weekday_start" @disabled(! $weekday_open) class="rounded-lg border-slate-300 bg-white text-sm disabled:opacity-50">
                            </label>
                            <label class="grid gap-1 text-xs font-medium text-slate-700">
                                Close
                                <input type="time" wire:model="weekday_end" @disabled(! $weekday_open) class="rounded-lg border-slate-300 bg-white text-sm disabled:opacity-50">
                            </label>
                        </div>
                    </div>

                    {{-- Saturday --}}
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-semibold text-slate-900">Saturday</span>
                            <label class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-700">
                                <input type="checkbox" wire:model.live="saturday_open" class="rounded border-slate-300 text-blue-700">
                                Open
                            </label>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="grid gap-1 text-xs font-medium text-slate-700">
                                Open
                                <input type="time" wire:model="saturday_start" @disabled(! $saturday_open) class="rounded-lg border-slate-300 bg-white text-sm disabled:opacity-50">
                            </label>
                            <label class="grid gap-1 text-xs font-medium text-slate-700">
                                Close
                                <input type="time" wire:model="saturday_end" @disabled(! $saturday_open) class="rounded-lg border-slate-300 bg-white text-sm disabled:opacity-50">
                            </label>
                        </div>
                    </div>

                    {{-- Sunday (Closed) --}}
                    <div class="flex flex-col justify-between rounded-xl border border-rose-100 bg-rose-50/60 p-4">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-semibold text-slate-900">Sunday</span>
                            <span class="rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-semibold text-rose-700">Closed</span>
                        </div>
                        <p class="mt-2 text-xs leading-5 text-slate-600">
                            Clinic is closed every Sunday. Sunday bookings and duty assignments are automatically blocked.
                        </p>
                    </div>

                    {{-- Lunch Break & Save --}}
                    <div class="flex flex-col justify-between rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
                        <div>
                            <span class="text-sm font-semibold text-slate-900">Daily Lunch Break</span>
                            <div class="mt-2 grid grid-cols-2 gap-2">
                                <label class="grid gap-1 text-xs font-medium text-slate-700">
                                    Start
                                    <input type="time" wire:model="lunch_start" class="rounded-lg border-slate-300 bg-white text-sm">
                                </label>
                                <label class="grid gap-1 text-xs font-medium text-slate-700">
                                    End
                                    <input type="time" wire:model="lunch_end" class="rounded-lg border-slate-300 bg-white text-sm">
                                </label>
                            </div>
                        </div>
                        <button type="submit" class="w-full rounded-lg bg-[#192f52] px-4 py-2 text-sm font-semibold text-white hover:bg-[#29456c]">
                            Save Clinic Hours
                        </button>
                    </div>
                </form>
            </section>
            @if ($showAddProvider)
                <section class="rounded-2xl border border-blue-200 bg-blue-50/50 p-5 shadow-sm">
                    <h2 class="text-base font-semibold text-slate-900">Register Physician, Dentist, or Nurse</h2>
                    <form wire:submit="saveProvider" class="mt-4 grid grid-cols-1 items-end gap-4 sm:grid-cols-4">
                        <label class="grid gap-1 text-sm font-medium text-slate-700">
                            Full Name
                            <input type="text" wire:model="new_provider_name" placeholder="e.g., Dr. Maria Santos" required class="rounded-lg border-slate-300 bg-white">
                            @error('new_provider_name') <small class="text-rose-700">{{ $message }}</small> @enderror
                        </label>
                        <label class="grid gap-1 text-sm font-medium text-slate-700">
                            Role / Specialty
                            <select wire:model="new_provider_type" class="rounded-lg border-slate-300 bg-white">
                                <option value="physician">Physician</option>
                                <option value="dentist">Dentist</option>
                                    <option value="nurse">Clinic Nurse / Staff</option>
                            </select>
                            @error('new_provider_type') <small class="text-rose-700">{{ $message }}</small> @enderror
                        </label>
                        <label class="grid gap-1 text-sm font-medium text-slate-700">
                            Link User Account (Optional)
                            <select wire:model="new_provider_user_id" class="rounded-lg border-slate-300 bg-white">
                                <option value="">-- No linked account --</option>
                                @foreach ($campusDoctorAccounts as $acc)
                                    <option value="{{ $acc->id }}">{{ $acc->name }} ({{ ucfirst($acc->role) }})</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="rounded-lg bg-[#192f52] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#29456c]">
                            Save Provider
                        </button>
                    </form>
                </section>
            @endif

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-lg font-semibold text-slate-900">
                    {{ $editingScheduleId ? 'Edit Duty Schedule' : 'Assign Fixed Schedule (Every Mon–Sat or Specific Dates)' }}
                </h2>

                @if ($providers->isEmpty())
                    <p class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                        No physicians or dentists found for this campus yet. Click <strong>+ Add Provider / Nurse</strong> above to add one first.
                    </p>
                @else
                    <form wire:submit="saveSchedule" class="mt-4 space-y-4">
                        <div class="grid grid-cols-1 items-end gap-4 sm:grid-cols-2 lg:grid-cols-5">
                            <label class="grid gap-1 text-sm font-medium text-slate-700 lg:col-span-2">
                                Physician / Dentist / Nurse
                                <select wire:model="clinic_provider_id" required class="rounded-lg border-slate-300">
                                    <option value="">Select provider...</option>
                                    @foreach ($providers as $provider)
                                        <option value="{{ $provider->id }}">
                                            {{ $provider->name }} ({{ ucfirst($provider->provider_type) }})
                                        </option>
                                    @endforeach
                                </select>
                                @error('clinic_provider_id') <small class="text-rose-700">{{ $message }}</small> @enderror
                            </label>

                            <label class="grid gap-1 text-sm font-medium text-slate-700">
                                Start Time
                                <input type="time" wire:model="start_time" required class="rounded-lg border-slate-300">
                                @error('start_time') <small class="text-rose-700">{{ $message }}</small> @enderror
                            </label>

                            <label class="grid gap-1 text-sm font-medium text-slate-700">
                                End Time
                                <input type="time" wire:model="end_time" required class="rounded-lg border-slate-300">
                                @error('end_time') <small class="text-rose-700">{{ $message }}</small> @enderror
                            </label>

                            <label class="grid gap-1 text-sm font-medium text-slate-700">
                                Status
                                <select wire:model="availability_status" class="rounded-lg border-slate-300">
                                    <option value="available">Available</option>
                                    <option value="unavailable">Unavailable / Off</option>
                                </select>
                                @error('availability_status') <small class="text-rose-700">{{ $message }}</small> @enderror
                            </label>
                        </div>

                        @if (! $editingScheduleId)
                            {{-- Fixed Weekly Days Selector (Every Monday, Every Tuesday, etc.) --}}
                            <div class="rounded-xl border border-blue-100 bg-blue-50/50 p-4 space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <p class="text-xs font-semibold uppercase tracking-wide text-blue-800">Fixed Weekly Days</p>
                                        <p class="text-xs text-slate-600">Select the recurring days of the week for this provider (Sundays are closed).</p>
                                    </div>
                                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700">
                                        Apply for:
                                        <select wire:model.live="repeat_weeks" class="rounded-lg border-slate-300 bg-white py-1 text-xs font-semibold">
                                            <option value="1">Next 1 Week</option>
                                            <option value="2">Next 2 Weeks</option>
                                            <option value="4">Next 4 Weeks (1 Month)</option>
                                            <option value="8">Next 8 Weeks (2 Months)</option>
                                            <option value="12">Next 12 Weeks (3 Months)</option>
                                        </select>
                                    </label>
                                </div>

                                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
                                    @foreach ([
                                        1 => 'Every Monday',
                                        2 => 'Every Tuesday',
                                        3 => 'Every Wednesday',
                                        4 => 'Every Thursday',
                                        5 => 'Every Friday',
                                        6 => 'Every Saturday',
                                    ] as $dayNum => $dayLabel)
                                        <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-800 hover:border-blue-400">
                                            <input
                                                type="checkbox"
                                                wire:model.live="selected_weekdays"
                                                value="{{ $dayNum }}"
                                                class="rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                                            >
                                            <span>{{ $dayLabel }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <div style="display: flex; align-items: center; gap: 0.75rem; margin: 1.25rem 0;">
                            <div style="flex: 1; height: 1px; background-color: #cbd5e1;"></div>
                            <span style="font-size: 0.72rem; font-weight: 700; letter-spacing: 0.08em; color: #64748b; text-transform: uppercase;">OR</span>
                            <div style="flex: 1; height: 1px; background-color: #cbd5e1;"></div>
                        </div>

                        {{-- Selected Dates Preview & Custom Date Picker --}}
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                            <div class="flex flex-wrap items-end justify-between gap-3">
                                <div class="flex flex-wrap items-end gap-2">
                                    <label class="grid gap-1 text-xs font-semibold uppercase tracking-wide text-slate-600">
                                        Pick Individual Date (Mon–Sat)
                                        <input type="date" wire:model="date_picker_input" class="rounded-lg border-slate-300 bg-white text-sm">
                                    </label>
                                    <button type="button" wire:click="addSelectedDate" class="rounded-lg bg-blue-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-800">
                                        + Add Date
                                    </button>
                                </div>

                                @if (! $editingScheduleId && count($selected_dates) > 0)
                                    <button type="button" wire:click="clearSelectedDates" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100">
                                        Clear All ({{ count($selected_dates) }})
                                    </button>
                                @endif
                            </div>

                            @error('date_picker_input') <small class="block text-rose-700">{{ $message }}</small> @enderror

                            <div class="flex flex-wrap gap-2 pt-1 max-h-36 overflow-y-auto">
                                @forelse ($selected_dates as $dateChip)
                                    <span class="inline-flex items-center gap-1.5 rounded-full border border-blue-200 bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-900">
                                        {{ \Carbon\Carbon::parse($dateChip)->format('D, M j, Y') }}
                                        <button type="button" wire:click="removeSelectedDate('{{ $dateChip }}')" class="text-blue-600 hover:text-rose-700" title="Remove date">&times;</button>
                                    </span>
                                @empty
                                    <span class="text-xs text-slate-500">Check recurring days above (e.g. Every Monday) or add individual dates to schedule.</span>
                                @endforelse
                            </div>
                            @error('selected_dates') <small class="block text-rose-700">{{ $message }}</small> @enderror
                        </div>

                        <div class="grid grid-cols-1 items-end gap-4 sm:grid-cols-3">
                            <label class="grid gap-1 text-sm font-medium text-slate-700 sm:col-span-2">
                                Notes / Remarks (Optional)
                                <input type="text" wire:model="reason" placeholder="e.g., Fixed Monday & Wednesday dental clinic" class="rounded-lg border-slate-300">
                                @error('reason') <small class="text-rose-700">{{ $message }}</small> @enderror
                            </label>

                            <div class="flex gap-2">
                                <button type="submit" class="flex-1 rounded-lg bg-[#192f52] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#29456c]">
                                    {{ $editingScheduleId ? 'Update Schedule' : 'Save Fixed Schedule (' . count($selected_dates) . ')' }}
                                </button>
                                @if ($editingScheduleId)
                                    <button type="button" wire:click="resetForm" class="rounded-lg border border-slate-300 px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                        Cancel
                                    </button>
                                @endif
                            </div>
                        </div>
                    </form>
                @endif
            </section>
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 bg-slate-50/70 px-6 py-4">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">Posted duty schedules</h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            {{ $schedules->total() }} schedule(s) found
                            @if($filterDateFrom !== '' || $filterProviderType !== '')
                                <span class="ml-1.5 inline-flex items-center rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-medium text-blue-700">
                                    Filtered{{ $filterDateFrom !== '' ? ' on ' . \Carbon\Carbon::parse($filterDateFrom)->format('M j, Y') : '' }}{{ $filterProviderType !== '' ? ' • ' . ucfirst($filterProviderType) . 's' : '' }}
                                </span>
                            @endif
                        </p>
                    </div>
                    <form wire:submit="applyFilters" class="flex flex-wrap items-end gap-2.5">
                        <label class="flex flex-col gap-1 text-xs font-medium text-slate-600">
                            <span>Date</span>
                            <input type="date" wire:model="filterDateFromInput" class="h-9 rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:outline-none">
                        </label>
                        <label class="flex flex-col gap-1 text-xs font-medium text-slate-600">
                            <span>Provider Role</span>
                            <select wire:model="filterProviderTypeInput" class="h-9 rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:outline-none">
                                <option value="">All Roles</option>
                                <option value="physician">Physicians Only</option>
                                <option value="dentist">Dentists Only</option>
                                <option value="nurse">Clinic Nurses / Staff Only</option>
                            </select>
                        </label>
                        <button type="submit" class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#192f52] px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-[#244273]">
                            <span wire:loading.remove wire:target="applyFilters">Apply Filter</span>
                            <span wire:loading wire:target="applyFilters">Applying...</span>
                        </button>
                        @if($filterDateFrom !== '' || $filterProviderType !== '' || $filterDateFromInput !== '' || $filterProviderTypeInput !== '')
                            <button type="button" wire:click="resetFilters" class="inline-flex h-9 items-center rounded-lg border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">
                                Reset
                            </button>
                        @endif
                    </form>
                </div>

                <div class="table-scroll" role="region" aria-label="Scrollable provider schedules table" tabindex="0">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Date</th>
                                <th class="px-5 py-3">Provider</th>
                                <th class="px-5 py-3">Duty Hours</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="px-5 py-3">Notes</th>
                                <th class="px-5 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($schedules as $schedule)
                                <tr wire:key="provider-schedule-{{ $schedule->id }}">
                                    <td class="whitespace-nowrap px-5 py-4 font-medium text-slate-900">
                                        {{ $schedule->scheduled_date->format('D, M j, Y') }}
                                    </td>
                                    <td class="px-5 py-4">
                                        <div class="font-semibold text-slate-900">{{ $schedule->clinicProvider?->name ?? 'Unknown' }}</div>
                                        <div class="text-xs text-slate-500">{{ ucfirst($schedule->clinicProvider?->provider_type ?? 'Provider') }}</div>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-slate-700">
                                        {{ \Carbon\Carbon::parse($schedule->start_time)->format('g:i A') }} – {{ \Carbon\Carbon::parse($schedule->end_time)->format('g:i A') }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4">
                                        @if ($schedule->availability_status === 'available')
                                            <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700">Available</span>
                                        @else
                                            <span class="inline-flex items-center rounded-full bg-rose-50 px-2.5 py-0.5 text-xs font-medium text-rose-700">Unavailable</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-4 text-slate-600">{{ $schedule->reason ?: '—' }}</td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right space-x-2">
                                        <button type="button" wire:click="editSchedule({{ $schedule->id }})" @click="window.scrollTo({ top: 240, behavior: 'smooth' })" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                            Edit
                                        </button>
                                        <button x-on:click.prevent="$dispatch('open-action-confirm', { title: 'Confirm Deletion', message: `Delete this schedule?`, type: 'danger', run: () => $wire.deleteSchedule({{ $schedule->id }}) })" type="button" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100">
                                            Delete
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-5 py-8 text-center text-sm text-slate-500">
                                        No schedules posted yet. Check recurring days above (like Every Monday) or add dates to assign schedules.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($schedules->hasPages())
                    @include('livewire.partials.clean-pagination', ['paginator' => $schedules, 'label' => 'schedules'])
                @endif
            </section>
        </div>
    </main>
</div>
