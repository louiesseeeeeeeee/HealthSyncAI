@props(['imageClass' => 'h-10 w-10'])

<span {{ $attributes->class('inline-flex shrink-0 items-center justify-center rounded-lg bg-white/95 p-1 shadow-2xs') }}>
    <svg viewBox="14 14 92 92" fill="none" xmlns="http://w3.org" role="img" aria-label="HealthSyncAI Logo" class="{{ $imageClass }} block object-contain">
        <path d="M24 34H37V82H24V34ZM56 34H69V82H56V34ZM35 55H58V61H35V55Z" fill="#0F172A"/>
        <path d="M26 74C16 74 14 88 26 91C42 95 76 74 102 89" stroke="#0F172A" stroke-width="4" stroke-linecap="round"/>
        <path d="M77 20C64 14 53 26 55 43C57 58 72 66 74 82" stroke="#1D4ED8" stroke-width="5.5" stroke-linecap="round"/>
        <path d="M66 76L74.5 85L81 74.5" stroke="#1D4ED8" stroke-width="5.5" stroke-linecap="round" stroke-linejoin="round"/>
        <path d="M66 102C80 108 91 96 89 79C87 64 72 56 70 40" stroke="#16A34A" stroke-width="5.5" stroke-linecap="round"/>
        <path d="M78 46L69.5 37L63 47.5" stroke="#16A34A" stroke-width="5.5" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
</span>
