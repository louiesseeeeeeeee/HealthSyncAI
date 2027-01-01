<x-guest-layout>
    <main class="min-h-screen bg-slate-50/80 px-4 py-8 sm:px-6 sm:py-12">
        <div class="mx-auto max-w-xl space-y-6">
            <header class="flex items-center justify-between gap-4">
                <div class="flex items-center gap-3 min-w-0">
                    <x-wcc-logo image-class="h-10 w-10" />
                    <div class="min-w-0">
                        <p class="text-base font-bold tracking-tight text-slate-900">HealthSyncAI</p>
                        <p class="text-xs text-slate-500">Patient Visit &amp; Live Queue Tracker</p>
                    </div>
                </div>
                <a href="{{ route('patient-check-in') }}" class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 shadow-2xs transition hover:border-slate-300 hover:bg-slate-50">
                    &larr; Check-In Portal
                </a>
            </header>

            @livewire('patient-visit-status', ['checkInId' => $checkInId])
        </div>
    </main>
</x-guest-layout>
