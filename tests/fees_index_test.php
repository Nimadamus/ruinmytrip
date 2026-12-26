<?php
// The 2027 travel fees index: every row sourced, every sum reproducible, nothing the page says that the data does not.
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$fail = 0; $n = 0;
function ok(bool $c, string $what): void { global $fail, $n; $n++; if (!$c) { $fail++; echo "FAIL $what\n"; } }

$rows = rmt_tfi_rows();
$ids = array_column($rows, 'id');
ok(count($ids) === count(array_unique($ids)), 'row ids are unique');
ok(array_values(array_unique(array_column($rows, 'type'))) === array_keys(RMT_TFI_TYPES), 'all four kinds of charge are in it');
foreach (rmt_tt27_rows() as $r) ok(in_array($r['key'], $ids, true), "{$r['key']}: every dated 2027 change is in the index");
foreach (RMT_CRUISE_TIPS as $k => $_) ok(in_array($k, $ids, true), "$k: every cruise line is in the index");
$family = RMT_TFI_DEFAULT;
$by = [];
foreach ($rows as $r) {
    $by[$r['id']] = $r;
    ok((bool) preg_match('#^https://#', $r['source']) && $r['source_name'] !== '', "{$r['id']}: has an https source with a name");
    ok((bool) preg_match('/^2026-\d\d-\d\d$/', $r['read']), "{$r['id']}: says when it was read");
    ok($r['rate'] !== '' && $r['when'] !== '' && $r['opts'] !== [], "{$r['id']}: rate, start and sum are filled in");
    [$lo, $hi] = rmt_tfi_cost($r, $family);
    ok($lo >= 0 && $hi >= $lo && $hi < 1500, "{$r['id']}: plausible family cost ($lo to $hi)");
    $text = implode(' ', [$r['place'], $r['sub'], $r['rate'], $r['was'], $r['when'], $r['note']]);
    ok(!preg_match('/[\x{2013}\x{2014}]/u', $text), "{$r['id']}: no dashes in the text");
}
foreach (RMT_TFI_PORTS as [$id, , , , $amounts, $rate]) foreach ($amounts as $a)
    ok(str_contains($rate, rtrim(rtrim(number_format((float) $a, 2), '0'), '.')) || str_contains($rate, number_format((float) $a, 2)), "$id: the printed rate carries the amount $a");

// Sums done by hand.
$sum = static fn(string $id, array $in = []): array => array_map(static fn($v) => round($v, 2), rmt_tfi_cost($by[$id], $in + $family));
ok($sum('new-york') === [231.0, 231.0], 'New York: 7 x (14.75% of 200 + 3.50) = 231.00');
ok($sum('new-york', ['nights' => 1]) === [33.0, 33.0], 'New York: one night = 33.00');
ok($sum('tokyo', ['price' => 200]) === [0.0, 0.0], 'Tokyo: $50 each a night is under the threshold, nothing due');
ok($sum('tokyo', ['price' => 800]) === [168.0, 168.0], 'Tokyo: 3% of 800 for 7 nights = 168.00');
foreach (RMT_CRUISE_TIPS as $k => $l) {
    $a = array_column($l['tiers'], 1);
    ok($sum($k) === [round(28 * min($a), 2), round(28 * max($a), 2)], "$k: 4 people x 7 days x the line's own rate");
}
foreach ($rows as $r) if ($r['type'] === 'port') ok(rmt_tfi_cost($r, $family) === rmt_tfi_cost($r, ['nights' => 1] + $family), "{$r['id']}: a port fee is charged once, not per night");
ok(rmt_tfi_range([224.4, 258.5]) === '$224 to $259' && rmt_tfi_range([12.1, 12.4]) === '$12', 'ranges are whole dollars');
$high = array_map(static fn($r) => $r['cost'][1], rmt_tfi_sorted($family, 'high'));
$want = $high; rsort($want);
ok($high === $want, 'highest first really is highest first');

// The script carries the same rows and the same sums: run its arithmetic on the page's own data.
$get = static function (string $fn): string { ob_start(); try { $fn([]); } finally { $o = (string) ob_get_clean(); } return $o; };
$_SERVER['REQUEST_METHOD'] = 'GET';
$html = $get('fees_index_page');
ok(substr_count($html, 'data-row=') === count($rows), 'the page prints every row');
foreach ($rows as $r) ok(str_contains($html, e($r['source'])), "{$r['id']}: its source is linked on the page");
preg_match_all('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $m);
$types = [];
$walk = static function ($x) use (&$walk, &$types): void { if (!is_array($x)) return; if (isset($x['@type'])) $types[] = $x['@type']; foreach ($x as $v) $walk($v); };
foreach ($m[1] as $j) { $d = json_decode($j, true); ok(is_array($d), 'JSON-LD parses'); $walk($d); }
ok(in_array('Dataset', $types, true) && in_array('FAQPage', $types, true), 'Dataset and FAQPage markup');
foreach (rmt_tfi_faq() as [$q, $a]) ok(str_contains($html, e($q)) && str_contains($html, e($a)), "the answer is on the page: $q");
ok(str_contains($html, 'Embed this 2027 table') && str_contains($html, e(rmt_tfi_citation())), 'cite and embed are on the page');
ok(!preg_match('/[\x{2013}\x{2014}]/u', strip_tags((string) preg_replace('#<(script|style)\b.*?</\1>#s', '', $html))), 'no dashes on the page');

$csv = $get('fees_index_csv');
$lines = array_values(array_filter(explode("\n", trim($csv))));
$head = str_getcsv(ltrim($lines[0], "\xEF\xBB\xBF"), ',', '"', '');
ok(count($lines) === count($rows) + 1, 'the CSV has one line a row');
foreach ($lines as $i => $l) ok(count(str_getcsv($l, ',', '"', '')) === count($head), "CSV line $i has every column");

echo $fail ? "$fail of $n FAILED\n" : "fees_index_test: $n checks passed\n";
exit($fail ? 1 : 0);
