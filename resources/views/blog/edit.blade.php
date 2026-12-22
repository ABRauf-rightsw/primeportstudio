<x-layout title="Article editor" admin>
<a href="/admin/blog">← Blog</a><h1>{{ $post->exists?'Edit article':'New article' }}</h1>
<form class="edit-layout" method="post" enctype="multipart/form-data" action="{{ url('/admin/blog/'.$post->id) }}">@csrf
<div class="stack">
<label>Article title<input required maxlength="130" name="title" value="{{ old('title',$post->title) }}"></label>
<label>Summary and search description<textarea required maxlength="180" name="excerpt" rows="3">{{ old('excerpt',$post->excerpt) }}</textarea></label>
<label>Article · Markdown supported<textarea required rows="20" maxlength="100000" name="body" placeholder="Use ## for section headings and a blank line for each paragraph.">{{ old('body',$post->body) }}</textarea></label>
</div>
<aside class="panel stack">
<label>Topic<input name="topic" required maxlength="40" value="{{ old('topic',$post->topic) }}"></label>
@if($post->cover)<img src="{{ $post->image() }}" alt="{{ $post->alt }}" class="thumbnail"><label><input type="checkbox" name="remove"> Remove cover</label>@endif
<label>Cover photo<input type="file" name="cover" data-image="1600" accept="image/jpeg,image/png,image/webp"></label>
<label>Describe the photo<input name="alt" maxlength="150" value="{{ old('alt',$post->alt) }}"></label>
<button type="submit" name="status" value="publish">{{ $post->published_at?'Update article':'Publish article' }}</button>
<button type="submit" name="status" value="draft" class="secondary">{{ $post->published_at?'Unpublish and save draft':'Save draft' }}</button>
</aside></form>
@if($post->exists)<details><summary>Delete article</summary><form action="/admin/blog/{{ $post->id }}" method="post">@csrf @method('DELETE')<button class="secondary">Permanently delete article and cover</button></form></details>@endif
</x-layout>
