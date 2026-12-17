<div class="vm-nav" aria-label="Pagination">
    @if ($items->previousPageUrl())
        <a href="{{ $items->previousPageUrl() }}">Previous</a>
    @endif
    <span>Page {{ $items->currentPage() }} of {{ $items->lastPage() }}</span>
    @if ($items->hasMorePages())
        <a href="{{ $items->nextPageUrl() }}">Next</a>
    @endif
</div>
