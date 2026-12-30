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
    .gdh-auth .gdh-auth-top .m-brand img {width:min(42vw,178px);max-width:100%;height:auto;max-height:28px}
    .gdh-auth .gdh-auth-body {background:white;border:0;margin:auto;padding:36px 14px}
    .gdh-auth .gdh-auth-copy {color:var(--muted)}
}

.account-split .gdh-auth-photo {
    background:#101010 url('{{ asset('images/auth/workspace-floor.webp') }}') center/cover no-repeat;
}
.account-split .gdh-auth-photo::after {
    background:linear-gradient(to top,rgba(0,0,0,.85),transparent 44%);
}
.account-split .gdh-auth-brand,.account-split .gdh-auth-story {left:6%;right:6%;max-width:none}
.account-split .gdh-auth-brand {top:32px;width:fit-content}
.account-split .gdh-auth-brand img {width:clamp(180px,14vw,238px);height:auto}
.account-split .gdh-auth-story h2 {font-size:clamp(40px,4vw,76px);line-height:1;margin:12px 0}
.account-split .gdh-auth-story p {max-width:none;font-size:clamp(16px,1.2vw,22px);color:#eee}
.account-split .gdh-auth-top {justify-content:flex-end}
.account-split .gdh-auth-panel .gdh-auth-top a,.account-split .gdh-auth-panel .gdh-auth-foot a {text-decoration:none;font-weight:600}
.account-split .gdh-auth-panel a:hover {text-decoration:underline}
.account-split .gdh-auth-body {padding:24px 0;width:82%;max-width:500px;overflow-wrap:anywhere}
.account-split .gdh-auth-body h1 {margin:0 0 10px;font-weight:700;line-height:1.1}
.account-split .gdh-auth-lead {font-size:18px}
.account-split .gdh-auth-label {font-size:15px;font-weight:600}
.account-split .gdh-auth-label-row {gap:8px;flex-wrap:wrap}
.account-split .gdh-auth-panel .gdh-auth-field {background:#fff;color:#111;color-scheme:light;border:1px solid #98989e;min-width:0}
/* Override the dark guest layout's amber selection on light account forms. */
.account-split .gdh-auth-panel::selection,
.account-split .gdh-auth-panel *::selection {
    background-color:#bfdbfe;
    color:#111;
    -webkit-text-fill-color:#111;
}
.account-split .gdh-auth-field:-webkit-autofill {
    -webkit-text-fill-color:#111!important;
    -webkit-box-shadow:0 0 0 1000px white inset!important;
    box-shadow:0 0 0 1000px white inset!important;
    caret-color:#111;
}
.account-split .gdh-auth-show {width:44px;height:44px;right:4px;color:#151515}
.account-split .gdh-auth-show svg {width:21px;height:21px}
.account-split .gdh-auth-show[aria-pressed=false] .eye-slash {display:none}
.account-split .gdh-auth-btn {min-height:54px;font-size:17px}
.account-split .gdh-auth-foot,.account-split .gdh-auth-copy {text-align:center;border:0;padding-top:0}
.account-split .signup-body {max-width:700px;padding:12px 0 28px}
.account-split .signup-body h1 {font-size:clamp(30px,2.35vw,44px)}
.signup-body .gdh-auth-form {grid-template-columns:repeat(2,minmax(0,1fr));gap:16px 22px}
.signup-body .whole {grid-column:1/-1}
.signup-body .agreement {text-align:center;font-size:14px;color:#555;margin:6px 0}
.signup-body .gdh-auth-msg {display:block}
@media(min-width:901px) {
    .gdh-auth.account-split {grid-template-columns:repeat(2,minmax(0,1fr))}
    .account-split .gdh-auth-photo {position:sticky;top:0;height:100dvh;align-self:start}
}
@media(max-width:900px) {
    .account-split .gdh-auth-top {justify-content:space-between}
    .account-split .gdh-auth-body {width:90%;padding:30px 0}
}
@media(max-width:650px), (min-width:901px) and (max-width:1080px) {
    .signup-body .gdh-auth-form {grid-template-columns:minmax(0,1fr)}
}
</style>
