<x-form-section submit="updatePassword">
    <x-slot name="title">
        {{ __('Update Password') }}
    </x-slot>

    <x-slot name="description">
        {{ __('Ensure your account is using a long, random password to stay secure.') }}
    </x-slot>

    <x-slot name="form">
        <div style="display: flex; flex-direction: column; gap: 0.35rem;">
            <x-label for="current_password" value="{{ __('Current Password') }}" />
            <x-input id="current_password" type="password" style="padding: 0.6rem 0.85rem;" class="block w-full rounded-xl border-slate-300 text-sm" wire:model="state.current_password" autocomplete="current-password" />
            <x-input-error for="current_password" class="mt-2" />
        </div>

        <div style="display: flex; flex-direction: column; gap: 0.35rem;">
            <x-label for="password" value="{{ __('New Password') }}" />
            <x-input id="password" type="password" style="padding: 0.6rem 0.85rem;" class="block w-full rounded-xl border-slate-300 text-sm" wire:model="state.password" autocomplete="new-password" />
            <x-input-error for="password" class="mt-2" />
        </div>

        <div style="display: flex; flex-direction: column; gap: 0.35rem;">
            <x-label for="password_confirmation" value="{{ __('Confirm Password') }}" />
            <x-input id="password_confirmation" type="password" style="padding: 0.6rem 0.85rem;" class="block w-full rounded-xl border-slate-300 text-sm" wire:model="state.password_confirmation" autocomplete="new-password" />
            <x-input-error for="password_confirmation" class="mt-2" />
        </div>
    </x-slot>

    <x-slot name="actions">
        <x-action-message class="me-3" on="saved">
            {{ __('Saved.') }}
        </x-action-message>

        <x-button>
            {{ __('Save') }}
        </x-button>
    </x-slot>
</x-form-section>
