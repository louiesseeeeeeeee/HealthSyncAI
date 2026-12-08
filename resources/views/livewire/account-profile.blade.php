<div class="space-y-6">
    @if (session()->has('status'))
        <p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('status') }}</p>
    @endif

    @if (! auth()->user()->isAdmin() && $latestChangeRequest)
        <section @class([
            'rounded-2xl border p-5',
            'border-amber-200 bg-amber-50 text-amber-950' => $latestChangeRequest->status === \App\Models\ProfileChangeRequest::STATUS_PENDING,
            'border-emerald-200 bg-emerald-50 text-emerald-950' => $latestChangeRequest->status === \App\Models\ProfileChangeRequest::STATUS_APPROVED,
            'border-rose-200 bg-rose-50 text-rose-950' => $latestChangeRequest->status === \App\Models\ProfileChangeRequest::STATUS_REJECTED,
        ])>
            <h3 class="font-semibold">
                @if ($latestChangeRequest->status === \App\Models\ProfileChangeRequest::STATUS_PENDING)
                    Profile changes awaiting administrator approval
                @elseif ($latestChangeRequest->status === \App\Models\ProfileChangeRequest::STATUS_APPROVED)
                    Your profile changes were approved
                @else
                    Your profile changes were not approved
                @endif
            </h3>
            <p class="mt-1 text-sm">
                @if ($latestChangeRequest->status === \App\Models\ProfileChangeRequest::STATUS_PENDING)
                    Your current profile remains active until the request is approved.
                @elseif ($latestChangeRequest->status === \App\Models\ProfileChangeRequest::STATUS_APPROVED)
                    The approved information is now active.
                @else
                    Your current profile information remains unchanged.
                @endif
            </p>
            <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                @foreach ($latestChangeRequest->changes as $field => $value)
                    <div><dt class="font-medium">{{ str($field)->replace('_', ' ')->title() }}</dt><dd>{{ $value ?: 'Not provided' }}</dd></div>
                @endforeach
            </dl>
        </section>
    @endif

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
        <div>
            <h3 class="text-lg font-semibold text-slate-900">Profile photo</h3>
            <p class="mt-1 text-sm text-slate-600">Add a clear photo so authorized clinic staff and administrators can recognize your account. Photos are only available to signed-in users.</p>
        </div>
        <form wire:submit="saveProfilePhoto" class="mt-5 flex flex-wrap items-center gap-5">
            @if ($photo && $photo->isPreviewable())
                <img src="{{ $photo->temporaryUrl() }}" alt="Preview of your new profile photo" class="size-20 rounded-full border-2 border-amber-400 object-cover">
            @elseif (auth()->user()->profile_photo_path)
                <img src="{{ auth()->user()->profile_photo_url }}" alt="Your current profile photo" class="size-20 rounded-full border-2 border-amber-400 object-cover">
            @else
                <img src="{{ auth()->user()->profile_photo_url }}" alt="Default profile avatar" class="size-20 rounded-full border-2 border-amber-400 object-cover">
            @endif
            <div class="grid gap-2">
                <label class="text-sm font-medium text-slate-700" for="profile-photo">Choose a photo</label>
                <input id="profile-photo" type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" class="block max-w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-blue-700">
                <small class="text-slate-500">JPG, PNG, or WebP; maximum 2 MB.</small>
                @error('photo') <small class="text-rose-600">{{ $message }}</small> @enderror
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="rounded-lg bg-[#192f52] px-4 py-2 text-sm font-semibold text-white hover:bg-[#29456c]" wire:loading.attr="disabled" wire:target="photo,saveProfilePhoto">Save photo</button>
                    @if (auth()->user()->profile_photo_path)
                        <button type="button" class="destructive-action rounded-lg border px-4 py-2 text-sm font-semibold" wire:click="removeProfilePhoto">Remove photo</button>
                    @endif
                </div>
            </div>
        </form>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
        <div>
            <h3 class="text-lg font-semibold text-slate-900">Personal information</h3>
            <p class="mt-1 text-sm text-slate-600">
                @if (auth()->user()->isAdmin())
                    Administrator changes, including your role, take effect immediately.
                @else
                    Changes to your name or email require administrator approval. Your role cannot be changed here.
                @endif
            </p>
        </div>

        <form wire:submit="saveProfile" class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
            <label class="text-sm font-medium text-slate-700">First name
                <input wire:model="firstName" required maxlength="100" autocomplete="given-name" class="mt-1 block w-full rounded-xl border-slate-300 text-sm">
                @error('firstName') <small class="text-rose-600">{{ $message }}</small> @enderror
            </label>
            <label class="text-sm font-medium text-slate-700">Middle name <span class="font-normal text-slate-400">Optional</span>
                <input wire:model="middleName" maxlength="100" autocomplete="additional-name" class="mt-1 block w-full rounded-xl border-slate-300 text-sm">
                @error('middleName') <small class="text-rose-600">{{ $message }}</small> @enderror
            </label>
            <label class="text-sm font-medium text-slate-700">Last name
                <input wire:model="lastName" required maxlength="100" autocomplete="family-name" class="mt-1 block w-full rounded-xl border-slate-300 text-sm">
                @error('lastName') <small class="text-rose-600">{{ $message }}</small> @enderror
            </label>
            <label class="text-sm font-medium text-slate-700">Email
                <input wire:model="email" type="email" required maxlength="255" autocomplete="email" class="mt-1 block w-full rounded-xl border-slate-300 text-sm">
                @error('email') <small class="text-rose-600">{{ $message }}</small> @enderror
            </label>
            @if (auth()->user()->isAdmin())
                <label class="text-sm font-medium text-slate-700">Role
                    <select wire:model="role" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm">
                        <option value="clinic_staff">Clinic Staff</option>
                        <option value="admin">Admin</option>
                    </select>
                    @error('role') <small class="text-rose-600">{{ $message }}</small> @enderror
                </label>
            @endif
            <div class="flex items-end">
                <button type="submit" class="rounded-lg bg-[#192f52] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#29456c]">Save profile</button>
            </div>
        </form>
    </section>
</div>
