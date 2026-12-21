<?php
// Run inside the disposable two-adapter preflight suite.
if (PHP_SAPI !== 'cli' || !isset($check, $uploads)) exit(2);
$root = ABSPATH.'.htaccess';
$before = file_get_contents($root);
$fixture = <<<'APACHE'
<IfModule mod_rewrite.c>
RewriteRule litespeed/debug/.*\.log$ - [F,L]
RewriteRule (^|/)\.litespeed_conf\. - [F,L]
RewriteRule ^wp-content/.*\.(?:php[0-9]?|phtml|phar)(?:$|[/.]) - [F,NC,L]
RewriteRule ^(?:wp-mail\.php|xmlrpc\.php)$ - [F,NC,L]
</IfModule>
<FilesMatch "^(wp-config\.php|php\.ini|\.user\.ini|error_log)$">
    Require all denied
</FilesMatch>
<FilesMatch "(?i)\.(?:php[0-9]?|phtml|phar)(?:$|\.)">
    Require all denied
</FilesMatch>
APACHE;
$pilot = ['slide-5.jpg','the-classic-blend-black-white-and-forever-wedding-bride-400x600.jpg','logo-header-desktop-1.png','slide-1.jpg'];
foreach ($pilot as $name) touch("$uploads/$name");
$four = iu_e2_scope(['profile'=>'selected','urls'=>implode("\n", array_map(fn($n)=>"$base/$n", $pilot))],$base);
file_put_contents($root,$before."\n".$fixture."\n");
foreach ([$four,$flat,$mixed,$ym,$gallery] as $choice) {
    expect_e2(!$check($choice), 'pilot guards '.$choice['profile'].' '.implode(',', $choice['dirs']));
}
foreach ($pilot as $name) unlink("$uploads/$name");
$cases = [
    'unrelated directory'=>['RewriteRule ^private/.*$ - [F,L]',false,false],
    'overlapping directory'=>['RewriteRule ^wp-content/uploads/gallery/.*$ - [F,L]',true,true],
    'mobile vary'=>['RewriteRule .* - [E=Cache-Control:vary=%{ENV:VARIANT}+mobile]',false,false],
    'canonical'=>["RewriteCond %{HTTP_HOST} ^example\\.org$ [NC,OR]\nRewriteCond %{HTTPS} !=on\nRewriteRule ^ https://images.example.org%{REQUEST_URI} [R=301,L]",false,false],
    'redirect elsewhere'=>["RewriteCond %{HTTPS} !=on\nRewriteRule ^ https://other.example.org%{REQUEST_URI} [R=301,L]",true,true],
    'unconditional redirect'=>['RewriteRule ^ https://images.example.org%{REQUEST_URI} [R=301,L]',true,true],
    'renamed log'=>['RewriteRule audit/.*\.log$ - [G,L]',false,false],
    'renamed hidden'=>['RewriteRule (^|/)\.settings\. - [F,L]',false,false],
    'exact target'=>['<Files "a.jpg">'."\nRequire all denied\n</Files>",true,true],
    'sibling'=>['<FilesMatch "^other\.jpg$">'."\nRequire all denied\n</FilesMatch>",false,true],
    'rewritten original'=>['RewriteRule ^wp-content/uploads/gallery/a\.jpg$ - [F,L]',true,true],
    'literal sibling'=>['RewriteRule ^wp-content/uploads/gallery/b\.jpg$ - [R=403,L]',false,true],
    'future avif'=>['<Files "*.avif">'."\nRequire all denied\n</Files>",true,true],
    'future webp'=>['RewriteRule \.webp$ - [F,L]',true,true],
    'private future'=>['<Files "later.png">'."\nRequire all denied\n</Files>",false,true],
    'sibling auth'=>["<Files \"other.jpg\">\n<IfModule !mod_authz_core.c>\nOrder Deny,Allow\nDeny from all\nAllow from 192.0.2.1\n</IfModule>\n</Files>",false,true],
    'unknown restriction'=>['RewriteRule ^(?!safe).* - [F,L]',true,true],
    'unknown rewrite'=>['RewriteRule ^(.*)$ /gate.php [L]',true,true],
    'alternative'=>['RewriteRule \.jpg$|\.log$ - [F,L]',true,true],
    'global'=>['Require all denied',true,true],
    'private policy'=>['Header set Cache-Control "no-store"',true,true],
    'comment'=>["# no-store noindex\n# RewriteRule . - [F]",false,false],
    'security header'=>['Header always set X-Content-Type-Options nosniff',false,false],
    'indexing'=>['Header set X-Robots-Tag noindex',false,false],
    'unrelated header'=>["<Files \"*.html\">\nHeader set Cache-Control no-store\n</Files>",false,false],
    'broken'=>["<Files \"*.log\">\nRequire all denied",true,true],
    'conditional'=>["RewriteCond %{HTTP_COOKIE} member\nRewriteRule . - [F,L]",true,true],
    'dynamic handler'=>['SetHandler application/x-httpd-php',true,true],
    'unsafe syntax'=>["Require all \\\ndenied",true,true],
    'normalized'=>[" <FilesMatch\t\"\\.log$\" >\n Deny   from  all\n </FilesMatch>",false,false],
];
foreach ($cases as $name=>[$rule,$closed,$open]) {
    file_put_contents($root,$before."\n".$rule."\n");
    expect_e2((bool)$check($selected)===$closed && (bool)$check($gallery)===$open,$name);
}
file_put_contents($root, "Require all denied\nHeader set Cache-Control no-store\nRewriteRule . - [F]\n");
$all = $check($selected);
expect_e2(count($all)===3 && str_contains($all[1],'.htaccess, γραμμή 2'), 'aggregate by directive and line');
file_put_contents($root,$before);
$nested=iu_e2_scope(['profile'=>'selected','urls'=>$base.'/gallery/a.jpg','dirs'=>'wpcf7_uploads'],$base);
expect_e2(!$check($selected) && $check($nested),'empty protected folder is excluded until selected');
file_put_contents("$output/uploads/gallery/.htaccess",'<Files "a.jpg'.$suffix.'">'."\nRequire all denied\n</Files>");
expect_e2($check($selected) && !$check($flat),'future derivative under its own parent');
touch("$output/uploads/gallery/a.jpg$suffix");
expect_e2((bool)$check($selected),'existing restricted derivative');
unlink("$output/uploads/gallery/a.jpg$suffix");
unlink("$output/uploads/gallery/.htaccess");
file_put_contents("$uploads/2026/01/.htaccess",$guard);
expect_e2(!$check($selected) && $check($ym) && $check($mixed),'other month and protected future level');
unlink("$uploads/2026/01/.htaccess");
$huge = "$uploads/gallery/.htaccess";
file_put_contents($huge, str_repeat('#',1048577));
expect_e2((bool)$check($selected),'incomplete inspection');
unlink($huge);
file_put_contents($native,str_replace('RewriteEngine On',"  RewriteEngine\t On  ",$original));
expect_e2(!$check($selected),'native spacing');
file_put_contents($native,str_replace('RewriteEngine On',"RewriteEngine On\nRewriteRule . /gate.php [L]",$original));
expect_e2((bool)$check($selected),'dynamic rewrite inside vendor markers');
file_put_contents($native,$original);
