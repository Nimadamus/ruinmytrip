<?php
// The calculator must reproduce the worked examples in the notes it cites, and every city must point at a real note.
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/tourist_tax.php';
$fail = 0;
$C = rmt_tt_cities();
// city, tier, nights, people, rooms, price, expected total
$cases = [
    ['paris', '4', 4, 2, 1, 0, 67.60], ['paris', '3', 4, 2, 1, 0, 44.24], ['paris', '5', 4, 2, 1, 0, 93.60],
    ['rome', '4', 4, 2, 1, 0, 60.0], ['rome', '3', 14, 2, 1, 0, 120.0],
    ['milan', '4', 4, 2, 1, 0, 80.0], ['milan', 'rental', 4, 2, 1, 0, 76.0], ['milan', 'hostel', 4, 2, 1, 0, 24.0],
    ['naples', '4', 5, 2, 1, 0, 60.0], ['naples', '3', 5, 2, 1, 0, 55.0], ['naples', '4', 30, 1, 1, 0, 84.0],
    ['nice', '4', 6, 2, 1, 0, 41.76], ['nice', '3', 6, 2, 1, 0, 27.36],
    ['new-york', '', 3, 1, 1, 350, 72.19 ],
    ['berlin', '', 4, 1, 1, 130, 39.0], ['budapest', '', 3, 1, 1, 60000, 7200.0],
    ['buenos-aires', '', 6, 2, 1, 0, 18.0], ['tokyo', '', 5, 2, 1, 22000, 2000.0], ['tokyo', '', 5, 2, 1, 9000, 0.0],
    ['osaka', '', 1, 1, 1, 4999, 0.0], ['osaka', '', 1, 1, 1, 15000, 400.0], ['kyoto', '', 1, 1, 1, 100000, 10000.0],
    ['kyoto', '', 1, 1, 1, 5999, 200.0], ['lisbon', '', 10, 2, 1, 0, 56.0], ['porto', '', 9, 1, 1, 0, 21.0],
    ['edinburgh', '', 7, 1, 1, 100, 25.0], ['reykjavik', '', 2, 3, 2, 0, 3200.0],
    // Barcelona taxes at most 7 nights per person (ATC, base imposable, checked 2026-11-07).
    // US notes' worked examples (2026-11-30).
    ['new-orleans', 'mid', 4, 2, 1, 220, 134.0], ['new-orleans', 'small', 4, 2, 1, 220, 151.60],
    ['honolulu', '', 1, 2, 1, 350, 65.49], ['miami', '', 5, 2, 1, 250, 162.50],
    ['chicago', 'tid', 4, 2, 1, 250, 189.0], ['chicago', 'std', 1, 2, 1, 250, 43.50],
    ['orlando', '', 5, 2, 1, 200, 125.0], ['austin', '', 3, 2, 1, 500, 255.0], ['seattle', '', 4, 2, 1, 250, 157.0],
    ['denver', 'large', 1, 2, 1, 220, 34.65], ['denver', 'small', 1, 2, 1, 220, 32.45], ['nashville', '', 4, 2, 1, 250, 177.50],
    ['san-diego', 'z1l', 1, 2, 1, 250, 39.38], ['san-diego', 'z3', 1, 2, 1, 250, 29.38], ['philadelphia', '', 4, 2, 1, 250, 155.0], ['houston', '', 1, 2, 1, 250, 42.50],
    ['barcelona', '4', 3, 2, 1, 0, 50.40], ['barcelona', '4', 10, 2, 1, 0, 117.60], ['barcelona', '5', 8, 1, 1, 0, 84.0],
];
foreach ($cases as [$k, $t, $n, $p, $r, $price, $want]) {
    $got = rmt_tt_estimate($C[$k], $C[$k]['tiers'][$t], $n, $p, $r, (float) $price)['total'];
    if (abs($got - $want) > 0.005) { echo "FAIL $k $t: $got want $want\n"; $fail++; }
}
$posts = [];
foreach (json_decode(file_get_contents(BASE_PATH . '/database/editorial/blog.json'), true)['posts'] as $p) $posts[$p['slug']] = $p;
foreach ($C as $k => $c) {
    if (!isset($posts[$c['note']])) { echo "FAIL $k note missing\n"; $fail++; continue; }
    if (($posts[$c['note']]['destination_slug'] ?? '') !== $c['dest']) { echo "FAIL $k dest\n"; $fail++; }
}
$copy = file_get_contents(BASE_PATH . '/app/tourist_tax.php') . file_get_contents(BASE_PATH . '/views/tourist_tax.php');
if (preg_match('/[\x{2013}\x{2014}]/u', $copy)) { echo "FAIL dash in copy\n"; $fail++; }
if (rmt_tt_money(1234.5, 'EUR') !== '€1,234.50' || rmt_tt_money(7200, 'HUF') !== '7,200 HUF') { echo "FAIL money\n"; $fail++; }
if (rmt_tt_key_for_dest('paris-france') !== 'paris' || rmt_tt_key_for_dest('nowhere') !== null || rmt_tt_key_for_dest('') !== null) { echo "FAIL dest key\n"; $fail++; }
$nb = array_column(rmt_tt_neighbours('vienna', 2), 'name');
if ($nb !== ['Washington DC', 'Amsterdam']) { echo "FAIL neighbours wrap\n"; $fail++; }
// Same trip table (2026-11-09): euro cities only, highest first, 2027 only where a change is stated.
$cmp = rmt_tt_compare();
$byKey = array_column($cmp, null, 'key');
if (count($cmp) !== count(array_filter($C, static fn($c) => $c['cur'] === 'EUR'))) { echo "FAIL compare: not every euro city
"; $fail++; }
if (abs($byKey['amsterdam']['now'] - 100.0) > 0.001 || abs((float) $byKey['amsterdam']['next'] - 128.0) > 0.001) { echo "FAIL compare amsterdam
"; $fail++; }
if (abs($byKey['barcelona']['now'] - 67.2) > 0.001 || abs((float) $byKey['barcelona']['next'] - 75.2) > 0.001) { echo "FAIL compare barcelona
"; $fail++; }
if ($byKey['paris']['next'] !== null || $byKey['paris']['status'] !== 'No 2027 change in our notes') { echo "FAIL compare no guess
"; $fail++; }
$nows = array_column($cmp, 'now'); $sorted = $nows; rsort($sorted);
if ($nows !== $sorted) { echo "FAIL compare order
"; $fail++; }
require_once BASE_PATH . '/app/before_you_go.php';
$ams = rmt_byg_calc_line('/tourist-tax-calculator?city=amsterdam&price=200&rooms=2&nights=4');
if (!str_contains($ams['title'], '2026') || !str_contains($ams['title'], '200.00')
    || !str_contains($ams['line'], '2027 at 16%') || !str_contains($ams['line'], '256.00')
    || rmt_tt_amsterdam_comparison('rome', 4, 2, 200) !== null
    || rmt_tt_amsterdam_comparison('amsterdam', 2, 1, 0)['total'] !== 0.0) {
    echo "FAIL personal Amsterdam comparison and saved calculation\n";
    $fail++;
}
$vienna = rmt_byg_clean_page('/tourist-tax-calculator?city=vienna&arrival=2027-06-25&nights=8&rooms=2&price=100');
if (!str_contains(rmt_byg_calc_line($vienna)['line'], '92.00')
    || rmt_tt_vienna_stay('2027-06-30', 1, 1, 100)['total'] !== 5.0
    || rmt_tt_vienna_stay('2027-07-01', 1, 1, 100)['total'] !== 8.0
    || rmt_tt_vienna_stay('2027-02-29', 1, 1, 100) !== null
    || rmt_tt_vienna_stay('2027-12-31', 2, 1, 100) !== null) {
    echo "FAIL Vienna effective dates\n";
    $fail++;
}
$tokyoPage = rmt_byg_clean_page('/tourist-tax-calculator?city=tokyo&arrival=2027-03-31&nights=2&people=2&price=13550');
if (rmt_tt_tokyo_stay('2027-04-01', 1, 1, 13550)['total'] != 405
    || rmt_tt_tokyo_stay('2027-04-01', 1, 1, 12999)['total'] != 0
    || rmt_tt_tokyo_stay('2027-04-01', 1, 1, 13000)['total'] != 390
    || rmt_tt_tokyo_stay('2027-02-29', 1, 1, 10000) !== null
    || !str_contains(rmt_byg_calc_line($tokyoPage)['title'], '1,010')) {
    echo "FAIL Tokyo thresholds, rounding or saved split stay\n";
    $fail++;
}
$sources = json_decode(file_get_contents(BASE_PATH . '/database/editorial/tax_sources.json'), true, 512, JSON_THROW_ON_ERROR);
foreach ($sources as $key => $source) {
    if (!isset($C[$key]) || rmt_tt_source($key) !== $source || !str_starts_with($source, 'https://')) {
        echo "FAIL rate source $key\n";
        $fail++;
    }
}
// Every US hotel tax note opens with the answer, at the calculator's own rates (2026-12-16).
foreach ($C as $k => $c) {
    $q = rmt_tt_us_quote($c['note']);
    if (($q !== null) !== in_array($k, RMT_TT_US_QUOTE, true) || ($q && $q['key'] !== $k)) { echo "FAIL $k quote mapping\n"; $fail++; }
}
foreach ([['washington-dc', 2, 47.85], ['boston', 2, 44.85], ['los-angeles', 1, 48.0], ['chicago', 0, 52.20], ['new-york', 2, 21.13], ['nashville', 2, 52.75], ['new-orleans', 1, 46.0]] as [$k, $row, $want]) {
    if (abs(rmt_tt_us_quote($C[$k]['note'])['rows'][$row][1] - $want) > 0.005) { echo "FAIL $k quote\n"; $fail++; }
}
if (rmt_tt_us_quote('san-francisco-hotel-tax-2026') !== null || rmt_tt_us_quote('maldives-green-tax-2026') !== null) { echo "FAIL quote on the wrong note\n"; $fail++; }
echo $fail ? "FAILED\n" : "ok\n";
exit($fail ? 1 : 0);
