<?php
/** Standalone Settings form regression checks. No WordPress installation or database required. */
define('ABSPATH', __DIR__ . '/');
define('IU_PLUGIN_PATH', dirname(__DIR__) . '/');
$agency = $manager = $acf = $write_ok = true;
$plugins = array('elementor/elementor.php', 'elementor-pro/elementor-pro.php', 'woocommerce/woocommerce.php');
$db = array(
    'hosting' => array('istodata_hosted' => true, 'storage_limit' => '5', 'site_suspended' => true),
    'additional' => array('acf_post_gallery' => true, 'typed_js_wp_rocket_exclude' => true,
        'elementor_image_gallery_post_types' => array('page', 'retired_type'), 'unknown' => 'kept'),
    'optimizations' => array('remove_attributes' => true, 'disable_metform_nonce_refresh' => true,
        'elementor_social_share_widget' => true),
    'woocommerce' => array('husky_archive_assets_only' => true),
    'dashboard' => array('visibility' => array('retired_widget' => array('others' => true))),
    'other' => array('opaque' => true),
);
class WP_Error {
    public $code, $key;
    public function __construct($code, $message, $key = null) { $this->code = $code; $this->key = $key; }
}
function is_wp_error($v) { return $v instanceof WP_Error; }
function add_action() {}
function add_filter() {}
function current_user_can($cap) { return $GLOBALS['manager']; }
function is_network_admin() { return false; }
function iu_is_istodata_user() { return $GLOBALS['agency']; }
function iu_is_acf_available() { return $GLOBALS['acf']; }
function iu_is_husky_active() { return false; }
function is_plugin_active($p) { return in_array($p, $GLOBALS['plugins'], true); }
function get_post_types() {
    $out = array();
    foreach (array('page', 'post', 'attachment', 'elementor_library', 'e-floating-buttons') as $slug) {
        $out[$slug] = (object) array('name' => $slug, 'label' => $slug);
    }
    if (!empty($GLOBALS['reactivated'])) $out['retired_type'] = (object) array('name' => 'retired_type');
    return $out;
}
function wp_unslash($v) { return is_array($v) ? array_map('wp_unslash', $v) : stripslashes($v); }
function wp_parse_url($v, $part) { return parse_url($v, $part); }
function sanitize_textarea_field($v) { return trim(strip_tags($v)); }
function esc_url_raw($v, $protocols) { return in_array(parse_url($v, PHP_URL_SCHEME), $protocols, true) ? $v : ''; }
function sanitize_key($v) { return preg_replace('/[^a-z0-9_-]/', '', strtolower($v)); }
function get_option($name, $fallback = false) {
    if ($name === 'iu_legacy_typed_js') return $GLOBALS['typed_access'] ?? $fallback;
    if ($name === 'istodata_utilities_settings') return $GLOBALS['db'];
    if ($name === 'iu_dashboard_catalog_istodata') return array('dashboard_rediscache' => 'Redis', 'fluentsmtp_reports_widget' => 'SMTP');
    return $fallback;
}
function add_option($name,$value,$unused,$autoload) {
    if ($name !== 'iu_legacy_typed_js' || $autoload || !$GLOBALS['write_ok'] || isset($GLOBALS['typed_access'])) return false;
    $GLOBALS['typed_access'] = $value;
    return true;
}
function update_option($name, $value) {
    if ($name !== 'istodata_utilities_settings' || !$GLOBALS['write_ok'] || $GLOBALS['db'] === $value) return false;
    $GLOBALS['db'] = $value;
    return true;
}
require IU_PLUGIN_PATH . 'includes/dashboard-widgets.php';
require IU_PLUGIN_PATH . 'includes/settings-fields.php';
require IU_PLUGIN_PATH . 'includes/settings-save.php';
$count = 0;
function check_save($condition, $why) {
    if (!$condition) throw new RuntimeException($why);
    ++$GLOBALS['count'];
}
function submit_kit($tab, $input, $expected = true, $extra = array()) {
    global $db;
    $before = $db;
    $_POST = $extra + array('iu_snapshot' => iu_kit_snapshot($tab, $db), 'iu_complete' => '1',
        'istodata_utilities_settings' => $input);
    $r = iu_kit_save($tab, $db);
    $actual = is_wp_error($r) ? $r->code : $r;
    check_save($expected === $actual, $tab . ' expected ' . $expected . ', got ' . $actual);
    if ($expected !== true) check_save($db === $before, 'Rejected form mutated option');
}

