@props(['imageClass' => 'h-10 w-10'])

<span {{ $attributes->class('inline-flex shrink-0 items-center justify-center rounded-lg bg-white/95 p-1 shadow-2xs') }}>
    <svg viewBox="12 12 102 118" fill="none" xmlns="http://w3.org" role="img" aria-label="HealthSyncAI Logo" class="{{ $imageClass }} block object-contain">
        <path d="M25 46H39M25 84H39M32 46V84M54 46H68M54 84H68M61 46V84M32 65H61" stroke="#0B0F19" stroke-width="5.2" stroke-linecap="square"/>
        <path d="M32 82C16 83 14 103 33 105C53 107 82 91 108 106" stroke="#0B0F19" stroke-width="3.6" stroke-linecap="round" fill="none"/>
        <path d="M84 19C68 15 58 31 61 52C63 68 72 82 81 94" stroke="#0B57D0" stroke-width="5.2" stroke-linecap="round" fill="none"/>
        <path d="M70 91L82 96L85 83" stroke="#0B57D0" stroke-width="5.2" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
        <path d="M77 121C94 126 105 109 101 87C98 71 89 58 79 47" stroke="#00B140" stroke-width="5.2" stroke-linecap="round" fill="none"/>
        <path d="M90 50L78 45L75 58" stroke="#00B140" stroke-width="5.2" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
    </svg>
</span>
