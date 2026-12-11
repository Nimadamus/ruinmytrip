<?php
// Cruise gratuity calculator: totals, money format, every line sourced, no dashes in copy.
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/cruise_tips.php';
$fail = 0;
$chk = function (bool $ok, string $m) use (&$fail) { if (!$ok) { echo "FAIL $m\n"; $fail++; } };
$chk(rmt_tips_total(18.50, 2, 7) === 259.0, 'royal 2x7');
$chk(rmt_tips_total(19.50, 3, 10) === 585.0, 'celebrity 3x10');
$chk(rmt_tips_total(17.00, 1, 1) === 17.0, 'one night');
$chk(rmt_tips_money(259.0) === '$259' && rmt_tips_money(18.5) === '$18.50' && rmt_tips_money(1234.0) === '$1,234', 'money');
foreach (RMT_CRUISE_TIPS as $k => $l) {
    $chk(str_starts_with($l['source'], 'https://') && $l['tiers'] !== [], "source $k");
    foreach ($l['tiers'] as [$label, $rate]) $chk($label !== '' && $rate > 10 && $rate < 40, "rate $k $label");
    $chk(!preg_match('/[\x{2013}\x{2014}]/u', json_encode($l, JSON_UNESCAPED_UNICODE)), "no dashes $k");
}
$chk(RMT_CRUISE_TIPS['msc']['tiers'][1][1] === 17.00 && RMT_CRUISE_TIPS['disney']['tiers'][1][1] === 16.00, 'msc and disney rates');
echo $fail ? "$fail failed\n" : "ok\n";
exit($fail ? 1 : 0);
