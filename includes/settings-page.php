<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/settings-fields.php';
require_once __DIR__ . '/settings-save.php';
require_once __DIR__ . '/settings-storage.php';

function iu_kit_tabs() {
    $tabs = array('home' => 'Επισκόπηση', 'admin' => 'Διαχείριση', 'wp' => 'WordPress', 'perf' => 'Απόδοση');
    if (is_plugin_active('elementor/elementor.php')) $tabs['el'] = 'Elementor';
    if (is_plugin_active('woocommerce/woocommerce.php') || class_exists('WooCommerce')) $tabs['woo'] = 'WooCommerce';
    if (current_user_can('manage_options')) {
        $tabs['mail'] = 'Email';
        if (iu_is_istodata_user()) $tabs['host'] = 'Φιλοξενία';
    }
    return $tabs;
}

function iu_kit_tab_slug($tab) {
    $slugs = array('admin' => 'dashboard', 'wp' => 'optimizations', 'el' => 'elementor', 'woo' => 'woocommerce', 'host' => 'hosting');
    return $slugs[$tab] ?? $tab;
}

function iu_kit_url($tab, $anchor = '') {
    return admin_url('options-general.php?page=istodata-utilities&tab=' . iu_kit_tab_slug($tab)) . ($anchor ? '#' . $anchor : '');
}

function iu_kit_mobile_navigation($tabs, $tab) {
    ?>
    <form id="mobile" action="<?php echo esc_url(admin_url('options-general.php')); ?>" method="get">
        <input type="hidden" name="page" value="istodata-utilities">
        <select id="destination" name="tab" aria-label="Καρτέλα" autocomplete="off">
            <?php if (!isset($tabs[$tab])): ?>
                <option value="" selected disabled>Επιλέξτε ενότητα</option>
            <?php endif; ?>
            <?php foreach ($tabs as $id=>$name): ?>
                <option value="<?php echo esc_attr(iu_kit_tab_slug($id)); ?>" <?php selected($id,$tab); ?>><?php echo esc_html($name); ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="button">Μετάβαση</button>
    </form>
    <?php
}

function iu_kit_current_tab($tabs) {
    $slug = is_string($_GET['tab'] ?? null) ? sanitize_key($_GET['tab']) : 'home';
    $aliases = array('hosting'=>'host', 'dashboard'=>'admin', 'wordpress'=>'wp', 'optimizations'=>'wp', 'elementor'=>'el', 'woocommerce'=>'woo');
    $tab = $aliases[$slug] ?? $slug;
    return isset($tabs[$tab]) || $tab === 'additional' ? $tab : 'home';
}

// Reconstruct the destination, never forward arbitrary query parameters to an admin action.
function iu_kit_destination($fallback, $saved) {
    $tabs = iu_kit_tabs();
    $url = iu_kit_url(isset($tabs[$fallback]) ? $fallback : 'home');
    if (!isset($tabs[$saved]) && $saved !== 'same') $saved = 'updated';
    $next = is_string($_POST['iu_next'] ?? null) ? wp_unslash($_POST['iu_next']) : '';
    if ($next !== '') {
        $base = explode('#', $next, 2);
        foreach (array_keys($tabs) as $tab) {
            if ($base[0] !== iu_kit_url($tab)) continue;
            $url = iu_kit_url($tab);
            if (!empty($base[1]) && in_array($next, array_column(iu_kit_search_index($tabs), 'url'), true)) {
                $url = $next;
            }
            break;
        }
        $refresh = add_query_arg('iu_refresh_widgets', wp_create_nonce('iu_refresh_widgets'), admin_url('index.php'));
        if ($next === $refresh) return $refresh;
    }
    return add_query_arg('iu_saved', $saved, $url);
}

function iu_kit_handle_request() {
    if (!current_user_can('manage_options')) wp_die('Δεν έχετε πρόσβαση.', '', array('response'=>403));
    $settings = get_option('istodata_utilities_settings', array());
    $tabs = iu_kit_tabs();
    $tab = iu_kit_current_tab($tabs);
    // The Email panel renders the same current status directly above the form.
    if ($tab === 'mail') remove_action('admin_notices', array('IU_Outgoing_Email_Control', 'notice'), 10);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        iu_kit_storage_actions(isset($tabs['host']));
        return;
    }
    check_admin_referer('istodata_utilities_settings-options');
    if (!isset($tabs[$tab]) || in_array($tab, array('home', 'mail'), true) || ($_POST['active_tab'] ?? '') !== $tab) {
        wp_die('Μη διαθέσιμη ενότητα ρυθμίσεων.', '', array('response'=>403));
    }
    $result = iu_kit_save($tab, $settings);
    if (is_wp_error($result)) {
        $GLOBALS['iu_kit_save_error'] = $result;
        return;
    }
    $changed = $settings !== get_option('istodata_utilities_settings', array());
    wp_safe_redirect(iu_kit_destination($tab, $changed ? $tab : 'same'));
    exit;
}

