<?php
defined('ABSPATH') || exit;

// The setting stores the confirmed owner. Never transfer consent to a new optimizer.
const IU_IMAGE_CX = 'compressx/compressx.php';
const IU_IMAGE_CF = 'webp-converter-for-media/webp-converter-for-media.php';
const IU_IMAGE_FILTER = 'webpc_htaccess_cache_control_private';
const IU_IMAGE_BLOCK = <<<'RULES'
# BEGIN ISTODATA-KIT-AVIF-VARY
<IfModule mod_headers.c>
    <FilesMatch "(?i)\.(?:jpe?g|png|avif)$">
        Header merge Vary Accept
    </FilesMatch>
</IfModule>
# END ISTODATA-KIT-AVIF-VARY
RULES;

function iu_image_owner() {
    return get_option('istodata_utilities_settings', array())['hosting']['image_format_cache'] ?? '';
}

function iu_image_optimizer() {
    $active = array_intersect((array) get_option('active_plugins', array()), array(IU_IMAGE_CX, IU_IMAGE_CF));
    return count($active) > 1 ? 'multiple' : (reset($active) ?: '');
}

function iu_image_foreign_filter() {
    global $wp_filter;
    foreach ($wp_filter[IU_IMAGE_FILTER]->callbacks ?? array() as $callbacks) {
        foreach ($callbacks as $hook) {
            if ($hook['function'] !== 'iu_image_public') return true;
        }
    }
    return false;
}

function iu_image_loader_available() {
    global $wp_filter;
    foreach ($wp_filter['webpc_refresh_loader']->callbacks[20] ?? array() as $hook) {
        $callback = $hook['function'];
        if (is_array($callback) && $callback[0] instanceof \WebpConverter\Loader\LoaderIntegrator &&
            $callback[1] === 'refresh_active_loader') return true;
    }
    return false;
}

function iu_image_settings_error($plugin, $require_writer = true) {
    if (!$plugin) return 'Απαιτείται ενεργό CompressX ή Converter for Media.';
    if ($plugin === 'multiple') return 'Είναι ενεργά και τα δύο plugins. Διατηρήστε ενεργό μόνο το CompressX ή το Converter for Media.';
    if (!in_array($plugin, array(IU_IMAGE_CF, IU_IMAGE_CX), true)) return 'Άγνωστος optimizer.';
    $cx = $plugin === IU_IMAGE_CX;
    $version = $cx ? '0.9.40' : '6.7.5';
    $file = WP_PLUGIN_DIR . '/' . $plugin;
    $installed = is_readable($file) ? get_file_data($file, array('v'=>'Version'))['v'] : '';
    // Legacy writes and rollback retain their original contract. E2 also verifies
    // the active loader, settings and actual blocks on both check and generation.
    $verified = !$require_writer && !$cx ? ['6.7.5', '6.7.6'] : [$version];
    if (!in_array($installed, $verified, true)) {
        if (!$require_writer) {
            return 'UNVERIFIED · Μη επαληθευμένη έκδοση. Ελεγμένες για τοπικό έλεγχο Ε2: ' .
                ($cx ? 'CompressX ' : 'Converter for Media ') . implode(', ', $verified) .
                '. Διατηρήστε private/BYPASS μέχρι να ελεγχθεί η έκδοση. Δεν απαιτείται υποβάθμιση.';
        }
        return 'Απαιτείται ' . ($cx ? 'CompressX ' : 'Converter for Media ') . $version . '.';
    }
    if ($cx) {
        $options = get_option('compressx_general_settings', array());
        if (($options['image_load'] ?? 'htaccess') !== 'htaccess' ||
            (string) get_option('compressx_output_format_avif', '') !== '1' ||
            (string) get_option('compressx_output_format_webp', '') !== '0') {
            return 'CompressX · Επιλέξτε Use rewrite rule, AVIF ON και WebP OFF.';
        }
    } else {
        $options = get_option('webpc_settings', array());
        $extensions = (array) ($options['extensions'] ?? array('jpg','jpeg','png','webp'));
        if (in_array('jpg', $extensions, true) && !in_array('jpeg', $extensions, true)) $extensions[] = 'jpeg';
        sort($extensions);
        if ($extensions !== array('jpeg','jpg','png','webp') ||
            ($options['loader_type'] ?? 'htaccess') !== 'htaccess' ||
            !empty($options['cloudflare_zone_id']) || !empty($options['cloudflare_api_token_zone_settings']) ||
            get_option('webpc_cloudflare_cache_settings') === 'yes' || get_option('bunnycdn_cdn_status') ||
            ($require_writer && !iu_image_loader_available()) || has_filter('webpc_htaccess_rules') ||
            has_filter('webpc_htaccess_mod_headers') || has_filter('webpc_htaccess_mod_rewrite')) {
            return 'Converter · Απαιτείται native .htaccess χωρίς άλλες παρεμβάσεις ή σύνδεση CDN.';
        }
        foreach (array('root','path','parent','output','flag_redirect') as $key) {
            if (!empty($options['htaccess_rewrite_' . $key])) return 'Μη τυπικό rewrite του Converter.';
        }
    }
    return '';
}

