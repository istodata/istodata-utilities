<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/settings-schema.php';

// Server-side editability. Parent choices are evaluated separately against the submitted draft.
function iu_kit_available($field) {
    if ($field['key'] === 'image_format_cache') {
        return current_user_can('manage_options') && iu_is_istodata_user();
    }
    if ($field['tab'] === 'el' && !is_plugin_active('elementor/elementor.php')) {
        return false;
    }
    if ($field['tab'] === 'woo' && !class_exists('WooCommerce') && !is_plugin_active('woocommerce/woocommerce.php')) {
        return false;
    }
    switch ($field['requires'] ?? '') {
        case 'Complianz':
            return defined('cmplz_version') || function_exists('cmplz')
                || is_plugin_active('complianz-gdpr/complianz-gpdr.php')
                || is_plugin_active('complianz-gdpr-premium/complianz-gpdr-premium.php');
        case 'EWWW + WP Rocket':
            if (!function_exists('ewww_image_optimizer_get_option') &&
                !is_plugin_active('ewww-image-optimizer/ewww-image-optimizer.php')) return false;
            // Both integrations require WP Rocket.
        case 'WP Rocket':
            return defined('WP_ROCKET_VERSION') || is_plugin_active('wp-rocket/wp-rocket.php');
        case 'MetForm + LiteSpeed Cache':
            return (defined('METFORM_VERSION') || is_plugin_active('metform/metform.php'))
                && (defined('LSCWP_V') || is_plugin_active('litespeed-cache/litespeed-cache.php'));
        case 'WPML':
            return is_plugin_active('sitepress-multilingual-cms/sitepress.php');
        case 'Elementor Pro':
            return is_plugin_active('elementor-pro/elementor-pro.php');
        case 'ACF':
            return iu_is_acf_available();
        case 'HUSKY':
            return iu_is_husky_active();
        case 'Rank Math':
            return function_exists('rank_math') || is_plugin_active('seo-by-rankmath/rank-math.php')
                || is_plugin_active('seo-by-rankmath/rankmath.php');
        case '':
            return true;
    }
    return false;
}

// Resolve from saved state only. The same list owns rendering, discovery and writes.
function iu_kit_visible_fields() {
    $saved = get_option('istodata_utilities_settings', array())['additional'] ?? array();
    $visible = array();
    foreach (iu_kit_fields() as $field) {
        if (!iu_kit_available($field)) {
            // The metabox works without the dynamic tag. Existing widgets can read raw post meta.
            if (in_array($field['key'], array('elementor_image_gallery', 'elementor_image_gallery_post_types'), true)
                && !empty($saved['elementor_image_gallery'])) {
                if (!is_plugin_active('elementor/elementor.php')) {
                    $field['tab'] = 'admin';
                    $field['section'] = 'Συλλογή εικόνων Kit';
                }
                $field['notice'] = 'Διαθέσιμο το πλαίσιο επεξεργασίας. Το Dynamic Tag απαιτεί Elementor Pro.';
            } elseif ($field['key'] === 'elementor_simple_repeater_widget'
                && !empty($saved[$field['key']]) && is_plugin_active('elementor/elementor.php')) {
                $field['notice'] = 'Χωρίς ACF το widget διαβάζει τα αποθηκευμένα δεδομένα του άρθρου.';
            } else {
                continue;
            }
            unset($field['requires']);
        }
        $visible[] = $field;
    }
    return $visible;
}

function iu_kit_parent_enabled($field, $settings) {
    return empty($field['parent']) || !empty($settings[$field['parent_group'] ?? $field['group']][$field['parent']]);
}

function iu_kit_gallery_types() {
    $types = get_post_types(array('public' => true), 'objects');
    unset($types['attachment'], $types['elementor_library'], $types['e-floating-buttons']);
    return $types;
}

