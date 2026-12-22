<?php
// Lightweight controller and markup tests for roles and plugins absent from the dev site.
define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/includes/settings-page.php';

$agency = true;
$manager = true;
function current_user_can($cap) { return $cap === 'manage_options' && $GLOBALS['manager']; }
$plugins = array('woocommerce/woocommerce.php', 'elementor/elementor.php');
$settings = array('hosting'=>array('istodata_hosted'=>true));
function iu_is_istodata_user() { return $GLOBALS['agency']; }
function is_plugin_active($plugin) { return in_array($plugin, $GLOBALS['plugins'], true); }
function iu_is_husky_active() { return is_plugin_active('woof'); }
function iu_is_acf_available() { return is_plugin_active('acf'); }
function taxonomy_exists($slug) { return $slug === 'product_brand' && !empty($GLOBALS['brands']); }
function iu_dashboard_catalog() { return array('demo'=>'Activity'); }
function get_post_types($args, $output) {
    return array('post'=>(object)array('label'=>'Posts'), 'real_brides'=>(object)array('label'=>'Real Brides'));
}
function get_option($key, $default=false) { if ($key === 'iu_image_recovery') return $GLOBALS['recovery'] ?? $default; return $key === 'istodata_utilities_settings' ? $GLOBALS['settings'] : $default; }
function admin_url($path) { return 'https://example.test/wp-admin/' . $path; }
function wp_unslash($value) { return $value; }
function wp_create_nonce($action) { return 'fixture'; }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/','',strtolower($value)); }
function add_query_arg($key,$value,$url=null) {
    if (is_array($key)) {
        foreach ($key as $name=>$item) $value = add_query_arg($name,$item,$value);
        return $value;
    }
    $parts = explode('#',$url);
    return $parts[0] . (strpos($parts[0],'?') === false?'?':'&') . "$key=$value" . (isset($parts[1])?'#'.$parts[1]:'');
}
function esc_attr($value) { return htmlspecialchars($value, ENT_QUOTES); }
function esc_html($value) { return esc_attr($value); }
function esc_url($value) { return esc_attr($value); }
function selected($value,$current) { if ($value === $current) echo 'selected'; }
function mobile_navigation_html($tabs,$tab) {
    ob_start();
    iu_kit_mobile_navigation($tabs,$tab);
    return ob_get_clean();
}
function disabled($value,$expected=true,$echo=true) {
    $s = $value === $expected ? ' disabled' : '';
    if ($echo) echo $s;
    return $s;
}
function checked($value) { if ($value) echo ' checked'; }
function verify_navigation($ok, $label) {
    if (!$ok) throw new RuntimeException($label);
    ++$GLOBALS['checks'];
}
$checks = 0;
define('WP_POST_REVISIONS', true);
ob_start();
iu_kit_render_field(array_column(iu_kit_fields(), null, 'key')['limit_post_revisions'], $settings);
$revision_html = ob_get_clean();
verify_navigation(strpos(strip_tags($revision_html), 'Τώρα · Απεριόριστες αναθεωρήσεις') !== false
    && strpos(strip_tags($revision_html), 'WP_POST_REVISIONS') === false
    && strpos($revision_html, 'title="WP_POST_REVISIONS = true"') !== false, 'Plain revision limit and technical tooltip');
ob_start();
iu_kit_render_field(array_column(iu_kit_fields(), null, 'key')['limit_post_revisions'],
    array('optimizations'=>array('limit_post_revisions'=>true)));