// Parse only flat, bounded alternatives. No server pattern becomes executable PCRE.
// null = unknown, [] = disjoint, otherwise the exact intermediate tokens to inspect.
function iu_image_file_scope($kind, $pattern, &$category) {
    $category = 'άγνωστη εμβέλεια κανόνα';
    if (strlen($pattern) > 1024) return null;
    $literal = false;
    $intermediate = null;
    if ($kind === 'files') {
        if (!preg_match('/^(?:[a-z0-9_.-]+|\*)\.([a-z0-9]+)$/iD', $pattern, $m)) return null;
        $parts = array($m[1]);
    } else {
        if (substr($pattern, 0, 4) === '(?i)') $pattern = substr($pattern, 4);
        $literal = substr($pattern, 0, 1) === '^';
        if (!$literal && substr($pattern, 0, 2) !== '\.') return null;
        $pattern = substr($pattern, $literal ? 1 : 2);
        foreach (array('(?:$|\.)','(?:\.|$)','($|\.)','(\.|$)','$') as $end) {
            if (substr($pattern, -strlen($end)) !== $end) continue;
            $intermediate = $end !== '$';
            $pattern = substr($pattern, 0, -strlen($end));
            break;
        }
        if ($intermediate === null || ($literal && $intermediate)) return null;
        if (substr($pattern, 0, 1) === '(' && substr($pattern, -1) === ')') {
            $parts = explode('|', substr($pattern, substr($pattern, 0, 3) === '(?:' ? 3 : 1, -1));
        } else {
            $parts = array($pattern);
        }
    }
    if (count($parts) > 32) return null;
    $tokens = array();
    foreach ($parts as $part) {
        if ($literal) {
            if (strpos(str_replace('\.', '', $part), '.') !== false) return null;
            $name = str_replace('\.', '.', $part);
            if (!preg_match('/^[a-z0-9_.-]{1,255}$/iD', $name)) return null;
            if (iu_image_media_name($name)) {
                $category = 'κανόνας πρόσβασης σε εικόνες';
                return null;
            }
            continue;
        }
        $part = strtolower($part);
        if (iu_image_media_name('.' . $part) || $part === 'jpe?g') {
            $category = 'κανόνας πρόσβασης σε εικόνες';
            return null;
        }
        if (!$intermediate && in_array($part, array('ini','log','txt','sql','conf'), true)) continue;
        if ($part === 'php[0-9]?') {
            $tokens['php'] = true;
            for ($i = 0; $i <= 9; $i++) $tokens['php' . $i] = true;
        } elseif (preg_match('/^(?:php[0-9]?|phtml|phar|cgi|pl|py|sh)$/D', $part)) {
            $tokens[$part] = true;
        } else {
            return null;
        }
    }
    return $intermediate ? $tokens : array();
}

function iu_image_media_name($name) {
    return preg_match('/\.(?:jpe?g|png|webp|avif)$/i', $name);
}

function iu_image_block_access($source, $category) {
    throw new RuntimeException('Εντοπίστηκε περιορισμός πρόσβασης ή αποθήκευσης στο ' . $source . ' (' . $category . ').');
}

