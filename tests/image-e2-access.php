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
// Cloud1 pilots: preserve actual directive order and line numbers, anonymize host and files.
$uploadsRules = "$uploads/.htaccess";
$savedRules = file_get_contents($uploadsRules);
$fixture_home = 'https://www.example.org';
$origin = home_url().'/wp-content/uploads';
foreach (['brand.png','art.jpg','art.HTM.jpg'] as $name) touch("$uploads/$name");
$single = iu_e2_scope(['profile'=>'selected','urls'=>"$origin/brand.png"],$origin);
$pair = iu_e2_scope(['profile'=>'selected','urls'=>"$origin/brand.png\n$origin/art.jpg"],$origin);
$redirect = 'RewriteRule ^ https://www.example.org%{REQUEST_URI} [R=301,L,NE]';
$apex = 'RewriteCond %{HTTP_HOST} ^example\.org$ [NC]';
$https = 'RewriteCond %{HTTPS} !=on [OR]';
$www = 'RewriteCond %{HTTP_HOST} !^www\.example\.org$ [NC]';
$acme = 'RewriteRule ^\.well-known/(acme-challenge|pki-validation)/ - [L]';
$handler = 'AddHandler cgi-script .php .phtml .php3 .pl .py .jsp .asp .htm .shtml .sh .cgi';
$pairGuard = "$handler\nOptions -ExecCGI\n";
file_put_contents($root,"# canonical\nRewriteEngine On\n$apex\n$redirect\n");
expect_e2(!$check($single), 'apex redirect line 4 / one logo');
foreach (['flat','ym','mixed'] as $layout) {
    expect_e2(!$check(iu_e2_scope(['profile'=>$layout],$origin)), "redirect only $layout");
}
$both = "RewriteEngine On\n$acme\n$https\n$www\n$redirect".str_repeat("\n",51)."$acme\n";
file_put_contents($root,$both);
file_put_contents($uploadsRules,str_repeat("\n",8).$pairGuard.$savedRules);
expect_e2(!$check($pair), 'ACME/PKI 2+56, HTTPS 5 and Wordfence 9+10 / selected');
foreach (['flat','ym','mixed'] as $layout) {
    $why = $check(iu_e2_scope(['profile'=>$layout],$origin));
    expect_e2(count($why)===1 && str_contains($why[0],'γραμμή 9') && str_contains($why[0],'CGI'), "future CGI ambiguity $layout");
}
expect_e2((bool)$check(iu_e2_scope(['profile'=>'selected','urls'=>"$origin/art.HTM.jpg"],$origin)), 'CGI intermediate extension');
expect_e2((bool)$check(iu_e2_scope(['profile'=>'selected','urls'=>"$origin/art.jpg",'dirs'=>'gallery'],$origin)), 'Selected with an open level');
file_put_contents($uploadsRules,$savedRules."\nAddHandler cgi-script .php .pl .cgi\nOptions -ExecCGI\n");
expect_e2(!$check(iu_e2_scope(['profile'=>'mixed'],$origin)), 'closed script vocabulary permits open levels');
foreach (["Options -ExecCGI\n","$handler\n","Options -ExecCGI\n$handler\n","$handler\nOptions +ExecCGI\n",
    "$handler .jpg\nOptions -ExecCGI\n","$handler .avif\nOptions -ExecCGI\n","$handler .webp\nOptions -ExecCGI\n",
    "$handler\nRewriteEngine On\nOptions -ExecCGI\n","$pairGuard\nRequire all denied\n",
    "RewriteOptions InheritBefore\n","$apex\n$redirect\n"] as $k=>$extra) {
    file_put_contents($uploadsRules,$savedRules."\n".$extra);
    expect_e2((bool)$check($pair),"uploads conflict $k");
}
file_put_contents($uploadsRules,$savedRules);
foreach (["$www\n$redirect","RewriteCond %{HTTPS} !=on\n$redirect","$apex\n$redirect"] as $ok) {
    file_put_contents($root,$ok);
    expect_e2(!$check($pair),'inert canonical condition');
}
foreach (["$https\n$redirect", "$apex [OR]\n$redirect", "$https\n$apex\n$www\n$redirect",
    "$apex\nHeader set X-Frame-Options DENY\n$redirect", "$www\nRewriteRule ^ /gate.php [L]\n$redirect",
    str_replace('!^','^',$both),str_replace('www\.example','other\.example',$both),
    str_replace('%{REQUEST_URI}','/changed%{REQUEST_URI}',$both),str_replace('https://','http://',$both),
    str_replace('https://www.', 'https://other.', $both),str_replace('[R=301,L,NE]','[R=301,L,NE,QSD]',$both),
    str_replace('HTTPS','HTTP_COOKIE',$both),str_replace('pki-validation','pki-validation)|(^wp-content',$both),
    str_replace(' - [L]',' /index.php [L]',$both),"$both\nRewriteRule ^ - [F,L]",
    "RewriteRule ^unrelated/.* - [S=1]\n$both", "$both\nRewriteOptions Inherit",
    "$both\nRewriteRule ^wp-content/uploads/.* - [F,L]",
    "$both\nRewriteRule \.avif$ - [F,L]", "$both\nRewriteRule \.webp$ - [F,L]",
    "$both\nRewriteCond %{HTTP:Authorization} .\nRewriteRule ^ /private [L]","$both\nRewriteOptions InheritDown"] as $k=>$rule) {
    file_put_contents($root,$rule);
    expect_e2((bool)$check($pair),"root guard $k");
}
$fixture_home = 'https://example.org';
file_put_contents($root,'RewriteCond %{HTTP_HOST} ^www\.example\.org$ [NC]'."\n".str_replace('www.','',$redirect));
expect_e2(!$check(iu_e2_scope(['profile'=>'flat'],home_url().'/wp-content/uploads')), 'www to apex');
unset($fixture_home);
foreach (['brand.png','art.jpg','art.HTM.jpg'] as $name) unlink("$uploads/$name");
file_put_contents($root,$before);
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
foreach (["RewriteOptions InheritBefore", "RewriteOptions Inherit\nRewriteOptions Inherit",
    "RewriteCond %{HTTP_ACCEPT} (image/webp|.*)\nRewriteCond %{REQUEST_FILENAME} -f\nRewriteRule \.(?:jpe?g|png)$ - [NC,L]"] as $line) {
    file_put_contents($native,str_replace('RewriteEngine On',"RewriteEngine On\n".$line,$original));
    expect_e2((bool)$check($selected),'unverified inheritance or custom Accept');
}
file_put_contents($native,str_replace('RewriteEngine On',"RewriteEngine On\nRewriteRule . /gate.php [L]",$original));
expect_e2((bool)$check($selected),'dynamic rewrite inside vendor markers');
file_put_contents($native,$original);
