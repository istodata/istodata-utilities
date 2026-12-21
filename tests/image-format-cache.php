<?php
// CLI only. Pass a directory containing both unpacked plugins and WordPress wp-admin/includes/misc.php as misc.php.
if (PHP_SAPI !== 'cli' || empty($argv[1])) exit(2);
function wp_normalize_path($v) { return str_replace('\\','/',$v); }
define('WP_PLUGIN_DIR', wp_normalize_path(realpath($argv[1])));
define('ABSPATH', wp_normalize_path(sys_get_temp_dir()) . '/kit-images-' . bin2hex(random_bytes(6)) . '/');
define('WP_CONTENT_DIR', ABSPATH . 'wp-content');
foreach (['wp-admin/includes','wp-content/uploads','wp-content/uploads-webpc'] as $dir) mkdir(ABSPATH.$dir,0755,true);
touch(ABSPATH.'wp-admin/includes/file.php');
$_SERVER['DOCUMENT_ROOT'] = dirname(WP_CONTENT_DIR);
$_SERVER['SERVER_SOFTWARE'] = 'LiteSpeed';
function home_url(){return 'https://images.example.org';}
function site_url(){return home_url();}
function content_url(){return home_url().'/wp-content';}
function wp_parse_url(...$args){return parse_url(...$args);}
function wp_get_environment_type(){return 'production';}
function wp_get_upload_dir(){return ['basedir'=>WP_CONTENT_DIR.'/uploads'];}
function wp_upload_dir(){return wp_get_upload_dir();}
function untrailingslashit($path){return rtrim($path,'/');}
function is_multisite(){return false;}
function get_home_path(){return ABSPATH;}
function get_locale(){return 'en_US';}
function switch_to_locale(){return false;}
function __($s){return $s;}
function apache_mod_loaded(){return true;}
function get_file_data($path,$headers){
    preg_match('/Version: ([\d.]+)/',file_get_contents($path),$matches);
    return ['v'=>$matches[1]];
}
require WP_PLUGIN_DIR.'/plugin.php';
function get_option($key,$default=false){return $GLOBALS['options'][$key]??$default;}
function update_option($key,$value){if ($key==='istodata_utilities_settings' && !empty($GLOBALS['fail_save'])) return false; $GLOBALS['options'][$key]=$value;return true;}
function add_option($key,$value){return !isset($GLOBALS['options'][$key]) && update_option($key,$value);}
function delete_option($key){unset($GLOBALS['options'][$key]);}
function wp_verify_nonce($value,$action){return $value===$action;}
function is_plugin_active($name){return in_array($name,get_option('active_plugins',[]),true);}
class WP_Error {function __construct($code,public $message){}}
function is_wp_error($result){return $result instanceof WP_Error;}
class CompressX_Options {static function get_option(...$args){return get_option(...$args);}}
require WP_PLUGIN_DIR.'/misc.php';
require WP_PLUGIN_DIR.'/compressx/includes/class-compressx-webp-rewrite.php';
// Exercise the real plugin hooks with a busy storage lease. The scanner has its own suite.
define('WPMU_PLUGIN_DIR',WP_CONTENT_DIR.'/mu-plugins');
function plugins_url(){return home_url().'/wp-content/plugins/istodata-utilities';}
function trailingslashit($path){return untrailingslashit($path).'/';}
$wp_plugin_paths=[];
function wp_next_scheduled($name){return $GLOBALS['events'][$name]??false;}
function wp_schedule_event($time,$interval,$name){$GLOBALS['events'][$name]=$time;}
function wp_clear_scheduled_hook($name){unset($GLOBALS['events'][$name]);}
function delete_transient($name){}
function wp_cache_delete($name,$group){}
function is_admin(){return ($GLOBALS['argv'][4] ?? '') === 'admin';}
function wp_doing_cron(){return ($GLOBALS['argv'][4] ?? '') === 'cron';}
$wpdb=new class {
    public $options='wp_options';
    public $lease;
    public $reads=0;
    function get_var($sql){++$this->reads;return $this->lease;}
    function delete($table,$where){if($this->lease===$where['option_value']) $this->lease=null;}
};
$wpdb->lease=(time()+300).':test';
// Optional two-process upgrade fixture. Only read state from the suite's private workspace.
$restore = ($argv[2] ?? '') === 'upgrade-read';
if ($restore) {
    $fixture = json_decode(file_get_contents(WP_PLUGIN_DIR.'/upgrade.json'),true,512,JSON_THROW_ON_ERROR);
    $options = $fixture['options'];
    foreach ($fixture['files'] as $name=>$text) file_put_contents(ABSPATH.$name, $text);
}
require dirname(__DIR__).'/istodata-utilities.php';
$wp_rewrite=new class {function mod_rewrite_rules(){return "RewriteEngine On\n# flush";}};
spl_autoload_register(function($class){
    if(str_starts_with($class,'WebpConverter\\')) require WP_PLUGIN_DIR.'/webp-converter-for-media/src/'.str_replace('\\','/',substr($class,14)).'.php';
});
function blank($class){return (new ReflectionClass($class))->newInstanceWithoutConstructor();}
$pd=new class extends WebpConverter\PluginData {
    function __construct(){}
    function get_plugin_settings_debug():array{return ['extensions'=>['png2','png']]+$this->get_plugin_settings();}
    function get_plugin_settings():array{
        return get_option('webpc_settings',[])+['quality'=>'85','extensions'=>['jpg','jpeg','png','webp'],
            'features'=>['only_smaller'],'cloudflare_api_token_zone_settings'=>'','cloudflare_zone_id'=>'',
            'htaccess_rewrite_flag_redirect'=>'','rewrite_inherit_disabled'=>'','loader_type'=>'htaccess',
            'htaccess_rewrite_path'=>'','htaccess_rewrite_root'=>'','htaccess_rewrite_parent'=>'','htaccess_rewrite_output'=>''];
    }
};
$ff=new WebpConverter\Conversion\Format\FormatFactory(blank(WebpConverter\Repository\TokenRepository::class));
$loader=new WebpConverter\Loader\HtaccessLoader(blank(WebpConverter\PluginInfo::class),$pd,$ff);
(new WebpConverter\Loader\LoaderIntegrator($loader))->init_hooks();
add_filter('webpc_dir_name',fn($s,$type)=>$type==='webp'?'wp-content/uploads-webpc':'wp-content/uploads',10,2);
add_filter('webpc_dir_path',fn($s,$type)=>ABSPATH.apply_filters('webpc_dir_name','',$type),10,2);
function check_image($ok,$label){
    if(!$ok) throw new Exception($label.' '.iu_image_status().' '.ABSPATH);
    echo "PASS $label\n";
}
function toggle_image($on,$expect=true,$confirm=true){
    $before=get_option('istodata_utilities_settings',[]);
    $after=$before;
    $after['hosting']['image_format_cache']=$on;
    $_POST['iu_image_confirm']=$confirm?'iu_image_'.iu_image_optimizer():'';
    $result=iu_image_save($after,$before);
    check_image(($result===true)===$expect,($on?'ON':'OFF').($expect?'':' blocked').(is_wp_error($result)?' '.$result->message:''));
}
// Run the same preflight on both real writers, including Save and rollback.
function check_access_scopes($plugin) {
    global $root,$content_rules,$cron_guard,$php_guard;
    $label=$plugin===IU_IMAGE_CX?'CompressX':'Converter';
    $paths=[$root,$content_rules,WP_CONTENT_DIR.'/uploads/.htaccess'];
    if ($plugin===IU_IMAGE_CF) $paths[]=WP_CONTENT_DIR.'/uploads-webpc/.htaccess';
    $old=array_map('file_get_contents',$paths);
    file_put_contents($root,str_replace($cron_guard,'',$old[0]));
    file_put_contents($content_rules,str_replace($php_guard,'',$old[1]));
    check_image(str_contains(iu_image_status(),'Διαθέσιμη για'),"$label original baseline without restrictions");
    file_put_contents($root,$old[0]);
    file_put_contents($content_rules,$old[1]);
    check_image(str_contains($old[0],$cron_guard) && str_contains($old[1],$php_guard) &&
        str_contains(iu_image_status(),'Διαθέσιμη για'),"$label pilot blocks accepted");

    $deny="Require all denied";
    foreach ([
        'plain grant'=>"Require all granted\n# Require all denied",
        'different literal'=>"<Files tasks.php>\n$deny\n</Files>",
        'glob'=>"<Files \"*.phtml\">\nDeny from all\n</Files>",
        'anchored PHP'=>'<FilesMatch "\.php$">'."\n$deny\n</FilesMatch>",
        'case and CRLF'=>"<fIlEsMaTcH \"(?i)\\.(php|phar)$\">\r\n# comment\r\n\tREQUIRE all denied\r\n</FILESMATCH>",
    ] as $name=>$rule) {
        file_put_contents($root,$old[0]."\n".$rule."\n");
        check_image(str_contains(iu_image_status(),'Διαθέσιμη για'),"$label allows $name");
    }
    $cases=[
        'global'=>$deny,
        'whitespace'=>"  rEqUiRe\tall\tdenied  ",
        'legacy'=>"Deny\tfrom all",
        'auth'=>"AuthType Basic\nAuthUserFile /private/users\nRequire valid-user",
        'ip'=>'Require ip 192.0.2.0/24',
        'conditional'=>"<IfModule mod_authz_core.c>\n$deny\n</IfModule>",
        'sibling'=>$cron_guard."\n".$deny,
        'mixed'=>$cron_guard."\n<Files \"private.png\">\n$deny\n</Files>",
        'glob'=>"<Files *.JpEg>\n$deny\n</Files>",
        'sidecar'=>"<Files \"photo.jpg.webp\">\n$deny\n</Files>",
        'media regex'=>'<FilesMatch "(?i)\.(jpg|png|avif)$">'."\n$deny\n</FilesMatch>",
        'mixed extensions'=>str_replace('phar','phar|webp',$php_guard),
        'unanchored'=>'<FilesMatch "\.php">'."\n$deny\n</FilesMatch>",
        'unknown'=>'<FilesMatch "^(?!safe).*">'."\n$deny\n</FilesMatch>",
        'invalid regex'=>'<FilesMatch "[">'."\n$deny\n</FilesMatch>",
        'grant and deny'=>"<RequireAll>\nRequire all granted\nRequire not ip 192.0.2.3\n</RequireAll>",
        'quoted directive'=>'"Require" all denied',
        'script or media'=>'<FilesMatch "\.php|jpg$">'."\n$deny\n</FilesMatch>",
        'unknown extension'=>'<Files "*.svg">'."\n$deny\n</Files>",
        'unterminated quote'=>"<Files \"script.php>\n$deny\n</Files>",
        'unknown inner scope'=>"<Files *.php>\n<IfModule mod_authz_core.c>\n$deny\n</IfModule>\n</Files>",
        'nested'=>"<Files *.php>\n$cron_guard\n</Files>",
        'mismatched'=>str_replace('</Files>','</FilesMatch>',$cron_guard),
        'unclosed'=>str_replace('</Files>','',$cron_guard),
        'continuation'=>"Requi\\\nre all denied",
        'ambiguous grant'=>'Require all granted extra',
        'extra directive'=>str_replace($deny,"Require all granted\n$deny",$cron_guard),
        'no-store'=>$cron_guard."\nHeader set Cache-Control \"no-store\"",
        'noindex'=>$php_guard."\nHeader set X-Robots-Tag noindex",
    ];
    foreach ($cases as $name=>$rule) {
        file_put_contents($root,$old[0]."\n".$rule."\n");
        check_image(str_contains(iu_image_status(),'περιορισμός πρόσβασης'),"$label rejects $name");
    }
    file_put_contents($root,$old[0]);
    foreach ($paths as $i=>$path) {
        file_put_contents($path,"\n<Files *.jpg>\n$deny\n</Files>\n",FILE_APPEND);
        $blocked=array_map('file_get_contents',$paths);
        toggle_image(true,false);
        check_image($blocked===array_map('file_get_contents',$paths) && !iu_image_owner() &&
            !get_option('iu_image_recovery'),"$label restricted file $i untouched");
        file_put_contents($path,$old[$i]);
    }
    // By Sofi Kokkori, without the Villa Costa guards. Denial remains in place.
    $guard=static fn($pattern)=>"\n<FilesMatch \"$pattern\">\nRequire all denied\n</FilesMatch>\n";
    $config='^(wp-config\.php|php\.ini|\.user\.ini|error_log)$';
    $scripts='(?i)\.(php[0-9]?|phtml|phar|cgi|pl|py|sh)(\.|$)';
    $uploads=dirname($paths[2]);
    $plain=str_replace($cron_guard,'',$old[0]);
    file_put_contents($content_rules,str_replace($php_guard,'',$old[1]));
    file_put_contents($root,$plain.$guard($config));
    file_put_contents($paths[2],$old[2].$guard($scripts));
    $protected=$uploads.'/wpcf7_uploads';
    mkdir($protected);
    $acl=$protected.'/.htaccess';
    file_put_contents($acl,"Deny from all\n");
    check_image(str_contains(iu_image_status(),'Διαθέσιμη για'),"$label second pilot empty protected directory");
    toggle_image(true);
    toggle_image(false);
    check_image(file_get_contents($acl)==="Deny from all\n","$label rollback preserves nested protection");
    mkdir("$protected/deeper");
    touch("$protected/deeper/private-token.JPEG.webp");
    $message=iu_image_status();
    check_image(str_contains($message,'wp-content/uploads/wpcf7_uploads/.htaccess') &&
        str_contains($message,'προστατευμένες εικόνες') && !str_contains($message,ABSPATH) &&
        !str_contains($message,'private-token'),"$label protected descendant and safe diagnostic");
    toggle_image(true,false);
    unlink("$protected/deeper/private-token.JPEG.webp");
    rmdir("$protected/deeper");
    file_put_contents($acl,$guard('^(?!safe).*'));
    check_image(str_contains(iu_image_status(),'άγνωστη'),"$label unknown even when empty");
    file_put_contents($acl,str_repeat('#',1048577));
    check_image(str_contains(iu_image_status(),'ελλιπής'),"$label oversized nested configuration");
    unlink($acl);
    rmdir($protected);
    foreach (['php','PHP0','php9','phtml','phar','CGI','pl','Py','sh'] as $token) {
        $collision="$uploads/sample.$token.more.PNG.avif";
        touch($collision);
        $message=iu_image_status();
        check_image(str_contains($message,'wp-content/uploads/.htaccess') &&
            str_contains($message,'διπλή επέκταση'),"$label script $token");
        unlink($collision);
    }
    touch("$uploads/sample.py.jpg");
    file_put_contents($paths[2],$old[2].$guard('\.(?:cgi|pl)($|\.)'));
    check_image(str_contains(iu_image_status(),'Διαθέσιμη για'),"$label only listed scripts");
    foreach (['($|\.)','(?:\.|$)','(\.|$)','(?:$|\.)'] as $boundary) {
        file_put_contents($paths[2],$old[2].$guard('(?i)\.(?:py|pl)'.$boundary));
        check_image(str_contains(iu_image_status(),'διπλή επέκταση'),"$label boundary $boundary");
    }
    unlink("$uploads/sample.py.jpg");
    file_put_contents($paths[2],$old[2]);
    file_put_contents($root,$plain.$guard('(?i)^(?:error_log|\.env|settings\.INI)$'));
    check_image(str_contains(iu_image_status(),'Διαθέσιμη για'),"$label flat noncapturing literal list");
    foreach (['^(x\.php|private\.JPEG)$','^(config|x\.avif)$','^(a|b.*)$','^a|b$','^(a||b)$',
        '\.(php|py|exe)(\.|$)','\.(php|sh)(.|$)','\.(php|py)','^(a+)+$',str_repeat('x',1025),
        '^('.str_repeat('x|',32).'y)$'] as $index=>$pattern) {
        file_put_contents($root,$plain.$guard($pattern));
        check_image(str_contains(iu_image_status(),'περιορισμός πρόσβασης'),"$label invalid or media group $index");
    }
    foreach ($paths as $i=>$path) file_put_contents($path,$old[$i]);
    $sub=WP_CONTENT_DIR.'/uploads/nested';
    mkdir($sub);
    // Synthetic inventory only. Exercise ordinary files as well as late additions.
    $names=[];
    foreach (['jpg'=>1982,'jpg.webp'=>1983,'png'=>456] as $ext=>$count) {
        for ($i=0;$i<$count;++$i) $names[]="$sub/fixture-$i.$ext";
    }
    foreach ($names as $path) touch($path);
    $start=microtime(true);
    $status=iu_image_status();
    check_image(str_contains($status,'Διαθέσιμη για'),"$label 4421 public names in ".round((microtime(true)-$start)*1000)." ms");
    foreach ($names as $path) unlink($path);
    foreach (['photo.php.JPG','x.PhP8.jpeg','a.PHTML.backup.png','x.phar.avif','x.php.png.webp'] as $name) {
        touch("$sub/$name");
        check_image(str_contains(iu_image_status(),'περιορισμός πρόσβασης'),"$label script overlap $name");
        toggle_image(true,false);
        unlink("$sub/$name");
    }
    // A name collision is relevant only below the directory that owns the rule.
    $outside=ABSPATH.'outside.php.jpg';
    touch($outside);
    check_image(str_contains(iu_image_status(),'Διαθέσιμη για'),"$label unrelated tree excluded");
    unlink($outside);
    symlink($root,"$sub/linked.jpg");
    check_image(str_contains(iu_image_status(),'ελλιπής'),"$label linked file");
    unlink("$sub/linked.jpg");
    $deep=$sub.str_repeat('/d',65);
    mkdir($deep,0755,true);
    check_image(str_contains(iu_image_status(),'ελλιπής'),"$label depth limit");
    while ($deep!==$sub) { rmdir($deep); $deep=dirname($deep); }
    file_put_contents("$sub/.htaccess","<Files secret.JPG>\n$deny\n</Files>");
    $message=iu_image_status();
    check_image(str_contains($message,'κανόνας πρόσβασης σε εικόνες') && !str_contains($message,'secret'),
        "$label explicit media rule blocks even empty directory");
    unlink("$sub/.htaccess");
    symlink($sub,"$sub/loop");
    check_image(str_contains(iu_image_status(),'περιορισμός πρόσβασης'),"$label symlink blocks incomplete scan");
    unlink("$sub/loop");
    chmod($sub,0000);
    clearstatcache();
    check_image(str_contains(iu_image_status(),'περιορισμός πρόσβασης'),"$label unreadable directory");
    chmod($sub,0755);
    clearstatcache();
    rmdir($sub);
    check_image(str_contains(iu_image_status(),'Διαθέσιμη για'),"$label no stale negative result");
    toggle_image(true);
    file_put_contents($root,"\n$deny\n",FILE_APPEND);
    check_image(str_contains(iu_image_status(),'περιορισμός πρόσβασης'),"$label new restriction while ON");
    if ($plugin===IU_IMAGE_CF) {
        do_action('webpc_refresh_loader',true);
        check_image(!has_filter(IU_IMAGE_FILTER) && get_option('iu_image_recovery')===IU_IMAGE_CF &&
            str_contains(file_get_contents($content_rules),'Cache-Control "private"'),
            'Converter regeneration under a new restriction restores private');
    }
    toggle_image(false);
    check_image(!iu_image_owner() && !get_option('iu_image_recovery') &&
        file_get_contents($root)===$old[0]."\n$deny\n" &&
        str_contains(file_get_contents($content_rules),$php_guard),"$label rollback preserves restrictions");
    file_put_contents($root,$old[0]);
    iu_image_verify($plugin,iu_image_files($plugin),true,false);
}

