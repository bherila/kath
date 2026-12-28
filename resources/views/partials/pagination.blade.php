@if ($paginator->hasPages())
    <nav aria-label="Pages" class="flex justify-between">
        <span>@if (! $paginator->onFirstPage())<a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="link">Newer</a>@endif</span>
        <span>@if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}" rel="next" class="link">Older</a>@endif</span>
    </nav>
@endif
