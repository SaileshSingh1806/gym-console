<style>
/* Loaded by the member layout, including screens fetched as portal fragments. */
body.member-app-shell {
    font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", Inter, system-ui, sans-serif;
    letter-spacing: -.012em;
    --m-radius: 20px;
    --m-separator: rgb(var(--member-fg) / .13);
    --m-safe: env(safe-area-inset-bottom, 0px);
    -webkit-font-smoothing: antialiased;
}
.member-app-shell .pwa-safe-header {
    border-color: transparent !important;
    background: rgb(var(--member-canvas)) !important;
}
.member-app-shell .pwa-safe-header a[aria-label] > span[title] {
    font-weight: 760;
    font-size: 1.05rem;
    letter-spacing: -.035em;
}
.member-app-shell main.flex-1 { padding-bottom: calc(110px + var(--m-safe)) !important; }
.member-app-shell .member-portal { padding-bottom: 0; }
.member-app-shell main .member-screen h1,
.member-app-shell main h1:not(.sr-only) {
    font-size: clamp(1.85rem, 7.8vw, 2.4rem);
    line-height: 1.1;
    font-weight: 750;
    letter-spacing: -.045em;
    text-wrap: balance;
    overflow-wrap: anywhere;
}
.member-app-shell main :is(h2,h3) { letter-spacing: -.028em; }
.member-app-shell main :is(input:not([type=checkbox],[type=radio],[type=range]),select,textarea) {
    font-size: max(16px,1rem);
    border-radius: 13px;
    accent-color: rgb(var(--member-brand));
}
.member-app-shell main :is(.member-bg-surface,.member-bg-raised):is(.rounded-xl,.rounded-2xl,.rounded-3xl,[class~="rounded-[10px]"]):not(.member-segment) {
    border-radius: var(--m-radius);
    border-color: transparent !important;
}
.member-app-shell main :is(button,a).member-bg-brand:not(.rounded-full) {
    border-radius: 24px;
    font-weight: 650;
    letter-spacing: -.015em;
}
.member-app-shell main [role=dialog] > :is(.member-bg-surface,.member-bg-canvas) {
    border-radius: 24px;
    max-height: 90dvh;
    overflow-y: auto;
    overscroll-behavior: contain;
}
.member-app-shell .member-portal :is(.member-segment,nav.grid.member-bg-surface) {
    padding: 4px;
    border-radius: 26px;
    border: none;
}
.member-app-shell .member-portal :is(.member-segment,nav.grid.member-bg-surface) > :is(button,a) {
    min-height: 44px;
    font-weight: 600;
    border-radius: 24px;
}
.member-app-shell .member-portal :is(.member-segment,nav.grid.member-bg-surface) > :is([aria-pressed=true],[aria-current=page]) {
    background: rgb(var(--member-brand)) !important;
    color: var(--member-on-accent) !important;
}

/* Float above the home indicator without changing the navigation event handlers. */
body.member-app-shell nav.fixed.bottom-0.inset-x-0 {
    max-width: 34rem;
    width: calc(100% - 24px);
    margin-inline: auto;
    margin-bottom: calc(8px + var(--m-safe));
    padding: 5px 4px;
    border-radius: 28px;
    border: 1px solid var(--m-separator) !important;
    background: rgb(var(--member-surface)) !important;
    box-shadow: 0 4px 18px rgb(0 0 0 / .12);
}
.member-app-shell nav.fixed.bottom-0 button { color: rgb(var(--member-fg)) !important; }
.member-app-shell nav.fixed.bottom-0 button[aria-current=page] { color: rgb(var(--member-accent-fg)) !important; }
.member-app-shell nav.fixed.bottom-0 button > span { font-size: clamp(.66rem, 2.85vw, .78rem); }
.member-app-shell nav.fixed.bottom-0 button svg { width: 23px; height: 23px; }
.member-app-shell nav.fixed.bottom-0 button .absolute.rounded-full { display: none; }
.member-app-shell main .sticky.bottom-24 { bottom: calc(96px + var(--m-safe)); }

