<x-app-layout>
    <main class="min-h-screen bg-slate-50 px-4 py-8 sm:px-6 lg:py-12">
        <div class="mx-auto max-w-6xl space-y-6">
            @if (session('status'))
                <p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('status') }}</p>
            @endif

            <header class="flex flex-wrap items-center justify-between gap-4 rounded-3xl border border-cyan-100 bg-white p-6 shadow-sm sm:p-8">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-wide text-cyan-800">Student simulation workspace</p>
                    <h1 class="mt-2 text-3xl font-semibold tracking-tight text-slate-900">Allied-health practice</h1>
                    <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">Practice with synthetic scenarios. The records below are fictional and are not connected to HealthSyncAI clinic data.</p>
                </div>
                <a href="{{ route('dashboard') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Back to overview</a>
            </header>

            <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm leading-6 text-amber-950">
                <strong>Simulation only.</strong> Do not enter real patient information. Student accounts cannot access clinic patient records, appointments, prescriptions, or queue management.
            </section>

            <section class="grid grid-cols-1 gap-5 lg:grid-cols-2" aria-label="Fictional practice cases">
                <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Fictional case · HS-SIM-001</p>
                            <h2 class="mt-2 text-xl font-semibold text-slate-900">Sample Patient A</h2>
                        </div>
                        <span class="rounded-full bg-cyan-50 px-3 py-1 text-xs font-semibold text-cyan-900">Practice scenario</span>
                    </div>
                    <dl class="mt-5 grid grid-cols-2 gap-4 text-sm">
                        <div><dt class="text-slate-500">Age</dt><dd class="mt-1 font-medium text-slate-900">20</dd></div>
                        <div><dt class="text-slate-500">Visit reason</dt><dd class="mt-1 font-medium text-slate-900">Routine wellness check</dd></div>
                        <div><dt class="text-slate-500">Temperature</dt><dd class="mt-1 font-medium text-slate-900">36.8 °C</dd></div>
                        <div><dt class="text-slate-500">Blood pressure</dt><dd class="mt-1 font-medium text-slate-900">118/76 mmHg</dd></div>
                    </dl>
                    <p class="mt-5 border-t border-slate-100 pt-4 text-sm leading-6 text-slate-600">Learning prompt: document the reported concern, summarize the observations, and identify when a supervising clinician should be consulted.</p>
                </article>

                <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Fictional case · HS-SIM-002</p>
                            <h2 class="mt-2 text-xl font-semibold text-slate-900">Sample Patient B</h2>
                        </div>
                        <span class="rounded-full bg-cyan-50 px-3 py-1 text-xs font-semibold text-cyan-900">Practice scenario</span>
                    </div>
                    <dl class="mt-5 grid grid-cols-2 gap-4 text-sm">
                        <div><dt class="text-slate-500">Age</dt><dd class="mt-1 font-medium text-slate-900">22</dd></div>
                        <div><dt class="text-slate-500">Visit reason</dt><dd class="mt-1 font-medium text-slate-900">Follow-up education</dd></div>
                        <div><dt class="text-slate-500">Temperature</dt><dd class="mt-1 font-medium text-slate-900">37.0 °C</dd></div>
                        <div><dt class="text-slate-500">Blood pressure</dt><dd class="mt-1 font-medium text-slate-900">122/80 mmHg</dd></div>
                    </dl>
                    <p class="mt-5 border-t border-slate-100 pt-4 text-sm leading-6 text-slate-600">Learning prompt: practice clear patient education notes and list questions for discussion with the assigned supervisor.</p>
                </article>
            </section>
        </div>
    </main>
</x-app-layout>
