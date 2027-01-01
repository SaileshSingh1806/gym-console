const assert = require('node:assert/strict');
const vm = require('node:vm');
const source = require('node:fs').readFileSync('public/pwa/install.js','utf8');
const url = 'https://example.org/pwa/gym/armour/member/manifest';
async function run(paths, standalone = false, userAgent = 'Android') {
    const install = {textContent:'Install Member App', addEventListener(){}};
    const events = {};
    const root = {dataset:{role:'member'},querySelector:s=>s==='[data-install]' ? install : {}};
    const window = {addEventListener:(k,v)=>events[k]=v};
    const document = {...window,querySelector:s=>s==='[data-gdh-pwa]' ? root : {href:url+'?v=2'}};
    const navigator = {userAgent,onLine:true,getInstalledRelatedApps:async()=>paths.map(url=>({platform:'webapp',url}))};
    vm.runInNewContext(source,{window,document,navigator,URL,matchMedia:()=>({matches:standalone})});
    await new Promise(setImmediate);
    return {install,events};
}
(async()=>{
    const paths = [url+'?v=1'];
    const {install,events} = await run(paths);
    assert.equal(install.textContent,'Installed');
    assert.equal(install.hidden,false);
    assert.equal(install.disabled,true);
    paths.pop();
    events.visibilitychange();
    await new Promise(setImmediate);
    assert.equal(install.textContent,'Install Member App');
    assert.equal(install.disabled,false);
    events.appinstalled();
    events.online();
    assert.equal(install.textContent,'Installed');
    assert.equal((await run([url.replace('member','trainer'),url.replace('armour','other')])).install.disabled,false);
    assert.equal((await run([],true)).install.textContent,'Installed');
    assert.equal((await run([],true,'iPhone')).install.hidden,true);
    assert.equal((await run(null)).install.disabled,false);
})();
