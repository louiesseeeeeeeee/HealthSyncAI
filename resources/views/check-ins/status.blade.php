<x-guest-layout>
    <main class="min-h-screen bg-slate-50 px-4 py-8 sm:px-6">
        <div class="mx-auto max-w-2xl space-y-4">
            <header class="flex items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
                <div class="flex items-center gap-3 min-w-0">
                    <x-wcc-logo image-class="h-10 w-10" />
                    <div class="min-w-0">
                        <p class="text-sm font-bold tracking-tight text-slate-900">HealthSyncAI</p>
                        <p class="text-xs text-slate-500">Patient Visit Status</p>
                    </div>
                </div>
                <a href="{{ route('patient-check-in') }}" class="inline-flex items-center rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                    Back to Check-in
                </a>
            </header>

            @livewire('patient-visit-status', ['checkInId' => $checkInId])
        </div>
    </main>
</x-guest-layout>