function iu_kit_field_value($field, $settings) {
    $key = $field['key'];
    $value = $settings[$field['group']][$key] ?? null;
    if ($key === 'image_format_cache') {
        return !empty($value) || (bool) get_option('iu_image_recovery');
    }
    if ($key === 'limit_post_revisions') {
        return !empty($value) && !empty($settings['optimizations']['revision_limit_confirmed']);
    }
    if ($key === 'elementor_device_visibility') {
        return $value === null || !empty($value);
    }
    if ($key === 'elementor_social_share_widget') {
        return !empty($value) || !empty($settings['optimizations'][$key]);
    }
    if ($field['type'] === 'types') {
        return is_array($value) ? $value : array();
    }
    if ($field['type'] === 'bool') {
        return !empty($value);
    }
    return is_scalar($value) ? (string) $value : ($key === 'storage_limit' ? '5.0' : '');
}

function iu_kit_compatibility_details($feature) {
    $pair = iu_elementor_runtime_pair();
    $cache = $feature === 'fragment';
    $supported = iu_elementor_feature_supported($feature, $pair);
    ?>
    <details class="indent">
        <summary>Συμβατότητα · <?php echo $cache ? 'Advanced Elements Cache' : 'Atomic Interactions'; ?></summary>
        <p>Elementor <?php echo esc_html($pair['core'] ?? '—'); ?> /
            <?php echo !empty($pair['pro']) ? 'Pro ' . esc_html($pair['pro']) : 'χωρίς ενεργό Pro'; ?> ·
            <?php echo $supported ? 'Εντός πολιτικής. Η αποδοχή δεν συνεπάγεται πλήρη δοκιμή.' : 'Η ρύθμιση διατηρείται χωρίς εφαρμογή.'; ?>
            Οι ενημερώσεις παραμένουν διαθέσιμες μέσω WordPress.</p>
        <?php if ($cache): ?>
            <p>Η cache είναι αρχικά ανενεργή για κάθε στοιχείο. Η προεπιλεγμένη διάρκεια είναι 7 ημέρες.
                Το ίδιο HTML επαναχρησιμοποιείται σε διαφορετικές σελίδες και για διαφορετικούς χρήστες, ανά συσκευή και γλώσσα.</p>
            <p>Χωρίς Pro υποστηρίζονται μόνο στατικά widgets στους προβλεπόμενους συνδυασμούς.
                Η απενεργοποίηση διατηρεί τις επιλογές ανά στοιχείο.</p>
        <?php else: ?>
            <p><a href="https://github.com/elementor/elementor/issues/35831" target="_blank" rel="noopener noreferrer">Ζήτημα Elementor #35831</a></p>
        <?php endif; ?>
        <details><summary>Αποδεκτές εκδόσεις και στοιχεία δοκιμών</summary>
            <p><?php echo esc_html(iu_elementor_compatibility_description($feature)); ?></p>
        </details>
        <?php if (current_user_can(is_multisite() ? 'manage_network_plugins' : 'manage_options')): ?>
            <a href="<?php echo esc_url(IU_Elementor_Update_Guard::page_url()); ?>">Συμβατότητα Elementor / Pro</a>
        <?php endif; ?>
    </details>
    <?php
}

function iu_kit_preset_reason($key) {
    if ($key === 'disable_metform_nonce_refresh') return iu_metform_nonce_refresh_reason();
    if ($key === 'typed_js_wp_rocket_exclude' && (!function_exists('get_rocket_option') || !get_rocket_option('delay_js'))) {
        return 'Προρύθμιση · Το Delay JavaScript του WP Rocket είναι ανενεργό.';
    }
    if ($key === 'enable_brand_custom_order' && !taxonomy_exists('product_brand')) {
        return 'Δεν είναι διαθέσιμη η ταξινομία product_brand.';
    }
    if ($key === 'ewww_picture_webp_wp_rocket_lazyload' &&
        (!function_exists('get_rocket_option') || !get_rocket_option('lazyload') ||
         !function_exists('ewww_image_optimizer_get_option') || !ewww_image_optimizer_get_option('ewww_image_optimizer_picture_webp'))) {
        return 'Προρύθμιση · Χρειάζονται ενεργά Picture WebP και WP Rocket LazyLoad';
    }

    return '';
}

