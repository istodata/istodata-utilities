<?php
defined('WP_UNINSTALL_PLUGIN') || exit;

// Keep Kit settings. Retry only an outstanding image rollback if the loader is available.
require_once __DIR__ . '/includes/image-format-cache.php';
iu_image_stop();