verify_navigation(ob_get_clean() === $revision_html, 'Legacy selection stays unchecked without an extra migration hint');
$tabs = iu_kit_tabs();
verify_navigation(count($tabs) === 8,'All modules');
foreach ($tabs as $tab=>$label) {
    parse_str(parse_url(iu_kit_url($tab),PHP_URL_QUERY), $_GET);
    verify_navigation(iu_kit_current_tab($tabs)===$tab, 'Canonical tab ' . $tab);
    $mobile = mobile_navigation_html($tabs,$tab);
    verify_navigation(strpos($mobile, 'value="' . $_GET['tab'] . '" selected>') !== false, 'Mobile selection ' . $tab);
}
verify_navigation(strpos($mobile, 'action="' . admin_url('options-general.php') . '" method="get"') !== false
    && strpos($mobile, 'name="page" value="istodata-utilities"') !== false
    && strpos($mobile, 'name="tab"') !== false && strpos($mobile, 'type="submit"') !== false, 'Native GET form without JavaScript');
verify_navigation(strpos(mobile_navigation_html($tabs,'additional'),'selected disabled>') !== false,'Legacy page allows navigating to overview');
foreach (array('wordpress'=>'wp','additional'=>'additional','unknown'=>'home') as $slug=>$tab) {
    $_GET = array('tab'=>$slug);
    verify_navigation(iu_kit_current_tab($tabs)===$tab,'Legacy route ' . $slug);
}
$basic = $plugins;
$plugins = array_merge($basic, array('elementor-pro/elementor-pro.php','acf','woof','wp-rocket/wp-rocket.php',
    'sitepress-multilingual-cms/sitepress.php','complianz-gdpr/complianz-gpdr.php','metform/metform.php',
    'litespeed-cache/litespeed-cache.php','ewww-image-optimizer/ewww-image-optimizer.php','seo-by-rankmath/rank-math.php'));
$settings['additional']['elementor_image_gallery'] = true;
$index = iu_kit_search_index($tabs);
verify_navigation(count($index)===86,'83 fields, widget table, storage and email');
verify_navigation(!array_intersect(array_column($index,'key'),array('typed_js','typed_js_wp_rocket_exclude')), 'No legacy search results on new sites');
verify_navigation(in_array('elementor_typed_widget',array_column($index,'key'),true),'Elementor widget still searchable');
verify_navigation(array_column($index,'label','key')['widgetTable']==='Widgets πίνακα ελέγχου','Unified widget heading');
verify_navigation(array_column($index,'section','key')['widgetTable']==='Πίνακας ελέγχου','Distinct widget search breadcrumb');
$settings['additional']['typed_js'] = true;
$legacy = iu_kit_search_index($tabs);
verify_navigation(count($legacy)===88 && in_array('typed_js_wp_rocket_exclude',array_column($legacy,'key'),true),'Legacy controls searchable on existing sites');
ob_start();
iu_kit_render_field(array_column(iu_kit_fields(),null,'key')['typed_js'],$settings);
$legacy_html = ob_get_clean();
verify_navigation(strpos($legacy_html,'>Legacy<')!==false && strpos($legacy_html,'widget Typed του Elementor')!==false,'Legacy badge and replacement');
$all_plugins = $plugins;
$all_fields = array_column(iu_kit_visible_fields(), null, 'key');
$dynamic = array_filter($all_fields, function ($field) { return $field['section'] === 'Δυναμικό περιεχόμενο'; });
verify_navigation(array_keys($dynamic) === array('elementor_reading_time', 'elementor_simple_repeater_widget',
    'elementor_image_gallery', 'elementor_image_gallery_post_types'), 'Independent widgets precede the gallery pair');
