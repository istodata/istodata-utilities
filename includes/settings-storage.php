<?php
defined('ABSPATH') || exit;

// Preserve bookmarked action names and their original nonce scopes.
function iu_kit_storage_nonces() {
    return array(
        'recalc_storage' => 'iu_recalc_storage',
        'cleanup_storage' => 'iu_cleanup_storage',
        'trigger_queue' => 'iu_trigger_queue',
        'clear_update_cache' => 'iu_clear_cache',
        'direct_calc' => 'iu_direct_calc',
    );
}

function iu_kit_storage_url() {
    $url = iu_kit_url('host');
    return ($_GET['debug'] ?? '') === '1' ? add_query_arg('debug', '1', $url) : $url;
}

function iu_kit_storage_actions($allowed) {
    $actions = array_intersect_key(iu_kit_storage_nonces(), $_GET);
    if (!$actions && !isset($_GET['iu_storage_poll'])) {
        return;
    }
    if (!$allowed || !current_user_can('manage_options')) {
        wp_die('Δεν έχετε πρόσβαση στις ρυθμίσεις φιλοξενίας.', '', array('response' => 403));
    }
    if (isset($_GET['iu_storage_poll'])) {
        if (!is_string($_GET['iu_storage_poll']) || !wp_verify_nonce($_GET['iu_storage_poll'], 'iu_storage_poll')) {
            wp_send_json_error(null, 403);
        }
        if (!iu_kit_storage_enabled()) {
            wp_send_json_error(null, 403);
        }
        wp_send_json_success(iu_kit_storage_status(get_option('istodata_utilities_settings', array())));
    }
    $action = key($actions);
    if (count($actions) !== 1 || $_GET[$action] !== '1' || !is_string($_GET['_wpnonce'] ?? null)
        || !wp_verify_nonce($_GET['_wpnonce'], $actions[$action])) {
        wp_die('Ο σύνδεσμος ενέργειας δεν είναι έγκυρος. Ανανεώστε τη σελίδα.', '', array('response' => 403));
    }
    if ($action !== 'clear_update_cache' && !iu_kit_storage_enabled()) {
        wp_die('Η φιλοξενία είναι ανενεργή. Ανανεώστε τη σελίδα.', '', array('response' => 403));
    }
    switch ($action) {
        case 'recalc_storage':
            if (!iu_start_smart_storage_calculation()) $action = 'storage_incomplete';
            break;
        case 'cleanup_storage':
            $owner = iu_storage_lock();
            if (!$owner) wp_die('Υπολογισμός σε εξέλιξη. Δοκιμάστε ξανά.', '', array('response'=>409));
            try {
                iu_storage_cancel_queue();
                iu_storage_cancel_batches();
                delete_option('iu_storage_manual_progress');
                foreach (array('used', 'files', 'database', 'last_updated', 'queue_progress', 'used_backup') as $suffix) {
                    delete_option('iu_storage_' . $suffix);
                }
                wp_cache_flush();
            } finally {
                iu_storage_unlock($owner);
            }
            break;
        case 'trigger_queue':
            if (!iu_process_queue_batch()) $action = 'storage_incomplete';
            break;
        case 'clear_update_cache':
            delete_transient('iu_remote_version_' . md5(IU_GITHUB_API_URL));
            delete_site_transient('update_plugins');
            break;
        case 'direct_calc':
            if (!iu_direct_storage_calculation_safe()) $action = 'storage_incomplete';
            break;
    }
    wp_safe_redirect(add_query_arg('iu_storage_notice', $action, iu_kit_storage_url()) . '#storage');
    exit;
}

// Both the initial page and progress refresh use the same site-local measurements.
function iu_kit_storage_status($settings) {
    $data = iu_get_storage_breakdown();
    $limit = (float) ($settings['hosting']['storage_limit'] ?? 5);
    $bytes = $limit * GB_IN_BYTES;
    $used = $data['total'];
    $percent = $bytes > 0 ? 100 * $used / $bytes : 0;
    $queue = get_option('iu_storage_queue_status', array());
    $pending = ($queue['status'] ?? '') === 'pending';
    $updated = get_option('iu_storage_last_updated');
    $last = $queue['last_processed'] ?? '';
    $index = max(0, min(3, (int) ($queue['current_dir_index'] ?? 0)));
    $directories = array('wp-admin', 'wp-content', 'wp-includes', 'βάση δεδομένων');
    $detail = '';
    if ($pending) {
        $detail = 'Υπολογισμός σε εξέλιξη · ' . $directories[$index] . ' · Προσωρινό μέγεθος ' .
            iu_format_bytes($queue['total_size'] ?? 0);
        if (($_GET['debug'] ?? '') === '1' && $last) {
            $detail .= ' · Τελευταία επεξεργασία ' . mysql2date('d/m/Y H:i:s', $last);
        }
    }
    return array(
        'pending' => $pending,
        'stale' => $pending && $last && time() - iu_storage_time($queue, 'last_processed') > 600,
        'index' => $index,
        'percent' => min(100, max(0, $percent)),
        'summary' => $bytes > 0 ? iu_format_bytes($used) . ' από ' . number_format_i18n($limit, 1) .
            ' GB · ' . number_format_i18n($percent, 1) . '% του ορίου' : 'Δεν έχει οριστεί έγκυρο όριο χώρου.',
        'breakdown' => 'Αρχεία ' . iu_format_bytes($data['files_with_overhead']) . ' (+' . (int) $data['overhead_percent'] .
            '% επιβάρυνση) · Βάση δεδομένων ' . iu_format_bytes($data['database']) .
            ' · Διαθέσιμα ' . iu_format_bytes(max(0, $bytes - $used)),
        'updated' => $updated ? 'Τελευταία μέτρηση ' . mysql2date('d/m/Y H:i:s', $updated) : 'Εκκρεμεί μέτρηση.',
        'detail' => $detail,
    );
}

