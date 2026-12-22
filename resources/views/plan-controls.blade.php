<h1>Plans & presets</h1><p>Videos and downloads reset at midnight Pakistan time. Prices are monthly in PKR.</p><p>Disabling a paid plan ends access at the next membership check. Disabling Basic pauses processing for Basic accounts.</p>
@foreach([...$plans,new App\Models\Plan] as $p)
<details><summary>{{ $p->name??'+ Create plan' }}</summary><form class="stack" method="post" action="/admin/config">@csrf<input type="hidden" name="id" value="{{ $p->id }}">
<div class="row compact">@foreach(['name','price','videos','downloads','clips','seconds','height'] as $field)<label>{{ ucfirst($field) }}<input name="{{ $field }}" required value="{{ $p->$field }}" @readonly($p->id===1 && $field==='price')></label>@endforeach</div><div class="row">
@foreach(['intro','outro','zip','active'] as $field)<label><input name="{{ $field }}" type="checkbox" @checked($p->$field)> {{ ucfirst($field) }}</label>@endforeach
<button>Save plan</button></div></form></details>@endforeach
@include('pager',['items'=>$plans])<h2>Vertical presets</h2>
@foreach($presets as $p)<form class="row compact item" method="post" action="/admin/config">@csrf<b>{{ $p->name }}</b><label>Max seconds<input name="seconds" value="{{ $p->seconds }}"></label><label>Quality (720 or 1080)<input name="height" value="{{ $p->height }}"></label><button name="preset" value="{{ $p->id }}">Save</button></form>@endforeach
