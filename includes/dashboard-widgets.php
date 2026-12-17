<?php
defined('ABSPATH') || exit;

function iu_is_istodata_admin() {
    return current_user_can(is_network_admin() ? 'manage_network_options' : 'manage_options')
        && iu_is_istodata_user();
}

function iu_dashboard_restricted($id) {
    return in_array($id, array('dashboard_rediscache', 'fluentsmtp_reports_widget'), true);
}

// One-time conversion. Leave the old fields intact for rollback.
add_action('admin_init', 'iu_migrate_dashboard_visibility');
function iu_migrate_dashboard_visibility() {
    $settings = get_option('istodata_utilities_settings', array());
    $previous = $settings['dashboard'] ?? array();
    if (isset($previous['visibility'])) {
        return;
    }

    $legacy = array(
        'remove_fluentsmtp_reports' => array('fluentsmtp_reports_widget'),
        'remove_welcome' => array('__iu_welcome'),
        'remove_activity' => array('dashboard_activity'),
        'remove_quick_draft' => array('dashboard_quick_press'),
        'remove_news' => array('dashboard_primary'),
        'remove_site_health' => array('dashboard_site_health'),
        'remove_at_glance' => array('dashboard_right_now'),
        'remove_woocommerce_setup' => array('wc_admin_dashboard_setup'),
        'remove_woocommerce_recent_reviews' => array('woocommerce_dashboard_recent_reviews'),
        'remove_woocommerce_status' => array('woocommerce_dashboard_status'),
        'remove_elementor_overview' => array('e-dashboard-overview'),
        'remove_elementor_accessibility' => array('e-dashboard-ally'),
        'remove_elementor_manage_dashboard' => array('elementor-manage-dashboard'),
        'remove_qode_news' => array('qode_interactive_dashboard_widget', 'qi_addons_for_elementor_dashboard_widget'),
        'remove_woodmart_overview' => array('woodmart_announcements_widget'),
        'remove_avada_news' => array('fusion_builder_dashboard_widget', 'avada_dashboard_widget', 'themefusion-news'),
        'remove_premium_addons_news' => array('pa-stories', 'pa_dashboard_widget', 'premium_addons_dashboard_widget'),
        'remove_rank_math_overview' => array('rank_math_dashboard_widget', 'rank-math-dashboard-widget', 'rankmath_dashboard_widget'),
        'remove_smash_balloon_feeds' => array('sb_dashboard_widget'),
        'remove_wpmet_stories' => array('wpmet-stories'),
        'remove_object_cache_pro' => array('dashboard_objectcache'),
        'remove_cookie_compliance' => array('cn_dashboard_stats'),
        'remove_yoast_posts_overview' => array('wpseo-dashboard-overview'),
        'remove_yoast_wincher_overview' => array('wpseo-wincher-dashboard-overview'),
        'remove_wp_mail_smtp' => array('wp_mail_smtp_reports_widget_lite'),
        'remove_wpforms' => array('wpforms_reports_widget_lite'),
        'remove_yith_updates' => array('yith_dashboard_products_news'),
        'remove_yith_blog_news' => array('yith_dashboard_blog_news'),
        'remove_fluent_forms' => array('fluentform_stat_widget'),
        'remove_pixelwars' => array('pixelwars_core__add_dashboard_widget'),
        'remove_siteorigin_news' => array('so-dashboard-news'),
        'remove_themeisle' => array('themeisle'),
        'remove_webappick_news' => array('aaaa_webappick_latest_news_dashboard_widget'),
        'remove_quadlayers_news' => array('wp-dashboard-widget-news'),
    );
    $visibility = array();
    foreach ($legacy as $key => $ids) {
        if (!empty($previous[$key])) {
            foreach ($ids as $id) {
                $visibility[$id] = array('istodata' => false, 'others' => false);
            }
        }
    }
    $settings['dashboard']['visibility'] = $visibility;
    update_option('istodata_utilities_settings', $settings);
}

function iu_dashboard_visible($dashboard, $id, $group) {
    return $dashboard['visibility'][$id][$group] ?? ($group === 'istodata' || !iu_dashboard_restricted($id));
}

// Separate administrator snapshots so one group's dashboard cannot erase the other's widgets.
function iu_dashboard_catalog_key($group) {
    return 'iu_dashboard_catalog_' . $group;
}

function iu_dashboard_catalog() {
    $widgets = array('__iu_welcome' => 'Πλαίσιο καλωσορίσματος');
    foreach (array('istodata', 'others') as $group) {
        $widgets += get_option(iu_dashboard_catalog_key($group), array());
    }
    return $widgets;
}

function iu_reset_dashboard_catalog() {
    foreach (array('istodata', 'others') as $group) {
        delete_option(iu_dashboard_catalog_key($group));
    }
}
add_action('update_option_active_plugins', 'iu_reset_dashboard_catalog');
add_action('switch_theme', 'iu_reset_dashboard_catalog');

// Core combines the JavaScript and no-JavaScript titles in a single string.
function iu_dashboard_widget_title($id, $html) {
    $html = preg_replace('~<span class="hide-if-js">.*?</span>~is', '', $html);
    $title = wp_strip_all_tags($html, true);
    return html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8') ?: (string) $id;
}