foreach ($all_fields as $child) {
    if (empty($child['parent'])) continue;
    $parent = $all_fields[$child['parent']];
    verify_navigation($parent['tab'] === $child['tab'] && $parent['group'] === ($child['parent_group'] ?? $child['group']),
        'Parent location for '.$child['key']);
    foreach (array(false, true) as $enabled) {
        $fixture = array($parent['group'] => array($parent['key'] => $enabled));
        verify_navigation(iu_kit_parent_enabled($child, $fixture) === $enabled, 'Dependency for '.$child['key']);
    }
    if ($parent['tab'] === 'host') continue; // Hosting controls entire sections.
    ob_start();
    iu_kit_render_field($parent, $settings);
    iu_kit_render_field($child, $settings);
    $pair = ob_get_clean();
    verify_navigation(strpos($pair, 'class="field wide" data-field="'.$parent['key'].'"') !== false
        && strpos($pair, 'class="field wide child" data-field="'.$child['key'].'"') !== false,
        'Indented children follow a full-width parent: '.$parent['key']);
}
foreach (array('disable_gutenberg','remove_attributes','elementor_image_gallery_post_types','remove_wc_blocks_css') as $key) {
    verify_navigation(iu_kit_field_hint($all_fields[$key]) === '', 'No redundant text for '.$key);
}
verify_navigation(strpos(array_column($index,'hint','key')['remove_attributes'], 'γονική σελίδα') !== false, 'Removed hint searchable');
verify_navigation(iu_kit_field_hint($all_fields['enable_brand_custom_order']) === '', 'Missing product brand taxonomy');
$brands = true;
foreach (array('enable_brand_custom_order','acf_simple_repeater','elementor_heading_group_widget','remove_block_library_css') as $key) {
    verify_navigation(iu_kit_field_hint($all_fields[$key]) !== '', 'Active optional integration '.$key);
}
$plugins = array('acf','woocommerce/woocommerce.php');
verify_navigation(iu_kit_field_hint($all_fields['enable_brand_custom_order']) === '', 'No Elementor for brands');
verify_navigation(iu_kit_field_hint($all_fields['acf_simple_repeater']) === '', 'Standalone ACF');
verify_navigation(strpos(iu_kit_field_hint($all_fields['typed_js']), '#typed') !== false, 'Legacy without Elementor');
$plugins = array('elementor/elementor.php');
$settings['additional']['elementor_simple_repeater_widget'] = true;
$partial = array_column(iu_kit_visible_fields(), null, 'key');
verify_navigation(iu_kit_field_hint($partial['remove_block_library_css']) === '', 'No store instructions');
verify_navigation(iu_kit_field_hint($partial['elementor_heading_group_widget']) === '', 'No Rocket instructions');
verify_navigation(iu_kit_field_hint($partial['elementor_simple_repeater_widget']) === '' && isset($partial['elementor_simple_repeater_widget']['notice']), 'Repeater fallback only');
verify_navigation(strpos(iu_kit_field_hint($partial['elementor_image_gallery']), 'Dynamic Tag') === false && isset($partial['elementor_image_gallery']['notice']), 'Gallery fallback without Pro');
define('DISALLOW_FILE_EDIT', false);
ob_start();
iu_kit_render_field($partial['disable_file_editing'], $settings);
$lock_html = ob_get_clean();
verify_navigation(strpos($lock_html, 'title="DISALLOW_FILE_EDIT = false"') !== false && strpos(strip_tags($lock_html), 'δεν επιτρέπει') !== false, 'File edit override explained');
$brands = false;
$plugins = $all_plugins;
unset($settings['additional']);
verify_navigation(array_column($index,'url','key')['documentation_url'] === iu_kit_url('host','documentation_url'), 'Guide search destination');
$hosting_fields = array_filter(iu_kit_visible_fields(), static function ($field) { return $field['tab'] === 'host'; });
verify_navigation(array_values(array_unique(array_column($hosting_fields, 'section'))) ===
    array('Υπηρεσία και χώρος', 'Πρόσβαση στον ιστότοπο'), 'Hosting section order');
$image = array_column($index, null, 'key')['image_format_cache'];
$_POST['iu_next'] = iu_kit_url('perf','image_format_cache');
verify_navigation(iu_kit_destination('wp','wp') === iu_kit_url('perf').'&iu_saved=wp#image_format_cache', 'Save and jump to images');
unset($_POST['iu_next']);
verify_navigation($image['url'] === iu_kit_url('perf','image_format_cache') && $image['tab'] === 'Απόδοση', 'Image search targets Performance');
verify_navigation($image['label'] === 'Συμβατότητα εικόνων με την cache του CDN' &&
    strpos($image['hint'], 'Image Format Cache Compatibility') !== false &&
    strpos($image['hint'], 'Το Kit δεν αλλάζει τις ρυθμίσεις του CDN') !== false, 'Greek image label and searchable English name');
