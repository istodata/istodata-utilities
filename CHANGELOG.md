# Changelog

All notable changes to this project will be documented in this file.

## 3.2.2 - 2026-12-30

- Fix: Show `<1%` for positive Media Library coverage below 1% and keep the exact image counts. Zero coverage still shows 0%.
- Improve: Check intermediate extensions and potential future image paths when assessing protections for originals and sidecars.

- Fix: Recognize bounded HTTPS and host redirects, certificate validation paths and unrelated uploads CGI protections during E2 checks. Ambiguous access rules and possible image or sidecar conflicts still prevent rule generation.
- Improve: Distinguish blocked, unverified and advisory findings from a successful local check. Compare potential coverage of standard uploads layouts without changing the selection.
- Improve: Allow Converter for Media 6.7.6 for E2 with verified native settings and rules. Legacy behavior and Cloudflare expressions are unchanged.

## 3.2.1 - 2026-12-22

- Improve: Move CDN settings into Performance → Images directly below the default image sizes option. Show a single warning when no supported optimizer is active. Old Hosting links also work when only the URL fragment changes. Existing settings, ISTODATA administrator access and Legacy rollback are preserved.

## 3.2.0 - 2026-12-22

### New
- Optional server-side resizing of new Media Library JPEG and static PNG uploads to 2,560 px. When enabled, WordPress processes media on the server so optimizers receive the final image sizes. Successful resizing replaces the high-resolution upload in place. Disabled by default.

## 3.1.2 - 2026-12-22

- Docs: Set Browser TTL to Respect origin on the E2 Vary rule to preserve private responses to browsers. Leave global Browser Cache TTL, Edge TTL and the cache key unchanged. With 3.1.1 expressions, only this setting needs adjustment if the remaining configuration is correct. With 3.1.0 expressions, replace all four rules after BYPASS and purge.

## 3.1.1 - 2026-12-21

- Fix: Check access restrictions against selected images and possible derivatives, including future files in public folders. Report relevant or uncertain restrictions by file and line.
- Improve: Exclude hidden names and executable script extensions from generated public image rules. Existing E2 installations using 3.1.0 expressions must replace all four Cloudflare rules together after BYPASS and purge. Existing Cloudflare rules are not updated automatically.
- Improve: Keep Media Library coverage advisory and separate read-only delivery checks from Legacy rollback.

## 3.1.0 - 2026-12-21

- New: Prepare four Cloudflare rules for public images using the native CompressX or Converter for Media delivery settings. Choose flat, year/month, mixed or selected images and optional public folders.
- Improve: Check scoped access restrictions and Media Library path coverage on demand. Save the selection separately from Hosting settings and confirm public use before generating rules.
- Compatibility: Existing Image Format Cache installations retain their Legacy controls and rollback. Updating the Kit does not change server or Cloudflare settings.

## 3.0.8 - 2026-12-21

- Fix: Recognize bounded filename lists and script extension groups in image cache checks for CompressX and Converter for Media. Check nested access rules and double extensions, and identify the blocking configuration file and restriction category.

## 3.0.7 - 2026-12-21

- Fix: Recognize file-specific access restrictions for non-image files when checking CDN compatibility with CompressX and Converter for Media. Keep blocking protected images, uncertain rules and incomplete checks for double extensions.

## 3.0.6 - 2026-12-21

- Improve: Disable image cache activation when neither optimizer is active. The Cloudflare guide defaults to all JPG, JPEG and PNG uploads and confirms the scope before copying inside the page.

- New: Optional Image Format Cache Compatibility in Hosting for CompressX AVIF and Converter for Media WebP. Greek guidance includes a local Cloudflare rule expression builder and a confirmation checklist for public images.
- Tweak: Show storage usage directly after service and storage settings in Hosting.

## 3.0.5 - 2026-12-19

- Fix: Keep unrelated WP-CLI commands from advancing storage scans or changing PHP limits. Pending scans continue through WordPress cron even without page views.
- Fix: Count each file once across storage batches, serialize competing calculations and use timezone-aware progress timestamps.
- Fix: Preserve active storage scans during upgrades, give manual scans priority and report interrupted scheduling without discarding the last complete measurement.

## 3.0.4 - 2026-12-17

- Tweak: Remove the legacy revision limit reminder and shorten the current revision status in Administration.

## 3.0.3 - 2026-12-17

- Fix: Display WordPress and plugin notices between the Kit header and tabs without applying Kit styles to messages or dismiss buttons.

## 3.0.2 - 2026-12-17

- Improve: Show specific overview statuses for inactive dependencies, bypassed features, checkout restrictions and hosting issues. Keep intentional image size settings in the selection count and rename the warning filter to “Με προειδοποιήσεις”.

## 3.0.1 - 2026-12-17

- Fix: Keep Post Gallery on its own row with the content types directly below it in Elementor settings.
- Tweak: Shorten the Post Gallery content type label and reduce its size and spacing.

## 3.0.0 - 2026-12-17

- Fix: Apply the 10-revision limit only after explicit activation. Existing selections require reconfirmation and explicit WordPress configuration takes precedence.
- Fix: Block storage actions, scheduled calculations and queue processing when ISTODATA hosting is disabled.

- Improve: Simplify Greek settings help, group shared instructions and show integration and email guidance only when relevant. Retain search terms for visible settings.
- Tweak: Outline only the dashboard widget switches with unsaved changes, preserving striped rows and keyboard focus.
- Improve: Show the settings save bar only for pending changes, separate the dashboard widget link from selected settings and clearly label the current email status.
- Tweak: Simplify Greek instructions, explain revision limits in plain language and move advanced cache details into the compatibility disclosure.
- Improve: Show a single Visibility column for dashboard widgets to administrators outside ISTODATA, including on mobile.
- Tweak: Separate settings rows by 6px and fit each highlight to its own content.
- Tweak: Show the orange warning icon only while a high-impact setting is checked. Use the same blue highlight for all unsaved changes.

