# AGENTS.md

Instructions for Codex agents working on the ISTODATA Kit plugin.

## Project

- This is a WordPress plugin.
- The plugin directory is `istodata-utilities`.
- Reserve the shared ISTODATA PLUGINS directory exclusively for the approved production distribution of Kit. Only an explicitly approved release may replace its istodata-utilities.zip.
- The GitHub releases page is `https://github.com/istodata/istodata-utilities/releases`.

## Default Workflow

1. Make changes locally in this workspace.
2. Keep changes scoped to the user's request.
3. Update `CHANGELOG.md` for every user-facing fix, feature, or workflow change.
4. Do not bump the plugin version unless the user asks for a release or explicitly asks for a version bump.
5. Create a local test zip when the user wants to test the plugin manually in WordPress.
6. Do not create GitHub tags, releases, commits, or pushes unless the user explicitly says the tested change is ready for release.

## Workspace Hygiene

- Before work, check the local changes and compare the base with the current remote `main`. Preserve unrelated work; if the remote cannot be verified, report the limit rather than assume it is current.
- Use a dedicated branch or worktree based on the updated `main` for changes. For a small, isolated task, use the existing checkout only when this will not mix it with unrelated work. Do not create commits or push without authorization.
- Keep temporary test outputs and bulky evidence in a clearly named task folder outside the plugin workspace. Retain concise, useful documentation and reusable tests in the repository; exclude temporary artifacts from plugin packages.
- At completion, inventory the task's changes and evidence, preserve anything needed for future verification, and remove only identified disposable artifacts. Never delete or overwrite unrelated or uncertain work. Clean up the task's worktree when no longer needed and safe to do so.
- After a release, compare and safely synchronize the main checkout with the published `main`, preserving any independent local changes. Report remaining changes, evidence locations and any synchronization or cleanup blockers. This housekeeping does not authorize a release or production changes.

## Locked Product Decisions — Advanced Elements Cache

Confirmed by the user on 2026-10-06. Read this section before changing cache
eligibility, variants or acceptance tests. These are product decisions, not
claims that a particular implementation or Elementor version has passed QA.

- Support both Classic and Atomic elements, including Atomic Loop, within the
  exact compatibility declarations in `includes/elementor-compatibility.php`.
  Do not abandon Atomic support or introduce different blanket eligibility
  rules without a new user decision.
- Cache is opt-in per element, default OFF, with a default duration of seven
  days. Preserve explicitly saved durations. Creation is lazy on real requests;
  no preload. A hit must bypass the original widget and its loops before render.
- Eligible logged-in frontend requests use fragment cache, including shared
  reuse with anonymous requests. Login alone is not a bypass reason. Elementor
  editor and preview remain bypassed; concrete private/session-dependent
  content and unsafe contexts still require protection.
- Ordinary unknown URL parameters neither bypass cache nor create a new
  fragment variant merely because they are present. This applies to Classic
  and Atomic elements. Preserve explicit handling of parameters that actually
  change rendering or identify editor/preview/private contexts.
- When the administrator opts an element into shared caching, they knowingly
  accept identical cached HTML across pages, including frozen WordPress menu
  active classes and `aria-current`. This is not a release blocker and must not
  trigger automatic rejection or a page-specific key solely to preserve menu
  highlighting. This decision supersedes the earlier choice to preserve the
  active indication by caching only two dropdowns. It does not authorize
  sharing private user data or silently removing existing variants required
  by an element's supported rendering context.
- Preserve device visibility and separate device/WPML language variants.
  Hidden elements must not execute or be replayed on the wrong device. Keep
  native Elementor Element Cache disabled on metrica.
- Distinguish accepted shared-content behavior from technical failures such
  as lost/reordered assets, incorrect interactions or unreplayed side effects.
  Test reports must apply these decisions rather than reopen them implicitly.
- A later explicit user decision takes precedence. When a locked decision
  changes, update this section and mark contrary historical findings as
  superseded; keep technical evidence separate. Do not treat staging approval
  as authorization for production installation or a release.

## Exclusive Development and Test Environment

- Before any dev access, read `info/kit-dev.md` under the directory returned by
  `git rev-parse --path-format=absolute --git-common-dir`. Keep its contents
  out of Git and packages. If missing or inconsistent, stop remote work
  and refer to ISTODATA Infrastructure. Never execute Markdown as config.
  Local tests and CI need no private instructions. See [QA](tests/README.md).
- Use only the designated development site within the approved task. Access
  grants no standing permission to change it. This supersedes older staging
  plans. Skip helpers with other targets, keys or implicit PHP runtimes.
  The Elementor editor needs no extra approval on this dev site.
