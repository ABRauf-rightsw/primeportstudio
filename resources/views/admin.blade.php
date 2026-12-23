<x-layout title="Administration" admin>
@if($section==='customer')
<a class="more" href="/admin/customers">← Customers</a>
@php($membership=App\Services\Membership::current($customer))
<h1>{{ $customer->name }}</h1><p>{{ $customer->email }} · {{ $membership->plan->name }} · {{ App\Services\Membership::usage($customer)['used'] }} videos used</p>
<form class="row compact panel" data-review-customer method="post">@csrf<button name="action" value="toggle">{{ $customer->active?'Deactivate':'Activate' }}</button><button name="action" value="reset">Reset daily videos</button>
<label>Plan<select name="plan">@foreach($plans->where('active',true) as $p)<option value="{{ $p->id }}" @selected($p->is($membership->plan))>{{ $p->name }}</option>@endforeach</select></label><button name="action" value="assign">Replace subscription</button></form>
<h2 id="history">Subscriptions</h2>@include('orders')
<p>Project history and edits stay on the device.</p>

@elseif($section==='overview')
@include('overview')
<p class="panel"><strong>YouTube import</strong> · {{ app(\App\Services\VideoSource::class)->diagnostic() }}</p>
@elseif($section==='customers')
<h1>Customers</h1>
<x-filters placeholder="Search name or email" :options="[''=>'All accounts','active'=>'Active','inactive'=>'Inactive']"/>
<div class="records"><table aria-label="Customers"><thead><tr><th>Customer</th><th>Email</th><th>Status</th><th>Joined</th><th>Actions</th></tr></thead><tbody>
@forelse($customers as $user)
<tr><td data-label="Customer"><b>{{ $user->name }}</b><small>#{{ $user->id }}</small></td><td data-label="Email">{{ $user->email }}</td><td data-label="Status"><span class="pill {{ $user->active?'active':'failed' }}">{{ $user->active?'Active':'Inactive' }}</span></td><td data-label="Joined">{{ $user->created_at->format('d M Y') }}</td><td data-label="Actions"><a class="more" href="/admin/{{ $user->id }}">Manage →</a></td></tr>
@empty<tr><td colspan="5">No matching customers.</td></tr>@endforelse
</tbody></table>@include('pager',['items'=>$customers])</div>
@elseif($section==='payments')
<h1>Payments</h1>
<x-filters placeholder="Search email, order ID or TID" :options="['pending'=>'Pending','paid'=>'Approved','failed'=>'Declined','all'=>'All payments']"/>
@include('payment-table')
@elseif($section==='plans')
@include('plan-controls')
@elseif($section==='methods')
@include('transfers')
@elseif($section==='activity')
<h1>Activity log</h1>
<x-filters placeholder="Search actions"/>
<div class="records"><table aria-label="Activity log"><thead><tr><th>Time · UTC</th><th>Admin</th><th>Action</th></tr></thead><tbody>
@forelse($activities as $entry)
<tr><td data-label="Time">{{ $entry->created_at }}</td><td data-label="Admin">#{{ $entry->user_id }}</td><td data-label="Action">{{ $entry->action }}</td></tr>
@empty<tr><td colspan="3">No activity found.</td></tr>@endforelse
</tbody></table>@include('pager',['items'=>$activities])</div>
@endif</x-layout>
