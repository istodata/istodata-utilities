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
function is_admin(){return false;}
$wpdb=new class {
    public $options='wp_options';
    public $lease;
    public $reads=0;
    function get_var($sql){++$this->reads;return $this->lease;}
    function delete($table,$where){if($this->lease===$where['option_value']) $this->lease=null;}
};
$wpdb->lease=(time()+300).':test';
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
$options=['blog_public'=>1,'compressx_output_format_avif'=>1,'compressx_output_format_webp'=>0];
$root=ABSPATH.'.htaccess';
$custom="Header merge Vary Origin\n# BEGIN LSCACHE\n# untouched\n# END LSCACHE\n";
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
