<?php
// Run with php tests/dashboard-widgets.php
define('ABSPATH', __DIR__);
$options = array();
$admin = $staff = true;
$network = false;
$writes = $checks = 0;
function add_action(...$args) {}
function remove_action($hook, $callback) { $GLOBALS['removed'][$hook] = $callback; }
function current_user_can($cap) { return $GLOBALS['admin']; }
function is_network_admin() { return $GLOBALS['network']; }
function iu_is_istodata_user() { return $GLOBALS['staff']; }
function admin_url($path) { return 'https://example.test/wp-admin/' . $path; }
function wp_nonce_url($url, $action, $name) { return $url; }
function esc_url($value) { return htmlspecialchars($value); }
function esc_html($value) { return htmlspecialchars($value); }
function esc_attr($value) { return htmlspecialchars($value); }
function checked($value) { if ($value) echo ' checked'; }
function disabled($value) { if ($value) echo ' disabled'; }
function dashboard_markup($dashboard) {
    ob_start();
    iu_render_dashboard_settings($dashboard);
    return ob_get_clean();
}
function get_current_screen() { return (object) array('id' => is_network_admin() ? 'dashboard-network' : 'dashboard'); }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) {
    $GLOBALS['options'][$key] = $value;
    $GLOBALS['writes']++;
}
function delete_option($key) { unset($GLOBALS['options'][$key]); }
function wp_strip_all_tags($title, $breaks) { return trim(strip_tags($title)); }
function remove_meta_box($id, $screen, $context) {
    $GLOBALS['wp_meta_boxes'][$screen->id][$context]['core'][$id] = false;
}
function verify($ok, $message) {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    $GLOBALS['checks']++;
}
require dirname(__DIR__) . '/includes/dashboard-widgets.php';

$title = '<span class="hide-if-no-js">Quick Draft</span> <span class="hide-if-js">Your Recent Drafts</span>';
verify(iu_dashboard_widget_title('dashboard_quick_press', $title) === 'Quick Draft', 'No duplicate title');
$key = 'istodata_utilities_settings';
$options[$key]['dashboard'] = array('remove_activity' => 1, 'remove_welcome' => 1, 'remove_qode_news' => 1);
iu_migrate_dashboard_visibility();
iu_migrate_dashboard_visibility();
verify($writes === 1, 'Migrate once');
$d = $options[$key]['dashboard'];
verify(!iu_dashboard_visible($d, 'qi_addons_for_elementor_dashboard_widget', 'istodata'), 'Legacy aliases');
$boxes = array(
    'dashboard_activity' => array('title' => 'Activity'),
    'New.Widget' => array('title' => '<b>New &amp; other</b>'),
    'dashboard_rediscache' => array('title' => 'Redis'),
    'fluentsmtp_reports_widget' => array('title' => 'Reports'),
    'iu_support_widget' => array('title' => 'Support'),
    'iu_storage_widget' => array('title' => 'Storage'),
    'removed' => false,
);
$wp_meta_boxes['dashboard']['column4']['core'] = $boxes;
iu_dashboard_cleanup();
$catalog = iu_dashboard_catalog();
verify($catalog['New.Widget'] === 'New & other' && count($catalog) === 5, 'Dynamic titles and exclusions');
verify(isset($catalog['dashboard_activity']) && !$wp_meta_boxes['dashboard']['column4']['core']['dashboard_activity'], 'Discover before hiding');
verify($removed['welcome_panel'] === 'wp_welcome_panel', 'Welcome panel');
$wp_meta_boxes['dashboard']['column4']['core'] = $boxes;
iu_dashboard_cleanup();
verify($writes === 2, 'Stable catalog does not write');
$input = array('visibility' => array(
    md5('New.Widget') => array('others' => '0', 'istodata' => '0'),
    md5('dashboard_rediscache') => array('others' => '1'),
    md5('fluentsmtp_reports_widget') => array('others' => '1'),
    md5('unknown') => array('others' => '0'),
));
$html = dashboard_markup($d);
verify(substr_count($html, 'role="switch"') === 2 * count($catalog), 'Staff has two switches per widget');
verify(strpos($html, '>Διαχειριστές ISTODATA</th>') !== false && strpos($html, '>Υπόλοιποι χρήστες</th>') !== false, 'Both staff headers');
$staff = false;
$html = dashboard_markup($d);
verify(strpos($html, '>Ορατότητα</th>') !== false && substr_count($html, 'role="switch"') === count($catalog), 'One client column');
verify(strpos($html, '[istodata]') === false && strpos($html, 'Υπόλοιποι χρήστες') === false
    && strpos($html, 'Διαχειριστές ISTODATA') === false, 'No staff controls, labels or hidden inputs');
verify(substr_count($html, 'class="onlyMobile">Ορατότητα') === count($catalog)
    && substr_count($html, ' — Ορατότητα"') === count($catalog), 'Mobile and accessible client labels');
verify(substr_count($html, ' disabled') === 2, 'Restricted switches remain locked');
$d = iu_save_dashboard_settings($d, $input);
verify(!isset($d['visibility']['unknown']), 'Unknown ID');
verify(iu_dashboard_visible($d, 'New.Widget', 'istodata'), 'Protected column');
verify(!iu_dashboard_visible($d, 'New.Widget', 'others'), 'Allowed column');
foreach (array('dashboard_rediscache', 'fluentsmtp_reports_widget') as $id) {
    verify(!iu_dashboard_visible($d, $id, 'others'), 'Protected row');
}
$admin = false;
$staff = true;
$options[$key]['dashboard'] = $d;
$wp_meta_boxes['dashboard']['column4']['core'] = $boxes;
iu_dashboard_cleanup();
verify(!$wp_meta_boxes['dashboard']['column4']['core']['New.Widget'], 'Email alone is insufficient');
verify($writes === 2, 'Non-admin cannot replace catalog');
$admin = true;
$d = iu_save_dashboard_settings($d, $input);
verify(iu_dashboard_visible($d, 'dashboard_rediscache', 'others'), 'ISTODATA override');
verify(!iu_dashboard_visible($d, 'New.Widget', 'istodata'), 'ISTODATA column');
iu_reset_dashboard_catalog();
verify(count(iu_dashboard_catalog()) === 1 && iu_save_dashboard_settings($d, array()) === $d, 'Keep missing preferences');
$network = true;
$staff = false;
iu_dashboard_cleanup();
verify($wp_meta_boxes['dashboard-network']['normal']['core']['dashboard_rediscache'] === false, 'Network restriction');
echo "Passed $checks checks\n";
