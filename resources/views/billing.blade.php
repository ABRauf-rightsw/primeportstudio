<x-layout title="Billing" studio>
<small>MEMBERSHIP</small><h1>Plans & billing</h1>
<p>Pay by bank transfer or mobile wallet. Your month begins on approval. No automatic charges.</p>
@if($pending)<article class="panel"><small>UNDER REVIEW</small><h2>{{ $pending->plan->name }} · PKR {{ number_format($pending->payment->amount) }}</h2><p>Payment #{{ $pending->id }} is awaiting confirmation. Please don’t send a second payment.</p></article>@endif
<x-plans :plans="$plans" billing :current="$plan->id" :pending="(bool)$pending"/>
@if($plan->id!==1 && !$pending)<form method="post" action="/billing/cancel">@csrf<button class="secondary">Cancel immediately and return to Basic</button></form>@endif
<h2 id="history">Payment & subscription history</h2>@include('orders')</x-layout>
