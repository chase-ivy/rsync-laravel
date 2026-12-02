{{--
    Previous / Next links for a paged list: {{ $items->links('partials.pagination') }}.
    Filters and the other lists' pages stay in the link (withQueryString / appends in the controller).
    Styled by .pager in admin.css and browse.css.
--}}
@if ($paginator->hasPages())
<div class="pager" role="navigation" aria-label="Pages">
    @if ($paginator->onFirstPage())
        <span class="pager-btn is-off" aria-disabled="true">&lsaquo; Previous</span>
    @else
        <a class="pager-btn" href="{{ $paginator->previousPageUrl() }}" rel="prev">&lsaquo; Previous</a>
    @endif
    <span class="pager-info">Page {{ $paginator->currentPage() }}@if (method_exists($paginator, 'lastPage')) of {{ $paginator->lastPage() }}@endif</span>
    @if ($paginator->hasMorePages())
        <a class="pager-btn" href="{{ $paginator->nextPageUrl() }}" rel="next">Next &rsaquo;</a>
    @else
        <span class="pager-btn is-off" aria-disabled="true">Next &rsaquo;</span>
    @endif
</div>
@endif