function iu_image_access_rules($text, $source, $managed, &$rules) {
    if (preg_match('/\b(?:no-store|noindex)\b|[\x00-\x08\x0B\x0C\x0E-\x1F]/i', $text) !== 0) iu_image_block_access($source, 'no-store, noindex ή μη έγκυρο αρχείο');
    $scope = null;
    $body = '';
    $category = 'άγνωστη εμβέλεια κανόνα';
    // Do not split a megabyte of empty lines into a large PHP array.
    $length = strlen($text);
    for ($offset = 0; $offset < $length; $offset += $size + 1) {
        $size = strcspn($text, "\r\n", $offset);
        $line = substr($text, $offset, $size);
        $line = trim($line, " \t");
        if ($line === '' || $line[0] === '#') continue;
        // A continuation can change which directive or container is being parsed.
        if (substr($line, -1) === '\\' || $line[0] === '"' || $line[0] === "'" ||
            substr($line, 0, 3) === "\xEF\xBB\xBF") iu_image_block_access($source, $category);
        if (preg_match('~^<(Files(?:Match)?)\s+("[^"]+"|[^\s"<>]+)\s*>$~iD', $line, $m)) {
            if ($scope !== null) iu_image_block_access($source, $category);
            $kind = strtolower($m[1]);
            $scope = iu_image_file_scope($kind, trim($m[2], '"'), $reason) ?? false;
            $body = '';
            continue;
        }
        if (preg_match('~^</(Files(?:Match)?)\s*>$~iD', $line, $m)) {
            if ($scope === null || $kind !== strtolower($m[1])) iu_image_block_access($source, $category);
            $scope = null;
            $body = '';
            continue;
        }
        if (preg_match('~^<\s*/?\s*Files|^</?Require|^(?:AuthType|AuthUserFile|AuthGroupFile|AuthMerging|Order|Satisfy|Allow\s+from)\b~i', $line)) iu_image_block_access($source, $category);
        if (!preg_match('/^(?:Require|Deny)\b/i', $line) || preg_match('/^Require\s+all\s+granted$/iD', $line)) {
            if ($scope !== null) {
                if ($body === 'deny') iu_image_block_access($source, $category);
                $body = 'other';
            }
            continue;
        }
        if (($scope !== null && $body !== '') || $scope === false ||
            !preg_match('/^(?:Require\s+all\s+denied|Deny\s+from\s+all)$/iD', $line)) {
            iu_image_block_access($source, $scope === false ? $reason : $category);
        }
        if ($scope === null) {
            if ($managed) iu_image_block_access($source, 'γενικός αποκλεισμός πρόσβασης');
            $rules['*'] = $source;
        } else {
            $body = 'deny';
            foreach ($scope as $token => $_) $rules[$token] = $source;
        }
    }
    if ($scope !== null) iu_image_block_access($source, $category);
}

// Pass inherited restrictions by value. A child grant cannot cancel a parent denial.
function iu_image_walk($dir, $relative, $managed, $rules, &$remaining, $until, $depth) {
    $incomplete = 'ελλιπής απογραφή ή συμβολικός σύνδεσμος';
    $source = $relative . '.htaccess';
    $path = $dir . '/.htaccess';
    $known = isset($managed[$path]);
    $present = $known || file_exists($path);
    if ($present) {
        if ($known) {
            $text = $managed[$path];
        } elseif (is_link($path) || !is_file($path) || (@stat($path)['nlink'] ?? 0) !== 1 ||
            ($text = @file_get_contents($path, false, null, 0, 1048577)) === false ||
            strlen($text) > 1048576 || strlen($text) !== @filesize($path)) {
            iu_image_block_access($source, $incomplete);
        }
        iu_image_access_rules($text, $source, $known, $rules);
        unset($text);
    }
    $handle = @opendir($dir);
    if (!$handle) iu_image_block_access($source, $incomplete);
    $seen = false;
    try {
        while (($name = readdir($handle)) !== false) {
            if ($name === '.htaccess') $seen = true;
            if ($name === '.' || $name === '..') continue;
            $file = $dir . '/' . $name;
            if (--$remaining < 0 || microtime(true) > $until || $depth >= 64 ||
                is_link($file) || !is_readable($file)) iu_image_block_access($relative ?: '/', $incomplete);
            if (is_dir($file)) {
                $label = preg_match('/^[a-z0-9_-]{1,48}$/iD', $name) ? $name : '[' . substr(hash('sha256', $name), 0, 8) . ']';
                iu_image_walk($file, $relative . $label . '/', $managed, $rules, $remaining, $until, $depth + 1);
                continue;
            }
            if (!is_file($file)) iu_image_block_access($source, $incomplete);
            if (!iu_image_media_name($name)) continue;
            if (isset($rules['*'])) iu_image_block_access($rules['*'], 'προστατευμένες εικόνες σε υποκατάλογο');
            $parts = explode('.', strtolower($name));
            for ($i = 1; $i < count($parts) - 1; $i++) {
                if (isset($rules[$parts[$i]])) iu_image_block_access($rules[$parts[$i]], 'διπλή επέκταση script');
            }
        }
    } finally {
        closedir($handle);
    }
    if ($seen !== $present) iu_image_block_access($source, $incomplete);
    if (microtime(true) > $until) iu_image_block_access($source, $incomplete);
}

