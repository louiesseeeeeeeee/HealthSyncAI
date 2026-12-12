<section
    x-data="{
        started: false,
        completed: false,
        loading: false,
        answer: '',
        answerError: '',
        summary: '',
        messages: [],
        addMessage(speaker, text) {
            this.messages.push({ speaker, text });
        },
        start() {
            this.started = true;
            this.completed = false;
            this.summary = '';
            this.messages = [];
            this.addMessage('assistant', 'Hello! I am HealthSyncAI. What health concern or symptoms are bringing you in today?');
        },
        async send() {
            const response = this.answer.trim();
            if (!response || this.loading) return;

            this.answerError = '';
            this.addMessage('patient', response);
            this.answer = '';
            this.loading = true;

            try {
                const res = await fetch('{{ route('patient-check-in.ai-intake') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ action: 'chat', messages: this.messages }),
                });
                const data = await res.json();
                this.addMessage('assistant', data.reply || 'Could you tell me when this started?');
            } catch (e) {
                this.addMessage('assistant', 'Connection error. You can still end the chat or fill out the form directly.');
            } finally {
                this.loading = false;
            }
        },
        async endConversation() {
            if (this.loading || this.messages.length < 2) {
                this.answerError = 'Please share your concern first before ending.';
                return;
            }

            this.answerError = '';
            this.loading = true;

            try {
                const res = await fetch('{{ route('patient-check-in.ai-intake') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ action: 'summarize', messages: this.messages }),
                });
                const data = await res.json();
                this.summary = data.summary || '';
                this.completed = true;
                this.addMessage('assistant', this.summary + '\n\n(No medication is prescribed. Submit the form to save this summary to your visit remarks.)');

                const form = document.getElementById('patient-check-in-form');
                if (form && form.elements.namedItem('reason_for_visit')) {
                    const field = form.elements.namedItem('reason_for_visit');
                    const existing = field.value.replace(/\n*\[HealthSyncAI Intake Summary\][\s\S]*$/, '').trim();
                    const aiBlock = '[HealthSyncAI Intake Summary]\n' + this.summary;
                    field.value = existing ? (existing + '\n\n' + aiBlock) : aiBlock;
                    field.dispatchEvent(new Event('input', { bubbles: true }));
                }
            } catch (e) {
                this.answerError = 'Could not generate summary. Please try again.';
            } finally {
                this.loading = false;
            }
        },
        restart() {
            this.started = false;
            this.completed = false;
            this.answer = '';
            this.summary = '';
            this.messages = [];
            const form = document.getElementById('patient-check-in-form');
            if (form && form.elements.namedItem('reason_for_visit')) {
                const field = form.elements.namedItem('reason_for_visit');
                field.value = field.value.replace(/\n*\[HealthSyncAI Intake Summary\][\s\S]*$/, '').trim();
            }
        },
    }"
    class="overflow-hidden rounded-3xl border border-blue-100 bg-white shadow-lg shadow-slate-200/60"
>
    <div class="bg-[#192f52] px-5 py-5 text-white sm:px-8 sm:py-7">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-blue-200">A calmer first step</p>
            <span class="rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-semibold text-blue-50">✦ HealthSyncAI Symptom Intake</span>
        </div>
        <h2 class="mt-3 text-2xl font-semibold tracking-tight sm:text-3xl">Tell us what’s bringing you in</h2>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-blue-100">
            Chat with HealthSyncAI about your concern. We will recommend whether you need to visit the clinic—we never prescribe medication.
        </p>
    </div>

    <div class="p-5 sm:p-8">
        <p class="text-sm leading-6 text-slate-600">
            When you end the conversation, a summary and clinic visit recommendation will be added to your visit remarks if you submit a walk-in or online appointment. Leaving without submitting does not save any record.
        </p>

        <div x-cloak x-show="!started" class="mt-6 flex flex-col items-start gap-4 rounded-2xl border border-blue-100 bg-blue-50/60 p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
            <div>
                <p class="font-semibold text-slate-900">Start an AI-guided symptom conversation</p>
                <p class="mt-1 text-sm leading-5 text-slate-600">You can skip this conversation and go straight to the check-in form at any time.</p>
            </div>
            <button type="button" x-on:click="start()" class="inline-flex min-h-12 shrink-0 items-center justify-center gap-2 rounded-xl bg-[#192f52] px-5 py-3 text-sm font-semibold text-white shadow-sm hover:bg-[#29456c]">
                <span>✦</span> Start Conversation
            </button>
        </div>

        <div x-cloak x-show="started" class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 bg-slate-50 px-4 py-3 sm:px-5">
                <div>
                    <p class="text-sm font-semibold text-slate-900">HealthSyncAI Guided Conversation</p>
                    <p class="text-xs text-slate-500">No prescriptions given · Saved only if you submit your visit.</p>
                </div>
                <button type="button" x-on:click="restart()" class="rounded-lg px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-200">Clear</button>
            </div>

            <div class="flex min-h-64 max-h-96 flex-col gap-3 overflow-y-auto bg-white p-4 sm:p-5">
                <template x-for="(message, index) in messages" :key="index">
                    <div class="flex min-w-0" :class="message.speaker === 'patient' ? 'justify-end' : 'justify-start'">
                        <article class="max-w-[85%] rounded-2xl px-4 py-3" :class="message.speaker === 'patient' ? 'bg-[#192f52] text-white' : 'border border-blue-100 bg-blue-50 text-slate-800'">
                            <p class="text-[11px] font-semibold uppercase" :class="message.speaker === 'patient' ? 'text-blue-200' : 'text-blue-800'" x-text="message.speaker === 'patient' ? 'You' : 'HealthSyncAI'"></p>
                            <p class="mt-1 whitespace-pre-line text-sm leading-6" x-text="message.text"></p>
                        </article>
                    </div>
                </template>
                <div x-show="loading" class="text-xs italic text-slate-500">HealthSyncAI is thinking...</div>
            </div>

            <div class="border-t border-slate-200 bg-slate-50 p-4 sm:p-5">
                <p x-show="answerError" x-text="answerError" class="mb-2 text-xs font-medium text-red-600"></p>

                <template x-if="!completed">
                    <div class="space-y-3">
                        <div class="flex gap-2">
                            <input
                                type="text"
                                x-model="answer"
                                x-on:keydown.enter.prevent="send()"
                                placeholder="Type your symptoms here..."
                                class="flex-1 rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 focus:border-blue-600 focus:outline-none"
                            />
                            <button type="button" x-on:click="send()" class="rounded-xl bg-[#192f52] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#29456c]">
                                Send
                            </button>
                        </div>

                        <div class="flex items-center justify-between pt-1">
                            <span class="text-xs text-slate-500">Done chatting?</span>
                            <button type="button" x-on:click="endConversation()" class="rounded-lg border border-emerald-600 bg-emerald-50 px-3.5 py-2 text-xs font-semibold text-emerald-800 hover:bg-emerald-100">
                                ✓ End &amp; Get Clinic Recommendation
                            </button>
                        </div>
                    </div>
                </template>

                <template x-if="completed">
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-xs text-emerald-900">
                        ✓ Summary attached to your visit remarks! Submit the Walk-In or Appointment form to save it.
                    </div>
                </template>
            </div>
        </div>
    </div>
</section>
