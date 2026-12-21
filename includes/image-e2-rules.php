<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/image-e2-access.php';
require_once __DIR__ . '/image-e2-delivery.php';

// A condition can narrow a denial but is never evidence that a denial is harmless.
// The ordinary front controller only handles missing files. A dynamic fallback is unsafe.
function iu_e2_rewrite_safe($line, $conditions, $targets) {
    if (!preg_match('~^RewriteRule ("[^"]+"|\S+) (\S+)(?: (\[[^]]+\]))?$~iD', $line, $m)) return false;
    $pattern = trim($m[1], '"');
    $flags = $m[3] ?? '';
    if ($m[2] === '-' && preg_match('~^\[E=(?:cache-control:no-(?:cache|autoflush)|noabort:1|HTTP_AUTHORIZATION:%\{HTTP:Authorization\})\]$~iD', $flags)) return true;
    // A vary-key annotation does not rewrite, grant access or set an eligibility TTL.
    if ($m[2] === '-' && preg_match('~^\[E=Cache-Control:vary=%\{ENV:[A-Za-z0-9_]+\}\+[a-zA-Z0-9_-]+\]$~iD', $flags)) return true;
    // Canonical HTTPS redirect with unchanged URI, only for a different literal host or HTTP.
    if ($pattern === '^' && $m[2] === untrailingslashit(home_url()) . '%{REQUEST_URI}' &&
        strtoupper($flags) === '[R=301,L]' && end($conditions) === '%{HTTPS} !=on') {
        if (count($conditions) === 1) return true;
        if (count($conditions) === 2 &&
            preg_match('~^%\{HTTP_HOST\} \^([a-zA-Z0-9-]+(?:\\\\\.[a-zA-Z0-9-]+)+)\$ \[NC,OR\]$~D', $conditions[0], $host)) {
            return strcasecmp(str_replace('\.', '.', $host[1]), parse_url(home_url(), PHP_URL_HOST)) !== 0;
        }
    }
    if ($pattern === '.' && $m[2] === '/index.php' && strtoupper($flags) === '[L]' &&
        $conditions === ['%{REQUEST_FILENAME} !-f','%{REQUEST_FILENAME} !-d']) return true;
    return iu_e2_disjoint('rewrite', $pattern, $targets);
}

function iu_e2_directive_safe($line) {
    // Only inert metadata, known static directives, or headers unrelated to caching/access.
    if (preg_match('~^Header (?:always |onsuccess )?(?:set|unset|append|merge|add|edit) "?(?:X-Content-Type-Options|X-Frame-Options|Strict-Transport-Security|Referrer-Policy|Permissions-Policy|Content-Security-Policy|X-Robots-Tag)"?(?: |$)~iD', $line)) return true;
    if (preg_match('~^AddHandler \S+ (?:\.(?:php[0-9]?|phtml|phar)(?: |$))+$~iD', $line)) return true;
    if (preg_match('~^AddType image/(avif|webp|png|jpeg) \.\1$~iD', $line)) return true;
    if (preg_match('~^AddType image/jpeg \.jpg$~iD', $line)) return true;
    return (bool) preg_match('~^(?:RewriteEngine On$|RewriteBase /$|Require all granted$|Options -Indexes$|(?:CacheLookup|CacheKeyModify|ExpiresActive|ExpiresByType|ExpiresDefault|php_flag|php_value|DirectoryIndex|IndexIgnore|ServerSignature) )~iD', $line);
}

