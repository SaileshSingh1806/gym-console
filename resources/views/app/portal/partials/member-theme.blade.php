@php
    $memberThemeTenant = $memberThemeTenant ?? ($tenant ?? \App\Services\TenantContext::getTenant() ?? auth()->user()?->tenant);
    $armourMember = auth()->user()?->isMember() && in_array(
        preg_replace('/[^a-z0-9]/', '', strtolower((string) $memberThemeTenant?->name)),
        ['armour247gym', 'armourgym247'], true
    );
    $memberAccent = $armourMember ? '#D50920' : $memberThemeTenant?->settings['member_accent_color'] ?? '#F5A524';
    if (!is_string($memberAccent) || !preg_match('/^#[0-9a-fA-F]{6}$/D', $memberAccent)) $memberAccent = '#F5A524';
    $memberRgb = [hexdec(substr($memberAccent,1,2)), hexdec(substr($memberAccent,3,2)), hexdec(substr($memberAccent,5,2))];
    $linear = static fn ($v) => ($v / 255 <= 0.04045) ? $v / 255 / 12.92 : (($v / 255 + 0.055) / 1.055) ** 2.4;
    $luma = static fn ($rgb) => 0.2126 * $linear($rgb[0]) + 0.7152 * $linear($rgb[1]) + 0.0722 * $linear($rgb[2]);
    $memberOnAccent = $luma($memberRgb) > 0.179 ? '#000000' : '#FFFFFF';
    $contrastAccent = static function ($rgb, $bg, $target) use ($luma) {
        $bgLum = $luma($bg);
        for ($i = 0; $i <= 20; $i++) {
            $mix = array_map(fn ($v) => (int) round($v + ($target - $v) * $i / 20), $rgb);
            $lum = $luma($mix);
            if ((max($lum, $bgLum) + .05) / (min($lum, $bgLum) + .05) >= 4.5) return implode(' ', $mix);
        }
        return $target === 255 ? '255 255 255' : '0 0 0';
    };
    $darkAccent = $contrastAccent($memberRgb, [38,40,45], 255);
    $lightAccent = $contrastAccent($memberRgb, [235,238,242], 0);
