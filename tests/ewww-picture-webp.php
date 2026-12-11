<?php

namespace EWWW {
    class Picture_Webp {
        public function filter_page_output($html, $context) {
            if ($context !== 'picture_webp' || strpos($html, 'data-lazy-src=') !== false) {
                throw new \RuntimeException('Expected Picture WebP to run before image LazyLoad.');
            }

            return '<picture>' . $html . '</picture>';
        }
    }
}

namespace {
    define('ABSPATH', __DIR__);

    $site = 1;
    $settings = array();
    $filter_callbacks = array();
    $picture_enabled = true;
    $lazyload_enabled = true;

    function get_option($name, $default) {
        return $GLOBALS['settings'][$GLOBALS['site']] ?? $default;
    }

    function add_filter($hook, $callback, $priority = 10, $accepted_args = 1) {
        $GLOBALS['filter_callbacks'][$hook][$priority][] = array($callback, $accepted_args);
    }

    function has_filter($hook, $callback) {
        foreach ($GLOBALS['filter_callbacks'][$hook] ?? array() as $priority => $callbacks) {
            foreach ($callbacks as list($registered)) {
                if ($registered === $callback) {
                    return $priority;
                }
            }
        }

        return false;
    }

    function apply_filters($hook, $value, ...$args) {
        $priorities = $GLOBALS['filter_callbacks'][$hook] ?? array();
        ksort($priorities);

        foreach ($priorities as $callbacks) {
            foreach ($callbacks as list($callback, $accepted_args)) {
                $value = $callback(...array_slice(array_merge(array($value), $args), 0, $accepted_args));
            }
        }

        return $value;
    }

    function check($condition, $message) {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    require __DIR__ . '/../includes/ewww-picture-webp.php';

    $html = '<img src="photo.jpg">';
    $settings[1] = array('optimizations' => array('ewww_picture_webp_wp_rocket_lazyload' => '1'));
    check(apply_filters('rocket_buffer', $html) === $html, 'Without WP Rocket, leave the output alone.');

    if (!function_exists('get_rocket_option')) {
        function get_rocket_option($name) {
            return $name === 'lazyload' && $GLOBALS['lazyload_enabled'];
        }
    }
    check(apply_filters('rocket_buffer', $html) === $html, 'Without EWWW, leave the output alone.');

    if (!function_exists('ewww_image_optimizer_get_option')) {
        function ewww_image_optimizer_get_option($name) {
            return $name === 'ewww_image_optimizer_picture_webp' && $GLOBALS['picture_enabled'];
        }
    }

    $eio_picture_webp = new \EWWW\Picture_Webp();
    check(apply_filters('rocket_buffer', $html) === $html, 'Require an active Picture WebP parser.');
    add_filter('eio_parse_page_html', array($eio_picture_webp, 'filter_page_output'), 10, 2);

    $site = 2;
    check(apply_filters('rocket_buffer', $html) === $html, 'An existing site without the option defaults to OFF.');
    $site = 1;
    $picture_enabled = false;
    check(apply_filters('rocket_buffer', $html) === $html, 'Require EWWW Picture WebP to be enabled.');
    $picture_enabled = true;
    $lazyload_enabled = false;
    check(apply_filters('rocket_buffer', $html) === $html, 'Require WP Rocket image LazyLoad to be enabled.');
    $lazyload_enabled = true;

    add_filter('rocket_buffer', static function ($html) {
        return str_replace('src="photo.jpg"', 'data-lazy-src="photo.jpg"', $html);
    }, 18);
    check(
        apply_filters('rocket_buffer', $html) === '<picture><img data-lazy-src="photo.jpg"></picture>',
        'Build Picture WebP markup before WP Rocket rewrites image attributes.'
    );

    add_filter('do_rocket_lazyload', static function () {
        return false;
    });
    check(iu_ewww_picture_webp_before_lazyload($html) === $html, 'Respect a request that disables image LazyLoad.');

    echo "EWWW Picture WebP compatibility checks passed.\n";
}
