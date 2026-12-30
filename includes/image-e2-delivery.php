<?php
defined('ABSPATH') || exit;

// Read-only contract. Do not query or invoke vendor writers, compare rollback snapshots,
// or validate marker counts belonging to unrelated applications.
function iu_e2_native_valid($lines, $slot, $cx) {
    $target = '/wp-content/' . ($cx ? 'compressx-nextgen' : 'uploads-webpc') . ($slot === 2 ? '/uploads' : '');
    $module = '';
    $headers = [];
    $types = [];
    $matches = false;
    $engine = $inherit = $started = false;
    $rewrites = [];
    $conditions = [];
    foreach ($lines as $line) {
        if (preg_match('~^<IfModule mod_(rewrite|headers|mime|expires)\.c>$~iD', $line, $m)) {
            if ($module !== '') return false;
            $module = strtolower($m[1]);
            continue;
        }
        if (strcasecmp($line, '</IfModule>') === 0) {
            if (!$module || $matches || $conditions) return false;
            $module = '';
            continue;
        }
        if ($slot === 3) {
            if ($module === 'expires' && preg_match('~^Expires(?:Active On|ByType image/(?:avif|webp) ".+")$~iD', $line)) continue;
            if ($module !== 'mime' || !preg_match('~^AddType image/(webp|avif) \.\1$~iD', $line, $m)) return false;
            $types[] = strtolower($m[1]);
            continue;
        }
        if ($module === 'headers' && $slot === 1) {
            if (!$matches && preg_match('~^<FilesMatch "\(\?i\)\\\\\.\(([a-z|]+)\)\(\\\\\.\(webp\|avif\)\)\?\$">$~D', $line, $m)) {
                $extensions = explode('|', $m[1]);
                sort($extensions);
                if ($extensions !== ['jpeg','jpg','png','webp']) return false;
                $matches = true;
            } elseif ($matches && $line === '</FilesMatch>') {
                $matches = false;
            } elseif ($matches && preg_match('~^Header (?:always set (?:Cache-Control "private"|X-LiteSpeed-Cache-Control "no-cache")|append Vary "Accept")$~D', $line)) {
                $headers[] = $line;
            } else return false;
            continue;
        }
        if ($module !== 'rewrite') return false;
        if (strcasecmp($line, 'RewriteEngine On') === 0) {
            if ($started || $engine) return false;
            $engine = true;
            continue;
        }
        if (strcasecmp($line, 'RewriteOptions Inherit') === 0) {
            if (!$engine || $started || $inherit) return false;
            $inherit = true;
            continue;
        }
        $started = true;
        if (!$engine) return false;
        if (stripos($line, 'RewriteCond ') === 0 && count($conditions) < 4) {
            $conditions[] = substr($line, 12);
            continue;
        }
        if ($line === 'RewriteRule . - [L]' && in_array($conditions, [
            ['%{QUERY_STRING} original$'], ['%{QUERY_STRING} original$', '%{REQUEST_FILENAME} -f'],
        ], true)) {
            $conditions = [];
            continue;
        }
        // A substring such as "image/webp" does not prove a custom Accept
        // condition is safe. Only the literal generated predicates below qualify.
        if (count($conditions) === 3 &&
            ($conditions[1] === '%{REQUEST_FILENAME} -f' || $conditions[1] === $conditions[2] . ' [OR]')) {
            unset($conditions[1]);
            $conditions = array_values($conditions);
        }
        if ($cx && $line === 'RewriteRule (.+)\.webp ' . $target . '/$1.webp.avif [NC,T=image/avif,L]' &&
            $conditions === ['%{HTTP_ACCEPT} image/avif', '%{DOCUMENT_ROOT}' . $target . '/$1.webp.avif -f']) {
            $conditions = [];
            continue;
        }
        if ($cx && preg_match('~^RewriteRule \(\.\+\)\\\\\.(avif|webp) (\S+) \[NC,T=image/\1,L\]$~D', $line, $same)) {
            if ($same[2] !== $target . '/$1.' . $same[1] ||
                $conditions !== ['%{HTTP_ACCEPT} image/' . $same[1], '%{DOCUMENT_ROOT}' . $same[2] . ' -f']) return false;
            $conditions = [];
            continue;
        }
        if (!preg_match('~^RewriteRule \(\.\+\)\\\\\.(jpg|jpeg|png|webp)\$ (\S+)\.(avif|webp) \[NC,T=image/\3,L\]$~D', $line, $m)) return false;
        [, $ext, $path, $format] = $m;
        if ($path !== $target . '/$1.' . $ext ||
            $conditions !== ['%{HTTP_ACCEPT} image/' . $format, '%{DOCUMENT_ROOT}' . $path . '.' . $format . ' -f']) return false;
        $conditions = [];
        if (isset($rewrites[$format][$ext]) || ($format === 'avif' && isset($rewrites['webp'][$ext]))) return false;
        $rewrites[$format][$ext] = true;
    }
    if ($module !== '' || $conditions || $matches) return false;
    if ($slot === 3) return in_array('webp', $types, true);
    if (!isset($rewrites[$cx ? 'avif' : 'webp']['jpg'], $rewrites[$cx ? 'avif' : 'webp']['jpeg'],
        $rewrites[$cx ? 'avif' : 'webp']['png'])) return false;
    if ($slot === 2) return !$headers;
    $expected = ['Header always set Cache-Control "private"', 'Header append Vary "Accept"'];
    if (!$cx) $expected[] = 'Header always set X-LiteSpeed-Cache-Control "no-cache"';
    sort($expected);
    sort($headers);
    return $headers === $expected;
}
