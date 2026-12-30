<?php
if (PHP_SAPI !== 'cli') exit(2);
define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');
function check_library($condition, $why) {
    if (!$condition) throw new RuntimeException($why);
}
function get_option($key) {
    check_library($key === 'uploads_use_yearmonth_folders', 'Unexpected option');
    return $GLOBALS['year_month'];
}

// Mimic the grouped rows returned by WPDB without materializing a large library.
class IU_E2_Library_DB {
    public $posts = 'wp_5_posts', $postmeta = 'wp_5_postmeta', $last_error = '';
    public $calls = 0, $fail_at = 0, $limit = 0;
    public $paths = array();
    public function prepare($sql, $last, $size) {
        foreach (array($this->posts, $this->postmeta, '_wp_attached_file', 'LIMIT %d',
                       'GROUP BY a.ID', 'LEFT JOIN', 'image/jpeg', 'image/png', 'trash') as $token) {
            check_library(strpos($sql, $token) !== false, 'Unexpected SQL: ' . $token);
        }
        check_library($size > 0 && $size <= 1000, 'Unbounded query');
        return array($last, $size);
    }
    public function get_results($args, $mode) {
        check_library($mode === ARRAY_A, 'Array mode');
        if (++$this->calls === $this->fail_at) {
            $this->last_error = 'Private DB detail';
            return array();
        }
        list($last, $size) = $args;
        $rows = array();
        $start = (int) ($last / 2);
        $end = min($this->limit ?: count($this->paths), $start + $size);
        for ($i = $start; $i < $end; ++$i) {
            $file = $this->limit ? ($i % 2 ? "gallery-$i/a.jpg" : "$i.jpg") : $this->paths[$i];
            $rows[] = array('ID' => 2 * ($i + 1), 'path' => $file,
                'copies' => $file === null ? 0 : ($file === 'duplicate.jpg' ? 2 : 1));
        }
        return $rows;
    }
}

$wpdb = new IU_E2_Library_DB();
require __DIR__ . '/../includes/image-e2-scope.php';
require __DIR__ . '/../includes/image-e2-library.php';
check_library(!$wpdb->calls, 'No queries on include');
$scope = array('profile' => 'flat', 'prefix' => '/wp-content/uploads/', 'host' => 'images.example.org',
               'dirs' => array(), 'files' => array(), 'errors' => array());
foreach (array(false, true) as $year_month) {
    $wpdb->paths = array();
    $r = iu_e2_library($scope);
    check_library(!$r['total'] && !$r['percent'] && $r['suggestion'] === ($year_month ? 'ym' : 'flat'), 'Empty');
    $wpdb->paths = array($year_month ? 'x.jpg' : '2024/01/x.jpg');
    check_library(iu_e2_library($scope)['suggestion'] === 'mixed', 'Historical change');
}
$wpdb->paths = array('x.jpg', 'x-300x200.PNG', '2026/01/y.jpeg', '2026/13/z.jpg',
    'gallery/g.jpg', 'gallery/sub/a.png', 'gallery/sub/b.jpg', 'pick/x.jpg', 'pick/y.jpg',
    null, 'duplicate.jpg', '../private.jpg', '/secret/key.jpg', 'a//b.jpg');
foreach (array('flat' => 2, 'ym' => 1, 'mixed' => 3, 'selected' => 1) as $profile => $count) {
    $scope['profile'] = $profile;
    $scope['dirs'] = array('gallery/');
    $scope['files'] = $profile === 'selected' ? array('pick/x.jpg') : array();
    $r = iu_e2_library($scope);
    check_library($r['total'] === 14 && $r['ambiguous'] === 5 && $r['other'] === 6, 'Ambiguous rows');
    check_library($r['suggestion'] === 'mixed' && $r['flat'] === 2 && $r['ym'] === 1, 'Mixed history');
    check_library($r['covered'] === $count + 1 && $r['outside'] === 13 - $count, 'Coverage ' . $profile);
    check_library($r['percent'] === round(($count + 1) * 100 / 14, 1), 'Percentage');
    check_library($r['groups']['gallery/sub/'] === 2 && array_sum($r['groups']) === $r['outside'], 'Grouping');
}
$wpdb = new IU_E2_Library_DB();
$year_month = false;
$wpdb->paths = ['brand.png','art.jpg','2026/01/.hidden.jpg','2026/01/gate.php.jpg'];
$scope = ['profile'=>'selected','files'=>['brand.png'],'dirs'=>[]];
$r = iu_e2_library($scope);
check_library($r['eligible_ym']===0 && $r['suggestion']==='flat', 'Unsafe names do not suggest Mixed');
$wpdb->paths = array_merge(array_fill(0,1549,'logo.jpg'),array_fill(0,1139,'2026/01/logo.png'));
$wpdb->paths[0]='brand.png';
$r = iu_e2_library($scope);
check_library($r['covered']===1 && $r['eligible_flat']===1549 && $r['eligible_ym']===1139 &&
    $r['suggestion']==='mixed' && $scope['profile']==='selected', 'Mixed potential never changes selection');
$wpdb = new IU_E2_Library_DB();
$wpdb->limit = 100001;
$scope['profile'] = 'flat';
$scope['files'] = array();
$start = microtime(true);
$r = iu_e2_library($scope);
check_library($wpdb->calls === 101 && $r['covered'] === 50001 && $r['outside'] === 50000, 'Large library');
check_library(count($r['groups']) <= 11 && array_sum($r['groups']) === 50000, 'Bounded grouping');
printf("100001 simulated attachments, %d pages, %.3f s, %d peak bytes\n", $wpdb->calls, microtime(true)-$start, memory_get_peak_usage(true));
$wpdb->fail_at = $wpdb->calls + 2;
$r = iu_e2_library($scope);
check_library($r['errors'] && !$r['total'] && strpos(serialize($r), 'Private DB detail') === false, 'Partial scan');
echo "E2 library checks passed\n";
