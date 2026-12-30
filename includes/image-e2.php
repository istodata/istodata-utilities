<?php
defined('ABSPATH') || exit;

// Only the Performance panel and its authenticated AJAX action load this file.
function iu_e2_allowed() {
    return current_user_can('manage_options') && iu_is_istodata_user();
}

function iu_e2_legacy() {
    return iu_image_owner() || get_option('iu_image_recovery');
}

function iu_e2_profiles() {
    return array(
        'flat' => 'Flat · απευθείας στα uploads',
        'ym' => 'Year/Month · έτος και μήνας',
        'mixed' => 'Mixed · και οι δύο δομές',
        'selected' => 'Selected · συγκεκριμένες δημόσιες εικόνες',
    );
}

function iu_e2_optimizer_label($plugin) {
    $labels = array(IU_IMAGE_CX => 'CompressX', IU_IMAGE_CF => 'Converter for Media');
    if (!isset($labels[$plugin])) return iu_image_settings_error($plugin, false);
    $file = WP_PLUGIN_DIR . '/' . $plugin;
    $version = is_readable($file) ? get_file_data($file, array('v'=>'Version'))['v'] : '';
    return trim($labels[$plugin] . ' ' . $version);
}

function iu_e2_ajax() {
    if (!iu_e2_allowed() || !check_ajax_referer('iu_e2', 'nonce', false)) {
        wp_send_json_error('Ανανεώστε τη σελίδα και ελέγξτε τα δικαιώματά σας.', 403);
    }
    if (iu_e2_legacy()) wp_send_json_error('Προηγείται η ασφαλής απενεργοποίηση της ρύθμισης Legacy.', 409);

    require_once __DIR__ . '/image-e2-scope.php';
    require_once __DIR__ . '/image-e2-library.php';
    require_once __DIR__ . '/image-e2-preflight.php';
    $request = wp_unslash($_POST);
    foreach (array('profile','urls','dirs','proof','mode') as $key) {
        if (!is_string($request[$key] ?? null) || strlen($request[$key]) > 16384) {
            wp_send_json_error('Ελέγξτε τα πεδία και το μέγεθος της λίστας.', 400);
        }
    }
    if (!in_array($request['mode'], array('check','generate'), true) ||
        !isset(iu_e2_profiles()[$request['profile']]) || ($request['profile'] !== 'selected' && $request['urls'] !== '')) {
        wp_send_json_error('Μη έγκυρο προφίλ ή αίτημα.', 400);
    }
    $input = array_intersect_key($request, array_flip(array('profile','dirs','urls')));
    $uploads = wp_get_upload_dir();
    $scope = iu_e2_scope($input, $uploads['baseurl'] ?? '');
    $errors = $scope['errors'];
    if (is_multisite() || !empty($uploads['error']) || empty($uploads['basedir']) ||
        untrailingslashit(home_url()) !== 'https://' . ($scope['host'] ?? '')) {
        $errors[] = 'Απαιτείται ένας ιστότοπος HTTPS με τοπικά uploads στο ίδιο hostname.';
    }
    if ($errors) wp_send_json_error(implode("\n", $errors), 400);

    $plugin = iu_image_optimizer();
    $optimizer = iu_e2_optimizer_label($plugin);
    $rules = iu_e2_rules($scope);
    $id = substr(hash('sha256', wp_json_encode(array($optimizer, $rules))), 0, 12);
    $action = 'iu_e2_public_' . $id;
    $generate = $request['mode'] === 'generate';
    if ($generate && (($request['public'] ?? '') !== '1' || !wp_verify_nonce($request['proof'], $action) ||
        get_option('iu_e2_selection') !== $input)) {
        wp_send_json_error('Η επιλογή ή ο optimizer άλλαξε. Επαναλάβετε τον έλεγχο.', 409);
    }
    // Coverage is advisory. Generation always repeats the independent safety checks.
    $library = $generate ? null : iu_e2_library($scope);
    $errors = array_merge(iu_e2_length_errors($rules),
        iu_e2_preflight($scope, $uploads['basedir'], $plugin));
    if (iu_e2_legacy() || iu_image_optimizer() !== $plugin) {
        wp_send_json_error('Οι ρυθμίσεις άλλαξαν. Ανανεώστε τη σελίδα.', 409);
    }
    // A validated selection is a draft, never an activation flag or durable consent.
    if (!$generate && get_option('iu_e2_selection') !== $input &&
        !update_option('iu_e2_selection', $input, false) && get_option('iu_e2_selection') !== $input) {
        wp_send_json_error('Η αποθήκευση της επιλογής απέτυχε.', 500);
    }
    $warnings = array_values(array_unique(array_merge($scope['warnings'], $library['errors'] ?? array())));
    $status = $warnings ? 'WARNING' : 'PASS';
    foreach ($errors as $error) {
        if (strpos($error, 'UNVERIFIED · ') !== 0) {
            $status = 'BLOCKED';
            break;
        }
        $status = 'UNVERIFIED';
    }
    wp_send_json_success(array(
        'status' => $status, 'scope' => iu_e2_profiles()[$scope['profile']] .
            ($scope['dirs'] ? ' + πρόσθετοι φάκελοι' : ''),
        'id' => $id, 'optimizer' => $optimizer, 'missingOptimizer' => !$plugin, 'library' => $library,
        'errors' => array_values(array_unique($errors)), 'warnings' => $warnings,
        'lengths' => array_map('strlen', $rules),
        'proof' => $errors ? '' : wp_create_nonce($action),
        'rules' => $generate && !$errors ? $rules : array(),
    ));
}

