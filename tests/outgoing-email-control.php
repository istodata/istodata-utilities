<?php
use IU_Outgoing_Email_Control as Guard;
// php tests/outgoing-email-control.php — no WordPress install, network or mail transport.
define('ABSPATH', __DIR__);
define('DAY_IN_SECONDS', 86400);
$checks = $writes = 0;
$admin = $staff = $nonce = true;
$host = 'dev.istodata.com';
$saved = array();
$hooks = array();
function check($condition, $label) {
    if (!$condition) {
        throw new RuntimeException($label);
    }
    $GLOBALS['checks']++;
}
function add_filter($hook, $fn, $priority = 10) { $GLOBALS['hooks'][$hook][$priority] = $fn; }
function add_action(...$args) { add_filter(...$args); }
function remove_filter($hook, $fn, $priority) { unset($GLOBALS['hooks'][$hook][$priority]); }

function wp_parse_url($url, $part) { return parse_url($url, $part); }
function get_option($key, $default = false) {
    if ($key === 'home') { return 'https://' . $GLOBALS['host'] . ':443/path'; }
    if ($key === Guard::OPTION && $GLOBALS['saved']) { return $GLOBALS['saved']; }
    return $GLOBALS['existing'][$key] ?? $default;
}
function is_email($value) { return filter_var($value, FILTER_VALIDATE_EMAIL); }
function current_user_can($cap) { return $cap === 'manage_options' && $GLOBALS['admin']; }
function iu_is_istodata_user() { return $GLOBALS['staff']; }
function wp_die(...$args) { throw new RuntimeException('denied'); }
function check_admin_referer($action, $field) {
    check($field === 'iu_mail_nonce' && $action === 'iu_outgoing_email_' . hash('sha256', strtolower(rtrim($GLOBALS['host'], '.'))), 'nonce scope');
    if (!$GLOBALS['nonce']) { wp_die(); }
}
function wp_unslash($value) { return $value; }
function update_option($key, $value, $autoload) {
    check($key === 'iu_outgoing_email_control' && !$autoload, 'isolated non-autoload option');
    $GLOBALS['saved'] = $value;
    $GLOBALS['writes']++;
    Guard::option_changed($key);
}
function delete_option($key) {
    check($key === Guard::OPTION, 'only deletes own option');
    $GLOBALS['saved'] = array();
    Guard::option_changed($key);
}
function is_plugin_active($plugin) { return false; }
function add_query_arg($key,$value,$url) { return $url . '&' . $key . '=' . $value; }
function admin_url($url) { return $url; }
function wp_safe_redirect($url) { throw new RuntimeException('saved'); }
function esc_html($s) { return htmlspecialchars($s); }
function esc_attr($s) { return htmlspecialchars($s); }
function esc_url($s) { return $s; }
function wp_date($format, $time) { return gmdate($format, $time); }
function wp_nonce_field(...$args) {}
function checked($value) { if ($value) { echo 'checked'; } }
function submit_button(...$args) {}
require dirname(__DIR__) . '/includes/settings-page.php';
require dirname(__DIR__) . '/includes/outgoing-email-control.php';

