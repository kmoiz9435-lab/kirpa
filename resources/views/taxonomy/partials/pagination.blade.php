@if ($paginator->hasPages())
    <nav class="taxonomy-pagination" aria-label="Pagination">
        @if ($paginator->onFirstPage())
            <span class="page-btn is-disabled" aria-disabled="true">&lsaquo; Previous</span>
        @else
            <a class="page-btn" href="{{ $paginator->previousPageUrl() }}" rel="prev">&lsaquo; Previous</a>
        @endif

        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="page-ellipsis" aria-hidden="true">{{ $element }}</span>
            @endif

            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page === $paginator->currentPage())
                        <span class="page-btn is-current" aria-current="page">{{ $page }}</span>
                    @else
                        <a class="page-btn" href="{{ $url }}" aria-label="Go to page {{ $page }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if ($paginator->hasMorePages())
            <a class="page-btn" href="{{ $paginator->nextPageUrl() }}" rel="next">Next &rsaquo;</a>
        @else
            <span class="page-btn is-disabled" aria-disabled="true">Next &rsaquo;</span>
        @endif
    </nav>

    <p class="pagination-summary">
        Showing {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ $paginator->total() }} {{ $label ?? 'records' }}
    </p>
@endif
