<x-layout :title="$post->title" :description="$post->excerpt" :post="$post">
<article class="reading block">
<div class="prose">
<a href="/blog" class="more">← Blog</a> &nbsp; / &nbsp; {{ $post->topic }}
@can('admin')<a href="/admin/blog/edit/{{ $post->id }}">Edit article</a>@endcan
<h1>{{ $post->title }}</h1><p>{{ $post->excerpt }}</p>
<small>By <a href="/about">PrimePortStudio</a> · <time datetime="{{ $post->published_at->toAtomString() }}">{{ $post->published_at->format('M j, Y') }}</time> · {{ $post->minutes() }} min read</small>
</div>
<img class="lead-photo" src="{{ $post->image() }}" alt="{{ $post->alt??'Motocross rider at sunset' }}" width="1024" height="508" fetchpriority="high">
<div class="prose">
{!! Str::markdown($post->body,['html_input'=>'strip','allow_unsafe_links'=>false,'max_nesting_level'=>20]) !!}
<a href="{{ auth()->check()?'/create':'/register' }}" class="btn">Open the studio →</a>
</div></article>
@if($related->count())<section class="block"><h2>Read next</h2><x-stories :posts="$related"/></section>@endif
</x-layout>
