<div style="font-family:Arial,sans-serif;color:#222;max-width:600px;margin:auto">
<h2>{{ $details['gym'] }}</h2><h3>Staff schedule request — {{ $details['status'] }}</h3>
<p>Trainer: {{ $details['name'] }}</p>
<p>Request: {{ $details['type'] }}</p>
<p>Dates: {{ $details['dates'] }}</p>
<p>Reason: {{ $details['reason'] }}</p>
@if($details['reviewer'])<p>Reviewed by: {{ $details['reviewer'] }}</p>@endif
@if($details['comment'])<p>Review comment: {{ $details['comment'] }}</p>@endif
<p>Reference: #{{ $details['id'] }}</p>
<p>Sign in to GymDeskHub to review the request.</p>
</div>