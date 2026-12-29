@once
<style>
.gym-plan{display:block;min-width:0}
.gym-plan button{font:inherit;color:inherit}
.gym-plan .gp-trigger,.gym-plan .gp-row,.gym-plan .gp-search,.gym-plan .gp-foot{display:flex;align-items:center;gap:9px;width:100%;box-sizing:border-box;text-align:left}
.gym-plan .gp-trigger{height:40px;padding:0 12px;gap:12px;border-radius:10px;font-size:12px}
.gym-plan .gp-trigger[aria-expanded=true]{border-color:#cf942f;box-shadow:0 0 0 2px #cf942f20}
.gym-plan .gp-price{flex:none;white-space:nowrap;font-variant-numeric:tabular-nums}
.gym-plan .gp-caption{min-width:0;flex:1;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.gym-plan .gp-panel{position:fixed;inset:auto;margin:0;padding:0;border-radius:12px;box-shadow:0 12px 34px #0003;z-index:9999;overflow:hidden;font-size:12px;flex-direction:column;box-sizing:border-box}
.gym-plan .gp-panel[hidden],.gym-plan [hidden]{display:none!important}
.gym-plan .gp-panel:not([hidden]){display:flex}
.gym-plan .gp-search{padding:0 12px;height:39px;flex:none}
.gym-plan .gp-search input{min-width:0;width:100%;background:transparent!important;padding:0!important;height:100%!important;min-height:0!important;border:0!important;border-radius:0!important;color:inherit;font-size:13px}
.gym-plan .gp-panel .gp-search input[type=search]:focus{outline:none!important;box-shadow:none!important}
.gym-plan .gp-search:focus-within{box-shadow:inset 0 -2px rgb(128 128 128 / .5)}
.gym-plan .gp-list{overflow:auto;overscroll-behavior:contain;scrollbar-width:thin;min-height:0;padding:4px;max-height:222px}
.gym-plan .gp-heading{font-size:10px;text-transform:uppercase;letter-spacing:.08em;font-weight:600;padding:4px 9px 2px}
.gym-plan .gp-row{border-radius:7px;padding:6px 8px;min-height:49px;font-size:13px;line-height:1.35;border:1px solid transparent}
.gym-plan .gp-row:hover,.gym-plan .gp-focus{background-color:rgb(128 128 128 / .12)}
.gym-plan .gp-row[aria-selected=true]{background-color:#e5aa401a;border-color:#dca44180}
.gym-plan .gp-focus{outline:1px solid #c18b33;outline-offset:-2px}
.gym-plan .gp-detail{flex:1;min-width:0;overflow-wrap:anywhere}
.gym-plan small{display:block;font-size:11px;font-weight:400;margin-top:2px}
.gym-plan .gp-cost{font-variant-numeric:tabular-nums;text-align:right;white-space:nowrap;font-weight:600}
.gym-plan svg{flex-shrink:0}
.gym-plan .gp-mark{width:12px;color:#ca8f31;font-size:15px}
.gym-plan .gp-foot{justify-content:space-between;font-size:11px;padding:0 12px;min-height:32px}
@media(max-width:480px){.gym-plan .gp-search input{font-size:16px}.gym-plan .gp-row{gap:6px;font-size:12px}.gym-plan .gp-list{max-height:204px}}
@media(max-width:350px){.gym-plan .gp-row svg{display:none}}
</style>
<script>
window.setupGymPlanPicker = function(root, plans, currency) {
    if (root.dataset.ready) return;
    root.dataset.ready = '1';
    const find = selector => root.querySelector(selector);
    const native = find('select'), trigger = find('.gp-trigger'), panel = find('.gp-panel');
    const input = find('input'), list = find('.gp-list'), count = find('.gp-count');
    const items = Array.from(native.options).slice(1).map(opt => plans[opt.value]).filter(Boolean);
    const groups = ['Couple','Group','Individual','Trial'];
    const type = p => p.max_members > 2 ? 'Group' : p.max_members === 2 ? 'Couple'
        : p.plan_type === 'trial' || /\btrial\b/i.test(p.name) ? 'Trial' : 'Individual';
    const money = value => currency + value.toLocaleString('en-IN',{maximumFractionDigits:2});
    const duration = p => p.duration_value+' '+String(p.duration_type).replace(/s$/,'')+(Number(p.duration_value)===1?'':'s');
    const details = p => duration(p)+' · '+p.max_members+(p.max_members===1?' member':' members');
    const node = (tag,cls,label) => {
        const el = document.createElement(tag);
        el.className = cls;
        el.textContent = label;
        return el;
    };
    let cursor = -1, rows = [];
    const viewport = window.visualViewport;
    function place() {
        if (panel.hidden) return;
        const rect = trigger.getBoundingClientRect();
        const x = viewport?.offsetLeft || 0, y = viewport?.offsetTop || 0;
        const w = viewport?.width || innerWidth, h = viewport?.height || innerHeight;
        const width = Math.min(rect.width,w-16);
        const below = y+h-rect.bottom-14, above = rect.top-y-14;
        const up = below < 295 && above > below;
        const room = Math.min(h-16,Math.max(160,up?above:below));
        panel.style.width = width+'px';
        panel.style.maxHeight = room+'px';
        panel.style.left = Math.max(x+8,Math.min(rect.left,x+w-width-8))+'px';
        const top = up ? rect.top-4-panel.offsetHeight : rect.bottom+4;
        panel.style.top = Math.max(y+8,Math.min(top,y+h-panel.offsetHeight-8))+'px';
    }
    function highlight(i) {
        rows[cursor]?.classList.remove('gp-focus');
        cursor = i;
        input.removeAttribute('aria-activedescendant');
        const row = rows[i];
        if (!row) return;
        row.classList.add('gp-focus');
        input.setAttribute('aria-activedescendant',row.id);
        row.scrollIntoView({block:'nearest'});
    }
    function render() {
        const query = input.value.toLowerCase().replace(/[,₹]/g,'').trim();
        rows = [];
        cursor = -1;
        input.removeAttribute('aria-activedescendant');
        list.replaceChildren();
        for (const group of groups) {
            const matches = items.filter(p => type(p)===group &&
                [group,p.name,details(p),p.price].join(' ').toLowerCase().includes(query));
            if (!matches.length) continue;
            list.append(node('div','gp-heading text-fg-muted',group));
            for (const p of matches) {
                const row = node('button','gp-row','');
                row.type = 'button';
                row.tabIndex = -1;
                row.id = list.id+'-'+p.id;
                row.setAttribute('role','option');
                const active = String(p.id)===native.value;
                row.setAttribute('aria-selected',String(active));
                const name = node('span','gp-detail font-medium',p.name);
                name.append(node('small','text-fg-muted',details(p)));
                const cost = node('span','gp-cost',money(p.price));
                const approx = Math.round(p.price*100)%p.max_members ? '≈ ' : '';
                cost.append(node('small','text-fg-muted',p.max_members>1 ? approx+money(p.price/p.max_members)+' / person' : 'Total price'));
                const icon = find(p.max_members>1 ? '.gp-multiple' : '.gp-single').content.cloneNode(true);
                row.append(icon,name,cost,node('span','gp-mark',active?'✓':''));
                row.onclick = () => choose(String(p.id));
                rows.push(row);
                list.append(row);
            }
        }
        if (!rows.length) list.append(node('div','p-4 text-fg-muted','No matching plans'));
        count.textContent = rows.length+(rows.length===1?' plan':' plans');
        list.scrollTop = 0;
        place();
    }
    function sync() {
        const p = plans[native.value];
        find('.gp-caption').textContent = p ? p.name : native.options[0].text;
        find('.gp-price').textContent = p ? money(p.price) : '';
        trigger.title = p ? p.name+' · '+details(p)+' · '+money(p.price) : '';
        find('.gp-kind').textContent = p ? type(p)+' · '+p.max_members+(p.max_members===1?' member':' members') : '';
    }
    function close(restore = false) {
        if (panel.hidden) return;
        if (panel.hidePopover) panel.hidePopover();
        panel.hidden = true;
        trigger.setAttribute('aria-expanded','false');
        input.setAttribute('aria-expanded','false');
        if (restore) trigger.focus({preventScroll:true});
    }
    function choose(id) {
        if (native.value!==id) {
            native.value = id;
            native.dispatchEvent(new Event('change',{bubbles:true}));
        }
        close(true);
    }
    function open() {
        if (!panel.hidden) return;
        panel.hidden = false;
        if (panel.showPopover) panel.showPopover();
        trigger.setAttribute('aria-expanded','true');
        input.setAttribute('aria-expanded','true');
        input.value = '';
        render();
        input.focus({preventScroll:true});
        highlight(rows.findIndex(r=>r.getAttribute('aria-selected')==='true'));
    }
    trigger.onclick = () => panel.hidden ? open() : close(true);
    trigger.onkeydown = e => { if (e.key==='ArrowDown') { e.preventDefault(); open(); } };
    find('.gp-clear').onclick = () => choose('');
    panel.onkeydown = e => {
        if (e.key==='Escape') { e.preventDefault(); close(true); return; }
        if (e.target!==input) return;
        if (e.key==='Enter') { e.preventDefault(); rows[cursor<0?0:cursor]?.click(); }
        if (e.key==='ArrowDown' || e.key==='ArrowUp') {
            e.preventDefault();
            highlight(Math.min(rows.length-1,Math.max(0,cursor+(e.key==='ArrowDown'?1:-1))));
        }
    };
    input.oninput = render;
    document.addEventListener('pointerdown',e=>{if(!root.contains(e.target)) close()});
    document.addEventListener('focusin',e=>{if(!root.contains(e.target)) close()});
    new ResizeObserver(place).observe(trigger);
    window.addEventListener('resize',place);
    window.addEventListener('scroll',e=>{if(e.target!==list) place()},true);
    viewport?.addEventListener('resize',place);
    viewport?.addEventListener('scroll',place);
    native.addEventListener('change',sync);
    native.hidden = true;
    trigger.hidden = false;
    sync();
};
</script>
@endonce
<div class="gym-plan" x-init="$nextTick(() => window.setupGymPlanPicker($el, plans, {{ Js::from($currency) }}))">
    <div class="flex items-center justify-between gap-1 mb-1.5 text-xs">
        <label for="{{ $key }}-trigger" class="font-semibold text-fg-muted">{{ $existing ? 'New Membership Plan' : 'Membership Plan' }}</label>
        <span class="gp-kind text-fg-muted text-right"></span>
    </div>
    <select name="membership_plan_id" x-model="{{ $key }}" @change="$nextTick(() => {{ $existing ? 'onExistingPlanChange' : 'onPlanChange' }}())" class="w-full rounded-xl bg-raised border-line text-xs">
        <option value="">{{ $existing ? 'Select plan (optional)' : 'Select plan' }}</option>
        @foreach($membershipPlans as $p)
            @continue($existing && $p->requiresFullGroup())
            <option value="{{ $p->id }}">{{ $p->name }} · {{ $currency }}{{ number_format($p->price,2) }}</option>
        @endforeach
    </select>
    <button type="button" hidden id="{{ $key }}-trigger" class="gp-trigger border border-line bg-raised dark:bg-surface text-fg" aria-haspopup="listbox" aria-expanded="false" aria-controls="{{ $key }}-list">
        <span class="gp-caption"></span><strong class="gp-price"></strong>
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>
    </button>
    <div hidden popover="manual" class="gp-panel bg-surface border border-line text-fg">
        <div class="gp-search border-b border-line">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
            <input type="search" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="{{ $key }}-list" aria-label="Search plans" placeholder="Search plan, duration or price">
        </div>
        <div class="gp-list" role="listbox" aria-label="Membership plans" id="{{ $key }}-list"></div>
        <div class="gp-foot border-t border-line"><span class="gp-count text-fg-muted" aria-live="polite"></span><button type="button" class="gp-clear">Clear selection</button></div>
    </div>
    <template class="gp-single"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="7" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></template>
    <template class="gp-multiple"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="9" cy="7" r="4"/><path d="M2 21a7 7 0 0 1 14 0 M16 4a4 4 0 0 1 0 7 M17 14q5 1 5 7"/></svg></template>
</div>
