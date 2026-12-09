<?php
// Cruise countdown planner: stage maths, every item has text, no cruise line rule or number is asserted.
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/cruise_plan.php';
$fail = 0;
$chk = function (bool $ok, string $m) use (&$fail) { if (!$ok) { echo "FAIL $m\n"; $fail++; } };
$chk(rmt_cp_days_to('2026-12-25', '2026-12-05') === 20, 'days to');
$chk(rmt_cp_days_to('2026-12-01', '2026-12-05') === -4, 'days past');
foreach ([[200, 0], [90, 0], [89, 1], [30, 1], [29, 2], [8, 2], [7, 3], [1, 3], [0, 4], [-5, 4]] as [$d, $want]) {
    $chk(rmt_cp_stage_index($d) === $want, "stage for $d");
}
$keys = [];
foreach (rmt_cp_stages() as $s) foreach ($s['items'] as [$k, $t, $d]) {
    $chk($k !== '' && !isset($keys[$k]), "key $k unique"); $keys[$k] = 1;
    $chk(strlen($t) > 10 && strlen($d) > 30, "text $k");
    $chk(!preg_match('/[\x{2013}\x{2014}]/u', $t . $d), "no dashes $k");
}
foreach (['Wonder of the Seas' => 'royal', 'Sun Princess' => 'princess', 'ms Rotterdam' => 'holland',
          'Norwegian Encore' => 'norwegian', 'Pride of America' => 'norwegian', 'Disney Wish' => null, 'Carnival Jubilee' => 'carnival', 'Mardi Gras' => 'carnival', 'Carnival' => null, 'Pacific Princess Dream' => null] as $ship => $want) {
    $chk(rmt_cp_line($ship) === $want, "line for $ship");
}
foreach (RMT_CRUISE_LINE_RULES as $k => $r) {
    $chk(str_starts_with($r['source'], 'https://') && $r['rows'] !== [], "source $k");
    $chk(!preg_match('/[\x{2013}\x{2014}]/u', json_encode($r, JSON_UNESCAPED_UNICODE)), "no dashes $k");
}
echo $fail ? "$fail FAILED\n" : "ALL PASS\n";
exit($fail ? 1 : 0);
