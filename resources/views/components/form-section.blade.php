@props(['submit'])

<div {{ $attributes->merge(['class' => 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm h-full flex flex-col justify-between']) }}>
    <div class="border-b border-slate-100 pb-3">
        <p style="margin: 0; font-size: 0.68rem; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; color: #1d4ed8;">SECURITY CREDENTIALS</p>
        <h3 class="mt-1 text-base font-bold text-slate-900">{{ $title }}</h3>
        <p class="mt-1 text-xs text-slate-500">{{ $description }}</p>
    </div>

    <form wire:submit="{{ $submit }}" class="mt-4 flex-1 flex flex-col justify-between">
        <div style="display: flex; flex-direction: column; gap: 1rem;">
            {{ $form }}
        </div>

        @if (isset($actions))
            <div style="margin-top: 1.25rem; padding-top: 1rem;" class="flex items-center justify-end border-t border-slate-100">
                {{ $actions }}
            </div>
        @endif
    </form>
</div>