- Improve: Show settings only for active integrations and preserve hidden preferences. Move Post Gallery and Simple Repeater fields to Administration → ACF fields.

- Improve: Combine dashboard widget settings and the refresh action under one heading.
- Tweak: Keep legacy #typed controls available to sites already using them, including after deactivation. New sites can use the Elementor Typed widget.
- Improve: Move the management guide link to Hosting for ISTODATA administrators. Keep the saved link when hosting is disabled.
- Fix: Remove unintended line breaks and indentation in Elementor compatibility details.
- Tweak: Use the WordPress logo for the WordPress section in the settings overview.
- Improve: Open the selected settings tab immediately on smaller screens and keep the current selection when navigation is cancelled. Retain the Go button without JavaScript.
- Tweak: Center the ISTODATA logo in a white square with a subtle rounded border beside the settings title.
- Improve: Allow all administrators with manage_options to control outgoing email and redirect to one valid address at any domain. Show the site and recipient in the confirmation.
- Fix: Restrict Hosting settings and storage actions to ISTODATA administrators even when hosting is disabled.
- Tweak: Rename the notes field to “Παρατηρήσεις” to cover site and plugin notes too.
- Fix: Hide storage usage and its jump link immediately when ISTODATA hosting is unchecked.
- New: Greek settings overview, searchable sections, responsive navigation and a dedicated outgoing email tab.
- Improve: Review unsaved changes, confirm high-impact choices and save only the relevant settings. Keep preferences when dependencies are unavailable.
- Fix: Preserve hosting edits during storage calculations and restore the direct calculation action.

## 2.25.0 - 2026-12-16

- New: Outgoing Email Control is disabled by default. ISTODATA administrators can block WordPress mail or redirect messages and replies to one internal address for 24 hours, then block. Changing the configured hostname disables both modes.

## 2.24.15 - 2026-12-14

- Fix: Refresh MetForm 4.3.9 submission nonces automatically with LiteSpeed page cache enabled. The site opt-out is shown only when MetForm is active, and stays saved if MetForm is deactivated.

## 2.24.14 - 2026-12-12

- New: Discover dashboard widgets automatically and control their visibility separately for ISTODATA administrators and other users. Refresh the list directly below the switches.
- Improve: Carry over existing widget exclusions and remember preferences when plugins are disabled. Only ISTODATA administrators can change their own column or the Redis Cache and FluentSMTP Reports controls.

## 2.24.13 - 2026-12-12

- Fix: Hide the Elements Cache purge shortcut and Tools page when Advanced Elements Cache is disabled.
- Improve: Make the Advanced Elements Cache Tools page explain its purpose and offer per-element diagnostics and purge actions directly from the list.
- Fix: Show only elements with a fresh cached copy and periodically remove obsolete cache records and abandoned locks.

## 2.24.12 - 2026-12-11

- New: Add a Dashboard option to hide the FluentSMTP Reports widget for all users on the site dashboard.
- Tweak: Remove the WPCode migration instruction from the EWWW Picture WebP and WP Rocket LazyLoad setting.

## 2.24.11 - 2026-12-11

- New: Add an off-by-default per-site option that makes EWWW Picture WebP run before WP Rocket image LazyLoad when both features are active.

## 2.24.10 - 2026-12-09

- Fix: Hide WP Rocket from LiteSpeed Cache's admin conflict notice when the Kit disables WP Rocket page caching and LiteSpeed page caching is active.
- Fix: Hide LiteSpeed Cache's dismissible QUIC.cloud setup banner in WordPress admin while preserving inline setup guidance.

## 2.24.9 - 2026-12-09

- Fix: Remove LiteSpeed Cache from WP Rocket's admin deactivation notice when LiteSpeed page caching is active and the Kit disables WP Rocket page caching.

## 2.24.8 - 2026-12-09

- New: Add a per-site option in Optimizations to disable WP Rocket page caching while keeping its other optimizations available.

## 2.24.7 - 2026-12-08

- Improve: Hide the EWWW Image Optimizer exec warning in WordPress admin.
- Improve: Hide the WooCommerce Pro notice in WordPress admin.

## 2.24.6 - 2026-11-27

- Improve: Hide the Elementor Agent Ready promotion and Pro release notice in WordPress admin.
- Improve: Show the Redis Cache and FluentSMTP Reports dashboard widgets only to ISTODATA administrators.

## 2.24.5 - 2026-11-25

- Improve: Skip updates to image dimensions already set to zero when disabling default WordPress image sizes.

## 2.24.4 - 2026-11-21

- Fix: Cache widgets that preserve media loading state even when an earlier widget changes that state before they render.
- Fix: Keep eligible fragments available when WooCommerce Order Attribution sets its page-view cookie.

- Improve: Let WooCommerce sessions read fresh, opted-in fragments generated by guests without a cart or WooCommerce session. Allow these reads on cart, checkout and account pages for opted-in public elements such as shared logos. Session-dependent widgets continue to render per visit.

## 2.24.3 - 2026-11-17

- Fix: Respect Elementor's custom attribute trust checks when caching Atomic elements after editor permissions change.

## 2.24.2 - 2026-11-11

- Improve: Add an option to remove the WoodMart Overview dashboard widget and clarify the Plugins & Themes section.

## 2.24.1 - 2026-11-11

- Improve: Limit the Hosting tab to ISTODATA users when ISTODATA hosting is enabled.
- Improve: Show an admin suspension message and prominent notice for users outside ISTODATA.

## 2.24.0 - 2026-11-11

