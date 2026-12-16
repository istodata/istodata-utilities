<?php
defined('ABSPATH') || exit;

final class IU_Outgoing_Email_Control {
    const OPTION = 'iu_outgoing_email_control';
    const PREFIX = '[REDIRECTED] ';

    private static $active = false;

    public static function boot() {
        add_action('iu_wordpress_before_settings', array(__CLASS__, 'render'));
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
            && preg_match('/\A[^@\s,;<>]{1,64}@istodata\.com\z/i', $email)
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
        return admin_url('options-general.php?page=istodata-utilities&tab=optimizations#iu-outgoing-email');
    }

    public static function save() {
        if (!current_user_can('manage_options') || !iu_is_istodata_user()) {
            wp_die('Δεν έχετε πρόσβαση σε αυτή τη ρύθμιση.', '', array('response' => 403));
        }
        $key = self::host_key();
        check_admin_referer('iu_outgoing_email_' . $key, 'iu_mail_nonce');
        $mode = $_POST['mode'] ?? '';
        if ($mode === 'disabled') {
            delete_option(self::OPTION);
        } else {
            if (!$key || !in_array($mode, array('block', 'redirect'), true) || ($_POST['confirm'] ?? '') !== '1') {
                wp_die('Απαιτείται ρητή επιβεβαίωση για την ενεργοποίηση του ελέγχου email.', '', array('response' => 400));
            }
            $redirect = $mode === 'redirect';
            $email = $redirect ? wp_unslash($_POST['email'] ?? '') : (self::settings()['email'] ?? '');
            update_option(self::OPTION, array(
                'mode' => $mode,
                'email' => self::valid($email) ? $email : '',
                'host' => $key,
                'expires' => $redirect ? time() + DAY_IN_SECONDS : 0,
            ), false);
        }
        wp_safe_redirect(self::url());
        exit;
    }

    private static function status() {
        list($address, $state) = self::state();
        if ($address !== '') {
            return 'Redirect Emails — Αποστολές και απαντήσεις προς ' . $address
                . ' έως ' . wp_date('d/m/Y H:i T', self::settings()['expires']) . '. Μετά τη λήξη ισχύει Block Emails.';
        }
        $reasons = array(
            'invalid' => 'Η διεύθυνση ή η ρύθμιση ανακατεύθυνσης δεν είναι έγκυρη.',
            'expired' => 'Η ανακατεύθυνση έληξε.',
            'block' => 'Οι αποστολές μέσω wp_mail() αποκλείονται.',
        );
        return 'Block Emails — ' . $reasons[$state];
    }

    public static function notice() {
        if (!self::$active || !current_user_can('manage_options')) {
            return;
        }
        $state = self::state()[1];
        $style = $state === 'redirect' ? 'info' : ($state === 'block' ? 'warning' : 'error');
        ?>
        <div class="notice notice-<?php echo esc_attr($style); ?>"><p>
            <strong>ISTODATA Kit · Outgoing Email Control</strong> — <?php echo esc_html(self::status()); ?>
            <?php if (iu_is_istodata_user()): ?><a href="<?php echo esc_url(self::url()); ?>">Ρυθμίσεις</a><?php endif; ?>
        </p></div>
        <?php
    }

    public static function render() {
        if (!current_user_can('manage_options') || !iu_is_istodata_user()) {
            return;
        }
        $redirect = self::state()[0] !== '';
        $email = self::settings()['email'] ?? '';
        ?>
        <div class="istodata-tab-content" id="iu-outgoing-email">
            <h2>Outgoing Email Control</h2>
            <?php if (self::$active): ?>
                <p><strong><?php echo esc_html(self::status()); ?></strong></p>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('iu_outgoing_email_' . self::host_key(), 'iu_mail_nonce', false); ?>
                <input type="hidden" name="action" value="iu_outgoing_email">
                <fieldset>
                    <legend class="screen-reader-text">Τρόπος λειτουργίας</legend>
                    <label><input type="radio" name="mode" value="disabled" <?php checked(!self::$active); ?>> Disabled (προεπιλογή)</label><br>
                    <label><input type="radio" name="mode" value="block" <?php checked(self::$active && !$redirect); ?>> Block Emails μέχρι να το απενεργοποιήσω</label><br>
                    <label><input type="radio" name="mode" value="redirect" <?php checked($redirect); ?>> Redirect Emails για 24 ώρες και μετά Block Emails</label>
                </fieldset>
                <p><label>Εσωτερική διεύθυνση
                    <input type="text" class="regular-text" name="email" autocomplete="off" value="<?php echo esc_attr(self::valid($email) ? $email : ''); ?>">
                </label></p>
                <p class="description">Μία διεύθυνση @istodata.com αντικαθιστά τους παραλήπτες To, CC, BCC και το Reply-To. Κενή ή μη έγκυρη διεύθυνση ενεργοποιεί το Block Emails. Η αποθήκευση του Redirect ξεκινά νέο 24ωρο.</p>
                <p class="description">Το Block επιστρέφει επιτυχία στο wp_mail() χωρίς αποστολή. Οι απευθείας κλήσεις σε εξωτερικά email APIs δεν καλύπτονται.</p>
                <p id="iu-mail-warning">
                    <label><input type="checkbox" name="confirm" value="1" autocomplete="off">
                        Επιβεβαιώνω ότι στο <?php echo esc_html(self::hostname()); ?> οι πραγματικοί παραλήπτες δεν θα λαμβάνουν email μέσω WordPress, ακόμη και για παραγγελίες και επαναφορά κωδικού. Στο Redirect το περιεχόμενο και τα συνημμένα θα σταλούν στην εσωτερική διεύθυνση.
                    </label>
                </p>
                <?php submit_button('Αποθήκευση ρύθμισης email', 'secondary', 'iu_mail_submit'); ?>
            </form>
            <script>
            (() => {
                const form = document.querySelector('#iu-outgoing-email form');
                const { mode, email, confirm } = form.elements;
                const sync = () => {
                    email.disabled = mode.value !== 'redirect';
                    confirm.checked = false;
                    confirm.required = mode.value !== 'disabled';
                    document.getElementById('iu-mail-warning').hidden = !confirm.required;
                };
                form.addEventListener('change', event => {
                    if (event.target.name === 'mode') sync();
                });
                email.addEventListener('input', () => { confirm.checked = false; });
                sync();
            })();
            </script>
        </div>
        <?php
    }
}
