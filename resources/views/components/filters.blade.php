@props(['placeholder','options'=>[],'advanced'=>true])
<form method="get" class="filters">
<input type="search" name="q" value="{{ (string)request()->string('q')->limit(100,'') }}" maxlength="100" aria-label="{{ $placeholder }}" placeholder="{{ $placeholder }}">
@if($options)<select name="status" aria-label="Filter status">@foreach($options as $key=>$label)<option value="{{ $key }}" @selected(request('status')===$key)>{{ $label }}</option>@endforeach</select>@endif
@if($advanced)
<select name="sort" aria-label="Sort records"><option value="newest">Newest first</option><option value="oldest" @selected(request('sort')==='oldest')>Oldest first</option>@if(request()->is('admin/customers'))<option value="name" @selected(request('sort')==='name')>Name A–Z</option>@endif</select>
<select name="size" aria-label="Rows per page">@foreach([10,25,50] as $n)<option @selected(request()->integer('size')===$n) value="{{ $n }}">{{ $n }} rows</option>@endforeach</select>
@endif
<button>Apply</button>@if(request()->getQueryString())<a class="more" href="{{ url()->current() }}">Reset</a>@endif
</form>
