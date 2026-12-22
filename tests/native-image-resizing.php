<?php
// Include AFTER wp-load.php in a disposable local CLI installation, with Kit enabled.
// Simulate only the browser handoff. Exercise real WP attachment insertion and editors.
if (PHP_SAPI !== 'cli' || !defined('ABSPATH') || wp_get_environment_type() !== 'local'
    || getenv('IU_DISPOSABLE_IMAGE_TEST') !== 'yes') {
    exit(2);
}
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once dirname(__DIR__) . '/includes/native-image-resizing.php';
IU_Native_Image_Resizing::register();

function iu_resize_expect($ok, $what) {
    if (!$ok) {
        throw new RuntimeException($what);
    }
    echo "PASS $what\n";
}

require_once ABSPATH . WPINC . '/class-wp-image-editor.php';
require_once ABSPATH . WPINC . '/class-wp-image-editor-gd.php';

class IU_Test_Broken_Editor extends WP_Image_Editor_GD {
    public function save($destfilename = null, $mime_type = null) {
        $GLOBALS['iu_test_hit'] = true;
        file_put_contents($destfilename, 'partial');
        if ($GLOBALS['iu_test_failure'] === 'throw') {
            throw new RuntimeException('simulated write error');
        }
        return $GLOBALS['iu_test_failure'] === 'error'
            ? new WP_Error('io') : array('path' => $destfilename);
    }
}

$dir = wp_upload_dir()['path'];
$root = wp_normalize_path($dir) . '/iu-test-' . bin2hex(random_bytes(10));
$moving = new ReflectionProperty(IU_Native_Image_Resizing::class, 'moving');
$files = $ids = array();
$cases = array(
    'wide' => array(3000, 1800, 2560, 1536),
    'portrait' => array(1800, 3000, 1536, 2560),
    'Ξ΄ΞΏΞΊΞΉΞΌΞ®.v2' => array(4000, 3000, 2560, 1920),
    'camera' => array(6000, 4000, 2560, 1707),
    'small' => array(100, 100), 'exact' => array(2560, 1024),
    'rotate' => array(3000, 1800, 1536, 2560),
    'alpha' => array(3000, 1800, 2560, 1536),
);
foreach (array('apng', 'truncated', 'mismatch', 'sideload', 'untracked', 'metadata',
    'changed', 'error', 'throw', 'partial', 'private', 'replacement', 'readonly') as $case) {
    $cases[$case] = array(3000, 400);
}
$broken = static function () { return array(IU_Test_Broken_Editor::class); };
$temps = glob($dir . '/iu-[a-f0-9]???????????????????????????????.*');
try {
    foreach ($cases as $case => $spec) {
        $png = in_array($case, array('alpha', 'apng'), true);
        $mime = $png || $case === 'mismatch' ? 'image/png' : 'image/jpeg';
        $path = $root . '-' . $case . ($png ? '.png' : '.jpg');
        $im = imagecreatetruecolor($spec[0], $spec[1]);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        imagefilledrectangle($im, 0, 0, 50, 50, $png ? 0x7f000000 : 0xff0000);
        $png ? imagepng($im, $path) : imagejpeg($im, $path, 94);
        unset($im);
        $bytes = file_get_contents($path);
        if ($case === 'rotate') {
            $exif = "Exif\0\0II" . pack('vVvvvVVV', 42, 8, 1, 274, 3, 1, 6, 0);
            file_put_contents($path, "\xff\xd8\xff\xe1" . pack('n', strlen($exif)+2) . $exif . substr($bytes, 2));
        } elseif ($case === 'apng') {
            $chunk = 'acTL' . pack('NN', 2, 0);
            file_put_contents($path, substr($bytes, 0, 33) . pack('N', 8) . $chunk . pack('N', crc32($chunk)) . substr($bytes, 33));
        } elseif ($case === 'truncated') {
            file_put_contents($path, substr($bytes, 0, -30));
        }
        if ($case !== 'untracked') {
            $moving->setValue(null, array($path => array(get_current_blog_id(), $mime, hash_file('sha256', $path))));
        }
        IU_Native_Image_Resizing::uploaded(array('file'=>$path, 'type'=>$mime), $case === 'sideload' ? 'sideload' : 'upload');
        if ($case === 'changed') {
            file_put_contents($path, "\xff\xd9", FILE_APPEND);
        }
        $files[$case] = array($path, $mime, hash_file('sha256', $path));
    }
    foreach (array_reverse($files, true) as $case => list($path, $mime, $hash)) {
        $spec = $cases[$case];
        if ($case === 'readonly') {
            chmod($path, 0444);
            if (is_writable($path)) {
                chmod($path, 0644);
                echo "SKIP readonly (privileged process)\n";
                continue;
            }
        }
        $wp_path = $dir . '/' . basename($path);
        $args = array('post_title'=>basename($path), 'post_mime_type'=>$mime, 'post_status'=>$case === 'private' ? 'private' : 'inherit');
        if ($case === 'metadata') {
            $args['meta_input'] = array('_wp_attachment_metadata'=>array('original_image'=>basename($path) . '-unused.jpg'));
        }
        if (in_array($case, array('error','throw','partial'), true)) {
            $GLOBALS['iu_test_failure'] = $case;
            $GLOBALS['iu_test_hit'] = false;
            add_filter('wp_image_editors', $broken, 999);
        }
        if ($case === 'replacement') {
            $id = wp_insert_attachment($args);
            wp_insert_attachment(array('ID'=>$id) + $args, $wp_path);
        } else {
            $id = wp_insert_attachment($args, $wp_path);
        }
        remove_filter('wp_image_editors', $broken, 999);
        if ($case === 'readonly') {
            chmod($path, 0644);
        }
        $ids[] = $id;
        if (in_array($case, array('error','throw','partial'), true)) {
            iu_resize_expect($GLOBALS['iu_test_hit'], $case . ' reached save');
        }
        if (!$id || wp_normalize_path(get_attached_file($id, true)) !== $path) {
            throw new RuntimeException("Unexpected file for $case ($id) " . get_attached_file($id, true));
        }
        $actual = array_slice(getimagesize($path), 0, 2);
        iu_resize_expect((count($spec) === 4
            ? $actual === array_slice($spec, 2) : hash_file('sha256', $path) === $hash), $case);
        if ($case === 'alpha' || $case === 'rotate') {
            $im = imagecreatefromstring(file_get_contents($path));
            iu_resize_expect($case === 'alpha' ? imagecolorat($im, 5, 5) >> 24 === 127
                : ((imagecolorat($im, imagesx($im)-5, 5) >> 16) & 255) > 220, $case . ' pixels');
            unset($im);
        }
    }
    iu_resize_expect($temps === glob($dir . '/iu-[a-f0-9]???????????????????????????????.*'), 'temporary files');
} finally {
    remove_filter('wp_image_editors', $broken, 999);
    foreach ($ids as $id) {
        if ($id) {
            wp_delete_attachment($id, true);
        }
    }
    foreach ($files as list($path)) {
        if (is_file($path)) {
            unlink($path);
        }
    }
}
