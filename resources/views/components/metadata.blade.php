@props(['title','description','post','private','canonical'])
@php
$url=$canonical?:url()->current();
$photo=$post?->image()??asset('ride.webp');
$brand=['@type'=>'Organization','name'=>'PrimePortStudio','url'=>url('/')];
$schema=['@context'=>'https://schema.org','@type'=>'WebPage','name'=>$title,'description'=>$description,'url'=>$url,'publisher'=>$brand];
if(request()->is('/'))$schema=array_merge($schema,['@type'=>'WebSite','name'=>'PrimePortStudio']);
if(request()->is('blog'))$schema['@type']='CollectionPage';
if($post)$schema=array_merge($schema,['@type'=>'BlogPosting','headline'=>$title,'mainEntityOfPage'=>$url,'datePublished'=>$post->published_at->toAtomString(),'dateModified'=>$post->updated_at->toAtomString(),'image'=>[$photo],'author'=>$brand,'articleSection'=>$post->topic]);
@endphp
<title>{{ $title }} · PrimePortStudio</title>
<meta name="robots" content="{{ $private?'noindex, nofollow':'index, follow, max-image-preview:large' }}">
@unless($private)
<meta name="description" content="{{ $description }}">
<link rel="canonical" href="{{ $url }}">
<meta property="og:title" content="{{ $title }}">
<meta property="og:site_name" content="PrimePortStudio">
<meta property="og:description" content="{{ $description }}">
<meta property="og:type" content="{{ $post?'article':'website' }}">
<meta property="og:url" content="{{ $url }}">
<meta property="og:image" content="{{ $photo }}">
<meta property="og:image:alt" content="{{ $post?->alt??'Motocross rider at sunset' }}">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $title }}">
<meta name="twitter:description" content="{{ $description }}">
<meta name="twitter:image" content="{{ $photo }}">
@if(config('studio.publisher'))<meta name="google-adsense-account" content="ca-{{ config('studio.publisher') }}">@endif
<script type="application/ld+json">{!! json_encode($schema, JSON_HEX_TAG|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) !!}</script>
@endunless
