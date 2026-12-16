<div class="healthsync-dashboard">
<style>
    .destructive-action {
        background-color: #fef2f2 !important;
        border: 1px solid #fecaca !important;
        color: #b91c1c !important;
        box-shadow: none !important;
    }
    .destructive-action:hover {
        background-color: #fee2e2 !important;
        border-color: #fca5a5 !important;
        color: #991b1b !important;
    }
</style>

    @include('livewire.partials.workspace-navigation', ['active' => 'accounts'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Super Admin / Accounts & roles'])

        <div class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header>
                <p class="text-sm font-semibold uppercase tracking-wide text-blue-700">SYSTEM ACCESS</p>
                <h1 class="mt-1 text-3xl font-semibold tracking-tight text-slate-900">Accounts and roles</h1>
                <p class="mt-2 text-sm leading-6 text-slate-600">Create personnel accounts, review profile changes, and manage access for authorized staff and administrators. {{ $pendingCount }} application(s) awaiting review.</p>
            </header>

    @include('livewire.partials.ai-category-overview', [
                'title' => 'Personnel Account Provisioning & Role Governance',
                'summary' => 'Here is where Super Admin creates new personnel accounts, approves pending staff or provider applications, reviews profile change requests, and updates campus role assignments.',
                'details' => 'Currently ' . ($pendingCount ?? 0)
    . ' application(s) awaiting review · ' . ($clinicStaffCount ?? 0) . ' active clinic staff · ' . ($adminCount ?? 0) . ' administrator(s).',
            ])

            @if (session()->has('status'))
                <div wire:key="status-{{ md5((string) session('status') . microtime(true)) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms><p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900" role="status">{{ session('status') }}</p></div>
            @endif

            @error('profileChange')
                <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">{{ $message }}</p>
            @enderror

            <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ([
                    'Clinic staff' => $clinicStaffCount,
                    'Pending approval' => $pendingCount,
                    'Deactivated staff' => $inactiveClinicStaffCount,
                    'Administrators' => $adminCount,
                ] as $label => $count)
                    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="text-sm text-slate-600">{{ $label }}</p>
                        <p class="mt-2 text-3xl font-semibold text-slate-900">{{ $count }}</p>
                    </article>
                @endforeach
            </section>
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div id="create-account-section" style="scroll-margin-top: 5rem;"></div><p style="margin: 0; font-size: 0.68rem; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; color: #1d4ed8;">ACCOUNT PROVISIONING</p><h2 class="mt-1 text-base font-bold text-slate-900">Create personnel account</h2>
                <p class="mt-1 text-sm text-slate-600">Review details and assign a campus in the confirmation modal before activating the account.</p>
                <form wire:submit="openCreateReviewModal" class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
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
                        <select wire:model="role" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm">
                            @foreach (array_diff(\App\Models\User::CREATABLE_ROLES, [\App\Models\User::ROLE_STUDENT]) as $availableRole)
                                <option value="{{ $availableRole }}">{{ str($availableRole)->replace('_', ' ')->title() }}</option>
                            @endforeach
                        </select>
                        @error('role') <small class="text-rose-600">{{ $message }}</small> @enderror
                    </label>
                    <div x-data="{ showPw: false }" class="text-sm font-medium text-slate-700">
                        <label for="create_initial_password">Initial password</label>
                        <div style="position: relative; margin-top: 0.25rem;">
                            <input id="create_initial_password" wire:model.live="password" :type="showPw ? 'text' : 'password'" required autocomplete="off" style="padding-right: 2.5rem;" class="block w-full rounded-xl border-slate-300 text-sm">
                            <button type="button" @click="showPw = !showPw" :aria-label="showPw ? 'Hide password' : 'Show password'" style="position: absolute; right: 0.65rem; top: 50%; transform: translateY(-50%); background: transparent; border: 0; color: #64748b; cursor: pointer; display: inline-flex; align-items: center; padding: 0.2rem;">
                                <svg x-show="!showPw" style="width: 1.1rem; height: 1.1rem;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                                <svg x-show="showPw" x-cloak style="width: 1.1rem; height: 1.1rem;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" /></svg>
                            </button>
                        @error('password') <small class="text-rose-600">{{ $message }}</small> @enderror
                    </div>
                    <div x-data="{ showConfirm: false }" class="text-sm font-medium text-slate-700">
                        <label for="create_confirm_password">Confirm password</label>
                        <div style="position: relative; margin-top: 0.25rem;">
                            <input id="create_confirm_password" wire:model.live="passwordConfirmation" :type="showConfirm ? 'text' : 'password'" required autocomplete="off" style="padding-right: 2.5rem;" class="block w-full rounded-xl border-slate-300 text-sm">
                            <button type="button" @click="showConfirm = !showConfirm" :aria-label="showConfirm ? 'Hide confirm password' : 'Show confirm password'" style="position: absolute; right: 0.65rem; top: 50%; transform: translateY(-50%); background: transparent; border: 0; color: #64748b; cursor: pointer; display: inline-flex; align-items: center; padding: 0.2rem;">
                                <svg x-show="!showConfirm" style="width: 1.1rem; height: 1.1rem;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                                <svg x-show="showConfirm" x-cloak style="width: 1.1rem; height: 1.1rem;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" /></svg>
                            </button>
                        </div>
                        @error('passwordConfirmation') <small class="text-rose-600">{{ $message }}</small> @enderror
                    </div>
                    <div class="flex items-end">
                        <button type="submit" class="mt-4 rounded-lg bg-[#192f52] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#29456c]">Review &amp; create account</button>
                    </div>
                </form>
            </section>

            <section id="profile-change-requests-section" style="scroll-margin-top: 5.5rem; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 1rem; overflow: hidden; ">
                <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 1.1rem 1.35rem; background: linear-gradient(135deg, #eff6ff 0%, #f8fafc 100%); border-bottom: 1px solid #dbeafe;">
                    <div>
                        <div style="display: flex; align-items: center; gap: 0.45rem;">
                            <span style="width: 7px; height: 7px; border-radius: 9999px; background: #2563eb; display: inline-block;"></span>
                            <p style="margin: 0; font-size: 0.68rem; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; color: #1d4ed8;">PROFILE GOVERNANCE</p>
                        </div>
                        <h2 style="margin: 0.2rem 0 0 0; font-size: 1rem; font-weight: 800; color: #0f172a;">Profile change requests</h2>
                        <p style="margin: 0.15rem 0 0 0; font-size: 0.8rem; color: #475569;">Review staff updates before they take effect.</p>
                    </div>
                    <span style="display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.32rem 0.8rem; border-radius: 9999px; background: #ffffff; border: 1px solid #bfdbfe; color: #1d4ed8; font-size: 0.75rem; font-weight: 800; ">
                        <span>{{ $pendingProfileChanges->total() }}</span>
                        <span>{{ $pendingProfileChanges->total() === 1 ? 'Pending Request' : 'Pending Requests' }}</span>
                    </span>
                </div>

                <div>
                    @forelse ($pendingProfileChanges as $profileChange)
                        @php
                            $initials = collect(explode(' ', trim((string) ($profileChange->user->name ?? 'U'))))
                                ->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('') ?: 'U';
                        @endphp
                        <article wire:key="profile-change-{{ $profileChange->id }}" style="padding: 1.25rem 1.35rem; border-bottom: 1px solid #f1f5f9;">
                            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem;">
                                <div style="display: flex; align-items: center; gap: 0.85rem; min-width: 0;">
                                    <div style="width: 2.6rem; height: 2.6rem; border-radius: 9999px; background: linear-gradient(135deg, #1e3a8a 0%, #1d4ed8 100%); color: #ffffff; display: flex; align-items: center; justify-content: center; font-size: 0.82rem; font-weight: 800; flex-shrink: 0; box-shadow: 0 4px 10px rgba(29, 78, 216, 0.22);">
                                        {{ $initials }}
                                    </div>
                                    <div style="min-width: 0;">
                                        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem;">
                                            <h3 style="margin: 0; font-size: 0.92rem; font-weight: 800; color: #0f172a;">{{ $profileChange->user->name }}</h3>
                                            <span style="display: inline-flex; align-items: center; padding: 0.14rem 0.55rem; border-radius: 9999px; background: #f1f5f9; border: 1px solid #e2e8f0; color: #475569; font-size: 0.68rem; font-weight: 700;">
                                                {{ $profileChange->user->roleLabel() }}
                                            </span>
                                        </div>
                                        <p style="margin: 0.2rem 0 0 0; font-size: 0.76rem; color: #64748b;">
                                            {{ $profileChange->user->email }} · Submitted {{ $profileChange->submitted_at->diffForHumans() }}
                                        </p>
                                    </div>
                                </div>

                                <div style="display: flex; align-items: center; gap: 0.55rem;">
                                    <button type="button" wire:click="approveProfileChange({{ $profileChange->id }})" wire:loading.attr="disabled" style="display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.48rem 0.95rem; border-radius: 0.65rem; background: #059669; color: #ffffff; border: 1px solid #047857; font-size: 0.76rem; font-weight: 700; cursor: pointer; box-shadow: 0 2px 6px rgba(5, 150, 105, 0.22);">
                                        <span>✓</span>
                                        <span>Approve</span>
                                    </button>
                                    <button type="button" wire:click="rejectProfileChange({{ $profileChange->id }})" wire:loading.attr="disabled" style="display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.48rem 0.95rem; border-radius: 0.65rem; background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; font-size: 0.76rem; font-weight: 700; cursor: pointer;">
                                        <span>✕</span>
                                        <span>Reject</span>
                                    </button>
                                </div>
                            </div>

                            <div style="margin-top: 1rem; display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 0.75rem;">
                                @foreach ($profileChange->changes as $field => $value)
                                    @php $currentValue = data_get($profileChange->user, $field); @endphp
                                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 0.75rem 0.9rem;">
                                        <div style="font-size: 0.67rem; font-weight: 800; letter-spacing: 0.05em; text-transform: uppercase; color: #64748b;">
                                            {{ str($field)->replace('_', ' ')->title() }}
                                        </div>
                                        <div style="margin-top: 0.45rem; display: flex; flex-wrap: wrap; align-items: center; gap: 0.45rem; font-size: 0.82rem;">
                                            <span style="padding: 0.12rem 0.45rem; border-radius: 0.375rem; background: #f1f5f9; color: #94a3b8; text-decoration: line-through; font-size: 0.75rem;">
                                                {{ $currentValue ?: 'Empty' }}
                                            </span>
                                            <span style="color: #94a3b8; font-weight: 700;">→</span>
                                            <span style="padding: 0.12rem 0.5rem; border-radius: 0.375rem; background: #eff6ff; color: #1e3a8a; font-weight: 700;">
                                                {{ $value ?: 'Not provided' }}
                                            </span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </article>
                    @empty
                        <div style="padding: 2rem 1.35rem; text-align: center;">
                            <p style="margin: 0; font-size: 0.85rem; font-weight: 700; color: #334155;">All caught up</p>
                            <p style="margin: 0.25rem 0 0 0; font-size: 0.76rem; color: #64748b;">No profile changes are awaiting review.</p>
                        </div>
                    @endforelse
                </div>

                @if ($pendingProfileChanges->hasPages())
                    <div style="border-top: 1px solid #e2e8f0; padding: 0.85rem 1.35rem; background: #f8fafc;">{{ $pendingProfileChanges->links() }}</div>
                @endif
            </section>

            @if ($editingUserId !== null)
                <section wire:key="edit-account-{{ $editingUserId }}" x-init="$el.style.scrollMarginTop = '96px'; $el.scrollIntoView({ behavior: 'smooth', block: 'start' }); $el.style.transition = 'box-shadow 0.3s ease, background-color 0.3s ease'; $el.style.boxShadow = '0 0 0 3px #3b82f6'; $el.style.backgroundColor = '#eff6ff'; setTimeout(() => { $el.style.boxShadow = ''; $el.style.backgroundColor = '#ffffff'; }, 1800);" class="rounded-2xl border border-blue-100 bg-white p-6 shadow-sm">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h2 class="text-lg font-semibold text-slate-900">Edit account</h2>
                            <p class="mt-1 text-sm text-slate-500">Authorized personnel information. Account roles are managed below.</p>
                        </div>
                        
                    </div>
                    <form wire:submit="saveUser" class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <label class="text-sm font-medium text-slate-700">First name
                            <input wire:model="editFirstName" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm">
                            @error('editFirstName') <small class="text-rose-600">{{ $message }}</small> @enderror
                        </label>
                        <label class="text-sm font-medium text-slate-700">Middle name <span class="font-normal text-slate-400">Optional</span>
                            <input wire:model="editMiddleName" class="mt-1 block w-full rounded-xl border-slate-300 text-sm">
                            @error('editMiddleName') <small class="text-rose-600">{{ $message }}</small> @enderror
                        </label>
                        <label class="text-sm font-medium text-slate-700">Last name
                            <input wire:model="editLastName" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm">
                            @error('editLastName') <small class="text-rose-600">{{ $message }}</small> @enderror
                        </label>
                        <label class="text-sm font-medium text-slate-700">Email
                            <input wire:model="editEmail" type="email" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm">
                            @error('editEmail') <small class="text-rose-600">{{ $message }}</small> @enderror
                        </label>
                        <label class="text-sm font-medium text-slate-700">Role
                            <p class="mt-1 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600">{{ str($editingRole)->replace('_', ' ')->title() }}</p>
                        </label>
                        <div class="flex items-end gap-3">
                            <button type="submit" class="rounded-lg bg-[#192f52] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#29456c]">Save account</button>
                            <button type="button" wire:click="cancelEdit" class="destructive-action rounded-lg border px-4 py-2.5 text-sm font-medium" style="background-color: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; font-weight: 600;">Cancel</button>
                        </div>
                    </form>
                </section>
            @endif
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div id="personnel-directory-section" style="scroll-margin-top: 5rem;" class="border-b border-slate-200 px-5 py-4">
                    <p style="margin: 0; font-size: 0.68rem; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; color: #1d4ed8;">PERSONNEL DIRECTORY</p>
                    <h2 class="mt-1 text-base font-bold text-slate-900">Authorized accounts &amp; role assignments</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Search personnel, filter by role or campus, and update workspace access.</p>
                </div>
                <div class="grid grid-cols-1 gap-3 border-b border-slate-200 bg-slate-50/60 p-4 sm:grid-cols-3">
                    <input wire:model.live.debounce.300ms="search" type="search" placeholder="Search personnel name or email" class="rounded-xl border-slate-300 text-sm" aria-label="Search personnel name or email">
                    <select wire:model.live="roleFilter" class="rounded-xl border-slate-300 text-sm" aria-label="Filter by role">
                        <option value="">All personnel roles</option>
                        @foreach ($managedRoles as $managedRole)
                            <option value="{{ $managedRole }}">{{ str($managedRole)->replace('_', ' ')->title() }}</option>
                        @endforeach
                    </select>
                    <select wire:model.live="campusFilter" class="rounded-xl border-slate-300 text-sm" aria-label="Filter by campus">
                        <option value="">All campuses</option>
                        <option value="qc">Quezon City (QC)</option>
                        <option value="antipolo">Antipolo</option>
                        <option value="all">Super Admin (All Campuses)</option>
                    </select>
                </div>
                <div class="table-scroll" role="region" aria-label="Scrollable personnel accounts and roles table" tabindex="0">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600">
                            <tr>
                                <th class="px-5 py-3">Account</th>
                                <th class="px-5 py-3">Campus</th>
                                <th class="px-5 py-3">Role</th>
                                <th class="px-5 py-3">Access status</th>
                                <th class="px-5 py-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($accounts as $account)
                                <tr wire:key="super-admin-account-{{ $account->id }}" class="align-top">
                                    @php
                                        $accCampus = strtoupper((string) ($account->campus ?: ($account->isSuperAdmin() ? 'ALL' : 'QC')));
                                        $accBadgeStyle = match ($accCampus) {
                                            'ANTIPOLO' => 'background-color: #fef08a; color: #854d0e; border: 1px solid #eab308;',
                                            'ALL' => 'background-color: #ffffff; color: #0f172a; border: 1.5px solid #0f172a;',
                                            default => 'background-color: #dbeafe; color: #1e40af; border: 1px solid #93c5fd;',
                                        };
                                        $initials = collect(explode(' ', trim((string) $account->name)))->filter()->take(2)->map(fn ($p) => strtoupper(substr($p, 0, 1)))->implode('');
                                    @endphp
                                    <td class="px-5 py-4">
                                        <div class="flex items-center gap-3">
                                            @php($hasValidPhoto = filled($account->profile_photo_path))
                                            @if ($hasValidPhoto)
                                                <img src="{{ $account->profile_photo_url }}" alt="{{ $account->name }}" onerror="this.style.display='none'; this.nextElementSibling.style.display='inline-flex';" class="size-10 shrink-0 rounded-full border-2 border-amber-400 object-cover">
                                            @endif
                                            <span style="{{ $hasValidPhoto ? 'display: none;' : 'display: inline-flex;' }} width: 2.5rem; height: 2.5rem; border-radius: 9999px; background-color: #192f52; color: #ffffff; border: 2px solid #eab308; font-size: 0.78rem; font-weight: 800; align-items: center; justify-content: center; flex-shrink: 0;">
                                                {{ $initials ?: 'U' }}
                                            </span>
                                            <div class="min-w-0">
                                                <p class="font-semibold text-slate-900">{{ $account->name }} @if($account->created_at && $account->created_at->gt(now()->subDay()))<span style="display: inline-flex; align-items: center; margin-left: 0.4rem; padding: 0.1rem 0.45rem; border-radius: 9999px; background: #dbeafe; border: 1px solid #93c5fd; color: #1d4ed8; font-size: 0.62rem; font-weight: 800; letter-spacing: 0.04em; text-transform: uppercase;">New</span>@endif</p>
                                                <p class="break-all text-xs text-slate-500">{{ $account->email }}</p>
                                            </div>
                            </div>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4">
                                        <span style="display: inline-block; padding: 0.16rem 0.6rem; border-radius: 9999px; font-size: 0.7rem; font-weight: 800; {{ $accBadgeStyle }}">
                                            {{ $accCampus }}
                                        </span>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4">
                                        <span class="rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-[#192f52]">
                                            {{ $account->roleLabel() }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-4">
                                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $account->hasWorkspaceAccess() ? 'bg-emerald-50 text-emerald-800' : ($account->approval_status === \App\Models\User::APPROVAL_APPROVED && ! $account->is_active ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-800') }}">
                                            {{ $account->hasWorkspaceAccess() ? 'Active' : ($account->approval_status === \App\Models\User::APPROVAL_APPROVED && ! $account->is_active ? 'Deactivated' : ucfirst($account->approval_status)) }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-4">
                                        <div class="flex flex-wrap gap-2">
                                            <button type="button" wire:click="editUser({{ $account->id }})" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Edit</button>
                                            @if ($account->approval_status === \App\Models\User::APPROVAL_PENDING)
                                                <button x-on:click.prevent="$dispatch('open-action-confirm', { title: 'Confirm Status Change', message: `Approve this application and activate its account?`, type: 'primary', run: () => $wire.approveApplication({{ $account->id }}) })" type="button" class="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-800">Accept</button>
                                                <button x-on:click.prevent="$dispatch('open-action-confirm', { title: 'Confirm Action', message: `Reject this application?`, type: 'primary', run: () => $wire.rejectApplication({{ $account->id }}) })" type="button" class="rounded-lg bg-rose-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-rose-800">Reject</button>
                                            @elseif ($account->approval_status === \App\Models\User::APPROVAL_APPROVED && ! $account->is(auth()->user()))
                                                <div x-data="{ roleMenuOpen: false }" style="position: relative; display: inline-block;" @click.outside="roleMenuOpen = false">
                                                    <button
                                                        type="button"
                                                        @click="roleMenuOpen = !roleMenuOpen"
                                                        class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-[#192f52] hover:bg-blue-50"
                                                        style="display: inline-flex; align-items: center; gap: 0.35rem; cursor: pointer; white-space: nowrap;"
                                                    >
                                                        <span>Change role</span>
                                                        <span style="font-size: 0.65rem;">▾</span>
                                                    </button>
                                                    <div
                                                        x-show="roleMenuOpen"
                                                        x-cloak
                                                        style="position: absolute; right: 0; top: calc(100% + 4px); min-width: 165px; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 0.65rem; box-shadow: 0 12px 28px rgba(15, 23, 42, 0.16); padding: 0.3rem; z-index: 50;"
                                                    >
                                                        @foreach ($managedRoles as $availableRole)
                                                            @if ($availableRole !== $account->role && ! in_array($availableRole, [\App\Models\User::ROLE_STUDENT, \App\Models\User::ROLE_DISABLED, \App\Models\User::ROLE_SUPER_ADMIN], true))
                                                                <button x-on:click.prevent="$dispatch('open-action-confirm', { title: 'Confirm Role Change', message: `Change ${@js($account->name)}'s role to ${@js(str($availableRole)->replace('_', ' ')->title())}? This action will be recorded.`, type: 'primary', requireCampus: @js($account->role === \App\Models\User::ROLE_SUPER_ADMIN || strtoupper((string) ($account->campus ?? '')) === 'ALL' || blank($account->campus)), defaultCampus: @js(in_array(strtoupper((string) ($account->campus ?? '')), ['QC', 'ANTIPOLO'], true) ? strtoupper((string) $account->campus) : 'QC'), run: (campus = null) => $wire.changeRole({{ $account->id }}, @js($availableRole), campus) })"
                                                                    type="button"
                                                                    @click="roleMenuOpen = false"
                                                                    style="width: 100%; text-align: left; background: transparent; border: 0; border-radius: 0.45rem; padding: 0.42rem 0.65rem; font-size: 0.75rem; font-weight: 600; color: #1e293b; cursor: pointer; display: block;"
                                                                    onmouseover="this.style.backgroundColor='#eaf0f8'; this.style.color='#192f52';"
                                                                    onmouseout="this.style.backgroundColor='transparent'; this.style.color='#1e293b';"
                                                                >
                                                                    Assign as {{ str($availableRole)->replace('_', ' ')->title() }}
                                                                </button>
                                                            @endif
                                                        @endforeach
                                                    </div>
                                                </div>
                                                <button x-on:click.prevent="$dispatch('open-action-confirm', { title: 'Confirm Status Change', message: `${@js($account->is_active ? 'Deactivate' : 'Reactivate')} this account?`, type: 'danger', run: () => $wire.toggleAccount({{ $account->id }}) })" type="button" class="small-outline-button" :style="{{ $account->is_active ? 'true' : 'false' }} ? 'background-color: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; font-weight: 600; white-space: nowrap;' : 'background-color: #f0fdf4; border: 1px solid #bbf7d0; color: #15803d; font-weight: 600; white-space: nowrap;'">{{ $account->is_active ? 'Deactivate' : 'Activate' }}</button>
                                                <button x-on:click.prevent="$dispatch('open-action-confirm', { title: 'Confirm Account Deletion', message: `Permanently delete ${@js($account->name)}'s account? This action cannot be undone.`, type: 'danger', run: () => $wire.deleteAccount({{ $account->id }}) })" type="button" class="small-outline-button destructive-action">Delete</button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-5 py-12 text-center text-sm text-slate-500">No personnel accounts match these filters.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @include('livewire.partials.clean-pagination', ['paginator' => $accounts, 'label' => 'accounts'])
            </section>
        </div>

        @if ($showCreateReviewModal)
            <div
                style="position: fixed; inset: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; background: rgba(2, 6, 23, 0.75); padding: 1rem; backdrop-filter: blur(4px); -webkit-backdrop-filter: blur(4px);"
                role="dialog"
                aria-modal="true"
                aria-labelledby="create-account-review-heading"
            >
                <div style="width: 100%; max-width: 29rem; overflow: hidden; border-radius: 1.5rem; border: 1px solid #dbeafe; background: #ffffff; box-shadow: 0 25px 50px -12px rgba(15, 23, 42, 0.35);">
                    <div style="background: #192f52; padding: 1.5rem 1.75rem; text-align: center; color: #ffffff;">
                        <p style="margin: 0; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.16em; text-transform: uppercase; color: #a5f3fc;">World Citi Colleges · HealthSyncAI</p>
                        <h2 id="create-account-review-heading" style="margin: 0.45rem 0 0 0; font-size: 1.35rem; font-weight: 800; letter-spacing: -0.01em;">Review &amp; Assign Campus</h2>
                        <p style="margin: 0.3rem 0 0 0; font-size: 0.82rem; color: #dbeafe;">Confirm account details and campus workspace before activating.</p>
                    </div>

                    <div style="padding: 1.5rem;">
                        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 1rem; padding: 0.95rem 1.1rem;">
                            <div style="display: flex; justify-content: space-between; gap: 0.75rem; padding-bottom: 0.45rem; border-bottom: 1px solid #e2e8f0; font-size: 0.82rem;">
                                <span style="color: #64748b; font-weight: 600;">Full Name</span>
                                <span style="color: #0f172a; font-weight: 800; text-align: right;">{{ trim($firstName . ' ' . ($middleName ? $middleName . ' ' : '') . $lastName) }}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; gap: 0.75rem; padding: 0.45rem 0; border-bottom: 1px solid #e2e8f0; font-size: 0.82rem;">
                                <span style="color: #64748b; font-weight: 600;">Email</span>
                                <span style="color: #0f172a; font-weight: 700; word-break: break-all; text-align: right;">{{ $email }}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; gap: 0.75rem; padding-top: 0.45rem; font-size: 0.82rem;">
                                <span style="color: #64748b; font-weight: 600;">Assigned Role</span>
                                <span style="padding: 0.12rem 0.55rem; border-radius: 9999px; background: #eff6ff; color: #1d4ed8; font-weight: 800; font-size: 0.74rem;">{{ str($role)->replace('_', ' ')->title() }}</span>
                            </div>
                        </div>

                        @if ($role !== \App\Models\User::ROLE_SUPER_ADMIN)
                            <div style="margin-top: 1.1rem;">
                                <p style="margin: 0 0 0.5rem 0; font-size: 0.74rem; font-weight: 800; letter-spacing: 0.05em; text-transform: uppercase; color: #475569;">Select Assigned Campus</p>
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.65rem;">
                                    <button
                                        type="button"
                                        wire:click="$set('campus', 'QC')"
                                        style="display: flex; flex-direction: column; align-items: center; justify-content: center; border-radius: 1rem; padding: 0.9rem 0.75rem; text-align: center; cursor: pointer; transition: all 0.15s ease; {{ $campus === 'QC' ? 'border: 2px solid #192f52; background: #eff6ff;' : 'border: 2px solid #e2e8f0; background: #f8fafc;' }}"
                                    >
                                        <span style="font-size: 0.95rem; font-weight: 800; color: #192f52;">Quezon City</span>
                                        <span style="margin-top: 0.15rem; font-size: 0.7rem; font-weight: 600; color: #64748b;">QC Campus</span>
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="$set('campus', 'Antipolo')"
                                        style="display: flex; flex-direction: column; align-items: center; justify-content: center; border-radius: 1rem; padding: 0.9rem 0.75rem; text-align: center; cursor: pointer; transition: all 0.15s ease; {{ $campus === 'Antipolo' ? 'border: 2px solid #192f52; background: #eff6ff;' : 'border: 2px solid #e2e8f0; background: #f8fafc;' }}"
                                    >
                                        <span style="font-size: 0.95rem; font-weight: 800; color: #192f52;">Antipolo</span>
                                        <span style="margin-top: 0.15rem; font-size: 0.7rem; font-weight: 600; color: #64748b;">Antipolo Campus</span>
                                    </button>
                                </div>
                            </div>
                        @else
                            <div style="margin-top: 1rem; padding: 0.65rem 0.85rem; border-radius: 0.75rem; background: #eff6ff; border: 1px solid #bfdbfe; color: #1e3a8a; font-size: 0.76rem; font-weight: 700; text-align: center;">
                                Super Admin accounts automatically have access to All Campuses.
                            </div>
                        @endif

                        <div style="margin-top: 1.35rem; display: flex; align-items: center; justify-content: flex-end; gap: 0.6rem; border-top: 1px solid #f1f5f9; padding-top: 1rem;">
                            <button
                                type="button"
                                wire:click="closeCreateReviewModal"
                                style="padding: 0.55rem 1rem; border-radius: 0.75rem; border: 1px solid #cbd5e1; background: #ffffff; color: #475569; font-size: 0.8rem; font-weight: 700; cursor: pointer;"
                            >
                                Back &amp; Edit
                            </button>
                            <button
                                type="button"
                                wire:click="createAccount"
                                wire:loading.attr="disabled"
                                style="padding: 0.55rem 1.15rem; border-radius: 0.75rem; border: 1px solid #192f52; background: #192f52; color: #ffffff; font-size: 0.8rem; font-weight: 700; cursor: pointer;"
                            >
                                Confirm &amp; Create Account
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </main>
    </div>
    </div>
    </div>
    </div>
    </div>

</div>
