<x-guest-layout 
    title="Contact GymDeskHub — Schedule a Free Live Demo & Hardware Consultation"
    meta-description="Book a personalized live demo of GymDeskHub or get expert support for biometric access control, WhatsApp automation, and member data migration."
    meta-keywords="contact gymdeskhub, book gym software demo, biometric hardware setup gym, gym management software support"
>

@php
$contactPhone = $platformSettings['support_phone'] ?? '+91 99749 95179';
$digits = preg_replace('/[^0-9]/','',(string)$contactPhone);
$digits = strlen($digits) === 10 ? '91'.$digits : ($digits ?: '919974995179');
@endphp
<style>
.marketing-site main .contact-page {
    background:white;color:#111;color-scheme:light;
    font:400 16px/1.5 Inter,system-ui,sans-serif;
    padding:clamp(42px,6vw,96px) 5%;
}
.contact-page .contact-grid {
    max-width:1200px;margin:auto;display:grid;align-items:start;
    grid-template-columns:minmax(0,5fr) minmax(0,7fr);gap:7%;
}
.marketing-site main .contact-page :is(h1,h2,p) {margin:0;color:inherit}
.marketing-site main .contact-page h1 {
    font:700 clamp(48px,5.6vw,84px)/1.02 Inter,system-ui,sans-serif;
    letter-spacing:-.06em;margin:.35em 0;
}
.contact-page h1 span {display:block;color:#707075}
.marketing-site main .contact-page .contact-intro {font-size:clamp(18px,1.5vw,22px);letter-spacing:-.02em;color:#55555a;max-width:34ch}
.marketing-site main .contact-page a {color:inherit;overflow-wrap:anywhere;text-underline-offset:4px}
.contact-page a:hover,.contact-page .privacy a,.contact-page address a {text-decoration:underline}
.marketing-site main .contact-page .contact-pill {
    display:inline-block;border:0;border-radius:99px;background:#101010;color:white;
    padding:14px 24px;font:600 16px/1.35 Inter,system-ui,sans-serif;cursor:pointer;
}
.marketing-site main .contact-page .contact-pill:hover {background:#333;text-decoration:none}
.contact-page .demo-link {margin-top:26px}
.contact-page .contact-list {margin:36px 0 0}
.contact-list div {border-top:1px solid #ddd;padding:15px 0;display:flex;flex-wrap:wrap;justify-content:space-between;gap:4px 12px}
.contact-list dt {color:#56565c}
.contact-list dd {font-weight:550;margin:0;min-width:0}
.contact-page .contact-panel {background:#f5f5f7;padding:clamp(22px,3.4vw,52px);border-radius:28px}
.marketing-site main .contact-page h2 {font-size:clamp(27px,2.6vw,38px);font-weight:650;letter-spacing:-.045em;margin-bottom:24px}
.contact-panel form {display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px 16px}
.contact-panel .wide {grid-column:1/-1}
.contact-panel label {display:block;font-size:14px;font-weight:550;margin-bottom:7px}
.contact-panel :is(input,textarea) {
    display:block;box-sizing:border-box;width:100%;padding:13px 14px;border:1px solid #95959b;
    border-radius:12px;background:white;color:#111;font:inherit;resize:vertical;
}
.contact-panel :is(input,textarea)::placeholder {color:#696970}
.contact-page :is(input,textarea,a,button):focus-visible {outline:3px solid #2461ce;outline-offset:3px}
.contact-panel [aria-invalid] {border-color:#a61717}
.marketing-site main .contact-panel .field-error {color:#a61717;font-size:14px;margin-top:5px}
.marketing-site main .contact-panel .notice {background:white;padding:15px;border-radius:12px;margin-bottom:20px;overflow-wrap:anywhere}
.marketing-site main .contact-panel [role="alert"] {color:#a61717}
.marketing-site main .contact-panel .privacy {font-size:14px;color:#515157}
.contact-page address {max-width:1200px;margin:clamp(42px,6vw,92px) auto 0;border-top:1px solid #ddd;padding-top:24px;font:400 14px/1.7 Inter,system-ui,sans-serif;color:#55555a}
@media(max-width:900px) {
    .contact-page .contact-grid {grid-template-columns:1fr;gap:36px;max-width:640px}
    .contact-page address {max-width:640px}
    .contact-page .contact-panel {border-radius:20px}
}
@media(max-width:560px) {
    .contact-panel form {grid-template-columns:1fr;gap:16px}
    .contact-page .contact-list {margin-top:24px}
    .contact-list div {padding:10px 0;font-size:15px}
}
</style>

<div class="contact-page">
    <div class="contact-grid">
        <section>
            <strong>Contact GymDesk Hub</strong>
            <h1>Let’s talk<span>about your gym.</span></h1>
            <p class="contact-intro">See how GymDesk Hub works in a 15-minute demo, or ask us about pricing, biometric devices and moving your member records.</p>
            <a class="contact-pill demo-link" href="https://wa.me/{{ $digits }}?text={{ urlencode('Hi GymDeskHub, I would like to book a product demo.') }}">Book a demo on WhatsApp ↗</a>
            <dl class="contact-list">
                <div><dt>WhatsApp</dt><dd><a href="https://wa.me/{{ $digits }}">{{ $contactPhone }}</a></dd></div>
                <div><dt>Phone</dt><dd><a href="tel:+{{ $digits }}">{{ $contactPhone }}</a></dd></div>
                <div><dt>Sales</dt><dd><a href="mailto:sales@gymdeskhub.in">sales@gymdeskhub.in</a></dd></div>
                <div><dt>Technical support</dt><dd><a href="mailto:support@gymdeskhub.in">support@gymdeskhub.in</a></dd></div>
            </dl>
        </section>

        <section class="contact-panel">
            <h2>Send a message</h2>
            @if(session('contact_success'))
                <p role="status" class="notice">{{ session('contact_success') }}</p>
            @endif
            @if(session('contact_error'))
                <p role="alert" class="notice">{{ session('contact_error') }}</p>
            @endif
            <form method="POST" action="{{ route('contact.submit') }}">
                @csrf
                <div hidden aria-hidden="true">
                    <label for="website">Website</label>
                    <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
                </div>
                @foreach([
                    ['name','Your name','text',100,'name'],
                    ['gym_name','Gym name','text',150,'organization'],
                    ['phone','Phone with country code','tel',20,'tel'],
                    ['city','City','text',100,'address-level2']
                ] as [$field,$label,$type,$max,$autocomplete])
                    <div>
                        <label for="{{ $field }}">{{ $label }}</label>
                        <input id="{{ $field }}" name="{{ $field }}" type="{{ $type }}" maxlength="{{ $max }}"
                               autocomplete="{{ $autocomplete }}" required value="{{ old($field) }}"
                               @if($field === 'phone') placeholder="+91 98765 43210" @endif
                               @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                        @error($field)
                            <p id="{{ $field }}-error" class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach
                <div class="wide">
                    <label for="message">How can we help?</label>
                    <textarea id="message" name="message" rows="4" maxlength="1500" required
                              placeholder="Tell us about your gym or what you’d like to see in a demo."
                              @error('message') aria-invalid="true" aria-describedby="message-error" @enderror>{{ old('message') }}</textarea>
                    @error('message')
                        <p id="message-error" class="field-error">{{ $message }}</p>
                    @enderror
                </div>
                <button type="submit" class="wide contact-pill">Send message →</button>
                <p class="wide privacy">We use your details to respond to your inquiry. <a href="{{ route('privacy') }}">Privacy policy</a></p>
            </form>
        </section>
    </div>

    <address>
        <strong>Business information</strong>
        <p>GymDeskHub · Individual enterprise · Sailesh Singh, proprietor</p>
        <p>Ahmedabad, Gujarat 380015, India</p>
        <a href="mailto:grievance@gymdeskhub.in">Grievance contact</a>
    </address>
</div>
</x-guest-layout>