check_save(count(array_unique(array_column(iu_kit_fields(), 'key'))) === 83, 'Non-legacy field list');
$base = $db;
$edit = array('optimizations' => array('remove_attributes' => '0', 'disable_search' => '1', 'disable_metform_nonce_refresh' => '0'),
    'hosting' => array('site_suspended' => '0'), 'extra' => array('new' => '1'));
submit_kit('wp', $edit, 'iu_incomplete', array('iu_complete' => ''));
submit_kit('wp', $edit, 'iu_incomplete', array('iu_snapshot' => array()));
submit_kit('wp', array('optimizations' => array('disable_search' => array('1'))), 'iu_invalid');
submit_kit('mail', $edit, 'iu_forbidden');
$manager = false;
submit_kit('wp', $edit, 'iu_forbidden');
$manager = true;
$token = iu_kit_snapshot('wp', $db);
$db['other']['changed'] = 1;
submit_kit('wp', $edit, true, array('iu_snapshot' => $token));
$expected = $base;
$expected['other']['changed'] = 1;
$expected['optimizations']['disable_search'] = true;
check_save($db === $expected, 'Cross-tab input, unknown fields, or unrelated edits');
submit_kit('wp', $edit, 'iu_conflict', array('iu_snapshot' => $token));
submit_kit('wp', $edit, 'iu_conflict', array('iu_snapshot' => iu_kit_snapshot('admin', $db)));
submit_kit('wp', $edit);
$write_ok = false;
submit_kit('wp', array('optimizations' => array('disable_search' => '0')), 'iu_write_failed');
$write_ok = true;

$agency = false;
submit_kit('host', array('hosting' => array('istodata_hosted' => '0')), 'iu_forbidden');
$choices = array('istodata' => '0', 'others' => '0');
$dashboard = array('visibility' => array(md5('__iu_welcome') => $choices, md5('retired_widget') => $choices,
    md5('dashboard_rediscache') => array('others' => '1'), md5('fluentsmtp_reports_widget') => array('others' => '1')));
