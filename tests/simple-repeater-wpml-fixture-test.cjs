// No browser, SSH or installed vendor code required.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const modal = require.resolve('./simple-repeater-wpml-modal.cjs');
const { files, loadSnapshot } = require(modal);
const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'kit-snapshot-'));
try {
    for (const bad of [undefined, '', '.', '//invalid.example/share', __dirname, dir]) {
        assert.throws(() => loadSnapshot(bad), /ISTODATA Infrastructure/);
    }
    const result = spawnSync(process.execPath, [modal], {
        encoding: 'utf8',
        env: { IU_WPML_SSH_HOST: 'invalid.example', IU_WPML_SSH_KEY: 'unused', IU_WPML_WP_ROOT: 'unused' }
    });
    assert.equal(result.status, 1);
    assert.match(result.stderr, /ISTODATA Infrastructure/);
    assert.equal(files.length, 6);
    for (const name of files) {
        const file = path.join(dir, name);
        fs.mkdirSync(path.dirname(file), { recursive: true });
        fs.writeFileSync(file, name);
    }
    assert.deepEqual(loadSnapshot(dir), files);
    fs.writeFileSync(path.join(dir, files[0]), '');
    assert.throws(() => loadSnapshot(dir), /ISTODATA Infrastructure/);
    console.log('PASS local WPML inputs and missing configuration without fallback');
} finally {
    fs.rmSync(dir, { recursive: true, force: true });
}