// Keep optional integrations out of the visible instructions. Search also uses the full hint.
function iu_kit_field_hint($field) {
    switch ($field['key']) {
        case 'remove_block_library_css':
            if (!class_exists('WooCommerce') && !is_plugin_active('woocommerce/woocommerce.php')) return '';
            break;
        case 'typed_js':
            if (!is_plugin_active('elementor/elementor.php')) {
                return 'Διατηρείται για παλαιότερες υλοποιήσεις που χρησιμοποιούν το #typed.';
            }
            break;
        case 'elementor_heading_group_widget':
            if (!defined('WP_ROCKET_VERSION') && !is_plugin_active('wp-rocket/wp-rocket.php')) return '';
            break;
        case 'elementor_image_gallery':
            if (isset($field['notice'])) return 'Η συλλογή του Kit είναι ανεξάρτητη από το πεδίο ACF.';
            break;
        case 'acf_simple_repeater':
            if (!is_plugin_active('elementor/elementor.php')) return '';
            break;
        case 'elementor_simple_repeater_widget':
            if (isset($field['notice'])) return '';
            break;
        case 'enable_brand_custom_order':
            if (!is_plugin_active('elementor/elementor.php') || !taxonomy_exists('product_brand')) return '';
            break;
    }
    return $field['hint'];
}

function iu_kit_field_context($field, $settings, $value, $locked) {
    $key = $field['key'];
    if ($locked) {
        echo '<span class="chip">' . ($value ? 'Αποθηκευμένο · ' : '') . 'Απαιτείται ' . esc_html($field['requires']) . '</span>';
        return;
    }
    if (isset($field['feature']) && !iu_elementor_feature_supported($field['feature'])) {
        echo '<span class="chip orange">Εκτός πολιτικής · Παράκαμψη</span>';
    }
    if ($key === 'elementor_fragment_cache' && get_option('elementor_element_cache_ttl') !== 'disable') {
        echo '<span class="chip orange">Παράκαμψη · Απενεργοποιήστε την Element Cache του Elementor.</span>';
    }
    if (!empty($field['notice']) && empty($field['parent'])) {
        echo '<span class="chip">' . esc_html($field['notice']) . '</span>';
    }
    if ($key === 'elementor_simple_repeater_widget' && empty($field['notice']) && empty($settings['additional']['acf_simple_repeater'])) {
        echo '<span class="chip">Το πεδίο Simple Repeater είναι ανενεργό στη Διαχείριση → Πεδία ACF.</span>';
    }
    if ($key === 'limit_post_revisions' && defined('WP_POST_REVISIONS')) {
        $limit = (int) WP_POST_REVISIONS;
        if (WP_POST_REVISIONS === true || $limit < 0) {
            $message = 'Απεριόριστες αναθεωρήσεις';
        } elseif ($limit === 0) {
            $message = 'Αναθεωρήσεις απενεργοποιημένες';
        } else {
            $message = $limit === 1 ? 'Μία αναθεώρηση' : sprintf('Έως %d αναθεωρήσεις', $limit);
        }
        echo '<span class="chip" title="WP_POST_REVISIONS = ' . esc_attr(var_export(WP_POST_REVISIONS, true)) . '">Τώρα · ' . esc_html($message) . '</span>';
    }
    if ($key === 'disable_file_editing' && defined('DISALLOW_FILE_EDIT') && (!$value || !DISALLOW_FILE_EDIT)) {
        $message = DISALLOW_FILE_EDIT ? 'Η επεξεργασία αρχείων είναι ήδη κλειδωμένη.'
            : 'Η υπάρχουσα ρύθμιση δεν επιτρέπει στο Kit να κλειδώσει την επεξεργασία αρχείων.';
        echo '<span class="chip" title="DISALLOW_FILE_EDIT = ' . (DISALLOW_FILE_EDIT ? 'true' : 'false') . '">' . esc_html($message) . '</span>';
    }
    $preset = iu_kit_preset_reason($key);
    if ($preset) echo '<span class="chip">' . esc_html($preset) . '</span>';

    $search = 'Η κατάργηση αναζήτησης επηρεάζει και την αναζήτηση SKU.';
    $warnings = array(
        'elementor_mobile_anim_per_element' => array('optimizations', 'elementor_disable_mobile_animations', 'Προηγείται η καθολική ρύθμιση για κινητά.'),
        'disable_search' => array('woocommerce', 'enable_sku_search', $search),
        'enable_sku_search' => array('optimizations', 'disable_search', $search),
        'remove_wc_blocks_css' => array('optimizations', 'remove_block_library_css', 'Η αφαίρεση CSS των WordPress blocks καλύπτει ήδη μέρος αυτής της λειτουργίας.'),
        'remove_block_library_css' => array('woocommerce', 'remove_wc_blocks_css', 'Έχετε ήδη επιλέξει την αφαίρεση CSS των WooCommerce blocks.'),
    );
    if (isset($warnings[$key])) {
        list($group, $other, $text) = $warnings[$key];
        if ($group === 'woocommerce' && !class_exists('WooCommerce') && !is_plugin_active('woocommerce/woocommerce.php')) return;
        echo '<span class="chip orange" data-warning-key="' . esc_attr($other) . '"' .
            (empty($settings[$group][$other]) ? ' hidden' : '') . '>' . esc_html($text) . '</span>';
    }
}