$db['dashboard']['documentation_url'] = 'https://legacy.test/';
submit_kit('host', array('dashboard' => array('documentation_url' => 'https://manual.test/')), 'iu_forbidden');
submit_kit('admin', array('dashboard' => $dashboard + array('documentation_url' => 'https://manual.test/')));
check_save($db['dashboard']['visibility'] === array('retired_widget' => array('others' => true), '__iu_welcome' => array('others' => false)), 'Widget permissions');
check_save($db['dashboard']['documentation_url'] === 'https://legacy.test/', 'Widget edits cannot overwrite legacy guide');
$agency = true;
$admin_token = iu_kit_snapshot('admin', $db);
submit_kit('host', array('dashboard' => array('documentation_url' => 'ftp://invalid.test')), 'iu_invalid');
submit_kit('host', array('dashboard' => array('documentation_url' => 'https://manual.test/')));
check_save($db['dashboard']['documentation_url'] === 'https://manual.test/' && !isset($db['hosting']['documentation_url']), 'Guide retains legacy storage');
check_save($admin_token === iu_kit_snapshot('admin', $db), 'Guide independent of widget form');
foreach (array('0', '-1', '0.11', 'x', array()) as $limit) {
    submit_kit('host', array('hosting' => array('storage_limit' => $limit, 'observations' => 'draft')), 'iu_invalid');
    check_save(iu_kit_draft('host', $db)['hosting']['observations'] === 'draft', 'Retain draft on validation failure');
}
submit_kit('host', array('hosting' => array('istodata_hosted' => '0', 'storage_limit' => '0', 'site_suspended' => '1'), 'dashboard'=>array('documentation_url'=>'')));
check_save($db['dashboard']['documentation_url'] === 'https://manual.test/', 'Hidden guide retained');
check_save(!$db['hosting']['site_suspended'] && $db['hosting']['storage_limit'] === '5', 'Hosting off must clear suspension only');
$agency = false;
submit_kit('host', array('hosting' => array('istodata_hosted' => '1', 'observations' => 'blocked')), 'iu_forbidden');
$agency = true;
submit_kit('host', array('hosting' => array('istodata_hosted' => '1', 'storage_limit' => '0.1', 'observations' => ' <b>OK</b> ')));
submit_kit('perf', array('hosting'=>array('image_format_cache'=>'bad')), 'iu_invalid');
submit_kit('perf', array('hosting'=>array('image_format_cache'=>'1')), 'iu_invalid');
$db['hosting']['image_format_cache'] = 'compressx/compressx.php';
submit_kit('perf', array('hosting'=>array('image_format_cache'=>'1')));
check_save($db['hosting']['image_format_cache'] === 'compressx/compressx.php', 'Unchanged image adapter preserved without regeneration');
submit_kit('host', array('hosting'=>array('image_format_cache'=>'1', 'storage_limit'=>'6')));
check_save($db['hosting']['storage_limit'] === '6' && $db['hosting']['image_format_cache'] === 'compressx/compressx.php',
    'Changing storage limit preserves the confirmed image adapter');
submit_kit('host', array('hosting'=>array('storage_limit'=>'0.1')));
check_save($db['hosting']['image_format_cache'] === 'compressx/compressx.php', 'Partial Hosting save preserves image adapter');
$_POST['istodata_utilities_settings'] = array('hosting'=>array('image_format_cache'=>'0'));
check_save(iu_kit_draft('perf', $db)['hosting']['image_format_cache'] === 'compressx/compressx.php', 'Failed save preserves Legacy owner');
$stale = iu_kit_snapshot('perf', $db);
$db['hosting']['image_format_cache'] = false;
submit_kit('perf', array('hosting'=>array('image_format_cache'=>'0')), 'iu_conflict', array('iu_snapshot'=>$stale));
$db['hosting']['image_format_cache'] = 'compressx/compressx.php';
$agency = false;
submit_kit('perf', array('hosting'=>array('image_format_cache'=>'0')), 'iu_forbidden');
submit_kit('perf', array());
$agency = true;
submit_kit('host', array('hosting'=>array('image_format_cache'=>'0')));
check_save($db['hosting']['image_format_cache'] === 'compressx/compressx.php', 'Only Performance owns Legacy');
function iu_image_save($next, $current) {
    check_save($current['hosting']['image_format_cache'] === 'compressx/compressx.php' &&
        $next['hosting']['image_format_cache'] === false, 'Legacy OFF dispatched from Performance');
    return update_option('istodata_utilities_settings',$next);
}
submit_kit('perf', array('optimizations'=>array('native_image_resizing'=>'1'), 'hosting'=>array('image_format_cache'=>'1')));
check_save($db['hosting']['image_format_cache'] === 'compressx/compressx.php', 'Native resize preserves the Legacy adapter');
submit_kit('perf',array('hosting'=>array('image_format_cache'=>'0')));
check_save($db['optimizations']['native_image_resizing'] === true, 'Legacy rollback preserves native resizing');
check_save(!$db['hosting']['image_format_cache'], 'Legacy disabled');
unset($db['hosting']['image_format_cache']);
check_save($db['hosting']['storage_limit'] === '0.1' && $db['hosting']['observations'] === 'OK', 'Hosting inputs');
check_save($db['dashboard']['documentation_url'] === 'https://manual.test/', 'Guide retained after reactivation');
submit_kit('host', array('dashboard'=>array('documentation_url'=>'')));
check_save($db['dashboard']['documentation_url'] === '', 'Explicitly clear guide');
submit_kit('el',array('additional'=>array('acf_post_gallery'=>'0')));
check_save($db['additional']['acf_post_gallery'],'ACF removed from Elementor writes');
submit_kit('admin',array('additional'=>array('acf_simple_repeater'=>'1')));
check_save($db['additional']['acf_simple_repeater'],'ACF saved in admin');
$token = iu_kit_snapshot('admin',$db);
$acf = false;
submit_kit('admin',array(), 'iu_conflict',array('iu_snapshot'=>$token));
submit_kit('admin',array('additional'=>array('acf_simple_repeater'=>'0')));
check_save($db['additional']['acf_simple_repeater'],'Hidden ACF retained');
submit_kit('el', array('additional' => array('acf_post_gallery' => '0', 'elementor_social_share_widget' => '0')));
check_save($db['additional']['acf_post_gallery'] && !$db['additional']['elementor_social_share_widget'] && !$db['optimizations']['elementor_social_share_widget'], 'Disabled ACF or Social Share mirror');
$types = 'elementor_image_gallery_post_types';
$token = iu_kit_snapshot('el', $db);
$reactivated = true;
submit_kit('el', array('additional' => array('elementor_image_gallery' => '1', $types => array('', 'page'))),
    'iu_conflict', array('iu_snapshot' => $token));
