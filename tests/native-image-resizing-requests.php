<?php
// Standalone. Reuse the production init callback and media settings checks.
require __DIR__ . '/disable-image-sizes.php';
define('ABSPATH', dirname(__DIR__) . '/');
require_once ABSPATH . 'includes/native-image-resizing.php';

function wp_normalize_path($path) { return $path; }
function wp_doing_ajax() { return $GLOBALS['ajax']; }
function wp_doing_cron() { return false; }
function wp_verify_nonce($nonce, $action) { return $nonce === 'valid' && $action === 'media-form'; }

$hook = 'wp_client_side_media_processing_enabled';
foreach ([false, true, false, true] as $enabled) {
    foreach ([false, true] as $disable) {
        $options['istodata_utilities_settings']['optimizations'] = [
            'disable_image_sizes' => $disable, 'native_image_resizing' => $enabled,
        ];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_FILES = [];
        request(true, [], $disable, 'Uploader page');
        check(isset($filters[$hook]) === $enabled, 'Unexpected filter registration');
        check(apply_filters($hook, true) === !$enabled, 'Core default');
        check(apply_filters($hook, false) === false, 'Third-party opt out');
        check(!isset($filters['pre_move_uploaded_file']), 'No file observer on GET');
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_FILES = ['async-upload' => ['tmp_name' => 'fake']];
        // Legacy Core never dispatches the new filter. No CompressX functions loaded.
        request(true, [], $disable, 'Legacy upload');
        check(isset($filters['pre_move_uploaded_file']) === $enabled, 'POST observer');
    }
}
$field = new ReflectionMethod(IU_Native_Image_Resizing::class, 'field');
$field->setAccessible(true);
$ajax = false;
$pagenow = 'async-upload.php';
$_POST = $_REQUEST = ['_wpnonce' => 'valid'];
foreach (['first', 'second'] as $name) {
    check($field->invoke(null) === 'async-upload', $name);
    IU_Native_Image_Resizing::before_move(null, ['tmp_name' => 'fake'], $name, 'image/jpeg');
}
$moving = new ReflectionProperty(IU_Native_Image_Resizing::class, 'moving');
$moving->setAccessible(true);
check(!$moving->getValue(), 'A matching route alone cannot enroll a file');
foreach ([['action'=>''], ['action'=>'other'], ['attachment_id'=>1], ['fetch'=>3],
    ['type'=>'downloadable_product'], ['post_data'=>['is_woocommerce_upload'=>1]]] as $extra) {
    $_REQUEST = $extra + $_POST;
    check($field->invoke(null) === '', 'Excluded request');
}
foreach ([[], ['_wpnonce'=>'bad'], ['_wpnonce'=>[]]] as $invalid) {
    $_POST = $_REQUEST = $invalid;
    check($field->invoke(null) === '', 'Missing or invalid nonce');
}
$_POST = $_REQUEST = ['_wpnonce'=>'valid'];
$_SERVER['REQUEST_METHOD'] = 'GET';
check($field->invoke(null) === '', 'GET');
$_SERVER['REQUEST_METHOD'] = 'POST';
$is_admin = false;
check($field->invoke(null) === '', 'Frontend');
$is_admin = true;
$pagenow = 'admin-ajax.php';
check($field->invoke(null) === '', 'Wrong endpoint');
$ajax = true;
check($field->invoke(null) === '', 'Missing AJAX action');
$_REQUEST['action'] = 'upload-attachment';
foreach (['async-upload.php','admin-ajax.php'] as $pagenow) {
    check($field->invoke(null) === 'async-upload', 'AJAX');
}
$ajax = $is_admin = false;
$_REQUEST = [];
define('REST_REQUEST', true);
$wp = (object) ['query_vars'=>[]];
foreach (['/wp/v2/media/' => 'file', '/wp/v2/media/7' => '', '/wp/v2/media/7/sideload'=>'',
    '/wp/v2/media/7/finalize'=>'', '/custom/upload'=>''] as $route=>$expected) {
    $wp->query_vars['rest_route'] = $route;
    check($field->invoke(null) === $expected, $route);
}
echo "PASS upload routing and feature transitions\n";