if ($restore || ($argv[2] ?? '') === 'upgrade-write') {
    require __DIR__.'/image-e2-upgrade.php';
    return;
}

$options=['blog_public'=>1,'compressx_output_format_avif'=>1,'compressx_output_format_webp'=>0];
$root=ABSPATH.'.htaccess';
if (($argv[2] ?? '') === 'e2-native') {
    require __DIR__.'/image-e2-native.php';
    return;
}
// Exact access blocks from the pilot, applied to synthetic site trees only.
$cron_guard=<<<'RULE'
<Files "wp-cron.php">
  Require all denied
</Files>
RULE;
$php_guard=<<<'RULE'
<FilesMatch "(?i)\.(?:php[0-9]?|phtml|phar)(?:$|\.)">
    Require all denied
</FilesMatch>
RULE;
$cron_guard=str_replace("\r\n","\n",$cron_guard);
$php_guard=str_replace("\r\n","\n",$php_guard);
$content_rules=WP_CONTENT_DIR.'/.htaccess';
file_put_contents($content_rules,$php_guard."\n");

$custom=$cron_guard."\n"."Header merge Vary Origin\n# BEGIN LSCACHE\n# untouched\n# END LSCACHE\n";
file_put_contents($root,$custom);
do_action('activate_'.IU_PLUGIN_BASENAME,false);
check_image(get_option('istodata_utilities_settings')['hosting']['image_format_cache']===false,'default OFF');
check_image(iu_kit_storage_enabled() && wp_next_scheduled('iu_weekly_storage_recalc') &&
    $wpdb->reads===1 && has_action('iu_storage_queue_continue','iu_maybe_process_queue_batch')!==false,
    'storage activation and continuation hooks');
