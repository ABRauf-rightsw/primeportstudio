@props(['plans','billing'=>false,'current'=>null,'pending'=>false])
<div class="grid plans">
@foreach($plans as $p)
<article class="panel stack {{ $p->id===2?'highlight':'' }}">
<div class="row split"><h3>{{ $p->name }}</h3>@if($current===$p->id)<small>YOUR PLAN</small>@elseif($p->id===2)<small>RECOMMENDED</small>@endif</div>
<h2>PKR {{ number_format($p->price) }} <small>/ mo</small></h2>
<ul>@foreach([$p->videos." source ".Str::plural("video",$p->videos)." per day","$p->downloads clip downloads per day","$p->clips clips per project",($p->seconds/60)." min per video",$p->height.'p vertical MP4',$p->zip?'ZIP included':'Individual downloads',$p->intro||$p->outro?'Creator branding':null] as $feature)
@if($feature)<li><i class="fa-solid fa-check"></i> {{ $feature }}</li>@endif
@endforeach</ul>
@if(!$billing)<a class="btn {{ $p->id===2?'':'secondary' }}" href="{{ auth()->check()?'/billing':'/register' }}">Get started →</a>
@elseif(!$pending && $p->id!==1)<a class="btn {{ $p->id===2?'':'secondary' }}" href="/checkout/{{ $p->id }}">{{ $current===$p->id?'Renew for one month':'Choose '.$p->name }} →</a>@endif
</article>@endforeach</div><small>Daily allowances reset at 00:00 Pakistan time. YouTube imports require an available worker and an accessible public recording.</small>
