@php($page=$posts->currentPage())
<x-layout :title="'Creator blog and video editing guides'.($page>1?' · Page '.$page:'')" :canonical="$page>1?$posts->url($page):url('/blog')" description="Practical video editing guides for podcasters, filmmakers and creators. Learn to frame vertical clips, review audio and find strong stories in long recordings.">
<section class="block journal">
<small>PRIMEPORTSTUDIO / BLOG</small>
<h1>Editing <em>notes.</em></h1>
<p>Practical ideas for the next time you hit record.</p>
@can('admin')<a href="/admin/blog" class="more">Manage articles →</a>@endcan
@if($posts->isEmpty())<p>There are no published articles yet.</p>@endif
<x-stories :posts="$posts"/>
@include('pager',['items'=>$posts])
</section></x-layout>
