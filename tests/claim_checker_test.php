<?php
// The claim checker: the published amounts, a complete sourced answer for every combination, and affiliate slots off.
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$fail = 0; $n = 0;
function ok(bool $c, string $what): void { global $fail, $n; $n++; if (!$c) { $fail++; echo "FAIL $what\n"; } }
$res = static fn(array $in): array => rmt_claim_result(rmt_claim_input($in));
$all = static fn(array $r): string => json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

foreach ([
    [['route' => 'eu', 'km' => 'short', 'late' => 'h3'], '€250'], [['route' => 'eu', 'km' => 'mid', 'late' => 'h3'], '€400'],
    [['route' => 'eu', 'km' => 'long', 'late' => 'h3'], '€300'], [['route' => 'eu', 'km' => 'long', 'late' => 'h4'], '€600'],
    [['route' => 'uk', 'km' => 'short', 'late' => 'h3'], '£220'], [['route' => 'uk', 'km' => 'mid', 'late' => 'h3'], '£350'],
    [['route' => 'uk', 'km' => 'long', 'late' => 'h3'], '£260'], [['route' => 'uk', 'km' => 'long', 'late' => 'h4'], '£520'],
    [['route' => 'ca', 'late' => 'h3'], '400'], [['route' => 'ca', 'late' => 'h6'], '700'], [['route' => 'ca', 'late' => 'h9'], '1,000'],
] as [$in, $want]) {
    $r = $res(['problem' => 'delay', 'flew' => 'yes', 'cause' => 'airline'] + $in);
    ok($r['verdict'] === 'yes' && str_contains($r['headline'] . $r['sum'], $want), "{$in['route']} " . ($in['km'] ?? '') . " {$in['late']}: $want, got {$r['headline']}");
}
ok(str_contains($all($res(['problem' => 'bag', 'route' => 'us'])), '4,700'), 'US domestic bag limit');
ok(str_contains($all($res(['problem' => 'bag', 'route' => 'usintl'])), '1,519'), 'Montreal bag limit');

// Every combination of the questions that apply.
$count = 0; $used = [];
$go = static function (array $in, array $keys) use (&$go, &$count, &$used): void {
    if ($keys) {
        $k = array_shift($keys);
        foreach (rmt_claim_applies($k, $in) ? array_keys(RMT_CLAIM_ASK[$k]['options']) : [array_key_first(RMT_CLAIM_ASK[$k]['options'])] as $v) $go([$k => (string) $v] + $in, $keys);
        return;
    }
    $count++;
    $r = rmt_claim_result(rmt_claim_input($in));
    $id = http_build_query($in);
    // The only two answers with no rule of their own; the page says so in words.
    $open = ($in['problem'] === 'cruise' && $in['line'] === 'other') || ($in['problem'] === 'hotel' && $in['stay'] === 'other');
    if (!in_array($r['verdict'], ['yes', 'maybe', 'no'], true) || $r['headline'] === '' || $r['sum'] === '' || (!$r['rules'] && !$open) || count($r['steps']) < 2) ok(false, "incomplete answer for $id");
    foreach ($r['rules'] as [$t, $src]) { $used[$src] = 1; if (!isset(RMT_CLAIM_SRC[$src]) || $t === '') ok(false, "unsourced rule for $id"); }
    foreach ($r['dates'] as $d) if (count($d) !== 2 || $d[0] === '' || $d[1] === '') ok(false, "broken deadline for $id");
    if (preg_match('/[\x{2013}\x{2014}]/u', json_encode($r, JSON_UNESCAPED_UNICODE))) ok(false, "dash in the answer for $id");
};
$go([], array_keys(RMT_CLAIM_ASK));
ok($count > 200, "walked every combination ($count)");
foreach (RMT_CLAIM_SRC as $k => [$u, $name]) { ok(str_starts_with($u, 'https://') && $name !== '', "$k: https source with a name"); ok(isset($used[$k]), "$k: cited by at least one answer"); }
ok(rmt_claim_input(['problem' => '<b>', 'route' => ['x']]) === rmt_claim_input([]), 'nonsense answers fall back to the first option');

ok(!str_contains($all($res(['problem' => 'hotel', 'stay' => 'us', 'shown' => 'yes'])), 'dispute'), 'nobody is told to dispute a fee they were shown');