// Inspect the real screen, before screen options or rendering. Never replay setup on Settings.
add_action('admin_head-index.php', 'iu_dashboard_cleanup', PHP_INT_MAX);
function iu_dashboard_cleanup() {
    global $wp_meta_boxes;
    $screen = get_current_screen();
    if (!$screen || !in_array($screen->id, array('dashboard', 'dashboard-network'), true)) {
        return;
    }
    $group = iu_is_istodata_admin() ? 'istodata' : 'others';
    if ($screen->id === 'dashboard-network') {
        // Network visibility stays independent of per-site preferences.
        if ($group === 'others') {
            foreach (array('normal', 'side', 'column3', 'column4') as $context) {
                remove_meta_box('dashboard_rediscache', $screen, $context);
                remove_meta_box('fluentsmtp_reports_widget', $screen, $context);
            }
        }
        return;
    }

    $dashboard = get_option('istodata_utilities_settings', array())['dashboard'] ?? array();
    if (!iu_dashboard_visible($dashboard, '__iu_welcome', $group)) {
        remove_action('welcome_panel', 'wp_welcome_panel');
    }
    $widgets = array();
    $can_collect = current_user_can('manage_options');
    foreach ($wp_meta_boxes['dashboard'] ?? array() as $context => $priorities) {
        foreach ($priorities as $boxes) {
            foreach ($boxes as $id => $box) {
                if (empty($box['title']) || in_array($id, array('iu_support_widget', 'iu_storage_widget', '__iu_welcome'), true)) {
                    continue;
                }
                if ($can_collect) {
                    $widgets[$id] = iu_dashboard_widget_title($id, (string) $box['title']);
                }
                if (!iu_dashboard_visible($dashboard, $id, $group)) {
                    remove_meta_box($id, $screen, $context);
                }
            }
        }
    }
    if (!$can_collect) {
        return;
    }
    ksort($widgets);
    $key = iu_dashboard_catalog_key($group);
    if (get_option($key, false) !== $widgets) {
        update_option($key, $widgets, false);
    }
    if (isset($_GET['iu_refresh_widgets']) && is_string($_GET['iu_refresh_widgets'])
        && wp_verify_nonce($_GET['iu_refresh_widgets'], 'iu_refresh_widgets')) {
        $url = admin_url('options-general.php?page=istodata-utilities&tab=dashboard');
        echo '<script>window.location.replace(' . wp_json_encode($url) . ');</script>';
    }
}

function iu_dashboard_can_edit($id, $group) {
    return iu_is_istodata_admin() || ($group === 'others' && !iu_dashboard_restricted($id));
}

// Accept only current rows. Missing fields (including truncated forms) keep their old values.
function iu_save_dashboard_settings($dashboard, $input) {
    if (!current_user_can('manage_options')) {
        return $dashboard;
    }
    foreach (iu_dashboard_catalog() as $id => $title) {
        foreach (array('istodata', 'others') as $group) {
            $value = $input['visibility'][md5($id)][$group] ?? null;
            if (in_array($value, array('0', '1'), true) && iu_dashboard_can_edit($id, $group)) {
                $dashboard['visibility'][$id][$group] = $value === '1';
            }
        }
    }
    return $dashboard;
}

function iu_render_dashboard_settings($dashboard, $title = 'Widgets πίνακα ελέγχου') {
    $widgets = iu_dashboard_catalog();
    $staff = iu_is_istodata_admin();
    $groups = $staff
        ? array('istodata' => 'Διαχειριστές ISTODATA', 'others' => 'Υπόλοιποι χρήστες')
        : array('others' => 'Ορατότητα');
    $refresh = wp_nonce_url(admin_url('index.php'), 'iu_refresh_widgets', 'iu_refresh_widgets');
    ?>
    <div id="widgetTable">
    <div class="line"><h3><?php echo esc_html($title); ?></h3>
        <span data-count="0"></span>
        <a class="button" href="<?php echo esc_url($refresh); ?>">Ανανέωση λίστας</a>
    </div>
    <p>Η εμφάνιση εξαρτάται από τα δικαιώματα και τις επιλογές οθόνης κάθε χρήστη.</p>
    <?php if (!$staff && array_filter(array_keys($widgets), 'iu_dashboard_restricted')): ?>
        <p class="description">Μόνο οι διαχειριστές ISTODATA μπορούν να αλλάξουν τις κλειδωμένες επιλογές.</p>
    <?php endif; ?>
    <table class="widefat striped iu-widget-table">
        <thead><tr>
            <th scope="col">Widget</th>
            <?php foreach ($groups as $label): ?>
                <th scope="col"><?php echo esc_html($label); ?></th>
            <?php endforeach; ?>
        </tr></thead>
        <tbody>
        <?php foreach ($widgets as $id => $title): ?>
            <tr>
                <th scope="row"><?php echo esc_html($title); ?></th>
                <?php foreach ($groups as $group => $label):
                    $name = 'istodata_utilities_settings[dashboard][visibility][' . md5($id) . '][' . $group . ']';
                    $editable = iu_dashboard_can_edit($id, $group);
                    ?>
                    <td>
                        <span class="onlyMobile"><?php echo esc_html($label); ?></span>
                        <?php if ($editable): ?>
                            <input type="hidden" name="<?php echo esc_attr($name); ?>" value="0">
                        <?php endif; ?>
                        <label class="iu-widget-switch">
                            <input type="checkbox" role="switch" name="<?php echo esc_attr($name); ?>" value="1"
                                aria-label="<?php echo esc_attr($title . ' — ' . $label); ?>"
                                <?php checked(iu_dashboard_visible($dashboard, $id, $group)); disabled(!$editable); ?>>
                            <span aria-hidden="true"></span>
                        </label>
                    </td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php
}
