<?php
// Self-contained read-only E2 checks. Vendor writer integration lives in image-format-cache.php.
namespace WebpConverter\Loader { class LoaderIntegrator {} }

namespace {
if (PHP_SAPI !== 'cli') exit(2);
define('ABSPATH', str_replace('\\', '/', sys_get_temp_dir()) . '/kit-e2-' . bin2hex(random_bytes(6)) . '/');
define('WP_CONTENT_DIR', ABSPATH . 'wp-content');
define('WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins');
$_SERVER['DOCUMENT_ROOT'] = dirname(WP_CONTENT_DIR);
$_SERVER['SERVER_SOFTWARE'] = 'LiteSpeed';
function wp_normalize_path($v) { return str_replace('\\','/',$v); }
function untrailingslashit($p) { return rtrim($p,'/'); }
function home_url() { return $GLOBALS['fixture_home'] ?? 'https://images.example.org'; }
function site_url() { return home_url(); }
function is_multisite() { return false; }
function wp_get_environment_type() { return 'production'; }
function get_option($k,$d=false) { return $GLOBALS['options'][$k] ?? $d; }
function get_file_data($f,$h) { return ['v'=>file_get_contents($f)]; }
function has_filter($n) { return false; }
function apply_filters($name,$default,$key) { return WP_CONTENT_DIR . ($key==='uploads'?'/uploads':'/uploads-webpc'); }
function add_action(...$a) {}
function add_filter(...$a) {}
require dirname(__DIR__).'/includes/image-format-cache.php';
require dirname(__DIR__).'/includes/image-e2-scope.php';
require dirname(__DIR__).'/includes/image-e2-preflight.php';
function expect_e2($ok,$label) {
    if (!$ok) throw new Exception($label);
    echo "PASS $label\n";
}
function e2_test_tree($dir) {
    foreach (new FilesystemIterator($dir) as $entry) {
        if (!$entry->isLink() && $entry->isDir()) e2_test_tree($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($dir);
}
function native_fixture($cx,$uploads) {
    $label = $cx ? 'CompressX' : 'Converter for Media';
    $format = $cx ? 'avif' : 'webp';
    $dir = $cx ? 'compressx-nextgen' : 'uploads-webpc';
    $path = '/wp-content/'.$dir.($uploads ? '/uploads' : '');
    $body = "<IfModule mod_rewrite.c>\nRewriteEngine On\n";
    foreach (['jpg','jpeg','png'] as $ext) {
        $body .= "RewriteCond %{HTTP_ACCEPT} image/$format\n";
        $body .= 'RewriteCond %{DOCUMENT_ROOT}'.$path.'/$1.'.$ext.'.'.$format." -f\n";
        $body .= 'RewriteRule (.+)\.'.$ext.'$ '.$path.'/$1.'.$ext.'.'.$format." [NC,T=image/$format,L]\n";
    }
    $body .= "</IfModule>\n";
    if (!$uploads) {
        $body .= '<IfModule mod_headers.c>
<FilesMatch "(?i)\.(jpg|jpeg|png|webp)(\.(webp|avif))?$">
Header append Vary "Accept"
Header always set Cache-Control "private"
';
        if (!$cx) $body .= "Header always set X-LiteSpeed-Cache-Control \"no-cache\"\n";
        $body .= "</FilesMatch>\n</IfModule>\n";
    }
    return "# BEGIN $label\n".$body."# END $label\n";
}
require_once __DIR__.'/image-e2-request.php';
$options = ['blog_public'=>1,'compressx_output_format_avif'=>1,'compressx_output_format_webp'=>0];
$wp_filter['webpc_refresh_loader'] = (object)['callbacks'=>[20=>[['function'=>[new WebpConverter\Loader\LoaderIntegrator(),'refresh_active_loader']]]]];
$uploads = WP_CONTENT_DIR.'/uploads';
$base = home_url().'/wp-content/uploads';
$guard = "Require all denied\n";
$script = '<FilesMatch "(?i)\.(php[0-9]?|phtml|phar|cgi|pl|py|sh)(\.|$)">'."\n".$guard."</FilesMatch>\n";
$flat = iu_e2_scope(['profile'=>'flat'],$base);
$ym = iu_e2_scope(['profile'=>'ym'],$base);
$mixed = iu_e2_scope(['profile'=>'mixed'],$base);
$gallery = iu_e2_scope(['profile'=>'flat','dirs'=>'gallery/'],$base);
$selected = iu_e2_scope(['profile'=>'selected','urls'=>$base.'/gallery/a.jpg'],$base);
mkdir($uploads,0755,true);
try {
    foreach (['gallery/sub','2026/01','2026/13','wpcf7_uploads'] as $rel) mkdir("$uploads/$rel",0755,true);
    foreach (['gallery/sub','2026/13','wpcf7_uploads'] as $rel) file_put_contents("$uploads/$rel/.htaccess",$guard);
    touch("$uploads/gallery/a.jpg");
    touch("$uploads/gallery/not-selected.py.jpg");
    file_put_contents(ABSPATH.'.htaccess',"<Files \"wp-cron.php\">\n".$guard."</Files>\n".$script);
    foreach ([IU_IMAGE_CX,IU_IMAGE_CF] as $plugin) {
        $cx = $plugin===IU_IMAGE_CX;
        $output = WP_CONTENT_DIR.($cx ? '/compressx-nextgen' : '/uploads-webpc');
        $suffix = $cx ? '.avif' : '.webp';
        mkdir(dirname(WP_PLUGIN_DIR.'/'.$plugin),0755,true);
        file_put_contents(WP_PLUGIN_DIR.'/'.$plugin,$cx?'0.9.40':'6.7.5');
        mkdir("$output/uploads/gallery",0755,true);
        if (!$cx) file_put_contents($output.'/.htaccess',"# BEGIN Converter for Media\n<IfModule mod_mime.c>\nAddType image/webp .webp\n</IfModule>\n# END Converter for Media\n");
        $native = WP_CONTENT_DIR.'/.htaccess';
        $original = native_fixture($cx,false);
        file_put_contents($native,$original);
        file_put_contents($uploads.'/.htaccess',native_fixture($cx,true));
        $check = fn($scope)=>iu_e2_preflight($scope,$uploads,$plugin);
        expect_e2(!$check($flat) && !$check($ym) && !$check($mixed),"$plugin excludes unrelated protected locations");
        expect_e2(!$check($selected) && !$check($gallery) && !iu_e2_match($gallery, 'gallery/not-selected.py.jpg'),'sibling script excluded from open and closed targets');
        unlink("$uploads/gallery/not-selected.py.jpg");
        expect_e2(!$check($gallery),'nonrecursive extra');
        require __DIR__.'/image-e2-access.php';
        e2_requests($plugin);
        file_put_contents("$uploads/2026/.htaccess",$guard);
        file_put_contents("$output/uploads/gallery/.htaccess",$guard);
        expect_e2(!$check($flat) && $check($selected) && $check($ym),'protected future media and sidecars');
        expect_e2(count($check(iu_e2_scope(['profile'=>'mixed','dirs'=>'gallery'],$base)))===2,'aggregate errors');
        unlink("$uploads/2026/.htaccess");
        unlink("$output/uploads/gallery/.htaccess");
        touch("$output/uploads/gallery/z.phar.png$suffix");
        expect_e2(!$check($gallery) && !iu_e2_match($gallery,'gallery/z.phar.png'),'sidecar double extension outside shared scope');
        unlink("$output/uploads/gallery/z.phar.png$suffix");
        if (@symlink("$uploads/gallery/a.jpg","$output/uploads/gallery/a.jpg$suffix")) {
            expect_e2((bool)$check($selected),'sidecar symlink');
            unlink("$output/uploads/gallery/a.jpg$suffix");
        } else echo "SKIP symlink unavailable\n";
        file_put_contents($native,str_replace('"private"','"public"',$original));
        expect_e2((bool)$check($flat),'native private required');
        file_put_contents($native,$original);
        $options['iu_image_recovery']=$plugin;
        expect_e2((bool)$check($flat),'legacy recovery');
        unset($options['iu_image_recovery']);
        expect_e2(!$check($selected) && file_get_contents($native)===$original,'read-only check');
        expect_e2((bool)$check(iu_e2_scope(['profile'=>'flat','dirs'=>str_repeat('d/',65)],$base)),'directory depth');
        $options['istodata_utilities_settings']['hosting']['image_format_cache']=$plugin;
        expect_e2((bool)$check($flat),'legacy enabled');
        unset($options['istodata_utilities_settings']);
        touch("$uploads/gallery/not-selected.py.jpg");
    }
} finally {
    e2_test_tree(rtrim(ABSPATH,'/'));
}
}

