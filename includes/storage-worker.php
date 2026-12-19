<?php
defined('ABSPATH') || exit;

// The options table's unique key is shared even when workers have separate
// object caches. This private lease is never read via the options cache.
function iu_storage_lease() {
    global $wpdb;
    return $wpdb->get_var("SELECT option_value FROM $wpdb->options WHERE option_name = 'iu_storage_worker_lock'");
}

function iu_storage_lock() {
    global $wpdb;
    $old = iu_storage_lease();
    if ($old !== null) {
        if ((int) $old > time()) return false;
        $wpdb->delete($wpdb->options, array('option_name'=>'iu_storage_worker_lock', 'option_value'=>$old));
    }
    $owner = (time() + 300) . ':' . wp_generate_uuid4();
    $inserted = $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO $wpdb->options (option_name, option_value, autoload) VALUES ('iu_storage_worker_lock', %s, 'no')",
        $owner
    ));
    return $inserted === 1 ? $owner : false;
}

function iu_storage_unlock($owner) {
    global $wpdb;
    $wpdb->delete($wpdb->options, array('option_name'=>'iu_storage_worker_lock', 'option_value'=>$owner));
}

function iu_storage_owns_lock($owner) {
    return (int) $owner > time() && iu_storage_lease() === $owner;
}

// Use a single guarded statement for the four measurements. No connection-wide
// transaction: the caller may already be inside one. The job predicate includes
// its exact cursor and job_id, not just the name of the queue.
function iu_storage_write($owner, $values, $key = null, $snapshot = null) {
    global $wpdb;
    if (!iu_storage_owns_lock($owner) || !iu_kit_storage_enabled()) return false;
    $rows = array();
    $args = array();
    foreach ($values as $name => $value) {
        $rows[] = 'SELECT %s AS k, %s AS v';
        $args[] = $name;
        $args[] = maybe_serialize($value);
    }
    $source = implode(' UNION ALL ', $rows);
    $sql = "INSERT INTO $wpdb->options (option_name, option_value, autoload)
        SELECT vals.k, vals.v, 'no' FROM $wpdb->options AS lease
        CROSS JOIN ($source) AS vals
        INNER JOIN $wpdb->options AS settings ON settings.option_name = 'istodata_utilities_settings'
            AND settings.option_value = %s";
    $args[] = maybe_serialize(get_option('istodata_utilities_settings'));
    if ($key !== null) {
        $sql .= " INNER JOIN $wpdb->options AS job ON job.option_name = %s AND job.option_value = %s";
        $args[] = $key;
        $args[] = maybe_serialize($snapshot);
    }
    $sql .= " WHERE lease.option_name = 'iu_storage_worker_lock' AND lease.option_value = %s
        ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)";
    $args[] = $owner;
    $written = $wpdb->query($wpdb->prepare($sql, $args));
    if ($written === false) return false;
    iu_storage_forget_options(array_keys($values));
    if (!iu_storage_owns_lock($owner)) return false;
    // MySQL reports zero for an unchanged result in the same second.
    if (!$written) {
        if (!iu_storage_current('istodata_utilities_settings', get_option('istodata_utilities_settings'))) return false;
        if ($key !== null && !iu_storage_current($key, $snapshot)) return false;
        foreach ($values as $name => $value) {
            if (!iu_storage_current($name, is_scalar($value) ? (string) $value : $value)) return false;
        }
    }
    return true;
}

function iu_storage_forget_options($names) {
    // Old releases may have autoloaded these options. Don't evict the entire
    // site's autoload cache on each step of a non-autoloaded queue.
    $all = wp_cache_get('alloptions', 'options');
    $missing = wp_cache_get('notoptions', 'options');
    foreach ($names as $name) {
        wp_cache_delete($name, 'options');
        if (isset($all[$name])) wp_cache_delete('alloptions', 'options');
        if (isset($missing[$name])) wp_cache_delete('notoptions', 'options');
    }
}

function iu_storage_retire($owner, $key, $snapshot) {
    global $wpdb;
    if (!iu_storage_owns_lock($owner)) return false;
    $deleted = $wpdb->delete($wpdb->options, array('option_name'=>$key, 'option_value'=>maybe_serialize($snapshot)));
    if (!$deleted) return false;
    iu_storage_forget_options(array($key));
    if (!iu_storage_owns_lock($owner)) return false;
    if ($key === 'iu_storage_queue_status') {
        delete_transient('iu_queue_last_check');
        wp_clear_scheduled_hook('iu_storage_queue_continue');
    } elseif ($key === 'iu_storage_batch_progress') {
        delete_option('iu_storage_batch_directories');
        wp_clear_scheduled_hook('iu_storage_calculation_batch');
    }
    return true;
}