- Improve: Support Elementor / Pro 4.4 stable patches within bounded feature policies, while retaining existing compatible combinations and safety guards.
- Improve: Distinguish policy-allowed updates from individually tested combinations and report feature-specific incompatibilities.

## 2.23.9 - 2026-11-03

- Tweak: Hide the WP Rocket 3.24 major release notice in the WordPress admin.

## 2.23.8 - 2026-11-03

- Improve: Add compatibility for Elementor 4.3.6 / Elementor Pro 4.3.3 for supported Kit features.

## 2.23.7 - 2026-11-03

- Improve: Add compatibility for the exact Elementor 4.3.6 / Elementor Pro 4.3.2 pair for Kit interactions, fragment caching and device visibility, preserving existing supported combinations and safeguards.

## 2.23.6 - 2026-10-27

- Improve: Clarify the Elementor / Pro update advice by naming the required counterpart update and explaining the temporary effect on active Kit functions.

## 2.23.5 - 2026-10-27

- Improve: Show Elementor / Pro update compatibility advice only for active related Kit functions, with the same assessment on Plugins and WordPress Updates. Identify the assessed site in multisite without claiming network-wide coverage.

## 2.23.4 - 2026-10-26

- Improve: Let native WordPress and vendor checks govern Elementor / Pro updates. Replace Kit update blocking and special update forms with concise per-plugin compatibility advice; retire the old mutation endpoints.
- Improve: Keep affected Kit features bypassed on unsupported installed versions, preserve their saved settings, and restore them automatically when supported. Combine runtime warnings and retain all previously accepted compatibility declarations and paths.

## 2.23.3 - 2026-10-26

- Fix: Refresh Kit release metadata during an authorized WordPress Updates “Check again” action, with bounded retries and a clear warning when GitHub cannot be refreshed. Preserve routine caching and last-known-good update information.

## 2.23.2 - 2026-10-26

- Fix: Add an explicitly confirmed, sequential update flow for an approved Elementor / Pro destination when individual intermediate updates are blocked. Recheck packages, versions and installed files per step; stop on partial failure without accepting mixed pairs or claiming automatic rollback.
- Improve: Keep blocked-update and runtime notices concise, linking to the coordinated update flow and detailed compatibility evidence.

## 2.23.1 - 2026-10-16

- Improve: Support the explicitly reviewed Elementor 4.3.5 / Pro 4.3.2 pair for Atomic Interactions, Advanced Elements Cache and Device Visibility. Other unlisted combinations remain guarded; existing cache scope and bypasses are preserved.
- Fix: Bypass element fragment caching and frontend diagnostics during internal WordPress REST dispatches, where REST_REQUEST may be absent and Elementor suppresses post CSS. Resume normal frontend eligibility when dispatch ends.

## 2.23.0 - 2026-10-06

- Improve: Accept the explicitly reviewed Elementor 4.3.4 / Pro 4.3.1 pair for the Kit cache, device visibility and Atomic Interactions adapters.

- Fix: Replay Classic loop template inline CSS through Elementor Pro's native printer on fragment hits, preserving its once-per-request state for later uncached loops. Bypass fragments when prerequisite loop CSS state cannot be verified.
- Docs: Record the agreed Classic/Atomic element cache policies in AGENTS.md, including logged-in requests, ordinary URL parameters and knowingly shared menu HTML across pages.
- Fix: Preserve native CSS/JS enqueue order in element cache hits, including template styles and widget dependencies. Existing fragments are rebuilt lazily with the corrected asset manifest.
- Fix: Allow eligible Atomic fragments to reuse the same cache for logged-in frontend visitors and unrelated URL parameters, matching Classic elements. Preserve editor/preview and concrete privacy/context bypasses.
- Fix: Show blocked Elementor update warnings only beneath the affected plugin's update row, without repeating them across the WordPress admin.
- New: Extend optional Advanced Element Cache and Device Visibility to Atomic elements, including the new Loop, for Elementor 4.3.3 or 4.3.4 / Pro 4.3.1. Cache defaults OFF with a 7-day duration; page/device/language variants and conservative context checks preserve native rendering when reuse is unsafe.
- Fix: Preserve the Atomic Interactions breakpoint fix's script order with WP Rocket Delay/Defer JS by excluding its Motion/shared/Pro chain and inline config/patch when the supported fix is active.
- Fix: Use generic list-item wrappers in Query Posts, including the extra link, to avoid the invalid ARIA role on article elements while preserving existing CSS classes and list semantics.
- Fix: Expose the Query Posts extra link text and URL to WPML's translation editor using the correct simple-widget field paths.

## 2.22.4 - 2026-10-04

- Fix: Register the Query Posts widget's Extra Link URL with WPML for link translation.
- Tweak: Set the default Advanced Elements Cache duration to 7 days. Preserve explicitly saved per-element durations.

## 2.22.3 - 2026-10-04

- Fix: Advanced Elements Cache limits cold-fragment waiting to one second in total per request, avoiding accumulated waits across multiple elements. Waiting stops promptly when a producer releases its lock or its ownership or cache generation changes; safe stale fragments or native rendering remain available.
- Fix: Prevent fragment requests from waiting on their own reservations or while holding other locks. Release unused reservations at normal request shutdown and preserve newer owners when an earlier producer finishes or aborts.

## 2.22.2 - 2026-10-04

- Improve: Advanced Elements Cache can reuse opted-in fragments on requests with URL parameters and search results, without a blanket query/search/404 bypass. Existing device/language variants, editor/preview exclusions and concrete privacy/query/replay safeguards remain active.
- Tweak: Clarify that opt-in reuses the stored output as-is across pages, visitors and URL parameters, including current-page navigation attributes. Keep elements OFF when their output should follow the current request.
- Docs: Document that differing native media context or unreplayable postdata effects can still prevent shared fragment reuse on 404 pages; native rendering remains the fallback.

