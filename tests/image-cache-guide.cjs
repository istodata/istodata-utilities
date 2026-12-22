// Run with Node, PHP on PATH and jsdom 24 available outside the plugin.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { readFileSync } = require('node:fs');
const { JSDOM } = require('jsdom');
const cwd = require('node:path').resolve(__dirname, '..');
const panel = execFileSync('php', ['-r',
    'ob_start();require "tests/settings-navigation.php";ob_end_clean();$manager=true;$optimizer=IU_IMAGE_CX;$settings["hosting"]["image_format_cache"]=IU_IMAGE_CX;echo performance_panel(true);'
], { cwd, encoding: 'utf8' });
const dom = new JSDOM('<div class="iu-kit" data-tab="perf"><form id="iu-settings">' + panel +
    '<div id="savebar"><button type="button" id="undo">Undo</button><button id="submit">Save</button></div></form></div>',
    { url: 'https://example.test/wp-admin/', runScripts: 'outside-only' });
const w = dom.window;
const q = s => w.document.querySelector(s);
const form = q('form');
const input = q('#iu-cdn-paths');
const mode = q('#iu-cdn-mode');
const copy = q('#iu-cdn-copy');
const output = q('#iu-cdn-expression');
const status = q('#iu-cdn-result');
const serialized = () => JSON.stringify([...new w.FormData(form)]);
const original = serialized();
const written = [];
w.navigator.clipboard = { writeText: async text => written.push(text) };
w.HTMLDialogElement.prototype.showModal = function () { this.open = true; };
w.HTMLDialogElement.prototype.close = function () { this.dispatchEvent(new w.Event('close')); };
w.eval(readFileSync(cwd + '/assets/js/settings.js', 'utf8'));
const change = (el, text) => {
    el.value = text;
    el.dispatchEvent(new w.Event(el === input ? 'input' : 'change', { bubbles: true }));
};
const path = '/wp-content/uploads/2026/12/a.jpg';
const expected = '(http.host eq "example.test" and http.request.uri.query eq "" and http.request.uri.path in {"' +
    path + '" "/wp-content/uploads/b.PNG"})';

async function run() {
    await new Promise(resolve => w.setTimeout(resolve, 0));
    assert(!q('details.iu-cdn-guide').open && !copy.disabled && !output.hidden);
    q('.iu-cdn-guide summary').click();
    assert(q('details.iu-cdn-guide').open);
    assert.equal(mode.selectedIndex, 0);
    assert.equal(mode.value, 'uploads');
    assert(!q('#iu-cdn-wide').hidden && q('#iu-cdn-files').hidden);
    copy.click();
    assert(q('dialog p').textContent.includes('στο μέλλον'));
    q('dialog button').click();
    change(mode, 'files');
    assert(copy.disabled && output.hidden);
    change(input, 'https://example.test' + path + '\n' + path + '\n/wp-content/uploads/b.PNG');
    assert.equal(output.textContent, expected);
    assert(!copy.disabled && q('#submit').disabled);
    assert.equal(serialized(), original);
    copy.click();
    q('dialog button').click();
    assert.equal(written.length, 0);
    copy.click();
    q('dialog .button-primary').click();
    assert.deepEqual(written, [expected], 'Clipboard write starts in the confirmation click');
    await new Promise(resolve => setImmediate(resolve));
    assert.deepEqual(written, [expected]);
    assert(status.textContent.includes('αντιγράφηκε'));
    w.navigator.clipboard.writeText = async () => { throw Error('permission denied'); };
    copy.click();
    q('dialog .button-primary').click();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(w.getSelection().toString(), expected);
    assert(status.textContent.includes('Ctrl+C'));
    for (const bad of ['https://other.test' + path, 'https://example.test@other.test' + path,
        '/wp-content/uploads2/a.jpg', path + '?original', path + '#x', path + '.webp',
        path + '.avif', path + '"/../a.jpg', path + '/../b.jpg', path + '/%2e%2e/b.jpg',
        path + '/%2fb.jpg', path + '/%FF.jpg', path + '\\b.jpg', path + '//b.jpg', path + 'x'.repeat(4100) + '.jpg']) {
        change(input, path + '\n' + bad);
        assert(copy.disabled && output.hidden && !output.textContent, bad);
    }
    change(input, '/wp-content/uploads/φωτο.jpeg');
    assert(output.textContent.includes(encodeURIComponent('φωτο') + '.jpeg'));
    change(mode, 'uploads');
    assert(q('#iu-cdn-files').hidden && !q('#iu-cdn-wide').hidden);
    assert.equal(output.textContent, '(http.host eq "example.test" and http.request.uri.query eq "" and ' +
        'starts_with(http.request.uri.path, "/wp-content/uploads/") and http.request.uri.path.extension in {"jpg" "jpeg" "png"})');
    assert(q('#submit').disabled);
    assert.equal(serialized(), original);
    assert(!q('#istodata_hosted') && !q('#storage'));
    q('#disable_image_sizes').click();
    assert(!q('#submit').disabled);
    q('#undo').click();
    await new Promise(resolve => setImmediate(resolve));
    assert(!q('#disable_image_sizes').checked && !copy.disabled && mode.value === 'uploads' && output.textContent.includes('starts_with') && q('#submit').disabled);
    const host = new JSDOM('<div class="iu-kit" data-tab="host"><form id="iu-settings">' +
        execFileSync('php', ['-r', 'ob_start();require "tests/settings-navigation.php";ob_end_clean();echo $hosting_panel;'], {cwd, encoding:'utf8'}) +
        '<div id="savebar"><button type="button" id="undo">Undo</button><button id="submit">Save</button></div></form></div>',
        {url:'https://example.test/wp-admin/',runScripts:'outside-only'});
    try {
        host.window.eval(readFileSync(cwd + '/assets/js/settings.js', 'utf8'));
        const h = selector => host.window.document.querySelector(selector);
        assert(!h('#image_format_cache') && !h('#iu-cdn-copy'));
        h('#istodata_hosted').click();
        assert(h('#storage').hidden && h('a[href="#storage"]').hidden);
        h('#undo').click();
        await new Promise(resolve => setImmediate(resolve));
        assert(!h('#storage').hidden && !h('a[href="#storage"]').hidden);
    } finally { host.window.close(); }
    let saves = 0;
    form.addEventListener('submit', event => { if (!event.defaultPrevented) saves++; event.preventDefault(); });
    q('#image_format_cache').click();
    q('#submit').click();
    assert.equal(saves, 1);
    assert.equal(q('[name=iu_image_confirm]').value, '');
    assert.equal(q('#image_format_cache').checked, false);
    console.log('PASS scope, clipboard, fallback, rejected paths, storage, reset and Legacy OFF');
}
run().catch(error => { console.error(error); process.exitCode = 1; }).finally(() => w.close());
