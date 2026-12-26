<?php
declare(strict_types=1);

function rmt_current_url(): string {
    $path = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
    return rtrim((string)cfg('app_url'), '/') . $path;
}

/**
 * Emit a JSON-LD script block.
 *
 * SECURITY: the payload is embedded in an HTML <script> element, so any literal "</script>" in a
 * string value would terminate the block early and let the rest of the value be parsed as HTML —
 * i.e. stored XSS via any user-controlled field that reaches JSON-LD (review titles, trip titles,
 * usernames, bios). JSON_HEX_TAG encodes < and > as < / >, which JSON-LD consumers
 * decode back to the original characters, so escaping costs nothing and closes the hole.
 * JSON_HEX_AMP/APOS/QUOT are included for the same reason.
 */
function jsonld(array $data): string {
    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
           | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    // Drop null properties. Callers build these arrays with conditional entries (an
    // aggregateRating only exists once real reviews do), and emitting "aggregateRating":null is
    // an invalid, meaningless assertion in structured data. Absent is the correct encoding of
    // "we do not have this".
    return '<script type="application/ld+json">' . json_encode(rmt_jsonld_prune($data), $flags) . '</script>';
}

/** Recursively remove null values from a JSON-LD payload. */
function rmt_jsonld_prune(array $data): array {
    $out = [];
    foreach ($data as $k => $v) {
        if ($v === null) continue;
        $out[$k] = is_array($v) ? rmt_jsonld_prune($v) : $v;
    }
    return $out;
}

/**
 * JSON-LD for a calculator or fee table: the tool, the table behind it, and the questions printed on
 * the page. Every value comes from what the page shows; nothing is claimed here that is not there.
 */
function rmt_tool_jsonld(string $path, ?string $app, array $dataset, array $faq): string {
    $out = $app === null ? '' : jsonld(['@context' => 'https://schema.org', '@type' => 'WebApplication', 'name' => $app,
        'url' => url($path), 'applicationCategory' => 'TravelApplication', 'operatingSystem' => 'Any',
        'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD']]);
    return $out
        . jsonld(['@context' => 'https://schema.org', '@type' => 'Dataset'] + $dataset + ['url' => url($path), 'isAccessibleForFree' => true,
            'creator' => ['@type' => 'Organization', 'name' => 'RuinMyTrip', 'url' => url('')]])
        . jsonld(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(
            fn($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $faq)]);
}

/** BreadcrumbList JSON-LD from [['name'=>,'url'=>], ...]. */
function breadcrumb_jsonld(array $crumbs): string {
    $items = [];
    foreach ($crumbs as $i => $c) {
        $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $c['name'], 'item' => $c['url']];
    }
    return jsonld(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items]);
}

/**
 * Destination hub title. Generic "travel guide, reviews & meetups" cannot rank a new domain
 * against TripAdvisor. The unique asset is 2026 costs, taxes, tickets, and friction.
 */

/**
 * THE CONTROLLED TITLE TEST, started 2026-09-15 (Pacific).
 *
 * The question it answers. Every city page is titled like a guidebook, and every city page is a
 * community underneath. Over twenty eight days those pages drew 85 impressions and zero clicks on
 * queries about tourist taxes and ticket prices, which is intent this site does not serve and
 * never wanted to. The homepage has said "meet travelers going where you are going" all along, so
 * the site says one thing at the front door and another on every page a search engine shows.
 *
 * Rather than rewrite eighty five pages on a hunch, nine of them carry a different title and
 * description and the other seventy six are the control. The nine were chosen from Search Console
 * evidence rather than taste: every one of them already gets impressions, every one converts at
 * zero, and no page with clicks worth protecting is in the group, because no page has any clicks
 * at all.
 *
 * The titles deliberately KEEP the destination topic. "Going to Bangkok? See who else is
 * traveling there" was the first draft and it is the wrong trade: it throws away the words
 * somebody actually searched for to make room for a slogan. A travel guide that also has the
 * travelers in it is both things, and both are true of the page.
 *
 * What is NOT part of this test, and must not become part of it: no URL changes, no sitemap
 * entries, no canonical changes, no robots rules, no new pages, nothing submitted anywhere. Only
 * the words in the head of nine pages that already exist and already rank.
 *
 * Baseline at the start, 28 days to 2026-09-15, all nine at 0 clicks and 0.0% CTR:
 *   amsterdam-netherlands 28 impressions, position 44.2
 *   lisbon-portugal       10, 50.7 · berlin-germany 7, 58.7 · marrakech-morocco 5, 55.4
 *   zanzibar-tanzania      5,  4.4 · hoi-an-vietnam 3, 53.0 · oaxaca-mexico     3, 73.7
 *   banff-canada           2,  5.5 · milan-italy    2,  5.0
 *
 * @var array<string,array{0:string,1:string}> slug => [title, description]
 */