function iu_image_inventory($root, $managed) {
    clearstatcache(true);
    $remaining = 100000;
    iu_image_walk($root, '', $managed, array(), $remaining, microtime(true) + 2, 0);
}

// Read only on transitions, Hosting inspection and native rule generation.
function iu_image_files($plugin, $rollback = false) {
    $cx = $plugin === IU_IMAGE_CX;
    $root = untrailingslashit(wp_normalize_path(ABSPATH));
    $content = $root . '/wp-content';
    $uploads = $content . '/uploads';
    $output = $content . '/uploads-webpc';
    $host = wp_parse_url(home_url(), PHP_URL_HOST);
    $server = $_SERVER['SERVER_SOFTWARE'] ?? '';
    if (is_multisite() || !$host || wp_normalize_path(WP_CONTENT_DIR) !== $content ||
        wp_normalize_path(wp_get_upload_dir()['basedir'] ?? '') !== $uploads ||
        wp_normalize_path(realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '') !== $root ||
        home_url() !== site_url() || trim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/') !== '' ||
        (defined('DISALLOW_FILE_MODS') && DISALLOW_FILE_MODS)) {
        throw new RuntimeException('Απαιτείται τυπική εγκατάσταση ενός site στη ρίζα με δικαίωμα εγγραφής.');
    }
    if (!$rollback && (!empty(get_option('istodata_utilities_settings', array())['hosting']['site_suspended']) ||
        wp_get_environment_type() !== 'production' || !get_option('blog_public') ||
        preg_match('/(^|[.-])(dev|test|staging|stage|local|localhost)([.-]|$)/i', $host) ||
        !preg_match($cx ? '/LiteSpeed/i' : '/LiteSpeed|Apache/i', $server))) {
        throw new RuntimeException('Απαιτείται δημόσιο site παραγωγής. CompressX μόνο σε LiteSpeed.');
    }
    $dirs = array($root, $content, $uploads);
    if (!$cx) {
        if (wp_normalize_path(apply_filters('webpc_dir_path', '', 'uploads')) !== $uploads ||
            wp_normalize_path(apply_filters('webpc_dir_path', '', 'webp')) !== $output) {
            throw new RuntimeException('Μη υποστηριζόμενες διαδρομές Converter.');
        }
        $dirs[] = $output;
    }
    $files = $managed = array();
    foreach ($dirs as $dir) {
        $path = $dir . '/.htaccess';
        clearstatcache(true, $path);
        if (wp_normalize_path(realpath($path) ?: '') !== $path || !is_file($path) || is_link($path) ||
            !is_readable($path) || !is_writable($path) || !is_writable($dir) ||
            (@stat($path)['nlink'] ?? 0) !== 1 || filesize($path) > 1048576 ||
            ($text = @file_get_contents($path, false, null, 0, 1048577)) === false || strlen($text) !== @filesize($path)) {
            throw new RuntimeException('Ελέγξτε διαδρομή και δικαιώματα στο ' . substr($path, strlen($root) + 1) . '.');
        }
        $files[] = $text;
        $managed[$path] = $text;
    }
    if (!$rollback) iu_image_inventory($root, $managed);
    return $files;
}

function iu_image_block() {
    return str_replace("\r\n", "\n", IU_IMAGE_BLOCK) . "\n";
}

