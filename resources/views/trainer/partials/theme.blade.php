@php
    $trainerBrandHex = $tenant?->settings['member_accent_color'] ?? '#F5A524';
    if (!is_string($trainerBrandHex) || !preg_match('/^#[0-9a-fA-F]{6}$/D', $trainerBrandHex)) $trainerBrandHex = '#F5A524';
    $trainerRgb = [hexdec(substr($trainerBrandHex,1,2)),hexdec(substr($trainerBrandHex,3,2)),hexdec(substr($trainerBrandHex,5,2))];
    $trainerLinear = static fn ($v) => $v / 255 <= .04045 ? $v / 255 / 12.92 : (($v / 255 + .055) / 1.055) ** 2.4;
    $trainerLuma = static fn ($rgb) => .2126 * $trainerLinear($rgb[0]) + .7152 * $trainerLinear($rgb[1]) + .0722 * $trainerLinear($rgb[2]);
    $trainerContrast = static function ($bg, $target) use ($trainerRgb, $trainerLuma) {
        for ($i=0; $i<=20; $i++) {
            $mix = array_map(fn ($v) => (int) round($v + ($target-$v)*$i/20), $trainerRgb);
            $a=$trainerLuma($mix); $b=$trainerLuma($bg);
            if ((max($a,$b)+.05)/(min($a,$b)+.05)>=4.5) return implode(' ', $mix);
        }
        return $target === 255 ? '255 255 255' : '0 0 0';
    };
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
 apply(); document.addEventListener('DOMContentLoaded', apply, {once:true});
 if (preference.addEventListener) preference.addEventListener('change', apply);
 else if (preference.addListener) preference.addListener(apply);
})();
</script>
<style>
.trainer-app-shell {
 --trainer-brand: {{ implode(' ', $trainerRgb) }};
 --trainer-on-brand: {{ $trainerLuma($trainerRgb) > .179 ? '#000000' : '#FFFFFF' }};
 --trainer-accent: {{ $trainerContrast([38,40,45],255) }};
 --trainer-canvas: 13 14 16; --trainer-surface: 20 21 24; --trainer-raised: 27 29 33; --trainer-line: 38 40 45; --trainer-fg: 236 237 239; --trainer-muted: 203 213 225;
}
html.light .trainer-portal, html:not(.dark) .trainer-app-shell {
 --trainer-accent: {{ $trainerContrast([235,238,242],0) }};
 --trainer-canvas: 244 246 248; --trainer-surface: 255 255 255; --trainer-raised: 235 238 242; --trainer-line: 210 216 224; --trainer-fg: 23 30 43; --trainer-muted: 71 85 105;
}
.trainer-app-shell { background: rgb(var(--trainer-canvas)); color: rgb(var(--trainer-fg)); }
html.dark .trainer-portal [class~="dark:hover:trainer-text-muted"]:hover { color: rgb(var(--trainer-muted)) !important; }
html.dark .trainer-portal [class~="dark:trainer-bg-raised"] { background-color: rgb(var(--trainer-raised)) !important; }
html.dark .trainer-portal [class~="dark:trainer-border-line"] { border-color: rgb(var(--trainer-line)) !important; }
html.dark .trainer-portal [class~="dark:trainer-border-line-60"] { border-color: rgb(var(--trainer-line) / 0.6) !important; }
html.dark .trainer-portal [class~="dark:trainer-text-muted"] { color: rgb(var(--trainer-muted)) !important; }
.trainer-portal [class~="focus:trainer-border-brand"]:focus { border-color: rgb(var(--trainer-brand)) !important; }
.trainer-portal [class~="hover:trainer-bg-brand"]:hover { background-color: rgb(var(--trainer-brand)) !important; }
.trainer-portal [class~="hover:trainer-bg-raised"]:hover { background-color: rgb(var(--trainer-raised)) !important; }
.trainer-portal [class~="hover:trainer-bg-raised-80"]:hover { background-color: rgb(var(--trainer-raised) / 0.8) !important; }
.trainer-portal [class~="hover:trainer-border-brand-40"]:hover { border-color: rgb(var(--trainer-brand) / 0.4) !important; }
.trainer-portal [class~="hover:trainer-border-brand-50"]:hover { border-color: rgb(var(--trainer-brand) / 0.5) !important; }
.trainer-portal [class~="hover:trainer-border-brand-60"]:hover { border-color: rgb(var(--trainer-brand) / 0.6) !important; }
.trainer-portal [class~="hover:trainer-border-line"]:hover { border-color: rgb(var(--trainer-line)) !important; }
.trainer-portal [class~="hover:trainer-text-accent"]:hover { color: rgb(var(--trainer-accent)) !important; }
.trainer-portal [class~="hover:trainer-text-fg"]:hover { color: rgb(var(--trainer-fg)) !important; }
.trainer-portal [class~="hover:trainer-text-muted"]:hover { color: rgb(var(--trainer-muted)) !important; }
.trainer-portal [class~="placeholder:trainer-text-muted"]::placeholder { color: rgb(var(--trainer-muted)) !important; }
.trainer-portal [class~="trainer-bg-brand"] { background-color: rgb(var(--trainer-brand)) !important; }
.trainer-portal [class~="trainer-bg-brand-10"] { background-color: rgb(var(--trainer-brand) / 0.1) !important; }
.trainer-portal [class~="trainer-bg-brand-15"] { background-color: rgb(var(--trainer-brand) / 0.15) !important; }
.trainer-portal [class~="trainer-bg-brand-20"] { background-color: rgb(var(--trainer-brand) / 0.2) !important; }
.trainer-portal [class~="trainer-bg-brand-5"] { background-color: rgb(var(--trainer-brand) / 0.05) !important; }
.trainer-portal [class~="trainer-bg-canvas"] { background-color: rgb(var(--trainer-canvas)) !important; }
.trainer-portal [class~="trainer-bg-canvas-60"] { background-color: rgb(var(--trainer-canvas) / 0.6) !important; }
.trainer-portal [class~="trainer-bg-canvas-70"] { background-color: rgb(var(--trainer-canvas) / 0.7) !important; }
.trainer-portal [class~="trainer-bg-canvas-80"] { background-color: rgb(var(--trainer-canvas) / 0.8) !important; }
.trainer-portal [class~="trainer-bg-canvas-90"] { background-color: rgb(var(--trainer-canvas) / 0.9) !important; }
.trainer-portal [class~="trainer-bg-raised"] { background-color: rgb(var(--trainer-raised)) !important; }
.trainer-portal [class~="trainer-bg-raised-70"] { background-color: rgb(var(--trainer-raised) / 0.7) !important; }
.trainer-portal [class~="trainer-bg-raised-80"] { background-color: rgb(var(--trainer-raised) / 0.8) !important; }
.trainer-portal [class~="trainer-bg-raised-90"] { background-color: rgb(var(--trainer-raised) / 0.9) !important; }
.trainer-portal [class~="trainer-bg-surface"] { background-color: rgb(var(--trainer-surface)) !important; }
.trainer-portal [class~="trainer-bg-surface-95"] { background-color: rgb(var(--trainer-surface) / 0.95) !important; }
.trainer-portal [class~="trainer-border-brand"] { border-color: rgb(var(--trainer-brand)) !important; }
.trainer-portal [class~="trainer-border-brand-20"] { border-color: rgb(var(--trainer-brand) / 0.2) !important; }
.trainer-portal [class~="trainer-border-brand-25"] { border-color: rgb(var(--trainer-brand) / 0.25) !important; }
.trainer-portal [class~="trainer-border-brand-30"] { border-color: rgb(var(--trainer-brand) / 0.3) !important; }
.trainer-portal [class~="trainer-border-brand-40"] { border-color: rgb(var(--trainer-brand) / 0.4) !important; }
.trainer-portal [class~="trainer-border-line"] { border-color: rgb(var(--trainer-line)) !important; }
.trainer-portal [class~="trainer-border-line-50"] { border-color: rgb(var(--trainer-line) / 0.5) !important; }
.trainer-portal [class~="trainer-border-line-60"] { border-color: rgb(var(--trainer-line) / 0.6) !important; }
.trainer-portal [class~="trainer-border-line-70"] { border-color: rgb(var(--trainer-line) / 0.7) !important; }
.trainer-portal [class~="trainer-text-accent"] { color: rgb(var(--trainer-accent)) !important; }
.trainer-portal [class~="trainer-text-fg"] { color: rgb(var(--trainer-fg)) !important; }
.trainer-portal [class~="trainer-text-muted"] { color: rgb(var(--trainer-muted)) !important; }
.trainer-portal [class~="trainer-text-on-brand"] { color: var(--trainer-on-brand) !important; }
.trainer-portal :is(button,a,input,select,textarea):focus-visible { outline: 2px solid rgb(var(--trainer-accent)); outline-offset: 2px; }

