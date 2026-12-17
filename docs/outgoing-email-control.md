# Outgoing Email Control

Open **ISTODATA Kit → Email → Έλεγχος εξερχόμενων email**. All users with `manage_options` can view and save these settings. The mode applies to the current WordPress site in any environment. Changing `WP_ENVIRONMENT_TYPE` has no effect.

| Mode | Effective behavior |
| --- | --- |
| Disabled (default) | Kit registers no email filters or status notices. Normal delivery is possible even on a staging clone. |
| Block Emails | Stops calls through `wp_mail()` before transport until manually changed on this host. Returns success to the caller, so a successful job or Resend result does not prove delivery. |
| Redirect Emails | Sends to one valid email address at any domain for 24 hours. Replaces To and Reply-To, removes CC and BCC, and prefixes the subject with `[REDIRECTED]` once. The message and attachments go to the selected recipient. |

Check the hostname and the redirect address shown in the confirmation. Explicitly confirm each save of Block or Redirect. These modes interrupt real order notifications, password resets and other transactional email. Changing mode or editing the address clears confirmation. The server verifies permissions, a hostname-bound nonce and confirmation. Saving Redirect again starts a new 24-hour window. Select Disabled and save to clear the setting.

An active notice shows administrators the effective mode. Missing or invalid recipients, invalid redirect settings and expired redirects result in Block. Expiry is evaluated at send time, including in long-running jobs, without waiting for cron. The notice shows the reason for fallback or the active recipient and expiry in site time.

## Upgrading to 2.25.0

Existing installations start Disabled on upgrade from earlier releases. No migration or activation step creates the per-site option. Existing Kit preferences and environment values cannot enable mail control. If a site already ran a preview with the same option, verify its saved mode before resuming mail. A reinstall or subsequent update preserves an explicitly enabled mode on the same host, subject to redirect expiry.

## Clones and migrations

The per-site option `iu_outgoing_email_control` binds both active modes to the SHA-256 digest of the hostname in the effective WordPress home URL, including a configured `WP_HOME`. Case and trailing dots are normalized. Scheme, port and path do not change the binding. A different subdomain does. The same source works for HTTP, WP-CLI, cron and Action Scheduler without relying on the request Host header.

A normal domain search-replace leaves the digest intact. At startup, on site switches and on relevant WordPress option changes, Kit deletes an active setting with a missing or mismatched binding. Returning to the original hostname after this deletion leaves the mode Disabled.

1. Isolate outbound transport and pause queues before starting a clone or migration.
2. Set the destination home URL and any configuration overrides consistently for web and CLI. Refresh stale caches and restart long-lived workers.
3. Load WordPress with Kit active. Verify the effective mode and explicitly enable control if needed before resuming mail and workers.

A same-host copy or restoration of an older database can carry an active setting. Aliases serving the same configured home count as one host. A raw database change reversed before Kit observes it cannot revoke the binding. Deactivating Kit removes enforcement on subsequent loads. Reactivation re-evaluates the saved binding and expiry.

## Coverage and verification

Kit rewrites recipients early and late on `wp_mail`, short-circuits blocked messages on `pre_wp_mail` and rebuilds recipients and Reply-To on `phpmailer_init`. This covers normal WordPress mail, including FluentSMTP, WooCommerce and Elementor Pro email actions. Queued work uses the mode at the time it calls `wp_mail()`. Previously submitted messages cannot be recalled.

Direct provider APIs, separate mailers, independent delivery from another callback and code overriding the final recipients after Kit runs are outside this control. Redirect does not redact sensitive message content or attachments.

Run `php tests/outgoing-email-control.php` for the standalone regression suite. For integrations use synthetic data and a non-forwarding listener. Verify actual SMTP envelope recipients, headers and the absence of transport in Block, including after expiry. Repeat the migration in both directions for each active mode with a serialized-safe search-replace and load Kit on the destination before returning.
