<x-layout :title="$title">
<div class="entrance">
<div class="entrance-art"><span>STUDIO SERIES &nbsp; / &nbsp; 02</span><strong>Behind<br>the mic.</strong></div>
<form method="post" action="/{{ request()->segment(1) }}" class="panel auth stack">@csrf
<small>PRIMEPORT STUDIO</small><h2>{{ $title }}</h2>
@if(request()->is('register'))<label>Full name<input name="name" required value="{{ old('name') }}"></label>@endif
<input type="hidden" name="token" value="{{ request()->route('token') }}">
<label>Email<input type="email" name="email" required value="{{ old('email',request()->query('email')) }}"></label>
@unless(request()->is('forgot-password'))<label>Password<input type="password" name="password" required></label>
@if(request()->is('login'))<div class="row"><label><input type="checkbox" name="remember"> Remember me</label><a href="/forgot-password">Forgot password?</a></div>
@else<label>Confirm password (10+ characters)<input type="password" name="password_confirmation" required></label>@endif
@endunless
<button>{{ request()->is('login')?'Log in':(request()->is('forgot-password')?'Send reset link':$title) }} →</button>
@if(request()->is('login'))<a href="/register">Create a free account</a>@else<a href="/login">Back to login</a>@endif</form></div></x-layout>
