<div class="healthsync-dashboard">
    @include('livewire.partials.super-admin-navigation', ['active' => 'accounts'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Super Admin / Accounts & roles'])

        <div class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header>
                <p class="text-sm font-semibold uppercase tracking-wide text-blue-700">SYSTEM ACCESS</p>
                <h1 class="mt-1 text-3xl font-semibold tracking-tight text-slate-900">Accounts and roles</h1>
                <p class="mt-2 text-sm leading-6 text-slate-600">Manage approved Admin, Clinic Staff, Physician, and Student accounts. Super Admin assignment itself is intentionally not available from this page.</p>
            </header>

            @if (session()->has('status'))
                <p class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900" role="status">{{ session('status') }}</p>
            @endif

            <section class="overflow-hidden rounded-2xl border border-amber-200 bg-white shadow-sm">
                <div class="border-b border-amber-100 px-5 py-4">
                    <h2 class="font-semibold text-slate-900">Applications awaiting review</h2>
                    <p class="mt-1 text-sm text-slate-600">Student accounts require an administrator-recorded school ID review before approval.</p>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse ($pendingApplications as $application)
                        <article wire:key="super-admin-application-{{ $application->id }}" class="flex flex-wrap items-center justify-between gap-4 p-5">
                            <div class="min-w-0">
                                <p class="break-words font-semibold text-slate-900">{{ $application->name }}</p>
                                <p class="break-all text-sm text-slate-600">{{ $application->email }} · {{ $application->roleLabel() }}</p>
                                @if ($application->isStudent())
                                    <p class="mt-1 text-xs {{ $application->school_id_verified_at ? 'text-emerald-700' : 'text-amber-700' }}">
                                        {{ $application->school_id_verified_at ? 'School ID review recorded' : 'School ID review required' }}
                                    </p>
                                @endif
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    wire:click="approveApplication({{ $application->id }})"
                                    wire:confirm="Approve this application and activate its account?"
                                    @disabled($application->isStudent() && $application->school_id_verified_at === null)
                                    class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-50"
                                >Approve</button>
                                <button type="button" wire:click="rejectApplication({{ $application->id }})" wire:confirm="Reject this application?" class="rounded-lg bg-rose-700 px-3 py-2 text-xs font-semibold text-white hover:bg-rose-800">Reject</button>
                            </div>
                        </article>
                    @empty
                        <p class="px-5 py-6 text-sm text-slate-500">No applications are awaiting Super Admin review.</p>
                    @endforelse
                </div>
                @if ($pendingApplications->hasPages())
                    <div class="border-t border-slate-200 px-5 py-4">{{ $pendingApplications->links() }}</div>
                @endif
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="grid grid-cols-1 gap-3 border-b border-slate-200 p-4 sm:grid-cols-2">
                    <input wire:model.live.debounce.300ms="search" type="search" placeholder="Search account name or email" class="rounded-xl border-slate-300 text-sm">
                    <select wire:model.live="roleFilter" class="rounded-xl border-slate-300 text-sm" aria-label="Filter by role">
                        <option value="">All managed roles</option>
                        <option value="admin">Admin</option>
                        <option value="clinic_staff">Clinic Staff</option>
                        <option value="physician">Physician</option>
                        <option value="student">Student</option>
                    </select>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                            <tr><th class="px-5 py-3">Account</th><th class="px-5 py-3">Role</th><th class="px-5 py-3">Access</th><th class="px-5 py-3">Actions</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($accounts as $account)
                                <tr wire:key="super-admin-account-{{ $account->id }}" class="align-top">
                                    <td class="px-5 py-4">
                                        <p class="font-medium text-slate-900">{{ $account->name }}</p>
                                        <p class="break-all text-xs text-slate-500">{{ $account->email }}</p>
                                    </td>
                                    <td class="px-5 py-4">{{ $account->roleLabel() }}</td>
                                    <td class="px-5 py-4">
                                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $account->hasWorkspaceAccess() ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800' }}">
                                            {{ $account->hasWorkspaceAccess() ? 'Active' : ucfirst($account->approval_status) }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-4">
                                        @if ($account->approval_status === \App\Models\User::APPROVAL_APPROVED)
                                            <div class="flex flex-wrap gap-2">
                                                @if (in_array($account->role, [\App\Models\User::ROLE_ADMIN, \App\Models\User::ROLE_PHYSICIAN], true))
                                                    <button
                                                        type="button"
                                                        wire:click="changeRole({{ $account->id }}, 'clinic_staff')"
                                                        wire:confirm="Change this account's role? This action will be recorded."
                                                        class="small-outline-button"
                                                    >Make Clinic Staff</button>
                                                @endif
                                                @if ($account->role === \App\Models\User::ROLE_CLINIC_STAFF)
                                                    <button
                                                        type="button"
                                                        wire:click="changeRole({{ $account->id }}, 'admin')"
                                                        wire:confirm="Change this account's role? This action will be recorded."
                                                        class="small-outline-button"
                                                    >Make Admin</button>
                                                    <button
                                                        type="button"
                                                        wire:click="changeRole({{ $account->id }}, 'physician')"
                                                        wire:confirm="Promote this approved Clinic Staff account to Physician? This action will be recorded."
                                                        class="small-outline-button"
                                                    >Make Physician</button>
                                                @endif
                                                <button
                                                    type="button"
                                                    wire:click="toggleAccount({{ $account->id }})"
                                                    wire:confirm="{{ $account->is_active ? 'Deactivate' : 'Reactivate' }} this account?"
                                                    class="small-outline-button {{ $account->is_active ? 'destructive-action' : '' }}"
                                                >{{ $account->is_active ? 'Deactivate' : 'Activate' }}</button>
                                            </div>
                                        @else
                                            <span class="text-xs text-slate-500">Resolve application status first.</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-5 py-6 text-sm text-slate-500">No accounts match this filter.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($accounts->hasPages())
                    <div class="border-t border-slate-200 px-5 py-4">{{ $accounts->links() }}</div>
                @endif
            </section>
        </div>
    </main>
</div>
