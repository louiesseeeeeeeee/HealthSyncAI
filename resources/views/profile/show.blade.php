<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex min-w-0 items-center gap-3">
                <x-wcc-logo image-class="h-10 w-auto sm:h-12" />
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                    {{ __('Edit profile') }}
                </h2>
            </div>
            <a
                href="{{ route('dashboard') }}"
                aria-label="Close profile and return to the home dashboard"
                class="destructive-action inline-flex min-h-11 w-full items-center justify-center rounded-xl px-5 py-2.5 text-sm font-semibold shadow-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:ring-offset-2 sm:w-auto"
            >
                Close
            </a>
        </div>
    </x-slot>

    <div>
        <div class="max-w-7xl mx-auto py-10 sm:px-6 lg:px-8">
            <section class="mb-8 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-semibold text-slate-500">WORKSPACE ACCESS</p>
                <p class="mt-2 text-lg font-semibold text-slate-900">{{ auth()->user()->roleLabel() }}</p>
                <p class="mt-1 text-sm text-slate-600">Account status: {{ auth()->user()->approval_status }}{{ auth()->user()->is_active ? '' : ' · inactive' }}</p>
                @if (auth()->user()->isClinicStaff())
                    <p class="mt-1 text-xs text-slate-500">Your role can only be changed by an administrator.</p>
                @endif
            </section>

            @livewire('account-profile')

            <x-section-border />

            @if (Laravel\Fortify\Features::enabled(Laravel\Fortify\Features::updatePasswords()))
                <div class="mt-10 sm:mt-0">
                    @livewire('profile.update-password-form')
                </div>

                <x-section-border />
            @endif

            @if (Laravel\Fortify\Features::canManageTwoFactorAuthentication())
                <div class="mt-10 sm:mt-0">
                    @livewire('profile.two-factor-authentication-form')
                </div>

                <x-section-border />
            @endif

            <div class="mt-10 sm:mt-0">
                @livewire('profile.logout-other-browser-sessions-form')
            </div>

            @if (Laravel\Jetstream\Jetstream::hasAccountDeletionFeatures())
                <x-section-border />

                <div class="mt-10 sm:mt-0">
                    @livewire('profile.delete-user-form')
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