function iu_storage_publish($owner, $bytes, $key = null, $snapshot = null) {
    $values = iu_storage_measurements($bytes, iu_get_database_size());
    if (!iu_storage_write($owner, $values, $key, $snapshot)) return false;
    if ($key !== null && !iu_storage_retire($owner, $key, $snapshot)) return false;
    delete_option('iu_storage_used_backup');
    return true;
}

// Reject stale request-local option snapshots, including cached autoloaded
// queues observed before another worker completed or replaced a calculation.
function iu_storage_current($key, $snapshot) {
    global $wpdb;
    $stored = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM $wpdb->options WHERE option_name = %s", $key));
    return $snapshot === ($stored === null ? false : maybe_unserialize($stored));
}

function iu_storage_time($queue, $field) {
    if (isset($queue[$field . '_utc'])) return (int) $queue[$field . '_utc'];
    // Existing versions saved current_time('mysql') in the site's timezone.
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $queue[$field] ?? '', wp_timezone());
    return $date ? $date->getTimestamp() : 0;
}

function iu_storage_schedule($hook = 'iu_storage_queue_continue') {
    if (wp_next_scheduled($hook)) return true;
    wp_schedule_single_event(time() + 10, $hook);
    if (!wp_next_scheduled($hook)) {
        error_log('ISTODATA Kit: unable to schedule ' . $hook);
        return false;
    }
    return true;
}

function iu_storage_cancel_queue() {
    delete_option('iu_storage_queue_status');
    delete_transient('iu_queue_last_check');
    wp_clear_scheduled_hook('iu_storage_queue_continue');
}

function iu_storage_cancel_batches() {
    delete_option('iu_storage_batch_progress');
    delete_option('iu_storage_batch_directories');
    wp_clear_scheduled_hook('iu_storage_calculation_batch');
}

// Repair a missing event on cron execution (including upgrades), never on a CLI read.
function iu_storage_recover_schedule() {
    if (!iu_kit_storage_enabled()) return;
    $queue = get_option('iu_storage_queue_status');
    if (($queue['status'] ?? '') === 'pending') iu_storage_schedule();
    if ((get_option('iu_storage_batch_progress')['status'] ?? '') === 'processing') {
        iu_storage_schedule('iu_storage_calculation_batch');
    }
}

if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
    WP_CLI::add_hook('before_invoke:cron event run', function () {
        $runner = WP_CLI::get_runner();
        if (!empty($runner->assoc_args['due-now']) && count($runner->arguments) === 3) {
            iu_storage_recover_schedule();
        }
    });
}
add_action('update_option_istodata_utilities_settings', 'iu_storage_hosting_changed', 10, 2);
function iu_storage_hosting_changed($old, $new) {
    if (empty($old['hosting']['istodata_hosted']) === empty($new['hosting']['istodata_hosted'])) return;
    if (empty($new['hosting']['istodata_hosted'])) {
        wp_clear_scheduled_hook('iu_storage_queue_continue');
        wp_clear_scheduled_hook('iu_storage_calculation_batch');
    } else {
        iu_storage_recover_schedule();
    }
}

function iu_storage_directories() {
    return array(ABSPATH . 'wp-admin', ABSPATH . 'wp-content', ABSPATH . 'wp-includes');
}

// Respect the host's existing limit. Never alter limits for the caller.
function iu_storage_deadline($seconds) {
    $limit = (int) ini_get('max_execution_time');
    $now = microtime(true);
    if ($limit > 0) {
        return min($now + $seconds, ($_SERVER['REQUEST_TIME_FLOAT'] ?? $now) + max(1, $limit - 5));
    }
    return $now + $seconds;
}

class IU_Storage_Resume_Timeout extends RuntimeException {}

