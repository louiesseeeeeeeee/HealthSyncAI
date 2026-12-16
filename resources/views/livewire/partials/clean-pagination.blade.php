@if ($paginator->hasPages())
    @php
        $current = $paginator->currentPage();
        $last = $paginator->lastPage();
        $startPage = max(1, $current - 2);
        $endPage = min($last, $current + 2);
        if ($endPage - $startPage < 4) {
            if ($startPage === 1) {
                $endPage = min($last, 5);
            } else {
                $startPage = max(1, $last - 4);
            }
        }
    @endphp
    <div style="position: relative; z-index: 30; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; gap: 0.65rem; padding: 1.1rem 1.25rem 4.75rem 1.25rem; border-top: 1px solid #e2e8f0; background: #ffffff;">
        <p style="margin: 0; font-size: 0.84rem; font-weight: 500; color: #475569;">
            Showing {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} of {{ $paginator->total() }} {{ $label ?? 'results' }}
        </p>

        <nav aria-label="Pagination" style="display: inline-flex; flex-wrap: wrap; align-items: center; gap: 0.45rem;">
            @if ($paginator->onFirstPage())
                <span style="display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.48rem 0.9rem; border-radius: 0.65rem; border: 1px solid #e2e8f0; background: #f8fafc; color: #94a3b8; font-size: 0.8rem; font-weight: 600; cursor: not-allowed;">
                    ← Prev
                </span>
            @else
                <button type="button" wire:click="previousPage('{{ $paginator->getPageName() }}')" style="display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.48rem 0.9rem; border-radius: 0.65rem; border: 1px solid #cbd5e1; background: #ffffff; color: #172b4d; font-size: 0.8rem; font-weight: 700; cursor: pointer;">
                    ← Prev
                </button>
            @endif

            @if ($startPage > 1)
                <button type="button" wire:click="gotoPage(1, '{{ $paginator->getPageName() }}')" style="min-width: 2.35rem; height: 2.35rem; padding: 0 0.6rem; border-radius: 0.65rem; border: 1px solid #cbd5e1; background: #ffffff; color: #172b4d; font-size: 0.8rem; font-weight: 700; cursor: pointer;">1</button>
                @if ($startPage > 2)
                    <span style="padding: 0 0.25rem; color: #94a3b8; font-weight: 700;">…</span>
                @endif
            @endif

            @for ($page = $startPage; $page <= $endPage; $page++)
                @if ($page === $current)
                    <span aria-current="page" style="display: inline-flex; align-items: center; justify-content: center; min-width: 2.35rem; height: 2.35rem; padding: 0 0.65rem; border-radius: 0.65rem; background: #192f52; color: #ffffff; font-size: 0.8rem; font-weight: 800;">
                        {{ $page }}
                    </span>
                @else
                    <button type="button" wire:click="gotoPage({{ $page }}, '{{ $paginator->getPageName() }}')" style="min-width: 2.35rem; height: 2.35rem; padding: 0 0.65rem; border-radius: 0.65rem; border: 1px solid #cbd5e1; background: #ffffff; color: #172b4d; font-size: 0.8rem; font-weight: 700; cursor: pointer;">
                        {{ $page }}
                    </button>
                @endif
            @endfor

            @if ($endPage < $last)
                @if ($endPage < $last - 1)
                    <span style="padding: 0 0.25rem; color: #94a3b8; font-weight: 700;">…</span>
                @endif
                <button type="button" wire:click="gotoPage({{ $last }}, '{{ $paginator->getPageName() }}')" style="min-width: 2.35rem; height: 2.35rem; padding: 0 0.65rem; border-radius: 0.65rem; border: 1px solid #cbd5e1; background: #ffffff; color: #172b4d; font-size: 0.8rem; font-weight: 700; cursor: pointer;">{{ $last }}</button>
            @endif

            @if ($paginator->hasMorePages())
                <button type="button" wire:click="nextPage('{{ $paginator->getPageName() }}')" style="display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.48rem 0.9rem; border-radius: 0.65rem; border: 1px solid #cbd5e1; background: #ffffff; color: #172b4d; font-size: 0.8rem; font-weight: 700; cursor: pointer;">
                    Next →
                </button>
            @else
                <span style="display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.48rem 0.9rem; border-radius: 0.65rem; border: 1px solid #e2e8f0; background: #f8fafc; color: #94a3b8; font-size: 0.8rem; font-weight: 600; cursor: not-allowed;">
                    Next →
                </span>
            @endif
        </nav>
    </div>
@endif