// Upgrade from 2.24.15 with existing Kit settings and no mail control option.
$existing = array('istodata_utilities_settings' => array('mode' => 'block', 'email' => 'qa@istodata.com'));
$before = $existing;
Guard::boot();
function submit_mode($mode, $email, $expect = 'saved', $confirm = '1') {
    $_POST = compact('mode', 'email', 'confirm');
    try {
        Guard::save();
        throw new LogicException('Expected a redirect or an explicit denial');
    } catch (RuntimeException $error) {
        check($error->getMessage() === $expect, 'save ' . $expect);
    }
}
function display_guard() {
    ob_start();
    Guard::notice();
    Guard::render();
    return ob_get_clean();
}
function disabled() {
    foreach (array('wp_mail','pre_wp_mail','phpmailer_init','admin_notices','network_admin_notices') as $hook) {
        check(empty($GLOBALS['hooks'][$hook]), 'no ' . $hook);
    }
    ob_start();
    Guard::notice();
    check(ob_get_clean() === '', 'silent');
    check(strpos(display_guard(), 'value="disabled" checked') !== false, 'disabled selected');
}
disabled();
check(strpos(display_guard(), 'Τρέχουσα κατάσταση') !== false && strpos(display_guard(), 'Αφαιρούνται οι παραλήπτες CC και BCC.') !== false, 'Current status and recipient guidance');
check(strpos(display_guard(), 'Κενή ή μη έγκυρη διεύθυνση οδηγεί σε αποκλεισμό.') !== false, 'Warning available without JavaScript');
check(strpos(display_guard(), 'id="iu-mail-block-help" data-active="0"') !== false, 'Inactive block hint');
check($writes === 0 && $existing === $before && get_option(Guard::OPTION, null) === null, 'upgrade leaves mail opt-in absent and existing settings intact');
foreach (array('block', 'redirect') as $mode) {
    submit_mode($mode, '', 'denied', '');
    disabled();
}
submit_mode('unexpected', '', 'denied');
disabled();
submit_mode('block', '');
foreach (array('wp_mail', 'pre_wp_mail') as $hook) {
    check(isset($hooks[$hook][PHP_INT_MIN], $hooks[$hook][PHP_INT_MAX]), $hook);
}
check(isset($hooks['phpmailer_init'][PHP_INT_MAX]), 'late enforcement');
check(Guard::block(null) === true && Guard::block(false) === true, 'block short circuit');
check(strpos(display_guard(), 'Αποκλεισμός email') !== false, 'active status');
check(strpos(display_guard(), 'iu-banner warn') !== false, 'Block status inside Email panel');
check(strpos(display_guard(), 'id="iu-mail-block-help" data-active="1"') !== false, 'Saved block keeps its explanation');
submit_mode('disabled', '', 'saved', '');
disabled();
$writes = 0;
$address = 'qa+kit@sub.example.org';
$staff = false;
foreach (array('admin', 'nonce') as $permission) {
    $$permission = false;
    submit_mode('redirect', $address, 'denied');
    if (!$admin) {
        check(strpos(display_guard(), '<form') === false, 'no controls');
    }
    $$permission = true;
}
check(!$writes, 'denied requests cannot write');
submit_mode('redirect', $address);
$grant = $saved;
check($grant['expires'] >= time() + DAY_IN_SECONDS - 2 && $grant['expires'] <= time() + DAY_IN_SECONDS, '24 hours');
check(Guard::block(null) === null && Guard::block(false) === false, 'preserve other preemptions');
check(strpos(display_guard(), 'Ανακατεύθυνση email') !== false && strpos(display_guard(), $address) !== false, 'redirect shown');
check(strpos(display_guard(), 'Για νέο 24ωρο με τον ίδιο παραλήπτη') !== false, 'Renewal without editing recipient');
check(strpos(display_guard(), 'id="iu-mail-block-help" data-active="0"') !== false, 'Redirect is not an active block');
check($writes === 1, 'reading cannot renew');
submit_mode('block', '', 'denied', '');
check($saved === $grant, 'missing confirmation preserves the active mode');
$admin = false;
submit_mode('disabled', '', 'denied', '');
check($saved === $grant && strpos(display_guard(), '<form') === false, 'only managers can disable');
$admin = true;
check(strpos(display_guard(), '<form') !== false && strpos(display_guard(), 'Μόνο για ISTODATA') === false, 'client can manage email');
submit_mode('disabled', '', 'saved', '');
disabled();
submit_mode('redirect', $address);
$fields = array('to' => array('a@example.invalid','b@example.invalid'), 'subject' => 'receipt',
    'message' => 'body', 'attachments' => array('file'), 'embeds' => array('image'));
