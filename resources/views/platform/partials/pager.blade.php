@if ($items->hasPages())
    <nav class="pager" aria-label="Pagination">
        <span
            >Page {{ $items->currentPage() }} of {{ $items->lastPage() }} · {{ $items->total() }} records</span
        >
        <div>
            @if ($items->previousPageUrl())
                <a class="button subtle" href="{{ $items->previousPageUrl() }}"
                    >Previous</a
                >
            @endif
            @if ($items->nextPageUrl())
                <a class="button subtle" href="{{ $items->nextPageUrl() }}"
                    >Next</a
                >
            @endif
        </div>
    </nav>
@endif
