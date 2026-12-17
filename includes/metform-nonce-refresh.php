<?php

if (!defined('ABSPATH')) {
    exit;
}

function iu_metform_version_supported() {
    return defined('METFORM_VERSION') && METFORM_VERSION === '4.3.9';
}

function iu_metform_nonce_refresh_reason() {
    if (!iu_metform_version_supported()) {
        return 'Η αυτόματη ανανέωση υποστηρίζεται μόνο με MetForm 4.3.9.';
    }
    if (!defined('LSCWP_V')
        || !in_array(apply_filters('litespeed_conf', 'cache'), array(true, 1, '1'), true)
        || (defined('LITESPEED_DISABLE_ALL') && LITESPEED_DISABLE_ALL)) {
        return 'Η αυτόματη ανανέωση απαιτεί ενεργή page cache του LiteSpeed.';
    }
    if (function_exists('metrica_metform_fresh_nonces')) {
        return 'Υπάρχει άλλος μηχανισμός ανανέωσης nonce.';
    }
    return '';
}

function iu_metform_nonce_refresh_configured() {
    if (iu_metform_nonce_refresh_reason() !== '') return false;
    $settings = get_option('istodata_utilities_settings', array());
    return empty($settings['optimizations']['disable_metform_nonce_refresh']);
}

function iu_metform_fresh_nonces() {
    nocache_headers();

    // Cached HTML may still request a refresh after a site opts out or upgrades.
    // Let that copy use MetForm's native request until the page cache is refreshed.
    if (!iu_metform_nonce_refresh_configured()) {
        wp_send_json_success(array('enabled' => false));
        return;
    }

    wp_send_json_success(array(
        'enabled'   => true,
        'formNonce' => wp_create_nonce('form_nonce'),
        'restNonce' => wp_create_nonce('wp_rest'),
    ));
}

add_action('wp_ajax_iu_metform_fresh_nonces', 'iu_metform_fresh_nonces');
add_action('wp_ajax_nopriv_iu_metform_fresh_nonces', 'iu_metform_fresh_nonces');

function iu_metform_nonce_refresh_script($tag, $handle) {
    static $printed = false;

    if ($printed || !in_array($handle, array('metform-app', 'metform-builder-frontend'), true)
        || is_admin() || !defined('LITESPEED_ON') || !LITESPEED_ON
        || !iu_metform_nonce_refresh_configured()) {
        return $tag;
    }

    $script = file_get_contents(IU_PLUGIN_PATH . 'assets/js/metform-nonce-refresh.js');
    if ($script === false) {
        return $tag;
    }

    $settings = wp_json_encode(array(
        'refreshUrl' => add_query_arg('action', 'iu_metform_fresh_nonces', admin_url('admin-ajax.php', 'relative')),
        'insertUrl'  => wp_make_link_relative(rest_url('metform/v1/entries/insert/')),
        'error'      => strpos(get_locale(), 'el') === 0
            ? 'Δεν ήταν δυνατή η ανανέωση του κωδικού ασφαλείας της φόρμας. Δοκιμάστε ξανά.'
            : 'Could not refresh the form security code. Please try again.',
    ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

    $printed = true;
    return wp_get_inline_script_tag($script . '(' . $settings . ');', array(
        'id'               => 'iu-metform-nonce-refresh',
        'data-no-optimize' => '1',
        'nowprocket'       => true,
    )) . $tag;
}

add_filter('script_loader_tag', 'iu_metform_nonce_refresh_script', 20, 2);
