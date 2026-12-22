<?php
defined('ABSPATH') || exit;

/** One-shot handoff from a browser upload to its new attachment, before metadata. */
final class IU_Native_Image_Resizing {
    private const LIMIT = 2560;
    private static $moving = array();
    private static $pending = array();

    public static function register() {
        add_filter('pre_move_uploaded_file', array(__CLASS__, 'before_move'), PHP_INT_MAX, 4);
        add_filter('wp_handle_upload', array(__CLASS__, 'uploaded'), PHP_INT_MAX, 2);
        add_action('edit_attachment', array(__CLASS__, 'discard'));
        add_action('add_attachment', array(__CLASS__, 'attached'), 1);
    }

    private static function field() {
        global $wp, $pagenow;
        if (isset($_REQUEST['attachment_id']) || ($_REQUEST['type'] ?? '') === 'downloadable_product'
            || !empty($_REQUEST['post_data']['is_woocommerce_upload'])) {
            return '';
        }
        if (wp_doing_ajax() && is_admin() && in_array($pagenow, array('async-upload.php', 'admin-ajax.php'), true)
            && ($_REQUEST['action'] ?? '') === 'upload-attachment') {
            return 'async-upload';
        }
        // Media > Add New uses the nonce-checked non-AJAX branch of async-upload.php.
        if ($pagenow === 'async-upload.php' && is_admin() && !wp_doing_ajax()
            && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
            && !isset($_REQUEST['action']) && !isset($_REQUEST['fetch'])
            && isset($_POST['_wpnonce']) && is_string($_POST['_wpnonce'])
            && wp_verify_nonce($_POST['_wpnonce'], 'media-form')) {
            return 'async-upload';
        }
        if (defined('REST_REQUEST') && REST_REQUEST && trim($wp->query_vars['rest_route'] ?? '', '/') === 'wp/v2/media') {
            return 'file';
        }
        return '';
    }

    private static function local($path) {
        $base = wp_normalize_path(wp_get_upload_dir()['basedir']);
        $dir = dirname($path);
        return $base && wp_normalize_path(realpath($base)) === $base
            && wp_normalize_path(realpath($dir)) === $dir && !is_link($path)
            && preg_match('~^' . preg_quote($base, '~') . '(?:/[0-9]{4}/[0-9]{2})?$~D', $dir);
    }

    public static function before_move($override, $file, $destination, $mime) {
        $path = wp_normalize_path($destination);
        unset(self::$moving[$path], self::$pending[$path]);
        $field = self::field();
        if (null === $override && $field && isset($_FILES[$field]['tmp_name'])
            && $_FILES[$field]['tmp_name'] === $file['tmp_name'] && is_uploaded_file($file['tmp_name'])
            && in_array($mime, array('image/jpeg', 'image/png'), true)
            && !preg_match('/-scaled(?:-\d+)?\.[^.]+$/i', $path)
            && current_user_can('upload_files') && self::local($path) && !file_exists($path)) {
            $hash = @hash_file('sha256', $file['tmp_name']);
            if ($hash) {
                self::$moving[$path] = array(get_current_blog_id(), $mime, $hash);
            }
        }
        return $override;
    }

    public static function uploaded($upload, $context) {
        $path = wp_normalize_path($upload['file'] ?? '');
        $record = self::$moving[$path] ?? null;
        unset(self::$moving[$path], self::$pending[$path]);
        if ($record && 'upload' === $context && empty($upload['error']) && $record[1] === $upload['type']) {
            self::$pending[$path] = $record;
        }
        return $upload;
    }

    // A replacement must not leave a token usable by a later insert of the same path.
    public static function discard($id) {
        if (self::$pending) {
            unset(self::$pending[wp_normalize_path(get_attached_file($id, true) ?: '')]);
        }
    }

    public static function attached($id) {
        if (!self::$pending) {
            return;
        }
        $path = wp_normalize_path(get_attached_file($id, true) ?: '');
        if (!isset(self::$pending[$path])) {
            return;
        }
        list($blog, $mime, $hash) = self::$pending[$path];
        unset(self::$pending[$path]);
        $post = get_post($id);
        if ($blog !== get_current_blog_id() || !$post || 'attachment' !== $post->post_type
            || 'inherit' !== $post->post_status || $post->post_password || $post->post_mime_type !== $mime
            || ($post->post_parent && (!in_array(get_post_status($post->post_parent), array('publish', 'draft', 'pending', 'auto-draft', 'future'), true)
                || get_post_field('post_password', $post->post_parent)))
            || metadata_exists('post', $id, '_wp_attachment_metadata')
            || metadata_exists('post', $id, '_wp_attachment_backup_sizes')) {
            return;
        }
        try {
            self::resize($path, $mime, $hash);
        } catch (Throwable $error) {
            // An optional editor must never abort the normal attachment lifecycle.
        }
    }