function iu_kit_typed_example() {
        ?>
        <details class="indent"><summary>Παράδειγμα χρήσης Typed.js</summary><pre>&lt;span id="typed"&gt;&lt;/span&gt;
&lt;script&gt;
window.addEventListener("load", () =&gt; {
  let attempts = 30;
  const start = () =&gt; window.Typed
    ? new Typed("#typed", {strings: ["Γεια σας", "Καλώς ήρθατε"]})
    : attempts-- &gt; 0 &amp;&amp; setTimeout(start, 150);
  start();
});
&lt;/script&gt;</pre></details>
        <?php
}

// Use configured URLs only. A different media host or nonstandard layout needs manual review.
function iu_kit_image_scope($home, $uploads) {
    $host = strtolower((string) wp_parse_url($home, PHP_URL_HOST));
    $base = rtrim($uploads['baseurl'] ?? '', '/');
    if (!empty($uploads['error']) || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) ||
        strpos($host, '.') === false || filter_var($host, FILTER_VALIDATE_IP) ||
        !in_array(strtolower(rtrim($home, '/')), array('https://' . $host, 'http://' . $host), true) ||
        !in_array($base, array('https://' . $host . '/wp-content/uploads', 'http://' . $host . '/wp-content/uploads'), true)) {
        return array();
    }
    return array($host, wp_parse_url($base, PHP_URL_PATH) . '/');
}

