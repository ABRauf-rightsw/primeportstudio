<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach(['','blog','contact',...array_keys(config('pages'))] as $slug)
<url><loc>{{ url('/'.$slug) }}</loc></url>
@endforeach
@for($page=2;$page<=ceil($posts->count()/9);$page++)
<url><loc>{{ url('/blog').'?page='.$page }}</loc></url>
@endfor
@foreach($posts as $post)
<url><loc>{{ $post->link() }}</loc><lastmod>{{ $post->updated_at->toAtomString() }}</lastmod></url>
@endforeach
</urlset>
