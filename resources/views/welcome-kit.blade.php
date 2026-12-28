<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Member Welcome Kit</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#101113;color:#fafafa;font:16px/1.5 system-ui}
main{margin:5vh auto;padding:24px;max-width:520px;overflow-wrap:anywhere}
header{font-weight:700;letter-spacing:.05em}h1{font-size:30px;line-height:1.2;margin:32px 0 8px}
p,small{color:#b3b6be}section{background:#1b1d21;padding:18px;border-radius:16px;margin:24px 0}
strong,small{display:block}strong{font-size:21px;margin:6px 0}
a,aside{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:18px 0;border-bottom:1px solid #393b40;color:inherit;text-decoration:none;font-weight:600}
a:after{content:'→';color:#83e3bc}a:hover{color:#83e3bc}aside{color:#b3b6be}
</style></head>
<body><main>
<header>{{ $tenant->name }}</header>
<h1>Welcome, {{ $member->first_name }}</h1>
<p>Your membership details and next steps</p>
<section>
<small>Member ID · {{ $member->member_code }}</small>
<strong>{{ $membership->plan->name }}</strong>
{{ $membership->start_date->format('d M Y') }} – {{ $membership->end_date->format('d M Y') }}
</section>
@if($agreement?->isCompleted())
<aside>Health declaration &amp; agreement · Completed</aside>
@elseif($agreement && !$agreement->isExpired() && in_array($agreement->status, ['PENDING','LINK_SENT']))
<a href="{{ $agreement->share_url }}">Complete health declaration &amp; agreement</a>
@elseif($agreement?->status === 'MEDICAL_REVIEW_REQUIRED')
<aside>Health declaration · Under review</aside>
@else
<aside>Contact reception about your agreement</aside>
@endif
@if($invoice)
<a href="{{ $invoice->public_invoice_url }}">View latest invoice</a>
@endif
<a href="{{ $app }}">Open member app</a>
@if($group)
<a href="{{ $group }}">Join WhatsApp group</a>
@endif
</main></body></html>