function iu_kit_search_index($tabs) {
    $settings = get_option('istodata_utilities_settings', array());
    $index = array();
    foreach (iu_kit_visible_fields() as $field) {
        $tab = $field['tab'];
        if (!isset($tabs[$tab]) || !iu_kit_parent_enabled($field, $settings)) continue;
        $index[] = array(
            'label'=>$field['label'], 'old'=>$field['old'], 'key'=>$field['key'],
            'hint'=>trim(implode(' ', array_unique(array($field['hint'], iu_kit_field_hint($field),
                $field['keywords'] ?? '', $field['requires'] ?? '')))),
            'section'=>$field['section'], 'tab'=>$tabs[$tab], 'url'=>iu_kit_url($tab, $field['key'])
        );
    }
    $extras = array(
        'admin'=>array('widgetTable','Widgets πίνακα ελέγχου','Πίνακας ελέγχου','Εμφάνιση widgets Dashboard ' . implode(' ', iu_dashboard_catalog())),
        'mail'=>array('iu-outgoing-email','Έλεγχος εξερχόμενων email','Αποστολή μέσω WordPress','Outgoing Email Control wp_mail Block Redirect αποκλεισμός ανακατεύθυνση παραλήπτης CC BCC hostname API 24ωρο')
    );
    if (!empty(get_option('istodata_utilities_settings')['hosting']['istodata_hosted'])) {
        $extras['host'] = array('storage','Επανυπολογισμός χώρου','Χρήση χώρου','Storage μέτρηση');
    }
    foreach ($extras as $tab => list($key,$label,$section,$hint)) {
        if (isset($tabs[$tab])) $index[] = compact('key','label','section','hint') + array('old'=>'','tab'=>$tabs[$tab],'url'=>iu_kit_url($tab,$key));
    }
    return $index;
}

function iu_kit_save_bar($label, $name = 'submit') {
    ?>
    <input type="hidden" name="iu_next" value="">
    <div id="savebar"><div class="foot">
        <span class="grow" id="iu-dirty" role="status"></span>
        <div class="flex">
            <button type="button" class="link" id="review" hidden>Προβολή</button>
            <button type="button" class="link" id="undo" disabled>Αναίρεση</button>
            <?php submit_button($label, 'primary', $name, false); ?>
        </div>
    </div></div>
    <?php
}