$reactivated = false;
submit_kit('el', array('additional' => array('elementor_image_gallery' => '0', $types => array(''))));
check_save($db['additional'][$types] === array('page', 'retired_type'), 'Hidden gallery child');
foreach (array('attachment', 'elementor_library', 'e-floating-buttons', 'unknown', array()) as $type) {
    submit_kit('el', array('additional' => array('elementor_image_gallery' => '1', $types => array('', $type))), 'iu_invalid');
}
submit_kit('el', array('additional' => array('elementor_image_gallery' => '1', $types => array('', 'post', 'post'))));
check_save($db['additional'][$types] === array('retired_type', 'post'), 'Gallery retains temporarily unavailable types');
submit_kit('el', array('additional' => array($types => array(''))));
check_save($db['additional'][$types] === array('retired_type'), 'Explicit empty gallery selection');
submit_kit('perf', array('optimizations' => array('disable_metform_nonce_refresh' => '0'), 'additional' => array('typed_js' => '0', 'typed_js_wp_rocket_exclude' => '0')));
check_save($db['optimizations']['disable_metform_nonce_refresh'] && $db['additional']['typed_js_wp_rocket_exclude'], 'Missing MetForm and Typed.js child');
$db['additional']['elementor_typed_widget'] = true;
$plugins[] = 'wp-rocket/wp-rocket.php';
check_save(!iu_kit_remember_typed_js($db) && !isset($typed_access), 'Neither Elementor nor WP Rocket confers legacy access');
submit_kit('perf', array('additional'=>array('typed_js'=>'1','typed_js_wp_rocket_exclude'=>'0'),'iu_legacy_typed_js'=>'1'));
check_save(empty($db['additional']['typed_js']) && $db['additional']['typed_js_wp_rocket_exclude'] && !isset($typed_access), 'Hidden legacy controls cannot be enabled by POST');
$db['additional']['typed_js'] = true;
check_save(count(iu_kit_fields()) === 85, 'Existing active site qualifies before migration');
$write_ok = false;
submit_kit('perf',array('additional'=>array('typed_js'=>'0')),'iu_write_failed');
check_save(!isset($typed_access) && $db['additional']['typed_js'], 'Failed migration preserves active state');
$write_ok = true;
check_save(iu_kit_remember_typed_js($db) && iu_kit_remember_typed_js($db) && $typed_access === 1,'Idempotent upgrade');
submit_kit('perf', array('additional'=>array('typed_js'=>'0','typed_js_wp_rocket_exclude'=>'0')));
check_save(!$db['additional']['typed_js'] && $db['additional']['typed_js_wp_rocket_exclude'] && count(iu_kit_fields()) === 85,'Deactivation keeps access and child preference');
submit_kit('perf',array('additional'=>array('typed_js'=>'1')));
check_save($db['additional']['typed_js'] && $db['additional']['elementor_typed_widget'],'Reactivation independent of widget');
unset($typed_access);
submit_kit('perf',array('additional'=>array('typed_js'=>'0')));
check_save($typed_access === 1 && !$db['additional']['typed_js'],'First save also guarantees future access');
submit_kit('woo', array('woocommerce' => array('husky_archive_assets_only' => '0', 'disable_product_tags' => '1')));
check_save($db['woocommerce']['husky_archive_assets_only'] && $db['woocommerce']['disable_product_tags'], 'WooCommerce scope');
$plugins = array();
submit_kit('el', array('additional' => array('elementor_image_gallery' => '0')), 'iu_forbidden');
submit_kit('woo', array('woocommerce' => array('disable_product_tags' => '0')), 'iu_forbidden');
submit_kit('admin', array('additional'=>array($types=>array('', 'post'))));
check_save(in_array('post',$db['additional'][$types],true),'Gallery metabox without Elementor');
submit_kit('admin', array('additional'=>array('elementor_image_gallery'=>'0')));
submit_kit('admin', array('additional'=>array('elementor_image_gallery'=>'1')));
check_save(!$db['additional']['elementor_image_gallery'],'No new gallery without Pro');
$db['additional']['elementor_simple_repeater_widget'] = true;
$plugins = array('elementor/elementor.php');
submit_kit('el', array('additional'=>array('elementor_simple_repeater_widget'=>'0')));
submit_kit('el', array('additional'=>array('elementor_simple_repeater_widget'=>'1')));
check_save(!$db['additional']['elementor_simple_repeater_widget'],'Existing widget manageable without ACF');
$plugins[] = 'wp-rocket/wp-rocket.php';
submit_kit('perf',array('optimizations'=>array('disable_wp_rocket_page_cache'=>'1')));
$plugins = array();
submit_kit('perf',array('optimizations'=>array('disable_wp_rocket_page_cache'=>'0')));
check_save($db['optimizations']['disable_wp_rocket_page_cache'],'Missing provider retains preference');
$plugins[] = 'wp-rocket/wp-rocket.php';
submit_kit('perf',array('optimizations'=>array('disable_wp_rocket_page_cache'=>'0')));
check_save(!$db['optimizations']['disable_wp_rocket_page_cache'],'Reactivated provider restores editability');
$db['optimizations']['limit_post_revisions'] = true;
$revision = array_column(iu_kit_fields(), null, 'key')['limit_post_revisions'];
check_save(!iu_kit_field_value($revision, $db), 'Legacy checkbox needs activation');
$previous = $db;
submit_kit('admin', array('optimizations'=>array('limit_post_revisions'=>'0', 'revision_limit_confirmed'=>'1')));
check_save($db === $previous, 'Unrelated save preserves legacy flag and cannot forge confirmation');
submit_kit('admin', array('optimizations'=>array('limit_post_revisions'=>'1')));
check_save(iu_kit_field_value($revision, $db), 'Confirmed limit active');
submit_kit('admin', array('optimizations'=>array('limit_post_revisions'=>'0')));
check_save(!$db['optimizations']['limit_post_revisions'] && !isset($db['optimizations']['revision_limit_confirmed']), 'Limit disabled');
foreach (array('1', '0') as $value) {
    submit_kit('perf', array('optimizations'=>array('native_image_resizing'=>$value)));
    check_save($db['optimizations']['native_image_resizing'] === (bool) $value, 'Native resizing opt-in');
}
echo "Settings save: $count checks passed.\n";
