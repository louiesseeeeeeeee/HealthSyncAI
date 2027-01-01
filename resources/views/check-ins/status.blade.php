<x-guest-layout>
    <main class="min-h-screen bg-gradient-to-b from-slate-100 via-slate-50 to-white px-4 py-8 sm:px-6">
        <div class="mx-auto max-w-2xl space-y-5">
            <header class="flex items-center justify-between gap-4 rounded-2xl border border-slate-200/80 bg-white px-5 py-4 shadow-sm">
                <div class="flex items-center gap-3.5 min-w-0">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-slate-50 p-1.5">
                        <x-wcc-logo image-class="h-10 w-10" />
                    </div>
                    <div class="min-w-0">
                        <p class="text-base font-bold tracking-tight text-slate-900">HealthSyncAI</p>
                        <p class="text-xs font-medium text-slate-500">Patient Visit &amp; Live Queue Tracker</p>
                    </div>
                </div>
                <a href="{{ route('patient-check-in') }}" class="inline-flex items-center gap-1.5 rounded-xl bg-[#192f52] px-4 py-2 text-xs font-semibold text-white shadow-2xs transition hover:bg-[#132440]">
                    &larr; Check-In Portal
                </a>
            </header>

            @livewire('patient-visit-status', ['checkInId' => $checkInId])
        </div>
    </main>
</x-guest-layout>
