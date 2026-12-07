<x-guest-layout title="GymDeskHub | Gym management software for Indian gyms" meta-description="Manage gym memberships, attendance, fee collections, personal training and renewals in one workspace. Explore GymDeskHub plans and request a demo.">
<section class="wp-hero wp-home-hero">
    <div class="wp-wrap wp-hero-layout">
        <div class="wp-hero-copy">
            <p class="wp-eyebrow">Gym management software</p>
            <h1>Run your gym.<br>Build your business.</h1>
        </div>
        <div class="wp-hero-intro">
            <p class="wp-lead">Manage memberships, payments, attendance and coaching from one connected workspace. Built for the people who run fitness businesses.</p>
            <div class="wp-actions">
                <a class="wp-button primary" href="{{ route('contact') }}">Book a demo <span aria-hidden="true">↗</span></a>
                <a class="wp-button secondary" href="{{ route('features') }}">Explore the platform</a>
            </div>
            <a class="wp-text-link" href="{{ route('register') }}">Start free →</a>
        </div>
        <div class="wp-showcase">
            <div class="wp-showcase-top"><span>GymDeskHub / Owner workspace</span><span>Product overview</span></div>
            <div class="wp-motion-window"><div data-marketing-parallax><x-marketing-visual image="hero-dashboard" alt="GymDeskHub owner dashboard preview" :eager="true"/></div></div>
            <div class="wp-showcase-caption"><span>Manage your gym in one place</span><a href="{{ route('features') }}">Explore the product →</a></div>
        </div>
    </div>
</section>
<section class="wp-integrations"><div class="wp-wrap"><p>Built around your daily gym operations</p><div><span>Memberships</span><span>UPI records</span><span>WhatsApp</span><span>QR check-in</span><span>Biometric devices</span></div></div></section>
<section class="wp-section"><div class="wp-wrap"><div class="wp-section-heading"><p class="wp-eyebrow">One platform, every department</p><h2>One platform for your daily operations.</h2><p>From your first member enquiry to the next annual renewal.</p></div>
<div class="wp-catalog">
@foreach([
['01','Member management','Member profiles, membership plans, renewals and outstanding fees.','members-list','members'],
['02','Attendance & access','QR check-in, attendance logs and compatible biometric devices.','phone-checkin','checkin'],
['03','Payments & invoices','Record fee collections, part payments and generate receipts.','phone-payment','payment'],
['04','CRM & WhatsApp','Organize enquiries, follow-ups and membership reminders.','phone-whatsapp','whatsapp'],
['05','Training & nutrition','Assign trainers, manage PT sessions, workouts and diet plans.','trainer-tablet','trainer'],
['06','Reports & operations','Review collections, expenses, inventory and gym activity.','dashboard-owner','dashboard']
] as [$number,$heading,$description,$image,$kind])
<article class="wp-product"><div class="wp-product-image"><x-marketing-visual :image="$image" :kind="$kind" :alt="$heading"/></div><div class="wp-product-copy"><span class="wp-number">{{ $number }}</span><h3>{{ $heading }}</h3><p>{{ $description }}</p><a href="{{ route('features') }}">Explore features <span aria-hidden="true">↗</span></a></div></article>
@endforeach
</div></div></section>
<section class="wp-section wp-dark"><div class="wp-wrap wp-split"><div><p class="wp-eyebrow">For gym owners</p><h2>Know what is happening, even when you are away.</h2><p>See daily attendance, collections and membership activity from your owner dashboard. Give staff access to the tools they need without sharing your account.</p><a class="wp-button primary" href="{{ route('features') }}">Discover GymDeskHub</a></div><x-marketing-visual image="dashboard-owner" alt="Owner dashboard overview"/></div></section>
<section class="wp-section"><div class="wp-wrap"><div class="wp-section-heading"><p class="wp-eyebrow">Plans & pricing</p><h2>Choose a plan that fits your business.</h2><p>Choose a plan based on your members, locations and staff.</p></div><div class="marketing-light wp-plans">@include('public.partials.marketing-plans')</div><a class="wp-text-link" href="{{ route('pricing') }}">Compare all plans →</a></div></section>
<section class="wp-section wp-tinted"><div class="wp-wrap wp-split"><div><p class="wp-eyebrow">See it for yourself</p><h2>See how GymDeskHub fits your gym.</h2><p>Tell us how you currently handle memberships, fees and attendance. We'll walk you through the relevant tools and discuss your setup.</p><ul class="wp-check-list"><li>Personalized product walkthrough</li><li>Discuss member data migration</li><li>Review compatible hardware and messaging options</li></ul></div><div class="wp-demo-box"><h3>Request a product demo</h3><p>Share your gym details and questions with our team.</p><a class="wp-button primary" href="{{ route('contact') }}">Request a demo →</a><a class="wp-text-link" href="{{ route('register') }}">Prefer to explore yourself? Start free.</a></div></div></section>
<section class="wp-section"><div class="wp-wrap wp-faq"><div><p class="wp-eyebrow">Common questions</p><h2>What gym owners ask.</h2><p>Get in touch if you need help choosing a plan.</p></div><div>@foreach([
['Can I import existing member records?','Contact us to discuss your current records and migration options.'],
['Can I connect a biometric device?','Device compatibility depends on the hardware. Confirm compatibility with our team before purchasing.'],
['Can members use their own phones?','Members can access their portal from a supported browser.'],
['Can I send WhatsApp reminders?','Messaging availability depends on your plan and provider configuration. Provider charges may apply.'],
['Can I manage multiple gyms?','Compare the branch limits included in each subscription plan.'],
['How do I cancel a subscription?','Read the refund and cancellation policy for the applicable conditions.']
] as [$q,$a])<details><summary>{{ $q }}</summary><p>{{ $a }}</p></details>@endforeach</div></div></section>
</x-guest-layout>
