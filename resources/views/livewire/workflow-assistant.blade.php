<div class="workflow-assistant-widget">
    @if ($isOpen)
        <section id="workflow-assistant-panel" class="workflow-assistant" aria-labelledby="workflow-assistant-title">
            <header class="workflow-assistant-header">
                <div class="workflow-assistant-heading">
                    <span class="workflow-assistant-mark" aria-hidden="true">✦</span>
                    <div>
                        <p>HealthSyncAI · Workflow assistant</p>
                        <h2 id="workflow-assistant-title">Not sure where to go?</h2>
                        <small>Ask about a task or jump straight to a workspace.</small>
                    </div>
                </div>
                <div class="workflow-assistant-header-actions">
                    @if ($conversation !== [])
                        <button class="workflow-assistant-reset" type="button" wire:click="startNewConversation" aria-label="Start a new conversation" title="New conversation">↻</button>
                    @endif
                    <button class="workflow-assistant-close" type="button" wire:click="close" aria-label="Close assistant">×</button>
                </div>
            </header>

            <div class="workflow-assistant-chat" aria-live="polite">
                @if ($conversation === [])
                    <div class="workflow-assistant-message assistant-message">
                        <span class="workflow-assistant-message-mark" aria-hidden="true">✦</span>
                        <p>Hello, {{ auth()->user()->first_name ?: auth()->user()->name }}. I can help you find the right clinic workflow.</p>
                    </div>
                    <div class="workflow-assistant-menu">
                        <p class="workflow-assistant-section-label">Choose a workspace</p>
                        <div class="workflow-assistant-cards">
                            @foreach ($suggestions as $suggestion)
                                <button
                                    class="workflow-assistant-card"
                                    type="button"
                                    wire:key="assistant-suggestion-{{ $loop->index }}"
                                    wire:click="askSuggestedQuestion('{{ $suggestion['question'] }}')"
                                >
                                    <span class="workflow-assistant-card-icon" aria-hidden="true">{{ $suggestion['icon'] }}</span>
                                    <span>
                                        <strong>{{ $suggestion['title'] }}</strong>
                                        <small>{{ $suggestion['detail'] }}</small>
                                    </span>
                                    <span class="workflow-assistant-card-arrow" aria-hidden="true">→</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @else
                    @foreach ($conversation as $message)
                        <article wire:key="assistant-turn-{{ $loop->index }}" class="workflow-assistant-turn">
                            <div class="workflow-assistant-message user-message">
                                <p>{{ $message['question'] }}</p>
                            </div>
                            <div class="workflow-assistant-message assistant-message">
                                <span class="workflow-assistant-message-mark" aria-hidden="true">✦</span>
                                <div>
                                    <p>{{ $message['answer'] }}</p>
                                    @if ($message['scheduled_appointments'] !== [])
                                        <ul class="workflow-assistant-appointments" aria-label="Scheduled appointments">
                                            @foreach ($message['scheduled_appointments'] as $appointment)
                                                <li wire:key="assistant-appointment-{{ $loop->parent->index }}-{{ $loop->index }}">
                                                    <strong>{{ $appointment['time'] }}</strong>
                                                    <span>{{ $appointment['name'] }} · {{ $appointment['appointment_type'] }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                    @if ($message['destination_route'] && isset($destinations[$message['destination_route']]))
                                        <a class="workflow-assistant-open-link" href="{{ $destinations[$message['destination_route']]['url'] }}">
                                            Open {{ $destinations[$message['destination_route']]['label'] }} <span aria-hidden="true">→</span>
                                        </a>
                                    @endif
                                    @if (($message['navigation_routes'] ?? []) !== [])
                                        <ul class="workflow-assistant-appointments" aria-label="Workspace navigation links">
                                            @foreach ($message['navigation_routes'] ?? [] as $navigationRoute)
                                                @if (isset($destinations[$navigationRoute]))
                                                    <li wire:key="assistant-navigation-{{ $loop->parent->index }}-{{ $loop->index }}">
                                                        <a href="{{ $destinations[$navigationRoute]['url'] }}">{{ $destinations[$navigationRoute]['label'] }}</a>
                                                    </li>
                                                @endif
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            </div>
                        </article>
                    @endforeach
                @endif
            </div>

            <form class="workflow-assistant-form" wire:submit="ask">
                <label class="sr-only" for="workflow-assistant-question">Ask about a clinic workflow</label>
                <input
                    id="workflow-assistant-question"
                    type="text"
                    wire:model="question"
                    maxlength="200"
                    placeholder="Ask a question..."
                >
                <button type="submit" aria-label="Send question">↑</button>
            </form>

            @error('question')
                <p class="workflow-assistant-error" role="alert">{{ $message }}</p>
            @enderror

            <p class="workflow-assistant-note">Navigation guidance only; this assistant does not provide medical advice.</p>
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