## 2.22.1 - 2026-10-03

- Tweak: Remove the permanent ISTODATA Elementor Compatibility menu from Tools and network settings. Keep its protected override screen accessible from blocked-update notices; compatibility information remains in Kit settings.
- Docs: Explicitly apply test ZIP exclusions and archive checks to release ZIPs, excluding tests, docs, development archives and Git metadata.

## 2.22.0 - 2026-10-03

- New: Optional Advanced Elements Cache with a default-OFF global switch and per-widget opt-in. A valid hit bypasses the original widget and its descendant loops before rendering, with device/WPML variants, a 24-hour default TTL, lazy creation and no preload.
- Improve: Allow registered core, Pro and custom Elementor widgets to attempt caching through their native dependencies and concrete privacy/query/asset/replay checks. Containers remain outside root caching; unsupported contexts keep native rendering.
- New: Protected per-element and site cache purges, source-template and menu-item invalidation, and concurrent-writer protection. Other content dependencies use the selected TTL or manual purge.
- New: Administrator-only cache status distinguishes saved activation, supported structure and recent frontend hit/miss/bypass observations, with actionable rejection reasons.
- Fix: Preserve native CSS/JS dependencies, displayed-post and excerpt effects on hits; bypass unreplayable render-time changes. Keep editor, native preview, private contexts and globally disabled caching outside cache operations and observations.
- Tweak: Use Advanced Element Cache/Advanced Elements Cache labels and clarify that opt-in declares reusable public output across pages and visitors. Shared WP Menu fragments retain the first request's active-page attributes; personalized or page-dependent elements must remain uncached.
- Improve: Preserve per-widget opt-ins when the global switch is OFF, hide their editor panel, and support reuse between anonymous and authenticated visitors for declared shared public content. Elementor's native Element Cache must be disabled.
- Improve: Elementor Device Visibility removes hidden widget and container branches before frontend rendering where builder content data is available, avoiding their PHP widget work while preserving existing device semantics.
- Improve: Centralize Elementor/Pro compatibility declarations and show accepted combinations separately from tested evidence. Every new version, including a patch, requires review and a Kit compatibility update.
- New: Guard incompatible Elementor/Pro WordPress updates when Atomic Interactions or Advanced Elements Cache is globally enabled, including bulk, AJAX and uploaded-package paths. Keep updates visible and provide a protected explicit override for one specific advertised update; unsupported runtime features bypass with notices.
- Fix: Restore Atomic interaction styles after Motion scroll-timeline teardown when entering an excluded breakpoint.
- Tweak: Shorten the Atomic Interactions breakpoint setting description.
- Cleanup: Archive historical Elementor development tools and exclude generated artifacts and development files from distribution.

## 2.21.2 - 2026-09-29

- Improve: Simple Repeater displays both configured item limits, or a single required-count hint when Min Items equals Max Items.
- New: Simple Repeater fields support Min Items (default 0), with ACF validation of populated rows and a visible minimum count in the item editor.
- Fix: Required Simple Repeater fields now reject empty submissions and blank rows through ACF validation; optional fields can still be cleared completely.

## 2.21.1 - 2026-09-28

- Fix: Optional Atomic Interactions breakpoint workaround for Elementor #35831, OFF by default; restores initial inline styles and cleans up interactions on breakpoint changes. Allows stable Elementor 4.3.x updates from 4.3.2 and Pro 4.3.x updates from 4.3.0, retaining API guards.
- Improve: Administrators are informed when the enabled workaround cannot run outside the allowed Elementor version range; 4.4 and later require a fresh review.

## 2.21.0 - 2026-09-26

- New: Simple Repeater WPML adapter exposes individual titles and descriptions for post and taxonomy translation while preserving existing stored rows and copying numeric values, images and links.
- Improve: WPML's manual Term translation dialog now edits repeater text per row and rejects stale submissions after the source structure changes.

## 2.20.11 - 2026-09-17

- New: Taxonomy Links widget - native dropdowns now offer chevron size, closed/open colors, and independent horizontal/vertical offsets.
- Fix: Taxonomy Links widget - native dropdown chevron offsets now override competing theme transforms in both closed and open states.

## 2.20.10 - 2026-09-17

- Improve: Taxonomy Links widget - links/buttons can now use independent responsive border radius and font weight settings for normal, hover, and active states.
- New: Taxonomy Links widget - an optional anchor can now be appended to every term and "All" URL across all display modes.

## 2.20.9 - 2026-09-12

- New: Simple Repeater Accordion widgets can optionally generate FAQPage structured data from their item titles and descriptions.

## 2.20.8 - 2026-08-21

- New: Simple Repeater Accordion controls for custom closed/open SVG icons, icon position and responsive icon size.
- New: Simple Repeater Accordion behavior controls for one open item at a time and opening the first item initially.
- Improve: Simple Repeater Accordions now animate opening and closing, with title and icon color transitions.
- Tweak: Simple Repeater Accordion title hover color is now grouped in the Title style section, with separate title and description padding controls.

## 2.20.7 - 2026-08-21

- Fix: Stale storage-queue jobs older than one hour are now cleared and end the current request flow instead of restarting recursively.

## 2.20.6 - 2026-08-21

- Fix: Preserve WordPress's confirmation before an uploaded plugin replaces an existing plugin, regardless of whether ISTODATA Kit is active.
- Tweak: Hide the Elementor Conversion Banner in the WordPress admin.

## 2.20.5 - 2026-08-20

- Fix: Dashboard -> WooCommerce Status is now removed after WooCommerce registers its widget, with an additional dashboard-page fallback for late loading.

## 2.20.4 - 2026-08-20

- Fix: Simple Repeater vertical dividers now keep the outer items visually centered with the grid columns.

## 2.20.3 - 2026-08-19

