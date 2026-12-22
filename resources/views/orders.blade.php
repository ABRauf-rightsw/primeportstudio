@if(request()->is('billing'))
<form action="/billing#history" class="filters"><select name="status" aria-label="Subscription status"><option value="">All subscriptions</option>@foreach(['active','pending','failed','cancelled','expired'] as $state)<option value="{{ $state }}" @selected(request('status')===$state)>{{ $state==='failed'?'Declined':ucfirst($state) }}</option>@endforeach</select><button>Filter</button></form>
@endif
<div class="records"><table aria-label="Subscription history"><thead><tr><th>Order</th><th>Plan</th><th>Subscription</th><th>Payment</th><th>Details</th></tr></thead><tbody>
@forelse($orders as $order)
@php($payment=$order->payment)
<tr><td data-label="Order">#{{ $order->id }}<small>{{ $order->created_at->toDateString() }}</small></td><td data-label="Plan">{{ $order->plan->name }}</td>
<td data-label="Subscription"><span class="pill {{ $order->status }}">{{ $order->status==='failed'?'Declined':ucfirst($order->status) }}</span>@if($order->ends_at)<small>Ends {{ $order->ends_at->toDateString() }}</small>@endif</td>
<td data-label="Payment">@if($payment)PKR {{ number_format($payment->amount) }}<small>{{ $payment->destination['name']??'Manual transfer' }} · {{ $payment->status==='failed'?'Declined':ucfirst($payment->status) }}</small>@else—@endif</td>
<td data-label="Details">{{ $payment?->review_note??'—' }}@if($payment?->proof)<details><summary>Transfer reference</summary><p>{{ $payment->proof }}</p></details>@endif</td></tr>
@empty<tr><td colspan="5">No matching subscriptions.</td></tr>@endforelse
</tbody></table>@include('pager',['items'=>$orders])</div>
