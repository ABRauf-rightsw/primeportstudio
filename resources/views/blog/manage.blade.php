<x-layout title="Manage blog" admin>
<div class="row split"><h1>Blog</h1><a class="btn" href="/admin/blog/edit">+ New article</a></div>
<x-filters placeholder="Search article titles" :advanced="false" :options="[''=>'All articles','published'=>'Published','draft'=>'Draft']"/>
<div class="records"><table aria-label="Articles"><thead><tr><th>Article</th><th>Topic</th><th>Status</th><th>Updated</th><th>Actions</th></tr></thead><tbody>
@forelse($posts as $post)
<tr><td data-label="Article"><b>{{ $post->title }}</b></td><td data-label="Topic">{{ $post->topic }}</td><td data-label="Status"><span class="pill {{ $post->published_at?'active':'' }}">{{ $post->published_at?'Published':'Draft' }}</span></td><td data-label="Updated">{{ $post->updated_at->toDateString() }}</td><td data-label="Actions"><div class="row compact">@if($post->published_at)<a href="{{ $post->link() }}">View ↗</a>@endif<a class="more" href="/admin/blog/edit/{{ $post->id }}">Edit</a></div></td></tr>
@empty<tr><td colspan="5">No matching articles.</td></tr>@endforelse
</tbody></table>@include('pager',['items'=>$posts])</div><p><a class="more" href="/blog">View public blog ↗</a></p></x-layout>