/* ENDED 2026-10-11 (docs/SEO_RECOVERY_20261011.md). From 9/15 to 9/27, before the September spam
   update, the nine fell from 2.32 to 0.54 impressions a day while the 76 control pages rose from
   0.64 to 1.08, with 0 clicks on either side: the Loss pattern this test was written to catch.
   The nine go back to the control titles. The variant is kept below for the record, unused. */
const RMT_DEST_SOCIAL_TITLE_TEST = [];

const RMT_DEST_SOCIAL_TITLE_TEST_ENDED = [
    'amsterdam-netherlands' => [
        'Amsterdam Travel Guide + Travelers Going There | RuinMyTrip',
        'Amsterdam travel guide: the tourist tax, real places and honest reviews, plus the travelers going there. Ask them anything and see who is on your dates.',
    ],
    'lisbon-portugal' => [
        'Lisbon Travel Guide + Travelers Going There | RuinMyTrip',
        'Lisbon travel guide: what it costs, real places and honest reviews, plus the travelers going there. Ask them anything and see who is around on your dates.',
    ],
    'berlin-germany' => [
        'Berlin Travel Guide + Travelers Going Soon | RuinMyTrip',
        'Berlin travel guide: what it costs, real places and honest reviews, plus the travelers going soon. Ask them anything and see who is there on your dates.',
    ],
    'marrakech-morocco' => [
        'Marrakech Travel Guide + Travelers Going Soon | RuinMyTrip',
        'Marrakech travel guide: what it costs, real places and honest reviews, plus the travelers going soon. Ask them anything and see who is there on your dates.',
    ],
    'zanzibar-tanzania' => [
        'Zanzibar Travel Guide + Travelers Going Soon | RuinMyTrip',
        'Zanzibar travel guide: the visa and the new taxes, real places and honest reviews, plus the travelers going soon. Ask them anything and follow the island.',
    ],
    'hoi-an-vietnam' => [
        'Hoi An Travel Guide + Travelers Going There | RuinMyTrip',
        'Hoi An travel guide: what it costs, real places and honest reviews, plus the travelers going there. Ask them anything and see who is around on your dates.',
    ],
    'oaxaca-mexico' => [
        'Oaxaca Travel Guide + Travelers Going Soon | RuinMyTrip',
        'Oaxaca travel guide: what it costs, real places and honest reviews, plus the travelers going soon. Ask them anything and see who is there on your dates.',
    ],
    'banff-canada' => [
        'Banff Travel Guide + Travelers Going There | RuinMyTrip',
        'Banff travel guide: park passes, real places and honest reviews, plus the travelers going there. Ask them anything and see who is around on your dates.',
    ],
    'milan-italy' => [
        'Milan Travel Guide + Travelers Going Soon | RuinMyTrip',
        'Milan travel guide: what to book ahead, real places and honest reviews, plus the travelers going soon. Ask them anything and see who is on your dates.',
    ],
];

/**
 * Scam title test (2026-11-07, docs/SEO_SCAM_TITLE_TEST_20261107.md). The cities whose page carries a
 * sourced "Scams and traps" section (app/city_scams.php, 16 at the start) say so in the title and the
 * search snippet; every other city keeps the control title. The title promises only what the page
 * holds, which is the lesson of the September test (its titles promised travelers who were not there).
 * Off: set this to false. Read: impressions, clicks and position, test against control, 28 days.
 */
