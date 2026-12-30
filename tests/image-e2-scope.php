<?php
define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/includes/image-e2-scope.php';

function check($ok, $label) {
    if (!$ok) throw new RuntimeException($label);
}

function fixture($profile, $dirs = '', $urls = '', $base = 'https://dev.istodata.com/ef619/') {
    return iu_e2_scope(compact('profile', 'dirs', 'urls'), $base);
}

$base = 'https://dev.istodata.com/ef619/';
$one = $base . 'pick/one.jpg';
$all = fixture('mixed', "gallery/\nelementor/thumbs/", $one);
check(!$all['errors'], 'combined');
$rules = iu_e2_rules($all);
foreach (['authorization','range','wordpress_','wp-postpass_','wp_woocommerce_session_','phpsessid',
    'http.request.uri.query eq ""','http.request.method eq "GET"'] as $guard) {
    foreach ($rules as $rule) check(str_contains($rule,$guard),'request guard '.$guard);
}
foreach (['image/jpeg','image/png','image/avif','image/webp','"private"','"Accept"','set-cookie','http.response.code eq 200'] as $token) {
    foreach (['Guard','Private'] as $name) check(str_contains($rules[$name],$token),'response guard '.$token);
}
// The EF619 target is now intentionally narrower for future uploads.
foreach ($rules as $name=>$rule) {
    check(strlen($rule)<=4096 && str_contains($rule,'contains "/."'),$name.' hidden');
    foreach (iu_e2_script_tokens() as $token) {
        check(str_contains($rule,'contains ".'.$token.'."'),$name.' '.$token);
        $unsafe='gallery/name.'.strtoupper($token).'.JPEG';
        check(!iu_e2_match($all,$unsafe) && fixture('selected','',$base.$unsafe)['errors'],'script '.$token);
    }
}
check(!iu_e2_match($all,'.hidden.png') && iu_e2_match($all,'file.v2.jpg'),'hidden and safe multidot');
check(iu_e2_rules(fixture('mixed', "elementor/thumbs\r\ngallery", $one)) === $rules, 'canonical order');
foreach (['flat','ym','mixed','selected'] as $profile) {
    $s = fixture($profile, 'extra/', $profile === 'selected' ? $one : '');
    $flat = in_array($profile, ['flat','mixed'], true);
    $ym = in_array($profile, ['ym','mixed'], true);
    check(!$s['errors'] && count(iu_e2_rules($s)) === 4, $profile);
    foreach (['x-320x240.JPG','a.jpeg','b.PnG'] as $f) check(iu_e2_match($s,$f) === $flat, $f);
    foreach (['0001/01/a.jpeg','2026/12/a.png','2042/03/b.jpg'] as $f) check(iu_e2_match($s,$f) === $ym, $f);
    check(iu_e2_match($s,'pick/one.jpg') === ($profile === 'selected'), 'selected');
    check(iu_e2_match($s,'extra/ok.jpg'), 'extra');
    foreach (['pick/two.jpg','extra/sub/a.jpg','b.webp','a.jpg.avif','a%20b.png','a;b.png','a.JPG?1',
        '0000/01/a.jpg','2040/00/a.jpg','2040/13/a.jpg','202x/01/a.jpg','2026/01/sub/a.jpg','/a.png','../a.jpg'] as $f) {
        check(!iu_e2_match($s,$f), $f);
    }
}
foreach (['../a','a/.','/', '/gallery','a//','./foo','test\\a','a/*','x" or true','%2e','a//b','a?x',
    'https://example.org','a;b',"a\0", "a\na/",'2026/01', ['foo']] as $d) {
    $s = fixture('mixed',$d);
    check($s['errors'] && !iu_e2_rules($s), 'reject dir ' . json_encode($d));
}
check(fixture('flat',"a\na/sub")['warnings'], 'parent level');
foreach (['',$one."\n".$one,'https://dev.istodata.com/ef619x/a.jpg','https://dev.istodata.com@other.org/ef619/a.jpg',
    $one.'#x',$one.'?session=abc',$base.'a/../b.jpg',$base.'a%2fb.jpg',$base.'a"inject.jpg', ['bad']] as $url) {
    check(fixture('selected','',$url)['errors'], 'reject URL');
}
check(fixture('selected','pick',$one)['errors'], 'file already included');
check(fixture('bogus')['errors'], 'profile');
foreach (['http://demo.org/a','https://demo.org/','https://demo.org/a%20','https://demo.org/a#',
    'https://demo.org:444/a','https://demo.org/a"/x','https://u@demo.org/a'] as $root) {
    check(fixture('flat','','',$root)['errors'], 'URL base');
}
foreach (['flat'=>2329,'ym'=>2866,'mixed'=>2986,'selected'=>1298] as $profile=>$size) {
    $uploads = 'https://dev.istodata.com/wp-content/uploads/';
    $s = fixture($profile,'',$profile === 'selected' ? $uploads.'pick/one.jpg' : '',$uploads);
    check(max(array_map('strlen',iu_e2_rules($s))) === $size, 'offsets '.$profile);
}
foreach ([4095,4096,4097] as $length) {
    check((bool)iu_e2_length_errors(['Guard'=>str_repeat('a',$length)]) === ($length > 4096), 'limit');
}
$urls = [];
for ($i=0;$i<200;$i++) $urls[] = $base."pictures/asset-$i.jpg";
check(count(iu_e2_length_errors(iu_e2_rules(fixture('selected','',implode("\n",$urls))))) === 4, 'overflow');
// Digest of the eight ordered rule sets from the public 3.1.1 ZIP.
$sets = [];
foreach (['flat','ym','mixed','selected'] as $profile) {
    $base311 = 'https://dev.istodata.com/wp-content/uploads/';
    foreach (['','extra/'] as $dirs) {
        $urls = $profile === 'selected' ? $base311.'pick/one.jpg' : '';
        $sets[] = iu_e2_rules(iu_e2_scope(compact('profile','dirs','urls'), $base311));
    }
}
check(hash('sha256', serialize($sets)) === 'a34ef8ba4d6b083f93cc7f544401b929812637b6f6991363638546469b0439bb', '3.1.1 expressions changed');
echo "E2 scope and verified expressions OK\n";

