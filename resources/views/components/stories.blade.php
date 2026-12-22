@props(['posts'])
<div class="stories">
@foreach($posts as $item)
<a href="{{ $item->link() }}" class="story">
<div><img src="{{ $item->image() }}" width="1024" height="508" alt="{{ $item->alt??'Motocross rider at sunset' }}" loading="{{ request()->is('blog') && $loop->first?'eager':'lazy' }}"></div>
<small>{{ $item->topic }} &nbsp; / &nbsp; {{ $item->minutes() }} MIN READ</small>
<h3>{{ $item->title }} <span>↗</span></h3>
<p>{{ $item->excerpt }}</p>
</a>
@endforeach
</div>
