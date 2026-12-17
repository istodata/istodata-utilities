<?php
// Run in a separate process for each immutable WP_POST_REVISIONS override.
define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/includes/settings-runtime.php';
require dirname(__DIR__) . '/includes/settings-storage.php';
function get_option($name, $fallback = false) {
    return $name === 'istodata_utilities_settings' ? $GLOBALS['settings'] : $fallback;
}
function current_user_can($cap) { return $cap === 'manage_options'; }
function wp_verify_nonce($token, $scope) { return $token === $scope; }
function wp_die($message, $title, $args) { throw new RuntimeException('deny', $args['response']); }
function wp_send_json_error($data, $code) { throw new RuntimeException('deny', $code); }
function iu_start_smart_storage_calculation() { throw new RuntimeException('start', 200); }
function expect_code($query, $allowed, $expected) {
    $_GET = $query;
    try {
        iu_kit_storage_actions($allowed);
    } catch (RuntimeException $e) {
        if ($e->getCode() === $expected) return;
        throw $e;
    }
    throw new Exception('Missing storage response');
}
$settings = array('hosting'=>array('istodata_hosted'=>false));
foreach (iu_kit_storage_nonces() as $key => $nonce) {
    if ($key === 'clear_update_cache') continue;
    expect_code(array($key=>'1', '_wpnonce'=>$nonce), true, 403);
}
expect_code(array('iu_storage_poll'=>'iu_storage_poll'), true, 403);
$settings['hosting']['istodata_hosted'] = true;
$query = array('recalc_storage'=>'1', '_wpnonce'=>'iu_recalc_storage');
expect_code($query, false, 403);
expect_code(array('_wpnonce'=>'bad') + $query, true, 403);
expect_code($query, true, 200);
foreach (array(false, true) as $legacy) {
    $settings['optimizations'] = array('limit_post_revisions'=>$legacy);
    iu_kit_apply_revision_limit();
    if (defined('WP_POST_REVISIONS')) throw new Exception('Unexpected limit on upgrade');
}
$settings['optimizations']['revision_limit_confirmed'] = true;
if (isset($argv[1])) define('WP_POST_REVISIONS', json_decode($argv[1]));
$expected = defined('WP_POST_REVISIONS') ? WP_POST_REVISIONS : 10;
iu_kit_apply_revision_limit();
if (WP_POST_REVISIONS !== $expected) throw new Exception('Wrong limit');
echo 'Settings runtime passed, revisions = ', var_export($expected, true), PHP_EOL;
