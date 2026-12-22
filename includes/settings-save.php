<?php
defined('ABSPATH') || exit;

// Compare only the controls owned by this form. Changes in other tabs can be merged.
function iu_kit_snapshot($tab, $settings) {
    $values = array('tab' => $tab);
    foreach (iu_kit_visible_fields() as $field) {
        if ($field['tab'] !== $tab) continue;
        $values[$field['key']] = iu_kit_field_value($field, $settings);
        if ($field['type'] === 'types') {
            // A reactivated post type must not look like a choice the user cleared.
            $values['gallery_choices'] = array_keys(iu_kit_gallery_types());
            sort($values['gallery_choices']);
        }
    }
    if ($tab === 'admin') {
        foreach (iu_dashboard_catalog() as $id => $title) {
            foreach (array('istodata', 'others') as $group) {
                if (iu_dashboard_can_edit($id, $group)) {
                    $values['widgets'][$id][$group] = iu_dashboard_visible($settings['dashboard'] ?? array(), $id, $group);
                }
            }
        }
    }
    return hash('sha256', serialize($values));
}

// The renderer emits explicit 0/1 pairs. An absent input is never an instruction to clear a key.
function iu_kit_merge_form($tab, $settings, $draft = false) {
    $form = wp_unslash($_POST['istodata_utilities_settings'] ?? array());
    if (!is_array($form)) return new WP_Error('iu_incomplete', 'Η φόρμα είναι ελλιπής. Ανανεώστε τη σελίδα.');
    $fields = array();
    foreach (iu_kit_visible_fields() as $field) {
        if ($field['tab'] === $tab) $fields[$field['key']] = $field;
    }
    if (!$fields) return new WP_Error('iu_forbidden', 'Η ενότητα δεν είναι διαθέσιμη.');

    foreach ($fields as $key => $field) {
        $group = $field['group'];
        if (!isset($form[$group][$key])) continue;
        if (isset($field['parent'])) {
            $parent = $field['parent'];
            if (!isset($fields[$parent])) continue;
            $parent_group = $fields[$parent]['group'];
            $enabled = $form[$parent_group][$parent] ?? (!empty($settings[$parent_group][$parent]) ? '1' : '0');
            if ($enabled !== '1') continue;
        }
        $input = $form[$group][$key];
        $old = iu_kit_field_value($field, $settings);
        if ($field['type'] === 'types') {
            if (!is_array($input) || !$input) {
                if ($draft) continue;
                return new WP_Error('iu_invalid', 'Ελέγξτε το πεδίο «' . $field['label'] . '».', $key);
            }
            $allowed = iu_kit_gallery_types();
            // Preserve selections whose post types are temporarily unregistered.
            $value = array_values(array_diff((array) $old, array_keys($allowed)));
            foreach ($input as $slug) {
                if ($slug === '') continue;
                if (!is_string($slug) || sanitize_key($slug) !== $slug || !isset($allowed[$slug])) {
                    if ($draft) continue;
                    return new WP_Error('iu_invalid', 'Ελέγξτε το πεδίο «' . $field['label'] . '».', $key);
                }
                if (!in_array($slug, $value, true)) $value[] = $slug;
            }
            if (!array_diff($value, $old) && !array_diff($old, $value)) continue;
        } elseif (!is_string($input)) {
            if ($draft) continue;
            return new WP_Error('iu_invalid', 'Ελέγξτε το πεδίο «' . $field['label'] . '».', $key);
        } elseif ($field['type'] === 'bool') {
            if ($input !== '0' && $input !== '1') {
                if ($draft) continue;
                return new WP_Error('iu_invalid', 'Ελέγξτε το πεδίο «' . $field['label'] . '».', $key);
            }
            $value = $input === '1';
            if ($key === 'image_format_cache' && $value && !$old) {
                if ($draft) continue;
                return new WP_Error('iu_invalid', 'Η λειτουργία Legacy δεν ενεργοποιείται από νέα εγκατάσταση.', $key);
            }
            if ($key === 'limit_post_revisions' && $old !== $value) {
                if ($value) {
                    $settings[$group]['revision_limit_confirmed'] = true;
                } else {
                    unset($settings[$group]['revision_limit_confirmed']);
                }
            }
            if ($key === 'elementor_social_share_widget' && $old !== $value) {
                $settings['optimizations'][$key] = $value;
            }
        } else {
            if (str_replace("\r\n", "\n", $input) === str_replace("\r\n", "\n", (string) $old)) continue;
            $value = $input;
            if (!$draft && $field['type'] === 'url') {
                $input = trim($input);
                $value = esc_url_raw($input, array('http', 'https'));
                if ($input !== '' && (!preg_match('~^https?://~i', $input) || !$value || !wp_parse_url($input, PHP_URL_HOST) || preg_match('/\s/', $input))) {
                    return new WP_Error('iu_invalid', 'Συμπληρώστε έγκυρο σύνδεσμο HTTP ή HTTPS για τον οδηγό διαχείρισης.', $key);
                }
            } elseif (!$draft && $field['type'] === 'number') {
                if (!preg_match('/^\d*(?:\.\d0*)?$/D', $input) || !is_finite((float) $input) || (float) $input < 0.1) {
                    return new WP_Error('iu_invalid', 'Το όριο χώρου πρέπει να είναι τουλάχιστον 0,1 GB με βήμα 0,1.', $key);
                }
            } elseif (!$draft && $field['type'] === 'textarea') {
                $value = sanitize_textarea_field($input);
            }
        }
        if ($value !== $old) $settings[$group][$key] = $value;
    }

    if ($tab === 'admin' && !empty($form['dashboard']['visibility']) && is_array($form['dashboard']['visibility'])) {
        $dashboard = $settings['dashboard'] ?? array();
        $updated = iu_save_dashboard_settings($dashboard, array('visibility' => $form['dashboard']['visibility']));
        foreach ($updated['visibility'] ?? array() as $id => $groups) {
            foreach ((array) $groups as $group => $visible) {
                if ($visible !== iu_dashboard_visible($dashboard, $id, $group)) {
                    $settings['dashboard']['visibility'][$id][$group] = $visible;
                }
            }
        }
    }
    if ($tab === 'host' && ($form['hosting']['istodata_hosted'] ?? null) === '0') {
        $settings['hosting']['site_suspended'] = false;
    }
    return $settings;
}

