@props(['imageClass' => 'h-10 w-auto'])

<span {{ $attributes->class('inline-flex min-w-0 items-center justify-center') }}>
    <img
        src="{{ asset('images/world-citi-colleges-logo.png') }}"
        alt="World Citi Colleges logo"
        class="{{ $imageClass }} block max-w-full object-contain"
    >
</span>
