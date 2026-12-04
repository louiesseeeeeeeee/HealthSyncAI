@props(['imageClass' => 'h-10 w-auto'])

<span {{ $attributes->class('inline-flex items-center justify-center rounded-lg bg-[#062a5e] p-2') }}>
    <img src="{{ asset('images/world-citi-colleges-logo.png') }}" alt="World Citi Colleges logo" class="{{ $imageClass }}">
</span>