// Gave up the trip: the refund leads, and nobody is promised the money for arriving late.
foreach (['eu', 'uk'] as $rt) foreach (['airline', 'outside'] as $why) {
    $gone = $res(['problem' => 'delay', 'route' => $rt, 'flew' => 'no', 'late' => 'h4', 'cause' => $why]);
    ok(str_contains($gone['headline'], 'ticket money back') && !preg_match('/[€£]\d/u', $gone['headline']), "$rt $why: delay, did not travel");
}
ok(str_starts_with($res(['problem' => 'cancel', 'route' => 'eu', 'flew' => 'no', 'notice' => 'd7'])['headline'], 'Your ticket money back'), 'cancelled, did not travel: refund first');

// Affiliate slots: off, and still off with a URL but no switch, or a switch but no URL.
$eu = rmt_claim_input(['problem' => 'delay', 'route' => 'eu']);
$env = static function (array $set): void { foreach (['RMT_AFFILIATES', 'PARTNER_AIRHELP_URL', 'PARTNER_INSURANCE_URL', 'PARTNER_SHORE_URL'] as $k) putenv(isset($set[$k]) ? "$k={$set[$k]}" : $k); };
$keys = static fn(array $in): array => array_column(rmt_affiliate_slots($in), 'key');
$urls = ['PARTNER_AIRHELP_URL' => 'https://partner.example.com/a', 'PARTNER_INSURANCE_URL' => 'https://partner.example.com/i', 'PARTNER_SHORE_URL' => 'https://partner.example.com/s'];
$page = static function (array $get): string { $_GET = $get; ob_start(); try { claim_checker_page([]); } finally { $o = (string) ob_get_clean(); $_GET = []; } return $o; };
$_SERVER['REQUEST_METHOD'] = 'GET';
$env([]); ok($keys($eu) === [], 'off by default');
$env($urls); ok($keys($eu) === [], 'URLs alone turn nothing on');
$off = $page(['problem' => 'delay', 'route' => 'eu']);
ok(!str_contains($off, 'sponsored') && !str_contains($off, 'Paid link'), 'nothing is printed while the switch is off');
$env(['RMT_AFFILIATES' => '1']); ok($keys($eu) === [], 'the switch alone turns nothing on');
$env(['RMT_AFFILIATES' => '1', 'PARTNER_AIRHELP_URL' => 'http://partner.example.com', 'PARTNER_INSURANCE_URL' => 'javascript:alert(1)']); ok($keys($eu) === [], 'only an https link counts');
$env($urls + ['RMT_AFFILIATES' => '1']);
ok($keys($eu) === ['airhelp', 'insurance'], 'a flight from the EU gets the flight and insurance slots');
ok($keys(rmt_claim_input(['problem' => 'cruise'])) === ['shore'], 'a cruise gets the shore slot');
ok($keys(rmt_claim_input(['problem' => 'hotel'])) === [], 'a hotel fee gets none');
$on = $page(['problem' => 'delay', 'route' => 'eu']);
ok(strpos($on, 'Paid link') > strpos($on, 'The rules behind this answer') && substr_count($on, 'rel="sponsored noopener"') === 2, 'slots sit under the free answer, labelled and sponsored');
$uri = $_SERVER['REQUEST_URI'] ?? null;
$_SERVER['REQUEST_URI'] = '/embed/travel-fees-2027';
ok(rmt_embed_request() && $keys($eu) === [], 'never in an embed');
$_SERVER['REQUEST_URI'] = $uri ?? '/trip-claim-checker';
$env([]);

// The page.
preg_match_all('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $off, $m);
ok(str_contains(implode('', $m[1]), 'FAQPage') && str_contains(implode('', $m[1]), 'WebApplication'), 'FAQPage and WebApplication markup');
foreach (rmt_claim_faq() as [$q, $a]) ok(str_contains($off, e($q)) && str_contains($off, e($a)), "the answer is on the page: $q");
ok(str_contains($off, 'not legal advice') && str_contains($off, 'data-cc-print'), 'says what it is, and prints');
ok(!preg_match('/[\x{2013}\x{2014}]/u', strip_tags((string) preg_replace('#<(script|style)\b.*?</\1>#s', '', $off))), 'no dashes on the page');

echo $fail ? "$fail of $n FAILED\n" : "claim_checker_test: $n checks passed, $count combinations\n";
exit($fail ? 1 : 0);
