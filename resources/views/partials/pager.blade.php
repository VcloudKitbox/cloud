@if ($paginator->total() > 25)
<div class="pager">
    <span class="pinfo">{{ number_format($paginator->firstItem() ?? 0) }}–{{ number_format($paginator->lastItem() ?? 0) }} of {{ number_format($paginator->total()) }}</span>
    <label class="pper">Show
        <select aria-label="Records per page" data-no-search onchange="const u = new URL(location.href); u.searchParams.set('per', this.value); u.searchParams.delete('page'); location.href = u.toString();">
            @foreach([25, 50, 100, 200] as $n)<option value="{{ $n }}" @selected($paginator->perPage() === $n)>{{ $n }}</option>@endforeach
        </select> per page</label>
    <span class="sp"></span>
    @if ($paginator->hasPages())
    @if (!$paginator->onFirstPage())<a href="{{ $paginator->previousPageUrl() }}">Previous</a>@endif
    <span class="on">Page {{ $paginator->currentPage() }} Of {{ $paginator->lastPage() }}</span>
    @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}">Next</a>@endif
    @endif
</div>
@endif
