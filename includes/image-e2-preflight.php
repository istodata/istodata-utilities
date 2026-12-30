<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/image-e2-rules.php';

// Only called by the explicit compatibility check. No vendor refresh or writes.
function iu_e2_preflight($scope, $basedir, $plugin) {
    $errors = $scope['errors'];
    if (iu_image_owner() || get_option('iu_image_recovery')) {
        $errors[] = 'Legacy · Ολοκληρώστε πρώτα την ασφαλή επαναφορά.';
    }
    $unsafe = (bool) $errors;
    $error = iu_image_settings_error($plugin, false);
    if ($error) $errors[] = $error;
    if (!in_array($plugin, array(IU_IMAGE_CX, IU_IMAGE_CF), true)) return $errors;

    $cx = $plugin === IU_IMAGE_CX;
    $root = untrailingslashit(wp_normalize_path(ABSPATH));
    $content = $root . '/wp-content';
    $uploads = $content . '/uploads';
    $output = $content . ($cx ? '/compressx-nextgen' : '/uploads-webpc');
    if (is_multisite() || home_url() !== site_url() ||
        untrailingslashit(home_url()) !== 'https://' . $scope['host'] ||
        $scope['prefix'] !== '/wp-content/uploads/' ||
        wp_normalize_path(WP_CONTENT_DIR) !== $content ||
        untrailingslashit(wp_normalize_path($basedir)) !== $uploads ||
        wp_normalize_path(realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '') !== $root ||
        (!$cx && (wp_normalize_path(apply_filters('webpc_dir_path', '', 'uploads')) !== $uploads ||
            wp_normalize_path(apply_filters('webpc_dir_path', '', 'webp')) !== $output))) {
        $unsafe = true;
        $errors[] = 'Δεν επαληθεύτηκε η αντιστοίχιση του uploads και των παραγώγων στον ίδιο host. Ελέγξτε τις διαδρομές και τα rewrite.';
    }
    if (!empty(get_option('istodata_utilities_settings', array())['hosting']['site_suspended']) ||
        !get_option('blog_public') || wp_get_environment_type() !== 'production') {
        $errors[] = 'Απαιτείται δημόσια εγκατάσταση χωρίς αναστολή πρόσβασης.';
    }
    if (!preg_match($cx ? '/LiteSpeed/i' : '/LiteSpeed|Apache/i', $_SERVER['SERVER_SOFTWARE'] ?? '')) {
        $errors[] = $cx ? 'Το CompressX απαιτεί LiteSpeed.' : 'Ελέγξτε τον server (LiteSpeed ή Apache).';
    }
    if ($cx && !empty(get_option('compressx_general_settings', array())['disable_cache_control'])) {
        $errors[] = 'CompressX · Επιλέξτε Remove private OFF.';
    }
    if (!$cx && has_filter(IU_IMAGE_FILTER)) {
        $errors[] = 'Converter · Ελέγξτε το φίλτρο private. Απαιτούνται native private και LiteSpeed no-cache.';
    }
    // Never inspect a user-supplied path before validation of the whole mapping.
    foreach (array_merge($scope['dirs'], $scope['files']) as $path) {
        if (substr_count($path, '/') > 64 || strlen($output . '/uploads/' . $path . '.webp') >= PHP_MAXPATHLEN ||
            preg_match('~(?:^|/)[^/]{256}~', $path) || (substr($path, -1) !== '/' && strlen(basename($path)) > 250)) {
            $unsafe = true;
            $errors[] = 'Υπερβολικά μεγάλη διαδρομή. Περιορίστε το βάθος ή το μήκος της επιλογής.';
            break;
        }
    }
    if ($unsafe) return $errors;
    $check = new IU_E2_Inspection($root, $scope);
    return array_merge($errors, $check->run($plugin, $uploads, $output));
}

final class IU_E2_Inspection {
    private $root;
    private $scope;
    private $remaining = 250000;
    private $until;
    private $errors = array();
    private $checked = array();
    private $native = array();
    private $bases;
    private $cx;

    public function __construct($root, $scope) {
        $this->root = $root;
        $this->scope = $scope;
    }

    private function budget() {
        if (--$this->remaining < 0 || microtime(true) > $this->until || count($this->errors) >= 100) {
            throw new RuntimeException('Ελλιπής έλεγχος λόγω ορίου εργασίας ή ευρημάτων. Επιλέξτε μικρότερη περιοχή.');
        }
    }

    private function report($message) {
        $this->errors[$message] = true;
    }

    private function label($path) {
        return substr($path, strlen($this->root) + 1) ?: '/';
    }

