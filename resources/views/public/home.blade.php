<x-guest-layout title="GymDeskHub | Gym management software for Indian gyms" meta-description="Manage memberships, payments, attendance and trainers in one connected workspace. Book a GymDeskHub demo.">
    <section class="hub-hero mh-hero-editorial">
        <h1>Run your gym.<span>Build your business.</span></h1>
        <p>One intelligent platform for memberships, payments,<br> attendance and everyday gym operations.</p>
        <div class="hub-links">
            <a href="{{ route('contact') }}">Book a Demo ↗</a>
            <a href="{{ route('features') }}">Explore Platform ›</a>
        </div>
        @include('public.partials.owner-preview')
    </section>
    <section class="mh-client-strip" aria-label="Fitness brands">
        <div class="mh-wrap">
            <p>Built for forward-thinking fitness businesses</p>
            {{-- Publish only brands whose customer relationship and logo permission are confirmed. --}}
            <div class="mh-client-logos" data-mh-swipe tabindex="0" role="region" aria-label="Fitness brand logos, swipe to browse">
                @foreach(['armour-gym'=>'Armour Gym','alpha-fitness-studio'=>'Alpha Fitness Studio','avengers-the-gym'=>'Avengers The Gym','origin-gym'=>'Origin Gym','pulse-fitness'=>'Pulse Fitness'] as $logo => $name)
                    <div class="mh-client-logo {{ $logo === 'armour-gym' ? 'mh-client-logo-dark' : '' }}">
                        <img src="{{ asset('images/brands/'.$logo.'.png') }}" alt="{{ $name }}" width="180" height="80" loading="lazy" decoding="async">
                    </div>
                @endforeach
            </div>
        </div>
    </section>
    <section class="feature-gallery" aria-labelledby="features-heading">
        <div class="feature-inner">
            <div>Built for your business</div>
            <h2 id="features-heading">Powerful features.<br><span>Effortless operations.</span></h2>
            <div class="feature-tiles" tabindex="0" role="region" aria-label="GymDesk Hub features">
                @foreach ([
                    ['Memberships', 'Every member. One place.'],
                    ['Payments', 'Take control of your revenue.'],
                    ['Attendance', 'Smarter member check-ins.'],
                    ['Business insights', 'Know your numbers.'],
                    ['Trainer workspace', 'Empower your team.'],
                    ['Multiple locations', 'Built to scale with you.'],
                ] as [$label, $heading])
                    <article>
                        <div class="feature-label">{{ $label }}</div>
                        <h3>{{ $heading }}</h3>
                        @if ($label === 'Business insights')
                            <div class="feature-chart" aria-hidden="true">
                                <strong>₹4,82,000</strong>
                                <svg viewBox="0 0 560 175" fill="none">
                                    <path stroke="#444" stroke-dasharray="3 5" d="M10 10v165M90 10v165M170 10v165M250 10v165M330 10v165M410 10v165M490 10v165"/>
                                    <path fill="#ffffff17" d="M0 156L44 136 67 134 104 121 136 129 207 96 250 101 309 72 344 74 387 52 422 62 474 35 497 33 560 2V175H0Z"/>
                                    <path class="feature-trend" pathLength="1" stroke="white" stroke-width="3" stroke-linejoin="round" d="M0 156L44 136 67 134 104 121 136 129 207 96 250 101 309 72 344 74 387 52 422 62 474 35 497 33 560 2"/>
                                </svg>
                            </div>
                        @else
                            <div class="feature-art" aria-hidden="true"></div>
                        @endif
                    </article>
                @endforeach
            </div>
            <div class="feature-end">
                <h3>One platform. More possibilities.</h3>
                <a href="{{ route('features') }}">Explore all features ↗</a>
            </div>
        </div>
    </section>
    <section class="hub-connect" aria-labelledby="hub-connect-title">
        <div class="connect-inner">
            <div>Connected by design</div>
            <h2 id="hub-connect-title">Everything works.<br><span>Better together.</span></h2>
            <p>Bring access, attendance and payments together in one workspace.</p>
            <div class="connect-devices">
                <img src="{{ asset('images/marketing/connected-devices.webp') }}" width="1536" height="1024"
                     alt="Biometric reader, GymDesk Hub dashboard and mobile payment confirmation with sample data"
                     loading="lazy" decoding="async">
            </div>
            <div class="connect-benefits">
                <article><h3>Connected access.</h3><p>Link compatible biometric devices to your gym.</p></article>
                <article><h3>Less manual work.</h3><p>Keep check-ins and member records in sync.</p></article>
                <article><h3>Simplified payments.</h3><p>Track payments and dues in one place.</p></article>
            </div>
            <a href="{{ route('features') }}">Explore integrations ↗</a>
        </div>
    </section>
    <section class="mh-wrap mh-finish mh-why">
        <p class="mh-kicker">Why GymDesk Hub</p><h2>Built for fitness.<span>Designed for business.</span></h2>
        <p class="mh-finish-lead">Your focus belongs on your members, your team and your growth. We build the technology that helps you stay focused on what matters.</p>
        <div class="mh-why-grid">
            <div class="mh-why-photo"><img data-marketing-parallax src="{{ file_exists(public_path('assets/img/marketing-gym.webp')) ? asset('assets/img/marketing-gym.webp') : 'https://images.unsplash.com/photo-1534438327276-14e5300c3a48?auto=format&fit=crop&w=1200&q=80' }}" alt="Gym interior with strength training equipment" loading="lazy" decoding="async"><div><h3>Your ambition.<br>Our technology.</h3><p>Built around the way fitness businesses operate.</p></div></div>
            <div>@foreach([['Fitness comes first.','A dedicated platform built around the everyday needs of gym owners, trainers and fitness businesses.'],['Simple by design.','Spend less time navigating complicated software and more time running your business.'],['Connected operations.','Bring memberships, payments, attendance and reporting into one organized workspace.'],['Ready for what’s next.','Manage your business today with a platform designed to support your evolving operational needs.']] as $i=>[$heading,$description])
                <article class="mh-why-reason"><span>0{{ $i+1 }} /</span><div><h3>{{ $heading }}</h3><p>{{ $description }}</p></div></article>
            @endforeach</div>
        </div>
        <div class="mh-finish-end"><h3>More than software.<span>A better way to operate.</span></h3><a class="mh-button" href="{{ route('about') }}">Get to Know Us ↗</a></div>
    </section>
    <section class="mh-finish mh-home-pricing"><div class="mh-wrap">
        <p class="mh-kicker">Pricing &amp; plans</p><h2>Invest in your business.<span>Not complexity.</span></h2>
        <p class="mh-finish-lead">Choose the right annual software plan for your gym. Compare features, limits and pricing before you register.</p>
        @include('public.partials.marketing-plans')
        <div class="mh-finish-end"><p>Paid plans are billed annually in INR. Applicable taxes are shown before payment. Hardware is not included in standard software subscriptions.</p><a class="mh-button" href="{{ route('pricing') }}">Compare All Plans ↗</a></div>
    </div></section>
    {{-- Publish testimonials only after receiving genuine customer quotes and consent. --}}
    <section class="mh-finish mh-home-faq"><div class="mh-wrap mh-faq-grid">
        <div><p class="mh-kicker">Frequently asked questions</p><h2>Good questions.<span>Clear answers.</span></h2><p class="mh-finish-lead">Need more information? Our team can help.</p><a class="mh-button" href="{{ route('contact') }}">Contact Us ↗</a></div>
        <div>@foreach([['What is GymDesk Hub?','GymDesk Hub is a gym management platform for memberships, payments, attendance, trainers and reporting.'],['How are subscriptions billed?','Paid plans are billed annually in Indian rupees. Applicable taxes and the total payable are shown before payment.'],['Can I connect biometric devices?','Compatible biometric devices can be connected. Contact our team to confirm compatibility with your specific device.'],['Is hardware included?','Standard software subscriptions provide digital software access, not physical hardware.'],['Can I manage multiple locations?','Compare branch and staff limits on the pricing page to choose a suitable plan.'],['Can I upgrade my plan?','Contact support to discuss changes to your subscription.']] as [$question,$answer])
        <details><summary>{{ $question }}</summary><p>{{ $answer }}</p></details>@endforeach
        <a class="mh-faq-policy" href="{{ route('refund-policy') }}">Read our cancellation and refund policy ↗</a></div>
    </div></section>
    <section class="mh-final-cta"><div class="mh-wrap">
        <p class="mh-kicker">Your next chapter</p><h2>Run a better gym.<span>Build a stronger business.</span></h2><p>See how GymDesk Hub can work for your fitness business.</p>
        <div class="mh-final-actions"><a class="mh-button" href="{{ route('contact') }}">Book a Demo ↗</a><a class="mh-button mh-outline" href="{{ route('register') }}">Start Free</a></div>
    </div></section>

</x-guest-layout>
