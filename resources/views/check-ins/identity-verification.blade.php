<x-guest-layout>
    <main class="min-h-screen bg-slate-50 px-4 py-10 sm:px-6">
        <div class="mx-auto max-w-2xl space-y-6">
            <header class="flex items-center gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
                <a href="{{ route('patient-check-in') }}" aria-label="HealthSyncAI public check-in">
                    <x-wcc-logo image-class="h-10 w-auto sm:h-12" />
                </a>
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-slate-900">HealthSyncAI</p>
                    <p class="text-sm text-slate-500">Secure patient check-in</p>
                </div>
            </header>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
                <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Identity verification</p>
                <h1 class="mt-2 text-2xl font-semibold tracking-tight text-slate-900">Verify to continue</h1>
                <p class="mt-3 text-sm leading-6 text-slate-600">
                    This private patient check-in link does not reveal saved details by itself. Verify using a one-time code sent to the email address on file.
                </p>
                <livewire:patient-identity-verification-challenge
                    subject-type="patient"
                    :subject-id="$patientId"
                />
            </section>
        </div>
    </main>
</x-guest-layout>
