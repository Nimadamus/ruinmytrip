<?php
/**
 * A sitemap index with cached, partitioned children.
 *
 * What was here before worked and would not have kept working: one file, about twenty unbounded
 * queries per request, every URL decided by hand-written SQL that had its own opinion about what
 * belongs in the index. At 575 URLs that is ~400ms. The queries have no LIMIT, so the cost rises
 * with the site, and the second opinion is the real problem -- the sitemap could disagree with the
 * page's own robots meta and nothing would notice.
 *
 * Three changes.
 *
 *   INCLUSION IS NOT DECIDED HERE. Every entity group asks rmt_indexable(). If a page says
 *   noindex, it is not in the sitemap; if it is in the sitemap, the page says index. That
 *   contradiction is now impossible to express rather than merely discouraged.
 *
 *   PARTITIONED FROM THE START. Children split at RMT_SITEMAP_MAX. The limit is 50,000 and the
 *   split is at 5,000, not because 5,000 is special but because the code paths that partition have
 *   to be the ones that run every day -- a partitioning branch first exercised at 50,001 URLs is a
 *   branch nobody has ever seen work.
 *
 *   CACHED. Each child is rendered once and kept. A crawler pulling the index and eleven children
 *   pays for one generation, not twelve.
 *
 * LASTMOD is emitted only where a real timestamp exists. Stamping every URL with today's date on
 * every request is worse than omitting it: it tells a crawler the whole site changed, every day,
 * which is a signal that gets ignored once and then permanently distrusted.
 */

declare(strict_types=1);

/** Well under the 50,000 protocol limit, so the partitioning path is the normal path. */
const RMT_SITEMAP_MAX = 5000;

/** How long a generated child stays fresh. Content changes are rarer than crawler visits. */
const RMT_SITEMAP_TTL = 21600;   // 6 hours

/**
 * The groups, in the order the index lists them.
 *
 * Splitting by entity type is not cosmetic: Search Console reports coverage per submitted sitemap,
 * so "places are indexed and neighborhoods are not" is a question this shape can answer and one
 * big file cannot.
 */
const RMT_SITEMAP_GROUPS = ['core', 'destinations', 'categories', 'neighborhoods', 'places',
                            'blog', 'guides', 'community', 'profiles', 'lists', 'talk'];

/* Blog posts and guides are submitted again (owner approved, 2026-10-30), but only the ones that
   are an article rather than a stub. Every rule below is a property of the row, so a new post is
   judged the same way without anybody listing it. See rmt_sitemap_articles(). */

/** Words of body text, tags stripped. A 2026 fee note runs 250 to 380; a stub runs 35. */
const RMT_SITEMAP_ARTICLE_MIN_WORDS = 250;

/** A page linking more distinct city pages than this is a roundup of links, not an article about
    a place. Same line blog_show() draws when it decides a post is about no city in particular. */
const RMT_SITEMAP_ROUNDUP_MAX_CITIES = 2;

/** Five word shingle overlap at or above which a later page is a near copy of an earlier one. */
const RMT_SITEMAP_NEAR_DUP = 0.5;

/** A talk post is submitted when somebody else answered it, or when it is a write up on its own. */
const RMT_SITEMAP_TALK_MIN_WORDS = 150;

/**
 * Every URL in one group, already filtered to what is indexable.
 *
 * @return list<array{loc:string,lastmod:?string}>
 */