function iu_kit_overview($tabs, $settings) {
    $meta = array(
        'admin'=>array('desktop','Πίνακας ελέγχου, επεξεργασία και ενημερώσεις'),
        'wp'=>array('wordpress','Αναζήτηση, σχόλια, feeds και μεταδεδομένα'),
        'perf'=>array('performance','Cache, εικόνες, στυλ και JavaScript'),
        'el'=>array('layout','Widgets, δυναμικό περιεχόμενο και συμβατότητα'),
        'woo'=>array('cart','Προϊόντα, αποστολή και δυνατότητα αγορών'),
        'mail'=>array('email-alt','Αποστολή μέσω WordPress'),
        'host'=>array('database','Φιλοξενία, αποθηκευτικός χώρος και πρόσβαση')
    );
    $active = $warnings = array();
    $opt = $settings['optimizations'] ?? array();
    $woo = $settings['woocommerce'] ?? array();
    $host = $settings['hosting'] ?? array();
    // Keep every explanation. Specific service states take precedence over presets.
    $alert = static function ($tab, $label, $message, $priority = 2) use (&$warnings, $tabs) {
        if (!isset($tabs[$tab])) return;
        $warnings[$tab]['messages'][] = $message;
        if ($priority > ($warnings[$tab]['priority'] ?? 0)) {
            $warnings[$tab]['priority'] = $priority;
            $warnings[$tab]['label'] = $label;
            $warnings[$tab]['color'] = $priority >= 3 ? 'red' : 'orange';
        }
    };
    foreach (iu_kit_visible_fields() as $f) {
        $tab = $f['tab'];
        if (!isset($tabs[$tab]) || !iu_kit_parent_enabled($f, $settings) || $f['type'] !== 'bool' || !iu_kit_field_value($f,$settings)) continue;
        $reason = iu_kit_preset_reason($f['key']);
        if (!empty($f['feature']) && !iu_elementor_feature_supported($f['feature'], iu_elementor_runtime_pair())) $reason = 'Παράκαμψη λόγω έκδοσης';
        elseif ($f['key'] === 'elementor_fragment_cache' && get_option('elementor_element_cache_ttl') !== 'disable') $reason = 'Ενεργή Element Cache του Elementor';
        if ($reason) {
            $bypass = !empty($f['feature']) || ($f['key'] === 'disable_metform_nonce_refresh' && !iu_metform_version_supported());
            $alert($tab, $bypass ? 'Παράκαμψη' : 'Προρύθμιση', $f['label'] . ' · ' . $reason, $bypass ? 2 : 1);
        }
        $active[$tab][$f['key']] = $f['label'] . ($reason ? ' · ' . $reason : '');
    }
    if (!empty($host['site_suspended'])) $alert('host', 'Σε αναστολή', 'Η δημόσια πρόσβαση έχει ανασταλεί (503).', 4);
    if (!empty($woo['catalog_disable_cart_checkout'])) $alert('woo', 'Checkout ανενεργό', 'Το καλάθι και το checkout είναι κλειστά.');
    if (!empty($woo['catalog_disable_add_to_cart'])) $alert('woo', 'Προσθήκη στο καλάθι ανενεργή', 'Αποκλείεται η προσθήκη προϊόντων στο καλάθι.');
    if (!empty($woo['enable_sku_search']) && !empty($opt['disable_search']) && isset($tabs['woo'])) {
        $alert('wp', 'Σύγκρουση αναζήτησης', 'Η κατάργηση αναζήτησης επηρεάζει την αναζήτηση SKU.');
    }
    if (isset($tabs['host']) && !empty($host['istodata_hosted'])) {
        $limit = (float) ($host['storage_limit'] ?? 5);
        $used = get_option('iu_storage_used', false);
        if ($used !== false) {
            $meta['host'][1] = 'Χρήση χώρου: ' . iu_format_bytes($used) . ' από ' . $limit . ' GB';
            if ($used >= $limit * GB_IN_BYTES) $alert('host', 'Εξαντλήθηκε ο χώρος', 'Έχει καλυφθεί το όριο χώρου.', 3);
        }
        if (iu_kit_storage_status($settings)['stale']) $alert('host', 'Καθυστέρηση μέτρησης', 'Η μέτρηση χώρου καθυστερεί.');
    }
    ?>
    <div class="action"><div><h2>Επισκόπηση</h2>
        <p class="muted intro">Αποθηκευμένες επιλογές και κατάσταση λειτουργίας για το <?php echo esc_html(wp_parse_url(home_url(), PHP_URL_HOST)); ?>.</p>
    </div></div>
    <?php foreach ($warnings as $tab=>$warning): ?>
        <div class="iu-banner <?php echo $warning['color'] === 'red' ? 'bad' : 'warn'; ?>"><div class="grow"><strong><?php echo esc_html($tabs[$tab]); ?></strong>
            <?php foreach ($warning['messages'] as $message): ?><p><?php echo esc_html($message); ?></p><?php endforeach; ?>
        </div><a href="<?php echo esc_url(iu_kit_url($tab)); ?>">Ρυθμίσεις</a></div>
    <?php endforeach; ?>
    <div class="panel">
        <div class="tools"><h3>Ρυθμίσεις ανά ενότητα</h3>
            <div class="filters">
            <?php foreach (array('all'=>'Όλες','on'=>'Επιλεγμένα','warn'=>'Με προειδοποιήσεις') as $id=>$text): ?>
                <button type="button" data-filter="<?php echo esc_attr($id); ?>" aria-pressed="<?php echo $id==='all'?'true':'false'; ?>"><?php echo esc_html($text); ?></button>
            <?php endforeach; ?>
            </div>
        </div>
        <div class="rule">
        <?php foreach (array_intersect_key($meta,$tabs) as $tab=>list($icon,$description)):
            $links = $active[$tab] ?? array();
            $n = count($links);
            $state = $n === 1 ? '1 επιλεγμένο' : $n . ' επιλεγμένα';
            $color = $n ? 'blue' : '';
            $warn = !empty($warnings[$tab]);
            if ($tab === 'mail') {
                $mode = IU_Outgoing_Email_Control::effective_mode();
                $n = $mode !== 'disabled';
                $state = $n ? ($mode === 'redirect' ? 'Ανακατεύθυνση' : 'Αποκλεισμός email') : 'Χωρίς παρέμβαση του Kit';
                $warn = $n && $mode !== 'redirect';
                $color = $warn ? 'orange' : ($n ? 'blue' : 'green');
            }
            if ($tab === 'host') $state = empty($host['istodata_hosted']) ? 'Εκτός ISTODATA' : 'ISTODATA';
            if (isset($warnings[$tab])) {
                $state = $warnings[$tab]['label'];
                $color = $warnings[$tab]['color'];
            }
            ?>
            <div class="item" data-on="<?php echo $n ? 1 : 0; ?>" data-warn="<?php echo (int)$warn; ?>">
                <div class="row">
                    <span class="icon"><span aria-hidden="true" class="dashicons dashicons-<?php echo esc_attr($icon); ?>"></span></span>
                    <div class="grow"><b><?php echo esc_html($tabs[$tab]); ?></b>
                        <div class="sub"><?php echo esc_html($description); ?></div>
                        <?php if ($tab === 'admin'): ?>
                            <a class="link" href="<?php echo esc_url(iu_kit_url('admin', 'widgetTable')); ?>">Widgets πίνακα ελέγχου</a>
                        <?php endif; ?>
                        <?php if ($links): ?><details><summary>Προβολή επιλογών<span class="screen-reader-text"> · <?php echo esc_html($tabs[$tab]); ?></span></summary>
                            <?php foreach ($links as $key=>$label): ?><div><a href="<?php echo esc_url(iu_kit_url($tab,$key)); ?>"><?php echo esc_html($label); ?></a></div><?php endforeach; ?>
                        </details><?php endif; ?>
                    </div>
                    <span class="chip <?php echo esc_attr($color); ?>"><?php echo esc_html($state); ?></span>
                    <a class="link" href="<?php echo esc_url(iu_kit_url($tab)); ?>">Ρυθμίσεις<span class="screen-reader-text"> · <?php echo esc_html($tabs[$tab]); ?></span> ›</a>
                </div>
            </div>
        <?php endforeach; ?>
        <div id="iu-empty" class="block" hidden>Δεν υπάρχουν ενότητες με αυτές τις ενδείξεις.</div>
        </div>
    </div>
    <p class="muted">Οι μετρητές δείχνουν τις επιλεγμένες ρυθμίσεις, εκτός των widgets του πίνακα ελέγχου. Ορισμένες ρυθμίσεις απαιτούν ενεργά πρόσθετα.</p>
    <?php
}

