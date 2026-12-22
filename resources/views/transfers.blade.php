<section id="methods"><h1>Bank accounts</h1>
<p>Only enabled accounts appear at checkout. Enter the exact beneficiary details shown by your bank or wallet.</p>
@foreach([...$methods,new App\Models\TransferMethod] as $method)
<details><summary>{{ $method->name??'+ Add bank or wallet' }} @if($method->exists) · {{ $method->active?'Enabled':'Disabled' }} @endif</summary>
<form method="post" action="/admin/methods" class="stack panel">@csrf
<input type="hidden" name="id" value="{{ $method->id }}">
<div class="row compact">
<label>Bank or wallet<input name="name" value="{{ $method->name }}" required maxlength="80"></label>
<label>Account title<input name="holder" value="{{ $method->holder }}" required maxlength="100"></label>
<label>Account number, IBAN or mobile<input name="account" value="{{ $method->account }}" minlength="5" maxlength="90" required></label></div>
<label>Transfer instructions<input name="instructions" value="{{ $method->instructions }}" maxlength="500"></label>
<div class="row"><label><input name="active" type="checkbox" @checked($method->active)> Enable at checkout</label><button>Save account</button></div>
</form></details>
@endforeach@include('pager',['items'=>$methods])</section>
