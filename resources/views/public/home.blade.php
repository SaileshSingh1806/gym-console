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
    <section class="mh-wrap mh-features">
        <div class="mh-feature-heading"><div><p class="mh-kicker">Key features</p><h2>Everything you need to run your gym.</h2></div><a href="{{ route('features') }}">View All Features →</a></div>
        <div class="mh-feature-grid">
            @foreach([
                ['users','Memberships','Manage member records, plans and renewals in one place.'],
                ['card','Billing & Payments','Track collections, invoices and outstanding payments.'],
                ['scan','Attendance','Monitor check-ins and member activity.'],
                ['gym','Trainer Workspace','Give trainers a dedicated space to manage assigned members.'],
                ['chart','Business Insights','Understand performance with clear reports and analytics.'],
                ['building','Multiple Locations','Keep your fitness business organized as it grows.'],
            ] as [$icon,$heading,$description])
                <article class="mh-feature"><x-marketing-icon :name="$icon"/><div><h3>{{ $heading }}</h3><p>{{ $description }}</p></div></article>
            @endforeach
        </div>
    </section>
    <section class="mh-wrap mh-cta-wrap"><div class="mh-cta"><div><h2>Ready to streamline your gym operations?</h2><p>See how GymDesk Hub can work for your business.</p></div><a class="mh-button" href="{{ route('contact') }}">Book a Demo ↗</a></div></section>
</x-guest-layout>
