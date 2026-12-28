<header class="mh-nav sticky top-0 z-50">
    <div class="mh-wrap mh-nav-row">
        <a href="{{ route('home') }}" class="mh-brand" aria-label="GymDesk Hub home">
            <img src="{{ asset('images/gymdeskhub-header-dark.svg') }}" alt="GymDeskHub" width="2116" height="260" fetchpriority="high">
        </a>
        <nav aria-label="Main navigation" class="mh-desktop-nav">
            @foreach(['features'=>'Features','pricing'=>'Pricing','about'=>'About','contact'=>'Contact'] as $route=>$label)
                <a href="{{ route($route) }}" @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <div class="mh-nav-actions"><a href="{{ route('login') }}">Log in</a><a class="mh-button" href="{{ route('register') }}">Start free</a></div>
        <div class="mh-compact-actions">
            <a class="mh-button mh-compact-cta" href="{{ route('register') }}">Start free</a>
            <details class="mh-mobile-nav">
                <summary aria-label="Navigation menu"><svg class="mh-menu-open" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="M4 8h16M4 16h16"/></svg><svg class="mh-menu-close" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></summary>
                <nav aria-label="Mobile navigation">
                    <span class="mh-menu-label">Explore GymDesk Hub</span>
                    @foreach(['features'=>'Features','pricing'=>'Pricing','about'=>'About','contact'=>'Contact','privacy'=>'Privacy policy'] as $route=>$label)
                        <a href="{{ route($route) }}" @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                    <div class="mh-menu-account"><a href="{{ route('login') }}">Log in</a><a href="{{ route('register') }}">Start free</a></div>
                    <a class="mh-button" href="{{ route('contact') }}">Book a Demo</a>
                </nav>
            </details>
        </div>
    </div>
</header>
