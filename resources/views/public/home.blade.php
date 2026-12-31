<x-guest-layout title="GymDeskHub | Gym management software for Indian gyms" meta-description="Manage memberships, payments, attendance and trainers in one connected workspace. Book a GymDeskHub demo.">
    <section class="hub-hero mh-hero-editorial">
        <h1>Run your gym.<span>Build your business.</span></h1>
        <p>Gym management software for Indian gyms.<br>Manage memberships, payments and attendance.</p>
        <div class="hub-links">
            <a href="{{ route('contact') }}">Book a Demo ↗</a>
            <a href="{{ route('features') }}">Explore features ›</a>
        </div>
        @include('public.partials.owner-preview')
    </section>
    <section class="mh-client-strip" aria-label="Fitness brands">
        <div class="mh-wrap">
            <p>Built for forward-thinking fitness businesses</p>
            {{-- Publish only brands whose customer relationship and logo permission are confirmed. --}}
            <div class="mh-client-logos" data-mh-swipe tabindex="0" role="region" aria-label="Fitness brand logos, swipe to browse">
                <div class="mh-client-logo mh-client-logo-dark">
                    <img src="{{ asset('images/brands/armour-gym-lossless.webp') }}" alt="Armour Gym" width="823" height="548" loading="lazy" decoding="async">
                </div>
                {{-- Pixel coordinates in the 2172 × 724 monochrome artwork. --}}
                @foreach([
                    'Alpha Fitness Studio' => '512 296 384 288',
                    'Avengers The Gym' => '914 300 384 288',
                    'Origin Gym' => '1316 332 384 208',
                    'Pulse Fitness' => '1741 307 384 288',
                ] as $name => $bounds)
                    <div class="mh-client-logo">
                        <svg class="brand-window" viewBox="{{ $bounds }}" role="img" aria-label="{{ $name }}" overflow="hidden">
                            <image href="{{ asset('images/brands/fitness-marks-v2.webp') }}" width="2172" height="724"/>
                        </svg>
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
                    ['Memberships', 'Every member. One place.', '#members'],
                    ['Payments', 'Take control of your revenue.', '#payments'],
                    ['Attendance', 'Smarter member check-ins.', '#attendance'],
                    ['Business insights', 'Know your numbers.', '#reports'],
                    ['Trainer workspace', 'Empower your team.', '#trainers'],
                    ['Multiple locations', 'Built to scale with you.', ''],
                ] as [$label, $heading, $fragment])
                    <article>
                        <div class="feature-label"><a href="{{ route('features') }}{{ $fragment }}">{{ $label }}</a></div>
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
                <img src="{{ asset('images/marketing/connected-devices.webp') }}"
                     srcset="{{ asset('images/marketing/connected-devices-768.webp') }} 768w, {{ asset('images/marketing/connected-devices.webp') }} 1536w"
                     sizes="(max-width: 768px) 100vw, 1536px" width="1536" height="1024"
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
    @include('public.partials.mobile-showcase')

    <section class="hub-why" aria-labelledby="why-title">
        <div class="why-inner">
            <div class="why-intro">
                <div>
                    <span>Why GymDesk Hub</span>
                    <h2 id="why-title">Built for fitness.<br><span>Designed for business.</span></h2>
                </div>
                <a href="{{ route('contact') }}">Book a demo ↗</a>
            </div>
            <div class="why-layout">
                <div class="why-picture" aria-hidden="true">
                    <div class="why-photo"></div>
                </div>
                <ol>
                    @foreach ([
                        ['A faster front desk.', 'Check a membership, renew a plan or record a payment while the member is with you.'],
                        ['A clear day for trainers.', 'Trainers can see their sessions and assigned members in one place.'],
                        ['Fewer missed renewals.', 'See whose plan expires soon and follow up before it ends.'],
                        ['One view across branches.', 'Compare attendance and collections across your locations.'],
                    ] as [$title, $copy])
                        <li>
                            <span aria-hidden="true">0{{ $loop->iteration }}</span>
                            <div><h3>{{ $title }}</h3><p>{{ $copy }}</p></div>
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>
    </section>
    <section class="hub-pricing" aria-labelledby="plans-title">
        <div class="hub-pricing-inner">
            <div>Pricing &amp; plans</div>
            <h2 id="plans-title">Invest in your business.<br><span>Not complexity.</span></h2>
            @include('public.partials.marketing-plans', ['compactPlans' => true])
            @if ($plans->isNotEmpty())
                <a class="hub-compare" href="{{ route('pricing') }}#compare-plans">Compare all features ↗</a>
                <p class="hub-terms">Paid plans are billed annually in INR. Applicable taxes are shown before payment. Hardware is not included in standard software subscriptions.</p>
            @else
                <a class="hub-compare" href="{{ route('contact') }}">Contact us ↗</a>
            @endif
        </div>
    </section>
    {{-- Publish testimonials only after receiving genuine customer quotes and consent. --}}
    <section class="hub-faq" aria-labelledby="faq-title">
        <div class="hub-faq-layout">
            <div>
                <strong>Frequently asked questions</strong>
                <h2 id="faq-title">Good questions.<br><span>Clear answers.</span></h2>
                <p>Need more information? Our team can help.</p>
                <a class="faq-contact" href="{{ route('contact') }}">Contact us ↗</a>
            </div>
            <div>
                @foreach([
                    ['What is GymDesk Hub?','GymDesk Hub is a gym management platform for memberships, payments, attendance, trainers and reporting.'],
                    ['How are subscriptions billed?','Paid plans are billed annually in Indian rupees. Applicable taxes and the total payable are shown before payment.'],
                    ['Can I connect biometric devices?','Compatible biometric devices can be connected. Contact our team to confirm compatibility with your specific device.'],
                    ['Is hardware included?','Standard software subscriptions provide digital software access, not physical hardware.'],
                    ['Can I manage multiple locations?','Compare branch and staff limits on the pricing page to choose a suitable plan.'],
                    ['Can I upgrade my plan?','Contact support to discuss changes to your subscription.'],
                ] as [$question, $answer])
                    <details name="homepage-faq" @if($loop->first) open @endif>
                        <summary>{{ $question }}</summary>
                        <p>{{ $answer }}</p>
                    </details>
                @endforeach
                <a class="faq-policy" href="{{ route('refund-policy') }}">Read our cancellation and refund policy ↗</a>
            </div>
        </div>
    </section>
    <section class="hub-invite" aria-labelledby="invite-title">
        <img src="{{ asset('images/marketing/gym-invite.webp') }}"
             srcset="{{ asset('images/marketing/gym-invite-1086.webp') }} 1086w, {{ asset('images/marketing/gym-invite.webp') }} 2172w"
             sizes="(max-width: 768px) 1086px, 100vw" width="2172" height="724"
             loading="lazy" decoding="async" alt="">
        <h2 id="invite-title">Run a better gym.<br>Build a stronger business.</h2>
        <p>See how GymDesk Hub can work for your fitness business.</p>
        <div>
            <a href="{{ route('contact') }}">Book a Demo ↗</a>
            <a href="{{ route('register') }}">Start Free</a>
        </div>
    </section>

</x-guest-layout>
