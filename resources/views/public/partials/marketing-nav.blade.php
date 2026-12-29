<header class="site-nav sticky top-0 z-50">
    <div class="site-wrap site-nav-row">
        <a href="{{ route('home') }}" class="site-brand" aria-label="GymDesk Hub home">
            <img src="{{ asset('images/gymdeskhub-official-light.svg') }}" alt="GymDeskHub" width="862" height="394" fetchpriority="high">
        </a>
        <nav aria-label="Main navigation" class="site-desktop-nav">
            @foreach(['features'=>'Features','pricing'=>'Pricing','about'=>'About'] as $route=>$label)
                <a href="{{ route($route) }}" @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
            <details class="site-resources"><summary>Resources <svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m5 8 5 5 5-5"/></svg></summary><div><a href="{{ route('features') }}">Product overview</a><a href="{{ route('contact') }}">Help &amp; contact</a><a href="{{ route('privacy') }}">Privacy policy</a></div></details>
            <a href="{{ route('contact') }}">Contact</a>
        </nav>
        <div class="site-nav-actions"><a href="{{ route('login') }}">Log in</a><a class="site-button" href="{{ route('contact') }}">Book a Demo <span aria-hidden="true">↗</span></a></div>
        <div class="site-compact-actions">
            <a class="site-compact-demo" href="{{ route('contact') }}">Book a Demo <span aria-hidden="true">↗</span></a>
            <details class="site-mobile-nav">
                <summary aria-label="Navigation menu"><svg class="site-menu-open" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="M4 8h16M4 16h16"/></svg><svg class="site-menu-close" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></summary>
                <nav aria-label="Mobile navigation">
                    <span class="site-menu-label">Explore GymDesk Hub</span>
                    @foreach(['features'=>'Features','pricing'=>'Pricing','about'=>'About','contact'=>'Contact','privacy'=>'Privacy policy'] as $route=>$label)
                        <a href="{{ route($route) }}" @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }} <span aria-hidden="true">↗</span></a>
                    @endforeach
                    <div class="site-menu-account"><a href="{{ route('login') }}">Log in</a><a href="{{ route('register') }}">Start free</a></div>
                    <a class="site-button" href="{{ route('contact') }}">Book a Demo <span aria-hidden="true">↗</span></a>
                </nav>
            </details>
        </div>
    </div>
</header>