function iu_settings_page() {
    if (!current_user_can('manage_options')) return;
    $settings = get_option('istodata_utilities_settings', array());
    $tabs = iu_kit_tabs();
    $tab = iu_kit_current_tab($tabs);
    $error = $GLOBALS['iu_kit_save_error'] ?? null;
    $saved = is_string($_GET['iu_saved'] ?? null) ? sanitize_key($_GET['iu_saved']) : '';
    $index = iu_kit_search_index($tabs);
    $hostname = wp_parse_url(home_url(), PHP_URL_HOST);
    ?>
    <div class="wrap iu-kit-screen">
    <div class="iu-kit">
        <header class="title">
            <img class="logo" src="<?php echo esc_url(IU_PLUGIN_URL . 'assets/images/favicon.svg'); ?>" alt="" width="56" height="32">
            <div class="grow"><h1>ISTODATA Kit</h1><small>Ρυθμίσεις ιστοτόπου</small></div>
            <div class="search">
                <span class="dashicons dashicons-search" aria-hidden="true"></span>
                <input id="search" type="search" aria-label="Αναζήτηση ρυθμίσεων" placeholder="Αναζήτηση ρυθμίσεων…" autocomplete="off" aria-controls="results">
                <div id="results"></div>
            </div>
        </header>
    </div>
    <?php // WordPress inserts non-inline notices here, outside both Kit style scopes. ?>
    <hr class="wp-header-end">
    <div class="iu-kit" data-tab="<?php echo esc_attr($tab); ?>" data-host="<?php echo esc_attr($hostname); ?>">
        <nav aria-label="Καρτέλες">
            <?php foreach ($tabs as $id=>$name): ?>
                <a href="<?php echo esc_url(iu_kit_url($id)); ?>" <?php if ($tab === $id) echo 'aria-current="page"'; ?>><?php echo esc_html($name); ?></a>
            <?php endforeach; ?>
        </nav>
        <?php iu_kit_mobile_navigation($tabs, $tab); ?>
        <script id="iu-search-index" type="application/json"><?php echo wp_json_encode($index, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?></script>
        <?php if (!$error && in_array($tab, array('el','additional','home'), true)): ?>
            <script>
                (() => {
                    const key = location.hash.slice(1);
                    if (!['acf_post_gallery','acf_simple_repeater','elementor_image_gallery','elementor_image_gallery_post_types'].includes(key)) return;
                    const entry = JSON.parse(document.getElementById('iu-search-index').textContent).find(item => item.key === key);
                    if (entry && entry.url.startsWith(<?php echo wp_json_encode(iu_kit_url('admin') . '#'); ?>)) location.replace(entry.url);
                })();
            </script>
        <?php elseif (!$error && $tab==='host' && isset($tabs['host'])): ?>
            <script>
                (() => {
                    const redirectImageCache = () => {
                        if (location.hash === '#image_format_cache') {
                            location.replace(<?php echo wp_json_encode(iu_kit_url('perf','image_format_cache')); ?>);
                        }
                    };
                    window.addEventListener('hashchange', redirectImageCache);
                    redirectImageCache();
                })();
            </script>
        <?php elseif ($tab==='admin' && isset($tabs['host'])): ?>
            <script>if (location.hash === '#documentation_url') location.replace(<?php echo wp_json_encode(iu_kit_url('host','documentation_url')); ?>);</script>
        <?php elseif ($tab==='wp' && isset($tabs['mail'])): ?>
            <script>if (location.hash === '#iu-outgoing-email') location.replace(<?php echo wp_json_encode(iu_kit_url('mail','iu-outgoing-email')); ?>);</script>
        <?php endif; ?>
        <div id="flash" role="status">
            <?php if ($error): ?>
                <div class="notice notice-error inline" role="alert"><p><?php echo esc_html($error->get_error_message()); ?>
                <?php if ($error->get_error_code()==='iu_invalid'): ?>
                    <a href="#<?php echo esc_attr($error->get_error_data()); ?>">Μετάβαση στο πεδίο</a>
                <?php endif; ?></p></div>
            <?php elseif (in_array($saved, array('same','updated'), true) || isset($tabs[$saved])): ?>
                <div class="notice notice-success inline"><p><?php echo $saved === 'same' ? 'Δεν υπήρχαν αλλαγές για αποθήκευση.' : 'Οι αλλαγές αποθηκεύτηκαν' . (isset($tabs[$saved]) ? ' · ' . esc_html($tabs[$saved]) : '.'); ?></p></div>
            <?php endif; ?>
        </div>
        <main id="content">
        <?php if ($tab==='home'): iu_kit_overview($tabs,$settings);
        elseif ($tab==='mail'): IU_Outgoing_Email_Control::render();
        elseif ($tab==='additional'): ?>
            <div class="panel block"><h2>Οι πρόσθετες λειτουργίες μεταφέρθηκαν</h2>
            <?php foreach (iu_kit_visible_fields() as $field):
                if ($field['group'] !== 'additional' || !isset($tabs[$field['tab']]) || !iu_kit_parent_enabled($field, $settings)) continue; ?>
                <p><a href="<?php echo esc_url(iu_kit_url($field['tab'],$field['key'])); ?>"><?php echo esc_html($tabs[$field['tab']] . ' → ' . $field['label']); ?></a></p>
            <?php endforeach; ?></div>
        <?php else:
            if ($tab==='wp') do_action('iu_wordpress_before_settings');
            $snapshot = $error && is_string($_POST['iu_snapshot'] ?? null) ? $_POST['iu_snapshot'] : iu_kit_snapshot($tab,$settings);
            ?>
            <div class="action"><h2><?php echo esc_html($tabs[$tab]); ?></h2></div>
            <form id="iu-settings" method="post" action="<?php echo esc_url(iu_kit_url($tab)); ?>" data-invalid="<?php echo $error?'1':'0'; ?>">
                <?php wp_nonce_field('istodata_utilities_settings-options'); ?>
                <input type="hidden" name="active_tab" value="<?php echo esc_attr($tab); ?>">
                <input type="hidden" name="iu_snapshot" value="<?php echo esc_attr($snapshot); ?>">
                <?php iu_kit_render_fields($tab, $error ? iu_kit_draft($tab,$settings) : $settings); ?>
                <input type="hidden" name="iu_complete" value="1">
                <?php iu_kit_save_bar('Αποθήκευση · ' . $tabs[$tab]); ?>
            </form>
        <?php endif; ?>
        </main>
    </div>
    </div>
    <?php
}