function iu_kit_image_guide() {
    $plugin = iu_image_optimizer();
    $scope = is_multisite() ? array() : iu_kit_image_scope(home_url(), wp_get_upload_dir());
    ?>
    <details class="iu-cdn-guide">
        <summary>Οδηγίες ρύθμισης Cloudflare</summary>
        <p>Το Kit προτείνει έκφραση για το πεδίο <strong>Edit expression</strong>. Εσείς εφαρμόζετε τον κανόνα στο Cloudflare. Μην τον εφαρμόσετε σε προστατευμένο ιστότοπο ή σε ιδιωτικά αρχεία.</p>
        <h4>1. Ελέγξτε την εμβέλεια</h4>
        <p>Ελέγξτε όλες τις εικόνες που επηρεάζουν οι κανόνες του server, ακόμη και εκτός της επιλεγμένης εμβέλειας. Αν η απόκριση εξαρτάται από σύνδεση, cookies ή παραμέτρους URL, κρατήστε το Kit ανενεργό και το CDN σε BYPASS.</p>
        <?php if ($scope): ?>
            <div class="iu-cdn-builder" data-host="<?php echo esc_attr($scope[0]); ?>" data-path="<?php echo esc_attr($scope[1]); ?>">
                <p>Πηγή εικόνων <code dir="ltr"><?php echo esc_html($scope[0] . $scope[1]); ?></code></p>
                <label for="iu-cdn-mode">Ποιες εικόνες καλύπτει ο κανόνας;</label>
                <select id="iu-cdn-mode" autocomplete="off">
                    <option value="uploads" selected>Όλα τα JPG, JPEG και PNG</option>
                    <option value="files">Συγκεκριμένες δημόσιες εικόνες</option>
                </select>
                <div id="iu-cdn-files" hidden>
                    <label for="iu-cdn-paths">Δημόσιες εικόνες JPG, JPEG ή PNG</label>
                    <p id="iu-cdn-help">Μία διεύθυνση URL ή διαδρομή ανά γραμμή, χωρίς παραμέτρους. Χρησιμοποιήστε το αρχικό αρχείο, όχι το AVIF ή WebP. Η λίστα μένει στον browser και δεν αποθηκεύεται στο Kit.</p>
                    <textarea id="iu-cdn-paths" dir="ltr" rows="3" autocomplete="off" spellcheck="false" aria-describedby="iu-cdn-help" placeholder="<?php echo esc_attr($scope[1] . '2026/12/photo.jpg'); ?>"></textarea>
                </div>
                <p id="iu-cdn-wide"><strong>Προσοχή!</strong> Ο κανόνας καλύπτει όλα τα JPG, JPEG και PNG στα uploads, σε κάθε υποφάκελο, ακόμη και όσα θα προστεθούν στο μέλλον. Χρησιμοποιήστε τον μόνο αν όλα είναι δημόσια.</p>
                <p>Η έκφραση παράγεται αυτόματα για URL χωρίς παραμέτρους. Οι υπόλοιπες αιτήσεις χρειάζονται ξεχωριστό έλεγχο. Η εξαίρεση από αυτόν τον κανόνα δεν επιβάλλει BYPASS.</p>
                <strong>Προτεινόμενη έκφραση</strong>
                <pre id="iu-cdn-expression" dir="ltr" tabindex="0" hidden></pre>
                <button type="button" class="button" id="iu-cdn-copy" disabled>Αντιγραφή έκφρασης</button>
                <p id="iu-cdn-result" role="status" aria-live="polite"></p>
                <noscript>Η δημιουργία έκφρασης απαιτεί JavaScript.</noscript>
            </div>
        <?php else: ?>
            <p>Δεν δημιουργήθηκε έκφραση. Ελέγξτε το hostname και τη διαδρομή μεταφορτώσεων. Απαιτείται τυπική εγκατάσταση ενός ιστοτόπου με τοπικά uploads.</p>
        <?php endif; ?>
        <h4>2. Ετοιμάστε το Cache Rule</h4>
        <p>Στη σωστή ζώνη επιλέξτε <strong>Caching → Cache Rules → Create rule → Custom filter expression → Edit expression</strong>. Ελέγξτε και επικολλήστε την έκφραση. Κρατήστε τον κανόνα ανενεργό μέχρι να ελέγξετε τον server.</p>
        <ul>
            <li>Cache eligibility → <strong>Eligible for cache</strong></li>
            <li>Vary → Default behavior → <strong>Bypass caching</strong></li>
            <li>Per header configuration → <code>accept</code> → <strong>Use raw header values</strong></li>
            <li><code>accept-encoding</code> → <strong>Normalize values</strong></li>
        </ul>
        <p>Ελέγξτε τη σειρά των κανόνων. Το παραπάνω Bypass αφορά άγνωστα πεδία του Vary. Δεν προστατεύει αν λείπει ολόκληρο το Vary.</p>
        <h4>3. Ρυθμίστε τον server με ενεργό BYPASS</h4>
        <p>Κρατήστε αντίγραφα των .htaccess. Εφαρμόστε προσωρινό BYPASS και στοχευμένο purge σε όλες τις επηρεαζόμενες διαδρομές. Επιβεβαιώστε ότι δεν επιστρέφεται παλιό HIT.</p>
        <?php if (!$plugin || $plugin === 'multiple'): ?>
            <p><strong>Ενεργοποιήστε μόνο ένα από τα δύο υποστηριζόμενα plugins.</strong> Ακολουθήστε τα αντίστοιχα βήματα.</p>
        <?php endif; ?>
        <?php if ($plugin !== IU_IMAGE_CF): ?>
            <p><strong>CompressX 0.9.40 · LiteSpeed</strong> — Use rewrite rule, AVIF ON, WebP OFF, χωρίς παλιά WebP. Αφήστε το Remove private OFF. Ενεργοποιήστε και αποθηκεύστε τη ρύθμιση στο Kit. Ελέγξτε το Vary στη ρίζα και μετά επιλέξτε Remove private ON στο CompressX. Ελέγξτε το ανοικτό IfModule και τις αποκρίσεις του LiteSpeed.</p>
        <?php endif; ?>
        <?php if ($plugin !== IU_IMAGE_CX): ?>
            <p><strong>Converter for Media Free 6.7.5</strong> — Επιλέξτε WebP μέσω .htaccess, χωρίς σύνδεση CDN στο plugin. Ενεργοποιήστε και αποθηκεύστε τη ρύθμιση στο Kit. Ελέγξτε όλο το FilesMatch του wp-content, ακόμη και εικόνες χωρίς WebP. Δεν πρέπει να παραμένουν private ή X-LiteSpeed-Cache-Control: no-cache.</p>
        <?php endif; ?>
        <h4>4. Ελέγξτε την παράδοση</h4>
        <p>Πριν άρετε το BYPASS, επιβεβαιώστε δημόσια απόκριση με ακριβώς ένα Accept στο Vary, σωστό Content-Type και σωστό αρχείο. Ενεργοποιήστε τον κανόνα μόνο για τις ελεγμένες εικόνες, άρετε το BYPASS εκεί και κάντε στοχευμένο purge.</p>
        <p>Στο ίδιο URL κάντε δύο GET με υποστήριξη AVIF ή WebP και δύο χωρίς αυτήν. Ελέγξτε χωριστά για κάθε μορφή <strong>CF-Cache-Status MISS → HIT</strong>. Αν αναμειχθούν οι μορφές ή λείπει το Vary, επαναφέρετε αμέσως BYPASS και κάντε purge.</p>
        <h4>Απενεργοποίηση</h4>
        <p>Πρώτα BYPASS και purge. Στο CompressX επαναφέρετε το Remove private σε OFF και ελέγξτε private και Vary πριν το Kit OFF. Στον Converter αφήστε ενεργό το .htaccess και αποθηκεύστε Kit OFF. Επιβεβαιώστε την επιστροφή των ιδιωτικών headers και του Vary πριν αφαιρέσετε τον κανόνα και επαναφέρετε την προηγούμενη πολιτική cache.</p>
    </details>
    <?php
}