.trainer-app-shell { background: rgb(var(--trainer-canvas)) !important; color: rgb(var(--trainer-fg)) !important; }
.trainer-app-shell [class~="bg-[#0D0E10]"] { background-color: rgb(var(--trainer-canvas)) !important; }
.trainer-app-shell [class~="bg-[#141518]"] { background-color: rgb(var(--trainer-surface)) !important; }
.trainer-app-shell [class~="bg-[#0D0E10]/80"] { background-color: rgb(var(--trainer-canvas) / .8) !important; }
.trainer-app-shell [class~="border-[#26282D]"], .trainer-app-shell [class~="border-neutral-800"] { border-color: rgb(var(--trainer-line)) !important; }
.trainer-app-shell [class~="text-[#ECEDEF]"] { color: rgb(var(--trainer-fg)) !important; }
.trainer-app-shell [class~="text-[#F5A524]"] { color: rgb(var(--trainer-accent)) !important; }
.trainer-app-shell [class~="bg-[#F5A524]"] { background-color: rgb(var(--trainer-brand)) !important; }
.trainer-app-shell [class~="bg-[#F5A524]"][class~="text-neutral-950"] { color: var(--trainer-on-brand) !important; }
.trainer-app-shell [class~="text-neutral-400"], .trainer-app-shell [class~="text-slate-400"] { color: rgb(var(--trainer-muted)) !important; }
.trainer-portal button:focus-visible { outline-color: rgb(var(--trainer-accent)) !important; }
.trainer-portal [role="dialog"] button { min-height: 40px; }
.trainer-portal [role="dialog"] input:not([type="checkbox"]):not([type="radio"]), .trainer-portal [role="dialog"] select { min-height:44px; }
html.light .trainer-portal [class~="text-emerald-400"] { color:#047857 !important; }
html.light .trainer-portal [class~="text-rose-400"] { color:#be123c !important; }
html.light .trainer-portal [class~="text-sky-400"] { color:#0369a1 !important; }
html.light .trainer-portal [class~="text-amber-400"] { color:#92400e !important; }
.trainer-portal [class~="bg-emerald-600"][class~="trainer-text-fg"], .trainer-portal [class~="bg-rose-500"][class~="trainer-text-fg"] { color:white !important; }
</style>
