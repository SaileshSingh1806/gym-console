<header class="mh-nav sticky top-0 z-50">
    <div class="mh-wrap mh-nav-row">
        <a href="{{ route('home') }}" class="mh-brand"><x-marketing-icon name="gym"/> <span>GymDesk Hub</span></a>
        <nav aria-label="Main navigation" class="mh-desktop-nav">
            <a href="{{ route('features') }}">Features</a>
            <a href="{{ route('pricing') }}">Pricing</a>
            <a href="{{ route('about') }}">About</a>
            <details><summary>Resources</summary><div><a href="{{ route('features') }}">Product overview</a><a href="{{ route('contact') }}">Help & contact</a><a href="{{ route('privacy') }}">Privacy policy</a></div></details>
        </nav>
        <div class="mh-nav-actions"><a href="{{ route('contact') }}">Contact</a><a href="{{ route('login') }}">Login</a><a class="mh-button" href="{{ route('contact') }}">Book a Demo ↗</a></div>
        <details class="mh-mobile-nav"><summary aria-label="Open navigation">Menu</summary><nav aria-label="Mobile navigation">@foreach(['features'=>'Features','pricing'=>'Pricing','about'=>'About','contact'=>'Contact','login'=>'Login','register'=>'Start free'] as $route=>$label)<a href="{{ route($route) }}">{{ $label }}</a>@endforeach<a class="mh-button" href="{{ route('contact') }}">Book a Demo ↗</a></nav></details>
    </div>
</header>
