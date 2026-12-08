<x-app-layout>
@php($hasClinicalWorkspace = auth()->user()->hasWorkspaceAccess() && (auth()->user()->isClinicStaff() || auth()->user()->isAdmin()))
<div @class(['healthsync-dashboard', 'no-sidebar' => ! $hasClinicalWorkspace])>
    @if ($hasClinicalWorkspace)
        @include('livewire.partials.clinical-navigation', ['active' => 'dashboard'])
    @endif

    <div @class([
        'main-content' => $hasClinicalWorkspace,
        'pending-content' => ! $hasClinicalWorkspace,
    ])>
        @if ($hasClinicalWorkspace)
            @include('livewire.partials.workspace-topbar', ['section' => auth()->user()->isAdmin() ? 'Administration / Clinic overview' : 'Clinic / Overview'])
        @else
            <header class="pending-header">
                <a href="{{ route('login') }}" class="pending-brand"><x-wcc-logo image-class="h-8 w-auto" /> HealthSyncAI</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="small-outline-button destructive-action">Sign out</button>
                </form>
            </header>
        @endif

        <div class="mx-auto max-w-7xl space-y-6">
            @if (session('status'))
                <p class="rounded-2xl border border-blue-200 bg-blue-50 px-5 py-4 text-sm text-blue-900" role="status">{{ session('status') }}</p>
            @endif

            @if (! auth()->user()->hasWorkspaceAccess())
                <section class="rounded-3xl border border-amber-200 bg-amber-50 p-6 sm:p-8">
                    <p class="text-sm font-semibold uppercase tracking-wide text-amber-800">Workspace access is {{ auth()->user()->approval_status }}</p>
                    <h2 class="mt-2 text-2xl font-semibold text-slate-900">
                        @if (auth()->user()->approval_status === \App\Models\User::APPROVAL_PENDING)
                            Your application is awaiting review
                        @elseif (auth()->user()->approval_status === \App\Models\User::APPROVAL_REJECTED)
                            Your application was not accepted
                        @elseif (! auth()->user()->is_active)
                            Your account is inactive
                        @else
                            Your application is awaiting review
                        @endif
                    </h2>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-700">You can sign in to check your application status, but workspace data remains unavailable until an administrator approves and activates your account.</p>
                </section>
            @elseif (auth()->user()->isClinicStaff())
                <section class="rounded-3xl border border-blue-100 bg-white p-6 shadow-sm sm:p-8">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p class="text-sm font-semibold text-blue-700">CLINIC WORKFLOW</p>
                            <h2 class="mt-2 text-2xl font-semibold text-slate-900">Good morning, {{ auth()->user()->first_name ?: auth()->user()->name }}</h2>
                            <p class="mt-2 text-sm text-slate-500">Patient and care-team tools for authorized clinic staff.</p>
                        </div>
                        <a href="{{ route('patients') }}" class="rounded-lg bg-[#192f52] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#29456c]">Open patient directory</a>
                    </div>
                    <div class="mt-7 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        @foreach ($stats as $label => $value)
                            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-5">
                                <p class="text-sm text-slate-500">{{ $label }}</p>
                                <p class="mt-3 text-3xl font-semibold text-slate-900">{{ $value }}</p>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <a href="{{ route('check-ins.index') }}" class="rounded-xl border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700 hover:border-blue-300 hover:bg-blue-50">Review patient check-ins</a>
                        <a href="{{ route('appointments') }}" class="rounded-xl border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700 hover:border-blue-300 hover:bg-blue-50">Appointments and queue</a>
                        <a href="{{ route('patients') }}" class="rounded-xl border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700 hover:border-blue-300 hover:bg-blue-50">Patient records</a>
                        <a href="{{ route('prescriptions') }}" class="rounded-xl border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700 hover:border-blue-300 hover:bg-blue-50">Prescription records</a>
                    </div>
                </section>
                <section class="grid grid-cols-1 gap-6 lg:grid-cols-[1.4fr_.8fr]">
                    <div class="min-w-0 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h2 class="text-lg font-semibold text-slate-900">Patient check-in review</h2>
                                <p class="mt-1 text-sm text-slate-500">Verify patient details before adding check-ins to the queue.</p>
                            </div>
                            <a href="{{ route('check-ins.index') }}" class="shrink-0 text-sm font-semibold text-[#315d96]">View all</a>
                        </div>
                        <div class="mt-4 divide-y divide-slate-100">
                            @forelse ($pendingCheckIns as $checkIn)
                                <a wire:key="dashboard-check-in-{{ $checkIn->id }}" href="{{ route('check-ins.index') }}" class="flex min-w-0 flex-wrap items-center justify-between gap-4 py-3">
                                    <span class="min-w-0">
                                        <span class="block break-words text-sm font-semibold text-slate-900">{{ $checkIn->full_name }}</span>
                                        <span class="block text-xs text-slate-500">{{ \App\Support\ClinicTime::formatSystemTimestamp($checkIn->created_at, 'h:i A') }} · QR check-in</span>
                                    </span>
                                    <span class="shrink-0 text-sm font-semibold text-[#315d96]">Review →</span>
                                </a>
                            @empty
                                <p class="py-5 text-sm text-slate-500">No check-ins are awaiting review.</p>
                            @endforelse
                        </div>
                    </div>
                    <aside class="rounded-2xl bg-[#192f52] p-6 text-white">
                        <p class="text-xs font-semibold uppercase tracking-wide text-blue-200">Decision support</p>
                        <h2 class="mt-2 text-xl font-semibold">Queue-end wait estimate</h2>
                        <p class="mt-4 text-4xl font-semibold">{{ $estimatedQueueWait }} <span class="text-base font-medium text-slate-300">min</span></p>
                        <p class="mt-3 text-xs font-medium text-blue-100">
                            {{ $waitingTimeModel['is_trained'] ? 'Local model prediction' : 'Initial baseline — collecting queue history' }}
                        </p>
                        <p class="mt-2 border-t border-white/15 pt-4 text-xs leading-5 text-slate-300">
                            {{ $waitingTimeModel['training_samples'] }} completed queue observations.
                            @if (! $waitingTimeModel['is_trained'])
                                Training starts after {{ $waitingTimeModel['minimum_training_samples'] }} observations.
                            @endif
                            @if ($waitingTimeModel['holdout_mae_minutes'] !== null)
                                Chronological holdout MAE: {{ $waitingTimeModel['holdout_mae_minutes'] }} min
                                across {{ $waitingTimeModel['holdout_samples'] }} queues.
                            @else
                                Holdout MAE is available after {{ $waitingTimeModel['minimum_holdout_samples'] }} observations.
                            @endif
                            Planning guidance only, not medical judgment.
                        </p>
                    </aside>
                </section>
                <section class="min-w-0 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="text-lg font-semibold text-slate-900">Live queue</h2>
                            <p class="mt-1 text-sm text-slate-500">Queue monitoring for today.</p>
                        </div>
                        <a href="{{ route('check-ins.index', ['statusFilter' => 'queue']) }}" class="shrink-0 text-sm font-semibold text-blue-700">Manage queue →</a>
                    </div>
                    <div class="mt-4 grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                        @forelse ($todayQueue as $queueEntry)
                            <article wire:key="dashboard-queue-{{ $queueEntry->id }}" class="min-w-0 rounded-2xl bg-slate-50 p-4">
                                <a href="{{ route('patients.show', $queueEntry->patient_id) }}" class="block rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-600">
                                    <p class="text-xs font-semibold text-blue-700">Q-{{ str_pad((string) $queueEntry->queue_number, 3, '0', STR_PAD_LEFT) }}</p>
                                    <p class="mt-2 break-words text-sm font-semibold text-slate-900">{{ $queueEntry->patient->full_name }}</p>
                                    <p class="mt-1 text-xs text-slate-500">{{ str($queueEntry->status)->replace('_', ' ')->title() }}</p>
                                    @if ($queueEntry->status === 'registered' && isset($waitPredictions[$queueEntry->id]))
                                        <p class="mt-2 text-xs font-medium text-blue-700">~{{ $waitPredictions[$queueEntry->id]['wait_minutes'] }} min wait</p>
                                    @endif
                                    <span class="mt-3 block text-xs font-semibold text-blue-700">Open patient record →</span>
                                </a>
                                @if ($queueEntry->patient->identity?->identity_type === 'student' && $queueEntry->patient->identity->identity_verified_at)
                                    <a href="{{ route('student-clinic-records', $queueEntry->patient) }}" class="mt-3 inline-block text-xs font-semibold text-cyan-800 underline">Student clinic records →</a>
                                @endif
                            </article>
                        @empty
                            <p class="py-4 text-sm text-slate-500">No patients are currently in the queue.</p>
                        @endforelse
                    </div>
                </section>
                @if ($recentReschedules->isNotEmpty())
                    <section class="min-w-0 rounded-3xl border border-amber-200 bg-white p-6 shadow-sm">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h2 class="text-lg font-semibold text-slate-900">Recent reschedules</h2>
                                <p class="mt-1 text-sm text-slate-500">Patient schedule changes for clinic staff to review.</p>
                            </div>
                            <a href="{{ route('appointments') }}" class="shrink-0 text-sm font-semibold text-blue-700">Manage appointments →</a>
                        </div>
                        <div class="mt-4 divide-y divide-slate-100">
                            @foreach ($recentReschedules as $history)
                                <article wire:key="dashboard-reschedule-{{ $history->id }}" class="flex min-w-0 flex-wrap items-start justify-between gap-3 py-3">
                                    <div class="min-w-0">
                                        <p class="break-words text-sm font-semibold text-slate-900">{{ $history->appointment->patient->full_name }}</p>
                                        <p class="mt-1 break-words text-sm text-slate-600">
                                            {{ $history->previous_scheduled_at->format('M j, Y · g:i A') }}
                                            <span aria-hidden="true">→</span>
                                            {{ $history->new_scheduled_at->format('M j, Y · g:i A') }}
                                        </p>
                                        <p class="mt-1 text-xs text-slate-500">
                                            {{ $history->initiated_by === 'patient' ? 'Patient self-service' : 'Clinic staff' }}
                                            · {{ \App\Support\ClinicTime::formatSystemTimestamp($history->created_at, 'M j, Y g:i A') }}
                                        </p>
                                    </div>
                                    <a href="{{ route('appointments', ['patient' => $history->appointment->patient_id]) }}" class="shrink-0 text-sm font-semibold text-blue-700">Open appointment</a>
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endif
            @elseif (auth()->user()->isAdmin())
                <section x-data="{ adminTab: 'summary' }" class="rounded-3xl border border-blue-100 bg-white p-6 shadow-sm sm:p-8">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p class="text-sm font-semibold text-blue-700">ADMINISTRATION</p>
                            <h2 class="mt-2 text-2xl font-semibold text-slate-900">Clinic overview</h2>
                            <p class="mt-2 text-sm text-slate-500">Review school identity totals, clinic capacity, and audited staff activity.</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <a href="{{ route('admin.accounts') }}" class="rounded-lg bg-[#192f52] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#29456c]">Manage accounts</a>
                            <a href="{{ route('activity') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Staff activity</a>
                        </div>
                    </div>
                    <p class="mt-6 text-sm text-slate-600">This overview shows aggregate clinic activity only. Patient records and queue details remain restricted to authorized clinic staff.</p>
                    <div class="mt-6 flex gap-2 border-b border-slate-200" role="tablist" aria-label="Administrator overview">
                        <button type="button" role="tab" :aria-selected="adminTab === 'summary'" @click="adminTab = 'summary'" class="border-b-2 px-3 py-2 text-sm font-semibold" :class="adminTab === 'summary' ? 'border-blue-700 text-blue-800' : 'border-transparent text-slate-500'">Summary</button>
                        <button type="button" role="tab" :aria-selected="adminTab === 'activity'" @click="adminTab = 'activity'" class="border-b-2 px-3 py-2 text-sm font-semibold" :class="adminTab === 'activity' ? 'border-blue-700 text-blue-800' : 'border-transparent text-slate-500'">Recent activity</button>
                    </div>
                    <div x-show="adminTab === 'summary'" role="tabpanel" class="mt-6">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            @foreach ($stats as $label => $value)
                                <div class="rounded-2xl border border-slate-200 bg-slate-50 p-5">
                                    <p class="text-sm text-slate-500">{{ $label }}</p>
                                    <p class="mt-3 text-3xl font-semibold text-slate-900">{{ $value }}</p>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div x-cloak x-show="adminTab === 'activity'" role="tabpanel" class="mt-6">
                        <div class="divide-y divide-slate-100">
                            @forelse ($recentActivity as $event)
                                <article wire:key="admin-recent-activity-{{ $event->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div>
                                        <p class="text-sm font-semibold text-slate-900">{{ $event->actor?->name ?? 'Unknown staff member' }}</p>
                                        <p class="text-sm text-slate-600">{{ str($event->event_type)->afterLast('.')->replace('_', ' ')->title() }}</p>
                                    </div>
                                    <time class="text-xs text-slate-500">{{ \App\Support\ClinicTime::formatSystemTimestamp($event->occurred_at, 'M j, Y g:i A') }}</time>
                                </article>
                            @empty
                                <p class="py-5 text-sm text-slate-500">No audited staff activity has been recorded.</p>
                            @endforelse
                        </div>
                        <a href="{{ route('activity') }}" class="mt-4 inline-block text-sm font-semibold text-blue-700">View and export activity →</a>
                    </div>
                </section>
            @elseif (auth()->user()->isStudent())
                <section class="rounded-3xl border border-cyan-100 bg-white p-6 shadow-sm sm:p-8">
                    <p class="text-sm font-semibold text-cyan-800">STUDENT PRACTICE</p>
                    <h2 class="mt-2 text-2xl font-semibold text-slate-900">Welcome, {{ auth()->user()->first_name ?: auth()->user()->name }}</h2>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600">Practice allied-health workflows using fictional cases only. This workspace has no access to real clinic patients, appointments, prescriptions, or queues.</p>
                    <a href="{{ route('student.practice') }}" class="mt-6 inline-flex rounded-lg bg-[#192f52] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#29456c]">Open practice cases</a>
                </section>
            @endif

            @if ($notifications->isNotEmpty())
                <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="text-lg font-semibold text-slate-900">Messages &amp; alerts</h2>
                    <div class="mt-4 space-y-3">
                        @foreach ($notifications as $notification)
                            <article wire:key="notification-{{ $notification->id }}" class="rounded-xl bg-slate-50 p-4">
                                <p class="text-sm font-semibold text-slate-900">{{ $notification->data['title'] ?? 'Application '.($notification->data['decision'] ?? 'update') }}</p>
                                <p class="mt-1 text-sm leading-6 text-slate-600">{{ $notification->data['message'] ?? '' }}</p>
                                <p class="mt-2 text-xs text-slate-400">{{ $notification->created_at->diffForHumans() }}</p>
                                @if (($notification->data['type'] ?? null) === 'appointment_duplicate' && auth()->user()->isClinicStaff())
                                    <a class="mt-3 inline-block text-sm font-semibold text-blue-700" href="{{ route('appointments') }}">Review appointments →</a>
                                @elseif (($notification->data['type'] ?? null) === 'appointment_rescheduled' && auth()->user()->isClinicStaff())
                                    <a class="mt-3 inline-block text-sm font-semibold text-blue-700" href="{{ route('appointments', ['patient' => $notification->data['patient_id']]) }}">Review rescheduled appointment →</a>
                                @endif
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </div>
</div>
</x-app-layout>