function rmt_sitemap_group(string $group): array {
    $out = [];
    $add = static function (string $path, ?string $mod = null) use (&$out): void {
        $out[] = ['loc' => url(ltrim($path, '/')), 'lastmod' => rmt_sitemap_day($mod)];
    };

    switch ($group) {
        case 'core':
            // Pages that are the site rather than an entity in it. Community indexes are included
            // only when they have something on them -- an empty /meetups is a thin page, not a
            // ranking strategy.
            // The /guides and /blog index pages are not submitted; the articles themselves are,
            // in their own sitemaps, when they pass rmt_sitemap_articles() (2026-10-30).
            // /reviews comes back on its own once a traveler, rather than the house account,
            // has published one.
            /* Trimmed 2026-12-25 (his recovery order): only pages that answer a search are handed to
               Google. Forms, account doors, legal boilerplate and member lists stay open and
               indexable, they are just not submitted. A people page comes back below on its own once
               real members are on it. */
            foreach (['/', '/tourist-tax-calculator', '/tourist-tax-2027', '/2027-travel-fees-index', '/trip-claim-checker', '/cruise-gratuities', '/cruise-port-fees', '/cruise-planner',
                      '/ruined', '/explore', '/buddies', '/buddies/cruise', '/about', '/editorial-policy', '/privacy', '/safety'] as $p) $add($p);
            foreach (array_keys(RMT_BUDDY_LANDING) as $bl) $add('/' . rmt_buddy_landing_path($bl));
            /* Hosts & Locals: a city page only when a real member is on it, and the hub only then too. */
            if (function_exists('rmt_hl_city_counts')) {
                $hlAny = false;
                foreach (q_all('SELECT id, slug FROM destinations') as $hd) {
                    $hc = rmt_hl_city_counts((int) $hd['id']);
                    if ($hc['locals'] + $hc['hosts'] > 0) { $add('/hosts-locals/destinations/' . $hd['slug']); $hlAny = true; }
                }
                if ($hlAny) $add('/hosts-locals');
            }
            // Sailing pages, only once a real member has posted that ship and day (app/sailings.php, 2026-11-19).
            if (function_exists('rmt_sailings_live')) {
                foreach (rmt_sailings_live(500) as $sl) $add(rmt_sailing_path((string) $sl['ship'], (string) $sl['date_from']));
            }
            // Occasion pages, only once a real member is on one (app/occasions.php).
            if (function_exists('rmt_occasions_upcoming')) {
                foreach (rmt_occasions_upcoming() as $oc) if (rmt_occasion_indexable($oc)) $add('/e/' . $oc['slug']);
            }

            $has = static fn(string $sql, array $a = []): bool => (int) (q_one($sql, $a)['c'] ?? 0) > 0;
            if ($has("SELECT COUNT(*) c FROM collections WHERE status='published'"))  $add('/collections');
            // Same rule the browse page applies to itself: /communities is worth a result once at
            // least one community has earned its place on it, and is a thin page before that.
            if ($has("SELECT COUNT(*) c FROM collections c2 WHERE c2.status='published'
                        AND c2.join_policy IN ('open','invite')
                        AND (SELECT COUNT(*) FROM collection_members m
                              WHERE m.collection_id=c2.id AND m.status='active') >= " . RMT_COMMUNITY_MIN_MEMBERS . "
                        AND (SELECT COUNT(*) FROM collection_items i WHERE i.collection_id=c2.id) >= " . RMT_COMMUNITY_MIN_ITEMS))
                $add('/communities');
            if ($has("SELECT COUNT(*) c FROM meetups WHERE status='published'"))      $add('/meetups');
            foreach (q_all("SELECT id FROM buddy_posts WHERE status='open' AND date_to >= ?", [date('Y-m-d')]) as $bp) $add('/buddy/' . (int) $bp['id']);
            if ($has("SELECT COUNT(*) c FROM trips t WHERE t.visibility='public' AND t.status='published' AND t.date_from IS NOT NULL AND t.date_to IS NOT NULL")) $add('/going');
            if ($has("SELECT COUNT(*) c FROM posts WHERE status='published'"))       $add('/talk');
            if ($has("SELECT COUNT(*) c FROM reviews r JOIN users u ON u.id=r.user_id
                       WHERE r.status='published' AND u.role <> ?", [RMT_EDITORIAL_ROLE])) {
                $add('/reviews');
                $add('/leaderboard');
            }

            // Country hubs (/in/greece) are lists of cities plus the old cost guides.
            // The page we want crawled for "travel buddies in Greece" is /travel-buddies/greece,
            // already added above. Submitting both asks Google to rank the guidebook.
            if (function_exists('rmt_sitemap_tags')) {
                $tags = rmt_sitemap_tags();
                if ($tags) {
                    $add('/tags');
                    foreach ($tags as $t) $add('/tag/' . $t['name']);
                }
            }
            break;

        case 'destinations':
            foreach (rmt_index_destinations() as $d) {
                if (!$d['verdict']['ok']) continue;
                $add('/d/' . $d['slug'], rmt_sitemap_destination_mod((int) $d['id'], (string) $d['slug']));
                // The people page for the city. It answers "travel buddy in X" and "who is going to
                // X", but only once a real member is on it (Q1, 2026-10-01): an empty one is a template.
                if (rmt_city_member_signal((int) $d['id']) > 0) $add('/d/' . $d['slug'] . '/travelers');
            }
            /* Destination hubs (app/hubs.php, approved by Nima 2026-11-14): a warnings page with
               enough sourced items, and its one-kind pages. */
            if (function_exists('rmt_warnings_city') && function_exists('rmt_city_scams_all')) {
                foreach (array_keys(rmt_city_scams_all()) as $ws) {
                    $w = rmt_warnings_city((string) $ws);
                    if (!$w || !rmt_warnings_indexable($w)) continue;
                    $add('/warnings/' . $ws, $w['checked'] !== '' ? $w['checked'] : null);
                    foreach ($w['type_pages'] as $wt) $add('/warnings/' . $ws . '/' . RMT_WARNING_TYPE_SLUGS[$wt], $w['checked'] !== '' ? $w['checked'] : null);
                }
            }
            break;

        case 'places':
            /* Only the reviewed list in database/sitemap_places.txt (Nima, 2026-10-30): places
               with a checked editorial review. The catalog as a whole was 832 of the URLs we
               handed Google and ranked for restaurant names; a page with hours and nothing else
               stays indexable for the traveler who has it, but is not submitted. Each listed
               place is still asked rmt_indexable(), so the list can never put a noindex page
               here. An empty or missing list file turns the group off. */
            $allow = rmt_sitemap_place_allowlist();
            if (!$allow) break;
            foreach (rmt_index_places() as $pl) {
                if (!isset($allow[(string) $pl['slug']]) || !$pl['verdict']['ok']) continue;
                $mod = $pl['updated_at'] ?? null;
                if (($md = rmt_merged_day('/p/' . $pl['slug'])) !== null) $mod = max((string) $mod, $md);
                $add('/p/' . $pl['slug'], $mod);
            }
            break;

        case 'categories':
        case 'neighborhoods':
            // Still indexable, still linked from the city a person is reading. Not submitted.
            break;

        case 'blog':
        case 'guides':
            // Published, indexable, and an article: see rmt_sitemap_articles() for the rules.
            foreach (rmt_sitemap_articles($group)['include'] as $row) $add($row['path'], $row['mod']);
            break;

        case 'community':
            foreach (q_all("SELECT r.id, r.slug, r.title, r.subject_name, r.created_at FROM reviews r
                              JOIN users u ON u.id = r.user_id
                             WHERE r.status='published' AND u.role <> ?", [RMT_EDITORIAL_ROLE]) as $r) {
                $add('review/' . $r['id'] . '/' . ($r['slug'] ?: rmt_review_slug($r)), $r['created_at'] ?? null);
            }
            /* Public trips that have something on them. A trip marked for followers or for
               nobody must never be handed to a crawler, and a bare plan -- a city and two dates --
               is a real page but not one to ask Google to index while it is still empty. */
            foreach (q_all("SELECT id, user_id, slug, body, visibility, created_at FROM trips
                             WHERE status='published' AND COALESCE(visibility,'public')='public'") as $t) {
                if (!rmt_trip_has_substance($t)) continue;
                $add('trip/' . $t['id'] . '/' . $t['slug'], $t['created_at'] ?? null);
            }
            /* Photographs with something written on them. A photo page whose caption is empty is
               an image on a URL, which is the definition of a thin page and is not worth asking
               anybody to index; one with a caption is a picture of a place with a sentence about
               it, which is exactly what image search is for. Public trips only, same rule as the
               trips above, and a review is public by definition. */
            foreach (q_all("SELECT tp.id, tp.created_at FROM trip_photos tp
                              JOIN trips t ON t.id = tp.trip_id
                             WHERE t.status='published' AND COALESCE(t.visibility,'public')='public'
                               AND tp.caption IS NOT NULL AND tp.caption <> ''") as $ph) {
                $add('photo/trip/' . (int) $ph['id'], $ph['created_at'] ?? null);
            }
            /* Plans on public trips, where the plan itself is not private and has something on
               it. Same question the page asks itself, so the sitemap and the robots tag cannot
               disagree: a title and a day is a real page for the people going and a thin one for
               a stranger. */
            foreach (q_all("SELECT a.id, a.notes, a.created_at,
                                   (SELECT COUNT(*) FROM activity_photos ap
                                     WHERE ap.activity_id = a.id AND ap.status = 'published') photo_count,
                                   (SELECT COUNT(*) FROM activity_joins j
                                     WHERE j.activity_id = a.id AND j.state = 'going') going_count
                              FROM trip_activities a
                              JOIN trips t ON t.id = a.trip_id
                             WHERE a.status = 'published' AND t.status = 'published'
                               AND COALESCE(t.visibility,'public') = 'public'
                               AND COALESCE(a.visibility,'trip') = 'trip'
                               AND a.cancelled_at IS NULL") as $ac) {
                if (!rmt_activity_has_substance($ac)) continue;
                $add('activity/' . (int) $ac['id'], $ac['created_at'] ?? null);
            }
            foreach (q_all("SELECT rp.id, rp.created_at FROM review_photos rp
                              JOIN reviews r ON r.id = rp.review_id
                              JOIN users u ON u.id = r.user_id
                             WHERE r.status='published' AND u.role <> ?
                               AND rp.caption IS NOT NULL AND rp.caption <> ''", [RMT_EDITORIAL_ROLE]) as $ph) {
                $add('photo/review/' . (int) $ph['id'], $ph['created_at'] ?? null);
            }
            break;

        case 'profiles':
            // An empty profile is a page with a username on it. It was in the sitemap before this.
            foreach (rmt_index_profiles() as $u) {
                if (!$u['verdict']['ok']) continue;
                $add('u/' . $u['username']);
            }
            break;

        case 'talk':
            /* Same question the page itself asks: a post is in the index when it stands on its own
               or when it drew a conversation. Asking rmt_indexable() here rather than repeating the
               rule is the point -- a sitemap that disagrees with the page's own robots tag is a
               contradiction we would rather not ship. */
            foreach (q_all("SELECT p.id, p.body, p.status, p.created_at, p.updated_at, p.repost_of,
                                   (SELECT COUNT(*) FROM comments cm
                                     WHERE cm.target_type='post' AND cm.target_id=p.id
                                       AND cm.status='published') reply_count,
                                   (SELECT COUNT(*) FROM comments cm
                                     WHERE cm.target_type='post' AND cm.target_id=p.id
                                       AND cm.status='published' AND cm.user_id <> p.user_id) other_reply_count
                              FROM posts p JOIN users u ON u.id=p.user_id
                             WHERE p.status='published' AND u.status='active'") as $p2) {
                if (!rmt_indexable('post', $p2)['ok']) continue;
                /* Indexable is not the same as worth submitting (2026-10-30). The ten questions the
                   site asked openly had no answers and fifty to eighty words each: real pages for a
                   member who wants to answer, and a question with no answer for a searcher. The
                   page keeps its own robots tag; it is only left out of the sitemap. */
                if (!rmt_sitemap_talk_ok($p2)) continue;
                $add('post/' . (int) $p2['id'], $p2['updated_at'] ?: ($p2['created_at'] ?? null));
            }
            break;

        case 'lists':
            foreach (rmt_index_lists() as $c) {
                if (!$c['verdict']['ok']) continue;
                $add('c/' . $c['slug'], $c['updated_at'] ?: ($c['created_at'] ?? null));
            }
            break;
    }

    // One URL, once. Two identical <loc> entries in a sitemap is a self-inflicted duplicate.
    $seen = [];
    $unique = [];
    foreach ($out as $row) {
        if (isset($seen[$row['loc']])) continue;
        $seen[$row['loc']] = true;
        $unique[] = $row;
    }
    return $unique;
}

/** One child sitemap's XML. */
function rmt_sitemap_render(array $rows): string {
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
         . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($rows as $r) {
        $xml .= '  <url><loc>' . e($r['loc']) . '</loc>';
        if (!empty($r['lastmod'])) $xml .= '<lastmod>' . e($r['lastmod']) . '</lastmod>';
        $xml .= "</url>\n";
    }
    return $xml . '</urlset>';
}

/**
 * Generate every group, partition it, and store the XML.
 *
 * Called by the maintenance script and, as a fallback, by a request that finds nothing cached. It
 * deletes the parts of a group before writing them so that a group which SHRANK does not leave a
 * stale part 2 behind claiming URLs that no longer qualify.
 *
 * @return array<string,int> group => url count
 */
function rmt_sitemap_generate(): array {
    $counts = [];
    foreach (RMT_SITEMAP_GROUPS as $group) {
        // One group failing must not take the rest with it. The first version of this had no
        // try/catch, a query in the second group referenced a column that exists only in a test
        // fixture, and the deploy shipped a sitemap containing exactly one file -- silently,
        // because the caller logs and continues. A broken group now costs that group and nothing
        // else, and the group that failed keeps whatever it last generated rather than vanishing.
        try {
            $rows = rmt_sitemap_group($group);
        } catch (Throwable $e) {
            error_log('sitemap: group ' . $group . ' failed: ' . $e->getMessage());
            $counts[$group] = -1;
            continue;
        }
        $counts[$group] = count($rows);
        q_run("DELETE FROM sitemap_cache WHERE group_key = ?", [$group]);
        if (!$rows) continue;
        $parts = array_chunk($rows, RMT_SITEMAP_MAX);
        foreach ($parts as $i => $chunk) {
            q_run("INSERT INTO sitemap_cache (group_key, part, xml, url_count, generated_at)
                   VALUES (?,?,?,?,?)",
                  [$group, $i + 1, rmt_sitemap_render($chunk), count($chunk), date('Y-m-d H:i:s')]);
        }
    }
    return $counts;
}

/**
 * The reviewed place slugs that may be submitted (database/sitemap_places.txt), as a set.
 * Blank lines and # comments are ignored; anything that is not a slug is ignored.
 * @return array<string,true>
 */
/**
 * When a city page last gained something a reader can see, or null when nothing dated is on it.
 *
 * A destination row has no timestamp, so until 2026-11-10 the destinations sitemap carried no
 * lastmod at all and a rewritten city page looked exactly like an untouched one. Two things on
 * the page do carry a real date (three since 2026-12-23: a merged ticket note, dated the day of the
 * merge): a sourced scam item (the day it was checked against the official
 * advice it quotes) and a published review of the city (the day it was published). The newer of
 * the two is the date. Nothing else moves it: not a deploy, not a sitemap rebuild, not a review's
 * updated_at, which editorial publish runs touch without changing a word. A city with neither
 * gets no lastmod, which is the honest answer.
 */
function rmt_sitemap_destination_mod(int $destId, string $slug): ?string {
    static $reviewed = null;
    if ($reviewed === null) {
        $reviewed = [];
        foreach (q_all("SELECT destination_id, MAX(created_at) m FROM reviews
                         WHERE status = 'published' AND destination_id IS NOT NULL
                         GROUP BY destination_id") as $r) {
            $reviewed[(int) $r['destination_id']] = (string) $r['m'];
        }
    }
    $days = [];
    if (($d = rmt_sitemap_day($reviewed[$destId] ?? null)) !== null) $days[] = $d;
    $scams = function_exists('rmt_city_scams') ? rmt_city_scams($slug) : null;
    foreach ((array) ($scams['items'] ?? []) as $it) {
        $c = (string) ($it['checked'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $c) && ($d = rmt_sitemap_day($c)) !== null) $days[] = $d;
    }
    // A note or guide merged into the page: the day its text arrived.
    if (($d = rmt_sitemap_day(rmt_merged_day('/d/' . $slug))) !== null) $days[] = $d;
    $today = gmdate('Y-m-d');
    $days = array_filter($days, static fn(string $x): bool => $x <= $today);
    return $days ? max($days) : null;
}

function rmt_sitemap_place_allowlist(?string $file = null): array {
    $file ??= BASE_PATH . '/database/sitemap_places.txt';
    if (!is_file($file)) return [];
    $out = [];
    foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !preg_match('/^[a-z0-9][a-z0-9-]{0,190}$/', $line)) continue;
        $out[$line] = true;
    }
    return $out;
}

/** The parts currently cached, in index order. */
function rmt_sitemap_parts(): array {
    $rows = q_all("SELECT group_key, part, url_count, generated_at, xml FROM sitemap_cache");
    $order = array_flip(RMT_SITEMAP_GROUPS);
    usort($rows, static fn($a, $b) => [$order[$a['group_key']] ?? 99, (int) $a['part']]
                                  <=> [$order[$b['group_key']] ?? 99, (int) $b['part']]);
    return $rows;
}

/**
 * The day a child sitemap last changed: the newest real lastmod of the URLs in it, or null when none
 * of them has one. Never the day the cache was rebuilt, which is what the index said until 2026-12-25.
 */
function rmt_sitemap_part_mod(array $row): ?string {
    preg_match_all('#<lastmod>(\d{4}-\d{2}-\d{2})</lastmod>#', (string) ($row['xml'] ?? ''), $m);
    return $m[1] ? max($m[1]) : null;
}

/** Is anything cached, and is the oldest part still fresh? */
function rmt_sitemap_is_stale(): bool {
    $row = q_one("SELECT MIN(generated_at) t, COUNT(*) c FROM sitemap_cache");
    if (!$row || (int) $row['c'] === 0) return true;
    $t = strtotime((string) $row['t']);
    return !$t || (time() - $t) > RMT_SITEMAP_TTL;
}

/** The name a child sitemap is served under. */
function rmt_sitemap_filename(string $group, int $part): string {
    return 'sitemap-' . $group . ($part > 1 ? '-' . $part : '') . '.xml';
}

/** Is this talk post worth submitting? Someone else answered it, or it is a write up by itself. */
function rmt_sitemap_talk_ok(array $p): bool {
    if ((int) ($p['other_reply_count'] ?? 0) >= 1) return true;
    return rmt_sitemap_word_count((string) ($p['body'] ?? '')) >= RMT_SITEMAP_TALK_MIN_WORDS;
}

/** Words in a body of text or HTML. */
function rmt_sitemap_word_count(string $body): int {
    return count(rmt_sitemap_words($body));
}

/** @return list<string> lowercased words, tags stripped and entities decoded */
function rmt_sitemap_words(string $body): array {
    $text = html_entity_decode(strip_tags(str_replace('<', ' <', $body)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    preg_match_all("/[\p{L}\p{N}][\p{L}\p{N}'\x{2019}-]*/u", mb_strtolower($text), $m);
    return $m[0];
}

/** Text that marks a page as unfinished. Matched on title and body. */
function rmt_sitemap_is_placeholder(string $title, string $body): bool {
    return (bool) preg_match('/\b(lorem ipsum|placeholder|coming soon|test post|please ignore)\b/i',
                             $title . ' ' . strip_tags($body));
}

/**
 * Which blog posts or guides go in their sitemap, and why the rest do not.
 *
 * In order: published (the page 404s otherwise), indexable by the page's own rule, not a premium
 * preview, not placeholder text, at least RMT_SITEMAP_ARTICLE_MIN_WORDS words, not a roundup of city
 * links, and not a duplicate (same title, or a near copy of the body) of a page already included.
 * Older pages win a duplicate: they were there first. lastmod is updated_at when set, else
 * created_at; both publishers write updated_at only when the content changes.
 *
 * @return array{include:list<array{path:string,mod:?string,slug:string}>,exclude:list<array{slug:string,reason:string}>}
 */
function rmt_sitemap_articles(string $kind): array {
    $isBlog = $kind === 'blog';
    $rows = $isBlog
        ? q_all("SELECT id, slug, title, body, status, created_at, updated_at, 0 premium FROM blog_posts
                  WHERE status='published' ORDER BY created_at, id")
        : q_all("SELECT id, slug, title, body, status, created_at, updated_at, premium FROM guides
                  WHERE status='published' ORDER BY created_at, id");
    $include = $exclude = [];
    $titles = $shingles = [];
    foreach ($rows as $r) {
        $slug = (string) $r['slug'];
        $body = (string) ($r['body'] ?? '');
        $no = static function (string $why) use (&$exclude, $slug): void { $exclude[] = ['slug' => $slug, 'reason' => $why]; };
        if (!preg_match('/^[a-z0-9\-]+$/', $slug))                   { $no('slug the route cannot serve'); continue; }
        if (!rmt_indexable($isBlog ? 'blog' : 'guide', $r)['ok'])     { $no('not indexable'); continue; }
        if (!$isBlog && rmt_merged_guide_target($slug) !== null)      { $no('merged into its city page'); continue; }
        if ((int) $r['premium'] === 1)                                { $no('premium preview'); continue; }
        if (rmt_sitemap_is_placeholder((string) $r['title'], $body))  { $no('placeholder text'); continue; }
        $words = rmt_sitemap_words($body);
        if (count($words) < RMT_SITEMAP_ARTICLE_MIN_WORDS)             { $no('thin: ' . count($words) . ' words'); continue; }
        $cities = preg_match_all('#/d/([a-z0-9\-]+)#', $body, $m) ? count(array_unique($m[1])) : 0;
        if ($cities > RMT_SITEMAP_ROUNDUP_MAX_CITIES)                  { $no('roundup: links ' . $cities . ' cities'); continue; }
        $tkey = trim((string) preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower((string) $r['title'])));
        if (isset($titles[$tkey]))                                    { $no('duplicate title of ' . $titles[$tkey]); continue; }
        $sh = [];
        for ($i = 0, $n = count($words) - 4; $i < $n; $i++) $sh[implode(' ', array_slice($words, $i, 5))] = true;
        $dupOf = null;
        foreach ($shingles as $other => $osh) {
            $inter = count(array_intersect_key($sh, $osh));
            $union = count($sh) + count($osh) - $inter;
            if ($union > 0 && $inter / $union >= RMT_SITEMAP_NEAR_DUP) { $dupOf = $other; break; }
        }
        if ($dupOf !== null)                                          { $no('near duplicate of ' . $dupOf); continue; }
        $titles[$tkey] = $slug;
        $shingles[$slug] = $sh;
        $include[] = ['path' => ($isBlog ? 'blog/' : 'g/') . $slug, 'slug' => $slug,
                      'mod' => ($r['updated_at'] ?? null) ?: ($r['created_at'] ?? null)];
    }
    return ['include' => $include, 'exclude' => $exclude];
}