// Position is always the NEXT entry, including when a time or file limit
// falls exactly on the last file. The next pass then advances the directory.
function iu_storage_scan_step($directories, &$index, &$position, &$total, $limit, $seconds) {
    if (!isset($directories[$index])) return;
    $deadline = iu_storage_deadline($seconds);
    $directory = $directories[$index];
    if (is_dir($directory)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        $cursor = 0;
        foreach ($iterator as $file) {
            if (++$cursor <= $position) {
                if (microtime(true) >= $deadline) {
                    throw new IU_Storage_Resume_Timeout('Storage scan could not resume within the available time.');
                }
                continue;
            }
            $position = $cursor;
            if ($file->isFile()) {
                $total += $file->getSize();
                --$limit;
            }
            if (!$limit || microtime(true) >= $deadline) return;
        }
    }
    ++$index;
    $position = 0;
}

// A browser may pause between AJAX calls. Do not let a weekly job take over
// a live manual calculation, or an abandoned browser block future scans.
function iu_storage_manual_active() {
    $manual = get_option('iu_storage_manual_progress');
    return !iu_storage_current('iu_storage_manual_progress', $manual)
        || ($manual && ($manual['updated'] ?? 0) > time() - 300);
}

function iu_start_queue_storage_calculation() {
    if (!iu_kit_storage_enabled() || !($owner = iu_storage_lock())) return false;
    try {
        if (iu_storage_manual_active()) return false;
        iu_storage_cancel_batches();
        delete_transient('iu_queue_last_check');
        $cached = get_option('iu_storage_used', false);
        if ($cached !== false) update_option('iu_storage_used_backup', $cached);
        $now = current_time('mysql');
        $queue = array(
            'status'=>'pending', 'directories'=>iu_storage_directories(),
            'current_dir_index'=>0, 'current_dir_position'=>0, 'total_size'=>0,
            'started_at'=>$now, 'last_processed'=>$now,
            'started_at_utc'=>time(), 'last_processed_utc'=>time(), 'job_id'=>wp_generate_uuid4()
        );
        if (!update_option('iu_storage_queue_status', $queue, false)) return false;
        if (!iu_storage_schedule()) return false;
    } finally {
        iu_storage_unlock($owner);
    }
    // Explicit starts (activation, weekly, upload or admin) still get a first step.
    return iu_maybe_process_queue_batch();
}

function iu_storage_auto_step() {
    if (defined('WP_CLI') && WP_CLI) return;
    if (wp_doing_cron()) {
        iu_storage_recover_schedule();
        return;
    }
    iu_maybe_process_queue_batch();
}

foreach (array('wp_loaded','admin_init','wp_ajax_heartbeat','admin_head','wp_head','admin_footer','wp_ajax_nopriv_heartbeat') as $iu_storage_hook) {
    add_action($iu_storage_hook, 'iu_storage_auto_step');
}
unset($iu_storage_hook);
add_action('load-settings_page_istodata-utilities', 'iu_force_queue_check');
function iu_force_queue_check() {
    if (defined('WP_CLI') && WP_CLI) return;
    $queue = get_option('iu_storage_queue_status');
    if (($queue['status'] ?? '') === 'pending' && time() - iu_storage_time($queue, 'last_processed') > 60) {
        iu_process_queue_batch();
    }
}

add_action('iu_storage_queue_continue', 'iu_maybe_process_queue_batch');
function iu_maybe_process_queue_batch() {
    $queue = get_option('iu_storage_queue_status');
    if (($queue['status'] ?? '') !== 'pending' || !iu_kit_storage_enabled()) return;
    if (get_transient('iu_queue_last_check') && time() - iu_storage_time($queue, 'last_processed') < 30) {
        return iu_storage_schedule();
    }
    return iu_process_queue_batch();
}

function iu_process_queue_batch() {
    return iu_storage_run_batch(false);
}

function iu_process_storage_batch() {
    return iu_storage_run_batch(true);
}

