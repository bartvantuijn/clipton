@if($pages->hasPages())
    <nav class="pages" aria-label="Pagination">
        @if($pages->previousPageUrl())<a href="{{ $pages->previousPageUrl() }}">← Previous</a>@endif
        <span>{{ $pages->currentPage() }} / {{ $pages->lastPage() }}</span>
        @if($pages->nextPageUrl())<a href="{{ $pages->nextPageUrl() }}">Next →</a>@endif
    </nav>
@endif