$warnings = explode("\n", array_column(iu_kit_visible_fields(), 'risk', 'key')['image_format_cache']);
verify_navigation(count($warnings) === 4 && strpos($warnings[0], 'δημόσια') !== false &&
    strpos($warnings[1], 'Vary') !== false && strpos($warnings[2], 'BYPASS') !== false &&
    strpos($warnings[2], 'purge') !== false && strpos($warnings[3], 'WebP') !== false, 'Image confirmation checklist');
// Render Performance and Hosting separately, including the read-only storage block.
const GB_IN_BYTES = 1073741824;
const IU_IMAGE_CX = 'compressx/compressx.php';
const IU_IMAGE_CF = 'webp-converter-for-media/webp-converter-for-media.php';
if (!defined('WP_PLUGIN_DIR')) define('WP_PLUGIN_DIR', __DIR__ . '/no-plugins');
function iu_image_owner() { return $GLOBALS['settings']['hosting']['image_format_cache'] ?? false; }
function iu_image_settings_error($plugin) { return $plugin ? '' : iu_image_status(); }
function iu_image_optimizer() { return $GLOBALS['optimizer'] ?? ''; }
function iu_image_status() { return 'Απαιτείται ενεργό CompressX ή Converter for Media.'; }
function wp_get_upload_dir() { return array('baseurl'=>home_url().'/wp-content/uploads'); }
function is_multisite() { return false; }
function iu_get_storage_breakdown() { return array('total'=>0,'files_with_overhead'=>0,'overhead_percent'=>25,'database'=>0); }
function iu_format_bytes($bytes) { return $bytes.' B'; }
function number_format_i18n($n,$decimals) { return number_format($n,$decimals); }
function esc_textarea($s) { return esc_html($s); }
function iu_metform_nonce_refresh_reason() { return ''; }
function performance_panel($enabled) {
    ob_start();
    iu_kit_render_fields('perf',array('hosting'=>array('istodata_hosted'=>$enabled,'image_format_cache'=>iu_image_owner())));
    return ob_get_clean();
}
$panel = performance_panel(true);
verify_navigation(strpos($panel, 'id="iu-e2-check"') !== false &&
    strpos($panel, 'name="istodata_utilities_settings[hosting][image_format_cache]"') === false &&
    strpos($panel, iu_image_status()) !== false, 'E2 without activation switch');
$e2_panel = $panel;
verify_navigation(strpos($panel, 'id="native_image_resizing"') !== false &&
    strpos($panel, 'id="native_image_resizing"') < strpos($panel, 'id="disable_image_sizes"') &&
    strpos($panel, 'id="disable_image_sizes"') < strpos($panel, 'id="image_format_cache"'), 'Native resizing and image sizes precede CDN');
verify_navigation(substr_count($panel,'<h3>Εικόνες</h3>') === 1 &&
    strpos($panel,'>Εικόνες και CDN<') === false &&
    strpos($panel,'id="image_format_cache"') < strpos($panel,'<h3>CSS και εικονίδια</h3>'), 'Single Images section before CSS');
verify_navigation(strpos(performance_panel(false), 'iu-e2-check') !== false, 'E2 independent of hosting plan');
$settings['hosting']['image_format_cache'] = IU_IMAGE_CX;
$panel = performance_panel(true);
verify_navigation(strpos($panel, 'iu-e2-check') === false && strpos($panel, 'Legacy') !== false, 'Legacy isolated');
ob_start();
iu_kit_render_fields('perf', array('hosting'=>array('image_format_cache'=>true)));
$cleanup_panel = ob_get_clean();
verify_navigation(preg_match('/id="image_format_cache"[^>]+ checked/', $cleanup_panel) &&
    !preg_match('/id="image_format_cache"[^>]+ disabled/', $cleanup_panel), 'Existing setup can still be disabled');