/* Home */
.member-app-shell .member-screen-home { display: grid; gap: 18px; grid-template-columns: minmax(0,1fr); }
.member-app-shell .member-screen-home > * { margin-block: 0; }
.member-app-shell .member-screen-home :is(.m-welcome,.m-summary) {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}
.m-welcome p { margin-top: 5px; font-size: .98rem; }
.m-attendance { border-radius: var(--m-radius); padding: clamp(14px,4.4vw,22px) clamp(12px,4.4vw,22px) 6px; }
.m-summary h2 { font-size: 1.15rem; font-weight: 700; }
.m-summary strong { display: block; font-size: 3.3rem; line-height: 1.05; letter-spacing: -.06em; font-variant-numeric: tabular-nums; }
.m-summary p { font-size: .92rem; }
.m-ring { width: clamp(86px,27vw,116px); flex: none; border-radius: 50%; }
.m-ring svg { width: 100%; display: block; }
.m-week {
    display: grid;
    grid-template-columns: repeat(7,minmax(0,1fr));
    border-top: 1px solid var(--m-separator);
    margin: 16px 0 8px;
    padding-top: 12px;
    text-align: center;
    font-size: .84rem;
    font-weight: 550;
}
.m-week > div { min-height: 64px; }
.m-week span { display: grid; place-items: center; width: 29px; height: 29px; border-radius: 50%; margin: 3px auto; }
.m-week [aria-current=date] { background: rgb(var(--member-brand)); color: var(--member-on-accent); font-weight: 700; }
.m-week i { display: block; width: 6px; height: 6px; margin: auto; background: rgb(var(--member-brand)); border-radius: 50%; }
.m-training h2 { font-size: 1.35rem; font-weight: 730; margin-bottom: 9px; }
.m-workout {
    width: 100%;
    min-height: clamp(136px,37vw,215px);
    position: relative;
    isolation: isolate;
    overflow: hidden;
    display: flex;
    justify-content: space-between;
    align-items: end;
    gap: 14px;
    padding: 18px;
    border-radius: var(--m-radius);
    background: #080808;
    color: white;
    text-align: left;
}
.m-workout img { position: absolute; inset: 0; z-index: -1; width: 100%; height: 100%; object-fit: cover; filter: grayscale(1); opacity: .4; }
.member-app-shell .m-workout { color: #fff !important; }
.m-workout strong { display: block; font-size: 1.27rem; line-height: 1.18; overflow-wrap: anywhere; letter-spacing: -.03em; }
.m-workout small { display: block; margin-top: 4px; font-size: .9rem; }
.m-workout b { display: grid; place-items: center; width: 32px; height: 32px; flex: none; border-radius: 50%; background: white; color: black; }
.m-next::before { content: ''; width: 6px; align-self: stretch; flex: none; background: rgb(var(--member-brand)); border-radius: 6px; }
.m-next > span:first-child { flex: 1; }
.member-screen-home [aria-label="Membership overview"] .member-bg-canvas { background: rgb(var(--member-raised)) !important; border-color: transparent !important; }

/* Training, progress, coach and account details */
.member-app-shell .member-screen-train details > summary { min-height: 44px; }
.member-app-shell .member-screen-train :is(h2,h3).member-text-fg { font-weight: 680; }
.member-app-shell .member-screen-progress .tabular-nums { letter-spacing: -.025em; }
.member-app-shell .member-screen-progress section.text-center { background: rgb(var(--member-surface)); border-radius: var(--m-radius); }
.member-app-shell .member-screen-coach .w-14.h-14.overflow-hidden { border-radius: 50%; }
.member-screen-coach [role=progressbar] { height: 10px; border: none; }
.member-screen-coach .font-mono { font-family: inherit; font-variant-numeric: tabular-nums; }
.member-screen-me .m-settings { background: rgb(var(--member-surface)); padding: 0 16px; border-radius: var(--m-radius); }
.member-screen-me .m-settings h2 { padding-top: 15px; }
.member-screen-me .m-settings > :is(button,a) {
    display: flex;
    width: 100%;
    align-items: center;
    min-height: 52px;
    font-weight: 550;
    border-bottom: 1px solid var(--m-separator);
}
.member-screen-me .m-settings a { justify-content: space-between; }
.member-screen-me .m-settings > :last-child { border-bottom: none; }
.member-screen-me .m-settings svg { color: rgb(var(--member-accent-fg)); }
.member-app-shell main :is(.m-shop,.m-inbox,.m-feedback) :is(article,section).member-bg-surface { border-radius: var(--m-radius); }
.m-shop article img { border-radius: 14px; }
.m-shop :is(article,section) h3 { font-weight: 700; }
.m-shop input[type=search] { background: rgb(var(--member-surface)) !important; }
.m-plan-cover { position: relative; isolation: isolate; overflow: hidden; background: #080808; border-radius: var(--m-radius); padding: 80px 18px 18px; }
.m-plan-cover img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; z-index: -1; filter: grayscale(1); opacity: .38; }
.member-app-shell main .m-plan-cover :is(h2,p) { color: white !important; }
.member-screen-progress [aria-label="Monthly attendance calendar"] .tabular-nums { border-radius: 14px; }
.member-screen-progress svg polyline { stroke-linecap: round; stroke-linejoin: round; }
.member-screen-progress [aria-label="Measurement trends"] svg[role=img] { color: rgb(var(--member-accent-fg)); }
.member-screen-train :is([x-show*="nutritionTab"],[x-show*="activeMeal"]) { overflow-wrap: anywhere; }
@media (prefers-reduced-motion: no-preference) { .m-pt-meter { transition: width .2s ease; } }
.m-inbox :is(article,details) { overflow-wrap: anywhere; }
.m-feedback button[type=submit] { min-height: 48px; }

@media (prefers-reduced-motion: no-preference) {
    @keyframes member-enter { from { opacity: .65; translate: 0 5px; } }
    .member-app-shell .member-screen > h1, .member-app-shell .m-welcome,
    .member-app-shell .member-screen-me section > :first-child { animation: member-enter .22s ease-out; }
    .member-app-shell :is(.m-workout,.m-ring,.member-segment button,nav.fixed button) { transition: scale .16s ease; }
    .member-app-shell :is(.m-workout,.m-ring,.member-segment button,nav.fixed button):active { scale: .98; }
}
/* Member personal training */
.member-screen-coach { overflow-wrap: anywhere; }
.member-screen-coach h2 { font-size: 1.23rem; line-height: 1.2; font-weight: 700; }
.member-screen-coach .pt-identity { display:flex; gap:15px; align-items:center; padding-block:4px; }
.member-screen-coach .pt-portrait {
    position:relative; flex:none; display:grid; place-items:center; width:72px; height:72px;
    border-radius:50%; overflow:hidden; font-size:1.65rem; font-weight:700;
}
.pt-portrait img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; object-position:top; filter:grayscale(1); }
.pt-identity p { margin-top:3px; }
.member-screen-coach :is(.pt-balance,.pt-help,.pt-later) { border-radius:var(--m-radius); padding:18px; }
.member-screen-coach .pt-intro > img {
    width:100%; aspect-ratio:2/1; object-fit:cover; border-radius:var(--m-radius); filter:grayscale(1);
}
.member-screen-coach .pt-intro h2 { margin:20px 0 8px; font-size:clamp(1.45rem,5.6vw,2rem); letter-spacing:-.04em; }
.member-screen-coach .pt-intro > p { line-height:1.5; }
.member-screen-coach .pt-primary {
    display:flex; align-items:center; justify-content:center; width:100%; text-align:center;
    padding:12px 15px; min-height:48px; margin-top:16px; font-size:1rem; line-height:1.3;
}
.member-screen-coach .pt-offer > img { height:auto; filter:none; }
.member-screen-coach .pt-offer h2 { font-size:clamp(1.25rem,6vw,1.8rem); line-height:1.2; font-weight:750; }
.pt-offer .pt-benefits { margin:0; padding:0; list-style:none; }
.pt-benefits li { display:grid; grid-template-columns:26px 1fr; gap:14px; align-items:center; padding:13px 0; }
.pt-benefits li + li { border-top:1px solid color-mix(in srgb,currentColor 16%,transparent); }
.pt-benefits strong { font-size:1.05rem; letter-spacing:-.025em; }
.pt-benefits p { margin:2px 0 0; font-size:.92rem; line-height:1.4; }
.member-screen-coach .pt-offer .pt-primary { border-radius:999px; font-weight:650; }
.pt-intro .pt-help { margin-top:20px; }
.member-screen-coach .pt-help button,.pt-history button { display:block; min-height:44px; font-weight:650; }
.pt-help p { margin-top:6px; }
.member-screen-coach .pt-next { padding:24px 20px; }
.pt-next .pt-kicker { text-transform:uppercase; font-size:.76rem; font-weight:700; letter-spacing:.065em; margin-bottom:24px; }
.member-screen-coach .pt-next h2 { font-size:clamp(1.8rem,7vw,2.4rem); letter-spacing:-.045em; }
.pt-next .pt-time { font-size:1.1rem; font-weight:600; margin:3px 0 14px; }
.pt-later .pt-time { font-weight:600; margin-block:4px; }
.pt-count { display:flex; align-items:baseline; justify-content:space-between; gap:6px 12px; flex-wrap:wrap; }
.pt-count strong { font-size:2.3rem; line-height:1; letter-spacing:-.045em; }
.pt-count span,.pt-balance p,.pt-history details > div { font-size:.9rem; }
.member-screen-coach .pt-track { margin:15px 0 12px; overflow:hidden; border-radius:8px; }
.pt-track > div { height:100%; }
@supports (mask-image: linear-gradient(black,black)) {
    .pt-track { mask:linear-gradient(to right,black calc(100% - 2px),transparent 0) 0 0 / calc(100% / var(--pt-parts)) 100% repeat-x; }
}
.pt-history { padding-top:6px; }
.pt-history .pt-count { margin-bottom:10px; }
.pt-history details { border-top:1px solid var(--m-separator); }
.pt-history summary { list-style:none; cursor:pointer; display:grid; align-items:center; grid-template-columns:4em 1fr auto; gap:10px; padding:15px 0; }
.pt-history summary::-webkit-details-marker { display:none; }
.pt-history details > div { padding-bottom:16px; line-height:1.6; }
.pt-history .pt-check { display:grid; place-items:center; width:22px; height:22px; border:1.5px solid; border-radius:50%; }
.pt-history details[open] .pt-check { color:rgb(var(--member-accent-fg)); }
</style>
