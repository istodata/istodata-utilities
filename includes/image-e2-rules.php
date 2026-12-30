<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/image-e2-access.php';
require_once __DIR__ . '/image-e2-delivery.php';

// Every accepted condition must be false on the canonical HTTPS origin.
// Compare literal tokens only. Never run a pattern from .htaccess.
function iu_e2_canonical_conditions($conditions, $host) {
    if (!$conditions || count($conditions) > 2) return false;
    $https = $seenHost = false;
    foreach ($conditions as $i => $line) {
        // OR is valid only when another verified condition follows.
        $canOr = $i === 0 && count($conditions) === 2;
        if (in_array($line, ['%{HTTPS} !=on', '%{HTTPS} off', '%{HTTPS} ^off$'], true) ||
            ($canOr && $line === '%{HTTPS} !=on [OR]')) {
            if ($https) return false;
            $https = true;
            continue;
        }
        if ($seenHost || !preg_match('~^%\{HTTP_HOST\} (!?)\^([a-zA-Z0-9-]+(?:\\\\\.[a-zA-Z0-9-]+)+)\$(?: \[(NC|NC,OR|OR,NC)\])?$~D', $line, $m)) return false;
        $flags = $m[3] ?? '';
        if (!$canOr && strpos($flags, 'OR') !== false) return false;
        $literal = strtolower(str_replace('\.', '.', $m[2]));
        if ($m[1] === '!') {
            if (!$flags || $literal !== $host) return false;
        } elseif ($literal === $host || !filter_var($literal, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) return false;
        $seenHost = true;
    }
    return true;
}

// AddHandler applies to intermediate extensions too. -ExecCGI can deny such
// requests, so it is never sufficient on its own to prove disjointness.
function iu_e2_cgi_disjoint($line, $targets) {
    $parts = explode(' ', strtolower($line));
    if (count($parts) < 3 || count($parts) > 34 || $parts[0] !== 'addhandler' || $parts[1] !== 'cgi-script') return false;
    $tokens = iu_e2_script_tokens();
    $known = array_merge($tokens, ['jsp','asp','htm','shtml']);
    foreach (array_slice($parts, 2) as $extension) {
        $token = substr($extension, 1);
        if ($extension[0] !== '.' || !in_array($token, $known, true)) return false;
        if ($targets['levels'] && !in_array($token, $tokens, true)) return false;
        foreach ($targets['files'] as $file) {
            if (in_array($token, array_slice(explode('.', basename($file)), 1), true)) return false;
        }
    }
    return !empty($targets['files']) || !empty($targets['levels']);
}

// A condition can narrow a denial but is never evidence that a denial is harmless.
// The ordinary front controller only handles missing files. A dynamic fallback is unsafe.
function iu_e2_rewrite_safe($line, $conditions, $targets) {
    if (!preg_match('~^RewriteRule ("[^"]+"|\S+) (\S+)(?: (\[[^]]+\]))?$~iD', $line, $m)) return false;
    $pattern = trim($m[1], '"');
    $flags = $m[3] ?? '';
    if ($m[2] === '-' && preg_match('~^\[E=(?:cache-control:no-(?:cache|autoflush)|noabort:1|HTTP_AUTHORIZATION:%\{HTTP:Authorization\})\]$~iD', $flags)) return true;
    // A vary-key annotation does not rewrite, grant access or set an eligibility TTL.
    if ($m[2] === '-' && preg_match('~^\[E=Cache-Control:vary=%\{ENV:[A-Za-z0-9_]+\}\+[a-zA-Z0-9_-]+\]$~iD', $flags)) return true;
    // No directory-local redirect exceptions. The root check includes sidecar paths.
    if (!empty($targets['root']) && $pattern === '^' &&
        $m[2] === 'https://' . $targets['host'] . '%{REQUEST_URI}' &&
        in_array(strtoupper($flags), ['[R=301,L]', '[R=301,L,NE]', '[L,R=301]'], true) &&
        iu_e2_canonical_conditions($conditions, $targets['host'])) return true;
    if (!empty($targets['root']) && !$conditions && $m[2] === '-' && strtoupper($flags) === '[L]' &&
        in_array($pattern, ['^\.well-known/acme-challenge/', '^\.well-known/pki-validation/',
            '^\.well-known/(acme-challenge|pki-validation)/', '^\.well-known/(?:acme-challenge|pki-validation)/'], true)) return true;
    // A skip or chain can change which following rules apply.
    if (preg_match('~(?:\[|,)(?:S=|skip=|C[,\]]|chain[,\]]|N[,\]]|next[,\]])~i', $flags)) return false;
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
    $pendingHandler = 0;
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    for ($i = 0, $n = strlen($text); $i < $n; $i += $size + 1) {
        $size = strcspn($text, "\n", $i);
        $lineNo++;
        $budget();
        if ($size > 8192) { $report($lineNo, 'Υπερβολικά μεγάλη οδηγία.'); return; }
        $line = trim(substr($text, $i, $size), " \t");
        if ($line === '') continue;
        if ($line[0] === '#') {
            if (substr($line, -1) === '\\') {
                $report($lineNo, 'Ασαφής συνέχεια σχολίου. Ελέγξτε την επόμενη οδηγία.');
                return;
            }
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
        $paired = $pendingHandler && !$native && strcasecmp($line, 'Options -ExecCGI') === 0;
        if ($pendingHandler && !$paired) {
            $report($pendingHandler, 'AddHandler χωρίς άμεσο Options -ExecCGI στην ίδια εμβέλεια. Ελέγξτε τη σειρά χωρίς άρση προστασίας.');
        }
        $pendingHandler = 0;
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
                $report($lineNo, 'RewriteRule · Πιθανή αλλαγή πρόσβασης ή παράδοσης. Ελέγξτε συνθήκες, host, διαδρομή και σειρά χωρίς άρση προστασίας.');
            }
            $conditions = [];
            continue;
        }
        if ($conditions) {
            $report($lineNo, 'Παρεμβάλλεται οδηγία μεταξύ RewriteCond και RewriteRule. Ελέγξτε τη σειρά.');
        }
        if ($paired) continue;
        if ($slot === 2 && stripos($line, 'AddHandler cgi-script ') === 0) {
            if (!iu_e2_cgi_disjoint($line, $targets)) {
                $report($lineNo, 'AddHandler CGI · Πιθανή αντιστοίχιση επέκτασης σε εικόνα ή μελλοντικό αρχείο. Διατηρήστε την προστασία και δοκιμάστε Selected με ελεγμένα URL χωρίς πρόσθετους φακέλους.');
            }
            $pendingHandler = $lineNo;
            continue;
        }
        if (iu_e2_directive_safe($line)) continue;
        if (preg_match('~^(?:Require|Deny|Allow|Order|Satisfy|Auth\w*)\b~i', $line)) {
            $report($lineNo, 'Περιορισμός πρόσβασης σε πιθανό στόχο. Διατηρήστε την προστασία και περιορίστε την επιλογή σε δημόσιες διαδρομές.');
        } elseif (preg_match('~^Header\b~i', $line)) {
            $report($lineNo, 'Μη επαληθευμένη μεταβολή headers ή πολιτικής cache. Ελέγξτε private, Vary και διαφοροποίηση ανά χρήστη.');
        } else $report($lineNo, 'Άγνωστη οδηγία με πιθανή επίδραση στην επιλεγμένη περιοχή. Ζητήστε έλεγχο της εμβέλειας πριν προχωρήσετε.');
    }
    if ($pendingHandler) $report($pendingHandler, 'Ελλιπής προστασία CGI. Ελέγξτε το Options -ExecCGI.');
    if ($stack || $conditions || $native) $report($lineNo, 'Ελλιπής δομή κανόνων.');
    if ($slot && !$seen) $report(0, 'Λείπουν οι native κανόνες του optimizer.');
}
