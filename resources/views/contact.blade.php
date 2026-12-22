<x-layout title="Contact the studio" description="Reach the PrimePortStudio team about a project, a billing question, your account or content rights.">
<div class="block narrow"><h1>Contact the studio</h1>
<p>For billing questions, include your order number. For a technical issue, tell us your browser and what happened. Keep passwords, payment codes and private video links out of your message.</p>
<form class="panel stack" method="post">@csrf
<label>Your email<input name="email" value="{{ old('email',auth()->user()?->email) }}" required type="email"></label>
<label>Message<textarea required minlength="10" maxlength="2500" rows="7" name="message">{{ old('message') }}</textarea></label>
<small>Your message and email go to the studio team. <a href="/privacy">Read our privacy policy.</a></small><button>Send message →</button>
</form></div></x-layout>
