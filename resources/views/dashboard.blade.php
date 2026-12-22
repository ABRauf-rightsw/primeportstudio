<x-layout title="Dashboard" studio>
<section class="welcome"><small>YOUR STUDIO</small><h1>Welcome, {{ $u->name }}</h1><div class="row"><a href="/create" class="btn">Create Shorts <i class="fa-solid fa-arrow-right"></i></a><a class="btn secondary" href="/bulk"><i class="fa-solid fa-layer-group"></i>Bulk Editor</a></div></section>
<div class="grid metrics">
<article><small>VIDEOS TODAY</small><h2>{{ $used }} / {{ $plan->videos }} videos used</h2><progress value="{{ $used }}" max="{{ max(1,$plan->videos) }}"></progress><p>{{ max(0,$plan->videos-$used) }} remaining today</p></article>
<article><small>DOWNLOADS TODAY</small><h2>{{ $taken }} / {{ $plan->downloads }} exports</h2><progress value="{{ $taken }}" max="{{ max(1,$plan->downloads) }}"></progress><p>Resets at midnight PKT</p></article>
<article><small>MEMBERSHIP</small><h2>{{ $plan->name }}</h2><p>{{ $sub->ends_at?'Expires '.$sub->ends_at->toDateString():'No expiry' }}</p><a href="/billing">Manage plan →</a></article></div>
<div class="row split"><h2>Recent projects on this device</h2><a href="/projects">All projects →</a></div><x-history :limit="4"/></x-layout>