    // Visit ancestors once, without listing siblings. Null means missing or unsafe.
    private function directory($dir, $optional = false) {
        $dir = wp_normalize_path($dir);
        if ($dir !== $this->root && strpos($dir, $this->root . '/') !== 0) {
            throw new RuntimeException('Αδυναμία επαλήθευσης της διαδρομής εντός WordPress.');
        }
        if (array_key_exists($dir, $this->checked)) return $this->checked[$dir];
        $this->budget();
        $parent = $dir === $this->root ? true : $this->directory(dirname($dir), $optional);
        if ($parent === null) return $this->checked[$dir] = null;
        if ($optional && !is_link($dir) && !file_exists($dir)) return $this->checked[$dir] = null;
        if (is_link($dir) || !is_dir($dir) || wp_normalize_path(realpath($dir) ?: '') !== $dir ||
            !is_readable($dir) || (DIRECTORY_SEPARATOR === '/' && !is_executable($dir))) {
            $this->report($this->label($dir) . ' · Ελέγξτε τον κατάλογο, τα δικαιώματα και τους συμβολικούς συνδέσμους.');
            return $this->checked[$dir] = null;
        }
        $file = $dir . '/.htaccess';
        $source = $this->label($file);
        $managed = array_key_exists($dir, $this->native);
        if ($managed || is_link($file) || file_exists($file)) {
            if (is_link($file) || !is_file($file) || (@stat($file)['nlink'] ?? 0) !== 1 ||
                ($text = @file_get_contents($file, false, null, 0, 1048577)) === false ||
                strlen($text) > 1048576 || strlen($text) !== @filesize($file)) {
                $this->report($source . ' · Ελέγξτε την ύπαρξη και την ασφαλή ανάγνωση των κανόνων.');
            } else {
                $targets = iu_e2_targets($this->scope, $dir, $this->bases);
                $targets['root'] = $dir === $this->root;
                $targets['host'] = $this->scope['host'];
                iu_e2_inspect_rules($text, $targets, $this->native[$dir] ?? 0, $this->cx,
                    function ($line, $message) use ($source) {
                        $this->report($source . ($line ? ', γραμμή ' . $line : '') . ' · ' . $message);
                    }, function () { $this->budget(); });
            }
        }
        return $this->checked[$dir] = true;
    }

    private function image($path, $optional) {
        if ($optional && !is_link($path) && !file_exists($path)) return;
        if (is_link($path) || !is_file($path) || !is_readable($path) || (@stat($path)['nlink'] ?? 0) !== 1) {
            $this->report($this->label(dirname($path)) . ' · Ελέγξτε τις εικόνες για ελλείψεις, συνδέσμους ή περιορισμούς ανάγνωσης.');
        }
    }

    // Scan a single level. Descend only through the two validated calendar levels.
    private function level($dir, $optional, $suffixes, $images, $calendar) {
        if ($this->directory($dir, $optional) === null) return;
        $handle = @opendir($dir);
        if (!$handle) {
            $this->report($this->label($dir) . ' · Ελλιπής έλεγχος. Ελέγξτε τα δικαιώματα ανάγνωσης.');
            return;
        }
        try {
            while (($name = readdir($handle)) !== false) {
                $this->budget();
                $file = $dir . '/' . $name;
                if (($calendar === 2 && $name !== '0000' && preg_match('/^[0-9]{4}$/D', $name)) ||
                    ($calendar === 1 && preg_match('/^(?:0[1-9]|1[0-2])$/D', $name))) {
                    if (is_link($file) || is_dir($file)) {
                        $this->level($file, $optional, $suffixes, $calendar === 1, $calendar - 1);
                    }
                }
                if (!$images) continue;
                foreach ($suffixes as $suffix) {
                    if (iu_e2_media_target(strtolower($name), $suffix)) {
                        $this->image($file, false);
                        break;
                    }
                }
            }
        } finally {
            closedir($handle);
        }
    }

    public function run($plugin, $uploads, $output) {
        clearstatcache(true);
        $this->until = microtime(true) + 5;
        $cx = $plugin === IU_IMAGE_CX;
        $this->cx = $cx;
        $this->native = [$this->root => 0, dirname($uploads) => 1, $uploads => 2];
        if (!$cx) $this->native[$output] = 3;
        // Both vendor rule sets can consult pre-existing derivatives of either type.
        $this->bases = [$uploads => [''], $output . '/uploads' => ['.avif', '.webp']];
        try {
            foreach ($this->native as $dir => $_) $this->directory($dir);
            $profile = $this->scope['profile'];
            $flat = in_array($profile, array('flat', 'mixed'), true);
            $dated = in_array($profile, array('ym', 'mixed'), true);
            foreach ($this->bases as $base => $suffixes) {
                $optional = $base !== $uploads;
                if ($flat || $dated) $this->level($base, $optional, $suffixes, $flat, $dated ? 2 : 0);
                foreach ($this->scope['dirs'] as $dir) {
                    $this->level($base . '/' . rtrim($dir, '/'), $optional, $suffixes, true, 0);
                }
                foreach ($this->scope['files'] as $file) {
                    $this->budget();
                    $path = $base . '/' . $file;
                    if ($this->directory(dirname($path), $optional) === null) continue;
                    // Both writers can replace an uppercase source extension with its lowercase literal.
                    $paths = [$path];
                    if ($optional) {
                        $dot = strrpos($path, '.');
                        $paths[] = substr($path, 0, $dot) . strtolower(substr($path, $dot));
                    }
                    foreach (array_unique($paths) as $candidate) {
                        foreach ($suffixes as $suffix) $this->image($candidate . $suffix, $optional);
                    }
                }
            }
            $this->budget();
        } catch (RuntimeException $e) {
            $this->report($e->getMessage());
        }
        return array_keys($this->errors);
    }
}

