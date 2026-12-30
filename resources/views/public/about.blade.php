<x-guest-layout title="About GymDeskHub | Built for Indian gyms" meta-description="Learn why GymDeskHub was built for Indian gym owners and their teams.">
<style>
.marketing-site main .about-page {
    background:#fff;color:#111;font:400 clamp(17px,1.45vw,22px)/1.52 Inter,system-ui,sans-serif;
    letter-spacing:-.02em;
}
.about-page .about-wrap {width:min(88%,1160px);margin:auto;padding-block:clamp(56px,8vw,120px)}
.marketing-site main .about-page :is(h1,h2,h3,p) {margin:0;color:inherit;text-wrap:pretty}
.marketing-site main .about-page :is(h1,h2,h3) {font:700 clamp(36px,4.6vw,70px)/1.05 Inter,system-ui,sans-serif;letter-spacing:-.055em}
.marketing-site main .about-page p {font:inherit;color:#505055}
.about-page .about-hero {position:relative;isolation:isolate;background:black;color:white;text-align:center;padding:clamp(80px,10vw,170px) 5%}
.about-hero img {position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:-1;opacity:.8}
.about-page .about-label {display:block;font-size:.85em;font-weight:550;letter-spacing:0;margin-bottom:1.3em}
.marketing-site main .about-page h1 {font-size:clamp(44px,6.3vw,102px);line-height:1;margin:auto}
.about-hero h1 span {color:#c2c2c6}
.about-page .about-grid {display:grid;grid-template-columns:5fr 6fr;gap:8%;align-items:start}
.about-page .about-story p + p {margin-top:1em}
.about-page .about-values {background:#f5f5f7}
.about-values article {display:grid;grid-template-columns:2.4em 1fr;gap:0 1em;padding:1.25em 0;border-top:1px solid #ccc}
.about-values article:last-child {padding-bottom:0}
.about-values article span {grid-row:span 2;color:#616167;font-variant-numeric:tabular-nums}
.marketing-site main .about-page h3 {font-size:1.25em;letter-spacing:-.035em;margin-bottom:.35em}
.about-page .about-contact {text-align:center}
.about-contact .about-actions {display:flex;justify-content:center;align-items:center;gap:1.5em;flex-wrap:wrap;margin:2em auto 0}
.marketing-site main .about-page a {color:#111;font-weight:550;text-underline-offset:.22em}
.marketing-site main .about-actions a:first-child {background:#111;color:white;padding:.7em 1.5em;border-radius:99px}
.about-page a:hover,.about-page address a {text-decoration:underline}
.about-page a:focus-visible {outline:3px solid #2563eb;outline-offset:5px}
.about-page address {border-top:1px solid #ddd;margin-top:clamp(46px,6vw,84px);padding-top:2em;font:400 .83em/1.65 Inter,system-ui,sans-serif;overflow-wrap:anywhere}
@media(max-width:760px) {
    .about-page .about-grid {grid-template-columns:1fr;gap:30px}
    .about-page .about-hero {padding-block:96px}
    .about-hero img {opacity:.62}
    .about-values article {grid-template-columns:1.6em 1fr;gap:0 .5em}
    .about-contact .about-actions {flex-direction:column;gap:1em}
}
</style>

<div class="about-page">
    <section class="about-hero">
        <img src="{{ asset('images/marketing/gym-invite.webp') }}" alt="" width="2172" height="724" fetchpriority="high">
        <span class="about-label">About GymDesk Hub</span>
        <h1>Built for<br><span>Indian gyms.</span></h1>
    </section>

    <section class="about-wrap about-grid about-story">
        <div>
            <span class="about-label">Our story</span>
            <h2>It starts at<br>the front desk.</h2>
        </div>
        <div>
            <p>A member walks in and asks, “How many sessions do I have left?” The answer might be in a trainer’s notebook, a spreadsheet or a message on someone’s phone.</p>
            <p>We built GymDesk Hub so the people running a gym can answer questions like that on the spot. The front desk can check a membership, the trainer can record a session and the member can see what’s left.</p>
        </div>
    </section>

    <section class="about-values">
        <div class="about-wrap about-grid">
            <div>
                <span class="about-label">Our principles</span>
                <h2>What guides<br>our work.</h2>
            </div>
            <div>
                <article>
                    <span aria-hidden="true">01</span>
                    <div><h3>Keep everyday tasks simple.</h3>
                    <p>Design for the busy hour when three members are waiting and the phone is ringing.</p></div>
                </article>
                <article>
                    <span aria-hidden="true">02</span>
                    <div><h3>Make pricing clear.</h3>
                    <p>Show what each plan costs, what it includes and where the limits are.</p></div>
                </article>
                <article>
                    <span aria-hidden="true">03</span>
                    <div><h3>Offer direct support.</h3>
                    <p>Give owners a way to talk through their setup, from the first member import to the check-in desk.</p></div>
                </article>
            </div>
        </div>
    </section>

    <section class="about-wrap about-contact">
        <h2>Tell us about your gym.</h2>
        <div class="about-actions">
            <a href="{{ route('contact') }}">Talk to us ↗</a>
            <a href="{{ route('features') }}">Explore features ›</a>
        </div>
        <address>
            <strong>Business information</strong>
            <p>GymDeskHub is a sole proprietorship owned and operated by Sailesh Singh.</p>
            <p>Ahmedabad, Gujarat, India</p>
            <a href="mailto:support@gymdeskhub.in">support@gymdeskhub.in</a>
        </address>
    </section>
</div>
</x-guest-layout>
