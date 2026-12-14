<?php

define('ABSPATH', __DIR__);
define('IU_PLUGIN_PATH', dirname(__DIR__) . '/');
$server_on = !in_array('--server-off', $argv, true);
$litespeed_plugin = !in_array('--no-litespeed', $argv, true);
if ($litespeed_plugin) {
    define('LSCWP_V', '7.9.5');
}
define('LITESPEED_ON', $server_on);

$version = $argv[1] ?? '4.3.9';
if ($version !== 'inactive') {
    define('METFORM_VERSION', $version);
}

$options = array('litespeed.conf.cache' => '1');
$hooks = array();
$response = null;
$no_cache = false;
$admin = false;

function get_option($key, $default = false) {
    return $GLOBALS['options'][$key] ?? $default;
}

function add_action($name, $callback) {
    $GLOBALS['hooks'][$name] = $callback;
}

function add_filter($name, $callback, $priority, $accepted_args) {
    $GLOBALS['hooks'][$name] = $callback;
}

function apply_filters($name, $value) {
    return $name === 'litespeed_conf' && $value === 'cache'
        ? ($GLOBALS['options']['litespeed.conf.cache'] ?? $value)
        : $value;
}

function nocache_headers() {
    $GLOBALS['no_cache'] = true;
}

function wp_send_json_success($data) {
    $GLOBALS['response'] = $data;
}

function wp_create_nonce($action) {
    return "nonce-$action";
}

function is_admin() {
    return $GLOBALS['admin'];
}

function wp_json_encode($value, $flags) {
    return json_encode($value, $flags);
}

function add_query_arg($key, $value, $url) {
    return "$url?$key=$value";
}

function admin_url($path, $scheme) {
    return "/wp-admin/$path";
}

function wp_make_link_relative($url) {
    return $url;
}

function rest_url($path) {
    return "/wp-json/$path";
}

function get_locale() {
    return 'el_GR';
}

function wp_get_inline_script_tag($script, $attributes) {
    return '<script id="' . $attributes['id'] . '" data-no-optimize="' . $attributes['data-no-optimize']
        . '"' . ($attributes['nowprocket'] ? ' nowprocket' : '') . '>' . $script . '</script>';
}

function expect($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "$message\n");
        exit(1);
    }
}

require IU_PLUGIN_PATH . 'includes/metform-nonce-refresh.php';

$render = $hooks['script_loader_tag'];
$endpoint = $hooks['wp_ajax_nopriv_iu_metform_fresh_nonces'];
$tag = '<script src="/metform.js"></script>';
expect($hooks['wp_ajax_iu_metform_fresh_nonces'] === $endpoint, 'Both AJAX contexts need the same handler');
expect($render($tag, 'contact-form-7') === $tag, 'Unrelated script handles must pass through');

if ($version !== '4.3.9') {
    expect($render($tag, 'metform-app') === $tag, "Unexpected helper for MetForm $version");
    $endpoint();
    expect($no_cache && $response === array('enabled' => false), "Unexpected nonce refresh for $version");
    echo "Inactive as expected for MetForm $version\n";
    exit;
}

if (!$server_on || !$litespeed_plugin) {
    expect($render($tag, 'metform-app') === $tag, 'The helper requires active LiteSpeed server page cache');
    echo "Inactive without LiteSpeed page cache\n";
    exit;
}

$options['litespeed.conf.cache'] = '';
expect($render($tag, 'metform-app') === $tag, 'Disabled page cache must suppress the helper');
unset($options['litespeed.conf.cache']);
expect($render($tag, 'metform-app') === $tag, 'An unanswered LiteSpeed setting lookup must fail closed');
$options['litespeed.conf.cache'] = '1';

$options['istodata_utilities_settings']['optimizations']['disable_metform_nonce_refresh'] = '1';
expect($render($tag, 'metform-app') === $tag, 'Site opt-out must suppress the helper');
$endpoint();
expect($no_cache && $response === array('enabled' => false), 'Cached pages must receive the OFF response without nonces');
unset($options['istodata_utilities_settings']);

// Model the older site-specific helper being present on a separately bootstrapped site.
if (in_array('--legacy', $argv, true)) {
    function metrica_metform_fresh_nonces() {}
    expect($render($tag, 'metform-app') === $tag, 'The Kit must coexist with the site-specific helper');
    $endpoint();
    expect($response === array('enabled' => false), 'The Kit must not issue nonces while the legacy helper owns the flow');
    echo "Legacy helper takes precedence\n";
    exit;
}

$admin = true;
expect($render($tag, 'metform-app') === $tag, 'Administration must bypass the helper');
$admin = false;
$endpoint();
expect($response === array(
    'enabled' => true,
    'formNonce' => 'nonce-form_nonce',
    'restNonce' => 'nonce-wp_rest',
), 'The endpoint must issue both nonces for an eligible site');

$rendered = $render($tag, 'metform-builder-frontend');
$helper_position = strpos($rendered, 'iu-metform-nonce-refresh');
expect($helper_position !== false && $helper_position < strpos($rendered, $tag), 'Helper must precede the MetForm bundle');
expect(strpos($rendered, 'data-no-optimize="1" nowprocket') !== false, 'Optimizers must preserve helper execution order');
expect($render($tag, 'metform-app') === $tag, 'Only the first MetForm bundle gets a helper');
echo "MetForm automatic activation, opt-out, AJAX and asset checks passed\n";
