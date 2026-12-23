# Maintained tests and staging tools

Run commands from the plugin repository root.

## Local regression checks

```sh
php tests/settings-save.php
php tests/settings-navigation.php
php tests/settings-overview.php
php tests/storage-worker.php
php tests/dashboard-widgets.php
php tests/outgoing-email-control.php
php tests/elementor-compatibility.php
php tests/elementor-update-guard.php
node tests/elementor-compatibility-drift.cjs
php tests/atomic-interaction-breakpoints.php
node tests/atomic-interaction-breakpoints.cjs
php tests/elementor-device-visibility.php
php tests/elementor-fragment-bootstrap.php
php tests/elementor-fragment-context.php
php tests/elementor-fragment-graph.php
php tests/elementor-fragment-assets.php
php tests/elementor-fragment-diagnostics.php
php tests/elementor-fragment-poll.php
php tests/elementor-fragment-replay-order.php
php tests/simple-repeater-required.php
php tests/simple-repeater-wpml.php
```

Atomic browser tests require explicitly provisioned vendor fixtures; see
`ATOMIC-INTERACTIONS.md`. Licensed fixtures remain ignored and excluded from ZIPs.

Per-element opt-in declares shared output across pages and users. Third-party
versions and unknown hooks are not blanket prerequisites. The graph/context
tests exercise supported structures and concrete private/replay exclusions.
Run `php tests/atomic-fragment-trust.php`, `python -B tests/staging_asset_parity_test.py`
and `node tests/simple-repeater-wpml-fixture-test.cjs` offline. The optional
`elementor-434-source-review.py` compares supplied local archives only.

## Development access

1. Follow [AGENTS.md](../AGENTS.md#exclusive-development-and-test-environment).
   If the local guide or managed profile is missing or inconsistent, stop
   remote work and contact ISTODATA Infrastructure. Never source Markdown.
2. Within the approved scope, verify the managed Windows OpenSSH alias,
   account, unique public identity, strict pinned host key and physical root.
   Use Bitwarden SSH Agent. No alternate targets, private key files, passwords,
   forwarding or automatic retries. Ask only for unlock or signing if needed.
3. Match the hosting runtime and launcher before running WP-CLI via explicit
   PHP with `--skip-packages` and the verified `--path`. Budget indirect HTTP
   and bootstrap writes even for reads. Apply the shared CFM window to all
   requests including redirects, retries, assets and background work.
   Stop unbounded automation and coordinate a server-wide pause on challenge.
4. Verify Basic Auth, backup, rollback and settings before changes. Compare
   installed files and hashes. Use real Admin and browser QA for user flows.
   Restore temporary changes, remove owned fixtures, check protection, close
   SSH/SFTP sessions and report live results separately from offline replay.

## Offline evidence

The helpers below have no remote transport. Use managed SFTP for approved
file acquisition. Verify provenance and hashes before replay. Keep licensed
assets and private evidence outside Git, synced folders and packages.

- [WPML modal](../docs/simple-repeater-wpml.md#verification) uses local files.
- `staging_asset_parity.capture(assets, directory, origin)` hashes a local copy
  of the generated Elementor CSS tree. Pass its root and the verified HTTPS
  origin from the capture. The origin only filters URLs, never initiates I/O.
- `fragment-cache-staging-check.py` and `fragment-cache-assets-check.py` expose
  HTML parsers for saved fragments and assets. Use `TargetParser(element_id)`
  and `AssetTags()` with saved HTML. Live hit, bypass, purge, concurrency,
  preview and authentication still need scoped verification on development.

`native-image-resizing.php` requires a disposable local-only WordPress fixture.
Do not run it on a hosted site or bypass its local environment guard.

## Historical tools

[Legacy helpers](../docs/archive/legacy-dev-qa/README.md) preserve earlier
test cases. Do not execute archived code or reuse its access details.
Use the [isolated plan](../docs/elementor-isolated-qa-plan.md) for new QA.

Earlier probes, one-off audits and intermediate Kit acceptance scripts are in
`docs/archive/2026-10-01-elementor/tests/`, alongside their historical evidence.
The archive manifest preserves original paths and hashes. Treat those scripts as historical evidence only.
