<x-layout title="Bank transfer" studio>
<a href="/billing">← Plans & billing</a>
<div class="split row"><h1>Pay for {{ $plan->name }}</h1><b class="amount">PKR {{ number_format($plan->price) }} / month</b></div>
@if($methods->isEmpty())
<article class="panel"><h2>Transfers are currently unavailable</h2><p>No receiving account is active. Please check back before sending money.</p></article>
@else
<form action="/billing" method="post" class="grid checkout">@csrf
<input type="hidden" name="plan" value="{{ $plan->id }}">
<input type="hidden" name="amount" value="{{ $plan->price }}">
<article class="panel stack">
<small>01 / TRANSFER</small><h2>Choose where to send</h2>
@foreach($methods as $method)
<label class="bank">
<input type="radio" required name="method" value="{{ $method->id }}" @checked(old('method',$methods->first()->id)==$method->id)>
<b>{{ $method->name }}</b>
<span>Account title <strong>{{ $method->holder }}</strong>Account / IBAN <strong>{{ $method->account }}</strong>{{ $method->instructions }}</span>
</label>
@endforeach
</article>
<article class="panel stack">
<small>02 / CONFIRM</small><h2>Share your transfer ID</h2>
<p>Send exactly <b>PKR {{ number_format($plan->price) }}</b> to the selected account. Check the recipient name before confirming.</p>
<label>Transaction ID or confirmation message<textarea name="proof" required minlength="4" maxlength="1000" rows="5" placeholder="Paste the TID or payment confirmation here">{{ old('proof') }}</textarea></label>
<small>Remove any PIN, password or verification code. Only submit after sending the payment.</small>
<button>Submit for review <i class="fa-solid fa-arrow-right"></i></button>
</article></form>
@endif
</x-layout>