$options['iu_storage_queue_status']=['status'=>'pending','current_dir_position'=>500];
$events['iu_storage_queue_continue']=time()+10;
check_image(str_contains(iu_image_status(),'Απαιτείται ενεργό CompressX ή Converter for Media.'),'missing optimizer guidance');
toggle_image(true,false);
$options['active_plugins']=[IU_IMAGE_CX,IU_IMAGE_CF];
check_image(str_contains(iu_image_status(),'Είναι ενεργά και τα δύο plugins.'),'conflicting optimizers guidance');
toggle_image(true,false);
$options['active_plugins']=[IU_IMAGE_CX];
$cx=new CompressX_Webp_Rewrite();
$cx->create_rewrite_rules();
check_image(str_contains(iu_image_status(),'Διαθέσιμη για CompressX (AVIF)') && str_contains(iu_image_status(),'παλιά αρχεία WebP'),'CompressX available');
check_access_scopes(IU_IMAGE_CX);
toggle_image(true,false,false);
chmod($root,0444);
clearstatcache();
toggle_image(true,false);
chmod($root,0644);
clearstatcache();
file_put_contents($root,"Header unset Vary\n");
toggle_image(true,false);
file_put_contents($root,"AuthType Basic\n");
toggle_image(true,false);
file_put_contents($root,$custom);
$options['compressx_general_settings']['image_load']='compat_htaccess';
toggle_image(true,false);
$options['compressx_general_settings']['image_load']='htaccess';
$fail_save=true;
toggle_image(true,false);
check_image(file_get_contents($root)===$custom && !get_option('iu_image_recovery'),'failed save restores exact root');
$fail_save=false;
toggle_image(true);
check_image(str_contains(iu_image_status(),'Διατηρήστε το BYPASS') && !str_contains(iu_image_status(),'Ενεργή στον server'),'CompressX private transition');
$options['compressx_general_settings']['disable_cache_control']=true;
$cx->create_rewrite_rules();
$cx->create_rewrite_rules();
check_image(save_mod_rewrite_rules() && substr_count(file_get_contents($root),iu_image_block())===1,'permalink writer, single Vary');
check_image(str_contains(iu_image_status(),'Ενεργή στον server για CompressX (AVIF)') &&
    str_contains(iu_image_status(),'Cloudflare') && str_contains(iu_image_status(),'IfModule'),'CompressX active');
