<?php
/**
 * The 2026-12-26 recovery work, on real pages from a real server over the dev database.
 *
 *   - every merged note and guide answers one 301 to its city or place, and that page is a 200 which
 *     carries the text under the anchor (zero 404s, no redirect chains)
 *   - the sitemap index carries the newest real date of each part, and no merged address
 *   - login, register and forgot password are noindex, follow; real pages stay index, follow
 *   - /llms.txt answers 200 as text, and every address in it is a page
 *   - the four embeds may be framed, set no cookie and are noindex; no other page may be framed
 *   - the calculators show the button and the exact code
 *   - FAQ markup repeats words that are on the page
 *   - the home page stays under 80 KB and says nothing about being empty
 *
 *   php tests/recovery_test.php
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$db = $root . '/database/dev.sqlite';
if (!is_file($db) || filesize($db) < 1024) { echo "SKIP  no dev database\n"; exit(0); }
define('BASE_PATH', $root);
if (!defined('RMT_NO_AUTOSEED')) define('RMT_NO_AUTOSEED', true);
require $root . '/app/bootstrap.php';

$fails = 0;
function ok(string $name, bool $cond, string $detail = ''): void {
    global $fails;
    if (!$cond) { $fails++; echo "FAIL  $name" . ($detail !== '' ? " -- $detail" : '') . "\n"; }
    else echo "PASS  $name\n";
}

$ini = is_file($root . '/php.local.ini') ? ['-c', $root . '/php.local.ini'] : [];
$env = getenv();
unset($env['DATABASE_URL'], $env['RESEND_API_KEY']);
$log = $root . '/tests/.render_server.log';
$srv = proc_open(array_merge([PHP_BINARY], $ini, ['-S', '127.0.0.1:8131', '-t', $root . '/public', $root . '/public/router.php']),
    [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, $root, ['RMT_DESIGN_V2' => 'all', 'RMT_PAGE_CACHE' => '0'] + $env);
register_shutdown_function(static function () use ($srv): void { @proc_terminate($srv); });
$base = 'http://127.0.0.1:8131';

/** @return array{0:int,1:string,2:string} status, body, headers in one string. Redirects are not followed. */
function get(string $path): array {
    global $base;
    $body = (string) @file_get_contents($base . $path, false, stream_context_create(['http' => ['timeout' => 60, 'ignore_errors' => true,
        'follow_location' => 0, 'header' => "User-Agent: Mozilla/5.0 (recovery_test)\r\n"]]));
    $h = $http_response_header ?? [];
    return [preg_match('#^HTTP/\S+ (\d+)#', $h[0] ?? '', $m) ? (int) $m[1] : 0, $body, implode("\n", $h)];
}
for ($i = 0; $i < 40 && get('/healthz')[0] === 0; $i++) usleep(250000);
function path_of(string $url): string { return (string) parse_url($url, PHP_URL_PATH); }
function text_of(string $html): string {
    $html = (string) preg_replace('#<(script|style)\b.*?</\1>#s', ' ', $html);
    return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

/* ---- merged addresses ---- */
$old = [];
foreach (array_keys(rmt_merged_notes_config()['notes']) as $s) if (rmt_merged_note_target($s) !== null) $old['/blog/' . $s] = [rmt_merged_note_target($s), $s];
foreach (array_keys(rmt_merged_guides()['guides']) as $s) if (rmt_merged_guide_target($s) !== null) $old['/g/' . $s] = [rmt_merged_guide_target($s), $s];
$bad = []; $want = [];
foreach ($old as $from => [$to, $slug]) {
    [$code, , $hdr] = get($from);
    preg_match('/^Location: (\S+)/mi', $hdr, $m);
    if ($code !== 301 || path_of($m[1] ?? '') !== $to) $bad[] = "$from $code " . ($m[1] ?? 'no location');
    $want[$to][] = $slug;
}
ok(count($old) . ' merged addresses answer one 301 to the page that has their text', count($old) > 150 && !$bad, implode('; ', array_slice($bad, 0, 3)));
$bad = []; $links = [];
foreach ($want as $to => $slugs) {
    [$code, $html] = get($to);
    if ($code !== 200) { $bad[] = "$to $code"; continue; }
    foreach ($slugs as $s) if (!str_contains($html, 'id="' . $s . '"')) $bad[] = "$to has no #$s";
    preg_match_all('~href="(?:https?://[^/"]+)?(/(?:blog|g)/[a-z0-9-]+)"~', $html, $m);
    foreach ($m[1] as $l) if (isset($old[$l])) $links[] = "$to -> $l";
}
ok(count($want) . ' pages that took them in are 200 and carry each one under its anchor', !$bad, implode('; ', array_slice($bad, 0, 3)));
ok('and none of them links to an address that redirects', !$links, implode('; ', array_slice($links, 0, 3)));

/* ---- sitemap ---- */
[$code, $index] = get('/sitemap.xml');
ok('the sitemap index answers 200', $code === 200 && str_contains($index, '<sitemapindex'));
preg_match_all('#<sitemap>\s*<loc>([^<]+)</loc>(?:\s*<lastmod>([^<]+)</lastmod>)?\s*</sitemap>#s', $index, $m, PREG_SET_ORDER);
$bad = []; $listed = [];
foreach ($m as $part) {
    [$c, $xml] = get(path_of($part[1]) . (($q = parse_url($part[1], PHP_URL_QUERY)) ? "?$q" : ''));
    preg_match_all('#<lastmod>([^<]+)</lastmod>#', $xml, $d);
    preg_match_all('#<loc>([^<]+)</loc>#', $xml, $l);
    foreach ($l[1] as $u) $listed[path_of($u)] = true;
    $newest = $d[1] ? substr(max($d[1]), 0, 10) : null;
    $said = isset($part[2]) ? substr($part[2], 0, 10) : null;
    if ($c !== 200 || $newest !== $said) $bad[] = path_of($part[1]) . " says " . ($said ?? 'nothing') . ', newest page ' . ($newest ?? 'none');
    foreach ($d[1] as $day) if (substr($day, 0, 10) > gmdate('Y-m-d')) $bad[] = path_of($part[1]) . " has a future date $day";
}
ok(count($m) . ' sitemap parts each carry the newest date of their own pages, or none', count($m) >= 4 && !$bad, implode('; ', array_slice($bad, 0, 3)));
ok('no merged address is submitted', !array_intersect_key($listed, $old));
ok('no form page is submitted', !array_intersect_key($listed, ['/login' => 1, '/register' => 1, '/forgot-password' => 1]));

/* ---- robots ---- */
$robots = static fn(string $h): string => preg_match('#<meta name="robots" content="([^"]*)"#', $h, $m) ? $m[1] : '';
foreach (['/login', '/register', '/forgot-password'] as $p) ok("$p is noindex, follow", $robots(get($p)[1]) === 'noindex, follow');
[, $home] = get('/');
$pages = ['/' => $home];
foreach (['/tourist-tax-calculator', '/cruise-gratuities', '/cruise-port-fees', '/tourist-tax-2027', '/2027-travel-fees-index', '/trip-claim-checker', '/d/rome-italy', '/explore', '/blog'] as $p) $pages[$p] = get($p)[1];
foreach ($pages as $p => $h) ok("$p stays index, follow", $robots($h) === 'index, follow', $robots($h));

/* ---- llms.txt ---- */
[$code, $txt, $hdr] = get('/llms.txt');
ok('/llms.txt answers 200 as plain text', $code === 200 && (bool) preg_match('#^Content-Type: text/plain#mi', $hdr) && str_starts_with($txt, '# RuinMyTrip'));
preg_match_all('#\]\((https?://[^)\s]+)\)#', $txt, $m);
$bad = [];
foreach (array_unique($m[1]) as $u) {
    $c = get(path_of($u) ?: '/')[0];
    $slug = preg_match('#^/d/([a-z0-9-]+)$#', path_of($u), $x) ? $x[1] : null;
    if ($slug && !dest_by_slug($slug)) continue;   // a city this dev database was not seeded with
    if ($c !== 200) $bad[] = path_of($u) . " $c";
}
ok(count(array_unique($m[1])) . ' addresses in llms.txt are live pages', count($m[1]) > 5 && !$bad, implode('; ', array_slice($bad, 0, 4)));
foreach (['tourist-tax-calculator', 'tourist-tax-2027', 'cruise-gratuities', 'cruise-port-fees', 'us-hotel-taxes-2026', '2027-travel-fees-index', 'trip-claim-checker'] as $s) ok("llms.txt names $s", str_contains($txt, $s));

/* ---- embeds ---- */
foreach (RMT_EMBEDS as $key => $e) {
    [$code, $h, $hdr] = get("/embed/$key");
    ok("/embed/$key can be framed anywhere, sets no cookie, is noindex", $code === 200 && str_contains($hdr, 'frame-ancestors *')
        && !preg_match('/^X-Frame-Options/mi', $hdr) && !preg_match('/^Set-Cookie/mi', $hdr) && str_contains($hdr, 'X-Robots-Tag: noindex'));
    ok("/embed/$key names the full page as canonical", str_contains($h, '<link rel="canonical" href="' . url($e['page']) . '"') || str_contains($h, '/' . $e['page'] . '"'));
    $page = $pages['/' . $e['page']];
    ok("/{$e['page']} has the button, the window and the exact code", str_contains($page, 'Embed this') && str_contains($page, 'class="em-dialog"')
        && str_contains(html_entity_decode($page, ENT_QUOTES), "/embed/$key\"") && str_contains(html_entity_decode($page, ENT_QUOTES), '>Powered by RuinMyTrip.com</a>'));
    ok("/{$e['page']} itself cannot be framed", !str_contains(get('/' . $e['page'])[2], 'frame-ancestors *'));
}
ok('an unknown embed is a 404', get('/embed/nothing')[0] === 404);
ok('a lookalike path gets no framing', !rmt_embed_request('/embed/tourist-tax/x') && !rmt_embed_request('/login?x=/embed/tourist-tax'));
$conf = (string) file_get_contents($root . '/docker/000-default.conf');
ok('Apache leaves the frame headers off for the same four paths', str_contains($conf, '/embed/(' . implode('|', array_keys(RMT_EMBEDS)) . ')'));

/* ---- markup says what the page says ---- */
foreach (['/tourist-tax-calculator', '/cruise-gratuities', '/cruise-port-fees', '/2027-travel-fees-index', '/trip-claim-checker'] as $p) {
    preg_match_all('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $pages[$p], $m);
    $types = []; $missing = []; $text = text_of($pages[$p]);
    $walk = static function ($n) use (&$walk, &$types, &$missing, $text): void {
        if (!is_array($n)) return;
        if (isset($n['@type']) && is_string($n['@type'])) $types[] = $n['@type'];
        if (($n['@type'] ?? '') === 'Question') foreach ([$n['name'] ?? '', $n['acceptedAnswer']['text'] ?? ''] as $s) {
            $s = text_of((string) $s);
            if ($s === '' || !str_contains($text, $s)) $missing[] = mb_substr($s, 0, 70);
        }
        foreach ($n as $v) $walk($v);
    };
    $valid = true;
    foreach ($m[1] as $j) { $d = json_decode($j, true); if ($d === null) $valid = false; $walk($d); }
    ok("$p has valid WebApplication or Dataset and FAQPage markup", $valid && in_array('FAQPage', $types, true)
        && (in_array('WebApplication', $types, true) || in_array('Dataset', $types, true)), implode(',', array_unique($types)));
    ok("$p: every marked up question and answer is on the page", !$missing, implode(' | ', array_slice($missing, 0, 2)));
}

/* ---- home and empty rooms ---- */
ok('the home page is under 80 KB of HTML', strlen($home) > 5000 && strlen($home) < 80 * 1024, (string) strlen($home));
$ghost = '/be the first (?:traveler|to review|to post|in )|traveler reviews are only just starting|no traveler reviews yet|nobody has (?:posted|joined|checked)|first listing/i';
$pages += ['/register' => get('/register')[1], '/buddies' => get('/buddies')[1], '/reviews' => get('/reviews')[1], '/p' => ''];
foreach (array_filter($pages) as $p => $h) ok("$p has no empty room copy", !preg_match($ghost, text_of($h), $g), $g[0] ?? '');

echo $fails ? "\nrecovery_test: $fails FAILED\n" : "\nrecovery_test: all passed\n";
exit($fails ? 1 : 0);
