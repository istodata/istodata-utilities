// Run with jsdom 24 and PHP on PATH. Use the actual Hosting markup and both scripts.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {readFileSync} = require('node:fs');
const {JSDOM} = require('jsdom');
const cwd = require('node:path').resolve(__dirname, '..');
const panel = execFileSync('php', ['-r',
    'ob_start(); require "tests/settings-navigation.php"; ob_end_clean(); echo $e2_panel;'
], {cwd, encoding:'utf8'});
const dom = new JSDOM('<div class="iu-kit" data-tab="host"><form id="iu-settings">' + panel +
    '<div id="savebar"><button type="button" id="undo">Undo</button><button id="submit">Save</button></div></form></div>',
    {url:'https://example.test/wp-admin/',runScripts:'outside-only'});
const w = dom.window;
const q = s => w.document.querySelector(s);
const field = name => q('#iu-e2-'+name);
const tick = () => new Promise(resolve => setImmediate(resolve));
const submitted = () => JSON.stringify([...new w.FormData(q('form'))]);
const original = submitted();
let calls = 0, pending, written = [];
w.fetch = async (_, {body}) => {
    calls++;
    assert.equal(body.get('action'), 'iu_e2');
    assert.equal(body.get('nonce'), 'fixture');
    const data = {id:'abc',proof:'xyz', optimizer:'CompressX', warnings:[],errors:[],
        library:{total:5,covered:2,outside:3,groups:{'<img src=bad>':3},flat:2,ym:3,other:0,ambiguous:0,percent:40,suggestion:'mixed',errors:[]},
        rules:{},lengths:{}};
    if (body.get('mode') === 'generate') {
        data.library = null;
        assert.equal(body.get('proof'),'xyz');
        assert.equal(body.get('public'),'1');
        for (const n of ['Vary','Excluded','Guard','Private']) {
            data.rules[n] = 'test-' + n;
            data.lengths[n] = data.rules[n].length;
        }
    }
    if (pending) await pending;
    return {json:async()=>({success:true,data})};
};
w.navigator.clipboard = {writeText: async text => written.push(text)};
for (const name of ['settings','settings-image-e2']) w.eval(readFileSync(cwd+'/assets/js/'+name+'.js','utf8'));
async function run() {
    assert.equal(calls,0);
    assert.equal(field('profile').value,'flat');
    assert(field('approval').hidden);
    field('check').click(); await tick();
    assert.match(field('library').textContent,/2 από 5 \(40%\)/);
    assert(!q('#iu-e2-library img'));
    assert(field('generate').disabled);
    field('public').click();field('generate').click();await tick();
    assert.match(field('library').textContent,/2 από 5/);
    assert.equal(q('#iu-e2-output pre').textContent,'test-Vary');
    const instructions = Array.from(field('output').querySelectorAll('pre'), p => p.previousElementSibling.textContent);
    const guide = new JSDOM(panel).window.document.body.textContent;
    const docs = readFileSync(cwd+'/docs/image-e2.md','utf8');
    for (const text of [instructions[0], guide, docs]) {
        for (const step of ['Eligible for cache', 'Default behavior → Bypass caching', 'Accept → Use raw header values',
            'Accept-Encoding → Normalize values', 'Browser TTL → Respect origin',
            'global Browser Cache TTL, το Edge TTL και το cache key']) assert(text.includes(step), step);
    }
    assert.match(instructions[1], /Bypass cache/);
    assert.match(instructions[2], /Add directive → no-store.*Cloudflare only ON/);
    assert.match(instructions[3], /Remove directive → private.*Cloudflare only ON.*Private τελευταίο/);
    for (const text of [guide, docs]) {
        assert.match(text, /3\.1\.1.*αρκεί.*Respect origin/);
        assert.match(text, /3\.1\.0.*τεσσάρ|3\.1\.0.*τέσσερις/);
        assert.match(text, /Αν λείπει το private.*BYPASS/);
        assert(!text.includes('Edge TTL, Browser TTL'));
    }
    for (const b of field('output').querySelectorAll('button')) b.click();
    assert.deepEqual(written,['test-Vary','test-Excluded','test-Guard','test-Private']);
    w.navigator.clipboard = null;
    q('#iu-e2-output button').click();await tick();
    assert.match(field('output').textContent,/Ctrl\+C/);
    field('dirs').value='gallery/';
    field('dirs').dispatchEvent(new w.Event('input',{bubbles:true}));
    assert(!field('public').checked && field('approval').hidden && !q('#iu-e2-output pre'));
    let release;
    pending=new Promise(resolve=>{release=resolve;});
    field('check').click();
    field('profile').value='selected';
    field('profile').dispatchEvent(new w.Event('change',{bubbles:true}));
    release();await tick();
    assert(field('approval').hidden && !field('selected').hidden);
    assert.equal(original,submitted());
    assert(q('#submit').disabled);
    console.log('PASS E2 UI, roles, coverage, clipboard, reset, stale response, Hosting isolation');
}
run().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>w.close());