function iu_kit_render_field($field, $settings) {
    $key = $field['key'];
    $type = $field['type'];
    $value = iu_kit_field_value($field, $settings);
    $name = 'istodata_utilities_settings[' . $field['group'] . '][' . $key . ']';
    if ($key === 'image_format_cache') {
        if (!iu_kit_available($field)) return;
        if (!$value) {
            require_once __DIR__ . '/image-e2.php';
            iu_e2_panel();
            return;
        }
        $field['label'] .= ' · Legacy';
    }
    // Keep OFF available for an existing configuration or pending recovery.
    $missing_optimizer = $key === 'image_format_cache' && !$value &&
        function_exists('iu_image_optimizer') && iu_image_optimizer() === '';
    $locked = $missing_optimizer || !iu_kit_available($field);
    $parent = $field['parent'] ?? '';
    $hidden = !iu_kit_parent_enabled($field, $settings);
    $risk = $field['risk'] ?? '';
    $wide = $type !== 'bool' || $parent || ($risk && $key !== 'limit_post_revisions') ||
        in_array($key, array('typed_js', 'elementor_image_gallery', 'elementor_fragment_cache', 'elementor_atomic_interaction_breakpoints'), true);
    $class = 'field' . ($wide ? ' wide' : '') . ($risk ? ' critical' : '') .
        ($parent && $parent !== 'istodata_hosted' ? ' child' : '');
    $attrs = ' id="' . esc_attr($key) . '" aria-describedby="hint-' . esc_attr($key) . '"' .
        disabled($locked, true, false);
    if ($type !== 'types') {
        $attrs .= ' name="' . esc_attr($name) . '" data-key="' . esc_attr($key) . '"';
    }
    ?>
    <div class="<?php echo esc_attr($class); ?>" data-field="<?php echo esc_attr($key); ?>"
        <?php if ($risk): ?>data-risk="<?php echo esc_attr($risk); ?>"<?php endif; ?>
        <?php if ($parent): ?>data-parent="<?php echo esc_attr($parent); ?>"<?php endif; ?>
        <?php if ($locked): ?>data-locked<?php endif; ?>
        <?php if ($hidden): ?>hidden<?php endif; ?>>
        <?php if ($type === 'bool'): ?>
            <input type="hidden" name="<?php echo esc_attr($name); ?>" value="0" <?php disabled($locked); ?>>
            <label><input type="checkbox" value="1"<?php echo $attrs; ?> <?php checked($value); ?>>
                <span><?php echo esc_html($field['label']); ?><?php if ($risk): ?><span class="iu-risk-warning">&nbsp;<span class="dashicons dashicons-warning" aria-hidden="true"></span></span><?php elseif ($key === 'typed_js'): ?> <span class="chip legacy">Legacy</span><?php endif; ?></span></label>
        <?php elseif ($type === 'types'): ?>
            <fieldset<?php echo $attrs; ?>>
                <legend><?php echo esc_html($field['label']); ?></legend>
                <input type="hidden" name="<?php echo esc_attr($name); ?>[]" value="" <?php disabled($locked); ?>>
                <div class="choices">
                    <?php foreach (iu_kit_gallery_types() as $slug => $object): ?>
                        <label><input type="checkbox" data-key="<?php echo esc_attr($key); ?>" data-type="<?php echo esc_attr($slug); ?>"
                            name="<?php echo esc_attr($name); ?>[]" value="<?php echo esc_attr($slug); ?>"
                            <?php checked(in_array($slug, $value, true)); ?> <?php disabled($locked); ?>>
                            <?php echo esc_html($object->labels->name ?? $object->label ?? $slug); ?></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        <?php else: ?>
            <label class="text" for="<?php echo esc_attr($key); ?>"><?php echo esc_html($field['label']); ?></label>
            <?php if ($type === 'textarea'): ?>
                <textarea rows="3"<?php echo $attrs; ?>><?php echo esc_textarea($value); ?></textarea>
            <?php elseif ($type === 'url'): ?>
                <input type="url" placeholder="https://"<?php echo $attrs; ?> value="<?php echo esc_attr($value); ?>">
            <?php else: ?>
                <input type="number" step="0.1" min="0.1" <?php if (!$hidden): ?>required<?php endif; ?>
                    <?php echo $attrs; ?> value="<?php echo esc_attr($value); ?>">
            <?php endif; ?>
        <?php endif; ?>
        <div id="hint-<?php echo esc_attr($key); ?>">
            <?php if ($risk): ?><span class="screen-reader-text iu-risk-warning">Προσοχή. </span><?php endif; ?>
            <?php if ($key === 'image_format_cache' && function_exists('iu_image_status')): ?>
                <?php if ($missing_optimizer): ?>
                    <span class="chip orange"><?php echo esc_html(iu_image_status()); ?></span>
                <?php else: ?>
                    <p class="hint"><strong><?php echo esc_html(iu_image_status()); ?></strong></p>
                <?php endif; ?>
                <input type="hidden" name="iu_image_confirm" value="" data-token="<?php echo esc_attr(wp_create_nonce('iu_image_' . iu_image_optimizer())); ?>">
            <?php endif; ?>
            <?php $hint = iu_kit_field_hint($field); ?>
            <?php if ($hint !== ''): ?><p class="hint"><?php echo esc_html($hint); ?></p><?php endif; ?>
            <?php if (!$missing_optimizer) iu_kit_field_context($field, $settings, $value, $locked); ?>
        </div>
        <?php
        if (isset($field['feature'])) {
            iu_kit_compatibility_details($field['feature']);
        } elseif ($key === 'image_format_cache' && function_exists('iu_image_optimizer')) {
            iu_kit_image_guide();
        } elseif ($key === 'typed_js') {
            iu_kit_typed_example();
        }
        ?>
    </div>
    <?php
}