// One streaming pass per relevant ancestor. Limits also bound files consisting of short lines.
function iu_e2_inspect_rules($text, $targets, $slot, $cx, $report, $budget) {
    $stack = [];
    $skip = false;
    $conditions = [];
    $native = false;
    $seen = false;
    $block = [];
    $label = $cx ? 'CompressX' : 'Converter for Media';
    $lineNo = 0;
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    for ($i = 0, $n = strlen($text); $i < $n; $i += $size + 1) {
        $size = strcspn($text, "\n", $i);
        $lineNo++;
        $budget();
        if ($size > 8192) { $report($lineNo, 'Υπερβολικά μεγάλη οδηγία.'); return; }
        $line = trim(substr($text, $i, $size), " \t");
        if ($line === '') continue;
        if ($line[0] === '#') {
            if ($slot && preg_match('/^#\s*(BEGIN|END)\s+(.+)$/iD', $line, $m) && $m[2] === $label) {
                if (strtoupper($m[1]) === 'BEGIN') {
                    if ($seen || $native || $stack || $conditions) $report($lineNo, 'Μη ασφαλής θέση native κανόνων.');
                    $native = true;
                    $block = [];
                } else {
                    if (!$native || !iu_e2_native_valid($block, $slot, $cx)) {
                        $report($lineNo, 'Ελέγξτε το native rewrite, MIME, private, Vary και LiteSpeed no-cache όπου απαιτείται.');
                    }
                    $native = false;
                    $seen = true;
                }
            }
            continue;
        }
        if (substr($line, -1) === '\\' || preg_match('/[\x00-\x08\x0B-\x1F]/', $line)) {
            $report($lineNo, 'Ασαφής συνέχεια ή μη έγκυρη οδηγία.');
            return;
        }
        // Normalize spacing between tokens only, preserving quoted arguments.
        $line = preg_replace('/"[^"]*"(*SKIP)(*F)|[ \t]+/', ' ', $line);
        if (!is_string($line)) { $report($lineNo, 'Αδυναμία ανάλυσης.'); return; }
        if ($native) {
            if (count($block) >= 512) { $report($lineNo, 'Υπερβολικά μεγάλο native block.'); return; }
            $block[] = $line;
            continue;
        }
        if (preg_match('~^</([a-z]+) *>$~iD', $line, $m)) {
            $last = array_pop($stack);
            if (!$last || $last[0] !== strtolower($m[1]) || $conditions) {
                $report($lineNo, 'Ασυνεπής δομή περιορισμών.'); return;
            }
            $skip = $last[1];
            continue;
        }
        if ($line[0] === '<') {
            if (count($stack) >= 24 || $conditions || !preg_match('~^<(FilesMatch|Files|IfModule|RequireAll|RequireAny|RequireNone)(?: ("[^"]+"|[^"<> ]+))? *>$~iD', $line, $m)) {
                $report($lineNo, 'Άγνωστη εμβέλεια περιορισμού.'); return;
            }
            $kind = strtolower($m[1]);
            $stack[] = [$kind, $skip];
            if ($kind === 'files' || $kind === 'filesmatch') {
                $skip = $skip || iu_e2_disjoint($kind, trim($m[2] ?? '', '"'), $targets);
            } elseif (!$skip && $kind !== 'ifmodule') {
                $report($lineNo, 'Σύνθετη πολιτική πρόσβασης σε επιλεγμένη περιοχή.');
            }
            continue;
        }
        if ($skip && !preg_match('/^Rewrite/i', $line)) continue;
        if (stripos($line, 'RewriteCond ') === 0) {
            if (count($conditions) >= 64) { $report($lineNo, 'Υπερβολικά σύνθετες συνθήκες.'); return; }
            $conditions[] = substr($line, 12);
            continue;
        }
        if (stripos($line, 'RewriteRule ') === 0) {
            if (!iu_e2_rewrite_safe($line, $conditions, $targets)) {
                $report($lineNo, 'Ο κανόνας rewrite μπορεί να περιορίζει ή να αλλάζει την παράδοση εικόνων.');
            }
            $conditions = [];
            continue;
        }
        if (iu_e2_directive_safe($line)) continue;
        if (preg_match('~^(?:Require|Deny|Allow|Order|Satisfy|Auth\w*)\b~i', $line)) {
            $report($lineNo, 'Περιορισμός πρόσβασης με πιθανή εφαρμογή σε εικόνες.');
        } elseif (preg_match('~^Header\b~i', $line)) {
            $report($lineNo, 'Μη επαληθευμένη μεταβολή headers ή πολιτικής cache.');
        } else $report($lineNo, 'Άγνωστη οδηγία με πιθανή επίδραση στην επιλεγμένη περιοχή.');
    }
    if ($stack || $conditions || $native) $report($lineNo, 'Ελλιπής δομή κανόνων.');
    if ($slot && !$seen) $report(0, 'Λείπουν οι native κανόνες του optimizer.');
}
