<?php
declare(strict_types=1);

/**
 * Tell IndexNow (Bing, and the assistants that read Bing) about our pages.
 *
 *   php scripts/indexnow_submit.php                      every page in the live sitemap
 *   php scripts/indexnow_submit.php --since=2026-12-26   only pages whose lastmod is that day or later
 *   php scripts/indexnow_submit.php --merged             plus every old address that now redirects
 *   php scripts/indexnow_submit.php --dry-run            print the list, send nothing
 *   php scripts/indexnow_submit.php https://ruinmytrip.com
 *
 * Google does not read IndexNow and retired its sitemap ping in 2023; it finds these by the sitemap.
 */
define('RMT_NO_AUTOSEED', true);
require dirname(__DIR__) . '/app/bootstrap.php';

$base = (string) cfg('app_url'); $since = ''; $merged = $dry = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--dry-run') $dry = true;
    elseif ($arg === '--merged') $merged = true;
    elseif (preg_match('/^--since=(\d{4}-\d{2}-\d{2})$/', $arg, $m)) $since = $m[1];
    elseif (str_starts_with($arg, 'http')) $base = $arg;
    else { fwrite(STDERR, "unknown option {$arg}\n"); exit(1); }
}
$base = rtrim($base, '/');

$xml = @file_get_contents($base . '/sitemap.xml');
if ($xml === false) { fwrite(STDERR, "could not fetch {$base}/sitemap.xml\n"); exit(1); }
// /sitemap.xml is an index: its <loc> entries are child sitemaps, not pages.
$docs = [$xml];
if (str_contains($xml, '<sitemapindex')) {
    $docs = [];
    preg_match_all('#<loc>([^<]+)</loc>#', $xml, $kids);
    foreach ($kids[1] as $child) {
        $doc = @file_get_contents(trim($child));
        if ($doc === false) { fwrite(STDERR, "could not fetch {$child}\n"); exit(1); }
        $docs[] = $doc;
    }
}
$urls = [];
foreach ($docs as $doc) {
    preg_match_all('#<url>(.*?)</url>#s', $doc, $rows);
    foreach ($rows[1] as $row) {
        if (!preg_match('#<loc>([^<]+)</loc>#', $row, $loc)) continue;
        $day = preg_match('#<lastmod>([^<]+)</lastmod>#', $row, $d) ? substr($d[1], 0, 10) : '';
        if ($since !== '' && $day < $since) continue;
        $urls[] = trim($loc[1]);
    }
}
if ($merged) {
    // Old addresses that redirect now: sent so the search engine drops them instead of guessing.
    foreach (array_keys(rmt_merged_notes_config()['notes'] ?? []) as $slug) $urls[] = $base . '/blog/' . $slug;
    foreach (array_keys(rmt_merged_guides()['guides']) as $slug) $urls[] = $base . '/g/' . $slug;
}
$urls = array_values(array_unique($urls));
echo count($urls) . " URLs\n";
if ($dry) { echo implode("\n", $urls) . "\n"; exit(0); }

$ok = rmt_indexnow_submit($urls);
echo $ok ? "IndexNow: submitted\n" : "IndexNow: submit failed\n";
exit($ok ? 0 : 1);
