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
// Exact bytes of the four expressions deployed on dev.istodata.com, 2026-12-21 (EF619).
check(array_map('strlen', $rules) === ['Vary'=>1841, 'Excluded'=>1845, 'Guard'=>2268, 'Private'=>2264], 'lengths');
check(array_map(static function ($s) { return hash('sha256', $s); }, $rules) === [
    'Vary' => 'fcf6108a4de340b6df59852f2335ca749ca35821bc0aeb1f0d91fef247983285',
    'Excluded' => 'c3b84bdacf8b99d56686c6687ecb5332dddb7b3dd10681f8621910dbbec28f69',
    'Guard' => '12b5081c0895dcdc3bf632f7c200b22ea7facbe41840619d3bf273919cbf88fb',
    'Private' => 'e6bdaa0a19ac8eabdd092fc94c4ffaa87109aad2659cb876d7f4d0b721e0f38b',
], 'verified rule text');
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
foreach (['flat'=>1353,'ym'=>1890,'mixed'=>2010,'selected'=>1298] as $profile=>$size) {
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
echo "E2 scope and verified expressions OK\n";