- Use the managed SSH alias, SFTP for transfers and remote WP-CLI with explicit site
  PHP. Verify the target, runtime and HTTP budget first. Use a real browser
  and WordPress Admin for UI, installation, updater and end-user workflow QA.
- Before changes, verify Basic Auth, record files and settings, confirm a
  recoverable backup and define rollback. Check installed paths and SHA-256
  against the package. Restore temporary changes and prior settings, remove
  only task-owned fixtures and files, recheck protection and health, and
  document results and gaps. Protect secrets and licensed code.
- Production, commits, pushes, version bumps, tags and releases still require
  separate authorization.

## Changelog

- Add unreleased work under an `## Unreleased` heading at the top of `CHANGELOG.md`.
- When preparing a release, convert `## Unreleased` to `## X.Y.Z - YYYY-MM-DD`.
- Do not add version-bump bookkeeping entries to the changelog; the release heading already identifies the version.
- Keep entries concise and grouped by practical impact: `New`, `Fix`, `Improve`, `Tweak`, `Docs`, or `Cleanup`.

## Versioning

- The plugin version is defined in two places in `istodata-utilities.php`:
  - Plugin header: `Version: X.Y.Z`
  - Constant: `define('IU_PLUGIN_VERSION', 'X.Y.Z');`
- Keep both values identical.
- Release tags use the `vX.Y.Z` format, for example `v2.19.3`.

## Backward Compatibility

- For any feature, widget, shortcode, setting, field type, CSS class, control ID, or stored data structure that has already shipped in a release, preserve backward compatibility unless the user explicitly approves a breaking change.
- Do not rename or remove saved setting keys, Elementor control IDs, ACF field keys, CSS classes, or output structure without a migration, fallback, or alias.
- When replacing a published control with a new one, keep the old saved value working as a fallback.
- For unreleased features or widgets still being developed before their first release, compatibility is not required unless the user says otherwise.
- Before release, review unreleased changes and decide which behavior becomes the compatibility contract going forward.

## Local Test Zip

When creating a manual test zip for upload through WordPress Admin -> Plugins -> Add Plugin:

- Build a clean staging copy first, then zip that staging copy.
- Name the zip `istodata-utilities.zip` so WordPress targets the existing `wp-content/plugins/istodata-utilities` directory.
- The zip must contain exactly one top-level plugin folder: `istodata-utilities/`.
- The main plugin file must be `istodata-utilities/istodata-utilities.php`.
- Do not put files directly at the zip root.
- Do not create nested plugin folders such as `istodata-utilities/istodata-utilities/istodata-utilities.php`.
- Zip entry paths must use forward slashes. Do not ship archives whose entries contain Windows backslashes.
- Save test builds under `%LOCALAPPDATA%\ISTODATA\Kit\test-builds\<task-id>\dev-only\istodata-utilities.zip` outside Drive, plugin checkouts and distribution folders. Use an isolated local staging directory. Never stage, copy or rename a test build into the shared directory, even temporarily. Verify SHA-256 before installation.
- Exclude development and temporary files:
  - `tests/` and test fixtures
  - `docs/` and historical development archives
  - `.git/`
  - `.github/` and other Git metadata, including `.gitignore` and `.gitattributes`
  - `.claude/`
  - `.agents/` and `.codex/`
  - development instructions such as `AGENTS.md`
  - all other `.zip` files, including test, staging and release archives
  - `test-download.zip`
  - `*.Zone.Identifier`
  - OS metadata and temp files
  - local-only scripts or scratch files

After creating the zip, always inspect the archive contents before giving it to the user. Do not rely on the filesystem staging folder alone.

Required zip verification checklist:

