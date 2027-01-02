@props(['imageClass' => 'h-10 w-10'])

<span {{ $attributes->class('inline-flex shrink-0 items-center justify-center overflow-hidden rounded-lg bg-white p-0.5 shadow-2xs') }}>
    <img src="{{ asset('images/healthsyncai-logo.png?v=7') }}" alt="HealthSyncAI Logo" class="{{ $imageClass }} block object-contain">
</span>
