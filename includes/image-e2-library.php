<?php
defined('ABSPATH') || exit;

// Called only by the explicit E2 diagnostic. Never load attachment objects,
// _wp_attachment_metadata, or multisite paths outside the current blog.
function iu_e2_library($scope) {
    global $wpdb;

    $result = array(
        'total' => 0, 'covered' => 0, 'outside' => 0, 'percent' => 0,
        'eligible_flat' => 0, 'eligible_ym' => 0,
        'groups' => array(), 'flat' => 0, 'ym' => 0, 'other' => 0, 'ambiguous' => 0,
        'suggestion' => get_option('uploads_use_yearmonth_folders') ? 'ym' : 'flat',
        'errors' => array(),
    );
    $empty = $result;
    // Compare the two standard levels without carrying Selected or extra paths.
    $standard = ['profile'=>'mixed', 'dirs'=>[], 'files'=>[]];
    $last = 0;
    $batch = 1000;
    $deadline = microtime(true) + 10;
    $groups = array();
    $overflow = 0;

    do {
        // Page IDs before joining so duplicate metadata cannot consume a page
        // or count one attachment twice. Bound the text retrieved for bad rows.
        $sql = $wpdb->prepare(
            "SELECT a.ID, COUNT(m.meta_id) AS copies, MIN(LEFT(m.meta_value, 1025)) AS path
             FROM (
                SELECT ID FROM {$wpdb->posts}
                WHERE ID > %d AND post_type = 'attachment' AND post_status <> 'trash'
                AND post_mime_type IN ('image/jpeg','image/png','image/jpg')
                ORDER BY ID LIMIT %d
             ) AS a
             LEFT JOIN {$wpdb->postmeta} AS m
                ON m.post_id = a.ID AND m.meta_key = '_wp_attached_file'
             GROUP BY a.ID ORDER BY a.ID",
            $last, $batch
        );
        $rows = $wpdb->get_results($sql, ARRAY_A);
        if (!is_array($rows) || $wpdb->last_error) {
            $empty['errors'][] = 'Δεν ολοκληρώθηκε η ανάγνωση της Βιβλιοθήκης πολυμέσων. Επαναλάβετε τον έλεγχο.';
            return $empty;
        }
        foreach ($rows as $row) {
            $last = (int) $row['ID'];
            $path = (string) $row['path'];
            $result['total']++;
            if ((int) $row['copies'] !== 1 || strlen($path) > 1024 ||
                !preg_match('~\.(?:jpe?g|png)$~iD', $path) ||
                preg_match('~(?:^/|//|(?:^|/)\.{1,2}/|[\x00-\x1f\x7f:%;?#])~', $path) ||
                strpos($path, '\\') !== false) {
                $result['ambiguous']++;
                $group = 'Χωρίς σαφή σχετική διαδρομή';
            } else {
                $slash = strrpos($path, '/');
                $group = $slash === false ? 'Ρίζα uploads' : substr($path, 0, $slash + 1);
                if ($slash === false) {
                    $result['flat']++;
                } elseif (preg_match('~^(?!0000)[0-9]{4}/(?:0[1-9]|1[0-2])/$~D', $group)) {
                    $result['ym']++;
                } else {
                    $result['other']++;
                }
                if (iu_e2_match($standard, $path)) {
                    $result[$slash === false ? 'eligible_flat' : 'eligible_ym']++;
                }
                if (iu_e2_match($scope, $path)) {
                    $result['covered']++;
                    continue;
                }
            }
            if (isset($groups[$group]) || count($groups) < 1000) {
                $groups[$group] = ($groups[$group] ?? 0) + 1;
            } else {
                $overflow++;
            }
        }
        if (count($rows) === $batch && microtime(true) >= $deadline) {
            $empty['errors'][] = 'Η μέτρηση κάλυψης ξεπέρασε το χρονικό όριο. Δεν υπάρχουν πλήρη αποτελέσματα.';
            return $empty;
        }
    } while (count($rows) === $batch);

    $result['outside'] = $result['total'] - $result['covered'];
    if ($result['total']) {
        $result['percent'] = round(100 * $result['covered'] / $result['total'], 1);
    }
    arsort($groups);
    $result['groups'] = array_slice($groups, 0, 10, true);
    $overflow += array_sum(array_slice($groups, 10));
    if ($overflow) {
        $result['groups']['Λοιπές διαδρομές'] = $overflow;
    }
    if (($result['suggestion'] === 'ym' && $result['eligible_flat']) ||
        ($result['suggestion'] === 'flat' && $result['eligible_ym'])) {
        $result['suggestion'] = 'mixed';
    }
    return $result;
}
