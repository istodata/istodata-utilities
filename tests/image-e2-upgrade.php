<?php
// Run via tests/image-format-cache.php with a private test-only vendor directory.
if (PHP_SAPI !== 'cli' || !defined('IU_PLUGIN_VERSION')) exit(2);
$files = ['.htaccess','wp-content/.htaccess','wp-content/uploads/.htaccess','wp-content/uploads-webpc/.htaccess'];
try {
    if (!$restore) {
        $options = ['blog_public'=>1,'compressx_output_format_avif'=>1,'compressx_output_format_webp'=>0];
        file_put_contents(ABSPATH.'.htaccess', "# existing\n");
        file_put_contents(WP_CONTENT_DIR.'/.htaccess', "# original\n");
        do_action('activate_'.IU_PLUGIN_BASENAME,false);
        $kind = $argv[3];
        $cx = new CompressX_Webp_Rewrite();
        if ($kind === 'cx') {
            $options['active_plugins']=[IU_IMAGE_CX];
            $cx->create_rewrite_rules();
            toggle_image(true);
            $options['compressx_general_settings']['disable_cache_control']=true;
            $cx->create_rewrite_rules();
        } elseif ($kind === 'cf') {
            $options['active_plugins']=[IU_IMAGE_CF];
            do_action('webpc_refresh_loader',true);
            toggle_image(true);
        } elseif ($kind !== 'off') throw new Exception('Unknown adapter');
        $saved=[];
        foreach ($files as $file) if (is_file(ABSPATH.$file)) $saved[$file]=file_get_contents(ABSPATH.$file);
        $json = json_encode(['options'=>$options,'files'=>$saved,'version'=>IU_PLUGIN_VERSION,'kind'=>$kind], JSON_THROW_ON_ERROR);
        if (!file_put_contents(WP_PLUGIN_DIR.'/upgrade.json',$json)) throw new Exception('Cannot save fixture');
    } else {
        check_image(!function_exists('iu_e2_library') && !function_exists('iu_e2_preflight'), 'no diagnostic bootstrap');
        require dirname(__DIR__).'/includes/image-e2.php';
        $kind=$fixture['kind'];
        $expected=['cx'=>IU_IMAGE_CX,'cf'=>IU_IMAGE_CF,'off'=>false][$kind];
        check_image(iu_image_owner()===$expected && iu_e2_legacy()===(bool)$expected,'owner preserved');
        check_image($options===$fixture['options'],'options unchanged on load');
        foreach ($files as $file) {
            $actual=is_file(ABSPATH.$file)?file_get_contents(ABSPATH.$file):null;
            check_image($actual===($fixture['files'][$file]??null),'preserve '.$file);
        }
        if ($kind === 'cx') {
            $options['compressx_general_settings']['disable_cache_control']=false;
            (new CompressX_Webp_Rewrite())->create_rewrite_rules();
        }
        if ($expected) {
            toggle_image(false);
            iu_image_verify($expected,iu_image_files($expected),true,false);
        }
        check_image(!iu_e2_legacy(),'upgrade '.$fixture['version'].' '.$kind.' and rollback');
    }
} finally {
    foreach ($files as $file) if (is_file(ABSPATH.$file)) unlink(ABSPATH.$file);
    unlink(ABSPATH.'wp-admin/includes/file.php');
    foreach (['wp-admin/includes','wp-admin','wp-content/uploads-webpc','wp-content/uploads','wp-content',''] as $d) rmdir(ABSPATH.$d);
}
