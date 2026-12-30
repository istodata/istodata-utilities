<?php
// CLI only, inside image-format-cache.php's disposable WordPress tree.
if (PHP_SAPI !== 'cli' || !defined('IU_PLUGIN_VERSION')) exit(2);
check_image(!function_exists('iu_e2_library') && !function_exists('iu_e2_preflight'), 'no ordinary bootstrap');
require dirname(__DIR__).'/includes/image-e2-scope.php';
require dirname(__DIR__).'/includes/image-e2-preflight.php';
$cx = $argv[3] === 'cx';
$adapter = $cx ? IU_IMAGE_CX : IU_IMAGE_CF;
$options['active_plugins'] = [$adapter];
$uploads = WP_CONTENT_DIR.'/uploads';
$context = $argv[4] ?? 'frontend';
$pilot = in_array($context, ['frontend','admin','cron'], true) ? '' : $context;
$paths = [$root, WP_CONTENT_DIR.'/.htaccess', $uploads.'/.htaccess',
    WP_CONTENT_DIR.($cx ? '/compressx-nextgen' : '/uploads-webpc').'/.htaccess', $uploads.'/wpcf7_uploads/.htaccess'];
$names = ['slide-5.jpg','the-classic-blend-black-white-and-forever-wedding-bride-400x600.jpg','logo-header-desktop-1.png','slide-1.jpg'];
$base = home_url().'/wp-content/uploads';
try {
    foreach ($names as $name) touch($uploads.'/'.$name);
    file_put_contents($root, "# site\n");
    file_put_contents($paths[1], "# content\n");
    if ($cx) (new CompressX_Webp_Rewrite())->create_rewrite_rules();
    else do_action('webpc_refresh_loader',true);
    if (!$pilot) {
        $blocks = [];
        foreach (array_slice($paths,1,$cx ? 2 : 3) as $path) $blocks[] = file_get_contents($path);
        $digest = hash('sha256',implode("\n",$blocks));
        echo 'Native SHA-256 '.$digest."\n";
        // Same generated blocks on 6.7.5 and 6.7.6 under this exact CLI fixture.
        if (!$cx) check_image($digest === 'bda86082ffb967b00755e686aa49c8c7d9c485738f2336595d258f1313415964',
            'Converter native contract');
        // Model the literal native predicate, never interpret server regex. A zero
        // weight still matches: this is a limitation, not a successful HTTP test.
        $format = $cx ? 'avif' : 'webp';
        $token = 'image/'.$format;
        foreach (array_slice($blocks,0,2) as $block) {
            check_image(str_contains($block, "RewriteCond %{HTTP_ACCEPT} $token\n"), 'literal Accept condition');
            foreach (['jpg','jpeg','png'] as $ext) {
                check_image(str_contains($block, '/$1.'.$ext.'.'.$format.' -f') &&
                    str_contains($block, '/$1.'.$ext.'.'.$format." [NC,T=$token,L]"), 'native sidecar '.$ext);
                $original = $ext === 'png' ? 'image/png' : 'image/jpeg';
                foreach ([['',true,$original], ['image/jpeg,image/png',true,$original],
                    [$token,false,$original], [$token.',*/*',true,$token],
                    [$token.';q=0,'.$original,true,$token]] as [$accept,$exists,$expected]) {
                    $actual = $exists && str_contains($accept,$token) ? $token : $original;
                    check_image($actual === $expected, 'literal negotiation '.$ext.' '.$accept);
                }
            }
        }
    }
    if ($pilot) {
        foreach ($paths as $index=>$path) {
            $input = $pilot.$index.'.txt';
            if (!is_file($input)) throw new RuntimeException('Incomplete fixture');
            if (!is_dir(dirname($path))) mkdir(dirname($path),0700,true);
            file_put_contents($path,file_get_contents($input));
        }
    }
    foreach (['selected','flat','mixed','ym'] as $profile) {
        $scope = iu_e2_scope(['profile'=>$profile,'urls'=>$profile==='selected' ?
            implode("\n",array_map(fn($name)=>$base.'/'.$name,$names)) : ''],$base);
        $issues = iu_e2_preflight($scope,$uploads,$adapter);
        echo "$profile ".($issues ? implode(' / ',$issues) : 'PASS')."\n";
        if (!$pilot && $issues) {
            foreach ([1,2] as $i) echo file_get_contents($paths[$i]);
            throw new Exception('Native rules failed');
        }
    }
} finally {
    foreach ($names as $name) unlink($uploads.'/'.$name);
    foreach ($paths as $path) if (is_file($path)) unlink($path);
    foreach (['wp-admin/includes/file.php'] as $name) unlink(ABSPATH.$name);
    foreach (['wp-admin/includes','wp-admin','wp-content/uploads/wpcf7_uploads','wp-content/compressx-nextgen',
        'wp-content/uploads-webpc','wp-content/uploads','wp-content',''] as $dir) if (is_dir(ABSPATH.$dir)) rmdir(ABSPATH.$dir);
}
