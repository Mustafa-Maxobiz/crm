@if($pager->hasPages())
    <nav aria-label="Pagination" class="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm text-gray-600 dark:text-gray-300">
        <span>Showing {{ $pager->firstItem() ?? 0 }}–{{ $pager->lastItem() ?? 0 }} of {{ $pager->total() }}</span>
        <div class="flex items-center gap-2">
            @if($pager->previousPageUrl())<a class="secondary-button" href="{{ $pager->previousPageUrl() }}">Previous</a>@endif
            <span>Page {{ $pager->currentPage() }} of {{ $pager->lastPage() }}</span>
            @if($pager->nextPageUrl())<a class="secondary-button" href="{{ $pager->nextPageUrl() }}">Next</a>@endif
        </div>
    </nav>
@endif
