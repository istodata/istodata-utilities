<?php
defined('ABSPATH') || exit;

final class IU_Outgoing_Email_Control {
    const OPTION = 'iu_outgoing_email_control';
    const PREFIX = '[REDIRECTED] ';

    private static $active = false;

    public static function boot() {
        add_action('admin_post_iu_outgoing_email', array(__CLASS__, 'save'));
        add_action('switch_blog', array(__CLASS__, 'refresh'));
        foreach (array('updated_option', 'added_option', 'deleted_option') as $hook) {
            add_action($hook, array(__CLASS__, 'option_changed'));
        }
        self::refresh();
    }

    public static function option_changed($key) {
        if ($key === self::OPTION || $key === 'home' || $key === 'siteurl') {
            self::refresh();
        }
    }

    private static function hostname() {
        // Use the configured home (including WP_HOME), never an untrusted request Host.
        $host = wp_parse_url(get_option('home'), PHP_URL_HOST);
        return is_string($host) ? strtolower(rtrim($host, '.')) : '';
    }

    private static function host_key() {
        $host = self::hostname();
        return $host === '' ? '' : hash('sha256', $host);
    }

    public static function refresh() {
        $saved = self::settings();
        $active = $saved && ($saved['mode'] ?? '') !== 'disabled';
        if ($active && (empty($saved['host']) || $saved['host'] !== self::host_key())) {
            // Invalidate permanently, even if a later request returns to the original host.
            $active = false;
            delete_option(self::OPTION);
        }
        if ($active === self::$active) {
            return;
        }
        self::$active = $active;
        $toggle = $active ? 'add_filter' : 'remove_filter';
        $toggle('wp_mail', array(__CLASS__, 'prepare'), PHP_INT_MIN);
        $toggle('wp_mail', array(__CLASS__, 'rewrite'), PHP_INT_MAX);
        foreach (array(PHP_INT_MIN, PHP_INT_MAX) as $priority) {
            $toggle('pre_wp_mail', array(__CLASS__, 'block'), $priority);
        }
        $toggle('phpmailer_init', array(__CLASS__, 'enforce'), PHP_INT_MAX);
        $toggle('admin_notices', array(__CLASS__, 'notice'), 10);
        $toggle('network_admin_notices', array(__CLASS__, 'notice'), 10);
    }

    private static function valid($email) {
        return is_string($email) && strlen($email) <= 254
            && preg_match('/\A[^@\s,;<>]{1,64}@[a-z0-9.-]+\z/i', $email)
            && filter_var($email, FILTER_VALIDATE_EMAIL) && is_email($email);
    }

    private static function settings() {
        $saved = get_option(self::OPTION, array());
        return is_array($saved) ? $saved : array();
    }

    private static function state() {
        if (!self::$active) {
            return array('', 'disabled');
        }
        $saved = self::settings();
        $address = $saved['email'] ?? '';
        $expires = $saved['expires'] ?? 0;
        $mode = $saved['mode'] ?? 'block';
        if ($mode === 'block') {
            return array('', 'block');
        }
        if ($mode !== 'redirect' || !self::valid($address) || !is_int($expires) || $expires <= 0
            || $expires > time() + DAY_IN_SECONDS) {
            return array('', 'invalid');
        }
        if ($expires <= time()) {
            return array('', 'expired');
        }
        return array($address, 'redirect');
    }

    public static function prepare($args) {
        // Run after other callbacks already registered at the same maximum priority.
        foreach (array('wp_mail' => 'rewrite', 'pre_wp_mail' => 'block', 'phpmailer_init' => 'enforce') as $hook => $method) {
            $callback = array(__CLASS__, $method);
            remove_filter($hook, $callback, PHP_INT_MAX);
            add_filter($hook, $callback, PHP_INT_MAX);
        }
        return self::rewrite($args);
    }

    private static function protected_header($name) {
        return in_array(strtolower(trim($name)), array(
            'to', 'cc', 'bcc', 'reply-to', 'resent-to', 'resent-cc', 'resent-bcc', 'resent-reply-to',
        ), true);
    }

