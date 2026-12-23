<x-layout title="Create Shorts" studio>
<div id="studio" data-account="{{ auth()->id() }}" data-day="{{ $day }}" data-limit="{{ $plan->seconds }}" data-left="{{ max(0,$plan->downloads-$taken) }}" data-zip="{{ (int)$plan->zip }}" data-height="{{ $plan->height }}">
<div class="row split"><h1>Create Shorts</h1><a id="balance" href="/billing" target="_blank">{{ $plan->name }} · {{ $used }}/{{ $plan->videos }} videos today · {{ max(0,$plan->downloads-$taken) }} downloads left ↗</a></div>
<p id="resume" class="notice" hidden></p>
@if($used>=$plan->videos)<p id="limit-note">Today’s video allowance is used. <a class="more" href="/projects">Reopen a project</a> or start again after midnight PKT.</p>@endif
<form class="panel stack" id="editor">
<label id="links-field">Video link<input type="url" id="url" autocomplete="off" placeholder="Paste a YouTube or direct video link"></label>
<div class="source-divider">or</div>
<label class="drop source-picker">
<input type="file" id="file" accept="video/*" aria-label="Choose a video from this device">
<i class="fa-solid fa-arrow-up-from-bracket" aria-hidden="true"></i>
<span><strong id="source-filename" aria-live="polite">Upload a video</strong><span>From this device · Up to {{ $plan->seconds / 60 }} min</span></span>
<b>Browse</b>
</label>

<div class="row compact" id="clip-settings">
<label>Number of clips<input id="maximum" type="number" min="1" max="{{ $plan->clips }}" required value="{{ min(3,$plan->clips) }}"></label>
<label>Min duration (sec)<input id="shortest" type="number" min="5" max="180" required value="15"></label>
<label>Max duration (sec)<input id="longest" type="number" min="5" max="180" required value="30"></label>
</div>
<div id="export-options" class="stack"><label>Video quality<select id="quality"><option value="720">720p · Faster</option><option value="1080" @disabled($plan->height < 1080)>1080p · {{ $plan->height < 1080 ? 'Upgrade required' : 'Full HD' }}</option></select></label><b>Platform</b><div class="row compact">@foreach($presets as $preset)<label class="choice"><input type="checkbox" name="platform" value="{{ $preset->id }}" data-height="{{ $preset->height }}" data-seconds="{{ $preset->seconds }}" @checked($preset->icon==="instagram" || (!$presets->contains("icon","instagram") && $loop->first))><i class="fa-brands fa-{{ $preset->icon }}"></i>{{ $preset->name }}</label>@endforeach</div><span id="reel-size"></span></div>
<details id="options"><summary>More options</summary>
<div class="stack">

<div class="row compact"><button type="button" class="secondary" id="fetch-source" hidden>Preview source</button><a id="save-source" hidden class="more" download>Download source</a></div>
<div id="source-monitor" hidden>
<video controls playsinline id="original" preload="metadata"></video>
<div class="stack">
<small id="file-info"></small>
<label><input type="checkbox" id="manual"> Pick one moment manually</label>
<div id="markers" hidden class="stack">
<label>Start in seconds<input type="number" min="0" step="1" id="mark-in" value="0"></label>
<button type="button" id="set-in" class="secondary">Set start at playhead</button>
<label>End in seconds<input type="number" min="5" step="1" id="mark-out" value="30"></label>
<button type="button" id="set-out" class="secondary">Set end at playhead</button>
<small>Choose 5–180 seconds within your platform limit. Fine-tune to tenths of a second in the editor.</small>
</div></div></div><div id="branding-options"><div class="row">@foreach(['intro','outro'] as $type)@if($plan->$type)<label><input type="checkbox" id="{{ $type }}" autocomplete="off"> Include saved {{ $type }} (optional)</label>@endif @endforeach</div>
</div></div></details>
<small id="yt-notice" hidden>By creating shorts, you confirm you have the right to use this video. Processing runs in this tab. Keep it open until your clips are ready.</small>
<label class="rights"><input type="checkbox" id="rights" required> I have the right to use this video.</label>
<button id="start">Create Shorts →</button>
</form>
<section hidden id="transfer" aria-label="Video progress">
<div class="job-meta"><span id="queue-label">Browser processing</span><span id="job-quality"></span></div>
<div id="steps"><span>Start</span><span>Download</span><span>Analyze</span><span>Clips</span><span>Ready</span></div>
<div class="transfer-head"><div><span class="job-icon" aria-hidden="true"><i class="fa-solid fa-arrow-down"></i></span><strong id="transfer-title" role="status">Connecting…</strong></div><b id="transfer-percent">—</b></div>
<svg class="speed-chart" aria-hidden="true" viewBox="0 0 600 60" preserveAspectRatio="none">
<defs><linearGradient id="speed-fill" x1="0" y1="0" x2="0" y2="1"><stop stop-color="currentColor" stop-opacity=".36"/><stop offset="100%" stop-color="currentColor" stop-opacity=".01"/></linearGradient></defs>
<path id="speed-area" fill="url(#speed-fill)"/><path id="speed-line" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke"/>
</svg>
<div id="analysis-wave" aria-hidden="true"></div>
<div id="clip-track" aria-hidden="true"></div>
<progress id="transfer-bar" aria-label="Stage progress" max="100"></progress>
<div class="transfer-stats"><div>Downloaded<b id="transfer-size"></b></div><div>Speed<b id="transfer-speed"></b></div><div>Time left<b id="transfer-eta"></b></div></div>
<button type="button" class="secondary" id="abort-source" hidden>Cancel job</button>

<button type="button" class="secondary" id="retry-source" hidden>Retry</button></section>
<div role="status" aria-live="polite" id="import-status" hidden></div>
<article id="processing" class="panel stack" hidden><div class="transfer-head"><h2 id="stage" aria-live="polite"></h2><b id="stage-percent"></b></div><progress id="stage-bar" max="100" aria-label="Current task"></progress><button class="secondary" id="cancel">Cancel processing</button></article>
<p id="error" class="error" role="alert" hidden></p>
<section hidden id="results"><h2>Your highlights</h2><p id="status" aria-live="polite"></p><small id="saved"></small><div class="row export-bar"><button id="zip">Download ZIP</button><button id="all" class="secondary">Select available</button><button id="clear" class="secondary">Clear</button><button id="sync" class="secondary">Refresh access</button></div><div id="clips" class="grid"></div></section>
<dialog><h2>Need more downloads?</h2><p>Allowances reset at midnight PKT. Upgrade for more downloads or refresh after approval.</p><div class="row"><a href="/billing" class="btn" target="_blank">Compare plans ↗</a><button class="secondary" id="refresh">Refresh access</button><button class="secondary" id="dismiss">Close</button></div></dialog>
</div></x-layout>
