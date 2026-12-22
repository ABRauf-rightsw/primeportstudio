@if($items->total()||$items->currentPage()>1)
<nav class="pages" aria-label="Pagination">
<span>{{ $items->firstItem()??0 }}–{{ $items->lastItem()??0 }} of {{ number_format($items->total()) }}</span>
<div>
@if($items->previousPageUrl())<a aria-label="Previous page" rel="prev" href="{{ $items->previousPageUrl() }}">‹</a>@endif
@php($last=$items->lastPage())
@php($current=$items->currentPage())
@php($numbers=collect([1,max(1,$current-1),$current,min($last,$current+1),$last])->filter(fn($n)=>$n<=$last)->unique()->sort()->values())
@foreach($numbers as $i=>$n)
@if($i && $n>$numbers[$i-1]+1)<span>…</span>@endif
<a @if($n===$current)aria-current="page"@endif href="{{ $items->url($n) }}">{{ $n }}</a>
@endforeach
@if($items->nextPageUrl())<a aria-label="Next page" rel="next" href="{{ $items->nextPageUrl() }}">›</a>@endif
</div></nav>
@endif
