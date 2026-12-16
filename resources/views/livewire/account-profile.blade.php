<div style="display: contents;">
    <div style="grid-column: 1 / -1;" class="space-y-4">
    @include('livewire.partials.ai-category-overview', [
            'title' => 'Account Profile & Personal Credentials',
            'summary' => 'Here is where you update your profile photo, review your workspace role and campus assignment, and update your personal details or account security settings.',
            'details' => 'Signed in as ' . auth()
    ->user()->name . ' (' . auth()->user()->roleLabel() . ' · ' . strtoupper((string) (auth()->user()->campus ?: (auth()->user()->isSuperAdmin() ? 'ALL' : 'QC'))) . ' Campus).',
        ])

        @if (session()->has('status'))
            <div wire:key="status-{{ md5((string) session('status') . microtime(true)) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms><p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800" role="status">{{ session('status') }}</p></div>
        @endif

        <section id="profile-photo-section" style="scroll-margin-top: 5rem;" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="border-b border-slate-100 pb-3">
                <p style="margin: 0; font-size: 0.68rem; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; color: #1d4ed8;">AVATAR &amp; RECOGNITION</p>
                <h3 class="mt-1 text-base font-bold text-slate-900">Profile photo</h3>
                <p class="mt-1 text-sm text-slate-500">Add a clear photo so authorized clinic staff and administrators can recognize your account.</p>
            <form wire:submit="saveProfilePhoto" class="mt-4 flex flex-wrap items-center gap-5">
                @if ($photo && $photo->isPreviewable())
                    <img src="{{ $photo->temporaryUrl() }}" alt="Preview" class="size-20 rounded-full border-2 border-amber-400 object-cover shadow-sm">
                @elseif (auth()->user()->profile_photo_path)
                    <img src="{{ auth()->user()->profile_photo_url }}" alt="Current photo" class="size-20 rounded-full border-2 border-amber-400 object-cover shadow-sm">
                @else
                    @php($profInitials = collect(explode(' ', trim((string) auth()->user()->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode(''))
                    <div style="width: 5rem; height: 5rem; border-radius: 9999px; background-color: #192f52; color: #ffffff; border: 3px solid #eab308; font-size: 1.55rem; font-weight: 800; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">{{ $profInitials ?: 'U' }}</div>
                @endif
                <div class="grid gap-2">
                    <label class="text-xs font-semibold text-slate-700" for="profile-photo">Choose a photo</label>
                    <input id="profile-photo" type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" class="block max-w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-50 file:px-3.5 file:py-2 file:text-xs file:font-semibold file:text-blue-700 hover:file:bg-blue-100">
                    <small class="text-xs text-slate-500">JPG, PNG, or WebP; maximum 2 MB.</small>
                    @error('photo') <small class="text-rose-600">{{ $message }}</small> @enderror
                    <div class="mt-1 flex flex-wrap gap-2">
                        <button type="submit" class="rounded-lg bg-[#192f52] px-4 py-2 text-xs font-semibold text-white hover:bg-[#29456c]" wire:loading.attr="disabled" wire:target="photo,saveProfilePhoto">Save photo</button>
                        @if (auth()->user()->profile_photo_path)
                            <button type="button" class="destructive-action rounded-lg border px-4 py-2 text-xs font-semibold" wire:click="removeProfilePhoto">Remove photo</button>
                        @endif
                    </div>
                </div>
            </form>
        </section>
    </div>

    <section id="personal-info-section" style="scroll-margin-top: 5rem;" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm h-full flex flex-col justify-between">
        <div>
            <div class="border-b border-slate-100 pb-3">
                <p style="margin: 0; font-size: 0.68rem; font-weight: 800; lettere-spacing: 0.06em; text-transform: uppercase; color: #15803d;">ACCOUNT DETAILS</p>
                <h3 class="mt-1 text-base font-bold text-slate-900">Personal information</h3>
                <p class="mt-1 text-xs text-slate-500">{{ auth()->user()->isAdmin() ? 'Administrator changes take effect immediately.' : 'Changes to your name or email require Super Admin approval.' }}</p>
            </div>
            <form id="personal-info-form" wire:submit="saveProfile" style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.1rem;" class="mt-4">
                <label class="text-xs font-semibold text-slate-700">First name
                    <input wire:model="firstName" required maxlength="100" autocomplete="given-name" style="margin-top: 0.4rem; padding: 0.6rem 0.85rem;" class="block w-full rounded-xl border-slate-300 text-sm">
                    @error('firstName') <small class="text-rose-600">{{ $message }}</small> @enderror
                </label>
                <label class="text-xs font-semibold text-slate-700">Middle name <span class="font-normal text-slate-400">Optional</span>
                    <input wire:model="middleName" maxlength="100" autocomplete="additional-name" style="margin-top: 0.4rem; padding: 0.6rem 0.85rem;" class="block w-full rounded-xl border-slate-300 text-sm">
                    @error('middleName') <small class="text-rose-600">{{ $message }}</small> @enderror
                </label>
                <label class="text-xs font-semibold text-slate-700">Last name
                    <input wire:model="lastName" required maxlength="100" autocomplete="family-name" style="margin-top: 0.4rem; padding: 0.6rem 0.85rem;" class="block w-full rounded-xl border-slate-300 text-sm">
                    @error('lastName') <small class="text-rose-600">{{ $message }}</small> @enderror
                </label>
                <label class="text-xs font-semibold text-slate-700">Email
                    <input wire:model="email" type="email" required maxlength="255" autocomplete="email" style="margin-top: 0.4rem; padding: 0.6rem 0.85rem;" class="block w-full rounded-xl border-slate-300 text-sm">
                    @error('email') <small class="text-rose-600">{{ $message }}</small> @enderror
                </label>
                @if (auth()->user()->isAdmin())
                    <label class="text-xs font-semibold text-slate-700" style="grid-column: 1 / -1;">Role
                        <select wire:model="role" required style="margin-top: 0.4rem; padding: 0.6rem 0.85rem;" class="block w-full rounded-xl border-slate-300 text-sm">
                            <option value="clinic_staff">Clinic Staff</option>
                            <option value="admin">Admin</option>
                        </select>
                        @error('role') <small class="text-rose-600">{{ $message }}</small> @enderror
                    </label>
                @endif
            </form>
        </div>
        <div style="margin-top: 1.25rem; padding-top: 1rem;" class="flex items-center justify-end border-t border-slate-100">
            <button type="submit" form="personal-info-form" class="rounded-lg bg-[#192f52] px-4 py-2 text-xs font-semibold text-white hover:bg-[#29456c]">Save profile</button>
        </div>
    </section>
</div>
