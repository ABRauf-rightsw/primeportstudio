<x-layout title="Turn long videos into vertical shorts">
<section id="product" class="hero">
<h1>Long videos. <em>Sharp shorts.</em></h1>
<p>Find the best moments in your footage and turn them into vertical clips for Shorts, Reels and TikTok. Right in your browser.</p>
<div class="row ctas">
<a class="btn" href="{{ auth()->check()?'/create':'/register' }}">Start clipping free <i class="fa-solid fa-arrow-right"></i></a>
<a href="#how" class="secondary btn"><i class="fa-solid fa-scissors"></i> How it works</a>
</div>
<div class="monitor" aria-label="Interactive framing example">
<div class="footage">
<img src="/ride.webp" width="1984" height="793" alt="A motocross rider mid-jump against the setting sun" fetchpriority="high">
<div class="crop"><i></i><i></i><i></i><i></i><span>9:16</span></div>
<div class="sample"><i class="fa-solid fa-film"></i> DESERT RUN <span>/</span> 01</div>
<div class="format"><button type="button" aria-pressed="false" data-mode="wide">Original</button><button type="button" data-mode="short" aria-pressed="true">Short</button></div>
<div class="stamp">00:18<span> / 00:30</span></div>
</div>
<div class="track"><i class="fa-solid fa-wave-square"></i><div class="bars">@for($i=0;$i<206;$i++)<b style="height:{{ 9+abs(sin($i*5.7)*cos($i*.09))*88 }}%"></b>@endfor<div class="region"></div></div><span>00:30</span></div>
</div>
</section>
<div class="platforms row"><small>EXPORT FOR</small>
@foreach(['youtube'=>['YouTube Shorts','youtube-shorts-maker'],'instagram'=>['Instagram Reels','instagram-reels-maker'],'tiktok'=>['TikTok','tiktok-clip-maker'],'facebook'=>['Facebook Reels','facebook-reels-maker']] as $icon=>[$name,$link])
<a href="/{{ $link }}"><i class="fa-brands fa-{{ $icon }}"></i>{{ $name }}</a>@endforeach</div>
<section class="block" id="how"><small>01 / WORKFLOW</small><h2>From footage to feed.</h2>
<div class="workflow">
<div class="examples" aria-label="Mountain, podcast and surfing clip examples"><i></i><i></i><i></i></div>
<div>@foreach(['Choose your source'=>'Open a recording from your device or paste a direct link with cross-origin access.','Set the length'=>'Choose platforms and a duration range. Add saved intros and outros on eligible plans.','Find the highlights'=>'Compare moments ranked by changes in sound and movement. Preview each vertical cut.','Save your picks'=>'Export individual MP4s or bundle your selection into a ZIP before closing the studio.'] as $name=>$text)
<article class="step"><small>0{{ $loop->iteration }}</small><div><h3>{{ $name }}</h3><p>{{ $text }}</p></div></article>@endforeach</div>
</div></section>
<section id="features" class="block"><small>02 / THE STUDIO</small><h2>Keep the good parts.</h2>
<div class="grid features">
@foreach(['wave-square'=>['Highlight detection','Audio peaks, natural pauses and scene changes help surface moments worth reviewing.'],'crop-simple'=>['Vertical framing','Preview the 9:16 center crop and check the action before exporting with original audio.'],'hard-drive'=>['Local workspace','Your footage stays on your device. Your browser remembers the cuts so you can return to them.']] as $icon=>[$name,$description])
<article><i class="fa-solid fa-{{ $icon }}"></i><h3>{{ $name }}</h3><p>{{ $description }}</p></article>@endforeach</div>
<a class="more" href="/video-to-shorts">Read the clipping guide ↗</a></section>
@include('showcase')
<section class="block" id="pricing"><small>05 / PRICING</small><h2>Pick your monthly plan.</h2><x-plans :plans="$plans"/></section>
@if($posts->count())
<section class="block"><small>06 / BLOG</small><div class="row split"><h2>Editing notes.</h2><a href="/blog" class="more">All articles ↗</a></div><x-stories :posts="$posts"/></section>
@endif
<section class="block faq"><div><small>FAQ</small><h2>Before you cut.</h2></div><div>
@foreach(['Can I paste a YouTube link?'=>'Paste a public video you have permission to use. A connected worker prepares your clips. If YouTube restricts access, use your own recording.','Which browser should I use?'=>'Use a recent desktop Chrome or Edge with H.264 and AAC encoding. Try MP4 files first.','Can I revisit my clips?'=>'Reopen a project in the same browser with its original file for up to seven days. Keep backups of your exports.','What does Clip Score mean?'=>'It estimates highlight potential from audio and visual signals. Audience performance will vary.','How do paid plans work?'=>'Choose a bank or wallet in Billing, send the exact amount and submit your transfer ID. Your plan starts after manual approval.'] as $q=>$a)<details><summary>{{ $q }}</summary><p>{{ $a }}</p></details>@endforeach</div>
</section><section class="end row"><h2>Make your first cut.</h2><a class="btn" href="/register">Get started free →</a></section>
</x-layout>
