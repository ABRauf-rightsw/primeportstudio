<x-layout :title="$page[0]" :description="Str::limit($page[2],155)">
<article class="block prose"><small>PRIMEPORTSTUDIO</small><h1>{{ $page[0] }}</h1><h2>{{ $page[1] }}</h2><p>{{ $page[2] }}</p><p>{{ $page[3] }}</p>
@foreach(config('guides.'.request()->path(),[]) as $heading=>$paragraph)
<h2>{{ $heading }}</h2><p>{{ $paragraph }}</p>
@endforeach
@if(request()->is('privacy','terms','rights','about'))
<a href="/contact" class="more">Contact the studio ↗</a>
@else
<a href="/blog" class="more">More editing guides ↗</a>
<p><a href="{{ auth()->check()?'/create':'/register' }}" class="btn">Create shorts →</a></p>
@endif
</article></x-layout>