$legacy_panel = $panel;
ob_start();
iu_kit_render_fields('host', $settings);
$panel = ob_get_clean();
verify_navigation(strpos($panel, 'image_format_cache') === false && strpos($panel, 'Εικόνες και CDN') === false, 'Hosting excludes image settings');
preg_match_all('/<section id="([^"]+)"/', $panel, $section_ids);
preg_match_all('/<a href="#([^"]+)"/', $panel, $jump_ids);
verify_navigation($section_ids[1] === array('sec0','storage','sec1') && $section_ids[1] === $jump_ids[1],
    'Storage and jump links follow service with stable IDs');
verify_navigation(strpos($panel,'data-poll=')!==false && strpos($panel,'id="iu-manual-calc"')!==false,'Storage controls preserved');
$hosting_panel = $panel;
$panel = $legacy_panel;
verify_navigation(strpos($panel,'<details class="iu-cdn-guide">')!==false && strpos($panel,'data-host="example.test" data-path="/wp-content/uploads/"')!==false,
    'Closed guide and site-specific rule builder');
verify_navigation(strpos($panel,'Use raw header values')!==false && strpos($panel,'Normalize values')!==false &&
    strpos($panel,'Bypass caching')!==false && strpos($panel,'MISS → HIT')!==false,'Manual Vary steps');
verify_navigation(strpos($panel,'CompressX 0.9.40')!==false && strpos($panel,'Converter for Media Free 6.7.5')!==false,'Both guides without optimizer');
foreach (array(IU_IMAGE_CX,IU_IMAGE_CF) as $optimizer) {
    $external = performance_panel(false);
    verify_navigation(!preg_match('/id="image_format_cache"[^>]+ disabled/', $external), 'Optimizer unlocks checkbox');
    verify_navigation(strpos($external,'id="storage"')===false && strpos($external,'href="#storage"')===false &&
        strpos($external,'id="iu-cdn-copy"')!==false,'External hosting keeps only the guide');
    verify_navigation((strpos($external,'CompressX 0.9.40')!==false) === ($optimizer===IU_IMAGE_CX) &&
        (strpos($external,'Converter for Media Free 6.7.5')!==false) === ($optimizer===IU_IMAGE_CF),'Optimizer-specific steps');
}
unset($optimizer, $settings['hosting']['image_format_cache']);
$recovery = IU_IMAGE_CF;
$pending = performance_panel(false);
verify_navigation(strpos($pending,'Legacy') !== false && strpos($pending,'iu-e2-check') === false &&
    preg_match('/id="image_format_cache"[^>]+ checked/', $pending), 'Pending recovery exposes Legacy OFF in Performance');
unset($recovery);
foreach (array('https://cdn.example.test/wp-content/uploads','https://example.test/other','https://example.test/wp-content/uploads?test=1',
    'https://user@example.test/wp-content/uploads','https://example.test:8080/wp-content/uploads') as $bad_base) {
    verify_navigation(!iu_kit_image_scope(home_url(),array('baseurl'=>$bad_base)),'Unsupported upload URL rejected');
}
verify_navigation(!iu_kit_image_scope('https://example.test/subdir',wp_get_upload_dir()) &&
    !iu_kit_image_scope('https://bad"host.test',wp_get_upload_dir()), 'Invalid site scope rejected');