function iu_kit_render_fields($tab, $settings) {
    $sections = $tab === 'admin' ? array('Widgets πίνακα ελέγχου' => array()) : array();
    foreach (iu_kit_visible_fields() as $field) {
        if ($field['tab'] === $tab) {
            $sections[$field['section']][] = $field;
        }
    }
    $hosted = $tab === 'host' && !empty($settings['hosting']['istodata_hosted']);
    $subtitles = array(
        'Απόκρυψη πλαισίων επεξεργασίας' => 'Επιλέξτε τα πλαίσια που θέλετε να κρύψετε στον επεξεργαστή.',
        'Widgets' => 'Επιλέξτε ποια widgets του Kit θα είναι διαθέσιμα στον Elementor.',
        'Κατάλογος · περιορισμοί αγορών' => 'Οι περιορισμοί ισχύουν ακόμη κι όταν τα κουμπιά αγοράς παραμένουν ορατά.',
    );
    $conditional = array();
    ?>
    <nav class="jump" aria-label="Ενότητες ρυθμίσεων">
        <?php foreach (array_keys($sections) as $index => $section):
            $conditional[$index] = $tab === 'host' && $section === 'Πρόσβαση στον ιστότοπο'
                ? ' data-parent="istodata_hosted"' . ($hosted ? '' : ' hidden') : '';
            ?>
            <a href="#sec<?php echo (int) $index; ?>"<?php echo $conditional[$index]; ?>><?php echo esc_html($section); ?></a>
            <?php if ($hosted && $index === 0): ?><a href="#storage" data-parent="istodata_hosted">Χρήση αποθηκευτικού χώρου</a><?php endif; ?>
        <?php endforeach; ?>
    </nav>
    <div class="panel">
        <?php foreach (array_keys($sections) as $index => $section): ?>
            <section id="sec<?php echo (int) $index; ?>"<?php echo $conditional[$index]; ?>>
                <?php if ($tab === 'admin' && $index === 0): ?>
                    <?php iu_render_dashboard_settings($settings['dashboard'] ?? array(), $section); ?>
                <?php else: ?>
                    <div class="line"><h3><?php echo esc_html($section); ?></h3><span data-count="<?php echo (int) $index; ?>"></span></div>
                    <?php if (isset($subtitles[$section])): ?><p class="hint"><?php echo esc_html($subtitles[$section]); ?></p><?php endif; ?>
                    <div class="grid">
                        <?php foreach ($sections[$section] as $field) {
                            iu_kit_render_field($field, $settings);
                        } ?>
                    </div>
                <?php endif; ?>
            </section>
            <?php if ($hosted && $index === 0) iu_kit_storage($settings); ?>
        <?php endforeach; ?>
    </div>
    <?php
}

