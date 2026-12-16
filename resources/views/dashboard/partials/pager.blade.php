@if($paginator->hasPages())
<nav class="pager">
  @if($paginator->onFirstPage())<span>السابق</span>@else<a href="{{ $paginator->previousPageUrl() }}">السابق</a>@endif
  <em>صفحة {{ $paginator->currentPage() }} من {{ $paginator->lastPage() }}</em>
  @if($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}">التالي</a>@else<span>التالي</span>@endif
</nav>
@endif
