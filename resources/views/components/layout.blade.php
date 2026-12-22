@props(['title','studio'=>false,'admin'=>false,'description'=>'Find highlight moments and create vertical clips in your browser for YouTube Shorts, Instagram, Facebook and TikTok.','post'=>null,'canonical'=>null])
<!doctype html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<x-metadata :title="$title" :description="$description" :post="$post" :private="$studio||$admin||request()->is('login','register','forgot-password','reset-password/*')" :canonical="$canonical"/>
<link rel="icon" href="/mark.svg">
<link rel="stylesheet" href="/build/app.css?v={{ is_file(public_path('build/app.css')) ? filemtime(public_path('build/app.css')) : 0 }}">
<script type="module" src="/build/app.js?v={{ is_file(public_path('build/app.js')) ? filemtime(public_path('build/app.js')) : 0 }}"></script>
</head><body class="{{ $admin?'ops':($studio?'customer':'') }}" data-owner="{{ auth()->id() }}">
<header><nav class="wrap row">
<a class="brand row" href="/"><img src="/mark.svg" width="37" alt="">PrimePort<span>Studio</span></a>
<div id="links" class="row" role="navigation" aria-label="{{ $admin?'Administration':($studio?'Studio':'Main') }}">
@if($admin)
@foreach(['Workspace'=>[''=>['house','Overview'],'customers'=>['users','Customers'],'payments'=>['receipt','Payments'],'methods'=>['building-columns','Bank accounts']],'Management'=>['plans'=>['sliders','Plans & presets'],'blog'=>['pen-to-square','Blog'],'inbox'=>['inbox','Inbox'],'activity'=>['clock-rotate-left','Activity log']]] as $group=>$links)
<small>{{ $group }}</small>
@foreach($links as $path=>[$icon,$label])
@php($current=($path===''?request()->is('admin'):request()->is('admin/'.$path,'admin/'.$path.'/*'))||($path==='customers'&&is_numeric(request()->segment(2))))
<a @if($current) aria-current="page" class="current" @endif href="{{ $path?'/admin/'.$path:'/admin' }}"><i class="fa-solid fa-{{ $icon }}"></i>{{ $label }}</a>
@endforeach
@endforeach
<a href="/dashboard" class="back-studio"><i class="fa-solid fa-arrow-up-right-from-square"></i>Open studio</a>
@elseif($studio)
@foreach(['dashboard'=>['table-columns','Dashboard'],'projects'=>['folder-open','Projects'],'create'=>['scissors','Create Shorts'],'bulk'=>['layer-group','Bulk Editor'],'billing'=>['wallet','Billing'],'settings'=>['sliders','Settings'],'blog'=>['book-open','Blog']] as $path=>[$icon,$label])
@if($path==='create')<small>EDITING TOOLS</small>@elseif($path==='billing')<small>ACCOUNT</small>@endif
<a @if(request()->is($path)) aria-current="page" class="current" @endif href="/{{ $path }}"><i class="fa-solid fa-{{ $icon }}"></i>{{ $label }}</a>
@endforeach
@can('admin')<a href="/admin">Admin</a>@endcan
@else
<a class="blog-link" href="/blog">Blog</a>
@guest<a class="mobilog" href="/login">Log in</a>@endguest <a href="/#product">Product</a><a href="/#features">Features</a><a href="/#how">How it works</a><a href="/#pricing">Pricing</a>
@endif</div>
<div class="row actions">@if($admin)<span class="operator"><i class="fa-solid fa-shield-halved"></i> {{ auth()->user()->name }} · Admin</span>@endif
@if($studio||$admin)<a href="/settings" class="avatar-link" hidden><img class="avatar" data-avatar width="34" height="34" alt="Profile"></a>@endif
@if($studio||$admin)<form method="post" action="/logout">@csrf<button class="secondary">Log out</button></form>
@else
@auth<a class="btn" href="/dashboard">Dashboard ↗</a>@else<a href="/login">Log in</a><a class="btn" href="/register">Get started <i class="fa-solid fa-arrow-right"></i></a>@endauth
@endif
<button id="menu" aria-label="Toggle navigation"><i class="fa-solid fa-bars"></i></button></div></nav></header>
<main class="wrap {{ $studio||$admin?'workspace':'' }}">
@if(session('notice'))<p class="notice">{{ session('notice') }}</p>@endif
@if($errors->any())<p class="error">{{ $errors->first() }}</p>@endif
{{ $slot }}</main>
@unless($admin)<footer class="wrap footer-grid">
<div><a class="brand row" href="/"><img src="/mark.svg" width="33" alt="">PrimePort<span>Studio</span></a><p>© {{ date('Y') }} PrimePortStudio</p></div>
<div><b>Product</b><a href="/#how">How it works</a><a href="/#pricing">Pricing</a><a href="/video-to-shorts">Video to shorts</a></div>
<div><b>Studio</b><a href="/blog">Blog</a><a href="/about">About us</a><a href="/contact">Contact</a></div>
<div><b>Policies</b><a href="/privacy">Privacy</a><a href="/terms">Terms</a><a href="/rights">Content rights</a></div>
</footer>@endunless
</body></html>
