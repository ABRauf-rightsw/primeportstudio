<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Services\ImageStore;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BlogController extends Controller
{
    public function index()
    {
        $posts = Post::published()->paginate(9);
        abort_if($posts->currentPage() > $posts->lastPage(), 404);

        return view('blog.index', compact('posts'));
    }

    public function article(string $slug)
    {
        $post = Post::published()->whereSlug($slug)->firstOrFail();

        return view('blog.article', ['post' => $post, 'related' => Post::published()->whereKeyNot($post->id)->take(3)->get()]);
    }

    public function cover(string $file, ImageStore $images)
    {
        $post = Post::whereCover('images/'.$file)->firstOrFail();
        $private = ! $post->published_at || $post->published_at->isFuture();
        abort_if($private && ! auth()->user()?->can('admin'), 404);

        return $images->response($post->cover, $private);
    }

    public function manage(Request $r)
    {
        return view('blog.manage', ['posts' => Post::when($r->filled('q'), fn ($b) => $b->where('title', 'like', '%'.$r->string('q')->limit(100, '').'%'))->when($r->query('status') === 'draft', fn ($b) => $b->whereNull('published_at'))->when($r->query('status') === 'published', fn ($b) => $b->where('published_at', '<=', now()))->latest('updated_at')->latest('id')->paginate(10)->withQueryString()]);
    }

    public function edit(?Post $post = null)
    {
        return view('blog.edit', ['post' => $post ?? new Post]);
    }

    public function save(Request $r, ImageStore $images, ?Post $post = null)
    {
        $post ??= new Post;
        $data = $r->validate(['title' => 'required|string|max:130', 'topic' => 'required|string|max:40', 'excerpt' => 'required|string|max:180', 'body' => 'required|string|max:100000', 'status' => 'required|in:draft,publish', 'cover' => ImageStore::RULE, 'alt' => [Rule::requiredIf($r->hasFile('cover') || ($post->cover && ! $r->boolean('remove'))), 'nullable', 'string', 'max:150']]);
        $post->fill(collect($data)->only(['title', 'topic', 'excerpt', 'body', 'alt'])->all());
        if (! $post->exists) {
            $post->user_id = $r->user()->id;
            $slug = substr(Str::slug($data['title']), 0, 110) ?: 'article';
            $post->slug = Post::whereSlug($slug)->exists() ? $slug.'-'.Str::lower(Str::random(8)) : $slug;
        }
        $post->published_at = $data['status'] === 'publish' ? ($post->published_at ?? now()) : null;
        $images->save($post, 'cover', $r->file('cover'), $r->boolean('remove'));

        return redirect('/admin/blog')->with('notice', $post->published_at ? 'Article published.' : 'Draft saved.');
    }

    public function destroy(Post $post, ImageStore $images)
    {
        $post->delete();
        $images->discard($post->cover);

        return redirect('/admin/blog')->with('notice', 'Article removed.');
    }
}
