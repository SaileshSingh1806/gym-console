{{--
    Shared styling for every sign-in screen (owner login, forgot/reset password, member and trainer app login).
    Dark by default, amber accent, Inter, 1px borders, flat overlays. Mobile: full-bleed photo behind the form.
    Replace the photo by dropping a file at public/images/auth/gym-bg.jpg (used automatically when it exists).
--}}
@php
    $authBg = ($workspaceTheme ?? false) ? asset('images/marketing/gym-invite.webp') : (file_exists(public_path('images/auth/gym-bg.jpg'))
        ? asset('images/auth/gym-bg.jpg')
        : 'https://images.unsplash.com/photo-1534438327276-14e5300c3a48?auto=format&fit=crop&w=1600&q=75');
@endphp
<style>
    .gdh-auth{--bg:#0D0E10;--surface:#141518;--raised:#1B1D21;--line:#26282D;--line-strong:#373A41;--fg:#ECEDEF;--muted:#A0A4AB;--subtle:#7D828A;--accent:#F5A524;--accent-hover:#E09414;--accent-on:#16130B;--danger:#FCA5A5;--success:#86EFAC;
        position:relative;min-height:100vh;min-height:100dvh;display:grid;grid-template-columns:minmax(0,1.05fr) minmax(440px,.95fr);background:var(--bg);color:var(--fg);font-family:'Inter',ui-sans-serif,system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color-scheme:dark;-webkit-font-smoothing:antialiased}
    .gdh-auth *,.gdh-auth *::before,.gdh-auth *::after{box-sizing:border-box}
    .gdh-auth a{color:inherit}
    .gdh-auth :focus-visible{outline:2px solid var(--accent);outline-offset:2px}

    /* Photo */
    .gdh-auth-photo{position:relative;min-height:100vh;overflow:hidden;background:#17191b url('{{ $authBg }}') center/cover no-repeat}
    .gdh-auth-photo::after{content:'';position:absolute;inset:0;background:rgba(8,9,10,.58)}
    .gdh-auth-brand{position:absolute;z-index:2;top:36px;left:clamp(28px,5vw,64px)}
    .gdh-auth-brand img{display:block;height:30px;width:auto;max-width:200px}
    .gdh-auth-story{position:absolute;z-index:2;left:clamp(28px,5vw,64px);right:48px;bottom:clamp(36px,7vh,72px);max-width:560px}
    .gdh-auth-story .tag{display:inline-flex;align-items:center;gap:10px;font-size:13px;font-weight:500;color:var(--accent)}
    .gdh-auth-story .tag::before{content:'';width:24px;height:1px;background:var(--accent)}
    .gdh-auth-story h2{margin:14px 0 12px;font-size:clamp(34px,3.6vw,52px);line-height:1.06;letter-spacing:-.03em;font-weight:600;color:#fff}
    .gdh-auth-story p{margin:0;max-width:460px;color:rgba(236,237,239,.78);font-size:16px;line-height:1.6}
    .gdh-auth-points{display:flex;flex-wrap:wrap;gap:8px 22px;margin:26px 0 0;padding:20px 0 0;border-top:1px solid rgba(255,255,255,.16);list-style:none;font-size:13px;color:rgba(236,237,239,.72)}
    .gdh-auth-points li{display:flex;align-items:center;gap:8px}
    .gdh-auth-points svg{width:15px;height:15px;color:var(--accent);flex:none}

    /* Panel */
    .gdh-auth-panel{position:relative;min-height:100vh;min-height:100dvh;display:flex;flex-direction:column;background:var(--surface);border-left:1px solid var(--line)}
    .gdh-auth-top{display:flex;justify-content:space-between;align-items:center;gap:16px;min-height:72px;padding:0 clamp(24px,5vw,56px);color:var(--muted);font-size:14px}
    .gdh-auth-top>:last-child{margin-left:auto}
    .gdh-auth-top a{color:var(--fg);font-weight:500;text-decoration:none;margin-left:6px}
    .gdh-auth-top a:hover{color:var(--accent)}
    .gdh-auth-top .back{display:inline-flex;align-items:center;gap:8px;margin:0;color:var(--muted)}
    .gdh-auth-top .back svg{width:16px;height:16px}
    .gdh-auth-body{width:100%;max-width:460px;margin:auto;padding:24px clamp(24px,5vw,56px) 40px}
    .gdh-auth-mark{display:grid;place-items:center;width:52px;height:52px;margin-bottom:22px;border:1px solid var(--line-strong);border-radius:12px;background:var(--raised);color:var(--accent)}
    .gdh-auth-mark svg{width:24px;height:24px}
    .gdh-auth-mark.ok{color:var(--success)}
    .gdh-auth-eyebrow{display:block;color:var(--accent);font-size:13px;font-weight:500}
    .gdh-auth h1{margin:8px 0 10px;font-size:clamp(28px,2.6vw,34px);line-height:1.15;letter-spacing:-.025em;font-weight:600;color:var(--fg);overflow-wrap:anywhere}
    .gdh-auth-lead{margin:0 0 28px;color:var(--muted);font-size:15px;line-height:1.6}
    .gdh-auth-lead strong{color:var(--fg);font-weight:500}
    .gdh-auth-copy{padding:18px clamp(24px,5vw,56px) 24px;color:var(--subtle);font-size:12px}

    /* Messages */
    .gdh-auth-msg{display:flex;gap:10px;align-items:flex-start;margin:0 0 20px;padding:12px 14px;border:1px solid;border-radius:8px;font-size:14px;line-height:1.5}
    .gdh-auth-msg svg{width:18px;height:18px;flex:none;margin-top:1px}
    .gdh-auth-msg.error{border-color:#613636;background:#2A1719;color:var(--danger)}
    .gdh-auth-msg.success{border-color:#245438;background:#13261B;color:var(--success)}

    /* Form */
    .gdh-auth-form{display:grid;gap:20px}
    .gdh-auth-label-row{display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin-bottom:8px}
    .gdh-auth-label{display:block;color:var(--fg);font-size:14px;font-weight:500}
    .gdh-auth-link{color:var(--accent);font-size:13px;font-weight:500;text-decoration:none}
    .gdh-auth-link:hover{text-decoration:underline;text-underline-offset:3px}
    .gdh-auth-field{display:block;width:100%;min-height:50px;border:1px solid var(--line-strong);border-radius:8px;background:var(--bg);color:var(--fg);padding:12px 14px;font:inherit;font-size:16px;transition:border-color .15s ease,background-color .15s ease}
    .gdh-auth-field::placeholder{color:#6A6F77}
    .gdh-auth-field:hover{border-color:#4A4E56}
    .gdh-auth-field:focus{border-color:var(--accent);outline:0}
    .gdh-auth-field[readonly]{color:var(--muted);background:var(--raised);cursor:default}
    .gdh-auth-password{position:relative}
    .gdh-auth-password .gdh-auth-field{padding-right:72px}
    .gdh-auth-show{position:absolute;top:50%;right:6px;transform:translateY(-50%);min-height:38px;border:0;border-radius:6px;background:transparent;color:var(--muted);padding:0 12px;font:inherit;font-size:13px;font-weight:500;cursor:pointer}
    .gdh-auth-show:hover{color:var(--fg);background:var(--raised)}
    .gdh-auth-check{display:flex;align-items:center;gap:10px;color:var(--muted);font-size:14px;cursor:pointer}
    .gdh-auth-check input{width:16px;height:16px;accent-color:var(--accent)}
    .gdh-auth-btn{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;min-height:50px;border:1px solid transparent;border-radius:8px;background:var(--accent);color:var(--accent-on);font:inherit;font-size:15px;font-weight:600;text-decoration:none;cursor:pointer;transition:background-color .15s ease,border-color .15s ease}
    .gdh-auth-btn:hover:not(:disabled){background:var(--accent-hover)}
    .gdh-auth-btn:disabled{opacity:.6;cursor:not-allowed}
    .gdh-auth-btn.secondary{background:transparent;border-color:var(--line-strong);color:var(--fg)}
    .gdh-auth-btn.secondary:hover:not(:disabled){background:var(--raised)}
    .gdh-auth-foot{margin:28px 0 0;padding-top:22px;border-top:1px solid var(--line);color:var(--muted);font-size:14px;line-height:1.6}
    .gdh-auth-foot a{color:var(--fg);font-weight:500;text-decoration:none}
    .gdh-auth-foot a:hover{color:var(--accent)}
    .gdh-auth-hint{margin:8px 0 0;color:var(--subtle);font-size:13px;line-height:1.5}

    /* Password strength + rules */
    .gdh-meter{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;margin-top:12px}
    .gdh-meter i{height:4px;border-radius:2px;background:var(--line-strong);transition:background-color .2s ease}
    .gdh-meter[data-level="1"] i:nth-child(-n+1){background:#F87171}
    .gdh-meter[data-level="2"] i:nth-child(-n+2){background:var(--accent)}
    .gdh-meter[data-level="3"] i:nth-child(-n+3){background:#A3E635}
    .gdh-meter[data-level="4"] i:nth-child(-n+4){background:#4ADE80}
    .gdh-meter-label{margin:8px 0 0;color:var(--subtle);font-size:13px}
    .gdh-rules{display:grid;gap:8px;margin:14px 0 0;padding:14px;border:1px solid var(--line);border-radius:8px;background:var(--bg);list-style:none;font-size:13px;color:var(--muted)}
    .gdh-rules li{display:flex;align-items:center;gap:10px}
    .gdh-rules .dot{display:grid;place-items:center;width:16px;height:16px;border:1px solid var(--line-strong);border-radius:50%;flex:none;color:transparent;transition:background-color .15s ease,border-color .15s ease}
    .gdh-rules .dot svg{width:10px;height:10px}
    .gdh-rules li.ok{color:var(--fg)}
    .gdh-rules li.ok .dot{background:var(--success);border-color:var(--success);color:#0B1A11}

    /* Centered variant: member + trainer app sign-in (photo behind on every screen size) */
    .gdh-auth.center{display:block;background:var(--bg) url('{{ $authBg }}') center/cover no-repeat;background-attachment:scroll}
    .gdh-auth.center::before{content:'';position:fixed;inset:0;background:rgba(8,9,10,.7)}
    .gdh-auth.center .gdh-auth-stage{position:relative;z-index:1;min-height:100vh;min-height:100dvh;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:22px;padding:max(28px,env(safe-area-inset-top)) max(20px,env(safe-area-inset-right)) max(24px,env(safe-area-inset-bottom)) max(20px,env(safe-area-inset-left))}
    .gdh-auth.center .gdh-auth-card{width:100%;max-width:420px;padding:clamp(22px,6vw,34px);border:1px solid var(--line-strong);border-radius:16px;background:rgba(20,21,24,.96)}
    .gdh-auth-id{display:flex;flex-direction:column;align-items:center;text-align:center;margin-bottom:26px}
    .gdh-auth-logo{display:grid;place-items:center;width:84px;height:84px;margin-bottom:16px;padding:10px;border:1px solid var(--line-strong);border-radius:20px;background:var(--raised)}
    .gdh-auth-logo img{display:block;width:100%;height:100%;object-fit:contain;border-radius:10px}
    .gdh-auth-role{display:inline-flex;align-items:center;gap:8px;margin-bottom:12px;padding:5px 12px;border:1px solid var(--line-strong);border-radius:999px;background:var(--raised);color:var(--accent);font-size:12px;font-weight:500}
    .gdh-auth.center h1{margin:0 0 6px;font-size:24px;letter-spacing:-.02em}
    .gdh-auth.center .gdh-auth-lead{margin:0;font-size:14px}
    .gdh-auth-help{display:flex;gap:12px;align-items:flex-start;margin:24px 0 0;padding:14px;border:1px solid var(--line);border-radius:8px;background:var(--bg);color:var(--muted);font-size:13px;line-height:1.55}
    .gdh-auth-help svg{width:18px;height:18px;flex:none;color:var(--accent);margin-top:1px}
    .gdh-auth-powered{position:relative;z-index:1;color:rgba(236,237,239,.55);font-size:12px}

    /* Phones: the photo moves behind the form, brand sits on the photo, form sits on a solid dark card */
    @media (max-width:900px){
        .gdh-auth:not(.center){display:block;background:var(--bg) url('{{ $authBg }}') center/cover no-repeat}
        .gdh-auth:not(.center)::before{content:'';position:fixed;inset:0;background:rgba(8,9,10,.7)}
        .gdh-auth-photo{display:none}
        .gdh-auth-panel{position:relative;z-index:1;min-height:100dvh;background:transparent;border:0}
        .gdh-auth-top{min-height:64px;padding:max(8px,env(safe-area-inset-top)) 20px 8px}
        .gdh-auth-top .m-brand{display:block}
        .gdh-auth-body{max-width:460px;margin:8px auto 0;padding:28px 22px 24px;border:1px solid var(--line-strong);border-radius:16px;background:rgba(20,21,24,.96);width:calc(100% - 32px)}
        .gdh-auth-copy{padding:18px 20px calc(22px + env(safe-area-inset-bottom));color:rgba(236,237,239,.55);text-align:center}
    }
    .gdh-auth-top .m-brand{display:none}
    .gdh-auth-top .m-brand img{display:block;height:26px;width:auto}
    @media (max-width:900px){.gdh-auth-top .m-brand{display:block}}
    @media (max-width:380px){.gdh-auth-body{width:calc(100% - 24px);padding:24px 18px 20px}}
    @media (prefers-reduced-motion:reduce){.gdh-auth *{transition:none!important}}
</style>