toggle_image(false,false);
check_image(str_contains(file_get_contents($root),iu_image_block()),'retain last Vary');
$options['compressx_general_settings']['disable_cache_control']=false;
$cx->create_rewrite_rules();
toggle_image(false);
check_image(str_starts_with(file_get_contents($root),$custom),'custom directives preserved');
toggle_image(true);
do_action('deactivate_plugin',IU_IMAGE_CX);
check_image(!iu_image_owner(),'optimizer change');
$cx->remove_rewrite_rule();
foreach ([WP_CONTENT_DIR,WP_CONTENT_DIR.'/uploads'] as $dir) file_put_contents($dir.'/.htaccess',"\n# custom\n",FILE_APPEND);
$options['active_plugins']=[IU_IMAGE_CF];
do_action('webpc_refresh_loader',true);
$native = WP_CONTENT_DIR.'/.htaccess';
check_access_scopes(IU_IMAGE_CF);
$inert = file_get_contents($native);
check_image(str_contains(iu_image_status(),'Διαθέσιμη για Converter for Media (WebP)') &&
    str_contains(iu_image_status(),'χωρίς WebP'),'Converter available');
check_image(str_contains($inert,'# BEGIN CompressX'),'retained inert CompressX markers');
file_put_contents($native,str_replace('# END CompressX',"RewriteEngine On\n# END CompressX",$inert));
toggle_image(true,false);
file_put_contents($native,$inert);
$fail_save=true;
toggle_image(true,false);
iu_image_verify(IU_IMAGE_CF,iu_image_files(IU_IMAGE_CF),true,false);
check_image(!get_option('iu_image_recovery'),'failed save restored native private');
$fail_save=false;
toggle_image(true);
do_action('webpc_refresh_loader',true);
check_image(str_contains(iu_image_status(),'Ενεργή στον server για Converter for Media (WebP)') &&
    str_contains(iu_image_status(),'Cloudflare') && str_contains(iu_image_status(),'ένα έτος'),'Converter regenerated');
