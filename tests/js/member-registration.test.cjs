// Run with node --test tests/js/member-registration.test.cjs
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

function registration(mode) {
    const read = path => fs.readFileSync('resources/views/' + path + '.blade.php', 'utf8');
    const shared = read('components/confirm-modal');
    const review = read('app/members/partials/registration-review');
    const nodes = {};
    const node = () => ({
        textContent: '', append() {}, replaceChildren() {},
        showModal() { this.open = true; }, close() { this.open = false; }
    });
    const fields = {mode, initial_payment_amount:'8500', payment_method:'upi'};
    const button = {classList:{add() {}}, dataset:{}, children:[], querySelector:()=>null};
    let capture, onSubmit, posts = 0;
    const form = {
        tagName:'FORM', dataset:{}, isConnected:true, getAttribute:()=>null,
        elements:{namedItem:key=>key in fields ? {value:fields[key]} : null},
        querySelector:key=>nodes[key] ??= node(),
        querySelectorAll:key=>key.startsWith('button') ? [button] : [],
        addEventListener(type, fn) { if (type === 'submit') onSubmit = fn; },
        requestSubmit() {
            const event = {
                target:form, preventDefault() { this.cancelled = true; },
                stopImmediatePropagation() { this.stopped = true; }
            };
            // Document capture runs before the registration handler on the form.
            capture(event);
            const pending = !event.stopped && onSubmit(event);
            if (!event.cancelled) posts++;
            return pending;
        }
    };
    const context = vm.createContext({
        window:{addEventListener() {}},
        document:{createElement:node, addEventListener(type, fn) { if (type === 'submit') capture = fn; }},
        FormData:class { constructor() { return Object.entries(fields); } },
        setTimeout() {}, clearTimeout() {},
        fetch:async()=>({ok:true, json:async()=>({quote:{
            name:'12 Months Membership', price:850000, discount:0, total:850000,
            start:'28 Dec 2026', expiry:'28 Dec 2027'
        }})})
    });
    vm.runInContext(shared.slice(shared.indexOf("document.addEventListener('submit'")).split('</script>')[0], context);
    vm.runInContext(review.split('<script>')[1].split('</script>')[0].replace("{{ route('app.members.preview') }}", '/preview'), context);
    context.window.bindRegistrationReview(form, '₹');
    return {form, fields, button, nodes, posts:()=>posts};
}

for (const mode of ['new', 'existing']) {
    test(mode + ' registration only locks after review and posts once', async () => {
        const {form, fields, button, nodes, posts} = registration(mode);
        fields.initial_payment_amount = '8501';
        await form.requestSubmit();
        assert.match(nodes['[data-review-error]'].textContent, /payment amounts/);
        assert.ok(!button.disabled);
        fields.initial_payment_amount = '8500';
        await form.requestSubmit();
        assert.ok(nodes['[data-review]'].open);
        nodes['[data-edit]'].onclick();
        await form.requestSubmit();
        assert.equal(posts(), 0);
        assert.ok(!button.disabled);
        nodes['[data-confirm]'].onclick();
        assert.equal(posts(), 1);
        assert.equal(button.disabled, true);
        assert.equal(form.dataset.reviewApproved, undefined);
        await form.requestSubmit();
        assert.equal(posts(), 1);
    });
}

test('full UPI payment can be confirmed immediately after review', async () => {
    const {form, nodes, posts} = registration('new');
    await form.requestSubmit();
    assert.ok(nodes['[data-review]'].open);
    nodes['[data-confirm]'].onclick();
    assert.equal(posts(), 1);
});
