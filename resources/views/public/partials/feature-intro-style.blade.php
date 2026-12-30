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

.marketing-site main #payments {scroll-margin-top:160px;background:#fff;color:#111;padding:5% 3%}
.billing-layout {max-width:1500px;margin:auto;display:grid;grid-template-columns:39fr 56fr;gap:5%;align-items:center;font:400 clamp(16px,1.8vw,28px)/1.38 Inter,system-ui,sans-serif;letter-spacing:-.025em}
.billing-copy span {color:#606060}
.marketing-site main #billing-title {font:700 min(5vw,80px)/1.07 Inter,system-ui,sans-serif;letter-spacing:-.06em;color:black;margin:.6em 0}
.marketing-site main .billing-copy p {color:#575757;font:inherit;margin:0 0 1.4em}
.marketing-site main .billing-copy a {display:inline-block;padding-block:8px;color:black;font-weight:600}
.billing-copy a:hover {text-decoration:underline}
.billing-stage {background:#f5f5f7;padding:7%;border-radius:30px;min-width:0}
.billing-card {background:white;border:1px solid #ddd;border-radius:22px;box-shadow:0 10px 22px #0001;padding:5%;color:#626262;font-size:clamp(15px,1.65vw,25px)}
.billing-heading,.billing-card dl div {display:flex;align-items:center;justify-content:space-between;gap:.5em}
.billing-heading {flex-wrap:wrap;margin-bottom:1.35em}
.marketing-site main .billing-card h3 {color:#090909;font-size:1.65em;font-weight:700;letter-spacing:-.045em;line-height:1.1;margin:0}
.billing-heading span {font-size:.88em;padding:.35em .75em;background:#eee;color:#333;border-radius:99px}
.billing-card strong {color:#111;font-size:1.12em}
.billing-card dl {margin:1em 0 1.25em;border-block:1px solid #ddd;padding:.65em 0;color:#111}
.billing-card dl div {padding:.23em 0}
.billing-card dd {margin:0;font-weight:700}
.billing-card progress {appearance:none;display:block;width:100%;height:.7em;border:0;border-radius:99px;overflow:hidden;background:#ddd;margin-bottom:.35em}
.billing-card progress::-webkit-progress-bar {background:#ddd}
.billing-card progress::-webkit-progress-value {background:black;border-radius:99px}
.billing-card progress::-moz-progress-bar {background:black;border-radius:99px}
.billing-buttons {display:flex;gap:12px;margin-top:1.5em;flex-wrap:wrap}
.billing-buttons button {flex:1 1 130px;border:1px solid #888;border-radius:16px;padding:.7em .35em;color:black;background:white;font-weight:600;cursor:pointer;min-height:44px}
.billing-buttons button:first-child {color:white;background:black;border-color:black}
.billing-layout :is(button,a):focus-visible {outline:3px solid #2563eb;outline-offset:4px}
#demo-receipt {border-top:1px dashed #bbb;margin-top:1em;padding-top:1em}
@media(max-width:800px) {
    .billing-layout {grid-template-columns:1fr;gap:22px}
    .marketing-site main #payments {padding:44px 5%}
    .marketing-site main #billing-title {font-size:clamp(32px,9vw,58px);margin:.35em 0}
    .billing-stage {padding:4%;border-radius:20px}
    .billing-card {border-radius:14px}
}

.marketing-site main #member-app {
    background:#050505;color:#ccc;text-align:center;scroll-margin-top:160px;
    padding:clamp(44px,5vw,80px) 0 3%;
    font:500 clamp(16px,1.75vw,27px)/1.4 Inter,system-ui,sans-serif;
}
.marketing-site main #member-app-title {
    font:700 clamp(36px,4.8vw,76px)/1.06 Inter,system-ui,sans-serif;
    letter-spacing:-.05em;color:white;margin:.35em 5% .2em;text-wrap:balance;
}
.marketing-site main #member-app p {
    color:#bbb;font:inherit;font-weight:400;margin:0 6% 1em;text-wrap:balance;
}
.member-screens {
    display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1%;
    width:min(88%,1340px);margin:auto;
}
.member-screens svg {display:block;width:100%;height:auto;aspect-ratio:436/804;overflow:hidden}
.member-screens:focus-visible {outline:2px solid white;outline-offset:4px}
@media(max-width:760px) {
    .member-screens {
        width:96%;grid-template-columns:none;grid-auto-flow:column;
        grid-auto-columns:min(78vw,365px);gap:12px;padding:0 4% 14px;
        overflow-x:auto;scroll-snap-type:x mandatory;overscroll-behavior-inline:contain;
        scrollbar-width:thin;scrollbar-color:#888 #222;
    }
    .member-screens svg {scroll-snap-align:center}
}
@media(prefers-reduced-motion:no-preference) and (min-width:761px) {
    @supports (animation-timeline:view()) {
        .member-screens svg {animation:member-arrive linear both;animation-timeline:view();animation-range:entry 0% entry 40%}
        .member-screens svg:nth-child(2) {animation-range:entry 0% entry 30%}
        @keyframes member-arrive {from {transform:translateY(20px);opacity:.6} to {transform:none;opacity:1}}
    }
}

.marketing-site main #trainers {scroll-margin-top:160px;background:white;color:#111;padding:4% 3%}
.coach-layout {max-width:1500px;margin:auto;display:grid;grid-template-columns:38fr 57fr;gap:5%;align-items:center;font:400 clamp(16px,1.85vw,28px)/1.4 Inter,system-ui,sans-serif;letter-spacing:-.025em}
.coach-copy span,.coach-schedule time,.coach-row > span {color:#555}
.marketing-site main #coach-title {font:700 min(4.9vw,78px)/1.05 Inter,system-ui,sans-serif;letter-spacing:-.055em;color:#070707;margin:.65em 0}
.marketing-site main .coach-layout p {color:#555;font:inherit;margin:1em 0}
.coach-layout summary {cursor:pointer;list-style:none;padding-block:8px}
.coach-layout summary::-webkit-details-marker {display:none}
.coach-layout summary:focus-visible {outline:3px solid #2563eb;outline-offset:3px}
.coach-copy summary {font-weight:600}
.coach-copy summary::after {content:" ↗"}
.coach-copy details[open] summary::after {content:" −"}
.coach-stage {background:#f5f5f7;padding:5% 8%;border-radius:28px}
.coach-schedule {background:white;border:1px solid #ddd;border-radius:20px;box-shadow:0 8px 20px #0001;padding:3%;font-size:clamp(14px,1.62vw,24px)}
.marketing-site main .coach-schedule h3 {font:700 1.7em/1.2 Inter,system-ui,sans-serif;letter-spacing:-.045em;color:black;margin:0 3%}
.coach-schedule time {margin-left:3%}
.coach-week,.coach-slot {border:1px solid #ddd;border-radius:14px;padding:2% 3%;margin-top:.65em}
.coach-week {display:grid;grid-template-columns:repeat(7,1fr);text-align:center;gap:1%;font-size:.8em;margin:1em 0}
.coach-week span {padding:.4em 0}
.coach-week span:first-child,.coach-slot summary span {background:black;color:white;border-radius:10px}
.coach-week b,.coach-row b {display:block;font-size:1.1em}
.coach-row {display:flex;align-items:center;gap:4%}
.coach-row svg {width:12%;aspect-ratio:1;border-radius:50%;overflow:hidden}
.coach-row > span {margin-left:auto;font-size:.85em}
.coach-slot:has(details) {background:#f4f4f6}
.coach-slot details {font-size:.9em;margin-top:.4em;border-top:1px solid #ddd}
.coach-slot summary {display:flex;align-items:center;justify-content:space-between;gap:.5em;flex-wrap:wrap}
.coach-slot summary span {padding:.4em 1em;font-weight:600}
@media(max-width:800px) {
    .marketing-site main #trainers {padding:44px 5%}
    .coach-layout {grid-template-columns:1fr;gap:24px}
    .marketing-site main #coach-title {font-size:clamp(32px,9vw,58px);margin:.4em 0}
    .coach-stage {padding:4%;border-radius:18px}
    .coach-row {flex-wrap:wrap}
}
.marketing-site main .product-links > div {display:flex;overflow-x:auto;flex-wrap:nowrap;scroll-padding-inline:3%}
.marketing-site main nav.product-links.gd-feature-nav a {flex:none;white-space:nowrap;font-size:15px;padding:10px 12px}
.marketing-site main section[id] {scroll-margin-top:160px}
.marketing-site main .tour-block {
    background:#fff;color:#111;padding:clamp(52px,7vw,114px) 5%;
    font:400 clamp(17px,1.55vw,23px)/1.45 Inter,system-ui,sans-serif;letter-spacing:-.02em;
}
.marketing-site main .tour-dark {background:#000;color:white}
.marketing-site main .tour-mist {background:#f5f5f7}
.tour-inner {max-width:1320px;margin:auto;display:grid;grid-template-columns:1fr 1fr;gap:6%;align-items:center}
.tour-inner > * {min-width:0}
.tour-inner img {width:100%;height:auto}
.tour-dark img,.tour-mist .tour-card {order:-1}
.marketing-site main .tour-block h2 {
    font:700 clamp(32px,4.25vw,68px)/1.06 Inter,system-ui,sans-serif;letter-spacing:-.055em;
    color:inherit;margin:.45em 0;max-width:none;
}
.tour-block h2 span {color:#69696e}
.tour-dark h2 span {color:#aaa}
.marketing-site main .tour-block p {font:inherit;color:inherit;opacity:.8;margin:1em 0 2em;max-width:38ch}
.tour-inner small,.tour-inner > div > span {font-size:.82em;opacity:.76}
.tour-line {display:flex;align-items:center;gap:1em;padding:.9em 0;border-top:1px solid #8886;flex-wrap:wrap}
.tour-line b {margin-left:auto}
.tour-card {padding:9%;background:#f5f5f7;border-radius:28px;font-variant-numeric:tabular-nums}
.tour-mist .tour-card {background:white}
.tour-card strong {display:block;font-size:1.55em;letter-spacing:-.045em;margin:.4em 0 .8em}
.tour-card blockquote {margin:0;background:#e2f5e5;color:#18351c;padding:1em;border-radius:18px 18px 18px 2px}
.tour-meter {height:14px;background:#ddd;border-radius:10px;overflow:hidden;margin-bottom:1.6em}
.tour-meter::before {content:"";display:block;width:85%;height:100%;background:#161616}
.tour-close {text-align:center}
.tour-close div {display:flex;justify-content:center;align-items:center;gap:1.4em;flex-wrap:wrap;margin-top:2em}
.marketing-site main .tour-close a {color:white;font-weight:600}
.marketing-site main .tour-close a:first-child {background:white;color:black;border-radius:99px;padding:.7em 1.4em}
.tour-close a:hover {text-decoration:underline}
@media(max-width:800px) {
    .tour-inner {grid-template-columns:1fr;gap:24px}
    .tour-dark img,.tour-mist .tour-card {order:0}
    .tour-card {padding:7%;border-radius:20px}
    .marketing-site main .tour-block h2 {font-size:clamp(30px,9vw,54px)}
    .marketing-site main .tour-block p {margin-bottom:1em}
}
</style>