@endphp
<script>
    window.__THEME_STORAGE_KEY__ = 'member_portal';
    window.__SAVED_THEME__ = {mode:'system'};
    (() => {
        const preference = window.matchMedia('(prefers-color-scheme: dark)');
        const apply = () => {
            const dark = @js($armourMember) || preference.matches;
            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.classList.toggle('light', !dark);
            document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
            const meta = document.querySelector('meta[name="theme-color"]');
            if (meta) meta.content = dark ? '#0D0E10' : '#F4F6F8';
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
    .member-app-shell {
        --member-brand: {{ implode(' ', $memberRgb) }};
        --member-accent-fg: {{ $armourMember ? '255 63 78' : $darkAccent }};
        --member-on-accent: {{ $memberOnAccent }};
        --member-canvas: {{ $armourMember ? '6 6 7' : '13 14 16' }};
        --member-surface: {{ $armourMember ? '27 27 29' : '20 21 24' }};
        --member-raised: 27 29 33;
        --member-line: 38 40 45;
        --member-fg: 236 237 239;
        --member-muted: 203 213 225;
        --c-accent: var(--member-brand);
        --c-accent-fg: var(--member-accent-fg);
    }
    html.light .member-app-shell {
        --member-accent-fg: {{ $lightAccent }};
        --member-canvas: 244 246 248;
        --member-surface: 255 255 255;
        --member-raised: 235 238 242;
        --member-line: 210 216 224;
        --member-fg: 23 30 43;
        --member-muted: 71 85 105;
    }
    .member-app-shell { background-color: rgb(var(--member-canvas)) !important; color: rgb(var(--member-fg)) !important; }
.member-app-shell [class~="bg-[#0D0E10]"] { background-color: rgb(var(--member-canvas)) !important; }
.member-app-shell [class~="bg-[#141518]"] { background-color: rgb(var(--member-surface)) !important; }
.member-app-shell [class~="bg-[#1B1D21]"],
.member-app-shell [class~="bg-[#26282D]"],
.member-app-shell [class~="bg-[#12151C]"],
.member-app-shell [class~="bg-[#1A1E26]"],
.member-app-shell [class~="bg-[#13161C]"],
.member-app-shell [class~="bg-[#0d1017]"],
.member-app-shell [class~="bg-[#202124]"],
.member-app-shell [class~="bg-neutral-800"],
.member-app-shell [class~="bg-neutral-900"],
.member-app-shell [class~="bg-neutral-950"] { background-color: rgb(var(--member-raised)) !important; }
.member-app-shell [class~="border-[#26282D]"],
.member-app-shell [class~="border-[#373A41]"],
.member-app-shell [class~="border-neutral-700"],
.member-app-shell [class~="border-neutral-800"],
.member-app-shell [class~="border-slate-700"] { border-color: rgb(var(--member-line)) !important; }
.member-app-shell [class~="text-white"],
.member-app-shell [class~="text-[#ECEDEF]"] { color: rgb(var(--member-fg)) !important; }
.member-app-shell [class~="text-slate-200"],
.member-app-shell [class~="text-slate-300"],
.member-app-shell [class~="text-slate-400"],
.member-app-shell [class~="text-neutral-300"],
.member-app-shell [class~="text-neutral-400"] { color: rgb(var(--member-muted)) !important; }
.member-app-shell [class~="text-[#F5A524]"] { color: rgb(var(--member-accent-fg)) !important; }
.member-app-shell [class~="bg-[#F5A524]"] { background-color: rgb(var(--member-brand)) !important; }
.member-app-shell [class~="border-[#F5A524]"] { border-color: rgb(var(--member-brand)) !important; }
.member-app-shell [class~="bg-[#0D0E10]/50"] { background-color: rgb(var(--member-canvas) / 0.5) !important; }
.member-app-shell [class~="bg-[#0D0E10]/60"] { background-color: rgb(var(--member-canvas) / 0.6) !important; }
.member-app-shell [class~="bg-[#0D0E10]/70"] { background-color: rgb(var(--member-canvas) / 0.7) !important; }
.member-app-shell [class~="bg-[#0D0E10]/75"] { background-color: rgb(var(--member-canvas) / 0.75) !important; }
.member-app-shell [class~="bg-[#0D0E10]/80"] { background-color: rgb(var(--member-canvas) / 0.8) !important; }
.member-app-shell [class~="bg-[#0D0E10]/85"] { background-color: rgb(var(--member-canvas) / 0.85) !important; }
.member-app-shell [class~="bg-[#0D0E10]/90"] { background-color: rgb(var(--member-canvas) / 0.9) !important; }
.member-app-shell [class~="bg-[#141518]/50"] { background-color: rgb(var(--member-surface) / 0.5) !important; }
.member-app-shell [class~="border-[#26282D]/80"] { border-color: rgb(var(--member-line) / 0.8) !important; }
.member-app-shell [class~="border-[#26282D]/90"] { border-color: rgb(var(--member-line) / 0.9) !important; }
.member-app-shell [class~="bg-[#F5A524]/5"] { background-color: rgb(var(--member-brand) / 0.05) !important; }
.member-app-shell [class~="bg-[#F5A524]/10"] { background-color: rgb(var(--member-brand) / 0.1) !important; }
.member-app-shell [class~="bg-[#F5A524]/15"] { background-color: rgb(var(--member-brand) / 0.15) !important; }
.member-app-shell [class~="bg-[#F5A524]/20"] { background-color: rgb(var(--member-brand) / 0.2) !important; }
.member-app-shell [class~="border-[#F5A524]/20"] { border-color: rgb(var(--member-brand) / 0.2) !important; }
.member-app-shell [class~="border-[#F5A524]/25"] { border-color: rgb(var(--member-brand) / 0.25) !important; }
.member-app-shell [class~="border-[#F5A524]/30"] { border-color: rgb(var(--member-brand) / 0.3) !important; }
.member-app-shell [class~="border-[#F5A524]/35"] { border-color: rgb(var(--member-brand) / 0.35) !important; }
.member-app-shell [class~="border-[#F5A524]/40"] { border-color: rgb(var(--member-brand) / 0.4) !important; }
.member-app-shell [class~="border-[#F5A524]/50"] { border-color: rgb(var(--member-brand) / 0.5) !important; }
.member-app-shell [class~="bg-[#F5A524]"][class~="text-neutral-950"] { color: var(--member-on-accent) !important; }
.member-app-shell [class~="hover:bg-[#E09414]"]:hover, .member-app-shell [class~="hover:bg-[#F5A524]"]:hover { background-color: rgb(var(--member-brand)) !important; filter: brightness(.92); }
.member-app-shell [class~="hover:text-white"]:hover { color: rgb(var(--member-fg)) !important; }
.member-app-shell [class~="hover:bg-neutral-800"]:hover, .member-app-shell [class~="hover:bg-neutral-700"]:hover, .member-app-shell [class~="hover:bg-slate-700"]:hover { background-color: rgb(var(--member-raised)) !important; }
.member-app-shell [class~="divide-neutral-800"] > :not([hidden]) ~ :not([hidden]) { border-color: rgb(var(--member-line)) !important; }
.member-app-shell [class~="ring-[#F5A524]"] { --tw-ring-color: rgb(var(--member-brand)) !important; }
.member-app-shell [class~="ring-[#F5A524]/25"] { --tw-ring-color: rgb(var(--member-brand) / .25) !important; }
.member-app-shell [class~="focus:border-[#F5A524]"]:focus { border-color: rgb(var(--member-brand)) !important; }
.member-app-shell [class~="focus:ring-[#F5A524]"]:focus { --tw-ring-color: rgb(var(--member-brand)) !important; }
.member-app-shell .member-portal button:focus-visible { outline-color: rgb(var(--member-accent-fg)) !important; }
html.light .member-app-shell [class~="text-emerald-400"] { color: #047857 !important; }
html.light .member-app-shell [class~="text-red-400"] { color: #b91c1c !important; }
html.light .member-app-shell [class~="text-amber-300"], html.light .member-app-shell [class~="text-amber-400"] { color: #92400e !important; }

/* Shared screen rhythm; scoped to the redesigned member portal. */
.member-app-shell .member-screen { min-width: 0; }
.member-app-shell .member-screen > h1 { font-size: 1.5rem; line-height: 1.25; letter-spacing: -.025em; }
.member-app-shell .member-screen :is(section, article, details, div)[class~="bg-[#141518]"][class~="border"] { border-radius: 14px; }
.member-app-shell .member-segment > :is(button,a) { font-size: .875rem; font-weight: 600; min-width: 0; border-radius: 10px; }
.member-app-shell .member-screen :is(h1,h2,h3,p) { overflow-wrap: anywhere; }
.member-app-shell .member-screen :is(button,a,summary):focus-visible { outline: 2px solid rgb(var(--member-accent-fg)); outline-offset: 2px; }
.member-app-shell [class~="group-hover:text-[#F5A524]"] { transition: color .15s ease; }
.member-app-shell .group:hover [class~="group-hover:text-[#F5A524]"] { color: rgb(var(--member-accent-fg)) !important; }
.member-app-shell [class~="hover:border-[#F5A524]/40"]:hover { border-color: rgb(var(--member-brand) / .4) !important; }
.member-app-shell [class~="shadow-[#F5A524]/20"] { --tw-shadow-color: rgb(var(--member-brand) / .2); }
.member-app-shell [class~="bg-black/60"], .member-app-shell [class~="bg-black/85"] { color-scheme: dark; }
html.light .member-app-shell [class~="bg-white/5"], html.light .member-app-shell [class~="bg-white/10"] { background-color: rgb(var(--member-raised)) !important; }
html.light .member-app-shell [class~="border-white/10"] { border-color: rgb(var(--member-line)) !important; }
html.light .member-app-shell [class~="text-emerald-300"], html.light .member-app-shell [class~="text-emerald-500"] { color: #047857 !important; }
html.light .member-app-shell [class~="text-rose-300"], html.light .member-app-shell [class~="text-rose-400"] { color: #be123c !important; }
html.light .member-app-shell [class~="text-yellow-400"] { color: #854d0e !important; }
html.light .member-app-shell [class~="bg-slate-700/50"] { background-color: rgb(var(--member-raised)) !important; }
@media (max-width: 380px) {
    .member-app-shell .member-screen > h1 { font-size: 1.375rem; }
    .member-app-shell .member-segment > :is(button,a) { font-size: .8125rem; }
}

/* Semantic portal tokens: shared palette, no literal colours in screen markup. */
.member-app-shell [class~="focus-within:member-border-brand-60"]:focus-within { border-color: rgb(var(--member-brand) / 0.6) !important; }
.member-app-shell [class~="focus:member-border-brand"]:focus { border-color: rgb(var(--member-brand)) !important; }
.member-app-shell [class~="focus:member-ring-brand"]:focus { --tw-ring-color: rgb(var(--member-brand)) !important; }
.member-app-shell .group:hover [class~="group-hover:member-text-accent"] { color: rgb(var(--member-accent-fg)) !important; }
.member-app-shell [class~="hover:member-bg-brand-hover"]:hover { background-color: rgb(var(--member-brand)) !important; filter: brightness(.92); }
.member-app-shell [class~="hover:member-bg-raised"]:hover { background-color: rgb(var(--member-raised)) !important; }
.member-app-shell [class~="hover:member-border-brand"]:hover { border-color: rgb(var(--member-brand)) !important; }
.member-app-shell [class~="hover:member-border-brand-30"]:hover { border-color: rgb(var(--member-brand) / 0.3) !important; }
.member-app-shell [class~="hover:member-border-brand-40"]:hover { border-color: rgb(var(--member-brand) / 0.4) !important; }
.member-app-shell [class~="hover:member-border-brand-50"]:hover { border-color: rgb(var(--member-brand) / 0.5) !important; }
.member-app-shell [class~="hover:member-border-line"]:hover { border-color: rgb(var(--member-line)) !important; }
.member-app-shell [class~="hover:member-text-fg"]:hover { color: rgb(var(--member-fg)) !important; }
.member-app-shell [class~="hover:member-text-on-brand"]:hover { color: var(--member-on-accent) !important; }
.member-app-shell [class~="member-bg-brand"] { background-color: rgb(var(--member-brand)) !important; }
.member-app-shell [class~="member-bg-brand-10"] { background-color: rgb(var(--member-brand) / 0.1) !important; }
.member-app-shell [class~="member-bg-brand-15"] { background-color: rgb(var(--member-brand) / 0.15) !important; }
.member-app-shell [class~="member-bg-brand-20"] { background-color: rgb(var(--member-brand) / 0.2) !important; }
.member-app-shell [class~="member-bg-brand-5"] { background-color: rgb(var(--member-brand) / 0.05) !important; }
.member-app-shell [class~="member-bg-canvas"] { background-color: rgb(var(--member-canvas)) !important; }
.member-app-shell [class~="member-bg-canvas-50"] { background-color: rgb(var(--member-canvas) / 0.5) !important; }
.member-app-shell [class~="member-bg-canvas-60"] { background-color: rgb(var(--member-canvas) / 0.6) !important; }
.member-app-shell [class~="member-bg-canvas-70"] { background-color: rgb(var(--member-canvas) / 0.7) !important; }
.member-app-shell [class~="member-bg-canvas-75"] { background-color: rgb(var(--member-canvas) / 0.75) !important; }
.member-app-shell [class~="member-bg-canvas-80"] { background-color: rgb(var(--member-canvas) / 0.8) !important; }
.member-app-shell [class~="member-bg-canvas-85"] { background-color: rgb(var(--member-canvas) / 0.85) !important; }
.member-app-shell [class~="member-bg-canvas-90"] { background-color: rgb(var(--member-canvas) / 0.9) !important; }
.member-app-shell [class~="member-bg-raised"] { background-color: rgb(var(--member-raised)) !important; }
.member-app-shell [class~="member-bg-raised-10"] { background-color: rgb(var(--member-raised) / 0.1) !important; }
.member-app-shell [class~="member-bg-raised-5"] { background-color: rgb(var(--member-raised) / 0.05) !important; }
.member-app-shell [class~="member-bg-raised-50"] { background-color: rgb(var(--member-raised) / 0.5) !important; }
.member-app-shell [class~="member-bg-raised-80"] { background-color: rgb(var(--member-raised) / 0.8) !important; }
.member-app-shell [class~="member-bg-surface"] { background-color: rgb(var(--member-surface)) !important; }
.member-app-shell [class~="member-bg-surface-50"] { background-color: rgb(var(--member-surface) / 0.5) !important; }
.member-app-shell [class~="member-border-brand"] { border-color: rgb(var(--member-brand)) !important; }
.member-app-shell [class~="member-border-brand-20"] { border-color: rgb(var(--member-brand) / 0.2) !important; }
.member-app-shell [class~="member-border-brand-25"] { border-color: rgb(var(--member-brand) / 0.25) !important; }
.member-app-shell [class~="member-border-brand-30"] { border-color: rgb(var(--member-brand) / 0.3) !important; }
.member-app-shell [class~="member-border-brand-35"] { border-color: rgb(var(--member-brand) / 0.35) !important; }
.member-app-shell [class~="member-border-brand-40"] { border-color: rgb(var(--member-brand) / 0.4) !important; }
.member-app-shell [class~="member-border-brand-50"] { border-color: rgb(var(--member-brand) / 0.5) !important; }
.member-app-shell [class~="member-border-line"] { border-color: rgb(var(--member-line)) !important; }
.member-app-shell [class~="member-border-line-10"] { border-color: rgb(var(--member-line) / 0.1) !important; }
.member-app-shell [class~="member-border-line-40"] { border-color: rgb(var(--member-line) / 0.4) !important; }
.member-app-shell [class~="member-border-line-80"] { border-color: rgb(var(--member-line) / 0.8) !important; }
.member-app-shell [class~="member-border-line-90"] { border-color: rgb(var(--member-line) / 0.9) !important; }
.member-app-shell [class~="member-divide-line"] > :not([hidden]) ~ :not([hidden]) { border-color: rgb(var(--member-line)) !important; }
.member-app-shell [class~="member-ring-brand"] { --tw-ring-color: rgb(var(--member-brand)) !important; }
.member-app-shell [class~="member-ring-brand-25"] { --tw-ring-color: rgb(var(--member-brand) / 0.25) !important; }
.member-app-shell [class~="member-ring-surface"] { --tw-ring-color: rgb(var(--member-surface)) !important; }
.member-app-shell [class~="member-text-accent"] { color: rgb(var(--member-accent-fg)) !important; }
.member-app-shell [class~="member-text-fg"] { color: rgb(var(--member-fg)) !important; }
.member-app-shell [class~="member-text-muted"] { color: rgb(var(--member-muted)) !important; }
.member-app-shell [class~="member-text-on-brand"] { color: var(--member-on-accent) !important; }
.member-app-shell [class~="placeholder:member-text-muted"]::placeholder { color: rgb(var(--member-muted)) !important; }
.member-app-shell .member-screen :is(section,article,details,div).member-bg-surface.border { border-radius: 14px; }
.member-app-shell [role="dialog"]:focus { outline: none; }
.member-app-shell :is(button,a,summary,input,select,textarea):focus-visible { outline: 2px solid rgb(var(--member-accent-fg)); outline-offset: 2px; }
.member-app-shell [class~="member-border-top-brand"] { border-top-color: rgb(var(--member-brand)) !important; }
</style>
