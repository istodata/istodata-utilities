<?php

if (!defined('ABSPATH')) {
    exit;
}

function iu_ewww_picture_webp_before_lazyload($html) {
    $settings = get_option('istodata_utilities_settings', array());
    if (empty($settings['optimizations']['ewww_picture_webp_wp_rocket_lazyload'])
        || !function_exists('get_rocket_option')
        || !get_rocket_option('lazyload')
        || !function_exists('ewww_image_optimizer_get_option')
        || !ewww_image_optimizer_get_option('ewww_image_optimizer_picture_webp')) {
        return $html;
    }

    global $eio_picture_webp;
    if (!($eio_picture_webp instanceof \EWWW\Picture_Webp)
        || false === has_filter('eio_parse_page_html', array($eio_picture_webp, 'filter_page_output'))
        || !apply_filters('do_rocket_lazyload', true)) {
        return $html;
    }

    return apply_filters('eio_parse_page_html', $html, 'picture_webp');
}

// EWWW needs the original image attributes before WP Rocket's image LazyLoad at priority 18.
add_filter('rocket_buffer', 'iu_ewww_picture_webp_before_lazyload', 15);
