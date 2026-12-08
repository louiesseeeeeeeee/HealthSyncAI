<x-guest-layout>
    <main class="min-h-screen bg-slate-50 px-4 py-10 sm:px-6">
        <div class="mx-auto max-w-2xl space-y-6">
            <header class="flex items-center gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
                <x-wcc-logo image-class="h-10 w-auto sm:h-12" />
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-slate-900">HealthSyncAI</p>
                    <p class="text-sm text-slate-500">Appointment management</p>
                </div>
            </header>

            @if (session('status'))
                <p class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900" role="status">{{ session('status') }}</p>
            @endif

            <livewire:patient-appointment-rescheduler :appointment-id="$appointmentId" />
        </div>
    </main>
</x-guest-layout>
