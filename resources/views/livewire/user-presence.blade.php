<div wire:poll.30s="heartbeat">
    @if ($notifications->isNotEmpty())
        <aside class="staff-live-alerts" aria-label="Appointment alerts" aria-live="polite">
            @foreach ($notifications as $notification)
                <article wire:key="staff-alert-{{ $notification->id }}" class="staff-live-alert">
                    <div class="staff-live-alert-heading">
                        <strong>{{ $notification->data['title'] ?? 'Appointment alert' }}</strong>
                        <button
                            type="button"
                            wire:click="dismissNotification('{{ $notification->id }}')"
                            aria-label="Dismiss appointment alert"
                        >×</button>
                    </div>
                    <p>{{ $notification->data['message'] ?? '' }}</p>
                    <div class="staff-live-alert-footer">
                        <time datetime="{{ $notification->created_at->toIso8601String() }}">{{ \App\Support\ClinicTime::formatSystemTimestamp($notification->created_at, 'M j, Y g:i A') }}</time>
                        @if ($notification->type === \App\Notifications\PatientAppointmentDuplicateDetected::class)
                            <a href="{{ route('check-ins.index') }}">Review patient requests →</a>
                        @else
                            <a href="{{ route('appointments') }}">Review schedule →</a>
                        @endif
                    </div>
                </article>
            @endforeach
        </aside>
    @endif
</div>