function iu_kit_storage_button($action, $label, $risk = '') {
    $url = add_query_arg(array($action => '1', '_wpnonce' => wp_create_nonce(iu_kit_storage_nonces()[$action])), iu_kit_storage_url());
    echo '<a class="button button-secondary" href="' . esc_url($url) . '"' .
        ($risk ? ' data-risk="' . esc_attr($risk) . '"' : '') . '>' . esc_html($label) . '</a>';
}

function iu_kit_storage($settings) {
    $state = iu_kit_storage_status($settings);
    $messages = array(
        'storage_incomplete' => 'Η εργασία δεν επιβεβαιώθηκε. Ελέγξτε την πρόοδο και τον προγραμματισμό του WordPress.',
        'recalc_storage' => 'Ζητήθηκε επανυπολογισμός χώρου.',
        'direct_calc' => 'Ζητήθηκε άμεσος υπολογισμός χώρου.',
        'cleanup_storage' => 'Έγινε εκκαθάριση μετρήσεων και object cache.',
        'trigger_queue' => 'Ζητήθηκε εκτέλεση βήματος ουράς.',
        'clear_update_cache' => 'Έγινε εκκαθάριση της cache ενημερώσεων.',
    );
    $notice = $_GET['iu_storage_notice'] ?? '';
    $poll = add_query_arg('iu_storage_poll', wp_create_nonce('iu_storage_poll'), iu_kit_storage_url());
    ?>
    <section id="storage" data-parent="istodata_hosted" data-poll="<?php echo esc_url($poll); ?>" data-pending="<?php echo (int) $state['pending']; ?>">
        <h3 id="storage-section">Χρήση αποθηκευτικού χώρου</h3>
        <?php if (is_string($notice) && isset($messages[$notice])): ?>
            <p role="status" class="chip"><?php echo esc_html($messages[$notice]); ?></p>
        <?php endif; ?>
        <p><strong data-stat="summary"><?php echo esc_html($state['summary']); ?></strong></p>
        <progress class="storage-progress-bar" max="100" value="<?php echo esc_attr($state['percent']); ?>" aria-label="Χρήση χώρου"></progress>
        <p class="hint" data-stat="breakdown"><?php echo esc_html($state['breakdown']); ?></p>
        <p class="hint" data-stat="updated"><?php echo esc_html($state['updated']); ?></p>
        <div id="iu-queue" <?php if (!$state['pending']) echo 'hidden'; ?>>
            <p data-stat="detail" role="status"><?php echo esc_html($state['detail']); ?></p>
            <progress max="3" value="<?php echo (int) $state['index']; ?>" aria-label="Ολοκληρωμένοι κατάλογοι"></progress>
        </div>
        <p class="hint">Ο χώρος υπολογίζεται αυτόματα κάθε εβδομάδα.</p>
        <p><?php iu_kit_storage_button('recalc_storage', 'Επανυπολογισμός χώρου'); ?></p>
        <div id="iu-stale" <?php if (!$state['stale']) echo 'hidden'; ?>>
            <p>Ο υπολογισμός δεν έχει προχωρήσει για πάνω από 10 λεπτά. Μπορείτε να τον ξεκινήσετε ξανά σε παρτίδες.</p>
            <button type="button" class="button" id="iu-manual-calc" data-nonce="<?php echo esc_attr(wp_create_nonce('iu_manual_batch')); ?>">
                Υπολογισμός σε παρτίδες
            </button>
        </div>
        <div id="iu-calc-progress" hidden>
            <progress id="iu-progress-bar" max="3" value="0" aria-label="Πρόοδος υπολογισμού σε παρτίδες"></progress>
        </div>
        <p id="iu-progress-text" role="status"></p>
        <button type="button" class="button" id="iu-storage-retry" hidden>Ανανέωση κατάστασης</button>
        <?php if (($_GET['debug'] ?? '') === '1'): ?>
            <h4>Διαγνωστικά</h4>
            <div class="choices">
                <span id="iu-queue-step" <?php if (!$state['pending']) echo 'hidden'; ?>>
                    <?php iu_kit_storage_button('trigger_queue', 'Εκτέλεση βήματος ουράς'); ?>
                </span>
                <?php
                iu_kit_storage_button('direct_calc', 'Άμεσος υπολογισμός');
                iu_kit_storage_button('cleanup_storage', 'Εκκαθάριση μετρήσεων και object cache',
                    'Θα διαγραφούν οι μετρήσεις και η ουρά υπολογισμού. Θα εκκαθαριστεί επίσης η object cache.');
                iu_kit_storage_button('clear_update_cache', 'Εκκαθάριση cache ενημερώσεων',
                    'Θα εκκαθαριστούν τα αποθηκευμένα αποτελέσματα ελέγχου ενημερώσεων προσθέτων.');
                ?>
            </div>
        <?php endif; ?>
    </section>
    <?php
}