// Validate the real parent headers and both rewrite locations, not just saved options.
function iu_image_verify($plugin, $files, $private, $block) {
    $cx = $plugin === IU_IMAGE_CX;
    $name = $cx ? 'CompressX' : 'Converter for Media';
    $format = $cx ? 'avif' : 'webp';
    $bad = 'Ασύμβατοι κανόνες ή headers. Κρατήστε BYPASS και ελέγξτε τα .htaccess.';
    $root = $files[0];
    $snippet = iu_image_block();
    if ($block) {
        $pos = strpos($root, $snippet);
        if ($pos === false || ($pos && substr($root, $pos-1, 1) !== "\n") ||
            preg_match('/^\s*(?:# BEGIN|<)/mi', substr($root, 0, $pos))) {
            throw new RuntimeException('Ελέγξτε τη θέση και την ακεραιότητα του Vary του Kit.');
        }
        $root = substr_replace($root, '', $pos, strlen($snippet));
    }
    if (preg_match_all('/^# BEGIN /m', $root) !== preg_match_all('/^# END /m', $root) ||
        preg_match_all('/^\s*<IfModule\s/im', $root) !== preg_match_all('/^\s*<\/IfModule>/im', $root)) {
        throw new RuntimeException($bad);
    }
    $other = array($root);
    foreach (array_slice($files, 1, null, true) as $index => $text) {
        if (substr_count($text, '# BEGIN ' . $name) !== 1 || substr_count($text, '# END ' . $name) !== 1 ||
            !preg_match('~^# BEGIN ' . $name . '\r?\n(.*?)^# END ' . $name . '\r?$~ms', $text, $match)) {
            throw new RuntimeException($bad);
        }
        $other[] = str_replace($match[0], '', $text);
        $rules = preg_replace('/^[ \t]*#.*$/m', '', $match[1]);
        if ($index !== 1 && preg_match('/^\s*Header\s/im', $rules)) throw new RuntimeException($bad);
        $gap = substr_count($rules, '<IfModule ') - substr_count($rules, '</IfModule>');
        if (strpos($rules, $index === 3 ? '<IfModule mod_mime.c>' : '<IfModule mod_rewrite.c>') === false ||
            $gap !== (int) ($cx && !$private && $index === 1)) throw new RuntimeException($bad);
        if ($index === 3) {
            if (strpos($rules, 'AddType image/webp .webp') === false) throw new RuntimeException($bad);
            continue;
        }
        $target = '/wp-content/' . ($cx ? 'compressx-nextgen' : 'uploads-webpc') . ($index === 2 ? '/uploads' : '');
        if (strpos($rules, 'RewriteCond %{HTTP_ACCEPT} image/' . $format) === false ||
            strpos($rules, 'RewriteEngine On') === false) throw new RuntimeException($bad);
        foreach (array('jpg','jpeg','png') as $ext) {
            if (strpos($rules, 'RewriteRule (.+)\.' . $ext . '$ ' . $target . '/$1.' . $ext . '.' . $format . ' [NC,T=image/' . $format . ',L]') === false) {
                throw new RuntimeException($bad);
            }
        }
        if ($index === 1) {
            $vary = !$cx || $private;
            if ($vary) {
                if (!preg_match('~<FilesMatch "[(][?]i[)]\\\\[.][(]([a-z|]+)[)]~', $rules, $parts)) throw new RuntimeException($bad);
                $extensions = explode('|', $parts[1]);
                sort($extensions);
                if ($extensions !== array('jpeg','jpg','png','webp')) throw new RuntimeException($bad);
            }
            if (($vary && strpos($rules, '<IfModule mod_headers.c>') === false) ||
                substr_count($rules, 'Header append Vary "Accept"') !== (int) $vary ||
                substr_count($rules, 'Header always set Cache-Control "private"') !== (int) $private ||
                substr_count($rules, 'Header always set X-LiteSpeed-Cache-Control "no-cache"') !== (int) (!$cx && $private) ||
                preg_match_all('/^\s*Header\s/im', $rules) !== (int) $vary + ($private ? ($cx ? 1 : 2) : 0) ||
                ($vary && strpos($rules, '<FilesMatch "(?i)\.(' . $parts[1] . ')(\.(webp|avif))?$">') === false)) {
                throw new RuntimeException($bad);
            }
        }
    }
    $outside = implode("\n", $other);
    // WordPress leaves a comment-only shell when CompressX removes its rules.
    // Ignore only a single inert pair per native file during conflict detection.
    if (!$cx) {
        $inspect = $other;
        foreach (array(1, 2) as $index) {
            $inspect[$index] = preg_replace(
                '~^# BEGIN CompressX\r?\n(?:[ \t]*(?:#(?![ \t]*(?:BEGIN|END)\b)[^\r\n]*)?\r?\n)*# END CompressX\r?$~mi',
                '', $inspect[$index], 1
            );
            if ($inspect[$index] === null) throw new RuntimeException($bad);
        }
        $outside = implode("\n", $inspect);
    }
    if (preg_match('~ISTODATA-(?:KIT-)?AVIF-VARY|# (?:BEGIN|END) (?:CompressX|Converter for Media|WebP Converter)|HTTP_ACCEPT[}\s].*image/|^\s*Header\s+.*(?:Cache-Control|(?:set|unset|edit)\s+Vary|Vary.*\bAccept\b)~im', $outside)) {
        throw new RuntimeException($bad);
    }
    return array_map('trim', $other);
}

