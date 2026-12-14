const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../assets/js/metform-nonce-refresh.js'), 'utf8');
const refreshUrl = '/wp-admin/admin-ajax.php?action=iu_metform_fresh_nonces';
const origin = 'https://site.test';
const prettyRoute = '/wp-json/metform/v1/entries/insert/';
const plainRoute = '/index.php?rest_route=/metform/v1/entries/insert/';

function install(insertUrl) {
    const calls = [];
    let response = { enabled: true, formNonce: 'fresh-form', restNonce: 'fresh-rest' };
    const window = {
        location: { origin, href: origin + '/forms/' },
        async fetch(url, options) {
            calls.push([url, options]);
            if (url === refreshUrl) {
                if (response === null) {
                    throw new Error('Unreachable');
                }
                return Response.json({ success: true, data: response });
            }
            return Response.json({ status: 1 });
        },
    };
    const settings = { refreshUrl, insertUrl, error: 'Try again' };
    vm.runInNewContext(`${source}(${JSON.stringify(settings)});`, { window, URL, FormData, Headers, Response });
    return { calls, window, setResponse: value => { response = value; } };
}

async function checkSubmission(insertUrl, target) {
    const { calls, window, setResponse } = install(insertUrl);
    const body = new FormData();
    body.set('form_nonce', 'expired');
    body.append('fields[]', 'first');
    body.append('fields[]', 'second');
    body.set('document', new Blob(['fixture']), 'fixture.txt');
    const options = { method: 'POST', headers: { 'X-WP-Nonce': 'expired', 'X-Other': 'preserve' }, body };

    await window.fetch(target, options);
    assert.deepEqual(calls.map(([url]) => url), [refreshUrl, target]);
    assert.equal(calls[0][1].cache, 'no-store');
    assert.equal(calls[0][1].credentials, 'same-origin');
    assert.equal(calls[1][1].headers.get('X-WP-Nonce'), 'fresh-rest');
    assert.equal(calls[1][1].headers.get('X-Other'), 'preserve');
    assert.equal(body.get('form_nonce'), 'fresh-form');
    assert.deepEqual(body.getAll('fields[]'), ['first', 'second']);
    assert.equal(await body.get('document').text(), 'fixture');

    calls.length = 0;
    setResponse({ enabled: true, formNonce: 'next-form', restNonce: 'next-rest' });
    await window.fetch(target, options);
    assert.deepEqual(calls.map(([url]) => url), [refreshUrl, target]);
    assert.equal(calls[1][1].headers.get('X-WP-Nonce'), 'next-rest');
    assert.equal(body.get('form_nonce'), 'next-form');

    calls.length = 0;
    setResponse(null);
    const failure = await window.fetch(target, options);
    assert.equal(failure.status, 503);
    assert.equal((await failure.json()).status, 0);
    assert.deepEqual(calls.map(([url]) => url), [refreshUrl]);

    calls.length = 0;
    setResponse({ enabled: false });
    await window.fetch(target, options);
    assert.deepEqual(calls.map(([url]) => url), [refreshUrl, target]);
    assert.equal(calls[1][1], options);

    calls.length = 0;
    for (const other of ['/wp-admin/admin-ajax.php', '/wp-json/contact-form-7/v1/contact-forms/1/feedback',
        'https://unrelated.test' + target]) {
        await window.fetch(other, options);
        assert.deepEqual(calls.at(-1), [other, options]);
    }
    assert.equal(calls.length, 3);
}

(async () => {
    await checkSubmission(prettyRoute, prettyRoute + '1');
    await checkSubmission(plainRoute, '/index.php?rest_route=%2Fmetform%2Fv1%2Fentries%2Finsert%2F1');
    console.log('MetForm refresh, opt-out, uploads and request isolation passed with stubbed fetch');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
