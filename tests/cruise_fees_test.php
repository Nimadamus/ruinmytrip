<?php
// Cruise port fees: every place sourced over https, amounts present, no dashes in copy.
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/cruise_fees.php';
$fail = 0;
$chk = function (bool $ok, string $m) use (&$fail) { if (!$ok) { echo "FAIL $m\n"; $fail++; } };
foreach (RMT_CRUISE_FEES as $k => $f) {
    $chk(str_starts_with($f['source'], 'https://') && $f['rows'] !== [], "source $k");
    $txt = $f['place'] . $f['unit'] . $f['note'] . implode('', array_merge(...$f['rows']));
    $chk(!preg_match('/[\x{2013}\x{2014}]| - /u', $txt), "no dashes $k");
    foreach ($f['rows'] as [$w, $amt]) $chk(preg_match('/\d/', $amt) === 1, "amount $k $w");
}
$chk(RMT_CRUISE_FEES['greece']['rows'][0][1] === '€20' && RMT_CRUISE_FEES['iceland']['rows'][0][1] === 'ISK 1,600', 'key rates');
$chk(!isset(RMT_CRUISE_FEES['venice']), 'unread places left out');
$chk(RMT_CRUISE_FEES['amsterdam']['rows'][0][1] === '€15' && RMT_CRUISE_FEES['amsterdam']['rows'][1][1] === '€15.50', 'amsterdam rates');
$chk(RMT_CRUISE_FEES['barcelona']['rows'][0][1] === '€11' && RMT_CRUISE_FEES['barcelona']['rows'][1][1] === '€18', 'barcelona rates');
echo $fail ? "$fail failed\n" : "ok\n";
exit($fail ? 1 : 0);
