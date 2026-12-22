<div class="records">
<table aria-label="Payment requests">
<thead><tr><th>Customer</th><th>Plan</th><th>Amount</th><th>Submitted</th><th>Status</th><th>Payment details</th></tr></thead><tbody>
@forelse($pending as $order)
@php($payment=$order->payment)
<tr>
<td data-label="Customer"><a href="/admin/{{ $order->user_id }}"><b>{{ $order->user->name }}</b><small>{{ $order->user->email }}</small></a></td>
<td data-label="Plan">{{ $order->plan->name }}</td>
<td data-label="Amount"><b>PKR {{ number_format($payment->amount) }}</b></td>
<td data-label="Submitted">{{ $order->created_at->format('d M Y') }}<small>#{{ $order->id }}</small></td>
<td data-label="Status"><span class="pill {{ $payment->status }}">{{ $payment->status==='failed'?'Declined':ucfirst($payment->status) }}</span></td>
<td data-label="Payment"><button type="button" class="secondary" data-open="payment-{{ $order->id }}">{{ $payment->status==='pending'?'Review':'Details' }} ↗</button>
<dialog id="payment-{{ $order->id }}" aria-label="Payment details">
<div class="row split"><h2>Payment #{{ $order->id }}</h2><form method="dialog"><button class="secondary" aria-label="Close">×</button></form></div>
<b>{{ $order->user->email }} · {{ $order->plan->name }} · PKR {{ number_format($payment->amount) }}</b>
<p>{{ implode(' · ',$payment->destination??[]) }} · {{ $payment->created_at }} UTC</p>
<div class="proof">{{ $payment->proof??'No transfer reference supplied' }}</div>
@if($payment->status==='pending')
<form class="stack" action="/admin/{{ $order->user_id }}" method="post">@csrf
<input type="hidden" name="order" value="{{ $order->id }}">
<label>Reply to customer (optional)<input name="note" maxlength="250"></label>
<label><input type="checkbox" required> I checked the account, amount and reference against the statement.</label>
<div class="row"><button name="action" value="paid">Approve payment</button><button class="secondary" name="action" value="failed">Decline</button></div>
</form>
@else<p>{{ $payment->review_note }}</p>@endif
</dialog></td></tr>
@empty<tr><td colspan="6"><div class="empty-row"><i class="fa-regular fa-circle-check"></i> {{ $section==='overview'?'No payments awaiting review.':'No matching payments.' }}</div></td></tr>@endforelse
</tbody></table>
@if($section!=='overview')@include('pager',['items'=>$pending])@endif</div>