    public static function rewrite($args) {
        list($address) = self::state();
        $args['to'] = $address === '' ? array() : array($address);
        $headers = array();
        $original = $args['headers'] ?? '';
        foreach ((array) $original as $key => $header) {
            if (is_string($key) && self::protected_header($key)) {
                continue;
            }
            if (!is_string($header)) {
                continue;
            }
            foreach (preg_split('/\r\n|\r|\n/', $header) as $line) {
                // Preserve WordPress multipart boundary lines. Drop recipient continuations.
                if (strpos($line, ':') === false) {
                    if (preg_match('/^\s*boundary=/i', $line)) {
                        $headers[] = $line;
                    }
                } elseif (!self::protected_header(explode(':', $line, 2)[0])) {
                    $headers[] = $line;
                }
            }
        }
        if ($address !== '') {
            $headers[] = 'Reply-To: ' . $address;
            if (strpos($args['subject'], self::PREFIX) !== 0) {
                $args['subject'] = self::PREFIX . $args['subject'];
            }
        }
        $args['headers'] = is_array($original) ? $headers : implode("\r\n", $headers);
        return $args;
    }

    public static function block($result) {
        return self::state()[0] === '' ? true : $result;
    }

    public static function enforce($mailer) {
        list($address) = self::state();
        $mailer->clearAllRecipients();
        $mailer->clearReplyTos();
        $custom = $mailer->getCustomHeaders();
        $mailer->clearCustomHeaders();
        foreach ($custom as $header) {
            if (!self::protected_header($header[0]) && !preg_match('/[\r\n]/', $header[0] . $header[1])) {
                $mailer->addCustomHeader($header[0], $header[1]);
            }
        }
        if ($address !== '') {
            $mailer->addAddress($address);
            $mailer->addReplyTo($address);
        }
    }

    private static function url() {
        return admin_url('options-general.php?page=istodata-utilities&tab=mail#iu-outgoing-email');
    }

    public static function save() {
        if (!current_user_can('manage_options')) {
            wp_die('Δεν έχετε πρόσβαση σε αυτή τη ρύθμιση.', '', array('response' => 403));
        }
        $key = self::host_key();
        check_admin_referer('iu_outgoing_email_' . $key, 'iu_mail_nonce');
        $mode = $_POST['mode'] ?? '';
        $expected = array();
        if ($mode === 'disabled') {
            delete_option(self::OPTION);
        } else {
            if (!$key || !in_array($mode, array('block', 'redirect'), true) || ($_POST['confirm'] ?? '') !== '1') {
                wp_die('Απαιτείται ρητή επιβεβαίωση για την ενεργοποίηση του ελέγχου email.', '', array('response' => 400));
            }
            $redirect = $mode === 'redirect';
            $email = $redirect ? wp_unslash($_POST['email'] ?? '') : (self::settings()['email'] ?? '');
            $expected = array(
                'mode' => $mode,
                'email' => self::valid($email) ? $email : '',
                'host' => $key,
                'expires' => $redirect ? time() + DAY_IN_SECONDS : 0,
            );
            update_option(self::OPTION, $expected, false);
        }
        if (self::settings() !== $expected) {
            wp_die('Η ρύθμιση email δεν αποθηκεύτηκε. Ελέγξτε την τρέχουσα κατάσταση πριν συνεχίσετε.', '', array('response' => 500));
        }
        require_once __DIR__ . '/settings-page.php';
        wp_safe_redirect(iu_kit_destination('mail', 'mail'));
        exit;
    }

    public static function effective_mode() {
        return self::state()[1];
    }

    private static function status() {
        list($address, $state) = self::state();
        if ($address !== '') {
            return 'Ανακατεύθυνση email — Αποστολές και απαντήσεις προς ' . $address
                . ' έως ' . wp_date('d/m/Y H:i T', self::settings()['expires']) . '. Μετά τη λήξη οι αποστολές αποκλείονται.';
        }
        $reasons = array(
            'invalid' => 'Η διεύθυνση ή η ρύθμιση ανακατεύθυνσης δεν είναι έγκυρη.',
            'expired' => 'Η ανακατεύθυνση έληξε.',
            'block' => 'Οι αποστολές μέσω wp_mail() αποκλείονται.',
        );
        return 'Αποκλεισμός email — ' . $reasons[$state];
    }

    public static function notice() {
        if (!self::$active || !current_user_can('manage_options')) {
            return;
        }
        $state = self::state()[1];
        $style = $state === 'redirect' ? 'info' : ($state === 'block' ? 'warning' : 'error');
        ?>
        <div class="notice notice-<?php echo esc_attr($style); ?>"><p>
            <strong>ISTODATA Kit · Εξερχόμενα email</strong> — <?php echo esc_html(self::status()); ?>
            <a href="<?php echo esc_url(self::url()); ?>">Ρυθμίσεις</a>
        </p></div>
        <?php
    }