function iu_storage_run_batch($legacy) {
    $key = $legacy ? 'iu_storage_batch_progress' : 'iu_storage_queue_status';
    $job = get_option($key);
    if (($job['status'] ?? '') !== ($legacy ? 'processing' : 'pending') || !iu_kit_storage_enabled()) return false;
    $hook = $legacy ? 'iu_storage_calculation_batch' : 'iu_storage_queue_continue';
    // Schedule before the scan so a timeout or busy worker cannot strand the job.
    $scheduled = iu_storage_schedule($hook);
    if (!($owner = iu_storage_lock())) return false;
    try {
        $snapshot = $job;
        if (!iu_storage_current($key, $snapshot) || iu_storage_manual_active()) return false;
        $directories = $legacy ? get_option('iu_storage_batch_directories') : $job['directories'];
        if (!$legacy) {
            // 3.0.4 wrote site-local dates. Recent progress matters even for
            // an old start, including on the very first post-upgrade request.
            $last = iu_storage_time($job, 'last_processed') ?: iu_storage_time($job, 'started_at');
            if (time() - $last > HOUR_IN_SECONDS) {
                if (iu_storage_retire($owner, $key, $snapshot)) delete_option('iu_storage_used_backup');
                return false;
            }
            set_transient('iu_queue_last_check', time(), 5);
        }
        if (!$directories || !is_array($directories)) {
            iu_storage_retire($owner, $key, $snapshot);
            return false;
        }
        // Pre-fix cursors pointed at an already counted file. A partial sum
        // can contain multiple duplicates, so rebuild it once on upgrade.
        if (empty($job['job_id'])) {
            $job['job_id'] = wp_generate_uuid4();
            $job['current_dir_index'] = $job['current_dir_position'] = $job['total_size'] = 0;
        }
        iu_storage_scan_step($directories, $job['current_dir_index'], $job['current_dir_position'],
            $job['total_size'], $legacy ? 1000 : 500, 45);
        unset($job['resume_timeouts']);
        if (!iu_storage_owns_lock($owner) || !iu_storage_current($key, $snapshot) || !iu_kit_storage_enabled()) return false;
        if ($job['current_dir_index'] >= count($directories)) {
            return iu_storage_publish($owner, $job['total_size'], $key, $snapshot);
        }
        if (!$legacy) {
            $job['started_at_utc'] = iu_storage_time($job, 'started_at');
            $job['last_processed'] = current_time('mysql');
            $job['last_processed_utc'] = time();
        }
        return iu_storage_write($owner, array($key=>$job), $key, $snapshot) && $scheduled;
    } catch (Exception $e) {
        if (iu_storage_owns_lock($owner) && iu_storage_current($key, $snapshot)) {
            // A busy frontend request may have almost no time left. Give a
            // fresh request a chance, but never retry the same cursor forever.
            if ($e instanceof IU_Storage_Resume_Timeout && ($snapshot['resume_timeouts'] ?? 0) < 2) {
                $retry = $snapshot;
                $retry['resume_timeouts'] = ($snapshot['resume_timeouts'] ?? 0) + 1;
                iu_storage_write($owner, array($key=>$retry), $key, $snapshot);
                return false;
            }
            iu_storage_retire($owner, $key, $snapshot);
        }
        error_log('ISTODATA Kit: storage scan failed, retaining last complete result. ' . $e->getMessage());
        return false;
    } finally {
        iu_storage_unlock($owner);
    }
}

function iu_storage_manual_step($index, $position, $total) {
    if (!iu_kit_storage_enabled() || !($owner = iu_storage_lock())) return false;
    try {
        $uid = get_current_user_id();
        $key = 'iu_storage_manual_progress';
        $old = get_option($key);
        if (!iu_storage_current($key, $old)) return false;
        if ($index || $position || $total) {
            if (($old['cursor'] ?? null) !== array($uid, $index, $position, $total) || !iu_storage_manual_active()) return false;
        } else {
            // An explicit new manual job supersedes both background paths.
            iu_storage_cancel_queue();
            iu_storage_cancel_batches();
            $old = array('job_id'=>wp_generate_uuid4(), 'updated'=>time(), 'cursor'=>array($uid, 0, 0, 0));
            if (!update_option($key, $old, false)) return false;
        }
        $directories = iu_storage_directories();
        iu_storage_scan_step($directories, $index, $position, $total, 1000, 50);
        if (!iu_storage_owns_lock($owner) || !iu_storage_current($key, $old)) return false;
        $completed = $index >= count($directories);
        if ($completed) {
            if (!iu_storage_publish($owner, $total, $key, $old)) return false;
        } else {
            $next = array('job_id'=>$old['job_id'], 'updated'=>time(), 'cursor'=>array($uid, $index, $position, $total));
            if (!iu_storage_write($owner, array($key=>$next), $key, $old)) return false;
        }
        return array(
            'dir_index'=>$index, 'dir_position'=>$position, 'total_size'=>$total,
            'formatted_size'=>iu_format_bytes($total), 'completed'=>$completed
        );
    } catch (Exception $e) {
        if ($old) iu_storage_retire($owner, $key, $old);
        return false;
    } finally {
        iu_storage_unlock($owner);
    }
}
