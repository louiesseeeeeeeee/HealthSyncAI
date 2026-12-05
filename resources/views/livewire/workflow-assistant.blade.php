<div class="workflow-assistant-widget">
    @if ($isOpen)
        <section id="workflow-assistant-panel" class="workflow-assistant" aria-labelledby="workflow-assistant-title">
            <div class="workflow-assistant-header">
                <div class="workflow-assistant-heading">
                    <span class="workflow-assistant-mark" aria-hidden="true">✦</span>
                    <div>
                        <p>HealthSyncAI assistant</p>
                        <h2 id="workflow-assistant-title">Not sure where to go?</h2>
                        <small>Ask about a task, appointment time, or who can manage it.</small>
                    </div>
                </div>
                <button class="workflow-assistant-close destructive-action" type="button" wire:click="close" aria-label="Close assistant">×</button>
            </div>

            <form class="workflow-assistant-form" wire:submit="ask">
                <label class="sr-only" for="workflow-assistant-question">What do you need help finding?</label>
                <input
                    id="workflow-assistant-question"
                    type="text"
                    wire:model="question"
                    maxlength="200"
                    placeholder="e.g. Who is scheduled between 12 PM and 1 PM?"
                >
                <button type="submit">Ask</button>
            </form>

            @error('question')
                <p class="workflow-assistant-error">{{ $message }}</p>
            @enderror

            @if (auth()->user()->isAdmin())
                <div class="workflow-assistant-suggestions" aria-label="Suggested questions">
                    <button type="button" wire:click="askSuggestedQuestion('How do I approve an account?')">Approve an account</button>
                    <button type="button" wire:click="askSuggestedQuestion('Where is the clinic overview?')">Clinic overview</button>
                </div>
            @else
                <div class="workflow-assistant-suggestions" aria-label="Suggested questions">
                    <button type="button" wire:click="askSuggestedQuestion('Where do I review patient check-ins?')">Patient check-in</button>
                    <button type="button" wire:click="askSuggestedQuestion('Where do I find appointments and queue?')">Appointments &amp; queue</button>
                    <button type="button" wire:click="askSuggestedQuestion('Who is scheduled between 12 PM and 1 PM today?')">Today’s noon appointments</button>
                    <button type="button" wire:click="askSuggestedQuestion('Where can I search patient records?')">Patient records</button>
                    <button type="button" wire:click="askSuggestedQuestion('Where can I find prescriptions?')">Prescription records</button>
                </div>
            @endif

            @if ($answer !== '')
                <div class="workflow-assistant-answer" role="status">
                    <p>{{ $answer }}</p>
                    @if ($scheduledAppointments !== [])
                        <ul class="mt-3 space-y-2" aria-label="Scheduled appointments">
                            @foreach ($scheduledAppointments as $appointment)
                                <li class="rounded-lg bg-white/70 px-3 py-2 text-sm text-slate-800">
                                    <strong>{{ $appointment['time'] }}</strong> · {{ $appointment['name'] }} · {{ $appointment['appointment_type'] }}
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($destination)
                        <a href="{{ $destination['url'] }}">Open {{ $destination['label'] }} <span aria-hidden="true">→</span></a>
                    @endif
                </div>
            @endif

            <p class="workflow-assistant-note">Navigation help only. This assistant does not provide medical advice.</p>
        </section>
    @endif

    <button
        class="workflow-assistant-launcher"
        type="button"
        wire:click="toggle"
        aria-expanded="{{ $isOpen ? 'true' : 'false' }}"
        aria-label="{{ $isOpen ? 'Close HealthSyncAI assistant' : 'Open HealthSyncAI assistant' }}"
        @if ($isOpen) aria-controls="workflow-assistant-panel" @endif
    >
        <span class="workflow-assistant-launcher-mark" aria-hidden="true">✦</span>
        <span>AI assistant</span>
    </button>
</div>
