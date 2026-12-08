<header class="mh-nav sticky top-0 z-50">
    <div class="mh-wrap mh-nav-row">
        <a href="{{ route('home') }}" class="mh-brand" aria-label="GymDesk Hub home">
            <img src="{{ asset('images/gymdeskhub-official-dark.svg') }}?v=5" alt="GymDeskHub" width="862" height="394" fetchpriority="high">
        </a>
        <nav aria-label="Main navigation" class="mh-desktop-nav">
            @foreach(['features'=>'Features','pricing'=>'Pricing','about'=>'About'] as $route=>$label)
                <a href="{{ route($route) }}" @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
            <details class="mh-resources"><summary>Resources <svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m5 8 5 5 5-5"/></svg></summary><div><a href="{{ route('features') }}">Product overview</a><a href="{{ route('contact') }}">Help &amp; contact</a><a href="{{ route('privacy') }}">Privacy policy</a></div></details>
        </nav>
        <div class="mh-nav-actions"><a href="{{ route('contact') }}">Contact</a><a href="{{ route('login') }}">Log in</a><a class="mh-button" href="{{ route('contact') }}">Book a Demo <span aria-hidden="true">↗</span></a></div>
        <div class="mh-compact-actions">
            <a class="mh-compact-demo" href="{{ route('contact') }}">Book a Demo <span aria-hidden="true">↗</span></a>
            <details class="mh-mobile-nav">
                <summary aria-label="Navigation menu"><svg class="mh-menu-open" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="M4 8h16M4 16h16"/></svg><svg class="mh-menu-close" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></summary>
                <nav aria-label="Mobile navigation">
                    <span class="mh-menu-label">Explore GymDesk Hub</span>
                    @foreach(['features'=>'Features','pricing'=>'Pricing','about'=>'About','contact'=>'Contact','privacy'=>'Privacy policy'] as $route=>$label)
                        <a href="{{ route($route) }}" @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }} <span aria-hidden="true">↗</span></a>
                    @endforeach
                    <div class="mh-menu-account"><a href="{{ route('login') }}">Log in</a><a href="{{ route('register') }}">Start free</a></div>
                    <a class="mh-button" href="{{ route('contact') }}">Book a Demo <span aria-hidden="true">↗</span></a>
                </nav>
            </details>
        </div>
    </div>
</header>
