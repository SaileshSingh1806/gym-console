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
    <section class="mh-audience" aria-label="Who we serve">
        <div class="mh-wrap mh-audience-grid">
            <strong>Built for fitness businesses</strong>
            <span><x-marketing-icon name="gym"/> Independent Gyms</span>
            <span><x-marketing-icon name="layers"/> Fitness Studios</span>
            <span><x-marketing-icon name="building"/> Gym Chains</span>
        </div>
    </section>
    <section class="mh-wrap mh-benefits">
        <div class="mh-photo"><img data-marketing-parallax src="{{ file_exists(public_path('assets/img/marketing-gym.webp')) ? asset('assets/img/marketing-gym.webp') : 'https://images.unsplash.com/photo-1534438327276-14e5300c3a48?auto=format&fit=crop&w=1200&q=80' }}" alt="Gym interior with strength training equipment" width="1200" height="600" loading="lazy" decoding="async"></div>
        <div>
            <p class="mh-kicker">Why GymDesk Hub</p>
            <h2>Focus on your members.<br>We’ll simplify the management.</h2>
            <p>Replace scattered records and repetitive work with a connected gym management platform.</p>
            <ul class="mh-benefit-list">
                <li>Keep member information organized</li>
                <li>Give your team a shared workspace</li>
                <li>Stay informed with clear reports and insights</li>
            </ul>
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
