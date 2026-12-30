<?php
// Loaded by the CLI preflight suite with the same temporary native rewrites.
if (PHP_SAPI !== 'cli' || !defined('ABSPATH')) exit(2);
require_once dirname(__DIR__).'/includes/image-e2.php';
const ARRAY_A = 'ARRAY_A';
function current_user_can($cap) { return $cap === 'manage_options' && $GLOBALS['manager']; }
function iu_is_istodata_user() { return $GLOBALS['agency']; }
function check_ajax_referer($action,$key,$die) { return $_POST[$key] === 'valid'; }
function wp_create_nonce($action) { return 'token-'.$action; }
function wp_verify_nonce($nonce,$action) { return $nonce === wp_create_nonce($action); }
function wp_unslash($value) { return $value; }
function wp_get_upload_dir() { return ['basedir'=>WP_CONTENT_DIR.'/uploads','baseurl'=>home_url().'/wp-content/uploads']; }
function wp_json_encode($value) { return json_encode($value); }
function update_option($key,$value,$autoload) {
    if ($key !== 'iu_e2_selection' || $autoload !== false) throw new Exception('Unexpected mutation');
    $GLOBALS['options'][$key] = $value;
    return true;
}
class E2Reply extends Exception {
    public $data;
    function __construct($data,$code) {
        $this->data = $data;
        parent::__construct('AJAX '.$code, $code);
    }
}
function wp_send_json_error($data,$code) { throw new E2Reply($data,$code); }
function wp_send_json_success($data) { throw new E2Reply($data,200); }
function e2_call($changes,$code=200) {
    $_POST = $changes + ['mode'=>'check','nonce'=>'valid','profile'=>'mixed','dirs'=>'gallery/','urls'=>'','proof'=>''];
    try { iu_e2_ajax(); } catch (E2Reply $r) {
        if ($r->getCode() !== $code) throw $r;
        return $r->data;
    }
    throw new Exception('Missing JSON reply');
}
function e2_requests($plugin) {
    global $options, $manager, $agency, $wpdb;
    $wpdb = new class {
        public $calls=0;
        public $posts='posts',$postmeta='postmeta',$last_error='';
        function prepare($sql,...$args){return $sql;}
        function get_results($sql,$mode) {++$this->calls; return [['ID'=>1,'copies'=>1,'path'=>'gallery/a.jpg']];}
    };
    $options['active_plugins'] = [$plugin];
    $manager = false;
    $agency = true;
    e2_call([],403);
    $manager = true;
    $agency = false;
    e2_call([],403);
    $agency = true;
    e2_call(['nonce'=>'invalid'],403);
    e2_call(['dirs'=>['bad']],400);
    e2_call(['profile'=>'bogus'],400);
    e2_call(['dirs'=>'../'],400);
    $options['iu_image_recovery'] = $plugin;
    e2_call([],409);
    unset($options['iu_image_recovery']);
    $options['istodata_utilities_settings']['hosting']['image_format_cache'] = $plugin;
    e2_call([],409);
    unset($options['istodata_utilities_settings']);
    $file = WP_PLUGIN_DIR.'/'.$plugin;
    $version = file_get_contents($file);
    if ($plugin === IU_IMAGE_CF) {
        file_put_contents($file,'6.7.6');
        $patch = e2_call([]);
        expect_e2($patch['status']==='PASS' && $patch['proof'] && iu_image_settings_error($plugin)!=='', '6.7.6 E2 only');
        $options['webpc_settings']['loader_type']='passthru';
        expect_e2(e2_call([])['status']==='BLOCKED','6.7.6 non-native loader');
        unset($options['webpc_settings']['loader_type']);
    }
    file_put_contents($file,$plugin === IU_IMAGE_CF ? '6.7.7' : '0.9.41');
    $unknown = e2_call([]);
    expect_e2($unknown['status']==='UNVERIFIED' && !$unknown['proof'] && !$unknown['rules'], 'unverified version fails closed');
    file_put_contents($file,$version);
    $first = e2_call([]);
    expect_e2($first['status']==='PASS' && str_contains($first['scope'],'Mixed'), 'scoped PASS');
    expect_e2(!$first['errors'] && $first['proof'] && !$first['rules'] && $first['library']['covered']===1, 'draft without rules');
    expect_e2(get_option('iu_e2_selection')===['profile'=>'mixed','dirs'=>'gallery/','urls'=>''], 'selection only, no consent stored');
    $generate = ['mode'=>'generate','proof'=>$first['proof']];
    e2_call($generate,409);
    $generate['public']='1';
    e2_call(['dirs'=>'']+$generate,409);
    e2_call(['proof'=>'expired']+$generate,409);
    $before=$wpdb->calls;
    $reply=e2_call($generate);
    expect_e2($wpdb->calls===$before && $reply['library']===null,'no repeated SQL on generation');
    $wpdb->last_error='sensitive detail';
    $advisory=e2_call([]);
    expect_e2($advisory['status']==='WARNING' && !$advisory['errors'] && $advisory['warnings'] && $advisory['proof'] &&
        !str_contains(serialize($advisory),'sensitive detail'),'SQL failure advisory only');
    $wpdb->last_error='';
    expect_e2(array_keys($reply['rules'])===['Vary','Excluded','Guard','Private'], 'four confirmed rules');
    $root = ABSPATH.'.htaccess';
    $safe = file_get_contents($root);
    file_put_contents($root,"RewriteCond %{HTTP_COOKIE} member\nRewriteRule ^ - [F,L]\nRequire all denied\n");
    $denied = e2_call($generate);
    expect_e2($denied['status']==='BLOCKED' && count($denied['errors'])===2 &&
        str_contains($denied['errors'][0],'.htaccess, γραμμή 2') &&
        !str_contains(serialize($denied),ABSPATH) && !str_contains(serialize($denied),'HTTP_COOKIE') &&
        !$denied['rules'] && !$denied['proof'], 'changed restrictions block generation without disclosing rules');
    file_put_contents($root,$safe);
    $options['blog_public']=0;
    $blocked=e2_call($generate);
    expect_e2($blocked['status']==='BLOCKED' && !empty($blocked['errors']) && !$blocked['proof'] && !$blocked['rules'], 'recheck on generate');
    $options['blog_public']=1;
    e2_call(['profile'=>'flat']);
    e2_call($generate,409);
    unset($options['active_plugins'],$options['iu_e2_selection']);
}
