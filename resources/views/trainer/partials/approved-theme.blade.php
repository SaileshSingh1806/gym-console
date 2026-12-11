@php
    $trainerAccent = $trainerThemeTenant?->settings['member_accent_color'] ?? '#F5A524';
    if (!is_string($trainerAccent) || !preg_match('/^#[0-9a-fA-F]{6}$/D', $trainerAccent)) $trainerAccent = '#F5A524';
    $trainerRgb = [hexdec(substr($trainerAccent,1,2)), hexdec(substr($trainerAccent,3,2)), hexdec(substr($trainerAccent,5,2))];
    $linear = static fn ($v) => ($v / 255 <= 0.04045) ? $v / 255 / 12.92 : (($v / 255 + 0.055) / 1.055) ** 2.4;
    $luma = static fn ($rgb) => 0.2126 * $linear($rgb[0]) + 0.7152 * $linear($rgb[1]) + 0.0722 * $linear($rgb[2]);
    $trainerOnAccent = $luma($trainerRgb) > 0.179 ? '#000000' : '#FFFFFF';
    $contrastAccent = static function ($rgb, $bg, $target) use ($luma) {
        $bgLum = $luma($bg);
        for ($i = 0; $i <= 20; $i++) {
            $mix = array_map(fn ($v) => (int) round($v + ($target - $v) * $i / 20), $rgb);
            $lum = $luma($mix);
            if ((max($lum, $bgLum) + .05) / (min($lum, $bgLum) + .05) >= 4.5) return implode(' ', $mix);
        }
        return $target === 255 ? '255 255 255' : '0 0 0';
    };
    $darkAccent = $contrastAccent($trainerRgb, [38,40,45], 255);
    $lightAccent = $contrastAccent($trainerRgb, [235,238,242], 0);
@endphp
<script>
    window.__THEME_STORAGE_KEY__ = 'trainer_portal';
    window.__SAVED_THEME__ = {mode:'system'};
    (() => {
        const preference = window.matchMedia('(prefers-color-scheme: dark)');
        const apply = () => {
            document.documentElement.classList.toggle('dark', preference.matches);
            document.documentElement.classList.toggle('light', !preference.matches);
            document.documentElement.style.colorScheme = preference.matches ? 'dark' : 'light';
            const meta = document.querySelector('meta[name="theme-color"]');
            if (meta) meta.content = preference.matches ? '#0D0E10' : '#F4F6F8';
        };
        apply();
        document.addEventListener('DOMContentLoaded', apply, {once:true});
        if (preference.addEventListener) preference.addEventListener('change', apply);
        else if (preference.addListener) preference.addListener(apply);
    })();
