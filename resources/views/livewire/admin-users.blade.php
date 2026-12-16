<div class="healthsync-dashboard">
    @include('livewire.partials.super-admin-navigation', ['active' => 'accounts'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Super Admin / Account details'])

        <div class="mx-auto max-w-7xl space-y-6">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="flex gap-4 text-sm font-medium">
                    <a href="{{ route('super-admin.accounts') }}" class="text-blue-700 hover:text-blue-900">Accounts and roles</a>
                    <span class="text-slate-400">/</span>
                    <span class="text-slate-500">Account details</span>
                </div>
                <p class="mt-5 text-sm font-semibold text-slate-500">SUPER ADMINISTRATION</p>
                <h1 class="mt-1 text-3xl font-semibold tracking-tight text-slate-900">Account details and profile reviews</h1>
                <p class="mt-2 text-sm text-slate-500">Super Admin account-management workspace. {{ $pendingCount }} application(s) awaiting review.</p>
            </div>
        </header>

        @if (session()->has('status'))
            <div wire:key="status-{{ md5((string) session('status') . microtime(true)) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms><p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('status') }}</p></div>
        @endif
        @error('approval')
            <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">{{ $message }}</p>
        @enderror
        @error('profileChange')
            <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">{{ $message }}</p>
        @enderror

        <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([
                'Clinic staff' => $clinicStaffCount,
                'Pending approval' => $pendingCount,
                'Deactivated staff' => $inactiveClinicStaffCount,
                'Administrators' => $adminCount,
                'Students' => $studentCount,
            ] as $label => $count)
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm text-slate-500">{{ $label }}</p>
                    <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $count }}</p>
                </article>
            @endforeach
        </section>

        <p class="rounded-xl border border-blue-100 bg-blue-50 px-4 py-3 text-sm leading-6 text-blue-900">
        Before approving a student, compare the submitted school ID with the official school record and use “Mark ID reviewed” only after that check. The application cannot verify school records automatically.
        </p>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" wire:poll.30s>
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div>
                    <h2 class="font-semibold text-slate-900">Currently active</h2>
                    <p class="mt-1 text-sm text-slate-500">Approved accounts seen within the last 2 minutes. Updates every 30 seconds.</p>
                </div>
                <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800">{{ $activeUsers->count() }} active</span>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($activeUsers as $activeUser)
                    <article wire:key="active-user-{{ $activeUser->id }}" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                        <div>
                            <p class="font-medium text-slate-900">{{ $activeUser->name }}</p>
                            <p class="text-sm text-slate-500">{{ $activeUser->roleLabel() }}</p>
                        </div>
                        <time class="text-sm text-slate-500" datetime="{{ $activeUser->last_seen_at->toIso8601String() }}">
                            Active · {{ \App\Support\ClinicTime::formatSystemTimestamp($activeUser->last_seen_at, 'M j, Y g:i:s A') }}
                        </time>
                    </article>
                @empty
                    <p class="px-5 py-6 text-sm text-slate-500">No staff or administrators have an active session right now.</p>
                @endforelse
            </div>
        </section>

        <section class="overflow-hidden rounded-2xl border border-amber-200 bg-white shadow-sm">
            <div class="border-b border-amber-100 px-5 py-4">
                <h2 class="font-semibold text-slate-900">Profile change requests</h2>
                <p class="mt-1 text-sm text-slate-500">Review staff updates before they take effect.</p>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($pendingProfileChanges as $profileChange)
                    <article wire:key="profile-change-{{ $profileChange->id }}" class="space-y-4 p-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="font-semibold text-slate-900">{{ $profileChange->user->name }}</h3>
                                <p class="text-sm text-slate-500">{{ $profileChange->user->email }} · Submitted {{ $profileChange->submitted_at->diffForHumans() }}</p>
                            </div>
                            <div class="flex gap-2">
                                <button type="button" wire:click="approveProfileChange({{ $profileChange->id }})" class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800">Approve</button>
                                <button type="button" wire:click="rejectProfileChange({{ $profileChange->id }})" class="rounded-lg bg-rose-700 px-3 py-2 text-xs font-semibold text-white hover:bg-rose-800">Reject</button>
                            </div>
                        </div>
                        <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            @foreach ($profileChange->changes as $field => $value)
                                <div class="rounded-lg bg-slate-50 p-3 text-sm">
                                    <dt class="font-medium text-slate-700">{{ str($field)->replace('_', ' ')->title() }}</dt>
                                    <dd class="mt-1 break-words text-slate-900">{{ $value ?: 'Not provided' }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </article>
                @empty
                    <p class="px-5 py-6 text-sm text-slate-500">No profile changes are awaiting review.</p>
                @endforelse
            </div>
            @if ($pendingProfileChanges->hasPages())
                <div class="border-t border-slate-200 px-5 py-4">{{ $pendingProfileChanges->links() }}</div>
            @endif
        </section>

        @if ($editingUserId !== null)
            <section class="rounded-2xl border border-blue-100 bg-white p-5 shadow-sm sm:p-7">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">Edit account</h2>
                        <p class="mt-1 text-sm text-slate-500">Personal information{{ $role === \App\Models\User::ROLE_STUDENT ? ' and school details' : '' }}. Account roles are managed separately.</p>
                    </div>
                    <button type="button" wire:click="cancelEdit" class="destructive-action rounded-lg border px-3 py-2 text-sm font-medium">Close</button>
                </div>
                <form wire:submit="saveUser" class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <label class="text-sm font-medium text-slate-700">First name
                        <input wire:model="firstName" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm">
                        @error('firstName') <small class="text-rose-600">{{ $message }}</small> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Middle name <span class="font-normal text-slate-400">Optional</span>
                        <input wire:model="middleName" class="mt-1 block w-full rounded-xl border-slate-300 text-sm">
                        @error('middleName') <small class="text-rose-600">{{ $message }}</small> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Last name
                        <input wire:model="lastName" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm">
                        @error('lastName') <small class="text-rose-600">{{ $message }}</small> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Email
                        <input wire:model="email" type="email" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm">
                        @error('email') <small class="text-rose-600">{{ $message }}</small> @enderror
                    </label>
                    <label class="text-sm font-medium text-slate-700">Role
                        <p class="mt-1 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600">{{ str($role)->replace('_', ' ')->title() }}</p>
                    </label>
                    @if ($role === \App\Models\User::ROLE_STUDENT)
                        <label class="text-sm font-medium text-slate-700">Quezon City school ID
                            <input wire:model="schoolId" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm">
                            @error('schoolId') <small class="text-rose-600">{{ $message }}</small> @enderror
                        </label>
                        <label class="text-sm font-medium text-slate-700">Current year level
                            <select wire:model="yearLevel" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm">
                                @foreach (\App\Models\User::STUDENT_YEAR_LEVELS as $yearLevel)
                                    <option value="{{ $yearLevel }}">{{ $yearLevel }}</option>
                                @endforeach
                            </select>
                            @error('yearLevel') <small class="text-rose-600">{{ $message }}</small> @enderror
                        </label>
                    @endif
                    <div class="flex items-end gap-3">
                        <button type="submit" class="rounded-lg bg-[#192f52] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#29456c]">Save account</button>
                        <button type="button" wire:click="cancelEdit" class="destructive-action rounded-xl border px-4 py-2.5 text-sm font-semibold">Cancel</button>
                    </div>
                </form>
            </section>
        @endif

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="grid grid-cols-1 gap-3 border-b border-slate-200 p-4 sm:grid-cols-3">
                <input wire:model.live.debounce.300ms="search" type="search" placeholder="Search name or email" class="rounded-xl border-slate-300 text-sm">
                <select wire:model.live="roleFilter" class="rounded-xl border-slate-300 text-sm">
                    <option value="">All roles</option>
                    @foreach ($managedRoles as $availableRole)
                        <option value="{{ $availableRole }}">{{ str($availableRole)->replace('_', ' ')->title() }}</option>
                    @endforeach
                </select>
                <select wire:model.live="statusFilter" class="rounded-xl border-slate-300 text-sm">
                    <option value="">All statuses</option>
                    <option value="pending">Pending</option>
                    <option value="approved">Approved</option>
                    <option value="rejected">Rejected</option>
                    <option value="inactive">Inactive</option>
                </select>
            </div>
            <div class="table-scroll" role="region" aria-label="Scrollable account directory table" tabindex="0">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr><th class="px-5 py-3">Account</th><th class="px-5 py-3">Role</th><th class="px-5 py-3">Access status</th><th class="px-5 py-3">Actions</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($accounts as $account)
                            <tr wire:key="account-{{ $account->id }}" class="align-top">
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3">
                                        <img src="{{ $account->profile_photo_url }}" alt="Profile photo for {{ $account->name }}" class="size-10 shrink-0 rounded-full border-2 border-amber-400 object-cover">
                                        <div class="min-w-0">
                                            <p class="font-semibold text-slate-900">{{ $account->name }}</p>
                                            <p class="mt-1 text-slate-500">{{ $account->email }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-5 py-4">
                                    <p class="font-medium text-slate-800">{{ $account->roleLabel() }}</p>
                                    @if ($account->isStudent())
                                        <p class="mt-1 text-xs text-slate-600">School ID: {{ $account->studentProfile?->school_id ?: 'Not provided' }}</p>
                                        <p class="text-xs text-slate-500">Year: {{ $account->studentProfile?->year_level ?: 'Not provided' }}</p>
                                        <p class="mt-1 text-xs font-medium {{ $account->studentProfile?->isVerified() ? 'text-emerald-700' : 'text-amber-700' }}">
                                            {{ $account->studentProfile?->isVerified() ? 'School ID reviewed by '.($account->studentProfile?->verifiedBy?->name ?? 'an administrator') : 'School ID not reviewed' }}
                                        </p>
                                    @endif
                                </td>
                                <td class="px-5 py-4">
                                    <span @class([
                                        'rounded-full px-2.5 py-1 text-xs font-semibold',
                                        'bg-amber-50 text-amber-800' => $account->approval_status === 'pending',
                                        'bg-emerald-50 text-emerald-800' => $account->approval_status === 'approved' && $account->is_active,
                                        'bg-rose-50 text-rose-800' => $account->approval_status === 'rejected' || ! $account->is_active,
                                    ])>{{ $account->approval_status !== 'approved' ? str($account->approval_status)->title() : ($account->is_active ? 'Approved' : 'Inactive') }}</span>
                                </td>
                                <td class="min-w-64 px-5 py-4">
                                    <div class="flex flex-wrap gap-2">
                                        <button type="button" wire:click="editUser({{ $account->id }})" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Edit</button>
                                        @if ($account->approval_status === 'pending')
                                            @if ($account->isStudent() && ! $account->studentProfile?->isVerified() && filled($account->studentProfile?->school_id))
                                                <button type="button" wire:click="verifyStudentSchoolId({{ $account->id }})" class="rounded-lg border border-blue-300 px-3 py-1.5 text-xs font-semibold text-blue-800 hover:bg-blue-50">Mark ID reviewed</button>
                                            @endif
                                            <button type="button" wire:click="acceptApplication({{ $account->id }})" @disabled($account->isStudent() && ! $account->studentProfile?->isVerified()) class="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-50">Accept</button>
                                            <button type="button" wire:click="rejectApplication({{ $account->id }})" class="rounded-lg bg-rose-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-rose-800">Reject</button>
                                        @elseif ($account->approval_status === 'approved' && ! $account->is(auth()->user()))
                                            <button type="button" wire:click="toggleAccount({{ $account->id }})" @class(['rounded-lg border px-3 py-1.5 text-xs font-semibold', 'destructive-action' => $account->is_active, 'border-slate-300 text-slate-700 hover:bg-slate-50' => ! $account->is_active])>{{ $account->is_active ? 'Deactivate' : 'Activate' }}</button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-5 py-12 text-center text-slate-500">No accounts match these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-200 px-5 py-4">{{ $accounts->links() }}</div>
        </section>
        </div>
    </main>
</div>