    public static function render() {
        if (!current_user_can('manage_options')) {
            return;
        }
        list($address, $state) = self::state();
        $redirect = $address !== '';
        $tone = $state === 'block' ? ' warn' : (in_array($state, array('expired', 'invalid'), true) ? ' bad' : '');
        $email = self::settings()['email'] ?? '';
        ?>
        <div id="iu-outgoing-email">
            <div class="action"><h2>Έλεγχος εξερχόμενων email</h2></div>
            <div class="iu-banner<?php echo esc_attr($tone); ?>">
                <strong>Τρέχουσα κατάσταση</strong>
                <?php echo esc_html(self::$active ? self::status() : 'Χωρίς παρέμβαση του Kit. Το WordPress μπορεί να στείλει email.'); ?>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('iu_outgoing_email_' . self::host_key(), 'iu_mail_nonce', false); ?>
                <input type="hidden" name="action" value="iu_outgoing_email">
                <div class="panel mail">
                    <section>
                        <fieldset id="mode">
                            <legend>Αποστολή μέσω WordPress</legend>
                            <label class="choice"><input type="radio" name="mode" value="disabled" <?php checked(!self::$active); ?>> Χωρίς παρέμβαση του Kit</label>
                            <label class="choice"><input type="radio" name="mode" value="block" <?php checked(self::$active && !$redirect); ?>> Αποκλεισμός μέχρι να αλλάξω τη ρύθμιση</label>
                            <label class="choice"><input type="radio" name="mode" value="redirect" <?php checked($redirect); ?>> Ανακατεύθυνση για 24 ώρες, μετά αποκλεισμός</label>
                        </fieldset>
                        <div id="recipient" class="indent">
                            <label for="iu-mail-address"><b>Παραλήπτης ανακατεύθυνσης</b></label>
                            <input id="iu-mail-address" type="text" inputmode="email" name="email" autocomplete="off" aria-describedby="iu-mail-help iu-mail-fallback" value="<?php echo esc_attr(self::valid($email) ? $email : ''); ?>">
                            <p id="iu-mail-help" class="hint">Όλα τα μηνύματα και οι απαντήσεις θα σταλούν σε μία διεύθυνση. Αφαιρούνται οι παραλήπτες CC και BCC. Κάθε αποθήκευση ξεκινά νέο 24ωρο.</p>
                            <?php if ($redirect): ?>
                                <p class="hint">Για νέο 24ωρο με τον ίδιο παραλήπτη, επιβεβαιώστε και αποθηκεύστε ξανά.</p>
                            <?php endif; ?>
                            <p id="iu-mail-fallback" class="red" role="status">Κενή ή μη έγκυρη διεύθυνση οδηγεί σε αποκλεισμό.</p>
                        </div>
                        <p class="hint"><span id="iu-mail-block-help" data-active="<?php echo self::$active && !$redirect ? '1' : '0'; ?>">Αποκλεισμός · Το wp_mail() επιστρέφει επιτυχία χωρίς αποστολή.</span> Οι απευθείας αποστολές μέσω εξωτερικών API δεν καλύπτονται. Η αλλαγή hostname ακυρώνει τη ρύθμιση.</p>
                    </section>
                    <section id="iu-mail-warning">
                        <h3>Επιβεβαίωση</h3>
                        <label class="choice confirm"><input type="checkbox" name="confirm" value="1" autocomplete="off">
                            <span>Επιβεβαιώνω ότι στο <b><?php echo esc_html(self::hostname()); ?></b> οι αρχικοί παραλήπτες δεν θα λαμβάνουν email μέσω WordPress, ακόμη και για παραγγελίες και επαναφορά κωδικού. <span id="iu-mail-target">Η ανακατεύθυνση στέλνει όλα τα μηνύματα και τα συνημμένα στη διεύθυνση που συμπλήρωσα.</span></span>
                        </label>
                    </section>
                </div>
                <?php iu_kit_save_bar('Αποθήκευση ρύθμισης email', 'iu_mail_submit'); ?>
            </form>
        </div>
        <?php
    }
}