// Replace only an unchanged, ordinary file. Never leave a readable backup of site rules.
function iu_image_replace_root($before, $after) {
    $path = ABSPATH . '.htaccess';
    $handle = @fopen($path, 'rb');
    $error = 'Αποτυχία εγγραφής .htaccess. Ελέγξτε δικαιώματα και τυχόν παράλληλες αλλαγές.';
    if (!$handle) throw new RuntimeException($error);
    $temp = null;
    try {
        $stat = fstat($handle);
        if (!flock($handle, LOCK_EX | LOCK_NB) || stream_get_contents($handle) !== $before ||
            !in_array($stat['mode'] & 0777, array(0600,0640,0644,0664), true)) throw new RuntimeException($error);
        $candidate = $path . '.iu-' . bin2hex(random_bytes(16));
        $mask = umask(0777 & ~$stat['mode']);
        try {
            $out = @fopen($candidate, 'xb');
        } finally {
            umask($mask);
        }
        if (!$out) throw new RuntimeException($error);
        $temp = $candidate;
        $written = fwrite($out, $after);
        fclose($out);
        clearstatcache(true, $path);
        if ($written !== strlen($after) || file_get_contents($temp) !== $after ||
            fileowner($temp) !== $stat['uid'] || filegroup($temp) !== $stat['gid'] ||
            (fileperms($temp) & 0777) !== ($stat['mode'] & 0777) ||
            is_link($path) || fileinode($path) !== $stat['ino'] || file_get_contents($path) !== $before ||
            !@rename($temp, $path)) throw new RuntimeException($error);
        $temp = null;
    } finally {
        fclose($handle);
        if ($temp) @unlink($temp);
    }
}

function iu_image_compressx($enable) {
    if (!empty(get_option('compressx_general_settings', array())['disable_cache_control'])) {
        throw new RuntimeException('Πρώτα Remove private OFF στο CompressX και έλεγχος native private και Vary.');
    }
    $files = iu_image_files(IU_IMAGE_CX, !$enable);
    $present = strpos($files[0], iu_image_block()) !== false;
    iu_image_verify(IU_IMAGE_CX, $files, true, $present);
    if ($enable && $present) throw new RuntimeException('Υπάρχει ήδη Vary του Kit. Απαιτείται έλεγχος.');
    if ($enable !== $present) {
        $next = $enable ? iu_image_block() . $files[0] : str_replace(iu_image_block(), '', $files[0]);
        iu_image_replace_root($files[0], $next);
        $result = iu_image_files(IU_IMAGE_CX, !$enable);
        iu_image_verify(IU_IMAGE_CX, $result, true, $enable);
        if ($result[0] !== $next) throw new RuntimeException('Ελέγξτε το τελικό .htaccess.');
    }
}

// HtaccessLoader first removes its blocks. Check the baseline before that happens.
function iu_image_before_refresh($active, $debug = false) {
    // The vendor briefly writes private PNG diagnostics before restoring normal rules.
    static $debug_cycle = false;
    $returning = $debug_cycle && !$debug;
    $debug_cycle = false;
    remove_filter(IU_IMAGE_FILTER, 'iu_image_public');
    if (!$active || iu_image_owner() !== IU_IMAGE_CF || get_option('iu_image_recovery')) return;
    try {
        if (iu_image_optimizer() !== IU_IMAGE_CF || iu_image_settings_error(IU_IMAGE_CF) ||
            has_filter(IU_IMAGE_FILTER)) throw new RuntimeException();
        $files = iu_image_files(IU_IMAGE_CF);
        if (!$returning) iu_image_verify(IU_IMAGE_CF, $files, false, false);
        if ($debug) {
            $debug_cycle = true;
            return;
        }
        add_filter(IU_IMAGE_FILTER, 'iu_image_public');
    } catch (Throwable $e) {
        update_option('iu_image_recovery', IU_IMAGE_CF, false);
    }
}

function iu_image_after_refresh($active) {
    if (!$active || !has_filter(IU_IMAGE_FILTER, 'iu_image_public')) return;
    try {
        iu_image_verify(IU_IMAGE_CF, iu_image_files(IU_IMAGE_CF), false, false);
    } catch (Throwable $e) {
        remove_filter(IU_IMAGE_FILTER, 'iu_image_public');
        update_option('iu_image_recovery', IU_IMAGE_CF, false);
    }
}

function iu_image_public($private) {
    return false;
}

