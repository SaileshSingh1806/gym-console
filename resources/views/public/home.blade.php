<x-guest-layout title="GymDeskHub | Gym management software for Indian gyms" meta-description="Manage memberships, payments, attendance and trainers in one connected workspace. Book a GymDeskHub demo.">
    <section class="mh-hero mh-hero-editorial">
        <div class="mh-wrap mh-hero-layout">
            <div class="mh-hero-copy">
                <h1>Run your gym.<span>Build your <em>business.</em></span></h1>
                <p class="mh-lead">One intelligent platform for memberships, payments,<br class="mh-desktop-break"> attendance and everyday gym operations.</p>
                <div class="mh-actions">
                    <a class="mh-button" href="{{ route('register') }}">Start free</a>
                    <a class="mh-button mh-outline" href="{{ route('contact') }}">Book a Demo</a>
                </div>
                <ul class="mh-hero-points">
                    <li>Free plan available</li>
                    <li>PDF invoices</li>
                    <li>QR check-in</li>
                </ul>
            </div>
            <div class="mh-hero-stage">
                @if(file_exists(public_path('assets/img/hero-dashboard.webp')))
                    <div class="mh-shot"><img src="{{ asset('assets/img/hero-dashboard.webp') }}" width="1800" height="1130" alt="GymDeskHub owner dashboard" fetchpriority="high"></div>
                @else
                    <div class="mh-shot" role="img" aria-label="Illustrative GymDeskHub dashboard with sample data">
                        <div class="mh-shot-bar"><strong>GymDesk<b>Hub</b></strong><span>Sample data</span></div>
                        <div class="mh-shot-body">
                            <div class="mh-shot-side"><span class="is-on">Dashboard</span><span>Members</span><span>Attendance</span><span>Payments</span><span>Trainers</span><span>Reports</span></div>
                            <div class="mh-shot-main">
                                <div class="mh-shot-kpis">
                                    <div><small>Collected today</small><strong>₹18,400</strong></div>
                                    <div><small>Active members</small><strong>238</strong></div>
                                    <div><small>Check-ins today</small><strong>126</strong></div>
                                </div>
                                <div class="mh-shot-panel"><small>Collections, last 7 days</small>
                                    <div class="mh-shot-bars">@foreach([46,62,54,71,58,80,96] as $bar)<i style="height:{{ $bar }}%"></i>@endforeach</div>
                                </div>
                                <div class="mh-shot-panel"><small>Renewals due</small>
                                    <p><span>Rohan Patel</span><em>In 2 days</em></p>
                                    <p><span>Neha Sharma</span><em>In 3 days</em></p>
                                    <p><span>Amit Rathod</span><em>Today</em></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="mh-shot-toast" aria-hidden="true"><strong>WhatsApp reminder sent</strong><span>Membership renewal · Rohan Patel</span></div>
                @endif
            </div>
        </div>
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
    <section class="mh-platform">
        <div class="mh-wrap">
            <p class="mh-kicker">The platform</p>
            <h2>Less administration.<span>More room to grow.</span></h2>
            <p class="mh-platform-lead">A connected workspace for every part of your fitness business. From the first member check-in to your next business milestone.</p>
            <div class="mh-platform-showcase">
                <div class="mh-platform-copy">
                    <h3>Everything in your control.</h3>
                    <p>Manage your entire gym from a single workspace, designed around the way your business operates.</p>
                    <a href="{{ route('features') }}">Discover the platform ↗</a>
                </div>
                <div class="mh-platform-window">
                    <div class="mh-platform-motion" data-marketing-parallax>
                        <div class="mh-platform-screen"><x-marketing-visual image="hero-dashboard" alt="GymDeskHub business overview"/></div>
                    </div>
                </div>
            </div>
            <div class="mh-platform-details">
                @foreach([['01','Manage.','Memberships, renewals and daily operations.'],['02','Automate.','Attendance, billing and repetitive tasks.'],['03','Grow.','Business insights that support better decisions.']] as [$number,$heading,$description])
                    <article><span>{{ $number }} /</span><h3>{{ $heading }}</h3><p>{{ $description }}</p></article>
                @endforeach
            </div>
        </div>
    </section>
    <section class="mh-wrap mh-bento">
        <p class="mh-kicker">Built for your business</p>
        <h2>Powerful features.<span>Effortless operations.</span></h2>
        <p class="mh-bento-lead">Everything you need to manage your gym, deliver a better member experience and build a stronger fitness business.</p>
        <div class="mh-bento-grid" data-mh-swipe tabindex="0" role="region" aria-label="Platform features, swipe to browse">
            @foreach([
                ['01','Memberships','Every member. One place.','Manage memberships, renewals and member records without the paperwork.','members','members','wide',false],
                ['02','Payments','Take control of your revenue.','Track payments, invoices and outstanding balances.','phone-payment','payment','narrow',true],
                ['03','Attendance','Smarter member check-ins.','Track attendance with connected biometric access systems.','biometric-entry','biometric','narrow',false],
                ['04','Business insights','Know your numbers. Make better decisions.','Understand revenue, attendance and membership performance at a glance.','hero-dashboard','dashboard','wide',true],
                ['05','Trainer workspace','Empower your team.','Give trainers a dedicated workspace for assigned members and coaching.','trainer-tablet','trainer','half',false],
                ['06','Multiple locations','Built to scale with you.','Keep your fitness business organized as your operations expand.','locations','locations','half',false],
            ] as [$number,$label,$heading,$description,$image,$kind,$size,$dark])
                <article class="mh-bento-tile mh-bento-{{ $size }} {{ $dark ? 'mh-bento-dark' : '' }}">
                    <div class="mh-bento-copy">
                        <p class="mh-bento-label">{{ $number }} / {{ $label }}</p>
                        <h3>{{ $heading }}</h3><p>{{ $description }}</p>
                    </div>
                    <div class="mh-bento-window">
                        <div class="mh-bento-motion" data-marketing-parallax>
                            @if($kind === 'locations' && !file_exists(public_path('assets/img/locations.webp')))
                                <div class="mh-bento-locations"><strong>Your locations</strong><p>Illustrative product preview</p><div>Main branch <span>Active</span></div><div>Second branch <span>Active</span></div></div>
                            @else
                                <x-marketing-visual :image="$image" :kind="$kind" :alt="$label.' product preview'"/>
                            @endif
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
        <p class="mh-swipe-hint">Swipe to explore all six features ↔</p>
        <div class="mh-bento-footer">
            <div><h3>One platform.<span>More possibilities.</span></h3><p>Discover everything GymDesk Hub has to offer.</p></div>
            <a class="mh-button" href="{{ route('features') }}">Explore All Features ↗</a>
        </div>
    </section>
    <section class="mh-integrations">
        <div class="mh-wrap">
            <p class="mh-kicker">Connected by design</p>
            <h2>Everything works.<span>Better together.</span></h2>
            <p class="mh-integrations-lead">Connect your gym’s essential systems to one intelligent workspace. From biometric access to payments, keep your operations in sync.</p>
            <div class="mh-integration-network">
                <svg viewBox="0 0 680 340" role="img" aria-label="Conceptual diagram connecting biometric access, payment systems, member check-ins and business reports to GymDesk Hub">
                    <defs><linearGradient id="mh-integration-line"><stop stop-color="#444"/><stop offset=".5" stop-color="#ccc"/><stop offset="1" stop-color="#444"/></linearGradient></defs>
                    <g fill="none" stroke="url(#mh-integration-line)" stroke-width="1.5"><path d="M190 75H225Q245 75 245 100V145H275"/><path d="M190 265H225Q245 265 245 240V195H275"/><path d="M490 75H455Q435 75 435 100V145H405"/><path d="M490 265H455Q435 265 435 240V195H405"/></g>
                    <g fill="#181818" stroke="#444"><rect x="10" y="22" width="180" height="106" rx="10"/><rect x="490" y="22" width="180" height="106" rx="10"/><rect x="10" y="212" width="180" height="106" rx="10"/><rect x="490" y="212" width="180" height="106" rx="10"/></g>
                    <g stroke="#ddd" fill="none" stroke-width="2" stroke-linecap="round"><rect x="86" y="39" width="28" height="36" rx="4"/><rect x="91" y="44" width="18" height="14" rx="2"/><circle cx="100" cy="67" r="3"/><rect x="566" y="43" width="30" height="23" rx="4"/><path d="M566 51H596M572 60H580"/><circle cx="100" cy="246" r="14"/><path d="M93 246L98 251L107 241"/><rect x="565" y="232" width="30" height="26" rx="4"/><path d="M572 250V243M580 250V237M588 250V240"/></g>
                    <g fill="#eee" font-size="13" font-weight="600" text-anchor="middle"><text x="100" y="94">Biometric Access</text><text x="580" y="94">Payment Systems</text><text x="100" y="284">Member Check-ins</text><text x="580" y="284">Business Reports</text></g>
                    <g fill="#aaa" font-size="10" text-anchor="middle"><text x="100" y="111">Connected devices</text><text x="580" y="111">Digital collections</text><text x="100" y="301">Attendance records</text><text x="580" y="301">Operational insights</text></g>
                    <rect x="267" y="112" width="146" height="116" rx="18" fill="#ffffff08" stroke="#555"/><rect x="275" y="120" width="130" height="100" rx="12" fill="#eee"/>
                    <g stroke="#111" stroke-width="5" stroke-linecap="round"><path d="M321 155H359M325 145V165M355 145V165M318 150V160M362 150V160"/></g>
                    <text x="340" y="191" fill="#111" text-anchor="middle" font-weight="800" font-size="15" letter-spacing="-.6">GymDesk Hub</text>
                    <g class="mh-integration-pulses" fill="#fff">
                        <circle r="3"><animateMotion dur="3s" repeatCount="indefinite" path="M190 75H225Q245 75 245 100V145H275"/></circle>
                        <circle r="3"><animateMotion dur="3.5s" repeatCount="indefinite" path="M405 145H435V100Q435 75 455 75H490"/></circle>
                        <circle r="3"><animateMotion dur="4s" repeatCount="indefinite" path="M190 265H225Q245 265 245 240V195H275"/></circle>
                        <circle r="3"><animateMotion dur="3s" repeatCount="indefinite" path="M405 195H435V240Q435 265 455 265H490"/></circle>
                    </g>
                </svg>
            </div>
            <div class="mh-integration-details">
                <article><h3>Connected access.</h3><p>Connect compatible biometric devices with your gym management workspace.</p></article>
                <article><h3>Simplified payments.</h3><p>Keep collections and membership payment records organized.</p></article>
                <article><h3>Less manual work.</h3><p>Bring attendance, member records and business insights together.</p></article>
            </div>
            <a class="mh-button mh-integration-cta" href="{{ route('features') }}">Explore Integrations ↗</a>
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
