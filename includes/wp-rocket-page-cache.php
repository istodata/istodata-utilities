<?php

if (!defined('ABSPATH')) {
    exit;
}

function iu_wp_rocket_page_cache_disabled($settings) {
    return !empty($settings['optimizations']['disable_wp_rocket_page_cache']);
}

function iu_litespeed_wp_rocket_cache_split_enabled() {
    return defined('LSCWP_V') && defined('LITESPEED_ON') && LITESPEED_ON
        && iu_wp_rocket_page_cache_disabled(get_option('istodata_utilities_settings', array()));
}

// Read the current site's saved value even if another plugin switches sites.
add_filter('do_rocket_generate_caching_files', function ($generate) {
    return iu_wp_rocket_page_cache_disabled(get_option('istodata_utilities_settings', array()))
        ? false
        : $generate;
});

// WP Rocket builds the admin notice and its Deactivate links from this list.
add_filter('rocket_plugins_to_deactivate', function ($plugins) {
    if (!iu_litespeed_wp_rocket_cache_split_enabled()) {
        return $plugins;
    }

    return array_diff($plugins, array('litespeed-cache/litespeed-cache.php'));
}, PHP_INT_MAX);

add_action('admin_footer', function () {
    if (!defined('WP_ROCKET_VERSION') || !iu_litespeed_wp_rocket_cache_split_enabled()) {
        return;
    }

    // LiteSpeed stores this notice itself and exposes no filter for its conflict list.
    wp_print_inline_script_tag(<<<'JS'
document.querySelectorAll('[id="lscwp-incompatible-plugin-notice"]').forEach(function (message) {
    const notice = message.closest('.litespeed_icon.notice');
    const list = message.querySelector('p');
    if (!notice || !list || list.childElementCount) {
        return;
    }

    const plugins = list.textContent.trim().split(', ');
    const remaining = plugins.filter(function (name) { return name !== 'WP Rocket'; });
    if (remaining.length === plugins.length) {
        return;
    }

    if (remaining.length) {
        list.textContent = remaining.join(', ');
    } else {
        notice.remove();
    }
});
JS
    );
});

function iu_maybe_clean_wp_rocket_page_cache($old_settings, $new_settings) {
    if (iu_wp_rocket_page_cache_disabled($old_settings) || !iu_wp_rocket_page_cache_disabled($new_settings)) {
        return;
    }

    $site_id = get_current_blog_id();
    $clean_cache = static function () use ($site_id) {
        if (get_current_blog_id() === $site_id
            && iu_wp_rocket_page_cache_disabled(get_option('istodata_utilities_settings', array()))
            && function_exists('rocket_clean_domain')
        ) {
            rocket_clean_domain();
        }
    };

    // WP Rocket defines the purge function before loading its dependencies.
    if (did_action('wp_rocket_loaded')) {
        $clean_cache();
    } else {
        add_action('wp_rocket_loaded', $clean_cache);
    }
}

add_action('update_option_istodata_utilities_settings', 'iu_maybe_clean_wp_rocket_page_cache', 10, 2);
add_action('add_option_istodata_utilities_settings', function ($option, $settings) {
    iu_maybe_clean_wp_rocket_page_cache(array(), $settings);
}, 10, 2);