</script>
<style>
    html { background: #0D0E10; }
    html.light { background: #F4F6F8; }
    .trainer-app-shell {
        --trainer-brand: {{ implode(' ', $trainerRgb) }};
        --trainer-accent-fg: {{ $darkAccent }};
        --trainer-on-accent: {{ $trainerOnAccent }};
        --trainer-canvas: 13 14 16;
        --trainer-surface: 20 21 24;
        --trainer-raised: 27 29 33;
        --trainer-line: 38 40 45;
        --trainer-fg: 236 237 239;
        --trainer-muted: 203 213 225;
        --c-accent: var(--trainer-brand);
        --c-accent-fg: var(--trainer-accent-fg);
    }
    html.light .trainer-app-shell {
        --trainer-accent-fg: {{ $lightAccent }};
        --trainer-canvas: 244 246 248;
        --trainer-surface: 255 255 255;
        --trainer-raised: 235 238 242;
        --trainer-line: 210 216 224;
        --trainer-fg: 23 30 43;
        --trainer-muted: 71 85 105;
    }
    .trainer-app-shell { background-color: rgb(var(--trainer-canvas)) !important; color: rgb(var(--trainer-fg)) !important; }
.trainer-app-shell [class~="bg-[#0D0E10]"] { background-color: rgb(var(--trainer-canvas)) !important; }
.trainer-app-shell [class~="bg-[#141518]"] { background-color: rgb(var(--trainer-surface)) !important; }
.trainer-app-shell [class~="bg-[#1B1D21]"],
.trainer-app-shell [class~="bg-[#26282D]"],
.trainer-app-shell [class~="bg-[#12151C]"],
.trainer-app-shell [class~="bg-[#1A1E26]"],
.trainer-app-shell [class~="bg-[#13161C]"],
.trainer-app-shell [class~="bg-[#0d1017]"],
.trainer-app-shell [class~="bg-[#202124]"],
.trainer-app-shell [class~="bg-neutral-800"],
.trainer-app-shell [class~="bg-neutral-900"],
.trainer-app-shell [class~="bg-neutral-950"] { background-color: rgb(var(--trainer-raised)) !important; }
.trainer-app-shell [class~="border-[#26282D]"],
.trainer-app-shell [class~="border-[#373A41]"],
.trainer-app-shell [class~="border-neutral-700"],
.trainer-app-shell [class~="border-neutral-800"],
.trainer-app-shell [class~="border-slate-700"] { border-color: rgb(var(--trainer-line)) !important; }
.trainer-app-shell [class~="text-white"],
.trainer-app-shell [class~="text-[#ECEDEF]"] { color: rgb(var(--trainer-fg)) !important; }
.trainer-app-shell [class~="text-slate-200"],
.trainer-app-shell [class~="text-slate-300"],
.trainer-app-shell [class~="text-slate-400"],
.trainer-app-shell [class~="text-neutral-300"],
.trainer-app-shell [class~="text-neutral-400"] { color: rgb(var(--trainer-muted)) !important; }
.trainer-app-shell [class~="text-[#F5A524]"] { color: rgb(var(--trainer-accent-fg)) !important; }
.trainer-app-shell [class~="bg-[#F5A524]"] { background-color: rgb(var(--trainer-brand)) !important; }
.trainer-app-shell [class~="border-[#F5A524]"] { border-color: rgb(var(--trainer-brand)) !important; }
.trainer-app-shell [class~="bg-[#0D0E10]/50"] { background-color: rgb(var(--trainer-canvas) / 0.5) !important; }
.trainer-app-shell [class~="bg-[#0D0E10]/60"] { background-color: rgb(var(--trainer-canvas) / 0.6) !important; }
.trainer-app-shell [class~="bg-[#0D0E10]/70"] { background-color: rgb(var(--trainer-canvas) / 0.7) !important; }
.trainer-app-shell [class~="bg-[#0D0E10]/75"] { background-color: rgb(var(--trainer-canvas) / 0.75) !important; }
.trainer-app-shell [class~="bg-[#0D0E10]/80"] { background-color: rgb(var(--trainer-canvas) / 0.8) !important; }
.trainer-app-shell [class~="bg-[#0D0E10]/85"] { background-color: rgb(var(--trainer-canvas) / 0.85) !important; }
.trainer-app-shell [class~="bg-[#0D0E10]/90"] { background-color: rgb(var(--trainer-canvas) / 0.9) !important; }
.trainer-app-shell [class~="bg-[#141518]/50"] { background-color: rgb(var(--trainer-surface) / 0.5) !important; }
.trainer-app-shell [class~="border-[#26282D]/80"] { border-color: rgb(var(--trainer-line) / 0.8) !important; }
.trainer-app-shell [class~="border-[#26282D]/90"] { border-color: rgb(var(--trainer-line) / 0.9) !important; }
.trainer-app-shell [class~="bg-[#F5A524]/5"] { background-color: rgb(var(--trainer-brand) / 0.05) !important; }
.trainer-app-shell [class~="bg-[#F5A524]/10"] { background-color: rgb(var(--trainer-brand) / 0.1) !important; }
.trainer-app-shell [class~="bg-[#F5A524]/15"] { background-color: rgb(var(--trainer-brand) / 0.15) !important; }
.trainer-app-shell [class~="bg-[#F5A524]/20"] { background-color: rgb(var(--trainer-brand) / 0.2) !important; }
.trainer-app-shell [class~="border-[#F5A524]/20"] { border-color: rgb(var(--trainer-brand) / 0.2) !important; }
.trainer-app-shell [class~="border-[#F5A524]/25"] { border-color: rgb(var(--trainer-brand) / 0.25) !important; }
.trainer-app-shell [class~="border-[#F5A524]/30"] { border-color: rgb(var(--trainer-brand) / 0.3) !important; }
.trainer-app-shell [class~="border-[#F5A524]/35"] { border-color: rgb(var(--trainer-brand) / 0.35) !important; }
.trainer-app-shell [class~="border-[#F5A524]/40"] { border-color: rgb(var(--trainer-brand) / 0.4) !important; }
.trainer-app-shell [class~="border-[#F5A524]/50"] { border-color: rgb(var(--trainer-brand) / 0.5) !important; }
.trainer-app-shell [class~="bg-[#F5A524]"][class~="text-neutral-950"] { color: var(--trainer-on-accent) !important; }
.trainer-app-shell [class~="hover:bg-[#E09414]"]:hover, .trainer-app-shell [class~="hover:bg-[#F5A524]"]:hover { background-color: rgb(var(--trainer-brand)) !important; filter: brightness(.92); }
.trainer-app-shell [class~="hover:text-white"]:hover { color: rgb(var(--trainer-fg)) !important; }
.trainer-app-shell [class~="hover:bg-neutral-800"]:hover, .trainer-app-shell [class~="hover:bg-neutral-700"]:hover, .trainer-app-shell [class~="hover:bg-slate-700"]:hover { background-color: rgb(var(--trainer-raised)) !important; }
.trainer-app-shell [class~="divide-neutral-800"] > :not([hidden]) ~ :not([hidden]) { border-color: rgb(var(--trainer-line)) !important; }
.trainer-app-shell [class~="ring-[#F5A524]"] { --tw-ring-color: rgb(var(--trainer-brand)) !important; }
.trainer-app-shell [class~="ring-[#F5A524]/25"] { --tw-ring-color: rgb(var(--trainer-brand) / .25) !important; }
.trainer-app-shell [class~="focus:border-[#F5A524]"]:focus { border-color: rgb(var(--trainer-brand)) !important; }
.trainer-app-shell [class~="focus:ring-[#F5A524]"]:focus { --tw-ring-color: rgb(var(--trainer-brand)) !important; }
.trainer-app-shell .member-portal button:focus-visible { outline-color: rgb(var(--trainer-accent-fg)) !important; }
html.light .trainer-app-shell [class~="text-emerald-400"] { color: #047857 !important; }
html.light .trainer-app-shell [class~="text-red-400"] { color: #b91c1c !important; }
html.light .trainer-app-shell [class~="text-amber-300"], html.light .trainer-app-shell [class~="text-amber-400"] { color: #92400e !important; }

/* Shared screen rhythm; scoped to the redesigned member portal. */
.trainer-app-shell .trainer-portal { min-width: 0; }
.trainer-app-shell .trainer-portal > h1 { font-size: 1.5rem; line-height: 1.25; letter-spacing: -.025em; }
.trainer-app-shell .trainer-portal :is(section, article, details, div)[class~="bg-[#141518]"][class~="border"] { border-radius: 14px; }
.trainer-app-shell .member-segment > :is(button,a) { font-size: .875rem; font-weight: 600; min-width: 0; border-radius: 10px; }
.trainer-app-shell .trainer-portal :is(h1,h2,h3,p) { overflow-wrap: anywhere; }
.trainer-app-shell .trainer-portal :is(button,a,summary):focus-visible { outline: 2px solid rgb(var(--trainer-accent-fg)); outline-offset: 2px; }
.trainer-app-shell [class~="group-hover:text-[#F5A524]"] { transition: color .15s ease; }
.trainer-app-shell .group:hover [class~="group-hover:text-[#F5A524]"] { color: rgb(var(--trainer-accent-fg)) !important; }
.trainer-app-shell [class~="hover:border-[#F5A524]/40"]:hover { border-color: rgb(var(--trainer-brand) / .4) !important; }
.trainer-app-shell [class~="shadow-[#F5A524]/20"] { --tw-shadow-color: rgb(var(--trainer-brand) / .2); }
.trainer-app-shell [class~="bg-black/60"], .trainer-app-shell [class~="bg-black/85"] { color-scheme: dark; }
html.light .trainer-app-shell [class~="bg-white/5"], html.light .trainer-app-shell [class~="bg-white/10"] { background-color: rgb(var(--trainer-raised)) !important; }
html.light .trainer-app-shell [class~="border-white/10"] { border-color: rgb(var(--trainer-line)) !important; }
html.light .trainer-app-shell [class~="text-emerald-300"], html.light .trainer-app-shell [class~="text-emerald-500"] { color: #047857 !important; }
html.light .trainer-app-shell [class~="text-rose-300"], html.light .trainer-app-shell [class~="text-rose-400"] { color: #be123c !important; }
html.light .trainer-app-shell [class~="text-yellow-400"] { color: #854d0e !important; }
html.light .trainer-app-shell [class~="bg-slate-700/50"] { background-color: rgb(var(--trainer-raised)) !important; }
@media (max-width: 380px) {
    .trainer-app-shell .trainer-portal > h1 { font-size: 1.375rem; }
    .trainer-app-shell .member-segment > :is(button,a) { font-size: .8125rem; }
}

/* Semantic portal tokens: shared palette, no literal colours in screen markup. */
.trainer-app-shell [class~="focus-within:trainer-border-brand-60"]:focus-within { border-color: rgb(var(--trainer-brand) / 0.6) !important; }
.trainer-app-shell [class~="focus:trainer-border-brand"]:focus { border-color: rgb(var(--trainer-brand)) !important; }
.trainer-app-shell [class~="focus:trainer-ring-brand"]:focus { --tw-ring-color: rgb(var(--trainer-brand)) !important; }
.trainer-app-shell .group:hover [class~="group-hover:trainer-text-accent"] { color: rgb(var(--trainer-accent-fg)) !important; }
.trainer-app-shell [class~="hover:trainer-bg-brand-hover"]:hover { background-color: rgb(var(--trainer-brand)) !important; filter: brightness(.92); }
.trainer-app-shell [class~="hover:trainer-bg-raised"]:hover { background-color: rgb(var(--trainer-raised)) !important; }
.trainer-app-shell [class~="hover:trainer-border-brand"]:hover { border-color: rgb(var(--trainer-brand)) !important; }
.trainer-app-shell [class~="hover:trainer-border-brand-30"]:hover { border-color: rgb(var(--trainer-brand) / 0.3) !important; }
.trainer-app-shell [class~="hover:trainer-border-brand-40"]:hover { border-color: rgb(var(--trainer-brand) / 0.4) !important; }
.trainer-app-shell [class~="hover:trainer-border-brand-50"]:hover { border-color: rgb(var(--trainer-brand) / 0.5) !important; }
.trainer-app-shell [class~="hover:trainer-border-line"]:hover { border-color: rgb(var(--trainer-line)) !important; }
.trainer-app-shell [class~="hover:trainer-text-fg"]:hover { color: rgb(var(--trainer-fg)) !important; }
.trainer-app-shell [class~="hover:trainer-text-on-brand"]:hover { color: var(--trainer-on-accent) !important; }
.trainer-app-shell [class~="trainer-bg-brand"] { background-color: rgb(var(--trainer-brand)) !important; }
.trainer-app-shell [class~="trainer-bg-brand-10"] { background-color: rgb(var(--trainer-brand) / 0.1) !important; }
.trainer-app-shell [class~="trainer-bg-brand-15"] { background-color: rgb(var(--trainer-brand) / 0.15) !important; }
.trainer-app-shell [class~="trainer-bg-brand-20"] { background-color: rgb(var(--trainer-brand) / 0.2) !important; }
.trainer-app-shell [class~="trainer-bg-brand-5"] { background-color: rgb(var(--trainer-brand) / 0.05) !important; }
.trainer-app-shell [class~="trainer-bg-canvas"] { background-color: rgb(var(--trainer-canvas)) !important; }
.trainer-app-shell [class~="trainer-bg-canvas-50"] { background-color: rgb(var(--trainer-canvas) / 0.5) !important; }
.trainer-app-shell [class~="trainer-bg-canvas-60"] { background-color: rgb(var(--trainer-canvas) / 0.6) !important; }
.trainer-app-shell [class~="trainer-bg-canvas-70"] { background-color: rgb(var(--trainer-canvas) / 0.7) !important; }
.trainer-app-shell [class~="trainer-bg-canvas-75"] { background-color: rgb(var(--trainer-canvas) / 0.75) !important; }
.trainer-app-shell [class~="trainer-bg-canvas-80"] { background-color: rgb(var(--trainer-canvas) / 0.8) !important; }
.trainer-app-shell [class~="trainer-bg-canvas-85"] { background-color: rgb(var(--trainer-canvas) / 0.85) !important; }
.trainer-app-shell [class~="trainer-bg-canvas-90"] { background-color: rgb(var(--trainer-canvas) / 0.9) !important; }
.trainer-app-shell [class~="trainer-bg-raised"] { background-color: rgb(var(--trainer-raised)) !important; }
.trainer-app-shell [class~="trainer-bg-raised-10"] { background-color: rgb(var(--trainer-raised) / 0.1) !important; }
.trainer-app-shell [class~="trainer-bg-raised-5"] { background-color: rgb(var(--trainer-raised) / 0.05) !important; }
.trainer-app-shell [class~="trainer-bg-raised-50"] { background-color: rgb(var(--trainer-raised) / 0.5) !important; }
.trainer-app-shell [class~="trainer-bg-raised-80"] { background-color: rgb(var(--trainer-raised) / 0.8) !important; }
.trainer-app-shell [class~="trainer-bg-surface"] { background-color: rgb(var(--trainer-surface)) !important; }
.trainer-app-shell [class~="trainer-bg-surface-50"] { background-color: rgb(var(--trainer-surface) / 0.5) !important; }
.trainer-app-shell [class~="trainer-border-brand"] { border-color: rgb(var(--trainer-brand)) !important; }
.trainer-app-shell [class~="trainer-border-brand-20"] { border-color: rgb(var(--trainer-brand) / 0.2) !important; }
.trainer-app-shell [class~="trainer-border-brand-25"] { border-color: rgb(var(--trainer-brand) / 0.25) !important; }
.trainer-app-shell [class~="trainer-border-brand-30"] { border-color: rgb(var(--trainer-brand) / 0.3) !important; }
.trainer-app-shell [class~="trainer-border-brand-35"] { border-color: rgb(var(--trainer-brand) / 0.35) !important; }
.trainer-app-shell [class~="trainer-border-brand-40"] { border-color: rgb(var(--trainer-brand) / 0.4) !important; }
.trainer-app-shell [class~="trainer-border-brand-50"] { border-color: rgb(var(--trainer-brand) / 0.5) !important; }
.trainer-app-shell [class~="trainer-border-line"] { border-color: rgb(var(--trainer-line)) !important; }
.trainer-app-shell [class~="trainer-border-line-10"] { border-color: rgb(var(--trainer-line) / 0.1) !important; }
.trainer-app-shell [class~="trainer-border-line-40"] { border-color: rgb(var(--trainer-line) / 0.4) !important; }
.trainer-app-shell [class~="trainer-border-line-80"] { border-color: rgb(var(--trainer-line) / 0.8) !important; }
.trainer-app-shell [class~="trainer-border-line-90"] { border-color: rgb(var(--trainer-line) / 0.9) !important; }
.trainer-app-shell [class~="trainer-divide-line"] > :not([hidden]) ~ :not([hidden]) { border-color: rgb(var(--trainer-line)) !important; }
.trainer-app-shell [class~="trainer-ring-brand"] { --tw-ring-color: rgb(var(--trainer-brand)) !important; }
.trainer-app-shell [class~="trainer-ring-brand-25"] { --tw-ring-color: rgb(var(--trainer-brand) / 0.25) !important; }
.trainer-app-shell [class~="trainer-ring-surface"] { --tw-ring-color: rgb(var(--trainer-surface)) !important; }
.trainer-app-shell [class~="trainer-text-accent"] { color: rgb(var(--trainer-accent-fg)) !important; }
.trainer-app-shell [class~="trainer-text-fg"] { color: rgb(var(--trainer-fg)) !important; }
.trainer-app-shell [class~="trainer-text-muted"] { color: rgb(var(--trainer-muted)) !important; }
.trainer-app-shell [class~="trainer-text-on-brand"] { color: var(--trainer-on-accent) !important; }
.trainer-app-shell [class~="placeholder:trainer-text-muted"]::placeholder { color: rgb(var(--trainer-muted)) !important; }
.trainer-app-shell .trainer-portal :is(section,article,details,div).trainer-bg-surface.border { border-radius: 14px; }
.trainer-app-shell [role="dialog"]:focus { outline: none; }
.trainer-app-shell :is(button,a,summary,input,select,textarea):focus-visible { outline: 2px solid rgb(var(--trainer-accent-fg)); outline-offset: 2px; }
.trainer-app-shell [class~="trainer-border-top-brand"] { border-top-color: rgb(var(--trainer-brand)) !important; }
 
.trainer-app-shell .trainer-portal [class~="bg-[#F5A524]"] { color: var(--trainer-on-accent) !important; }
.trainer-app-shell .trainer-portal [class~="bg-[#F5A524]"] svg { color: inherit !important; }
.trainer-app-shell .trainer-portal [class~="hover:bg-[#E09414]"]:hover { background-color: rgb(var(--trainer-brand) / .85) !important; }
.trainer-app-shell .trainer-portal [class~="hover:text-[#F5A524]"]:hover { color: rgb(var(--trainer-accent-fg)) !important; }
.trainer-app-shell .trainer-portal [class~="focus:border-[#F5A524]"]:focus { border-color: rgb(var(--trainer-brand)) !important; }
.trainer-app-shell .trainer-portal [role="dialog"] input:not([type="checkbox"]):not([type="radio"]), .trainer-app-shell .trainer-portal [role="dialog"] select { min-height:44px; font-size:16px; }
.trainer-app-shell .trainer-portal [role="dialog"] { color:rgb(var(--trainer-fg)); }
.trainer-app-shell .trainer-portal [role="dialog"] .measurement-select { min-height:48px; }
.trainer-app-shell .trainer-portal .trainer-qr-code { background:#fff !important; color:#111 !important; }
html.light .trainer-app-shell .trainer-portal [class~="text-emerald-400"],html.light .trainer-app-shell .trainer-portal [class~="text-emerald-300"] { color:#047857 !important; }
html.light .trainer-app-shell .trainer-portal [class~="text-amber-400"],html.light .trainer-app-shell .trainer-portal [class~="text-amber-500"] { color:#92400e !important; }
html.light .trainer-app-shell .trainer-portal [class~="text-rose-400"] { color:#be123c !important; }
html.light .trainer-app-shell .trainer-portal [class~="text-sky-400"],html.light .trainer-app-shell .trainer-portal [class~="text-blue-400"] { color:#1d4ed8 !important; }
html.light .trainer-app-shell .trainer-portal [class~="text-violet-300"] { color:#6d28d9 !important; }

/* Trainer-specific visual hierarchy across all four approved screens. */
.trainer-app-shell .trainer-screen-stack { max-width: 680px; }
.trainer-app-shell .trainer-page-intro h1,
.trainer-app-shell .trainer-screen > h1,
.trainer-app-shell .trainer-screen > div:first-child > h1 { font-size: 1.75rem; line-height: 1.2; font-weight: 650; letter-spacing: -.035em; color: rgb(var(--trainer-fg)); }
.trainer-app-shell .trainer-page-intro p { font-size: .875rem; margin-top: .375rem; color: rgb(var(--trainer-muted)); }
.trainer-app-shell .trainer-hero { background: linear-gradient(145deg, rgb(var(--trainer-brand) / .09), rgb(var(--trainer-surface)) 70%) !important; border-radius: 20px; }
.trainer-app-shell .trainer-screen > :is(div,section,details).border { border-radius: 18px; }
.trainer-app-shell .trainer-metric-grid > div { border-radius: 12px; padding: 12px; }
.trainer-app-shell .trainer-actions > button { min-height: 56px; font-size: .875rem; border-radius: 14px; }
.trainer-app-shell .trainer-summary > div { padding: 4px 6px; min-width: 0; }
.trainer-app-shell .trainer-summary > div + div { border-left: 1px solid rgb(var(--trainer-line)); }
.trainer-app-shell .trainer-client-card { border-radius: 16px; }
.trainer-app-shell .trainer-screen :is(input[type="search"],input[type="text"],input[type="password"]) { min-height: 44px; font-size: 16px; }
.trainer-app-shell .trainer-screen button[aria-pressed="true"] { background-color: rgb(var(--trainer-brand) / .14) !important; color: rgb(var(--trainer-accent-fg)) !important; border-color: rgb(var(--trainer-brand) / .4) !important; }
.trainer-app-shell .trainer-screen .trainer-chart button[aria-pressed="true"] { background-color: rgb(var(--trainer-brand)) !important; color: var(--trainer-on-accent) !important; }
.trainer-app-shell .trainer-screen > h2 { font-size: 1rem; letter-spacing: -.015em; }
.trainer-app-shell .trainer-portal .trainer-qr-code :is(p,span,div) { color: #111; }
html.light .trainer-app-shell .trainer-portal [class~="text-slate-500"] { color: #475569 !important; }
html.light .trainer-app-shell .trainer-portal [class~="text-emerald-400/90"] { color: #047857 !important; }
.trainer-app-shell nav button:focus-visible { outline-color: rgb(var(--trainer-accent-fg)) !important; }
@media (max-width: 640px) {
    .trainer-app-shell .trainer-screen-stack { padding-bottom: 12px; }
    .trainer-app-shell .trainer-screen > :is(div,section,details).border { border-radius: 16px; }
    .trainer-app-shell .trainer-screen .trainer-summary { padding: 12px; }
}
</style>
