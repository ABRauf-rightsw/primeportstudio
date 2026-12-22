<x-layout title="Bulk Editor" studio>
<div id="batch" data-height="{{ $plan->height }}" data-limit="{{ $plan->seconds }}" data-zip="{{ (int)$plan->zip }}">
<div class="row split">
<div><small>EDITING TOOLS &nbsp; / &nbsp; {{ $plan->name }}</small><h1>Bulk Editor</h1></div>
<a class="batch-balance" href="/billing" target="_blank"><i class="fa-solid fa-circle"></i><span id="balance">{{ max(0,$plan->videos-$used) }} videos · {{ max(0,$plan->downloads-$taken) }} downloads left today</span> ↗</a>
</div>
<p>Brand full videos in one pass. Each MP4 keeps its own frame shape and audio.</p>
<div class="batch-layout">
<section class="stack">
<label class="drop batch-drop stack" id="drop">
<i class="fa-solid fa-layer-group"></i>
<b>Drop videos here or <u>browse files</u></b>
<small>Multiple files · Up to {{ $plan->seconds/60 }} min each · On this device</small>
<input type="file" id="files" accept="video/*" multiple>
</label>
<div class="panel stack queue-box">
<div class="row split"><h2>Queue <span id="total">0</span></h2><button id="clear" class="secondary" disabled>Clear queue</button></div>
<div id="queue"><p>Your videos will appear here.</p></div>
</div>
<div class="panel stack">
<div class="row split"><h2>Watermark preview</h2><small id="sample-name">Select a video</small></div>
<div id="stage"><i class="fa-solid fa-film"></i><div id="player" hidden><video playsinline muted id="sample" preload="metadata"></video><canvas id="overlay"></canvas></div></div>
<div id="transport" class="row" hidden><button id="play" class="secondary">Play</button><input type="range" aria-label="Seek video" min="0" value="0" step="0.1" id="seek"><small id="clock"></small></div>
<small>Preview shows the main video. Open a finished MP4 to review the complete sequence.</small>
</div>
</section>
<section class="stack">
<fieldset class="panel stack" id="branding">
<small>APPLY TO ALL</small>
<h2>Branding</h2>
@foreach(['intro','outro'] as $key)
@if($plan->$key)
<div class="asset-choice">
<label>{{ ucfirst($key) }}<select id="{{ $key }}"><option value="none">None</option><option value="saved">Use saved {{ $key }}</option><option value="file">Choose video…</option></select></label>
<label id="{{ $key }}-picker" hidden>Up to 10 seconds · 20 MB<input type="file" id="{{ $key }}-file" accept="video/*"></label>
</div>
@else
<a class="row split locked" href="/billing" target="_blank">{{ ucfirst($key) }}<small><i class="fa-solid fa-lock"></i> Upgrade ↗</small></a>
@endif
@endforeach
@if($plan->intro||$plan->outro)<a class="more" href="/settings" target="_blank">Manage saved assets ↗</a>@endif
<div class="batch-rule"></div>
<label>Watermark<select id="mark"><option value="text">Text</option><option value="logo">Image or logo</option><option value="off">None</option></select></label>
<label id="text-box">Display text<input id="caption" type="text" maxlength="60" placeholder="Your name or @handle"></label>
<label id="logo-box" hidden>Logo · PNG, JPEG or WebP<input type="file" id="logo" accept="image/png,image/jpeg,image/webp"></label>
<div class="stack" id="placement">
<div class="row compact"><label>Position<select id="position"><option value="tr">Top right</option><option value="tl">Top left</option><option value="br">Bottom right</option><option value="bl">Bottom left</option><option value="cc">Center</option></select></label>
<label id="color-box">Color<input type="color" value="#ffffff" id="color"></label></div>
<label>Size <output id="scale-value">24%</output><input type="range" min="8" max="65" value="24" id="scale"></label>
<label>Opacity <output id="opacity-value">80%</output><input type="range" min="10" max="100" value="80" id="opacity"></label>
<label><input type="checkbox" id="all-parts" checked> Include on intro and outro</label>
</div>
<div class="batch-rule"></div>
<label>Output quality<select id="quality">@if($plan->height>=1080)<option value="1080">Up to 1080p</option>@endif<option value="720">Up to 720p</option></select></label>
<small>H.264 MP4 · 30 fps · Smaller videos stay at source size. Branding clips fit inside the video frame.</small>
<label><input type="checkbox" id="rights"> I have permission to edit these videos and assets.</label>
</fieldset>
<div class="panel stack batch-action">
<small>Each completed video uses one video credit and one download. Failed items can be retried. Save results before leaving.</small>
<button id="start" disabled>Process batch <i class="fa-solid fa-arrow-right"></i></button>

@if($plan->zip)<button id="zip" class="secondary" disabled><i class="fa-solid fa-file-zipper"></i> Download ready files as ZIP</button>@endif
</div>
</section>
</div>
<div id="batch-status" role="status" aria-live="polite" hidden><span id="batch-message"></span><button id="cancel" class="secondary" hidden>Stop processing</button></div>
<dialog id="review"><div class="row split"><b>Export preview</b><button id="close" class="secondary">Close</button></div><video controls playsinline></video></dialog>
</div></x-layout>