$guide = array_column(iu_kit_fields(),null,'key')['documentation_url'];
foreach (array(true,false) as $enabled) {
    ob_start();
    iu_kit_render_field($guide,array('hosting'=>array('istodata_hosted'=>$enabled),'dashboard'=>array('documentation_url'=>'https://legacy.test/')));
    $markup = ob_get_clean();
    verify_navigation(strpos($markup,'data-parent="istodata_hosted"') !== false && (strpos($markup,' hidden') === false) === $enabled, 'Guide visibility follows hosting');
    verify_navigation(strpos($markup,'value="https://legacy.test/"') !== false, 'Guide legacy value');
}
$plugins = $basic;
ob_start();
iu_kit_render_fields('perf',$settings);
$performance = ob_get_clean();
verify_navigation(strpos($performance,'Cache και φόρμες')===false,'Empty section and link removed');
$keys = array_column(iu_kit_search_index($tabs),'key');
verify_navigation(in_array('elementor_fragment_cache',$keys,true),'Core-only cache');
verify_navigation(!array_intersect($keys, array('elementor_atomic_interaction_breakpoints','elementor_reading_time',
    'elementor_image_gallery','elementor_wpml_language_switcher','elementor_wpml_shortcode_widget',
    'elementor_mobile_anim_per_element','elementor_simple_repeater_widget','rank_math_remove_categories',
    'remove_cookiebanner','remove_wp_rocket_options','disable_wpml_css','husky_archive_assets_only')), 'Missing plugins');
