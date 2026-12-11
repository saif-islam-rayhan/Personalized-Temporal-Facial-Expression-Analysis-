@if ($paginator->hasPages())
    @if ($paginator->onFirstPage())
        <span>Prev</span>
    @else
        <a href="{{ $paginator->previousPageUrl() }}">Prev</a>
    @endif

    @foreach ($paginator->getUrlRange(1, $paginator->lastPage()) as $page => $url)
        @if ($page == $paginator->currentPage())
            <span class="active">{{ $page }}</span>
        @else
            <a href="{{ $url }}">{{ $page }}</a>
        @endif
    @endforeach

    @if ($paginator->hasMorePages())
        <a href="{{ $paginator->nextPageUrl() }}">Next</a>
    @else
        <span>Next</span>
    @endif
@endif