$unsafe = "To: a@example.invalid\r\nCc: Last, First <b@example.invalid>,\n c@example.invalid\r bCc : d@example.invalid\nReply-TO: e@example.invalid\nResent-To: f@example.invalid";
$safe = array('From: Sender <sender@example.org>', 'Content-Type: text/html', 'X-Example: test');
foreach (array($unsafe . "\n" . implode("\n", $safe), array_merge(array($unsafe), $safe)) as $headers) {
    $in = $fields + compact('headers');
    $out = Guard::prepare($in);
    check($out['to'] === array($address) && $out['subject'] === '[REDIRECTED] receipt', 'rewrite');
    $expected = array_merge($safe, array('Reply-To: ' . $address));
    check($out['headers'] === (is_array($headers) ? $expected : implode("\r\n", $expected)), 'replace recipient headers');
    check(Guard::rewrite($out) === $out, 'idempotent');
    foreach (array('message','attachments','embeds') as $field) {
        check($out[$field] === $in[$field], 'preserve ' . $field);
    }
}
foreach (array('block','redirect') as $mode) {
    submit_mode($mode, $address);
    $host = 'DEV.istodata.com.';
    Guard::refresh();
    check(!empty($hooks['wp_mail']), 'normalized hostname');
    check($saved['host'] === hash('sha256','dev.istodata.com'), 'hash');
    check(strpos(serialize($saved), 'dev.istodata.com') === false, 'no literal home hostname');
    $host = 'clone.istodata.com';
    Guard::option_changed('home');
    disabled();
    check(!$saved, 'revoked');
    $host = 'dev.istodata.com';
    Guard::refresh();
    disabled();
}
$saved = $grant;
Guard::refresh();
foreach (array('expires' => time(), 'mode' => 'unexpected') as $key => $value) {
    $saved = array($key => $value) + $grant;
    check(Guard::block(null) === true, 'invalid ' . $key);
}
foreach (array('expires'=>time()+90000, 'email'=>array()) as $key=>$value) {
    $saved = array($key=>$value)+$grant;
    check(Guard::block(null) === true, 'corrupt option');
}
$mailer = new class {
    public $to, $reply, $headers;
    function clearAllRecipients() { $this->to = array(); }
    function clearReplyTos() { $this->reply = array(); }
    function getCustomHeaders() { return $this->headers; }
    function clearCustomHeaders() { $this->headers = array(); }
    function addCustomHeader($name, $value) { $this->headers[] = array($name, $value); }
    function addAddress($value) { $this->to[] = $value; }
    function addReplyTo($value) { $this->reply[] = $value; }
};
foreach (array('a@example.org', 'a@sub.istodata.com', 'qa+kit@ISTODATA.com', 'a@my-site.example.co.uk') as $valid) {
    submit_mode('redirect', $valid);
    check(Guard::prepare($fields)['to'] === array($valid), 'single recipient across domains');
    $mailer->to = $mailer->reply = $fields['to'];
    $mailer->headers = array(array('Bcc','other@example.org'), array('X-Test','ok'));
    Guard::enforce($mailer);
    check($mailer->to === array($valid) && $mailer->reply === array($valid), 'final address and reply-to');
    check($mailer->headers === array(array('X-Test','ok')), 'no hidden copies');
}
foreach (array('', 'invalid', 'a@localhost', 'a@bad..example', 'a@-invalid.example', 'a@example.org;b@example.org',
    'a@istodata.com,b@istodata.com', "a@istodata.com\r\nBcc: b@example.org", 'a..b@istodata.com', array($address)) as $bad) {
    $saved = array('email'=>$bad) + $grant;
    check(Guard::block(null) === true, 'runtime validation');
    submit_mode('redirect', $bad);
    check($saved['email'] === '' && Guard::block(null) === true, 'save validation');
    check(strpos(display_guard(), 'Αποκλεισμός email') !== false, 'effective fail-safe');
}
$saved = $grant;
submit_mode('block', '');
check($saved['email'] === $address && !$saved['expires'] && Guard::block(null) === true, 'disable redirect');
$out = Guard::rewrite($fields + array('headers' => $unsafe));
check(!$out['to'] && !$out['headers'], 'no original recipients on Block');
foreach (array(null, 'bad', new stdClass(), array(), array('host'=>'')+$grant) as $saved) {
    Guard::refresh();
    disabled();
}
echo "PASS $checks checks\n";
