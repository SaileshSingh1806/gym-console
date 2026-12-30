<style>
    .admin-shell > aside nav > a { min-height:40px; border-radius:9px; font-size:14px; }
    .admin-shell > aside nav > a:not(.admin-nav-active):hover {
        background:transparent; text-decoration:underline; text-underline-offset:4px;
    }
    .admin-shell .platform-page {
        --panel-gap:clamp(14px,1.25vw,22px);
        --panel-pad:clamp(16px,1.4vw,24px);
        --panel-line:#e1e3e7;
        --panel-muted:#58616d;
        --action:var(--theme-accent,#f5a623);
        color:var(--shell-text); font-size:14px; line-height:1.5; min-width:0;
    }
    .dark .admin-shell .platform-page { --panel-line:#34373c; --panel-muted:#b2b8c1; }
    .platform-page > :not([hidden],.fixed) + :not([hidden],.fixed) { margin-block:var(--panel-gap) 0; }
    .platform-page :is(h1,h2,h3) { font-weight:650; letter-spacing:-.025em; line-height:1.3; }
    .platform-page h2 { font-size:21px; }
    .platform-page h3 { font-size:17px; }
    .platform-page .font-black,.platform-page .font-extrabold { font-weight:650; letter-spacing:-.025em; }
    .platform-page :is(div,section,article).bg-white.border.border-slate-200 {
        background:var(--shell-surface); border-color:var(--panel-line); border-radius:14px;
        box-shadow:none; min-width:0;
    }
    .platform-page :is(.grid,.flex) > :is(div,form) { min-width:0; }
    .platform-page .platform-metrics { gap:var(--panel-gap); }
    .platform-page .platform-metrics > div { padding:16px var(--panel-pad); font-variant-numeric:tabular-nums; overflow-wrap:anywhere; }
    .platform-page .platform-metrics > div:first-child { border-top:2px solid #34b88a; }
    .platform-page .platform-metrics > div:nth-child(2) { border-top:2px solid var(--action); }
    .platform-page .platform-metrics .uppercase { text-transform:none; font-size:13px; letter-spacing:0; color:var(--panel-muted); }
    .platform-page .platform-metrics .truncate { white-space:normal; }
    .platform-page :is(button,a).rounded-xl { border-radius:9px; }
    .admin-shell .platform-page .platform-primary {
        background:var(--action); color:#111; box-shadow:none; font-weight:600;
        font-size:13px; border-radius:10px; min-height:40px; padding:9px 16px;
    }
    @supports(color:contrast-color(red)) {
        .admin-shell .platform-page .platform-primary { color:contrast-color(var(--action)); }
    }
    .platform-page .platform-primary:hover { filter:brightness(.94); }
    .platform-page .platform-primary:disabled { opacity:.6; }
    .platform-page :is(input:not([type=checkbox],[type=radio],[type=file],[type=hidden],[type=color],[type=range]),select,textarea) {
        min-height:40px; min-width:0; max-width:100%; font-size:14px;
        background-color:var(--shell-surface); color:var(--shell-text); border-color:var(--panel-line);
        border-radius:10px; box-shadow:none;
    }
    .platform-page input[type=file]::file-selector-button { background:var(--shell-hover); color:var(--shell-text); }
    .platform-page .gdh-tab[aria-pressed=true] { color:var(--shell-text); background:var(--shell-hover); border-color:var(--action); }
    .admin-shell .platform-page :focus-visible { outline:2px solid var(--action); outline-offset:2px; }
    .platform-page .platform-scroll { max-width:100%; overflow-x:auto; overscroll-behavior-x:contain; }
    .admin-shell .platform-page .platform-scroll:focus-visible { outline-offset:-3px; }
    .platform-page table { font-size:13px; font-variant-numeric:tabular-nums; }
    .platform-page thead { background:var(--shell-hover); color:var(--panel-muted); text-transform:none; letter-spacing:0; }
    .platform-page th { font-size:12px; font-weight:600; white-space:nowrap; }
    .platform-page :is(th,td) { padding:14px 16px; vertical-align:middle; }
    .platform-page tbody tr { border-color:var(--panel-line); }
    .platform-page tbody tr:hover { background:var(--shell-hover); }
    .platform-page td { overflow-wrap:anywhere; }
    .platform-page td :is(button,a.inline-flex) { white-space:nowrap; }
    .platform-page td :is(.text-slate-400,.text-slate-500) { color:var(--panel-muted); }
    .platform-page .tenant-list { min-width:1080px; }
    .tenant-list td:nth-child(2) { min-width:155px; }
    .tenant-list td:nth-child(3) { min-width:220px; }
    .tenant-list td:nth-child(5) { white-space:nowrap; }
    .tenant-list .tenant-usage { font-size:12px; line-height:1.6; }
    .platform-page .tenant-usage > span { background:transparent; border:none; padding:0; color:var(--panel-muted); }
    .platform-page .tenant-usage > span + span { padding-left:7px; border-left:1px solid var(--panel-line); }
    .platform-page .plan-cards { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr)); gap:var(--panel-gap); }
    .platform-page .platform-tab { background:var(--shell-text); color:var(--shell-surface); font-weight:600; }
    .platform-page .platform-reply { border-color:var(--panel-line); border-left:3px solid var(--action); background:var(--shell-surface); }
    .platform-page .platform-scroll td .text-compact { font-size:12px; }
    @media(max-width:760px) {
        .platform-page :is(th,td) { padding:12px; }
        .platform-page :is(input,textarea,select):focus { font-size:16px; }
        .platform-page .platform-metrics { gap:10px; }
        .platform-page .platform-metrics > div { padding:12px; }
    }
</style>
