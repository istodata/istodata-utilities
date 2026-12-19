<?php
// Render the real overview against isolated WordPress and integration fixtures.
define('ABSPATH', __DIR__ . '/');
define('GB_IN_BYTES', 1073741824);
function add_action() {}
function wp_timezone() { return new DateTimeZone('UTC'); }
require dirname(__DIR__) . '/includes/storage-worker.php';
require dirname(__DIR__) . '/includes/settings-page.php';
function is_plugin_active($plugin) { return true; }
function iu_is_acf_available() { return true; }
function iu_is_husky_active() { return true; }
function iu_is_istodata_user() { return true; }
function current_user_can($cap) { return true; }
function admin_url($path) { return 'https://example.test/wp-admin/' . $path; }
function home_url() { return 'https://example.test'; }
function wp_parse_url($url, $component) { return parse_url($url, $component); }
function esc_html($s) { return htmlspecialchars($s, ENT_QUOTES); }
function esc_attr($s) { return esc_html($s); }
function esc_url($s) { return esc_html($s); }
function get_option($key, $default=false) { return $GLOBALS['options'][$key] ?? $default; }
function iu_format_bytes($value) { return $value . ' B'; }
function number_format_i18n($v, $digits) { return number_format($v, $digits); }
function iu_get_storage_breakdown() {
    return array('total'=>get_option('iu_storage_used', 0), 'files_with_overhead'=>0, 'database'=>0, 'overhead_percent'=>0);
}
function current_time($type) { return time(); }
function iu_elementor_runtime_pair() { return array(); }
function iu_elementor_feature_supported($feature, $pair) { return false; }
function iu_metform_nonce_refresh_reason() { return 'MetForm'; }
function iu_metform_version_supported() { return false; }
class IU_Outgoing_Email_Control {
    public static $mode = 'disabled';
    public static function effective_mode() { return self::$mode; }
}
function overview_html($settings, $exclude = array()) {
    $GLOBALS['options']['istodata_utilities_settings'] = $settings;
    ob_start();
    iu_kit_overview(array_diff_key(iu_kit_tabs(), array_flip($exclude)), $settings);
    return ob_get_clean();
}
function expect_status($html, $tab, $label, $color, $warn) {
    foreach (explode('<div class="item"', $html) as $row) {
        if (strpos($row, '<b>'.$tab.'</b>') === false) continue;
        if (strpos($row, 'data-warn="'.(int)$warn.'"') !== false &&
            strpos($row, 'class="chip '.$color.'">'.$label.'</span>') !== false) return;
    }
    throw new Exception($tab . ' expected ' . $label);
}
$settings = array('optimizations'=>array('disable_image_sizes'=>true));
$html = overview_html($settings);
expect_status($html, 'Απόδοση', '1 επιλεγμένο', 'blue', false);
if (strpos($html, 'Με προειδοποιήσεις') === false || strpos($html, 'iu-banner') !== false ||
    strpos($html, 'Χρειάζεται έλεγχο') !== false) throw new Exception('Unexpected warning');
$settings['optimizations']['ewww_picture_webp_wp_rocket_lazyload'] = true;
expect_status(overview_html($settings), 'Απόδοση', 'Προρύθμιση', 'orange', true);
$settings['optimizations']['disable_metform_nonce_refresh'] = true;
$settings['optimizations']['elementor_fragment_cache'] = true;
$settings['optimizations']['disable_search'] = true;
$settings['woocommerce'] = array('enable_sku_search'=>true, 'catalog_disable_add_to_cart'=>true);
$html = overview_html($settings);
expect_status($html, 'Απόδοση', 'Παράκαμψη', 'orange', true);
expect_status($html, 'Elementor', 'Παράκαμψη', 'orange', true);
expect_status($html, 'WooCommerce', 'Προσθήκη στο καλάθι ανενεργή', 'orange', true);
expect_status($html, 'WordPress', 'Σύγκρουση αναζήτησης', 'orange', true);
$settings['woocommerce']['catalog_disable_cart_checkout'] = true;
$settings['hosting'] = array('istodata_hosted'=>true, 'storage_limit'=>1);
$options['iu_storage_queue_status'] = array('status'=>'pending','last_processed'=>'2020-01-01 10:00:00');
expect_status(overview_html($settings), 'Φιλοξενία', 'Καθυστέρηση μέτρησης', 'orange', true);
$options['iu_storage_used'] = GB_IN_BYTES;
expect_status(overview_html($settings), 'Φιλοξενία', 'Εξαντλήθηκε ο χώρος', 'red', true);
$settings['hosting']['site_suspended'] = true;
IU_Outgoing_Email_Control::$mode = 'block';
$html = overview_html($settings);
expect_status($html, 'Φιλοξενία', 'Σε αναστολή', 'red', true);
expect_status($html, 'WooCommerce', 'Checkout ανενεργό', 'orange', true);
expect_status($html, 'Email', 'Αποκλεισμός email', 'orange', true);
foreach (array('Έχει καλυφθεί', 'Η μέτρηση χώρου καθυστερεί', 'Αποκλείεται η προσθήκη', '503') as $text) {
    if (strpos($html, $text) === false) throw new Exception('Missing detail: '.$text);
}
IU_Outgoing_Email_Control::$mode = 'redirect';
$html = overview_html($settings, array('host','woo'));
expect_status($html, 'Email', 'Ανακατεύθυνση', 'blue', false);
expect_status($html, 'WordPress', '1 επιλεγμένο', 'blue', false);
if (strpos($html, '503') !== false || strpos($html, 'Checkout ανενεργό') !== false) throw new Exception('Hidden tab');
echo "Overview status and filter checks passed.\n";