function iu_image_converter($enable) {
    remove_filter(IU_IMAGE_FILTER, 'iu_image_public');
    if (has_filter(IU_IMAGE_FILTER)) throw new RuntimeException('Υπάρχει άλλο φίλτρο private του Converter.');
    $files = iu_image_files(IU_IMAGE_CF, !$enable);
    if (!$enable) {
        try {
            iu_image_verify(IU_IMAGE_CF, $files, true, false);
            return;
        } catch (RuntimeException $e) {
            // A valid shared baseline can be restored through the loader.
        }
    }
    $other = iu_image_verify(IU_IMAGE_CF, $files, $enable, false);
    remove_action('webpc_refresh_loader', 'iu_image_before_refresh', 1);
    if ($enable) add_filter(IU_IMAGE_FILTER, 'iu_image_public');
    try {
        do_action('webpc_refresh_loader', true);
        $result = iu_image_files(IU_IMAGE_CF, !$enable);
        if (iu_image_verify(IU_IMAGE_CF, $result, !$enable, false) !== $other) {
            throw new RuntimeException('Άλλαξαν και άλλες οδηγίες. Ελέγξτε το αρχικό αντίγραφο.');
        }
    } finally {
        add_action('webpc_refresh_loader', 'iu_image_before_refresh', 1, 2);
    }
}

function iu_image_apply($plugin, $enable) {
    $error = iu_image_settings_error($plugin);
    if ($error) throw new RuntimeException($error);
    if ($enable && $plugin !== iu_image_optimizer()) throw new RuntimeException('Άλλαξε ο optimizer.');
    if ($plugin === IU_IMAGE_CX) iu_image_compressx($enable);
    else iu_image_converter($enable);
}

function iu_image_status() {
    $owner = iu_image_owner();
    $plugin = iu_image_optimizer();
    $pending = get_option('iu_image_recovery');
    $prefix = $pending ? 'Χρειάζεται αποκατάσταση. BYPASS, επαναφορά private και Vary και αποθήκευση με OFF. ' :
        ($owner ? 'Ελέγξτε τη ρύθμιση. ' : '');
    if ($plugin === 'multiple') return $prefix . iu_image_settings_error($plugin);
    if (($pending && $pending !== $plugin) || ($owner && $owner !== $plugin)) return $prefix . 'Άλλαξε ο optimizer. Ελέγξτε τους προηγούμενους κανόνες.';
    $error = iu_image_settings_error($plugin);
    if ($error) return $prefix . $error;
    $cx = $plugin === IU_IMAGE_CX;
    try {
        $private = $cx ? empty(get_option('compressx_general_settings', array())['disable_cache_control']) : !$owner;
        if (!$owner && !$private) return $prefix . 'Πρώτα Remove private OFF στο CompressX.';
        iu_image_verify($plugin, iu_image_files($plugin), $private, $cx && $owner);
        if ($pending) return $prefix;
        if (!$cx && iu_image_foreign_filter()) return 'Σύγκρουση φίλτρων private. Ελέγξτε τον Converter.';
        $name = $cx ? 'CompressX (AVIF)' : 'Converter for Media (WebP)';
        $status = $owner ? 'Ενεργή στον server για ' . $name . '. Επαληθεύστε ξεχωριστά την cache στο Cloudflare.' :
            'Διαθέσιμη για ' . $name . '.';
        if (!$cx) return $status . ' Ο κανόνας FilesMatch στο wp-content καλύπτει και εικόνες χωρίς WebP. Ο browser μπορεί να διατηρήσει τα WebP για έως ένα έτος.';
        if (!$owner) return $status . ' Το Vary θα καλύπτει όλα τα JPG, JPEG, PNG και AVIF του ιστοτόπου. Ελέγξτε ότι δεν υπάρχουν παλιά αρχεία WebP.';
        return ($private ? 'Το Vary εγκαταστάθηκε για CompressX (AVIF). Διατηρήστε το BYPASS. Ελέγξτε το Vary και μετά επιλέξτε Remove private ON.' :
            $status . ' Πριν απενεργοποιήσετε τη λειτουργία, επαναφέρετε το Remove private σε OFF.') .
            ' Η έκδοση 0.9.40 αφήνει ανοικτό IfModule με Remove private ON. Ελέγξτε τις αποκρίσεις του LiteSpeed.';
    } catch (RuntimeException $e) {
        return $prefix . $e->getMessage();
    }
}

