<?php
defined('ABSPATH') || exit;

// Paths relative to the directory of the rule. Include targets that do not yet exist.
// An open level represents every eligible basename, not just today's directory listing.
function iu_e2_targets($scope, $dir, $bases) {
    $out = ['files'=>[], 'levels'=>[]];
    foreach ($bases as $base => $suffixes) {
        $prefix = $dir . '/';
        foreach ($scope['files'] as $file) {
            $full = $base . '/' . $file;
            if (strpos($full, $prefix) !== 0) continue;
            foreach ($suffixes as $suffix) $out['files'][] = strtolower(substr($full, strlen($prefix)) . $suffix);
        }
        $levels = $scope['dirs'];
        if (iu_e2_level($scope['profile'], '')) $levels[] = '';
        if (in_array($scope['profile'], ['ym','mixed'], true)) $levels[] = '####/##/';
        foreach ($levels as $level) {
            $full = $base . '/' . $level;
            if (strpos($full, $prefix) === 0) {
                $relative = substr($full, strlen($prefix));
            } elseif ($level === '####/##/' && strpos($prefix, $base . '/') === 0) {
                $calendar = substr($prefix, strlen($base) + 1);
                if (!preg_match('~^(?!0000)[0-9]{4}/(?:(?:0[1-9]|1[0-2])/)?$~D', $calendar)) continue;
                $relative = substr($level, strlen($calendar));
            } else continue;
            foreach ($suffixes as $suffix) $out['levels'][] = [strtolower($relative), $suffix];
        }
    }
    return $out;
}

// Prove disjointness only for complete, bounded forms. Never compile a server regex.
function iu_e2_disjoint($kind, $pattern, $targets) {
    if (strlen($pattern) > 1024 || $pattern === '') return false;
    $rewrite = $kind === 'rewrite';
    $files = array_map(static function ($f) use ($rewrite) {
        return $rewrite ? $f : basename($f);
    }, $targets['files']);
    if (!$files && !$targets['levels']) return false;
    $p = $pattern;
    if ($kind === 'files') {
        if (!preg_match('~^(?:[a-zA-Z0-9_.-]+|\*\.[a-zA-Z0-9]+)$~D', $p)) return false;
        $p = str_replace('.', '\.', $p);
        $p = ($p[0] === '*' ? substr($p, 1) : '^' . $p) . '$';
    } elseif (substr($p, 0, 4) === '(?i)') $p = substr($p, 4);

    if ($p === '') return false;
    // Every declared folder is dot-free. Hidden basenames are excluded at the edge.
    foreach (['^\.','(^|/)\.','(?:^|/)\.'] as $start) {
        if (strpos($p, $start) === 0 &&
            preg_match('~^(?:[a-zA-Z0-9_-]|\\\\\.)*(?:\.\*)?\$?$~D', substr($p, strlen($start)))) return true;
    }
    // A literal directory prefix can only be used when the remainder is exactly .*.
    if ($rewrite && preg_match('~^\^[a-zA-Z0-9_/-]+/\.\*\$?$~D', $p)) {
        $p = substr($p, 0, strpos($p, '.*'));
    }
    // Literal names (including alternatives) and literal directory prefixes.
    if ($p[0] === '^') {
        $exact = substr($p, -1) === '$';
        $body = $exact ? substr($p, 1, -1) : substr($p, 1);
        if ($exact && substr($body, 0, 1) === '(' && substr($body, -1) === ')') {
            $items = explode('|', substr($body, strpos($body, '(?:') === 0 ? 3 : 1, -1));
        } else $items = [$body];
        if (count($items) > 32) return false;
        $valid = true;
        foreach ($items as $item) {
            $name = strtolower(str_replace('\.', '.', $item));
            if (!preg_match('~^(?:[a-zA-Z0-9_/-]|\\\\\.)+$~D', $item)) { $valid = false; break; }
            foreach ($files as $file) {
                if ($exact ? $file === $name : strpos($file, $name) === 0) return false;
            }
            foreach ($targets['levels'] as [$level, $suffix]) {
                if ($exact && !iu_e2_media_target(basename($name), $suffix)) continue;
                $known = $rewrite ? explode('#', $level)[0] : '';
                if (strncmp($known, $name, min(strlen($known), strlen($name))) === 0) return false;
            }
        }
        if ($valid) return true;
    }
    // Only literal prefixes and optional .* may precede a mandatory extension.
    $pos = strpos($p, '\.');
    if ($pos === false || !preg_match('~^\^?[a-zA-Z0-9_/-]*(?:\.\*)?$~D', substr($p, 0, $pos))) return false;
    $tail = substr($p, $pos + 2);
    foreach (['(?:$|[/.])','(?:[/.]|$)','($|[/.])','([/.]|$)','(?:$|\.)','(?:\.|$)','($|\.)','(\.|$)','$'] as $end) {
        if (substr($tail, -strlen($end)) !== $end) continue;
        $group = substr($tail, 0, -strlen($end));
        $parts = [$group];
        if (substr($group, 0, 1) === '(' && substr($group, -1) === ')') {
            $parts = explode('|', substr($group, strpos($group, '(?:') === 0 ? 3 : 1, -1));
        }
        if (count($parts) > 32) return false;
        $tokens = [];
        foreach ($parts as $part) {
            if ($part === 'php[0-9]?') $tokens = array_merge($tokens, iu_e2_script_tokens());
            elseif ($part === 'jpe?g') $tokens = array_merge($tokens, ['jpg','jpeg']);
            elseif (preg_match('/^[a-zA-Z0-9_-]+$/D', $part)) $tokens[] = strtolower($part);
            else return false;
        }
        foreach ($files as $file) {
            $pieces = explode('.', basename($file));
            if (array_intersect($tokens, $end === '$' ? [end($pieces)] : array_slice($pieces, 1))) return false;
        }
        foreach ($targets['levels'] as [$level, $suffix]) {
            if ($end !== '$' && array_diff($tokens, iu_e2_script_tokens())) return false;
            if (array_intersect($tokens, $suffix ? [substr($suffix, 1)] : ['jpg','jpeg','png'])) return false;
        }
        return true;
    }
    return false;
}

function iu_e2_media_target($name, $suffix) {
    if ($suffix && substr($name, -strlen($suffix)) !== $suffix) return false;
    $original = $suffix ? substr($name, 0, -strlen($suffix)) : $name;
    return preg_match('/\.(?:jpe?g|png)$/iD', $original) && iu_e2_safe_name($original);
}