const RMT_SCAM_TITLE_TEST = true;
/* The test group is fixed at the 16 it started with. A city that gains a scam section later keeps
   the control title, so the groups being compared do not change part way through. */
const RMT_SCAM_TITLE_TEST_CITIES = [
    'amsterdam-netherlands', 'bangkok-thailand', 'barcelona-spain', 'cairo-egypt', 'cancun-mexico',
    'ho-chi-minh-city-vietnam', 'istanbul-turkiye', 'jaipur-india', 'lisbon-portugal', 'marrakech-morocco',
    'mexico-city-mexico', 'paris-france', 'prague-czechia', 'rio-de-janeiro-brazil', 'rome-italy',
    'seminyak-bali-indonesia',
];

function rmt_destination_scam_title(array $d): ?array {
    if (!RMT_SCAM_TITLE_TEST || !function_exists('rmt_city_scams')) return null;
    $slug = (string) ($d['slug'] ?? '');
    if ($slug === '' || !in_array($slug, RMT_SCAM_TITLE_TEST_CITIES, true) || !rmt_city_scams($slug)) return null;
    $n = (string) $d['name'];
    return [
        $n . ' scams, tourist traps and costs (2026) | RuinMyTrip',
        'Scams and traps official travel advice warns about in ' . $n . ', each sourced, plus 2026 costs and honest reviews. Warn the next traveler.',
    ];
}

function rmt_destination_page_title(array $d): string {
    $slug = (string) ($d['slug'] ?? '');
    if ($slug !== '' && ($custom = rmt_meta_test_title('/d/'.$slug)) !== null) return $custom;
    if (isset(RMT_DEST_SOCIAL_TITLE_TEST[$slug])) return RMT_DEST_SOCIAL_TITLE_TEST[$slug][0];
    if ($t = rmt_destination_scam_title($d)) return $t[0];
    return $d['name'].' 2026: costs, tickets, taxes and what nearly ruins it | RuinMyTrip';
}

/**
 * The line under the title in a search result.
 *
 * Everywhere outside the test this is the city's own summary, exactly as it has always been. In
 * the test group it says what the page holds AND that there are people on it, because a summary
 * that describes only the city is a description of a guidebook.
 */
/**
 * What a shared link says about a city, which is a different job from what a search result says.
 *
 * A title is read by somebody who already typed the city into a search box. A social card is read
 * by somebody scrolling past a link a friend posted, who was not looking for anything: "costs,
 * tickets, taxes" is not a reason to stop, and "meet the travelers heading there" is.
 *
 * Separate from the title on purpose. The title experiment running on nine pages is not disturbed
 * by this, and cannot be: these are different fields with different callers.
 */
function rmt_destination_og_title(array $d): string {
    return 'Going to ' . (string) $d['name'] . '? Meet travelers heading there | RuinMyTrip';
}

function rmt_destination_og_description(array $d): string {
    $n = (string) $d['name'];
    return 'Find people traveling to ' . $n . ', ask the ones who have been, share your dates and '
         . 'see who is around when you are. Free to join.';
}

function rmt_destination_page_description(array $d): string {
    $slug = (string) ($d['slug'] ?? '');
    if ($slug !== '' && ($m = rmt_meta_test('/d/'.$slug)) !== null) return $m;
    if (isset(RMT_DEST_SOCIAL_TITLE_TEST[$slug])) return RMT_DEST_SOCIAL_TITLE_TEST[$slug][1];
    if ($t = rmt_destination_scam_title($d)) return $t[1];
    $summary = trim((string) ($d['summary'] ?? ''));
    if ($summary !== '') return $summary;
    /* Six city rows have no summary of their own. The page still links a researched
       note (hotel tax or visitor levy), and that note already has a summary. Use the
       whole sentence. A stock line would invent a review the page does not have. */
    if ($slug !== '' && function_exists('rmt_blog_posts_for_destination')) {
        foreach (rmt_blog_posts_for_destination($slug) as $post) {
            $line = trim((string) ($post['summary'] ?? ''));
            if ($line !== '') return $line;
        }
        foreach (rmt_merged_notes_for('/d/' . $slug) as $post) {
            if (trim($post['summary']) !== '') return trim($post['summary']);
        }
    }
    return '';
}