// Keep a durable recovery flag across interrupted saves and unavailable loaders.
function iu_image_save($next, $current) {
    $enable = !empty($next['hosting']['image_format_cache']);
    $plugin = $enable ? iu_image_optimizer() : (iu_image_owner() ?: get_option('iu_image_recovery'));
    if ($enable && (get_option('iu_image_recovery') || !is_string($_POST['iu_image_confirm'] ?? null) ||
        !wp_verify_nonce($_POST['iu_image_confirm'], 'iu_image_' . $plugin))) {
        return new WP_Error('iu_confirm', 'Ελέγξτε την κατάσταση και επιβεβαιώστε την ασφάλεια των εικόνων και τη μετάβαση Cloudflare.');
    }
    if (!$enable && !$plugin) return new WP_Error('iu_image', 'Δεν υπάρχει ενεργή ρύθμιση.');
    if ($enable && !empty($next['hosting']['site_suspended'])) {
        return new WP_Error('iu_suspended', 'Δεν επιτρέπεται η ενεργοποίηση με αναστολή πρόσβασης.');
    }
    if ($enable && !in_array($plugin, array(IU_IMAGE_CF, IU_IMAGE_CX), true)) {
        return new WP_Error('iu_optimizer', iu_image_settings_error($plugin));
    }
    $started = false;
    try {
        if ($enable) {
            $error = iu_image_settings_error($plugin);
            if ($error) throw new RuntimeException($error);
            if ($plugin === IU_IMAGE_CF && iu_image_foreign_filter()) throw new RuntimeException('Υπάρχει άλλο φίλτρο private.');
            iu_image_verify($plugin, iu_image_files($plugin), true, false);
            if ($plugin === IU_IMAGE_CX && !empty(get_option('compressx_general_settings', array())['disable_cache_control'])) {
                throw new RuntimeException('Πρώτα Remove private OFF.');
            }
            if (!add_option('iu_image_recovery', $plugin, '', false)) throw new RuntimeException('Εκκρεμεί αλλαγή.');
        } else {
            update_option('iu_image_recovery', $plugin, false);
            if (get_option('iu_image_recovery') !== $plugin) throw new RuntimeException('Αδυναμία καταγραφής επαναφοράς.');
        }
        $started = true;
        iu_image_apply($plugin, $enable);
        $next['hosting']['image_format_cache'] = $enable ? $plugin : false;
        if ($current !== $next && !update_option('istodata_utilities_settings', $next)) {
            throw new RuntimeException('Η αποθήκευση απέτυχε.');
        }
        delete_option('iu_image_recovery');
        return true;
    } catch (Throwable $e) {
        if ($enable && $started) {
            remove_filter(IU_IMAGE_FILTER, 'iu_image_public');
            try {
                iu_image_apply($plugin, false);
                delete_option('iu_image_recovery');
            } catch (Throwable $ignored) {
                // Fail closed on the next generation. Do not edit vendor markers.
            }
        }
        $message = $e instanceof RuntimeException ? $e->getMessage() : 'Η εφαρμογή απέτυχε.';
        return new WP_Error('iu_image', $message . ' Διατηρήστε BYPASS και ελέγξτε την αποκατάσταση.');
    }
}

function iu_image_stop() {
    if (!iu_image_owner() && !get_option('iu_image_recovery')) return;
    $current = get_option('istodata_utilities_settings');
    $next = $current;
    $next['hosting']['image_format_cache'] = false;
    $result = iu_image_save($next, $current);
    if (is_wp_error($result)) {
        remove_filter(IU_IMAGE_FILTER, 'iu_image_public');
        error_log('ISTODATA Kit: Image cache recovery pending. Bypass CDN and verify private and Vary before removing rules.');
    }
}

function iu_image_plugin_change($plugin) {
    if (in_array($plugin, array(IU_IMAGE_CF, IU_IMAGE_CX), true) && iu_image_owner()) {
        iu_image_stop();
    }
}

// Also cover updates that silently remove an optimizer, without mutating files on reads.
function iu_image_active_plugins_changed($old, $new) {
    $owner = iu_image_owner();
    if ($owner && (!in_array($owner, (array) $new, true) ||
        count(array_intersect((array) $new, array(IU_IMAGE_CX, IU_IMAGE_CF))) !== 1)) {
        remove_filter(IU_IMAGE_FILTER, 'iu_image_public');
        update_option('iu_image_recovery', $owner, false);
    }
}

add_action('update_option_active_plugins', 'iu_image_active_plugins_changed', 10, 2);
add_action('webpc_refresh_loader', 'iu_image_before_refresh', 1, 2);
add_action('webpc_refresh_loader', 'iu_image_after_refresh', PHP_INT_MAX);
add_action('deactivate_plugin', 'iu_image_plugin_change', 1);
add_action('activate_plugin', 'iu_image_plugin_change', 1);