- New: Simple Repeater widget - added an opt-in Current Taxonomy Term data source for taxonomy archive templates.
- Fix: Simple Repeater widget - load term repeater values directly from taxonomy meta when the ACF formatter returns no rows.
- Fix: Simple Repeater widget - retain the current taxonomy context on the frontend when Elementor temporarily switches its render query.
- Improve: Simple Repeater widget - added an editor-only Preview Term control for taxonomy data sources.

## 2.20.2 - 2026-08-18

- New: ACF Post Gallery field with ordered image selection, preview, removal, and drag-and-drop sorting, plus an Elementor Dynamic Tag with an automatic field selector and fallback to the default WPML language when needed.

## 2.20.1 - 2026-08-18

- Fix: ACF Simple Repeater fields can now be saved with no items, clearing all previously stored rows.

## 2.20.0 - 2026-08-18

- Tweak: Simple Repeater widget - split Title and Description styling into separate Elementor style sections for clearer typography and color controls.
- Tweak: Simple Repeater widget - hide image and link controls in layouts where those controls do not apply.
- New: Simple Repeater widget - added optional responsive horizontal or vertical dividers between items with thickness and length controls.
- Fix: Simple Repeater widget - hide vertical grid dividers before the first item of each row.
- Fix: Simple Repeater widget - apply responsive divider orientation correctly at each breakpoint.
- Fix: Simple Repeater widget - isolate divider rules to their matching responsive breakpoint and inherit orientation correctly when a breakpoint value is unset.
- New: ACF Simple Repeater field - added configurable admin labels for Title, Description, Image, and Link item fields.
- New: ACF Simple Repeater field - added an optional maximum item limit enforced in the editor UI and on save.
- Tweak: ACF Simple Repeater field - translated the maximum item limit note and row removal button in the admin UI.
- Improve: Simple Repeater widget - split the general item spacing into separate responsive row and column gap controls.
- Fix: Simple Repeater widget - preserved saved legacy Gap values after adding separate row and column gap controls.

## 2.19.8 - 2026-08-12

- New: Taxonomy Links widget - links/buttons mode now supports optional default and active icons with responsive size and text spacing controls.
- Fix: Taxonomy Links widget - icons now render at their configured size from the first paint, preventing a brief oversized flash.

## 2.19.7 - 2026-08-10

- Fix: Social Share widget - custom SVG icon IDs and their internal references are now isolated per widget instance, preventing rendering conflicts when multiple widgets use the same SVG on one page.

## 2.19.6 - 2026-08-10

- New: Social Share widget - optional network names can be shown beside their icons, with independent typography, color, and icon spacing controls. Disabled by default to preserve existing widget output.
- Improve: Social Share widget - added a responsive network spacing control under Layout. The Icons spacing control now sets the icon-to-network-name distance when names are shown, while saved legacy spacing remains intact for existing widgets.
- Fix: Social Share widget - network names now align to the start in vertical layouts and use the configured icon hover color.
- New: Social Share widget - the main label can now include an optional leading icon with size, color, and spacing controls.
- New: Social Share widget - added an accessible Popover layout that opens the vertically listed, named networks from the label on hover, focus, or tap, with configurable label hover color and popover background, padding, border, radius, and shadow.
- Fix: Social Share popover now opens with a single tap on touch devices by ignoring the initial click that follows touch focus and limiting hover listeners to mouse-capable pointers.
- Fix: WPML Language Switcher - applies the configured high z-index to the Elementor widget wrapper only while its dropdown is open, keeping it above mega menus without overlapping side carts and other overlays.

## 2.19.5 - 2026-07-31

- Improve: WPML Language Switcher - added a Label Source option that displays the first two uppercase characters of each language's native name, such as `ΕΛ`, `EN`, and `ES`.

## 2.19.4 - 2026-07-17

- New: Added a Dashboard option to remove Elementor's `elementor-manage-dashboard` widget, enabled by default for new and upgraded installations.
- Improve: GitHub update checks now cache successful release metadata for 24 hours and reuse the last known good response if GitHub is unavailable or rate-limited.
- Docs: Clarified release branch, title, asset, and no-hardcoded-token rules in `AGENTS.md`.

## 2.19.3 - 2026-07-06

- Fix: Elementor AI/Notes cleanup on profile screens now hides only the matching Elementor settings table, preserving the WordPress "Update User" submit button.
- Fix: Removed a hardcoded GitHub authorization token from the plugin update check.
- Docs: Added `AGENTS.md` with the local test zip, changelog, versioning, and GitHub release workflow.
- Cleanup: Removed obsolete local `.claude` settings from the plugin workspace.

## 2.19.2 - 2026-05-21

- Fix: Greeklish Permalinks now correctly transliterates uppercase Greek `Ι` through `Π`, including `Κ -> K`.

- Tweak: Admin tabs and storage calculation progress indicators now use the WP7 color `#564be4` instead of the legacy `#0073aa`.

## 2.19.1 - 2026-04-29

- Tweak: Dashboard - added the ISTODATA favicon to the Support and Storage Space widget titles.
- Tweak: Dashboard - renamed the Support widget title to "ISTODATA Technical Support" / "ISTODATA Τεχνική Υποστήριξη".

## 2.19.0 - 2026-04-28

- New: ACF - added an "ISTODATA Simple Repeater" custom field type with configurable Title, Text, Image, and Link subfields, plus add/remove/reorder controls in the post editor.
- New: Elementor - added a "Simple Repeater" widget that renders the ACF repeater field as grid, accordion, logos, or buttons with basic layout and style controls.

## 2.18.0 - 2026-04-27