/**
 * The editorial text a title may call "prices", or '' when it holds none.
 *
 * The title used to read $ed['prices'], a column place_editorial never had (the field is
 * `tickets`), so all 111 write ups were titled "opening hours" or "address & map" while the page
 * led with the price: Ekstedt says 2,900 SEK in its first line and was titled "opening hours".
 * `tickets` is not always a price either ("A la carte, no set menu"), so it counts only when it
 * names an amount or says entry is free. Pages in the search snippet experiment
 * (database/meta_tests.json) keep their title until it reads out, so the test stays clean.
 */
function rmt_place_title_price_text(?array $ed, string $path = ''): string {
    $t = trim((string) ($ed['tickets'] ?? ''));
    if ($t === '' || ($path !== '' && rmt_meta_test($path) !== null)) return '';
    $cur = '(?:[€$£¥]|(?:eur(?:os?)?|usd|gbp|chf|sek|nok|dkk|isk|czk|huf|pln|aud|cad|nzd|jpy|thb|mxn|brl|ars|cop|pen|zar|try|'
         . 'dollars?|pounds?|francs?|kron(?:a|or|er|e)|yen|baht|pesos?|reais|lira|forint|zloty|soles?|rand|dirhams?|rupees?|ringgit|dong|hkd|sgd|aed|inr|krw|twd|idr|myr|vnd)\b)';
    $hit = preg_match('/\d[\d.,\x{00a0} ]*\s*' . $cur . '|[€$£¥]\s*\d|\b(?:usd|eur|gbp|chf|sek|nok|dkk|isk|czk|huf|pln|aud|cad|nzd|jpy|thb|mxn|brl|hkd|sgd|aed|inr|krw|twd|idr|myr|vnd)\s?\d|\bfree\b/iu', $t);
    return $hit ? $t : '';
}

/** Place page title: price/ticket intent, not a fake "reviewed by travelers" claim. */
function rmt_place_page_title(array $p): string {
    /* The old version was honest and too long: "Book of Kells Experience at Trinity College,
       Dublin 2026: tickets, prices and is it worth visiting | RuinMyTrip" is 110 characters, and
       a search result shows about 60. Everything that made it a good title -- the word tickets,
       the word prices, the year -- was past the cut.

       So it is assembled to a budget instead, dropping the least load-bearing part first: the
       brand, then the year, then the city. The name and what the page answers always survive,
       because those are the two things somebody is searching for. */
    /* The answer has to be one the page can actually give. "prices & hours" over a page with
       neither is a promise broken in the first second, which is worse for a reader than a duller
       title and worse for the site than no click. A page we hold only an address and a point for
       says so, and that is still a real answer to "where is it". */
    $hasHours  = (int) ($p['hours_count'] ?? 0) > 0;
    $hasPrices = ($p['price_level'] ?? null) !== null
              || trim((string) ($p['editorial_prices'] ?? '')) !== '';
    // A shut venue's title says so before anything else. "Prices" on a restaurant that closed is
    // the one promise its page can no longer keep.
    $status = (string) ($p['status'] ?? 'active');
    $answer = match (true) {
        $status === 'permanently_closed' => 'now closed',
        $status === 'temporarily_closed' => 'temporarily closed',
        $hasPrices && $hasHours => 'prices & hours',
        $hasPrices              => (string) ($p['type'] ?? '') === 'hotel' ? 'prices & fees' : 'prices',
        $hasHours               => 'opening hours',
        default                 => 'address & map',
    };
    $name = trim((string) ($p['name'] ?? 'Place'));
    $city = trim((string) ($p['dest_name'] ?? ''));
    $year = date('Y');

    foreach ([
        $name . ', ' . $city . ' ' . $year . ': ' . $answer . ' | RuinMyTrip',
        $name . ', ' . $city . ' ' . $year . ': ' . $answer,
        $name . ' ' . $year . ': ' . $answer,
        $name . ': ' . $answer,
    ] as $candidate) {
        if ($city === '' && str_contains($candidate, ', ')) continue;
        if (mb_strlen($candidate) <= 60) return $candidate;
    }
    /* A name that will not fit beside the answer gets shortened, not the answer. "Book of Kells
       Experience at Trinity…: tickets & prices" is a usable result; the same name alone is a page
       about nothing in particular. */
    $room = 60 - mb_strlen(': ' . $answer) - 1;
    $short = mb_substr($name, 0, max(12, $room));
    $sp = mb_strrpos($short, ' ');
    if ($sp !== false && $sp > $room * 0.5) $short = mb_substr($short, 0, $sp);
    return rtrim($short, " ,;:-–—") . '…: ' . $answer;
}