foreach (array('metform/metform.php','litespeed-cache/litespeed-cache.php','wp-rocket/wp-rocket.php','ewww-image-optimizer/ewww-image-optimizer.php') as $i=>$plugin) {
    for ($mask=0; $mask<16; $mask++) {
        $matrix[$mask] = $matrix[$mask] ?? array();
        if ($mask & (1 << $i)) $matrix[$mask][] = $plugin;
    }
}
foreach ($matrix as $mask=>$plugins) {
    $keys = array_column(iu_kit_search_index(iu_kit_tabs()),'key');
    verify_navigation(in_array('disable_metform_nonce_refresh',$keys,true) === (($mask & 3) === 3),'MetForm pair');
    verify_navigation(in_array('disable_wp_rocket_page_cache',$keys,true) === (bool)($mask & 4),'Rocket alone');
    verify_navigation(in_array('ewww_picture_webp_wp_rocket_lazyload',$keys,true) === (($mask & 12) === 12),'EWWW pair');
}
$plugins = array('acf','complianz-gdpr-premium/complianz-gpdr-premium.php');
$links = array_column(iu_kit_search_index(iu_kit_tabs()),'url','key');
foreach (array('acf_post_gallery','acf_simple_repeater','remove_cookiebanner') as $key) {
    verify_navigation($links[$key] === iu_kit_url('admin',$key), 'Standalone admin field '.$key);
}
$plugins = $basic;
ob_start();
iu_kit_render_fields('woo',array('woocommerce'=>array('catalog_disable_cart_checkout'=>true)));
$html = ob_get_clean();
verify_navigation(substr_count($html,'data-field=')===13,'Store without HUSKY');
verify_navigation(substr_count($html,'data-risk=')===2,'Checkout and cart warnings');
verify_navigation(strpos($html,'husky_archive_assets_only')===false,'Missing dependency');
verify_navigation(substr_count($html,'<section')===5,'Five store sections');
verify_navigation(strpos($html,' checked')!==false,'Retained store preference');
$critical = 0;
foreach (iu_kit_visible_fields() as $field) {
    if (empty($field['risk'])) continue;
    ++$critical;
    ob_start();
    $fixture = $settings;
    if ($field['key'] === 'image_format_cache') $fixture['hosting']['image_format_cache'] = IU_IMAGE_CX;
    iu_kit_render_field($field, $fixture);
    $markup = ob_get_clean();
    verify_navigation(substr_count($markup, 'dashicons-warning" aria-hidden="true"') === 1
        && substr_count($markup, 'iu-risk-warning') === 2
        && strpos($markup, 'screen-reader-text iu-risk-warning') !== false
        && strpos($markup, 'data-risk="' . esc_attr($field['risk']) . '"') !== false, 'Warning and confirmation '.$field['key']);
}
verify_navigation($critical === 9 && substr_count($html,'dashicons-warning') === 2, 'Only critical fields show warning icons');
foreach ([[false,true],[true,false]] as [$agency,$manager]) {
    foreach ([false,IU_IMAGE_CX] as $owner) {
        $settings['hosting']['image_format_cache'] = $owner;
        verify_navigation(strpos(performance_panel(true),'image_format_cache') === false &&
            !in_array('image_format_cache',array_column(iu_kit_search_index(iu_kit_tabs()),'key'),true), 'Restricted image panel and search');
    }
}
unset($settings['hosting']['image_format_cache']);
$manager = true;
$agency = false;
$plugins = array();
$tabs = iu_kit_tabs();
verify_navigation(array_keys($tabs)===array('home','admin','wp','perf','mail'),'Hosted client administrator');
verify_navigation(strpos(mobile_navigation_html($tabs,'mail'),'value="hosting"') === false,'Mobile navigation respects tab permissions');
$_GET = array('tab'=>'mail');
verify_navigation(iu_kit_current_tab($tabs)==='mail','Client email route');
verify_navigation(in_array('iu-outgoing-email',array_column(iu_kit_search_index($tabs),'key'),true),'Client email search');
$_POST['iu_next']=iu_kit_url('mail');
verify_navigation(iu_kit_destination('admin','admin')===iu_kit_url('mail').'&iu_saved=admin','Client save and go to email');
foreach (iu_kit_search_index($tabs) as $entry) {
    verify_navigation(in_array($entry['tab'],$tabs,true),'Restricted search result');
}
foreach (array('hosting','woocommerce','elementor') as $hidden) {
    $_GET = array('tab'=>$hidden);
    verify_navigation(iu_kit_current_tab($tabs)==='home','Hidden route '.$hidden);
}
foreach (array(iu_kit_url('host'),iu_kit_url('wp').'&cleanup_storage=1','https://example.org/') as $url) {
    $_POST['iu_next']=$url;
    verify_navigation(iu_kit_destination('admin','admin')===iu_kit_url('admin').'&iu_saved=admin','Rejected destination');
}
$_POST['iu_next']=iu_kit_url('perf','disable_metform_nonce_refresh');
verify_navigation(iu_kit_destination('wp','wp')===iu_kit_url('perf').'&iu_saved=wp','Drop hidden anchor');
$_POST['iu_next']=iu_kit_url('perf','disable_image_sizes');
verify_navigation(iu_kit_destination('wp','wp')===iu_kit_url('perf').'&iu_saved=wp#disable_image_sizes','Save and jump');
$settings['hosting']['istodata_hosted']=false;
$tabs = iu_kit_tabs();
verify_navigation(!isset($tabs['host']),'External client cannot access hosting setup');
foreach (array('host','hosting') as $slug) {
    $_GET = array('tab'=>$slug);
    verify_navigation(iu_kit_current_tab($tabs)==='home','Restricted hosting route '.$slug);
}
verify_navigation(!in_array('observations',array_column(iu_kit_search_index($tabs),'key'),true),'Private notes excluded from search');
$agency = true;
verify_navigation(isset(iu_kit_tabs()['host']),'ISTODATA administrator can configure external hosting');
define('IU_PLUGIN_URL', 'https://example.test/kit/');
function home_url() { return 'https://example.test'; }
function wp_parse_url($url, $component) { return parse_url($url, $component); }
function wp_json_encode($value, $flags = 0) { return json_encode($value, $flags); }
$_GET = array('tab'=>'additional', 'iu_saved'=>'same');
ob_start();
iu_settings_page();
$screen = ob_get_clean();
verify_navigation(substr_count($screen, 'class="wp-header-end"') === 1 &&
    preg_match('~</header>\s*</div>\s*<hr class="wp-header-end">\s*<div class="iu-kit" data-tab="additional"[^>]*>\s*<nav ~', $screen),
    'WordPress inserts notices between the two independent Kit style scopes');
verify_navigation(strpos($screen, 'class="notice notice-success inline"') !== false,
    'Kit save feedback remains inline');
$manager = false;
verify_navigation(!isset(iu_kit_tabs()['host']),'ISTODATA account without manage_options');
verify_navigation(!isset(iu_kit_tabs()['mail']),'Email requires manage_options');
echo "Settings navigation: $checks checks passed.\n";