    // Reject incomplete streams and PNG animation or orientation chunks before decoding.
    private static function complete($path, $jpeg) {
        $fp = @fopen($path, 'rb');
        if (!$fp) {
            return false;
        }
        try {
            if ($jpeg) {
                return !fseek($fp, -2, SEEK_END) && fread($fp, 2) === "\xff\xd9";
            }
            fseek($fp, 8);
            while (strlen($header = fread($fp, 8)) === 8) {
                $chunk = unpack('Nlength/a4type', $header);
                if (in_array($chunk['type'], array('acTL', 'fcTL', 'fdAT', 'eXIf'), true)
                    || fseek($fp, $chunk['length'] + 4, SEEK_CUR)) {
                    return false;
                }
                if ('IEND' === $chunk['type']) {
                    return !$chunk['length'] && ftell($fp) === filesize($path);
                }
            }
            return false;
        } finally {
            fclose($fp);
        }
    }

    private static function resize($path, $mime, $hash) {
        clearstatcache(true, $path);
        if (!self::local($path) || !is_file($path) || !is_writable($path) || !is_writable(dirname($path))
            || @stat($path)['nlink'] !== 1 || wp_get_image_mime($path) !== $mime) {
            return;
        }
        $size = wp_getimagesize($path);
        $jpeg = 'image/jpeg' === $mime;
        if (!$size || max($size[0], $size[1]) <= self::LIMIT || ($jpeg && !is_callable('exif_read_data'))
            || @hash_file('sha256', $path) !== $hash || !self::complete($path, $jpeg)) {
            return;
        }
        // Conservative working-set estimate, not a reservation or a change to PHP limits.
        $limit = wp_convert_hr_to_bytes(ini_get('memory_limit'));
        $pixels = $size[0] * $size[1];
        if ($pixels > 50000000 || ($limit > 0 && memory_get_usage(true) + filesize($path) + 10 * $pixels + 33554432 > $limit)) {
            return;
        }
        $target = wp_constrain_dimensions($size[0], $size[1], self::LIMIT, self::LIMIT);
        $orientation = $jpeg ? (int) ((@exif_read_data($path))['Orientation'] ?? 1) : 1;
        if ($orientation >= 5) {
            $target = array_reverse($target);
        }
        $editor = wp_get_image_editor($path);
        if (is_wp_error($editor) || $orientation < 1 || $orientation > 8
            || ($orientation !== 1 && true !== $editor->maybe_exif_rotate())
            || true !== $editor->resize(self::LIMIT, self::LIMIT, false)
            || ($jpeg && true !== $editor->set_quality(82))) {
            return;
        }

        $temp = dirname($path) . '/iu-' . bin2hex(random_bytes(16)) . ($jpeg ? '.jpg' : '.png');
        // Decline format conversion. Do not change the site's mapping for normal subsizes.
        if ((apply_filters('image_editor_output_format', array(), $temp, $mime)[$mime] ?? $mime) !== $mime) {
            return;
        }
        $handle = @fopen($temp, 'xb');
        if (!$handle) {
            return;
        }
        fclose($handle);
        $cleanup = static function () use (&$temp) {
            if ($temp && !is_link($temp) && is_file($temp)) {
                if (!is_writable($temp)) {
                    @chmod($temp, 0600);
                }
                @unlink($temp);
            }
        };
        register_shutdown_function($cleanup);
        try {
            $result = $editor->save($temp, $mime);
            unset($editor);
            clearstatcache(true);
            if (is_wp_error($result) || $result['path'] !== $temp || is_link($temp)
                || wp_get_image_mime($temp) !== $mime || !self::complete($temp, $jpeg)
                || ($jpeg && (int) ((@exif_read_data($temp))['Orientation'] ?? 1) !== 1)) {
                return;
            }
            $check = wp_get_image_editor($temp);
            if (is_wp_error($check) || array_values($check->get_size()) !== $target) {
                return;
            }
            unset($check);
            clearstatcache(true);
            $mode = @fileperms($path);
            if ($mode !== false && self::local($path) && !is_link($temp) && is_file($temp) && @hash_file('sha256', $path) === $hash
                && @chmod($temp, $mode & 0777)) {
                if (@rename($temp, $path)) {
                    $temp = null;
                }
            }
        } finally {
            $cleanup();
        }
    }
}
