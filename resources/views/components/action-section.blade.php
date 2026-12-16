<div {{ $attributes->merge(['class' => 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm h-full flex flex-col justify-between']) }}>
    <div class="border-b border-slate-100 pb-3">
        <p style="margin: 0; font-size: 0.68rem; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; color: #b45309;">ACCOUNT PROTECTION</p>
        <h3 class="mt-1 text-base font-bold text-slate-900">{{ $title }}</h3>
        <p class="mt-1 text-xs text-slate-500">{{ $description }}</p>
    </div>

    <div class="mt-4 flex-1">
        {{ $content }}
    </div>
</div>