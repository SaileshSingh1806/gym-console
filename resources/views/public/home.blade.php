<x-guest-layout title="GymDeskHub | Gym management software for Indian gyms" meta-description="Manage memberships, payments, attendance and trainers in one connected workspace. Book a GymDeskHub demo.">
    <section class="mh-hero mh-hero-editorial">
        <div class="mh-wrap mh-hero-copy">
            <h1>Run your gym.<span>Build your business.</span></h1>
            <p class="mh-lead">One intelligent platform for memberships, payments,<br class="mh-desktop-break"> attendance and everyday gym operations.</p>
            <div class="mh-actions">
                <a class="mh-button" href="{{ route('contact') }}">Book a Demo ↗</a>
                <a class="mh-button mh-outline" href="{{ route('features') }}">Explore Platform</a>
            </div>
        </div>
        <div class="mh-hero-stage">
            <div class="mh-hero-motion" data-marketing-parallax>
                <div class="mh-hero-dashboard"><x-marketing-visual image="hero-dashboard" alt="GymDeskHub owner workspace preview" :eager="true"/></div>
            </div>
        </div>
    </section>
    <section class="mh-client-strip" aria-label="Fitness brands">
        <div class="mh-wrap">
            <p>Built for forward-thinking fitness businesses</p>
            {{-- Publish only brands whose customer relationship and logo permission are confirmed. --}}
            <div class="mh-client-logos">
                @foreach(['armour-gym'=>'Armour Gym','alpha-fitness-studio'=>'Alpha Fitness Studio','avengers-the-gym'=>'Avengers The Gym','origin-gym'=>'Origin Gym','pulse-fitness'=>'Pulse Fitness'] as $logo => $name)
                    <img src="{{ asset('images/brands/'.$logo.'.png') }}" alt="{{ $name }}" width="180" height="80" loading="lazy" decoding="async">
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
        <div class="mh-bento-grid">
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
        <div class="mh-bento-footer">
            <div><h3>One platform.<span>More possibilities.</span></h3><p>Discover everything GymDesk Hub has to offer.</p></div>
            <a class="mh-button" href="{{ route('features') }}">Explore All Features ↗</a>
        </div>
    </section>
    <section class="mh-wrap mh-cta-wrap"><div class="mh-cta"><div><h2>Ready to streamline your gym operations?</h2><p>See how GymDesk Hub can work for your business.</p></div><a class="mh-button" href="{{ route('contact') }}">Book a Demo ↗</a></div></section>
</x-guest-layout>