- New: Elementor - added a new "Query Posts" widget for rendering post/CPT lists with selectable post type, limit, offset, ordering, taxonomy term filtering, optional date display, and optional custom extra link as the first or last item.
- Improve: Query Posts widget includes style controls for item spacing, alignment, typography, padding, borders, backgrounds, shadows, and normal/hover/active states without rendering as a native `ul`.
- Fix: Heading Group (Elementor) - the Overline field now accepts safe inline HTML such as `span`, `strong`, `em`, and `br` instead of outputting raw tags as text.
- Fix: Post Gallery (Elementor/WPML) - translated posts now fall back to the default-language gallery when their local `_isto_gallery_ids` meta is empty, and the plugin declares the gallery meta to WPML as a copied custom field.

## 2.17.2 - 2026-04-01

- Change: Elementor settings - the "WPML Language Switcher" and "Multilingual Shortcode Widget" options are now disabled until WPML is active, while still remaining visible in the settings.
- Fix: Restored the Greek labels in the main plugin settings file after the previous encoding regression.
- Fix: Advanced Google Map widget - removed the marker's native browser `title` tooltip so only the custom hover popover is shown.

## 2.17.1 - 2026-03-31

- New: Dashboard -> Plugins - added a dedicated "Elementor Accessibility" option to remove Elementor's new Accessibility dashboard widget (`e-dashboard-ally`).
- Improve: Elementor dashboard widget removal now handles "Elementor Overview" and "Elementor Accessibility" independently.
- Tweak: Greeklish Permalinks transliteration updated so `ου/ού -> ou` and `ω/ώ -> o`.

## 2.17.0 - 2026-03-27

- New: Elementor - added a new "WPML Language Switcher" widget with WPML-powered language data, custom trigger/dropdown output, code/native/translated label options, optional flags, and unavailable language handling.
- New: Elementor - added a new "Multilingual Shortcode" widget that detects the current WPML language and renders a language-specific shortcode with optional fallback shortcode support.

## 2.16.0 - 2026-03-25

- New: Elementor - added a new "Taxonomy Links" widget with support for categories, tags, product/custom taxonomies, optional "All" link, links/buttons mode, native dropdown mode, and dropdown-style mode with real links.
- Improve: Added responsive styling controls for buttons, dropdown trigger/panel/items, active/current term states, cleaner conditional panels in the editor, and simplified background controls without image options.

## 2.15.3 - 2026-03-22

- Improve: Social Share (Elementor) - προστέθηκε προαιρετικό label με responsive επιλογές για θέση (`top` / `left`), typography, alignment, color και απόσταση από τα εικονίδια.
- Improve: Προστέθηκε επιλογή `width` και στην κεφαλίδα του Heading Group.
- Fix: Post Gallery (admin metabox) - the media modal now preloads previously selected images so adding new ones does not replace the existing gallery selection.

## 2.15.1 - 2026-03-17

- Improve: Έγιναν βελτιώσεις στο widget Heading Group, προστέθηκε δυνατότητα ρύθμισης πλάτους για το κείμενο και άλλες μικροβελτιώσεις.

## 2.15.0 - 2026-03-13

- New: Προστέθηκαν νέα custom entrance και exit animations για τον Elementor.

## 2.14.4 — 2026-01-08

- Change: Dashboard → Support widget — Ανανεώθηκε το κείμενο (ΕΛ/EN) και αφαιρέθηκαν οι εναλλακτικοί τρόποι επικοινωνίας (email/τηλέφωνο). Διατηρήθηκε το CTA.
- Change: Ενημερώθηκε το URL υποστήριξης σε `https://www.istodata.com/support/` με προ-συμπλήρωση `website`, `email`, `firstname`, `lastname` από τον τρέχοντα χρήστη.
- Cleanup: Αφαιρέθηκαν αχρησιμοποίητες μεταβλητές στο template του widget.

## 2.14.3 — 2025-12-29

- Fix: Bugfixes και βελτιστοποιήσεις στο widget Typed (Elementor).

## 2.14.2 — 2025-12-24

- New: Typed (Elementor) — Προστέθηκαν ρυθμίσεις κίνησης εικονιδίου στο hover: ενεργοποίηση, μετατόπιση X/Y και διάρκεια (ms), χωρίς ανάγκη για custom CSS.
- Change: Αφαιρέθηκε η επιλογή «Καμπύλη κίνησης». Η προεπιλογή easing είναι πλέον `ease-in-out`.
- Tweak: Αναδιάταξη πεδίων εικονιδίου — «Κάθετη μετατόπιση (px)» πάνω από «Περιστροφή (°)» για πιο φυσική ροή.
- Styles: Ενημέρωση `assets/css/typed.css` για υποστήριξη hover κίνησης μέσω CSS variables.

## 2.14.1 — 2025-12-24

- Fix: Typed (Elementor) — Η επιλογή «Εξαίρεση από το Delay JS» τώρα εξαιρεί και το inline init script (με μοναδικό marker), ώστε σε συνδυασμό με το WP Rocket να φορτώνει άμεσα σε above‑the‑fold περιεχόμενο.
- Fix: Typed (Editor UX) — Σταθεροποιήθηκε η προεπισκόπηση στον Elementor editor: περιορίζεται στο πρώτο string και δεν κάνει loop, ώστε αλλαγές όπως η «Καθυστέρηση Διαγραφής (ms)» να μην επανέρχονται οπτικά κατά την εναλλαγή items.

## 2.14.0 — 2025-12-23

- New: Elementor → Προσθήκη widget "Typed" για κινούμενο κείμενο με υποστήριξη πολλαπλών strings, συνδέσμων και εικονιδίων ανά item.
 - Options: Ταχύτητα πληκτρολόγησης/διαγραφής, καθυστέρηση διαγραφής, loop, και επιλογή «Εμφάνιση δρομέα πληκτρολόγησης» (blinking caret) που ενεργοποιεί/απενεργοποιεί τον δρομέα στο τέλος του κειμένου.
