<style>
.marketing-site main .product-intro,.marketing-site main .product-crm {
    background:white;color:#111;padding:clamp(34px,5vw,82px) 3%;
    font:400 clamp(16px,1.75vw,25px)/1.38 Inter,system-ui,sans-serif;letter-spacing:-.025em;
}
.product-intro {text-align:center}
.marketing-site main .product-intro h1 {
    font:700 min(5.95vw,92px)/1.04 Inter,system-ui,sans-serif;letter-spacing:-.058em;
    margin:0 auto;color:black;max-width:none;
}
.product-intro h1 span {color:#555}
.marketing-site main .product-intro p,.marketing-site main .product-crm p {color:#505050;font:inherit;margin:1.1em auto}
.product-intro > div {display:flex;flex-wrap:wrap;justify-content:center;gap:1.5em;font-size:clamp(15px,1.55vw,22px)}
.marketing-site main .product-intro a {color:#111;padding:.65em 0;font-weight:600}
.marketing-site main .product-intro a:first-child {padding-inline:1.6em;background:#080808;color:white;border-radius:99px}
.marketing-site main nav.gd-feature-nav.product-links {top:81px;background:white;border-color:#ddd}
.product-links > div {justify-content:space-between;gap:10px;padding:10px 3%;max-width:1440px}
.marketing-site main nav.gd-feature-nav.product-links a {color:#222;font-size:clamp(15px,1.4vw,21px);font-weight:500;padding:10px 16px;border-radius:99px}
.marketing-site main nav.gd-feature-nav.product-links a.active {background:#080808;color:white}
.product-links a:hover,.product-intro a:hover,.crm-panel summary:hover {text-decoration:underline;text-underline-offset:4px}
:is(.product-links,.product-intro,.crm-panel) :is(a,summary):focus-visible {outline:3px solid #2563eb;outline-offset:2px}
.marketing-site main .product-crm,.marketing-site main .product-links ~ section .gd-feature-row {scroll-margin-top:160px}
.marketing-site main .product-crm {padding-block:clamp(20px,3vw,48px)}
.crm-panel {max-width:1440px;margin:auto;display:grid;grid-template-columns:36fr 60fr;gap:4%;align-items:center;background:#f5f5f7;padding:3.5%;border-radius:28px}
.crm-panel > div:first-child > span {color:#555;font-size:.9em}
.marketing-site main #crm-heading {font:700 min(4.3vw,64px)/1.04 Inter,system-ui,sans-serif;letter-spacing:-.05em;color:black;margin:.45em 0}
.crm-panel summary {cursor:pointer;list-style:none;font-weight:600;font-size:.95em;padding-block:8px}
.crm-panel summary::-webkit-details-marker {display:none}
.crm-panel summary::after {content:' +'}
.crm-panel details[open] summary::after {content:' −'}
.crm-sample {background:white;border:1px solid #ddd;border-radius:18px;box-shadow:0 10px 24px #0001;padding:0 4% 3%;font-size:clamp(14px,1.5vw,22px);min-width:0}
.crm-line,.crm-total,.crm-sample li {display:flex;align-items:center;gap:.7em}
.crm-line {border-bottom:1px solid #ddd;padding:.85em 0}
.crm-line strong {font-size:1.2em}
.crm-line > b,.crm-line > span,.crm-total {background:#eee;padding:.3em .7em;border-radius:99px}
.crm-line > span {font-size:.85em;margin-left:auto}
.crm-line:first-child span {background:#111;color:white;border-radius:8px;padding:.55em}
.crm-sample ol {list-style:none;padding:0;margin:1.1em 0 1.4em .55em}
.crm-sample li {position:relative;padding-left:1.25em;margin-top:.7em}
.crm-sample li::before {content:'';position:absolute;left:-.27em;top:50%;width:.55em;height:.55em;border-radius:50%;background:#111}
.crm-sample li + li::after {content:'';position:absolute;left:0;bottom:50%;height:calc(100% + .7em);width:1px;background:#111}
.crm-sample li span {margin-left:auto;white-space:nowrap;color:#555}
.crm-total {justify-content:space-between;border-radius:10px;padding:.6em .8em}
@media(max-width:1000px){.marketing-site main nav.gd-feature-nav.product-links {top:69px}}
@media(max-width:800px){
    .crm-panel {grid-template-columns:1fr;gap:20px;padding:6%}
    .marketing-site main .product-intro h1 {font-size:9vw;text-wrap:balance}
    .marketing-site main #crm-heading {font-size:clamp(32px,8vw,48px)}
    .crm-line > b {display:none}
    .crm-line {flex-wrap:wrap}
    .crm-sample li + li::after {display:none}
}

.marketing-site main #attendance, .product-access #biometric {scroll-margin-top:160px}
.marketing-site main .product-access {background:#000;color:white}
.access-layout {display:grid;grid-template-columns:48% 52%;align-items:center;max-width:1680px;margin:auto}
.access-reader {overflow:hidden;aspect-ratio:803/941}
.marketing-site .access-reader img {width:208.22%;height:auto;max-width:none;display:block}
.access-copy {padding:8% 9%;font:400 clamp(16px,1.8vw,30px)/1.4 Inter,system-ui,sans-serif;letter-spacing:-.025em}
.access-copy span {color:#aaa}
.marketing-site main #access-title {margin:.43em 0;color:white;font:700 min(5.55vw,94px)/1.02 Inter,system-ui,sans-serif;letter-spacing:-.055em}
.marketing-site main .access-copy p {font:inherit;letter-spacing:inherit;color:#eee;margin:0}
.access-copy dl {margin:1.8em 0 1.4em;border-top:1px solid #505050}
.access-copy dl > div {display:flex;justify-content:space-between;gap:12px;padding:.5em 0;border-bottom:1px solid #505050}
.access-copy dd {margin:0}
.access-copy dt,.marketing-site main .access-copy a {font-weight:600;color:white}
.access-copy a {display:inline-block;padding:.55em 0;text-underline-offset:4px}
.access-copy a:hover {text-decoration:underline}
.access-copy a:focus-visible {outline:2px solid white;outline-offset:4px}
@media(max-width:800px) {
    .access-layout {grid-template-columns:100%}
    .access-reader {width:min(100%,430px);margin:auto}
    .access-copy {padding:32px 6% 42px}
    .marketing-site main #access-title {font-size:clamp(36px,10vw,58px)}
}
</style>
