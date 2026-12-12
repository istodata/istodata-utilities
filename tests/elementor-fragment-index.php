<?php
/** Offline index lifecycle with real fragment writes and simulated WordPress storage. */
require __DIR__ . '/elementor-fragment-query.php';

function get_post($id) { return $id === 30 && empty($GLOBALS['deleted']); }

$wpdb = new class {
    public $options = 'options';
    public $replace_before_delete;
    public function esc_like($prefix) { return $prefix; }
    public function prepare($sql, $key) { return $key; }
    public function get_var($key) { return $GLOBALS['options'][$key] ?? null; }
    public function get_results($pattern) {
        $rows = array();
        foreach ($GLOBALS['options'] as $name => $value) {
            if (strpos($name, rtrim($pattern, '%')) === 0) {
                $rows[] = (object) array('option_name' => $name, 'option_value' => $value);
            }
        }
        return $rows;
    }
    public function delete($table, $where, $formats) {
        $name = $where['option_name'];
        if ($name === $this->replace_before_delete) $GLOBALS['options'][$name] = time() . ':new-owner';
        if (($GLOBALS['options'][$name] ?? null) !== $where['option_value']) return 0;
        unset($GLOBALS['options'][$name]);
        return 1;
    }
};

function check_index($expected, $case) {
    $method = new ReflectionMethod('IU_Elementor_Fragment_Cache', 'active_elements');
    if (count($method->invoke(null)) !== $expected) throw new RuntimeException($case);
}

$options = $transients = array();
$fixture_media_count = 0;
request_fragment(array());
$desktop = array_key_first($transients);
$_SERVER['HTTP_USER_AGENT'] = 'iPhone Mobile';
request_fragment(array());
if (count($transients) !== 2) throw new RuntimeException('Missing device variant');
check_index(1, 'Duplicate variants');
unset($transients[$desktop]);
check_index(1, 'Second variant still fresh');
$phone = array_key_first($transients);
$transients[$phone]['fresh_until'] = time() - 1;
check_index(0, 'Stale grace shown as fresh');
unset($transients[$phone]);
check_index(0, 'Evicted object still listed');
request_fragment(array());
check_index(1, 'Rebuild missing');
$deleted = true;
check_index(0, 'Deleted document still listed');
$deleted = false;
$hash = md5('30:query-fixture');
$fence = 'iu_fragment_epoch_' . $hash;
$uuid = '00000000-0000-4000-8000-000000000001';
$options[$fence] = (time() - 10) . ':' . $uuid;
check_index(0, 'Selective purge still listed');
request_fragment(array());
check_index(1, 'Rebuild after selective purge missing');
IU_Elementor_Fragment_Cache::cleanup_index();
check_index(1, 'Cleanup removed current fence');
$options[IU_Elementor_Fragment_Cache::EPOCH] = time() . ':' . $uuid;
check_index(0, 'Global invalidation still listed');
$prefix = IU_Elementor_Fragment_Cache::INDEX_PREFIX;
$expired = $prefix . (time() - 1) . '_' . $phone;
$lock = 'iu_frag_lock_' . $hash;
$race = 'iu_frag_lock_' . md5('race');
$old = 'iu_fragment_epoch_' . md5('legacy');
$current = 'iu_fragment_epoch_' . md5('current');
$options[$expired] = '{}';
$options[$prefix . $hash] = serialize(array(30, 'query-fixture'));
$options[$lock] = $options[$race] = (time() - 180) . ':abandoned';
$wpdb->replace_before_delete = $race;
$options[$old] = $uuid;
$options[$current] = time() . ':' . $uuid;
IU_Elementor_Fragment_Cache::cleanup_index();
foreach (array($expired, $prefix . $hash, $lock, $old, $fence) as $name) {
    if (isset($options[$name])) throw new RuntimeException('Obsolete option retained ' . $name);
}
if (!isset($options[$race], $options[$current])) throw new RuntimeException('New owner or fence removed');
request_fragment(array());
check_index(1, 'Rebuild after global purge missing');
$options[$fence] = (time() - 10) . ':' . $uuid;
request_fragment(array());
IU_Elementor_Fragment_Cache::cleanup_index();
if (!isset($options[$fence])) throw new RuntimeException('Cleanup invalidated a new build using an older fence');
check_index(1, 'Current variant lost during cleanup');
echo "PASS fresh variants, eviction, document removal, purges and safe index cleanup\n";