function iu_e2_panel() {
    if (!iu_e2_allowed() || iu_e2_legacy()) return;
    $saved = (array) get_option('iu_e2_selection', array());
    $profile = $saved['profile'] ?? (get_option('uploads_use_yearmonth_folders') ? 'ym' : 'flat');
    $plugin = iu_image_optimizer();
    $problem = iu_image_settings_error($plugin, false);
    $state = !$problem ? 'Δεν έχει ελεγχθεί' : (strpos($problem, 'UNVERIFIED · ') === 0 ? 'UNVERIFIED' : 'BLOCKED');
    ?>
    <div class="field wide iu-e2" data-field="image_format_cache" id="image_format_cache" tabindex="-1"
         data-nonce="<?php echo esc_attr(wp_create_nonce('iu_e2')); ?>">
        <strong>Συμβατότητα εικόνων με την cache του CDN</strong>
        <p>Το Kit δημιουργεί τέσσερις κανόνες για δημόσιες εικόνες JPG, JPEG και PNG. Τους εφαρμόζετε στο Cloudflare. Το Kit δεν αλλάζει τις ρυθμίσεις του server ή του CDN.</p>
        <p><strong id="iu-e2-optimizer"<?php if (!$plugin) echo ' class="chip orange"'; ?>><?php echo esc_html(iu_e2_optimizer_label($plugin)); ?></strong>
            <span id="iu-e2-state"<?php if (!$plugin) echo ' hidden'; ?> class="chip <?php echo $problem ? 'orange' : ''; ?>"><?php if ($plugin) echo esc_html($state); ?></span></p>
        <p id="iu-e2-initial"><?php echo esc_html($plugin && $plugin !== 'multiple' ? preg_replace('/^UNVERIFIED · /', '', $problem) : ''); ?></p>
        <div class="iu-e2-inputs">
            <label for="iu-e2-profile">Ποιες εικόνες είναι δημόσιες;</label>
            <select id="iu-e2-profile" autocomplete="off">
                <?php foreach (iu_e2_profiles() as $key => $label): ?>
                    <option value="<?php echo esc_attr($key); ?>" <?php selected($profile, $key); ?>><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </select>
            <p>Ο έλεγχος προτείνει προφίλ από τη Βιβλιοθήκη Πολυμέσων και τη ρύθμιση του WordPress. Η επιλογή παραμένει δική σας. Εξαιρούνται κρυφά ονόματα και διπλές επεκτάσεις εκτελέσιμων scripts.</p>
            <div id="iu-e2-selected" <?php if ($profile !== 'selected') echo 'hidden'; ?>>
                <label for="iu-e2-urls">Πλήρη URL πρωτότυπων εικόνων, ένα ανά γραμμή</label>
                <textarea id="iu-e2-urls" rows="3" dir="ltr" spellcheck="false" maxlength="16384"><?php echo esc_textarea($saved['urls'] ?? ''); ?></textarea>
                <p>Προσθέστε χωριστά κάθε επιθυμητό μέγεθος, χωρίς παραμέτρους URL.</p>
            </div>
            <details <?php if (!empty($saved['dirs'])) echo 'open'; ?>>
                <summary>Πρόσθετοι δημόσιοι υποκατάλογοι</summary>
                <label for="iu-e2-dirs">Μία διαδρομή ανά γραμμή, σε σχέση με τα uploads</label>
                <textarea id="iu-e2-dirs" rows="3" dir="ltr" placeholder="gallery/" spellcheck="false" maxlength="16384"><?php echo esc_textarea($saved['dirs'] ?? ''); ?></textarea>
                <p>Κάθε φάκελος επεκτείνει την επιλογή, ακόμη και για συγκεκριμένα URL. Καλύπτονται οι σημερινές και μελλοντικές εικόνες μόνο στο δηλωμένο επίπεδο.</p>
            </details>
            <button type="button" class="button" id="iu-e2-check">Έλεγχος συμβατότητας</button>
            <p>Ο έλεγχος αποθηκεύει μόνο την επιλογή. Η παραγωγή κανόνων δεν ενεργοποιεί το Cloudflare. Επαληθεύστε χωριστά την παράδοση ανά Accept.</p>
        </div>
        <div id="iu-e2-library"></div>
        <div id="iu-e2-issues"></div>
        <div id="iu-e2-approval" hidden>
            <label><input id="iu-e2-public" type="checkbox" autocomplete="off">
                Βεβαιώνω ότι οι εικόνες και τα παράγωγά τους είναι δημόσια, έχουν το ίδιο περιεχόμενο για όλους ανεξάρτητα από σύνδεση ή cookies και ότι στα επιλεγμένα επίπεδα θα προστίθενται μόνο δημόσιες εικόνες.</label>
            <button id="iu-e2-generate" type="button" class="button button-primary" disabled>Δημιουργία κανόνων</button>
        </div>
        <p id="iu-e2-status" role="status" aria-live="polite"></p>
        <div id="iu-e2-output"></div>
        <details class="iu-cdn-guide">
            <summary>Οδηγίες εφαρμογής, ελέγχου και επαναφοράς</summary>
            <h4>Πριν από την εφαρμογή</h4>
            <p>Αποκλείστε ιδιωτικά downloads, αρχεία επισκεπτών και περιεχόμενο που εξαρτάται από cookies. Τα άγνωστα cookies μπορεί να λάβουν κοινή απόκριση. Ελέγξτε χωριστά πρωτότυπα και παράγωγα. Κρατήστε αντίγραφο της σειράς και των ρυθμίσεων των κανόνων.</p>
            <p>Εφαρμόστε BYPASS και στοχευμένο purge σε όλα τα επηρεαζόμενα URL. Ελέγξτε ότι δεν επιστρέφεται HIT. Με native rewrite διατηρήστε στο CompressX AVIF ON, WebP OFF και Remove private OFF ή στον Converter WebP, private και LiteSpeed no-cache.</p>
            <h4>Στο Cloudflare</h4>
            <p>Στη σωστή ζώνη επιλέξτε Caching → Cache Rules → Create rule → Custom filter expression → Edit expression. Δημιουργήστε συνολικά τέσσερις κανόνες, με την ακόλουθη σειρά.</p>
            <p><strong>Cache Rules</strong></p>
            <ol>
                <li>Vary — Eligible for cache. Vary → Default behavior → Bypass caching. Accept → Use raw header values. Accept-Encoding → Normalize values. Browser TTL → Respect origin.</li>
                <li>Excluded — Bypass cache.</li>
            </ol>
            <p><strong>Cache Response Rules</strong></p>
            <ol>
                <li>Guard — Add directive → no-store. Cloudflare only ON.</li>
                <li>Private — Remove directive → private. Cloudflare only ON.</li>
            </ol>
            <p>Ενεργοποιήστε τον κανόνα Private τελευταίο.</p>
            <p>Αφήστε αμετάβλητα το global Browser Cache TTL, το Edge TTL και το cache key. Με τις εκφράσεις της 3.1.1, αν οι υπόλοιπες ρυθμίσεις είναι σωστές, αρκεί να ορίσετε Browser TTL → Respect origin στον Vary. Με τις εκφράσεις της 3.1.0 αντικαταστήστε και τους τέσσερις κανόνες μετά από BYPASS και purge. Δώστε προτεραιότητα στα BYPASS προστασίας.</p>
            <h4>Επαλήθευση</h4>
            <p>Δοκιμάστε και ρητό q=0 για AVIF και WebP. Ο native κανόνας μπορεί να αναγνωρίσει το format παρότι ο browser το απορρίπτει. Αν λάβετε το απαγορευμένο format, διατηρήστε BYPASS και καταγράψτε την απόκλιση.</p>
            <p>Πριν άρετε το προσωρινό BYPASS, επιβεβαιώστε με GET τα σωστά bytes, Content-Type, Cache-Control: private και Vary: Accept. Μετά, ελέγξτε MISS → HIT χωριστά με και χωρίς αποδοχή AVIF ή WebP και με αντίστροφη σειρά. Στις αποκρίσεις MISS και HIT προς τον browser επιβεβαιώστε Cache-Control: private και Vary: Accept. Αν λείπει το private, επαναφέρετε το BYPASS και ελέγξτε το Browser TTL στον Vary. Χωρίς αυτή τη ρύθμιση στον Vary, το Cloudflare μπορεί να αφαιρέσει το private από την απόκριση προς τον browser ακόμη και με Cloudflare only ON. Μετά από αλλαγή εικόνας ή παραγώγου κάντε purge στα αρχικά URL όλων των μεγεθών και επαναλάβετε.</p>
            <h4>Αλλαγές και επαναφορά</h4>
            <p>Πριν αλλάξετε πρόσβαση, φακέλους ή optimizer, εφαρμόστε BYPASS στην παλιά και νέα εμβέλεια, απενεργοποιήστε το Private και κάντε purge με τον Vary και το Respect origin ακόμη ενεργά. Ελέγξτε ότι καμία παραλλαγή δεν δίνει HIT. Αποσύρετε τους άλλους κανόνες και ελέγξτε τα native headers πριν επαναφέρετε την προηγούμενη πολιτική. Η απενεργοποίηση ή διαγραφή του Kit δεν καταργεί τους κανόνες στο Cloudflare.</p>
        </details>
        <noscript>Ο έλεγχος απαιτεί JavaScript.</noscript>
    </div>
    <?php
}