- Performance: Εκκίνηση μέσω IntersectionObserver με ρυθμιζόμενο threshold ώστε να ξεκινά όταν γίνει ορατό.
- Compatibility: Προαιρετική εξαίρεση από WP Rocket Delay JS για above‑the‑fold περιεχόμενο.
- Styles: Νέο `assets/css/typed.css` και ομαλοποίηση SVG στα εικονίδια για σωστό scaling με CSS.

## 2.13.1 — 2025-12-22

- New: Elementor → “Αφαίρεση Elementor AI και Notes από τη σελίδα του προφίλ”. Προστέθηκε επιλογή κάτω από τα “Βελτιστοποιήσεις” που κρύβει τα σχετικά sections από τις σελίδες `profile.php` και `user-edit.php`.
- Implemented best‑effort inline admin JS: κρύβει headings “Elementor AI/Notes” και ρητά το row του checkbox `elementor_enable_ai` (αν υπάρχει στο markup της έκδοσης Elementor).
- Persistence: Προστέθηκε το κλειδί `elementor_remove_profile_ai_notes` στη whitelist `iu_elem_opt_keys()` ώστε να αποθηκεύεται σωστά και να διατηρείται κατά την αποθήκευση άλλων καρτελών.

## 2.13.0 — 2025-12-20

- Typed.js: Φόρτωση μόνο όταν υπάρχει `#typed` στη σελίδα μέσω inline loader (conditional). Προστέθηκε προαιρετική επιλογή “Εξαίρεση από WP Rocket Delay JS (above the fold)” που εμφανίζεται μόνο όταν είναι ενεργά τα Typed.js και WP Rocket.
- Accordion: νέα ρύθμιση “Accordion: Κύλιση στο ενεργό” (Elementor → Βελτιστοποιήσεις). Υλοποίηση σε εξωτερικό αρχείο `assets/js/accordion-scroll.js` με vanilla JS, υποστήριξη off‑canvas, smooth scroll, offsets και delay.
- Mobile animations: νέα επιλογή “Mobile Animations: Έλεγχος ανά στοιχείο (Elementor)” (εμφανίζεται μόνο με ενεργό WP Rocket). Προσθέτει διακόπτη σε όλα τα elements και containers (Advanced tab) για απενεργοποίηση entrance animation μόνο στο κινητό. Εφαρμόζει αυτόματα την κλάση `iu-no-mobile-anim` και inject CSS μόνο σε mobile breakpoint. Μετονομάστηκε η global επιλογή για σαφέστερη διάκριση: “Mobile Animations: Καθολική απενεργοποίηση (όλα τα elements)”.
- UI: Η επιλογή εξαίρεσης WP Rocket για Typed εμφανίζεται μόνο όταν είναι ενεργό το Typed.js και το WP Rocket. Το φίλτρο εξαιρέσεων εφαρμόζεται μόνο όταν είναι ενεργό το WP Rocket.

## 2.12.6 — 2025-12-18

- Social Share (Elementor): Μετατροπή των πεδίων εικονιδίων σε Elementor ICONS control (όπως το Social Icons). Κανονικοποίηση SVG για σωστό scaling και ενιαίο χρωματισμό μέσω CSS. Αφαιρέθηκαν τα legacy MEDIA/SVG πεδία.
- Google Map (Advanced): Παραμένει PNG‑only για custom marker. Αφαιρέθηκαν δοκιμαστικά tweaks προεπισκόπησης στον editor — αποδεχόμαστε την προεπιλεγμένη συμπεριφορά του Elementor.
- CSS: Βελτιώσεις σε `assets/css/social-share.css` για `width/height:100%` και ισχυρό `currentColor` στα SVG.

## 2.12.5 — 2025-12-16

- New: Dashboard → “Documentation” section in settings (Πίνακας Ελέγχου) with URL field to the site’s management guide. When set, a CTA appears in the Support widget.
- New: Support widget CTAs — added primary button “Αίτημα Υποστήριξης” / “Support Request” and secondary “Προβολή Οδηγού Διαχείρισης” / “View Documentation” (if URL is set), displayed side-by-side.
- Tweak: Added a subtle divider above the CTA buttons for visual separation.
- Tweak: Ticket URL now uses the current site’s domain in the `website` query param instead of a static `www.istodata.com`.

## 2.12.4 — 2025-12-16

- New: WordPress → “Μεταφορά jQuery στο footer” — μεταφέρει τα `jquery`, `jquery-core` (και `jquery-migrate` αν υπάρχει) στο footer και μετακινεί επίσης όλα τα scripts που εξαρτώνται από jQuery, ώστε να μην την «τραβούν» πίσω στο head.
- Tweak: Επιπλέον εγγύηση μεταφοράς στο footer ακόμη κι αν έχει ήδη τρέξει το `wp_default_scripts` (αναγκαστική αλλαγή group στο enqueue phase).
- Compatibility: Συμβατό με την επιλογή “Απενεργοποίηση jQuery Migrate”.

## 2.12.3 — 2025-12-15

- New: WordPress → “Αφαίρεση WP Rocket Options” — κρύβει/αφαιρεί το metabox “WP Rocket Options” (`rocket_post_exclude`) από όλα τα public post types και κρύβει το toggle στα Screen Options. Η επιλογή εμφανίζεται μόνο όταν είναι ενεργό το WP Rocket.
- New: Elementor → “Απενεργοποίηση Animations στα κινητά” — εισάγει inline JS+CSS μόνο σε κινητά για να απενεργοποιεί τα entrance animations του Elementor. Εξαιρείται ρητά από WP Rocket (Delay/Minify inline) και το breakpoint είναι παραμετρικό μέσω φίλτρου `iu_elementor_mobile_breakpoint`.
- Tweak: Δηλώνουμε τα φίλτρα/εξαιρέσεις του WP Rocket μόνο όταν το WP Rocket είναι ενεργό.

