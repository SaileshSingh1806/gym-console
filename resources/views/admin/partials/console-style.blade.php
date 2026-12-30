<style>
    .admin-shell > aside nav > a { min-height:40px; border-radius:9px; font-size:14px; }
    .admin-shell > aside nav > a:not(.admin-nav-active):hover {
        background:transparent; text-decoration:underline; text-underline-offset:4px;
    }
    .admin-shell .gdh-admin { min-width:0; font-variant-numeric:tabular-nums; }
    .admin-shell .gdh-admin .ad-panel { min-width:0; border-radius:14px; }
    .admin-shell .gdh-admin :is(.ad-primary,.ad-secondary,.ad-danger-btn) { border-radius:10px; min-height:40px; }
    .admin-shell .gdh-admin .ad-input { min-width:0; max-width:100%; border-radius:10px; }
    .admin-shell .gdh-admin :is(h2,h3) { letter-spacing:-.025em; }
    .admin-shell .gdh-admin .ad-scroll { max-width:100%; overflow-x:auto; overscroll-behavior-x:contain; }
    .admin-shell .gdh-admin .ad-scroll table { min-width:var(--table-min,780px); }
    .admin-shell .gdh-admin .ad-scroll th { font-size:12px; font-weight:600; letter-spacing:0; text-transform:none; white-space:nowrap; }
    .admin-shell .gdh-admin .ad-scroll td { overflow-wrap:anywhere; }
    .admin-shell .gdh-admin .ad-scroll td button { white-space:nowrap; }
    .admin-shell .gdh-admin :focus-visible { outline:2px solid var(--theme-accent,#f5a623); outline-offset:2px; }
    .admin-shell .gdh-admin .ad-scroll:focus-visible { outline-offset:-3px; }
    @media(max-width:760px) {
        .admin-shell .gdh-admin .ad-input { font-size:16px; }
    }
</style>
