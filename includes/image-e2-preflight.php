<?php
defined('ABSPATH') || exit;

// Only called by the explicit compatibility check. No vendor refresh or writes.
function iu_e2_preflight($scope, $basedir, $plugin) {
    $errors = $scope['errors'];
    if (iu_image_owner() || get_option('iu_image_recovery')) {
        $errors[] = 'Legacy · Ολοκληρώστε πρώτα την ασφαλή επαναφορά.';
    }
    $error = iu_image_settings_error($plugin);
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
            preg_match('~(?:^|/)[^/]{256}~', $path)) {
            $errors[] = 'Υπερβολικά μεγάλη διαδρομή. Περιορίστε το βάθος ή το μήκος της επιλογής.';
            break;
        }
    }
    if ($errors) return $errors;
    $check = new IU_E2_Inspection($root, $scope);
    return $check->run($plugin, $uploads, $output);
}

final class IU_E2_Inspection {
    private $root;
    private $scope;
    private $remaining = 250000;
    private $until;
    private $errors = array();
    private $checked = array();
    private $native = array();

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
        $rules = $dir === $this->root ? array() : $this->directory(dirname($dir), $optional);
        if ($rules === null) return $this->checked[$dir] = null;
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
                if ($managed) $this->native[$dir] = $text;
                try {
                    iu_image_access_rules($text, $source, true, $rules);
                } catch (RuntimeException $e) {
                    $this->report($e->getMessage() . ' Ελέγξτε την εμβέλεια πριν συνεχίσετε.');
                }
                if ((!$managed && preg_match('/^\s*(?:Header|RewriteRule|RewriteCond|Redirect\w*|SetHandler)\b/im', $text)) ||
                    preg_match('/^\s*RewriteRule\s+.*\[[^\]]*\b(?:F|G|R=(?:401|403|404))\b/im', $text)) {
                    $this->report($source . ' · Ελέγξτε πρόσθετους κανόνες πρόσβασης ή παράδοσης εικόνων.');
                }
            }
        }
        return $this->checked[$dir] = $rules;
    }

    private function image($path, $rules, $optional) {
        if ($optional && !is_link($path) && !file_exists($path)) return;
        if (is_link($path) || !is_file($path) || !is_readable($path) || (@stat($path)['nlink'] ?? 0) !== 1) {
            $this->report($this->label(dirname($path)) . ' · Ελέγξτε τις εικόνες για ελλείψεις, συνδέσμους ή περιορισμούς ανάγνωσης.');
        }
        if ($rules) {
            $parts = explode('.', strtolower(basename($path)));
            foreach (array_slice($parts, 1, -1) as $token) {
                if (isset($rules[$token])) {
                    $this->report($rules[$token] . ' · Ελέγξτε εικόνες με διπλή επέκταση script.');
                }
            }
        }
    }

    // Scan a single level. Descend only through the two validated calendar levels.
    private function level($dir, $optional, $suffix, $images, $calendar) {
        $rules = $this->directory($dir, $optional);
        if ($rules === null) return;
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
                        $this->level($file, $optional, $suffix, $calendar === 1, $calendar - 1);
                    }
                }
                if (!$images || ($suffix && strcasecmp(substr($name, -strlen($suffix)), $suffix))) continue;
                $original = $suffix ? substr($name, 0, -strlen($suffix)) : $name;
                if (preg_match('/\.(?:jpe?g|png)$/iD', $original)) $this->image($file, $rules, false);
            }
        } finally {
            closedir($handle);
        }
    }

    public function run($plugin, $uploads, $output) {
        clearstatcache(true);
        $this->until = microtime(true) + 5;
        $cx = $plugin === IU_IMAGE_CX;
        $this->native = array_fill_keys(array($this->root, dirname($uploads), $uploads), null);
        if (!$cx) $this->native[$output] = null;
        try {
            foreach ($this->native as $dir => $_) $this->directory($dir);
            if (!in_array(null, $this->native, true)) {
                try {
                    iu_image_verify($plugin, array_values($this->native), true, false);
                } catch (RuntimeException $e) {
                    $this->report($e->getMessage());
                }
            }
            $profile = $this->scope['profile'];
            $flat = in_array($profile, array('flat', 'mixed'), true);
            $dated = in_array($profile, array('ym', 'mixed'), true);
            foreach (array($uploads => '', $output . '/uploads' => $cx ? '.avif' : '.webp') as $base => $suffix) {
                $optional = $suffix !== '';
                if ($flat || $dated) $this->level($base, $optional, $suffix, $flat, $dated ? 2 : 0);
                foreach ($this->scope['dirs'] as $dir) {
                    $this->level($base . '/' . rtrim($dir, '/'), $optional, $suffix, true, 0);
                }
                foreach ($this->scope['files'] as $file) {
                    $this->budget();
                    if (strlen(basename($file) . $suffix) > 255) {
                        $this->report('Υπερβολικά μεγάλο όνομα αρχείου για το παράγωγο.');
                        continue;
                    }
                    $path = $base . '/' . $file . $suffix;
                    $rules = $this->directory(dirname($path), $optional);
                    if ($rules !== null) $this->image($path, $rules, $optional);
                }
            }
            $this->budget();
        } catch (RuntimeException $e) {
            $this->report($e->getMessage());
        }
        return array_keys($this->errors);
    }
}

