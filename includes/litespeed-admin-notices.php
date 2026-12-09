<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_footer', function () {
    if (!is_callable(array('LiteSpeed\\Error', 'msg'))) {
        return;
    }

    // Match the localized setup notice by its exact text. LiteSpeed also uses it in inline settings callouts.
    $message = html_entity_decode(wp_strip_all_tags(\LiteSpeed\Error::msg('qc_setup_required')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (trim($message) === '') {
        return;
    }

    $script = <<<'JS'
(function (message) {
    const normalize = function (text) { return text.replace(/\s+/g, ' ').trim(); };
    document.querySelectorAll('.litespeed_icon.notice.notice-error.is-dismissible > p').forEach(function (paragraph) {
        if (normalize(paragraph.textContent) === normalize(message) && paragraph.querySelector('a.litespeed-learn-more')) {
            paragraph.parentElement.remove();
        }
    });
})
JS;
    wp_print_inline_script_tag($script . '(' . wp_json_encode($message, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');');
});
