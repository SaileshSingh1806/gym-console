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
    @include('public.partials.platform-tour')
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
    <section class="mh-analytics">
        <div class="mh-wrap">
            <p class="mh-kicker">Business intelligence</p>
            <h2>Clarity in numbers.<span>Confidence in decisions.</span></h2>
            <p class="mh-analytics-lead">Understand how your fitness business is performing with meaningful insights into revenue, memberships and attendance. Make every decision count.</p>
            <div class="mh-analytics-stage">
                <div class="mh-analytics-dashboard" data-marketing-parallax>
                    <div class="mh-analytics-bar">● ● ● <span>GymDesk Hub / Analytics</span></div>
                    <div class="mh-analytics-body">
                        <aside><strong>GymDesk Hub</strong>@foreach(['Overview','Members','Attendance','Payments','Analytics','Reports'] as $item)<span class="{{ $item === 'Analytics' ? 'mh-analytics-selected' : '' }}">{{ $item }}</span>@endforeach</aside>
                        <div class="mh-analytics-main">
                            <div class="mh-analytics-heading"><strong>Business performance</strong><span>Last 6 months</span></div>
                            <p class="mh-analytics-note">Illustrative product preview · Sample data</p>
                            <div class="mh-analytics-metrics">
                                @foreach([['Total revenue','₹4.82L','Collections'],['Active members','428','Memberships'],['Attendance','8,240','Check-ins']] as [$label,$value,$detail])
                                    <div><small>{{ $label }}</small><strong>{{ $value }}</strong><small>{{ $detail }}</small></div>
                                @endforeach
                            </div>
                            <div class="mh-analytics-chart">
                                <div class="mh-analytics-heading"><strong>Revenue performance</strong><span>Monthly</span></div>
                                <svg viewBox="0 0 400 170" role="img" aria-label="Illustrative monthly revenue trend">
                                    <defs><linearGradient id="mh-analytics-fill" x1="0" y1="0" x2="0" y2="1"><stop stop-color="#fff" stop-opacity=".17"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></linearGradient></defs>
                                    <path d="M30 20H400M30 55H400M30 90H400M30 125H400" stroke="#383838" stroke-dasharray="3 4"/>
                                    <g fill="#aaa" font-size="9"><text x="0" y="23">120k</text><text x="0" y="58">90k</text><text x="0" y="93">60k</text><text x="0" y="128">30k</text></g>
                                    <path d="M30 120C55 120 65 85 90 95S130 110 155 70S200 90 220 50S265 65 290 38S335 55 360 20L395 10V140H30Z" fill="url(#mh-analytics-fill)"/>
                                    <path class="mh-analytics-trend" pathLength="1" d="M30 120C55 120 65 85 90 95S130 110 155 70S200 90 220 50S265 65 290 38S335 55 360 20L395 10" fill="none" stroke="#fff" stroke-width="2.5"/>
                                    <g fill="#aaa" font-size="10" text-anchor="middle"><text x="40" y="160">Jan</text><text x="110" y="160">Feb</text><text x="180" y="160">Mar</text><text x="250" y="160">Apr</text><text x="320" y="160">May</text><text x="385" y="160">Jun</text></g>
                                </svg>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="mh-analytics-details">
                @foreach([['01 / Financial insights','Know your revenue.','Understand collections, outstanding payments and financial performance.'],['02 / Membership insights','Understand your members.','Stay informed about membership activity, renewals and attendance patterns.'],['03 / Business reports','Make informed decisions.','Turn everyday operational data into meaningful business insights.']] as [$label,$heading,$description])
                    <article><span>{{ $label }}</span><h3>{{ $heading }}</h3><p>{{ $description }}</p></article>
                @endforeach
            </div>
            <a class="mh-button mh-analytics-cta" href="{{ route('features') }}">Explore Reporting ↗</a>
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
    <section class="mh-wrap mh-finish mh-customer-stories">
        <p class="mh-kicker">Fitness businesses</p><h2>Different gyms.<span>One shared ambition.</span></h2>
        <p class="mh-finish-lead">From independent gyms to fitness studios and growing multi-location businesses, discover how GymDesk Hub can fit your operations.</p>
        <div class="mh-customer-grid">@foreach([['Independent gyms','Keep daily operations organized.'],['Fitness studios','Give your team a connected workspace.'],['Growing gym businesses','Plan for evolving operational needs.']] as [$heading,$description])<article><h3>{{ $heading }}</h3><p>{{ $description }}</p></article>@endforeach</div>
        <a class="mh-button" href="{{ route('contact') }}">Talk to Our Team ↗</a>
    </section>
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
