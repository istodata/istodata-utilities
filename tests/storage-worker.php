<?php
// Offline regression tests. No WordPress installation or database required.
define('ABSPATH', __DIR__ . '/');
define('WP_CLI', true);
function add_action($name, $callable) { $GLOBALS['hooks'][$name] = $callable; }
class WP_CLI {
    public static $runner;
    public static $repair;
    public static function get_runner() { return self::$runner; }
    public static function add_hook($name, $callback) {
        if ($name === 'before_invoke:cron event run') self::$repair = $callback;
    }
}
function iu_kit_storage_enabled() { return true; }
function get_option($key) {
    if (empty($GLOBALS['allow_recovery'])) throw new RuntimeException("Unexpected option read: $key");
    return $key === 'iu_storage_queue_status' ? array('status'=>'pending') : false;
}
function wp_next_scheduled($hook) { return $GLOBALS['scheduled'][$hook] ?? false; }
function wp_schedule_single_event($time, $hook) {
    if (!empty($GLOBALS['blocked'])) return false;
    $GLOBALS['scheduled'][$hook] = $time;
    ++$GLOBALS['scheduled_count'];
    return true;
}
function wp_timezone() { return new DateTimeZone($GLOBALS['zone']); }
function check_storage($expected, $actual, $message) {
    if ($expected !== $actual) throw new RuntimeException($message . ' ' . var_export($actual, true));
}
require dirname(__DIR__) . '/includes/storage-worker.php';

// The fixture rejects even an option read during unrelated CLI bootstrap.
foreach (array('wp_loaded','admin_init','admin_head','wp_head','admin_footer','wp_ajax_heartbeat',
    'wp_ajax_nopriv_heartbeat','load-settings_page_istodata-utilities') as $hook) {
    $hooks[$hook]();
}
check_storage('iu_maybe_process_queue_batch', $hooks['iu_storage_queue_continue'], 'explicit cron');
$scheduled_count = 0;
WP_CLI::$runner = (object) array('arguments'=>array('cron','event','run','unrelated'), 'assoc_args'=>array());
call_user_func(WP_CLI::$repair);
WP_CLI::$runner->assoc_args['due-now'] = true;
call_user_func(WP_CLI::$repair);
array_pop(WP_CLI::$runner->arguments);
$allow_recovery = true;
$blocked = true;
check_storage(false, iu_storage_schedule(), 'denied scheduling');
$blocked = false;
call_user_func(WP_CLI::$repair);
call_user_func(WP_CLI::$repair);
check_storage(1, $scheduled_count, 'only one continuation after repair');
check_storage(true, isset($scheduled['iu_storage_queue_continue']), 'correct continuation hook');

foreach (array('Europe/Athens','UTC','America/New_York') as $zone) {
    $stamp = 1797595019;
    $legacy = wp_timezone();
    $date = (new DateTimeImmutable('@' . $stamp))->setTimezone($legacy)->format('Y-m-d H:i:s');
    check_storage($stamp, iu_storage_time(array('started_at'=>$date), 'started_at'), $zone);
    check_storage($stamp, iu_storage_time(array('started_at_utc'=>$stamp, 'started_at'=>''), 'started_at'), 'UTC');
}
$dir = sys_get_temp_dir() . '/iu-storage-' . bin2hex(random_bytes(8));
if (!mkdir($dir)) throw new RuntimeException('fixture directory');
$files = array();
$expected = 0;
try {
    foreach (array(0,499,500,501,999,1000,1001) as $count) {
        while (count($files) < $count) {
            $name = $dir . '/' . count($files);
            $size = file_put_contents($name, str_repeat('x', count($files) % 17 + 1));
            if (!$size) throw new RuntimeException('fixture write');
            $expected += $size;
            $files[] = $name;
        }
        foreach (array(500,1000) as $limit) {
            $i = $pos = $total = $steps = 0;
            do {
                iu_storage_scan_step(array($dir), $i, $pos, $total, $limit, 45);
                if (++$steps > 4) throw new RuntimeException('stalled scan');
            } while (!$i);
            check_storage($expected, $total, "count=$count limit=$limit");
        }
    }
    $i = $pos = $total = 0;
    iu_storage_scan_step(array($dir), $i, $pos, $total, 500, 0);
    check_storage(1, $pos, 'time break');
    $before = array($i, $pos, $total);
    try {
        iu_storage_scan_step(array($dir), $i, $pos, $total, 500, 0);
        throw new RuntimeException('Missing deadline while skipping previously counted entries');
    } catch (IU_Storage_Resume_Timeout $e) {
        check_storage($before, array($i, $pos, $total), 'resume timeout leaves cursor intact');
    }
    iu_storage_scan_step(array($dir), $i, $pos, $total, 2000, 45);
    check_storage($expected, $total, 'time resume');
} finally {
    foreach ($files as $file) unlink($file);
    rmdir($dir);
}
echo "Storage worker checks passed\n";