/** YYYY-MM-DD for sitemap lastmod, or null when we do not actually know. */
function rmt_sitemap_day(?string $ts): ?string {
    if ($ts === null || $ts === '') return null;
    $t = strtotime($ts);
    return $t ? gmdate('Y-m-d', $t) : null;
}

/**
 * Public URLs worth sending to crawlers. Empty community indexes (meetups, going, leaderboard,
 * blog with no posts) stay out: they are thin pages, not a ranking strategy.
 *
 * @return list<array{loc:string, lastmod:?string}>
 */
function rmt_sitemap_entries(): array {
    $out = [];
    $add = static function (string $path, ?string $mod = null) use (&$out): void {
        $out[] = ['loc' => url(ltrim($path, '/')), 'lastmod' => rmt_sitemap_day($mod)];
    };

    $add('/');
    $add('/explore');
    $add('/travelers');
    $add('/founding');
    $add('/start');
    $add('/editorial-policy');
    $add('/terms');
    $add('/privacy');
    $add('/guidelines');
    $add('/affiliate');
    $add('/safety');

    $nCol = (int) (q_one("SELECT COUNT(*) c FROM collections WHERE status='published'")['c'] ?? 0);
    if ($nCol > 0) $add('/collections');

    $nMeet = (int) (q_one("SELECT COUNT(*) c FROM meetups WHERE status='published'")['c'] ?? 0);
    if ($nMeet > 0) $add('/meetups');

    $nGoing = (int) (q_one("SELECT COUNT(*) c FROM trips t WHERE t.visibility='public' AND t.status='published' AND t.date_from IS NOT NULL AND t.date_to IS NOT NULL")['c'] ?? 0);
    if ($nGoing > 0) $add('/going');

    $nMemberReviews = (int) (q_one(
        "SELECT COUNT(*) c FROM reviews r JOIN users u ON u.id=r.user_id
         WHERE r.status='published' AND u.role <> ?",
        [RMT_EDITORIAL_ROLE]
    )['c'] ?? 0);
    if ($nMemberReviews > 0) $add('/reviews');
    $nTrips = (int) (q_one("SELECT COUNT(*) c FROM trips WHERE status='published'")['c'] ?? 0);
    if ($nMemberReviews + $nTrips > 0) $add('/discover');

    $nCommunity = (int) (q_one(
        "SELECT COUNT(*) c FROM reviews r JOIN users u ON u.id=r.user_id
         WHERE r.status='published' AND u.role <> ?",
        [RMT_EDITORIAL_ROLE]
    )['c'] ?? 0);
    if ($nCommunity > 0) $add('/leaderboard');

    if (function_exists('rmt_sitemap_tags')) {
        $tags = rmt_sitemap_tags();
        if ($tags) {
            $add('/tags');
            foreach ($tags as $t) $add('/tag/'.$t['name']);
        }
    }

    // Country hubs stay off this list. The live sitemap is app/sitemap.php, and it
    // submits /travel-buddies/{country} instead of /in/{country}.
    foreach (q_all('SELECT slug FROM destinations') as $d) $add('/d/'.$d['slug']);

    foreach (q_all("SELECT DISTINCT d.slug FROM destinations d
                    WHERE EXISTS (SELECT 1 FROM trip_photos tp JOIN trips t ON t.id=tp.trip_id WHERE t.destination_id=d.id AND t.status='published')
                       OR EXISTS (SELECT 1 FROM review_photos rp JOIN reviews r ON r.id=rp.review_id WHERE r.destination_id=d.id AND r.status='published')") as $d) {
        $add('/d/'.$d['slug'].'/photos');
    }

    /* Public trips only. This queue hands URLs to search engines, and a private trip's URL is not
       ours to hand anybody: the page itself 404s for a stranger, so all this ever did was announce
       that the URL exists and spend the quota saying it. */
    foreach (q_all("SELECT id,slug,created_at FROM trips
                     WHERE status='published' AND COALESCE(visibility,'public')='public'") as $t) {
        $add('trip/'.$t['id'].'/'.$t['slug'], $t['created_at'] ?? null);
    }
    foreach (q_all("SELECT slug, created_at FROM collections WHERE status='published'") as $c) {
        $add('c/'.$c['slug'], $c['created_at'] ?? null);
    }
    foreach (q_all("SELECT r.id, r.slug, r.title, r.subject_name, r.created_at FROM reviews r
                     JOIN users u ON u.id=r.user_id
                    WHERE r.status='published' AND u.role <> ?", [RMT_EDITORIAL_ROLE]) as $rv) {
        $add('review/'.$rv['id'].'/'.($rv['slug'] ?: rmt_review_slug($rv)), $rv['created_at'] ?? null);
    }
    foreach (q_all("SELECT username FROM users WHERE status='active'") as $u) {
        $add('u/'.$u['username']);
    }
    return $out;
}

const RMT_INDEXNOW_KEY = 'b7c4e91a2d8f4e0c9a1b6d5f3e8c2a70';

/**
 * Submit URLs to IndexNow (Bing, Yandex, others). Fire-and-forget; never call on a page view.
 * Google does not consume IndexNow; it still needs the sitemap.
 */
function rmt_indexnow_submit(array $urls): bool {
    $urls = array_values(array_unique(array_filter(array_map('strval', $urls))));
    if (!$urls) return false;
    $host = parse_url((string) cfg('app_url'), PHP_URL_HOST) ?: 'ruinmytrip.com';
    $payload = json_encode([
        'host' => $host,
        'key' => RMT_INDEXNOW_KEY,
        'keyLocation' => 'https://'.$host.'/'.RMT_INDEXNOW_KEY.'.txt',
        'urlList' => array_slice($urls, 0, 10000),
    ], JSON_UNESCAPED_SLASHES);
    $ctx = stream_context_create(['http' => [
        'method'  => 'POST',
        'header'  => "Content-Type: application/json; charset=utf-8\r\nUser-Agent: RuinMyTrip/1.0 IndexNow\r\n",
        'content' => $payload,
        'timeout' => 15,
        'ignore_errors' => true,
    ]]);
    $ok = @file_get_contents('https://api.indexnow.org/indexnow', false, $ctx);
    return $ok !== false;
}

/* ------------------------------------------------------------------ announcing new pages */

/**
 * Remember that a URL is new or changed, so the next flush can tell search engines about it.
 *
 * Deliberately not a submit. Publishing a post must not wait on somebody else's API, and a search
 * engine being briefly out of date is a smaller problem than a member watching a spinner because
 * api.indexnow.org is slow. Writing the row is one insert; the talking happens on a schedule.
 *
 * Silently does nothing if the queue table is not there yet, so a deploy that runs the app before
 * its migration cannot take publishing down with it.
 */
function rmt_seo_announce(string $path): void {
    $url = str_starts_with($path, 'http') ? $path : url(ltrim($path, '/'));
    // Inside a transaction (publish_editorial.php runs one), a duplicate url is a real server side
    // error on Postgres that aborts the whole transaction even though it is caught here, so every
    // later statement failed with 25P02 and the editorial publish rolled back on each deploy. A
    // savepoint confines the failure to this one insert. SQLite and Postgres both support it.
    $pdo = db();
    $sp = $pdo->inTransaction();
    try {
        if ($sp) $pdo->exec('SAVEPOINT rmt_seo_announce');
        q_run('INSERT INTO seo_ping_queue (url, created_at) VALUES (?,?)', [$url, date('Y-m-d H:i:s')]);
        if ($sp) $pdo->exec('RELEASE SAVEPOINT rmt_seo_announce');
    } catch (\PDOException $e) {
        // A duplicate means it is already queued, which is the correct state. Anything else is
        // not worth failing a publish over.
        if ($sp) {
            try { $pdo->exec('ROLLBACK TO SAVEPOINT rmt_seo_announce'); } catch (\PDOException $e2) {}
        }
    }
}

/**
 * Flush, but only when there is something that has been waiting a while.
 *
 * This is called from the sitemap request, which is the one moment where announcing is obviously
 * relevant and where the cost lands on a crawler rather than on a member. The age check batches a
 * burst of publishing into one submission and stops a busy hour turning into an API call per page.
 */
function rmt_seo_flush_if_due(int $minAgeMinutes = 5): int {
    try {
        $oldest = q_one('SELECT created_at FROM seo_ping_queue WHERE sent_at IS NULL ORDER BY id LIMIT 1');
    } catch (\PDOException $e) {
        return 0;   // table not migrated yet; a sitemap request is not the place to fail
    }
    if (!$oldest) return 0;
    if (strtotime((string) $oldest['created_at']) > time() - $minAgeMinutes * 60) return 0;
    return rmt_seo_flush(500);
}

/** @return list<string> URLs waiting to go out, oldest first. */
function rmt_seo_pending(int $limit = 500): array {
    $rows = q_all('SELECT url FROM seo_ping_queue WHERE sent_at IS NULL ORDER BY id LIMIT ' . (int) $limit);
    return array_map(static fn(array $r): string => (string) $r['url'], $rows);
}

/**
 * Submit everything waiting and mark it done. Returns how many URLs went out.
 *
 * A failed submit leaves the rows pending on purpose: IndexNow being down for an hour should cost
 * an hour of delay, not the announcement itself.
 */
function rmt_seo_flush(int $limit = 500): int {
    $urls = rmt_seo_pending($limit);
    if (!$urls) return 0;
    if (!rmt_indexnow_submit($urls)) return 0;
    $now = date('Y-m-d H:i:s');
    $in = implode(',', array_fill(0, count($urls), '?'));
    q_run("UPDATE seo_ping_queue SET sent_at = ? WHERE url IN ($in)", array_merge([$now], $urls));
    return count($urls);
}

/* --------------------------------------------------------------- what a result looks like */

/**
 * A title that survives being shown in a search result.
 *
 * Google gives a title roughly 60 characters before it truncates, and every character spent on
 * something the reader already knows is one the headline does not get. Review pages were spending
 * theirs on " — review by @ruinmytrip | RuinMyTrip": a suffix on every result, on a site whose
 * name is already in the URL and the breadcrumb, pushing the actual subject off the end.
 *
 * The brand is appended only when it fits. Being recognisable is worth something; being
 * recognisable instead of legible is not.
 */
function rmt_meta_title(string $head, string $brand = 'RuinMyTrip', int $max = 60): string {
    $head = trim(preg_replace('/\s+/', ' ', strip_tags($head)) ?? '');
    if ($head === '') return $brand;
    if (mb_strlen($head) > $max) {
        /* A headline with a natural break inside the budget ends there, as a whole phrase, instead
           of mid-clause with "…" (2026-11-07: 145 editorial review titles and 63 guide titles read
           "…the Hotel Bill…" in search results). The last ": ", ", ", " - " or " and " between
           28 characters and the limit wins; with none, the word-boundary cut below still applies. */
        $best = null;
        foreach ([': ', ', ', ' - ', ' – ', ' and '] as $sep) {
            for ($p = mb_strpos($head, $sep); $p !== false; $p = mb_strpos($head, $sep, $p + 1)) {
                if ($p >= 28 && $p <= $max && ($best === null || $p > $best)) $best = $p;
            }
        }
        if ($best !== null) return rtrim(mb_substr($head, 0, $best), " ,;:-–—");
        $cut = mb_substr($head, 0, $max);
        $sp = mb_strrpos($cut, ' ');
        // Never break a word: a title ending "expensi…" reads as a broken page, not a long one.
        // A headline this long has already used the whole budget, so the brand does not go on.
        return rtrim($sp !== false && $sp > $max * 0.6 ? mb_substr($cut, 0, $sp) : $cut, " ,;:-–—") . '…';
    }
    $withBrand = $head . ' | ' . $brand;
    return mb_strlen($withBrand) <= $max ? $withBrand : $head;
}

/**
 * Search snippet experiment: a hand written description for a named path, read from
 * database/meta_tests.json. Only the meta description (and a test's optional "title") changes;
 * URL, canonical, robots and body stay as they are, so the before and after clicks compare one thing.
 */
function rmt_meta_test(string $path, string $field = 'description'): ?string {
    static $map = null;
    if ($map === null) {
        $raw = @file_get_contents(BASE_PATH . '/database/meta_tests.json');
        $j = $raw ? json_decode($raw, true) : null;
        $map = is_array($j['tests'] ?? null) ? $j['tests'] : [];
    }
    $d = trim((string) ($map[$path][$field] ?? ''));
    return $d !== '' ? $d : null;
}

/** The test title for a path, if the experiment sets one (same file, key "title"). */
function rmt_meta_test_title(string $path): ?string {
    return rmt_meta_test($path, 'title');
}

/**
 * A description that ends where a sentence does.
 *
 * The old one took 155 characters of the body and hung an ellipsis off whatever word it landed in
 * the middle of, so the one line a searcher reads before deciding stopped mid-thought. Preferring
 * a sentence boundary costs a few characters and reads like something somebody wrote.
 */
function rmt_meta_description(string $text, int $max = 155): string {
    $text = trim(preg_replace('/\s+/', ' ', strip_tags($text)) ?? '');
    if ($text === '') return '';
    if (mb_strlen($text) <= $max) return $text;

    $cut = mb_substr($text, 0, $max);
    // The last sentence that finishes inside the budget, if it is not so early that we throw the
    // description away to get it.
    if (preg_match_all('/[.!?](?=\s|$)/u', $cut, $m, PREG_OFFSET_CAPTURE)) {
        $last = (int) end($m[0])[1];
        $upTo = mb_strlen(substr($cut, 0, $last + 1));
        // A third of the budget is enough: a complete short sentence reads better than a long
        // one that stops mid-clause, but a two-word opener is not a description.
        if ($upTo >= $max * 0.35) return mb_substr($cut, 0, $upTo);
    }
    $sp = mb_strrpos($cut, ' ');
    return rtrim($sp !== false ? mb_substr($cut, 0, $sp) : $cut, " ,;:-–—") . '…';
}

/**
 * A stored timestamp ("2026-07-25 03:30:37", UTC like every row this app writes) as ISO 8601 for
 * structured data. Google reads "2026-07-25 03:30:37" as ambiguous; a bare date passes through.
 */
function rmt_iso_datetime(?string $ts): ?string {
    $ts = trim((string) $ts);
    if ($ts === '') return null;
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $ts)) return $ts;
    try { return (new DateTimeImmutable($ts, new DateTimeZone('UTC')))->format(DATE_ATOM); }
    catch (Throwable $e) { return null; }
}

/** schema.org author for a row: the editorial Organization, or the member as a Person. */
function rmt_jsonld_author(array $row): ?array {
    if (rmt_is_editorial($row)) return ['@type' => 'Organization', 'name' => rmt_editorial_name(), 'url' => url('editorial-policy')];
    $a = $row['author'] ?? null;
    if (!is_array($a) || empty($a['username'])) return null;
    return ['@type' => 'Person', 'name' => (string) ($a['display_name'] ?: $a['username']), 'url' => url('u/' . $a['username'])];
}

