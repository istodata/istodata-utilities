<?php
defined('ABSPATH') || exit;

// Keep literals ASCII. Cloudflare substring offsets refer to URL bytes, not filesystem paths.
// The same exclusions apply to future edge requests, coverage and local inspection.
function iu_e2_script_tokens() {
    static $tokens;
    if (isset($tokens)) return $tokens;
    return $tokens = array_merge(['php','phtml','phar','cgi','pl','py','sh'], array_map(static function ($i) {
        return 'php' . $i;
    }, range(0, 9)));
}

function iu_e2_safe_name($relative) {
    $slash = strrpos($relative, '/');
    $name = strtolower($slash === false ? $relative : substr($relative, $slash + 1));
    return $name !== '' && $name[0] !== '.' &&
        !array_intersect(array_slice(explode('.', $name), 1, -1), iu_e2_script_tokens());
}

function iu_e2_scope($input, $baseurl) {
    $profile = $input['profile'] ?? '';
    $scope = [
        'host' => '', 'prefix' => '', 'profile' => $profile, 'dirs' => [], 'files' => [],
        'errors' => [], 'warnings' => [],
    ];
    $errors = &$scope['errors'];
    if (!in_array($profile, ['flat', 'ym', 'mixed', 'selected'], true)) {
        $errors[] = 'Επιλέξτε έγκυρο προφίλ εικόνων.';
    }
    if (!is_string($baseurl) ||
        !preg_match('~\Ahttps://([A-Za-z0-9.-]+)((?:/[a-zA-Z0-9_-]+)+)/?\z~', $baseurl, $parts) ||
        !filter_var($parts[1], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
        $errors[] = 'Απαιτείται έγκυρο HTTPS URL με σαφή διαδρομή για τον φάκελο μεταφορτώσεων.';
        return $scope;
    }
    $scope['host'] = strtolower($parts[1]);
    $scope['prefix'] = $parts[2] . '/';
    $root = 'https://' . $scope['host'] . $scope['prefix'];

    $dirs = $files = [];
    foreach (['dirs' => 'Υποφάκελοι', 'urls' => 'Εικόνες'] as $key => $label) {
        $value = $input[$key] ?? '';
        if (!is_string($value) || strlen($value) > 65536) {
            $errors[] = $label . ' — μη έγκυρη ή υπερβολικά μεγάλη λίστα.';
            continue;
        }
        foreach (preg_split('/\r\n?|\n/', $value) as $index => $line) {
            $line = trim($line, " \t");
            if ($line === '') continue;
            $where = $label . ' — γραμμή ' . ($index + 1) . '. ';
            if ($key === 'dirs') {
                if (!preg_match('~\A[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*/?\z~', $line)) {
                    $errors[] = $where . 'Δώστε σχετική διαδρομή χωρίς σύμβολα ή κενά, π.χ. gallery/.';
                    continue;
                }
                $dir = rtrim($line, '/') . '/';
                if (isset($dirs[$dir])) {
                    $errors[] = $where . 'Ο υποφάκελος έχει ήδη δηλωθεί.';
                } elseif (iu_e2_level($profile, $dir)) {
                    $errors[] = $where . 'Το προφίλ καλύπτει ήδη αυτόν τον υποφάκελο.';
                }
                $dirs[$dir] = true;
            } else {
                $file = substr($line, strlen($root));
                if (strpos($line, $root) !== 0 || !iu_e2_safe_name($file) ||
                    !preg_match('~\A(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)*\.(?:jpe?g|png)\z~i', $file)) {
                    $errors[] = $where . 'Δώστε πλήρες URL JPG, JPEG ή PNG στις μεταφορτώσεις αυτού του ιστοτόπου, χωρίς παραμέτρους ή ειδικούς χαρακτήρες.';
                    continue;
                }
                if (isset($files[$file])) {
                    $errors[] = $where . 'Η εικόνα έχει ήδη δηλωθεί.';
                } elseif (iu_e2_match($scope, $file)) {
                    $errors[] = $where . 'Η εικόνα καλύπτεται ήδη από το προφίλ ή τους πρόσθετους υποφακέλους.';
                }
                $files[$file] = true;
            }
        }
        // Check explicit files against all extra levels, regardless of input order.
        $scope['dirs'] = array_keys($dirs);
    }
    if ($profile === 'selected' && !$files) {
        $errors[] = 'Συμπληρώστε τουλάχιστον ένα δημόσιο URL εικόνας.';
    }
    $scope['files'] = array_keys($files);
    sort($scope['files'], SORT_STRING);
    usort($scope['dirs'], static function ($a, $b) {
        return (substr_count($a, '/') <=> substr_count($b, '/')) ?: strcmp($a, $b);
    });
    foreach ($scope['dirs'] as $dir) {
        $parent = '';
        foreach (explode('/', rtrim($dir, '/')) as $part) {
            $parent .= $part . '/';
            if ($parent !== $dir && (isset($dirs[$parent]) || iu_e2_level($profile, $parent))) {
                $scope['warnings'][] = 'Έχετε επιλέξει διαφορετικά επίπεδα του ίδιου φακέλου. Κάθε επίπεδο καλύπτει μόνο τις άμεσες εικόνες του.';
                break 2;
            }
        }
    }
    return $scope;
}

function iu_e2_level($profile, $dir) {
    if ($dir === '') return $profile === 'flat' || $profile === 'mixed';
    return ($profile === 'ym' || $profile === 'mixed') &&
        preg_match('~\A(?!0000)[0-9]{4}/(?:0[1-9]|1[0-2])/\z~', $dir);
}

// Coverage of attachment paths only. Neither filesystem access nor cache status is implied.
function iu_e2_match($scope, $relative) {
    if (!is_string($relative) || !iu_e2_safe_name($relative) || !preg_match('~\.(?:jpe?g|png)\z~i', $relative) ||
        preg_match('~[\x00-\x20\x7f-\xff%;?#\\\\]|(?:^|/)\.{1,2}/|^/|//~', $relative)) {
        return false;
    }
    $slash = strrpos($relative, '/');
    $dir = $slash === false ? '' : substr($relative, 0, $slash + 1);
    return iu_e2_level($scope['profile'], $dir) || in_array($dir, $scope['dirs'], true)
        || in_array($relative, $scope['files'], true);
}

function iu_e2_level_expression($prefix, $dated) {
    $path = 'http.request.uri.path';
    $start = strlen($prefix);
    $tests = ['starts_with(' . $path . ',"' . $prefix . '")'];
    if ($dated) {
        for ($i = $start; $i < $start + 4; $i++) {
            $tests[] = "substring($path,$i," . ($i + 1) . ') in {"0" "1" "2" "3" "4" "5" "6" "7" "8" "9"}';
        }
        $tests[] = "substring($path,$start," . ($start + 4) . ') ne "0000"';
        $tests[] = "substring($path," . ($start + 4) . ',' . ($start + 8) . ') in {"/01/" "/02/" "/03/" "/04/" "/05/" "/06/" "/07/" "/08/" "/09/" "/10/" "/11/" "/12/"}';
        $start += 8;
    }
    $tests[] = "not substring($path,$start)" . ' contains "/"';
    return '(' . implode(' and ', $tests) . ')';
}

// Only accepts the normalized output of iu_e2_scope(). Keep each pair complementary.
function iu_e2_rules($scope) {
    if (!empty($scope['errors'])) return [];
    $prefix = $scope['prefix'];
    $paths = [];
    if (iu_e2_level($scope['profile'], '')) {
        $paths[] = iu_e2_level_expression($prefix, false);
    }
    if (in_array($scope['profile'], ['ym', 'mixed'], true)) {
        $paths[] = iu_e2_level_expression($prefix, true);
    }
    foreach ($scope['dirs'] as $dir) {
        $paths[] = iu_e2_level_expression($prefix . $dir, false);
    }
    // Explicit paths already satisfy the same policy. Only open levels need runtime guards.
    if ($paths) {
        $open = '(' . implode(' or ', $paths) . ') and not http.request.uri.path contains "/."';
        foreach (iu_e2_script_tokens() as $token) {
            $open .= ' and not lower(http.request.uri.path) contains ".' . $token . '."';
        }
        $paths = ['(' . $open . ')'];
    }
    if ($scope['files']) {
        $urls = [];
        foreach ($scope['files'] as $file) $urls[] = '"' . $prefix . $file . '"';
        $paths[] = 'http.request.uri.path in {' . implode(' ', $urls) . '}';
    }
    $target = '(http.host eq "' . $scope['host'] . '" and lower(http.request.uri.path.extension) in {"jpg" "jpeg" "png"}'
        . ' and not http.request.uri.path contains "%" and not http.request.uri.path contains ";"'
        . ' and (' . implode(' or ', $paths) . '))';

    $cookies = [];
    foreach (['wordpress_', 'wp-postpass_', 'wp_woocommerce_session_', 'woocommerce_', 'phpsessid', 'membership', 'access_token'] as $marker) {
        $cookies[] = 'lower(http.cookie) contains "' . $marker . '"';
    }
    $request = '(http.request.method eq "GET" and http.request.uri.query eq ""'
        . ' and not any(lower(http.request.headers.names[*])[*] in {"authorization" "range"})'
        . ' and not (' . implode(' or ', $cookies) . '))';
    $lookup = '((' . $request . ' and not http.request.headers.truncated'
        . ' and raw.http.request.uri.path eq http.request.uri.path) or http.request.method eq "PURGE")';
    $response = '(' . $request . ' and http.response.code eq 200'
        . ' and len(http.response.headers["cache-control"]) eq 1 and http.response.headers["cache-control"][0] eq "private"'
        . ' and len(http.response.headers["vary"]) eq 1 and http.response.headers["vary"][0] eq "Accept"'
        . ' and len(http.response.headers["content-type"]) eq 1'
        . ' and http.response.headers["content-type"][0] in {"image/jpeg" "image/png" "image/avif" "image/webp"}'
        . ' and not any(lower(http.response.headers.names[*])[*] in {"set-cookie" "content-disposition" "cdn-cache-control" "cloudflare-cdn-cache-control" "surrogate-control"}))';
    return [
        'Vary' => "($target and $lookup)",
        'Excluded' => "($target and not $lookup)",
        'Guard' => "($target and not $response)",
        'Private' => "($target and $response)",
    ];
}

function iu_e2_length_errors($rules) {
    $errors = [];
    foreach ($rules as $name => $rule) {
        $length = strlen($rule);
        if ($length > 4096) {
            $errors[] = "$name — $length χαρακτήρες με όριο 4.096. Μειώστε τη λίστα φακέλων ή εικόνων.";
        }
    }
    return $errors;
}

