<x-guest-layout title="Gym management software features | GymDeskHub" meta-description="Manage members, attendance, payments, WhatsApp reminders, trainers, biometric access and reports with GymDeskHub.">
@include('public.partials.feature-intro-style')
<section class="product-intro">
    <h1>One gym.<br><span>One connected workspace.</span></h1>
    <p>Manage enquiries, memberships, payments and coaching in one place.</p>
    <div><a href="{{ route('contact') }}">Book a Demo ↗</a><a href="{{ route('pricing') }}">View pricing ›</a></div>
</section>
@php($sections = [
['payments','Payments','Keep collections organized.','Record fees and outstanding balances.',['Record cash and UPI payments','Review fee balances','Generate PDF receipts'],'A member pays part of an annual fee.','phone-payment','payment'],
['whatsapp','WhatsApp','Follow up before plans expire.','Prepare reminders and stay on top of renewals.',['Find expiring plans','Prepare personalized reminders','Review configured messaging options'],'A membership is due for renewal this week.','phone-whatsapp','whatsapp'],
['trainers','Trainers','Give trainers a dedicated workspace.','Organize coaching and personal training.',['Assign members to trainers','Manage workout and diet plans','Track PT sessions'],'A trainer prepares a routine for an assigned member.','trainer-tablet','trainer'],
['reports','Reports','Know how your gym is doing.','Review business activity from the owner workspace.',['Review collections','Track attendance','Monitor membership activity'],'An owner checks the day’s activity from a phone.','dashboard-owner','dashboard']
])
<nav class="gd-feature-nav product-links" aria-label="Feature navigation">
    <div>
        <a href="#members" class="active" aria-current="location">Membership &amp; CRM</a>
        <a href="#attendance">Attendance &amp; access</a>
        @foreach ($sections as $feature)
            <a href="#{{ $feature[0] }}">{{ $feature[1] }}</a>
        @endforeach
    </div>
</nav>
<section id="members" class="product-crm" aria-labelledby="crm-heading">
    <div class="crm-panel">
        <div>
            <span>01 / Membership &amp; CRM</span>
            <h2 id="crm-heading">From enquiry<br>to renewal.</h2>
            <p>See where leads come from, schedule follow-ups and keep each member’s history together.</p>
            <details>
                <summary>Explore memberships</summary>
                <p>Register individuals, couples or groups. Keep a separate profile for each member and track renewals and health declarations.</p>
            </details>
        </div>
        <div class="crm-sample" role="group" aria-label="Illustrative enquiry with sample data">
            <div class="crm-line"><strong>Enquiries</strong><span aria-hidden="true">+ Add enquiry</span></div>
            <div class="crm-line"><b aria-hidden="true">PM</b><div><strong>Priya Mehta</strong><br>Instagram</div><span>Converted</span></div>
            <ol>
                <li>Enquiry received <span>02 Dec</span></li>
                <li>Follow-up <span>05 Dec</span></li>
                <li>Annual membership started <span>12 Dec</span></li>
            </ol>
            <div class="crm-total">Time to join <b>10 days</b></div>
        </div>
    </div>
</section>
<section id="attendance" class="product-access" aria-labelledby="access-title">
    <div id="biometric" class="access-layout">
        <div class="access-reader">
            <img src="{{ asset('images/marketing/attendance-reader.webp') }}" width="1672" height="941"
                 loading="lazy" decoding="async" alt="Illustration of a biometric terminal confirming a check-in">
        </div>
        <div class="access-copy">
            <span>02 / Attendance &amp; access</span>
            <h2 id="access-title">See who’s in.<br><span>As they arrive.</span></h2>
            <p>Connect a compatible biometric device and review daily check-ins from your front desk.</p>
            <dl aria-label="Sample check-in">
                <div><dt>Latest check-in</dt><dd>08:42 AM</dd></div>
                <div><dt>Membership</dt><dd>Active</dd></div>
            </dl>
            <a href="{{ route('contact') }}">Check device compatibility ↗</a>
        </div>
    </div>
</section>
<section class="marketing-section"><div class="mx-auto">@foreach($sections as [$id,$label,$heading,$description,$benefits,$scenario,$image,$kind])<article class="gd-feature-row" id="{{ $id }}"><div class="gd-feature-copy" data-reveal><p class="gd-kicker">{{ $label }}</p><h2 class="mb-4">{{ $heading }}</h2><p class="text-slate-400">{{ $description }}</p><ul>@foreach($benefits as $benefit)<li>{{ $benefit }}</li>@endforeach</ul><p class="scenario">{{ $scenario }}</p></div><div data-parallax data-speed=".08"><x-marketing-visual :image="$image" :kind="$kind" :alt="$heading"/></div></article>@endforeach</div></section>
<section class="marketing-section gd-band">@if(file_exists(public_path('assets/img/gym-cta.webp')))<img src="{{ asset('assets/img/gym-cta.webp') }}" width="2400" height="1000" alt="" loading="lazy" data-parallax data-speed=".15">@endif<div class="mx-auto"><h2>Bring your gym into one workspace.</h2><div class="gd-cta-links"><a class="bg-amber-500 text-slate-950" href="{{ route('register') }}">Start free</a><a class="gd-secondary" href="{{ route('contact') }}">Talk to us</a></div></div></section>
</x-guest-layout>