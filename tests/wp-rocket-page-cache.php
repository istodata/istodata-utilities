<?php

define('ABSPATH', __DIR__);
$site = 1;
$options = array(1 => array('optimizations' => array('remove_wp_rocket_options' => '1')));
$hooks = array();
$rocket_loaded = false;
$purges = array();
$notice_scripts = array();

function add_filter($hook, $callback, $priority = 10, $accepted_args = 1) {
    $GLOBALS['hooks'][$hook][] = array($callback, $accepted_args);
}

function add_action($hook, $callback, $priority = 10, $accepted_args = 1) {
    add_filter($hook, $callback, $priority, $accepted_args);
}

function run_action($hook, ...$args) {
    foreach ($GLOBALS['hooks'][$hook] ?? array() as list($callback, $accepted_args)) {
        $callback(...array_slice($args, 0, $accepted_args));
    }
}

function get_current_blog_id() {
    return $GLOBALS['site'];
}

function get_option($name, $default) {
    return $GLOBALS['options'][get_current_blog_id()] ?? $default;
}

function did_action($hook) {
    return (int) $GLOBALS['rocket_loaded'];
}

function rocket_clean_domain() {
    $GLOBALS['purges'][] = get_current_blog_id();
}

function wp_print_inline_script_tag($script) {
    $GLOBALS['notice_scripts'][] = $script;
}

function save_settings($settings) {
    $site = get_current_blog_id();
    $previous = $GLOBALS['options'][$site] ?? null;
    $GLOBALS['options'][$site] = $settings;
    if ($previous === null) {
        run_action('add_option_istodata_utilities_settings', 'istodata_utilities_settings', $settings);
    } elseif ($previous !== $settings) {
        run_action('update_option_istodata_utilities_settings', $previous, $settings, 'istodata_utilities_settings');
    }
}

function generate_cache() {
    $generate = true;
    foreach ($GLOBALS['hooks']['do_rocket_generate_caching_files'] as list($callback)) {
        $generate = $callback($generate);
    }
    return $generate;
}

function check($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

require __DIR__ . '/../includes/wp-rocket-page-cache.php';

$enabled = array('optimizations' => array('disable_wp_rocket_page_cache' => '1'));
check(generate_cache(), 'Legacy settings must default to OFF.');
save_settings($enabled);
check(!generate_cache() && !$purges, 'Arm the filter before Rocket loads and wait for its purge API.');
$rocket_loaded = true;
run_action('wp_rocket_loaded');
check($purges === array(1), 'Purge once when Rocket becomes ready in the transition request.');
save_settings($enabled + array('dashboard' => array('hide_news' => '1')));
check($purges === array(1), 'Unrelated saves must not purge.');

$site = 2;
check(generate_cache(), 'An opted-in site must not affect another site.');
save_settings($enabled);
check(!generate_cache() && $purges === array(1, 2), 'First settings insert must purge once.');
$site = 1;
save_settings(array());
check(generate_cache() && $purges === array(1, 2), 'Turning OFF must restore the default without a purge.');
add_filter('do_rocket_generate_caching_files', static function () { return false; });
check(!generate_cache(), 'The official helper can still disable caching while Kit is OFF.');
save_settings($enabled);
check(!generate_cache() && $purges === array(1, 2, 1), 'Both filters can coexist during handoff.');

$filter_notice = $hooks['rocket_plugins_to_deactivate'][0][0];
$lite_speed = 'litespeed-cache/litespeed-cache.php';
$other_plugin = 'other-cache/other-cache.php';
$conflicts = array('litespeed' => $lite_speed, 'other' => $other_plugin);
check($filter_notice($conflicts) === $conflicts, 'Keep the notice list when LiteSpeed is absent.');
define('WP_ROCKET_VERSION', '3.24.2');
run_action('admin_footer');
check(!$notice_scripts, 'Do not print the notice filter when LiteSpeed is absent.');
define('LSCWP_V', '7.9.4');
check($filter_notice($conflicts) === $conflicts, 'Keep the notice list when LiteSpeed page caching is off.');
run_action('admin_footer');
check(!$notice_scripts, 'Do not filter the LiteSpeed notice without LiteSpeed page caching.');
define('LITESPEED_ON', true);
check($filter_notice($conflicts) === array('other' => $other_plugin), 'Remove only LiteSpeed and preserve other conflict keys.');
check($filter_notice(array($lite_speed)) === array(), 'Remove the notice when LiteSpeed is the only listed plugin.');
run_action('admin_footer');
check(count($notice_scripts) === 1, 'Print the LiteSpeed notice filter when the caches are split.');
$site = 3;
check($filter_notice($conflicts) === $conflicts, 'Keep the notice list on a site that has not opted in.');
run_action('admin_footer');
check(count($notice_scripts) === 1, 'Keep the LiteSpeed notice on a site that has not opted in.');

echo "WP Rocket page cache checks passed.\n";