- Verify the resolved absolute path for the build type above, rejecting links to a shared destination. Record the SHA-256.
- `istodata-utilities/istodata-utilities.php` exists inside the zip.
- `istodata-utilities.php` does not exist at the zip root.
- `istodata-utilities/istodata-utilities/istodata-utilities.php` does not exist.
- No zip entries contain Windows backslashes (`\`).
- No entries start with a version/test folder such as `istodata-utilities-v2.19.2-20260706-test/`.
- No `tests/`, `docs/`, test fixtures, historical development archives, Git metadata, `.claude/`, `.agents/`, `.codex/`, `AGENTS.md`, `*.Zone.Identifier`, or nested `.zip` entries are included.

Report the verification results and the exact absolute zip path to the user.

## GitHub Release

Only do this after the user confirms the WordPress manual test is OK and asks for a release.

1. Confirm the requested version, for example `2.19.3`.
2. Make sure release work is based on the GitHub default branch `main`, not the old local `master` branch.
3. Update the plugin header version and `IU_PLUGIN_VERSION`.
4. Move `CHANGELOG.md` entries from `Unreleased` to the release heading.
5. Build and verify a clean release ZIP in isolated local staging using the exclusions and archive checks above. Keep the approved shared ZIP in place until the new release is published and verified.
6. Create tag `vX.Y.Z`.
7. Create the GitHub release with title `ISTODATA Kit vX.Y.Z`.
8. Upload the asset as `istodata-utilities.zip`.
9. Publish or keep as draft exactly as requested by the user.
10. Only for a published, approved release, verify the public asset against the release SHA-256, replace the shared istodata-utilities.zip in the primary checkout parent and verify its SHA-256 again. Never promote a draft.

Prefer authenticated GitHub tooling (`gh` or the GitHub connector) when available. If authentication is missing, stop and report what is needed.

### Public Release Notes

- Describe user-facing additions, fixes, improvements, and important compatibility or upgrade instructions.
- Do not include version-bump bookkeeping entries in public release notes; the release title already identifies the version.
- Do not include Verification sections, test counts, lint results, browser test details, ZIP checks, checksums, or other internal QA/process information in published release notes.
- Keep performing all required verification; report results in the chat or internal documentation instead.

Do not add hardcoded GitHub personal access tokens to the distributed plugin. Public GitHub release metadata and the `istodata-utilities.zip` asset should be accessible without authentication. If private release access is ever required, use a safer design such as an ISTODATA-owned update proxy or a per-site token stored outside the plugin package.

### Product Documentation Update

After verification and housekeeping for every official published release, include a short `PRODUCT DOCUMENTATION UPDATE` in the final internal release report. Report any outstanding verification or distribution problems. Exclude this section from public release notes and production ZIPs. Skip it for development iterations, test builds, drafts, interim checks and commits without a release. Existing documentation, changelog and approval requirements remain unchanged.

Compare the release with the previous official published version using the diff, `CHANGELOG.md`, technical documentation and verification evidence. Give the version, publication date and GitHub release URL. Include only relevant findings.

- Identify affected Kit modules and features. Separate Kit changes from Hosting Infrastructure and other projects.
- Cover new, changed, removed, deprecated or legacy functionality, settings, defaults, runtime fallbacks, automatic behavior and side effects.
- Describe changes to dependencies, integrations, compatibility (including backward compatibility), upgrade requirements, deactivation and rollback.
- Report backlog status changes, new issues or limitations, remaining checks and relevant documentation or evidence. Distinguish implemented, released, verified and pending external verification. Never mark an item resolved while required checks remain.
- Use only confirmed Feature IDs and Backlog IDs, including for resolved items. Never invent or assign IDs. If unknown, name the feature or item and request Product Management mapping.

State `Product documentation update required: YES` for any material change to the specification, feature lifecycle or backlog. Use `NO` only when evidence confirms no impact, such as behavior-preserving refactoring, file moves, typo fixes or tests that leave backlog status unchanged. For NO, give only the release identity, decision and brief reason, plus any outstanding release problems. If impact is unclear, state `Product Management review required` instead of guessing.

Codex Development owns code, tests, `docs/`, `CHANGELOG.md`, release verification and this report. Product Management (ChatGPT project `ISTODATA - Core`, conversation `ISTODATA Kit | Product Management & Roadmap`) owns the [ISTODATA | Kit Product Specification & Roadmap](https://docs.google.com/document/d/1uHXdc-En8ZSg7tR5rE1nFYtbkYXMU_0Dtq0F1AODup4/edit), IDs, feature evaluation, product decisions, roadmap, priorities and approval of standards and policy changes.

Do not automatically edit the central document, WordPress Technical Standards, Migration SOP or company policies. Keep the handoff in the report without separate files, databases, automations or integrations. Document access is optional and this handoff adds no release approval gate.

## Verification

- `includes/elementor-compatibility.php` is the single source of explicitly accepted Elementor/Pro version pairs and separate tested evidence for Atomic Interactions and Fragment Cache. Runtime guards, adapters, advisory notices and settings UI must consume it; never add independent version rules in PHP/JS, an open-ended range or a filter that widens support. The registry accepts exact versions and finite, feature-specific stable patch ranges; known-bad declarations take precedence. Ranges do not imply individual testing.
- Within a declared finite patch range, stable versions may be allowed by policy without an individual Kit release. This is not a tested-compatibility claim. Keep actual tested pairs and acceptance limits separate, and apply feature-specific known-bad exclusions and runtime guards. Outside those bounds, fail closed for affected features.
- Before changing compatibility or releasing, run `php tests/elementor-compatibility.php`, `php tests/elementor-update-guard.php`, and `node tests/elementor-compatibility-drift.cjs`; inspect runtime files for old/scattered guards. Only fixtures/tests/docs may contain reference version declarations outside the registry.
- The daily compatibility monitor is read-only. It must not change the registry, install/update/purge, commit/push, bump versions or create a release. Notify only on actionable compatibility evidence or a required user decision.

- Run `php -l istodata-utilities.php` when PHP is available.
- If PHP is missing from PATH, look for a usable local PHP installation and use its full path.
- If no usable PHP installation can be found, report that the PHP checks could not be run.
- Check the final changed files and report unrelated pre-existing working tree changes without modifying them.

## Compatibility Product Decision — 2026-10-26

- Elementor/Pro manual, bulk, automatic and ZIP updates follow native WordPress/vendor decisions. Kit compatibility must not block them. This supersedes the old compatibility updater gates, override grants and special pair-update workflow; retire their mutation endpoints and forms safely. Preserve the Kit metadata Check again fix.
- Runtime compatibility remains fail-closed per sensitive Kit feature. An unsupported installed combination bypasses only affected features, preserves saved settings/durations/IDs/output contracts, and automatically restores them when supported. Preserve documented Pro dependencies and core-only limits. All other locked cache decisions remain in force.
- Available-update advice belongs in each Core/Pro native row on both Plugins and WordPress Updates, only when related sensitive Kit functions are active. Evaluate supported/affected functions and any destination needing both updates only for those active functions; all OFF means no Kit advice. This 2026-10-27 decision supersedes the earlier advice-even-OFF rule. Derive advice from actual installed files, available metadata and release-owned accepted registry declarations. Distinguish accepted target+counterpart, a destination needing both updates (intermediate unverified), and unverified targets with affected-feature bypass. Only release-owned exact declarations or bounded policy ranges authorize a target; tested evidence alone does not authorize a target. Use one shared evaluation/text, preserve native/vendor checks and notices, and make multisite site/network scope explicit rather than presenting current-site settings as a network-wide assessment. Do not claim whole-site/plugin safety.
- Aggregate active unsupported features into one concise runtime notice; no global available-update warnings or special update-management UI. Keep the information screen read-only, with concise status and optional details.
- Accepted declarations are additive: new compatibility releases must preserve every previously accepted exact pair/core-only path and its working runtime/API adapters. Do not replace an old declaration merely to accept a newer pair. Changes or withdrawal require specific evidence and a new explicit user decision. Preserve saved settings, controls, IDs and markup. Test all existing accepted combinations and affected consumers; report actual QA limits without inventing full browser coverage for older versions.
- The read-only daily monitor must describe advisory/runtime compatibility, not claim that Kit blocks native updates. Do not change or create an automation merely because this product rule changed.

## Compatibility Review — Proportionate Scope

- Daily monitoring is read-only and lightweight: check official release notes, relevant vendor/API diffs and actionable issues. Changelog silence alone does not establish compatibility.
- If the relevant code and dependencies are demonstrably unchanged, use focused local checks and the existing acceptance evidence; do not repeat staging or broad browser matrices by default. State precisely what was and was not tested.
- If relevant behavior changed or evidence is insufficient, test only the affected paths, locally first and on staging when necessary. Reserve broad matrices for major architectural changes or concrete problems.
- The 2026-11-10 user decision supersedes prior exact-patch and per-patch release requirements. Preserve old accepted pairs and core-only paths, use explicit bounded stable patch ranges, capability guards and feature-specific known-bad exclusions. Test affected behavior when evidence or relevant changes warrant it; staging/editor testing is not mandatory for each patch. Explain policy allowance versus actual evidence, preserve privacy and cache safeguards, and use a corrective release for confirmed incompatibilities.

### Compatibility Work Chats

- Keep the daily monitor in its existing chat. An ordinary stable patch within the declared range, with no relevant finding, needs only the read-only review.
- When a relevant upstream change, credible regression report, or version outside the declared range warrants follow-up, start one new work chat for that compatibility task. Group Core and Pro when they require a shared investigation. Check for an active chat covering the same finding and versions before creating one.
- Hand off the exact versions, primary evidence, affected Kit features and focused checks. Continue investigation, any required fix and validation, and any authorized release in that same work chat. The monitor reviews the evidence and coordinates the existing release approval process.
- Use one work agent by default. Use subagents only when independent checks can run in parallel and the expected benefit justifies the additional cost.
