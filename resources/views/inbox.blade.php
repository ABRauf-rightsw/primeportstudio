<x-layout title="Inbox" admin><h1>Contact inbox</h1>
<x-filters placeholder="Search email or message"/>
<div class="records"><table aria-label="Contact messages"><thead><tr><th>Sender</th><th>Message</th><th>Received · UTC</th><th>Actions</th></tr></thead><tbody>
@forelse($messages as $message)
<tr><td data-label="Sender"><a class="more" href="mailto:{{ $message->email }}">{{ $message->email }}</a></td><td data-label="Message"><div class="proof">{{ $message->message }}</div></td><td data-label="Received">{{ $message->created_at }}</td>
<td data-label="Actions"><details><summary>Remove</summary><form method="post" action="/admin/inbox/{{ $message->id }}">@csrf @method('DELETE')<button class="secondary">Delete permanently</button></form></details></td></tr>
@empty<tr><td colspan="4">No messages found.</td></tr>@endforelse
</tbody></table>@include('pager',['items'=>$messages])</div></x-layout>