## 2.12.1 — 2025-12-11

- Fix: Preserve “Scroll To Top” when saving the “Πρόσθετες Λειτουργίες” tab (was being reset). Added default for `additional[scroll_to_top]`.
- Refactor: Centralized Elementor keys into helpers (`iu_elem_opt_keys()`, `iu_elem_add_bool_keys()`, `iu_elem_add_array_keys()`) and updated save logic to use them across tabs, reducing risk of future omissions.

## 2.12.0 — 2025-12-09

- New: Additional → “Προστασία Περιεχομένου (Κείμενα & Εικόνες) από Αντιγραφή” (απενεργοποιεί selection, δεξί κλικ, drag εικόνων εκτός editor/inputs).
- Improve: Scroll To Top widget — smoother fade, wrapper‑level visibility, editor preview, robust SVG coloring/sizing.
- Fix: Scroll To Top fatal in SVG normalize (use preg_replace_callback; consistent with Social Share approach).

## 2.11.0 — 2025-12-09

- New: Elementor “Scroll To Top” – Dynamic Tag (URL) and widget with icon, size, color (normal/hover), Advanced styling via Elementor (background, border, radius, position), smooth fade-in after 400px scroll, editor-visible preview, and robust SVG handling.
- Improve: Heading Group stagger reliability (hero, cache, reduced-motion) and on‑demand JS loading.
- Improve: Husky (WOOF) assets removal now blocks late enqueues and inline extras, with setting visible only when plugin is active.
- Tweak: Advanced Google Map naming in settings and widget list.

## 2.10.1 — 2025-12-09

- Fix: Husky (WOOF) assets removal on non‑archive pages made robust (handles late enqueues and inline extras via loader tag filters).
- Tweak: Show Husky setting only when plugin is active; place as last option under WooCommerce optimizations.
- Tweak: Minor Heading Group stagger and editor visibility refinements.

## 2.10.0 — 2025-12-09

- New: Elementor “Heading Group” widget (Overline/Heading/Text) with minimal DOM, text shadow controls, responsive spacing, and tokens-based styling.
- New: Staggered entrance animations (Fade In / Up / Down / Left / Right), per-element delays in ms, distance control, device toggles (default off on mobile/tablet), reduced-motion and noscript fallbacks.
- Improve: Best-practice CSS assets for widgets (Heading Group, Social Share, Google Map) and on-demand JS loading only when needed.
- New: Settings → WooCommerce → “Load Husky (WOOF) assets only on Product Archives”, shown only when Husky is active, and de-queues assets off non-archive pages.
- Change: Rename “Google Maps (Advanced)” to “Advanced Google Map” (settings label: “Advanced Google Map Widget”).

## 2.9.1 — 2025-12-09

- Fix: Preserve Elementor settings when saving other tabs (WordPress/Πρόσθετες Λειτουργίες) and guard against missing Elementor classes.
- Tweak: Sync legacy `optimizations[elementor_social_share_widget]` with new `additional[...]` key to avoid mismatches.
- Tweak: Use IU_PLUGIN_VERSION for asset versioning and update logs.

## 2.9.0 — 2025-12-09

- New: Post Gallery for Elementor Pro via Dynamic Tag. Add images per post/page/CPT and use Elementor’s native Image Gallery widget with the dynamic source.
- Settings: Added toggle under Πρόσθετες Λειτουργίες → Elementor → “Post Gallery”, with checkboxes for all public post types. Excludes `attachment`, `elementor_library`, and `e-floating-buttons` from the list.
- Metabox: “Post Gallery” metabox on selected post types with multi-select via media frame, thumbnail preview, drag-and-drop reorder, remove/clear. Saves to `_isto_gallery_ids` (array of attachment IDs).
- Elementor: Registered Dynamic Tag “Post Gallery” that exposes the saved gallery to the Image Gallery widget (Pro required).
- Assets: Added `assets/js/iu-gallery-metabox.js` and enqueue only on editor screens for selected post types.

## 2.8.0 — 2025-12-08

- Google Maps (Advanced): Added GDPR/Complianz consent gate with placeholder (uses widget height and `assets/images/map-placeholder.jpg` as cover) and an Elementor-styled accept button.
- Google Maps (Advanced): Tooltip now uses site font with bold weight, appears above marker, without close “X”, and with consistent padding + arrow.
- Google Maps (Advanced): Removed Zoom note from panel, removed API Key placeholder, and updated placeholder text copy.
- Google Maps (Advanced): Improved loader stability (retry on consent, avoid double init) and removed internal console warnings.
- Settings UI: Removed Elementor API Key note from Additional → Elementor section as requested.

## 2.7.0 — 2025-12-03

- Moved “Social Share Widget” from the “Βελτιστοποιήσεις” tab to the “Πρόσθετες Λειτουργίες” tab.
- Added a new “Elementor” section at the end of the “Πρόσθετες Λειτουργίες” tab that displays only when Elementor is installed/active.
- Moved and renamed “Χρόνος Ανάγνωσης για Elementor” to “Χρόνος Ανάγνωσης” inside the new Elementor section (still requires Elementor Pro).
- Kept backward compatibility for Social Share enablement: reads both the old `optimizations[elementor_social_share_widget]` and the new `additional[elementor_social_share_widget]` settings.
- Added `additional[elementor_social_share_widget]` default key to plugin defaults.
- Social Share Widget: Added configurable tooltips and title attributes per network with defaults (e.g., "Κοινοποίηση στο Facebook"). Accessible aria-label now mirrors the tooltip text. Visual tooltip can be toggled via the new "Εμφάνιση Tooltip" option.