do_action('webpc_refresh_loader',true,true);
check_image(str_contains(file_get_contents(WP_CONTENT_DIR.'/.htaccess'),'Cache-Control "private"'),'debug stays private');
$options['webpc_settings']['extensions']=['jpg','png','webp','jpeg'];
do_action('webpc_refresh_loader',true);
check_image(str_contains(iu_image_status(),'Ενεργή'),'normal rules after debug, reordered extensions');
toggle_image(false);
toggle_image(true);
$options['webpc_settings']['loader_type']='passthru';
do_action('webpc_refresh_loader',true);
check_image(!has_filter(IU_IMAGE_FILTER) && get_option('iu_image_recovery'),'mode change disarms filter');
$options['webpc_settings']['loader_type']='htaccess';
do_action('webpc_refresh_loader',true);
toggle_image(false);
toggle_image(true);
check_image(iu_kit_storage_enabled() && get_option('iu_storage_queue_status')['current_dir_position']===500 &&
    wp_next_scheduled('iu_storage_queue_continue'),'image transitions preserve Hosting and pending storage');
do_action('deactivate_'.IU_PLUGIN_BASENAME,false);
check_image(!$wpdb->lease && !get_option('iu_storage_queue_status') && !wp_next_scheduled('iu_storage_queue_continue') &&
    !wp_next_scheduled('iu_weekly_storage_recalc'),'storage deactivation with pending work');
check_image(!iu_image_owner() && !has_filter(IU_IMAGE_FILTER),'Kit deactivation');
iu_image_verify(IU_IMAGE_CF,iu_image_files(IU_IMAGE_CF),true,false);
check_image(str_contains(file_get_contents(WP_CONTENT_DIR.'/.htaccess'),'# custom'),'private restored with custom directives');
toggle_image(true);
define('WP_UNINSTALL_PLUGIN','istodata-utilities/istodata-utilities.php');
require dirname(__DIR__).'/uninstall.php';
check_image(!iu_image_owner(),'uninstall restores private');
iu_image_verify(IU_IMAGE_CF,iu_image_files(IU_IMAGE_CF),true,false);
foreach (['wp-content/uploads-webpc','wp-content/uploads','wp-content',''] as $dir) unlink(ABSPATH.$dir.'/.htaccess');
unlink(ABSPATH.'wp-admin/includes/file.php');
foreach (['wp-admin/includes','wp-admin','wp-content/uploads-webpc','wp-content/uploads','wp-content',''] as $dir) rmdir(ABSPATH.$dir);
