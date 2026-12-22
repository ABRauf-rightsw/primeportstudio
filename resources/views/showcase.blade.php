<section class="block planner">
<div><small>03 / CLIP PLANNER</small><h2>How many clips fit?</h2>
<p>Try a few lengths before you start. This is the maximum number of non-overlapping clips that fit the recording. Pauses, framing and your plan can reduce the final count.</p>
<a href="{{ auth()->check()?'/create':'/register' }}" class="more">Start a project ↗</a></div>
<div class="ruler">
<div class="row split"><label for="source-min">Recording length</label><output id="duration" for="source-min">5 min</output></div>
<input type="range" id="source-min" min="1" max="120" value="5">
<div class="row split"><label for="cut-sec">Seconds per clip</label><select id="cut-sec">@foreach([15,30,45,60,90] as $n)<option @selected($n===30) value="{{ $n }}">{{ $n }} sec</option>@endforeach</select></div>
<div class="ticks"></div>
<div aria-live="polite"><strong id="estimate">10</strong> full clips <span id="unused">· 0s left</span></div>
</div></section>
<section class="block destinations">
<small>04 / PUBLISHING GUIDES</small><h2>Choose your next format.</h2>
@foreach(['youtube'=>['YouTube Shorts','Show a result before the steps','youtube-shorts-maker'],'instagram'=>['Instagram Reels','Frame a before and after','instagram-reels-maker'],'tiktok'=>['TikTok','Build a short conversation','tiktok-clip-maker'],'facebook'=>['Facebook Reels','Keep the context in the cut','facebook-reels-maker']] as $icon=>[$name,$line,$path])
<a href="/{{ $path }}"><i class="fa-brands fa-{{ $icon }}"></i><h3>{{ $name }}</h3><span>{{ $line }}</span><i class="fa-solid fa-arrow-right"></i></a>
@endforeach
</section>
