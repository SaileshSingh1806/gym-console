@include('auth.partials.styles', ['workspaceTheme' => true])
<style>
.gdh-auth .gdh-auth-panel {
    --bg:#fff;--surface:#fff;--raised:#f5f5f7;--line:#ddd;--line-strong:#96969b;
    --fg:#111;--muted:#535358;--subtle:#616167;--accent:#111;--accent-hover:#333;
    --accent-on:#fff;--danger:#9e1920;--success:#176536;
    color-scheme:light;color:var(--fg);background:white;
}
.gdh-auth .gdh-auth-photo {--accent:white}
.gdh-auth .gdh-auth-story h2 {font-size:clamp(40px,4.8vw,78px);font-weight:700;letter-spacing:-.055em}
.gdh-auth .gdh-auth-body h1 {font-size:clamp(32px,3.2vw,46px);letter-spacing:-.05em;font-weight:700;line-height:1.08}
.gdh-auth .gdh-auth-field {border-radius:12px}
.gdh-auth .gdh-auth-btn {border-radius:99px}
.gdh-auth .gdh-auth-msg.error {background:#fff4f4;border-color:#efb4b4}
.gdh-auth .gdh-auth-msg.success {background:#edf9f1;border-color:#a5d7b5}
.gdh-auth .gdh-auth-panel a:not(.gdh-auth-btn) {text-decoration:underline;text-underline-offset:3px}
.gdh-auth .gdh-auth-panel :focus-visible {outline:3px solid #2764c9;outline-offset:3px}
@media(max-width:900px) {
    .gdh-auth:not(.center) {background:#fff}
    .gdh-auth:not(.center)::before {display:none}
    .gdh-auth .gdh-auth-top {flex-wrap:wrap;gap:10px;font-size:13px}
    .gdh-auth .gdh-auth-top .m-brand img {max-width:38vw;height:auto;max-height:28px}
    .gdh-auth .gdh-auth-body {background:white;border:0;margin:auto;padding:36px 14px}
    .gdh-auth .gdh-auth-copy {color:var(--muted)}
}
</style>
