<?php
defined('ABSPATH') || exit;

// Run just before WordPress supplies its default. Respect even explicit true/false.
function iu_kit_apply_revision_limit() {
    if (defined('WP_POST_REVISIONS')) return;
    $settings = get_option('istodata_utilities_settings', array());
    $options = $settings['optimizations'] ?? array();
    // Older versions saved the checkbox without enforcing it. Never prune on upgrade.
    if (!empty($options['limit_post_revisions']) && !empty($options['revision_limit_confirmed'])) {
        define('WP_POST_REVISIONS', 10);
    }
}

function iu_kit_storage_enabled() {
    $settings = get_option('istodata_utilities_settings', array());
    return !empty($settings['hosting']['istodata_hosted']);
}