function iu_kit_draft($tab, $settings) {
    $draft = iu_kit_merge_form($tab, $settings, true);
    if ($tab === 'perf' && !is_wp_error($draft)) {
        $draft['hosting']['image_format_cache'] = $settings['hosting']['image_format_cache'] ?? false;
    }
    return is_wp_error($draft) ? $settings : $draft;
}

// The settings controller verifies the nonce and the visible tab before dispatch.
function iu_kit_save($tab, $settings) {
    $current = get_option('istodata_utilities_settings', $settings);
    if (!current_user_can('manage_options') || ($tab === 'host' && !iu_is_istodata_user())) {
        return new WP_Error('iu_forbidden', 'Δεν έχετε πρόσβαση σε αυτή την ενότητα.');
    }
    $image_input = $tab === 'perf' ? ($_POST['istodata_utilities_settings']['hosting']['image_format_cache'] ?? null) : null;
    if ($image_input !== null && !iu_is_istodata_user()) {
        return new WP_Error('iu_forbidden', 'Δεν έχετε πρόσβαση σε αυτή την ενότητα.');
    }
    if (($_POST['iu_complete'] ?? '') !== '1' || !is_string($_POST['iu_snapshot'] ?? null)) {
        return new WP_Error('iu_incomplete', 'Η φόρμα δεν υποβλήθηκε ολόκληρη. Δεν αποθηκεύτηκαν αλλαγές.');
    }
    if (!hash_equals(iu_kit_snapshot($tab, $current), $_POST['iu_snapshot'])) {
        return new WP_Error('iu_conflict', 'Οι ρυθμίσεις της ενότητας άλλαξαν. Ανανεώστε τη σελίδα πριν συνεχίσετε.');
    }
    $next = iu_kit_merge_form($tab, $current);
    if (is_wp_error($next)) return $next;
    if ($tab === 'perf' && !empty($current['additional']['typed_js']) && empty($next['additional']['typed_js'])
        && !iu_kit_remember_typed_js($current)) {
        return new WP_Error('iu_write_failed', 'Δεν αποθηκεύτηκαν οι αλλαγές. Δεν ήταν δυνατή η διατήρηση της πρόσβασης στο Typed.js.');
    }
    if ($image_input !== null &&
        ($image_input === '1') !== (!empty($current['hosting']['image_format_cache']) || (bool) get_option('iu_image_recovery'))) {
        return iu_image_save($next, $current);
    }
    if ($next === $current || update_option('istodata_utilities_settings', $next)) return true;
    return new WP_Error('iu_write_failed', 'Η αποθήκευση απέτυχε. Οι αλλαγές σας παραμένουν στη φόρμα.');
}
