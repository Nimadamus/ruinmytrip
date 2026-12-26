<?php
declare(strict_types=1);

/**
 * Calculators other sites can put on their own pages (2026-12-26):
 *   /embed/tourist-tax, /embed/cruise-gratuities, /embed/cruise-port-fees, /embed/travel-fees-2027
 *
 * Each is a small standalone page meant for an iframe. It reads the same constants as the full
 * page, so an embed can never disagree with it. These four paths, and no others, may be framed by
 * another site: rmt_csp_enforced() answers "frame-ancestors *" for them, and docker/000-default.conf
 * leaves X-Frame-Options and its own frame-ancestors off for exactly the same four.
 *
 * They are noindex with a canonical to the full page: a second copy of a calculator is not a page a
 * search engine needs. They set no cookies. The credit link lives in the copied snippet, in the host
 * page's own HTML, because a link inside an iframe belongs to us and not to the page that added it.
 */
const RMT_EMBEDS = [
    'tourist-tax' => ['page' => 'tourist-tax-calculator', 'title' => 'Tourist tax calculator', 'height' => 520],
    'cruise-gratuities' => ['page' => 'cruise-gratuities', 'title' => 'Cruise gratuity calculator', 'height' => 440],
    'cruise-port-fees' => ['page' => 'cruise-port-fees', 'title' => 'Cruise port fees', 'height' => 480],
    'travel-fees-2027' => ['page' => '2027-travel-fees-index', 'title' => 'The 2027 travel fees index', 'height' => 680],
];

/** Is this request one of the four framed pages? Exact paths only. */
function rmt_embed_request(?string $uri = null): bool {
    $path = (string) parse_url($uri ?? (string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    return (bool) preg_match('#^/embed/(?:' . implode('|', array_keys(RMT_EMBEDS)) . ')$#', $path);
}

/** The code somebody copies: the frame, and a plain credit line under it. */
function rmt_embed_snippet(string $key): string {
    $e = RMT_EMBEDS[$key];
    return '<iframe src="' . url('embed/' . $key) . '" title="' . $e['title'] . '" width="100%" height="' . $e['height']
        . '" style="border:0;max-width:560px" loading="lazy"></iframe>' . "\n"
        . '<p><a href="' . url($e['page']) . '">Powered by RuinMyTrip.com</a></p>';
}

/** GET /embed/{name} */
function embed_page(array $a): void {
    $key = (string) ($a['name'] ?? '');
    if (!isset(RMT_EMBEDS[$key])) { not_found(); return; }
    // No cookie and no stored session for a reader of somebody else's page.
    if (session_status() === PHP_SESSION_ACTIVE) session_abort();
    header_remove('Set-Cookie');
    header('Cache-Control: public, max-age=3600');
    header('X-Robots-Tag: noindex');

    $embed = RMT_EMBEDS[$key];
    $more = url($embed['page'] . '?utm_source=embed&utm_medium=iframe');
    require BASE_PATH . '/views/embed.php';
}
