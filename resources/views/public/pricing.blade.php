<x-guest-layout 
    title="Gym Software Pricing Plans — Simple & Transparent | GymDeskHub"
    meta-description="Compare GymDeskHub annual software subscription prices, feature limits, taxes and payment policies."
    meta-keywords="gym software pricing, gym management software cost, affordable gym software india, gym erp subscription, gym software price"
>

<style>
.marketing-site main .hub-pricing h1 {
    color:#111;font:700 clamp(40px,5.5vw,84px)/1.05 Inter,system-ui,sans-serif;
    letter-spacing:-.055em;margin:0 auto .35em;text-wrap:balance;
}
.hub-pricing h1 span {color:#68686d}
.marketing-site main .hub-pricing .price-intro {margin:0 auto 2em;font:400 clamp(17px,1.55vw,22px)/1.45 Inter,system-ui,sans-serif}
.marketing-site main .price-guide {background:#fff;color:#171719;padding:clamp(40px,6vw,88px) 5%;font:400 17px/1.55 Inter,system-ui,sans-serif}
.price-guide > div {max-width:1120px;margin:auto}
.marketing-site main .price-guide h2 {font-size:clamp(30px,3.5vw,50px);letter-spacing:-.045em;margin:0 0 .65em;color:inherit}
.price-guide .price-table {overflow:auto;max-height:65vh;border:1px solid #dedee1;border-radius:18px;margin-bottom:4em}
.price-guide table {width:100%;min-width:620px;font-size:16px}
.price-guide thead {position:sticky;top:0;background:#f5f5f7}
.price-guide tr {border-color:#ddd}
.price-guide :is(th,td) {padding:16px}
.price-guide details {border-top:1px solid #ddd;padding:1.2em 0}
.price-guide summary {cursor:pointer;font-weight:600}
.marketing-site main .price-guide p {font:inherit;color:#505054;margin:.6em 0}
.marketing-site main .price-guide a {color:inherit;text-decoration:underline;text-underline-offset:4px}
.price-guide .price-notes {margin-top:2em;font-size:14px}
.price-guide .price-help {margin-top:3em;padding:3em 5%;text-align:center;border-radius:24px;background:#101010;color:white}
.marketing-site main .price-help a {background:white;color:#111;text-decoration:none;padding:.8em 1.5em;display:inline-block;border-radius:99px;font-weight:600}
.price-guide :focus-visible {outline:3px solid #2563eb;outline-offset:3px}
</style>
<section class="hub-pricing">
    <div class="hub-pricing-inner">
        <h1>Choose a plan <span>for your gym.</span></h1>
        <p class="price-intro">Compare annual prices, member limits and tools for your team.</p>
        @include('public.partials.marketing-plans')
        @if($plans->isNotEmpty())
            <a class="hub-compare" href="#compare-plans">Compare all features ↓</a>
        @endif
    </div>
</section>
<section class="price-guide">
<div>
    @if($plans->isNotEmpty())
    <h2 id="compare-plans" style="scroll-margin-top: 100px" class="mt-16 mb-6">Compare plans</h2>
    <p class="text-sm mb-4 md:hidden">Swipe to compare all plans.</p>
    <div class="price-table" tabindex="0" role="region" aria-label="Plan comparison">
        <table class="w-full min-w-[620px] text-sm text-left border-collapse">
            <thead class="sticky top-0 "><tr><th scope="col" class="p-4">Feature</th>@foreach($plans as $plan)<th scope="col" class="p-4 text-center">{{ $plan->name }}</th>@endforeach</tr></thead>
            <tbody class="divide-y divide-gray-200">
                @foreach(['member_limit'=>'Members','branch_limit'=>'Branches','staff_limit'=>'Staff accounts'] as $field=>$label)
                    <tr><th scope="row" class="p-4 font-medium">{{ $label }}</th>@foreach($plans as $plan)<td class="p-4 text-center">{{ $plan->$field === -1 ? 'Unlimited' : $plan->$field }}</td>@endforeach</tr>
                @endforeach
                @foreach($plans->flatMap(fn($plan) => $plan->features)->unique('id')->sortBy('name') as $feature)
                    <tr><th scope="row" class="p-4 font-medium">{{ $feature->name }}</th>@foreach($plans as $plan)@php($value = $plan->features->firstWhere('id', $feature->id)?->pivot?->value)<td class="p-4 text-center">@if(in_array((string)$value,['1','true'],true))<span aria-label="Included">✓</span>@elseif($value === null || in_array((string)$value,['0','false',''],true))<span aria-label="Not included">—</span>@else{{ $value }}@endif</td>@endforeach</tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
    <h2>Pricing questions</h2>
    <details>
        <summary>Which plan fits my gym?</summary>
        <p>Start with your member count. Check the number of branches and staff accounts you need, then compare the tools you use every day.</p>
    </details>
    <details>
        <summary>What does the annual price cover?</summary>
        <p>Paid plans are billed annually in Indian rupees for digital software access. Applicable taxes and the total are shown before payment. Physical hardware is separate.</p>
    </details>
    <details>
        <summary>Can I change my plan?</summary>
        <p><a href="{{ route('contact') }}">Contact us</a> to discuss a change to your subscription.</p>
    </details>
    <details>
        <summary>Can I get a refund?</summary>
        <p>See the <a href="{{ route('refund-policy') }}">cancellation and refund policy</a> for eligibility and timelines.</p>
    </details>
    <div class="price-notes">
        <p class="mt-3">Before subscribing, review our <a class="underline" href="{{ route('terms') }}">Terms &amp; Conditions</a>, <a class="underline" href="{{ route('refund-policy') }}">Cancellation &amp; Refund Policy</a>, <a class="underline" href="{{ route('shipping-policy') }}">Digital Delivery Policy</a> and <a class="underline" href="{{ route('privacy') }}">Privacy Policy</a>.</p>
    </div>
    <div class="price-help">
        <h2>See how it works.</h2>
        <a href="{{ route('contact') }}">Book a demo ↗</a>
    </div>
</div>
</section>
</x-guest-layout>
