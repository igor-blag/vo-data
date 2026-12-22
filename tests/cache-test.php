<?php
require __DIR__ . '/schedule-bootstrap.php';

$checks = 0;
function check($condition, $label) {
    global $checks;
    $checks++;
    if (!$condition) throw new RuntimeException("FAIL: $label");
}

$current_year = vo_data_academic_year();

// Flush without WP Fastest Cache: version bump + dashboard transients only.
$GLOBALS['options'] = ['vo_data_cache_version' => 5];
$GLOBALS['transients'] = [
    'vo_data_dashboard_cache' => 'base',
    'vo_data_dashboard_cache_' . $current_year => 'current',
    'vo_data_dashboard_cache_2099' => 'affected',
    'vo_data_dashboard_cache_2098' => 'unaffected',
    'vo_data_res_v5_1_2099_0_0_0' => 'versioned',
];
delete_transient('vo_data_dashboard_cache');
set_transient('vo_data_dashboard_cache', 'base', 3600);
set_transient('vo_data_dashboard_cache_' . $current_year, 'current', 3600);
set_transient('vo_data_dashboard_cache_2099', 'affected', 3600);
set_transient('vo_data_dashboard_cache_2098', 'unaffected', 3600);
set_transient('vo_data_res_v5_1_2099_0_0_0', 'versioned', 3600);

vo_data_flush_cache([2099, 2099, 'bad', 0]);

check(vo_data_cache_version() === 6, 'flush bumps cache version');
check(get_transient('vo_data_dashboard_cache') === false, 'flush deletes legacy dashboard transient');
check(get_transient('vo_data_dashboard_cache_' . $current_year) === false, 'flush deletes current-year dashboard transient');
check(get_transient('vo_data_dashboard_cache_2099') === false, 'flush deletes affected-year dashboard transient');
check(get_transient('vo_data_dashboard_cache_2098') === 'unaffected', 'flush keeps unrelated dashboard transient');
check(get_transient('vo_data_res_v5_1_2099_0_0_0') === 'versioned', 'old versioned transients expire naturally');

// Flush with WP Fastest Cache available: must trigger WPFC purge as well.
$GLOBALS['wpfc_calls'] = 0;
if (!function_exists('wpfc_clear_all_cache')) {
    function wpfc_clear_all_cache() { $GLOBALS['wpfc_calls']++; }
}
vo_data_flush_cache();
check(vo_data_cache_version() === 7, 'flush with WPFC still bumps version');
check($GLOBALS['wpfc_calls'] === 1, 'flush calls wpfc_clear_all_cache when available');

// Appeals visibility change goes through the same cache invalidation helper.
$GLOBALS['options']['vo_data_schedule_appeals'] = [];
set_transient('vo_data_dashboard_cache_2027', 'stale', 3600);
$before = vo_data_cache_version();
check(vo_data_schedule_set_appeals_visibility(2027, true) === true, 'appeals visibility saved');
check(vo_data_cache_version() === $before + 1, 'appeals visibility bumps cache version');
check(get_transient('vo_data_dashboard_cache_2027') === false, 'appeals visibility deletes dashboard transient for year');
check($GLOBALS['wpfc_calls'] === 2, 'appeals visibility purges WPFC');

echo "PASS: $checks cache invalidation checks\n";
