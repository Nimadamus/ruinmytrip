<?php
declare(strict_types=1);

/* ---------- helpers shared by controllers ---------- */
function dest_by_slug(string $slug): ?array { return q_one('SELECT * FROM destinations WHERE slug = ?', [$slug]); }
function dest_by_id(int $id): ?array { return q_one('SELECT * FROM destinations WHERE id = ?', [$id]); }
function all_dests(): array { return q_all('SELECT * FROM destinations ORDER BY name'); }
function author(int $uid): ?array {
    return q_one('SELECT u.id,u.username,u.role,p.display_name,p.avatar_url,p.credibility_score
                  FROM users u LEFT JOIN profiles p ON p.user_id=u.id WHERE u.id=?', [$uid]);
}
/**
 * Batch version of author(): one query for a whole list's worth of user ids instead of one
 * query per row. Used to fill in $row['author'] on a result set -- see authors_fill() below.
 * @return array<int,array> keyed by user id
 */
function authors_by_ids(array $uids): array {
    $uids = array_values(array_unique(array_filter(array_map('intval', $uids))));
    if (!$uids) return [];
    $ph = implode(',', array_fill(0, count($uids), '?'));
    $rows = q_all("SELECT u.id,u.username,u.role,p.display_name,p.avatar_url,p.credibility_score
                   FROM users u LEFT JOIN profiles p ON p.user_id=u.id WHERE u.id IN ($ph)", $uids);
    $out = [];
    foreach ($rows as $r) $out[(int)$r['id']] = $r;
    return $out;
}
/** Set $row['author'] on every row from a single batched author lookup, in place. */
function authors_fill(array &$rows, string $idField = 'user_id'): void {
    $authors = authors_by_ids(array_column($rows, $idField));
    foreach ($rows as &$row) $row['author'] = $authors[(int)$row[$idField]] ?? null;
    unset($row);
}
function stars(int $n): string { return str_repeat('★', $n) . str_repeat('☆', 5 - $n); }
/* A page that is not there has no canonical URL and does not belong in an index.
   It was emitting <link rel="canonical"> pointing at the missing address, which tells a crawler
   that the URL it just failed to find is the preferred version of itself, and og:url with it, so
   a shared dead link previewed as though it were a real page. */
function not_found(): void {
    http_response_code(404);
    view('404', [], ['title' => 'Not found | RuinMyTrip', 'canonical' => '', 'robots' => 'noindex,follow']);
    exit;
}
function forbidden(string $msg = "You don't have permission to do that."): void {
    http_response_code(403);
    view('403', compact('msg'), ['title' => 'Not available | RuinMyTrip',
                                 'canonical' => '', 'robots' => 'noindex,follow']);
    exit;
}

/* ---------- public pages ---------- */
function home(array $a): void {
    /* A signed-in member does not need the pitch. Every social product sends the person who
       already joined to the thing they joined for, and here that is the feed with its rails: what
       the people they follow are doing, who is in the same city on the same days, and the box that
       lets them answer without navigating. The marketing homepage below is for strangers, which is
       also the only audience that can see it in search. */
    if (current_user()) { feed($a); return; }

    /* The one step of the funnel with no row behind it. Counted here, once per session, so
       that "how many arrive" and "how many join" can be read off the same page instead of
       being guessed at. Nothing about who arrived is recorded, and it is deliberately on the
       signed-out branch only: a member reaching their own feed is not an arrival. */
    rmt_track_once('landing_view', ['source' => 'home', 'path' => '/']);

    $trending = q_all('SELECT d.*, (SELECT COUNT(*) FROM trips t WHERE t.destination_id=d.id) AS trips
                       FROM destinations d ORDER BY trips DESC, d.name LIMIT 6');
    /* Public trips only. The homepage is the one page where a leak reaches everybody, and this
       query read every published trip regardless of what its author chose. */
    $stories = q_all("SELECT t.*, d.name dest_name, d.slug dest_slug FROM trips t
                      LEFT JOIN destinations d ON d.id=t.destination_id
                      WHERE t.status='published' AND COALESCE(t.visibility,'public')='public'
                      ORDER BY t.created_at DESC, t.id DESC LIMIT 4");
    // Upcoming only. A homepage that leads with a meetup which already happened is telling a
    // visitor the site is abandoned, in the one section meant to prove it is not.
    $meetups = q_all("SELECT m.*, d.name dest_name, d.slug dest_slug,
                             (SELECT COUNT(*) FROM meetup_rsvps r WHERE r.meetup_id=m.id AND r.status='going') going_count
                        FROM meetups m LEFT JOIN destinations d ON d.id=m.destination_id
                       WHERE m.status='published' AND m.date_start >= ?
                       ORDER BY m.date_start ASC LIMIT 6", [date('Y-m-d H:i:s')]);
    // Traveler reviews only. A house write-up on the front door is how this site kept
    // introducing itself as a guidebook.
    $reviews = q_all("SELECT r.*, d.slug dest_slug FROM reviews r
                      JOIN users u ON u.id = r.user_id
                      LEFT JOIN destinations d ON d.id=r.destination_id
                      WHERE r.status='published' AND r.place_id IS NULL AND u.role <> ?
                      ORDER BY r.id DESC LIMIT 4", [RMT_EDITORIAL_ROLE]);
    authors_fill($stories);
    authors_fill($reviews);
    $stat_destinations = (int)(q_one('SELECT COUNT(*) c FROM destinations')['c'] ?? 0);
    $stat_community_reviews = (int)(q_one("SELECT COUNT(*) c FROM reviews r JOIN users u ON u.id=r.user_id
                                            WHERE r.status='published' AND u.role <> ?", [RMT_EDITORIAL_ROLE])['c'] ?? 0);
    $stat_editorial_reviews = (int)(q_one("SELECT COUNT(*) c FROM reviews r JOIN users u ON u.id=r.user_id
                                            WHERE r.status='published' AND u.role = ?", [RMT_EDITORIAL_ROLE])['c'] ?? 0);
    $stat_travelers = (int)(q_one("SELECT COUNT(*) c FROM users WHERE status='active' AND role <> ?", [RMT_EDITORIAL_ROLE])['c'] ?? 0);
    /* The number that is actually large and actually true. A first time visitor is being asked
       what this site has, and "1,211 places across 85 cities" answers it; three travellers does
       not, however honest it is. Nothing is invented to get there: this is a count of rows. */
    $stat_places = (int)(q_one("SELECT COUNT(*) c FROM places WHERE status = 'active'")['c'] ?? 0);
    $refUser = current_user() ? null : rmt_invite_referrer();
    // The homepage quotes travelers. The house account's lines stay on /ruined, which is
    // where that research lives, and they are not the pitch under the Join button.
    $ruinedLines = rmt_reviews_ruined(3, null, true);
    $ruinedTotal = rmt_reviews_ruined_count(null, true);
    $askDests = all_dests();
    /* Who is actually going somewhere, soonest first. This is the site's own answer to "is anybody
       here", and it belongs above the research: a visitor deciding whether to join is deciding
       whether there are people, not whether we can compile a ticket price. Public plans only. */
    $goingSoon = q_all("SELECT t.*, d.name dest_name, d.slug dest_slug, u.username, p.avatar_url
                          FROM trips t
                          JOIN destinations d ON d.id = t.destination_id
                          JOIN users u ON u.id = t.user_id AND u.status = 'active'
                     LEFT JOIN profiles p ON p.user_id = u.id
                         WHERE t.visibility = 'public' AND t.status = 'published'
                           AND t.date_from IS NOT NULL AND t.date_to >= ?
                      ORDER BY t.date_from LIMIT 8", [date('Y-m-d')]);
    /* The cities with people in them, for the row that sends a stranger to a page made of members
       rather than to another article. Ordered by activity so the first chips are never empty rooms. */
    $liveCities = q_all("SELECT d.slug, d.name,
                                (SELECT COUNT(*) FROM trips t WHERE t.destination_id=d.id
                                   AND t.visibility='public' AND t.status='published'
                                   AND t.date_from IS NOT NULL AND t.date_to >= ?) going_count,
                                (SELECT COUNT(*) FROM meetups m WHERE m.destination_id=d.id
                                   AND m.status='published' AND m.date_start >= ?) meetup_count,
                                (SELECT COUNT(*) FROM posts p2 WHERE p2.destination_id=d.id AND p2.status='published') talk_count
                           FROM destinations d
                       ORDER BY going_count DESC, meetup_count DESC, talk_count DESC, d.name
                          LIMIT 12", [date('Y-m-d'), date('Y-m-d H:i:s')]);
    // What is happening, real rows first and our own labelled content only where they are thin.
    $live = rmt_live_activity(null, 8);
    /* Destination communities to step into (Q2, 2026-10-01). A fixed set of cities people often
       travel to alone, shown with their own photographs: the front door offers places and people
       before it shows any section that is still waiting for its first member. */
    $featuredSlugs = ['tokyo-japan', 'lisbon-portugal', 'bangkok-thailand', 'chiang-mai-thailand',
                      'mexico-city-mexico', 'medellin-colombia', 'barcelona-spain', 'seminyak-bali-indonesia'];
    $featuredCities = q_all('SELECT slug, name, country, hero_url FROM destinations WHERE slug IN ('
                            . implode(',', array_fill(0, count($featuredSlugs), '?')) . ')', $featuredSlugs);
    usort($featuredCities, static fn(array $x, array $y): int =>
        array_search($x['slug'], $featuredSlugs, true) <=> array_search($y['slug'], $featuredSlugs, true));
    $v2Notes = [];
    $homeView = 'home';
    if (rmt_design_v2('home')) {
        /* The redesigned front door (app/design_v2.php): the travel map and one tap ratings of
           places search already sends people to, then cities with photographs. Every number on it
           is a count of rows. */
        $homeView = 'home_v2';
        $v2Places = rmt_home_v2_places(6);
        $v2Official = rmt_home_v2_official(array_map('intval', array_column($v2Places, 'id')), 3);
        $v2Notes = rmt_home_recent_notes(3);
        $placeCounts = [];
        foreach (q_all("SELECT destination_id, COUNT(*) n FROM places WHERE status = 'active' GROUP BY destination_id") as $pc) {
            $placeCounts[(int) $pc['destination_id']] = (int) $pc['n'];
        }
        $v2Cities = q_all('SELECT id, slug, name, country, hero_url FROM destinations WHERE slug IN ('
                          . implode(',', array_fill(0, count($featuredSlugs), '?')) . ')', $featuredSlugs);
        usort($v2Cities, static fn(array $x, array $y): int =>
            array_search($x['slug'], $featuredSlugs, true) <=> array_search($y['slug'], $featuredSlugs, true));
        foreach ($v2Cities as &$vc) $vc['places'] = $placeCounts[(int) $vc['id']] ?? 0;
        unset($vc);
        /* The photo grid leads with the cities a visitor can actually use: a city with a handful of
           places reads as empty once it is clicked. Kept in featured order among equals. */
        arsort($placeCounts);
        $fullIds = array_slice(array_keys(array_filter($placeCounts, static fn(int $n): bool => $n >= 20)), 0, 12);
        if ($fullIds) {
            $full = q_all("SELECT id, slug, name, country, hero_url FROM destinations
                            WHERE hero_url IS NOT NULL AND hero_url <> '' AND id IN ("
                          . implode(',', array_fill(0, count($fullIds), '?')) . ')', $fullIds);
            foreach ($full as &$vc) $vc['places'] = $placeCounts[(int) $vc['id']];
            unset($vc);
            usort($full, static fn(array $x, array $y): int => $y['places'] <=> $x['places']);
            if (count($full) >= 9) $v2Cities = array_slice($full, 0, 9); /* one wide and eight: every row full */
        }
        $v2CityCount = $stat_destinations;
        $v2Reviews = $reviews;
    }
    view($homeView, compact('v2Notes', 'live', 'featuredCities', 'trending','stories','reviews','meetups','stat_destinations','stat_community_reviews','stat_editorial_reviews','stat_travelers','stat_places','refUser','ruinedLines','ruinedTotal','askDests','goingSoon','liveCities') + (isset($v2Places) ? compact('v2Places','v2Cities','v2CityCount','v2Reviews','v2Official') : []), [
        'title' => 'Travel Reviews, Meetups & Local Connections | RuinMyTrip',
        'description' => 'Read travel reviews, check hidden fees and post your trip dates. Find travel buddies, meet locals or host a public meetup in the city you know.',
        'jsonld' => jsonld(['@context'=>'https://schema.org','@graph'=>[
            ['@type'=>'WebSite','@id'=>cfg('app_url').'/#website','name'=>'RuinMyTrip','url'=>cfg('app_url'),
             'publisher'=>['@id'=>cfg('app_url').'/#organization'],
             'potentialAction'=>['@type'=>'SearchAction','target'=>url('search?q={q}'),'query-input'=>'required name=q']],
            /* Organization: who runs the site, so a brand search can resolve to it. sameAs lists only
               the profile the footer already links as ours with rel="me"; add others only when they exist. */
            ['@type'=>'Organization','@id'=>cfg('app_url').'/#organization','name'=>'RuinMyTrip','url'=>cfg('app_url'),
             'logo'=>url('assets/img/icon-512.png'),'sameAs'=>['https://www.instagram.com/ruinmytripcom/'],
             'contactPoint'=>['@type'=>'ContactPoint','contactType'=>'customer support','url'=>url('contact')]],
        ]]),
    ]);
}

/**
 * GET /events - the windows this site is set up for, and nothing else.
 *
 * One page built from the campaign list, so a date lives in exactly one place. Deliberately not a
 * page per event: seven verified windows is a useful list and seventy invented ones is a directory
 * nobody asked for.
 */
/**
 * POST /answer - one answer to one question we asked.
 *
 * Signed in only, one answer per person per question, and both the question and the answer must be
 * ours. The note is the person's own words and goes to its own table; the event stream records only
 * that an answer happened.
 */
function visitor_answer_submit(array $a): void {
    require_login(); csrf_check();
    $me = current_user();
    $ok = rmt_vq_record((int) $me['id'], (string) input('question'), (string) input('answer'),
                        (string) input('note'));
    if ($ok) flash('Thank you. That genuinely helps.');
    /* Back to the page that asked, and nowhere else. The general return helper falls back to
       /feed, which is the wrong place to drop somebody who just answered a question on their
       matches page, and a redirect target taken from a form is worth keeping narrow anyway. */
    $back = trim((string) input('return'));
    redirect(rmt_return_path_ok($back) ? $back : '/matches');
}

function events_index(array $a): void {
    $events = function_exists('rmt_acq_upcoming_events') ? rmt_acq_upcoming_events() : [];
    view('events', ['events' => $events, 'me' => current_user()], [
        'title'       => 'Upcoming travel events, and who else is going | RuinMyTrip',
        'description' => 'Festivals and conferences where a lot of travelers are in one city at the '
                       . 'same time. Post your dates and see whose overlap.',
    ]);
}

function explore(array $a): void {
    $qs = trim((string)($_GET['q'] ?? '')); $cat = trim((string)($_GET['category'] ?? ''));
    $sortIn = (string) ($_GET['sort'] ?? '');
    $sort = in_array($sortIn, ['popular','rating'], true) ? $sortIn : 'name';
    // "reviews" on a destination card means TRAVELER reviews. Counting our own editorial review
    // here would put "1 review" on every card while the community section is empty, which is
    // exactly the impression this site exists not to give. avg_rating uses the same
    // role-exclusion as rmt_community_avg() so "highest rated" never reflects our own opinion.
    $sql = "SELECT d.*,
              (SELECT COUNT(*) FROM reviews r JOIN users u ON u.id=r.user_id
                WHERE r.destination_id=d.id AND r.status='published' AND u.role <> ?) reviews,
              (SELECT COUNT(*) FROM reviews r JOIN users u ON u.id=r.user_id
                WHERE r.destination_id=d.id AND r.status='published' AND u.role  = ?) editorial,
              (SELECT COUNT(*) FROM trips t WHERE t.destination_id=d.id AND t.status='published') trips,
              (SELECT COUNT(*) FROM saves s WHERE s.target_type='destination' AND s.target_id=d.id) wants,
              (SELECT AVG(r.rating) FROM reviews r JOIN users u ON u.id=r.user_id
                WHERE r.destination_id=d.id AND r.status='published' AND u.role <> ?) avg_rating
            FROM destinations d WHERE 1=1";
    $args = [RMT_EDITORIAL_ROLE, RMT_EDITORIAL_ROLE, RMT_EDITORIAL_ROLE];
    // LOWER() on both sides, not bare LIKE: LIKE is case-insensitive on SQLite (local dev) but
    // case-SENSITIVE on Postgres (production), so this silently returned zero results in
    // production for any search that didn't match the stored capitalization exactly.
    if ($qs !== '') {
        $sql .= ' AND (LOWER(d.name) LIKE ? OR LOWER(d.country) LIKE ? OR LOWER(d.summary) LIKE ?)';
        $needle = '%'.mb_strtolower($qs).'%';
        $args[]=$needle;$args[]=$needle;$args[]=$needle;
    }
    if ($cat !== '') { $sql .= ' AND d.category = ?'; $args[] = $cat; }
    // Postgres resolves a non-trivial ORDER BY expression (anything beyond a bare column/alias)
    // against the FROM-clause tables, not the SELECT list -- so `ORDER BY avg_rating IS NULL`
    // fails with "column avg_rating does not exist" even though `avg_rating` is a real output
    // column, because that expression isn't a bare reference. SQLite has no such restriction,
    // which is exactly why this passed local testing and then 500'd in production. Wrapping the
    // whole query as a derived table makes every output column, including subquery aliases like
    // avg_rating, a real column of `x` that any ORDER BY expression can reference safely.
    $sql = "SELECT * FROM ($sql) x";
    $sql .= match ($sort) {
        'popular' => ' ORDER BY wants DESC, name',
        // A single five-star review should not be able to outrank a destination with fifty
        // honest ones -- `reviews < 2` pushes anything below that sample size out of the ranked
        // tier (still sorted among itself by whatever rating it has, just never above real
        // consensus). `IS NULL`/`< 2` both evaluate to 0/1 in both drivers, valid ORDER BY keys.
        'rating'  => ' ORDER BY (avg_rating IS NULL OR reviews < 2), avg_rating DESC, name',
        default   => ' ORDER BY name',
    };
    $dests = q_all($sql, $args);
    /* A seeded city below the content threshold is not listed (app/hubs.php). It is still there to
       be picked when posting a trip or checking in, which is how it earns its place. */
    if (function_exists('rmt_hub_seeded_ids') && rmt_hub_seeded_ids()) {
        $hubHidden = rmt_hub_hidden_ids();
        $dests = array_values(array_filter($dests, static fn(array $x): bool => !isset($hubHidden[(int) $x['id']])));
    }
    $cats = q_all('SELECT DISTINCT category FROM destinations WHERE category IS NOT NULL ORDER BY category');
    $countries = q_all('SELECT country, COUNT(*) n FROM destinations WHERE country IS NOT NULL AND country <> \'\' GROUP BY country ORDER BY country');
    if (!empty($hubHidden)) {
        $listedBy = [];
        foreach (q_all('SELECT id, country FROM destinations') as $x) if (!isset($hubHidden[(int) $x['id']])) $listedBy[(string) $x['country']] = ($listedBy[(string) $x['country']] ?? 0) + 1;
        $countries = array_values(array_filter(array_map(static fn(array $c): array => ['country' => $c['country'], 'n' => $listedBy[(string) $c['country']] ?? 0], $countries),
                                               static fn(array $c): bool => $c['n'] > 0));
    }
    $topTags = rmt_top_tags(14);
    $exploreView = 'explore';
    if (rmt_design_v2('explore')) {
        // The redesigned list shows each city's real place count (app/design_v2.php).
        $exploreView = 'explore_v2';
        $pcs = [];
        foreach (q_all("SELECT destination_id, COUNT(*) n FROM places WHERE status = 'active' GROUP BY destination_id") as $pc) {
            $pcs[(int) $pc['destination_id']] = (int) $pc['n'];
        }
        foreach ($dests as &$dx) $dx['places'] = $pcs[(int) $dx['id']] ?? 0;
        unset($dx);
    }
    view($exploreView, compact('dests','cats','qs','cat','sort','topTags','countries'), [
        'title' => 'Explore destinations and the travelers going there | RuinMyTrip',
        'description' => 'Browse cities on RuinMyTrip and find the travelers heading there. Post your dates and see who is going when you are.',
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Explore','url'=>url('explore')]],
    ]);
}

function country_show(array $a): void {
    $moved = (string) ($a['slug'] ?? '');
    if (in_array($moved, RMT_COUNTRY_MOVED, true)) redirect_permanent(url('travel-buddies/' . $moved));
    $country = rmt_country_from_slug((string) ($a['slug'] ?? ''));
    if (!$country) not_found();
    $slug = rmt_country_slug($country);
    $dests = q_all('SELECT * FROM destinations WHERE country = ? ORDER BY name', [$country]);
    if (!$dests) not_found();
    /* Seeded cities below the content threshold are not listed (app/hubs.php). A country that has
       nothing else yet still opens, so the link from one of its city pages works, but it lists
       those cities under a noindex tag: a page of empty cities is not a search result. */
    $countryRobots = null;
    if (function_exists('rmt_hub_seeded_ids') && rmt_hub_seeded_ids()) {
        $hubHidden = rmt_hub_hidden_ids();
        $listed = array_values(array_filter($dests, static fn(array $x): bool => !isset($hubHidden[(int) $x['id']])));
        if ($listed) $dests = $listed; else $countryRobots = 'noindex,follow';
    }
    $n = count($dests);
    view('country_show', compact('country','slug','dests'), ($countryRobots ? ['robots' => $countryRobots] : []) + [
        'title' => $country.' cities and the travelers going there | RuinMyTrip',
        'description' => $n.' destination'.($n===1?'':'s').' in '.$country.' on RuinMyTrip. See who is going, and find travel buddies on your dates.',
        'og_image' => abs_url($dests[0]['hero_url'] ?? ''),
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Explore','url'=>url('explore')],
                          ['name'=>$country,'url'=>url('in/'.$slug)]],
    ]);
}

function destination(array $a): void {
    $d = dest_by_slug($a['slug']); if (!$d) not_found();
    $id = (int)$d['id'];
    /* Once per city per session, not once per request: a reader who opens the page, follows a
       link and comes back has arrived once. The return visit is a separate event and asks a
       different question, which is whether the browser had been here before this session at all. */
    rmt_track_once_for('destination_page_view', (string) $id, ['source' => 'destination', 'destination_id' => $id]);
    if (rmt_visitor_is_returning()) {
        rmt_track_once_for('destination_return_visit', (string) $id, ['source' => 'destination', 'destination_id' => $id]);
    }
    // Signed out and unfiltered: the same page for everybody for a minute (app/page_cache.php).
    $pcKey = rmt_page_cache_key('destination');
    if (rmt_page_cache_serve($pcKey)) return;
    /* The city's trip stories, through the visibility clause like everything else that reads a
       trip. Without it a private trip's title, body and cover were on the city page. */
    [$dTripVis, $dTripVisArgs] = rmt_plan_visibility_sql('t', current_user());
    $trips = q_all("SELECT t.* FROM trips t
                     WHERE t.destination_id=? AND t.status='published' AND $dTripVis
                     ORDER BY t.id DESC LIMIT 8", array_merge([$id], $dTripVisArgs));
    authors_fill($trips);
    // $trips is capped at 8 for the page grid -- the badge next to "Trip stories" must show the
    // true total, not silently cap at 8 the way the reviews count did before rmt_community_avg().
    $tripCount = (int) q_one("SELECT COUNT(*) c FROM trips t
                               WHERE t.destination_id=? AND t.status='published' AND $dTripVis",
                             array_merge([$id], $dTripVisArgs))['c'];
    // Editorial always sorts first regardless of id, so it can never be pushed out by LIMIT once
    // a destination has 30+ community reviews -- there is exactly one editorial review per
    // destination, so this never crowds out real ones. Within the rest, verified still wins the
    // tie it always has, but the next tiebreaker is now how many travelers actually found the
    // review useful, not just recency -- a well-vetted review from last year should not get
    // buried under a same-day one-liner.
    // Editorial reviews OF PLACES are excluded here. Community reviews of places are not: a
    // traveler's review of a hotel in this city belongs on the city's page. But there is now more
    // than one editorial review touching a destination, and letting them all through would turn the
    // page into a wall of our own writing and break the "exactly one Official Review" lead the
    // section is built around. The place ones are read on their own /p/ pages.
    $reviews = q_all("SELECT r.*,
                        (SELECT COUNT(*) FROM review_votes rv WHERE rv.review_id=r.id AND rv.vote_type='useful') useful_count
                      FROM reviews r JOIN users u ON u.id=r.user_id
                      WHERE r.destination_id=? AND r.status='published'
                        AND NOT (u.role=? AND r.place_id IS NOT NULL)
                      ORDER BY (u.role=?) DESC, r.verified DESC, useful_count DESC, r.id DESC LIMIT 30",
                     [$id, RMT_EDITORIAL_ROLE, RMT_EDITORIAL_ROLE]);
    authors_fill($reviews);
    // Editorial and community reviews are rendered in separate, separately labelled sections.
    [$editorial, $reviews] = rmt_split_editorial($reviews);
    $tips = rmt_destination_tips($id);
    $meetups = q_all("SELECT m.* FROM meetups m WHERE m.destination_id=? AND m.status='published' ORDER BY m.date_start", [$id]);
    // Community score only. An editorial rating is the site's own opinion and must never be
    // presented, or marked up for search engines, as traveler consensus.
    $avg = rmt_community_avg($id);
    $avgByCategory = rmt_community_avg_by_category($id);
    $me = current_user();
    $going = rmt_going_list_for_destination($id, $me);
    /* Who is in the city today. The strongest line a city page can carry, and the one that is true
       only for a few hours: somebody there now is somebody you could meet this afternoon. */
    $hereNow = rmt_discover_here_now($id, $me, 6);
    $myGoing = $me ? rmt_going_for_user_dest((int)$me['id'], $id) : null;
    $saved = $me ? (bool) q_one("SELECT 1 FROM saves WHERE user_id=? AND target_type='destination' AND target_id=?", [(int)$me['id'], $id]) : false;
    $wantCount = (int) (q_one("SELECT COUNT(*) c FROM saves WHERE target_type='destination' AND target_id=?", [$id])['c'] ?? 0);
    // Top places teaser: the destination page shows the best-rated few, /d/{slug}/places has them all.
    $topPlaces = rmt_places_for_destination($id, '', 6);
    $placeCount = array_sum(rmt_place_type_counts($id));
    // The category landing pages this city actually qualifies for. A destination is where a
    // reader looking for "hotels in Paris" starts, and until now those pages were reachable
    // only from the sitemap and from each other -- present in the index we submit, and
    // unreachable by following links from the city they are about.
    $categoryPages = [];
    foreach (rmt_indexable_type_counts($id) as $t => $n) {
        if (!rmt_indexable('category', ['place_count' => $n])['ok']) continue;
        if (($slug = rmt_category_slug((string) $t)) === null) continue;
        $categoryPages[] = ['slug' => $slug, 'label' => rmt_category_heading((string) $t, (string) $d['name']), 'n' => $n];
    }
    /* The same visibility-aware source the photo wall uses. The city page was still calling the
       old query, so the leak that was fixed on /d/{slug}/photos was still open on /d/{slug}: a
       trip marked "only you" had its photographs on the city's front page. One source now, and
       the count is counted from what the viewer can actually see rather than from everything. */
    $photos = rmt_city_photos($id, current_user(), 12);
    $photoCount = count(rmt_city_photos($id, current_user(), 400));
    $relatedPosts = rmt_blog_posts_for_destination((string) $d['slug']);
    /* The city's published guide. Linked from nowhere else on the site since 2026-09-21, so the 80
       editorial guides were reachable only through /guides, which nothing links to either. */
    $cityGuide = q_one("SELECT g.slug, g.title, g.summary, g.body FROM guides g JOIN users u ON u.id = g.user_id
                         WHERE g.destination_id = ? AND g.status = 'published' AND g.premium = 0 AND u.role = ?
                         ORDER BY g.id LIMIT 1", [$id, RMT_EDITORIAL_ROLE]);
    $been = $me ? (bool) rmt_visit_get((int)$me['id'], $id) : false;
    $beenCount = rmt_visit_count($id);
    $beenPeople = rmt_visits_for_destination($id, 8);
    $wantPeople = rmt_wanters_for_destination($id, 8);
    $comments = q_all("SELECT c.*, u.username, p.avatar_url FROM comments c JOIN users u ON u.id=c.user_id
                       LEFT JOIN profiles p ON p.user_id=u.id
                       WHERE c.target_type='destination' AND c.target_id=? AND c.status='published' ORDER BY c.id", [$id]);

    // Discovery: top by kind, highest rated, most reviewed, what is being reviewed now, and which
    // neighborhoods have more than one place in them. Assembled in one call because the modules
    // share a stats query, a cover lookup and a category lookup -- building them separately would
    // run each of those several times over for one page.
    $discovery = rmt_destination_discovery($id);
    /* What travelers are saying about the city right now. This is the community, so it is read
       six at a time rather than three and it carries its true total: the section sits directly
       under the hero now, where somebody arriving from a search sees people before they see
       anything this site wrote. */
    $talk = rmt_posts_for_destination($id, 6);
    $talkCount = rmt_posts_count_for_destination($id);
    /* Where the people who come here also go. A real query over real trips, counted in travelers,
       which turns every city page from a leaf into a doorway. */
    $related = rmt_related_destinations($id, 6);
    /* Cities near this one on the map, so every city links onward even before travelers have
       posted dates for two cities (app/discovery.php). */
    $nearby = rmt_nearby_destinations($d, 6, array_map('intval', array_column($related, 'id')));
    /* The city on a map: places this site holds, and plans the viewer is allowed to see, from the
       same visibility-filtered list the page already built. Nothing on it is a person's position. */
    $cityMap = [];
    /* The category rides along so the map can be filtered by it: on a city with a hundred pins the
       useful question is "where are the museums", not "where is everything". */
    /* The cap is above the largest city this site holds, on purpose: a map headed "120 places" on
       a city that has 128 of them is a quiet lie about the coverage, and eighty more pins is
       about eight kilobytes. It is still a cap, because an unbounded one is a page that gets
       slower as the database grows. */
    foreach (rmt_place_map_points($id, 200) as $pl) {
        $catName = $pl['category'] !== null ? (string) $pl['category'] : null;
        $cityMap[] = ['lat' => (float) $pl['lat'], 'lng' => (float) $pl['lng'],
                      'label' => (string) $pl['name'], 'href' => url('p/' . $pl['slug']),
                      'meta' => $catName ?: rmt_place_type_label((string) $pl['type']),
                      'cat' => $catName, 'group' => 'place'];
    }
    /* What people are doing here, on the city page a stranger actually lands on from a search.
       Upcoming only and no date window: somebody arriving from Google has not told us when they
       are going. It is a teaser for the real list, which lives on the travelers page and can be
       narrowed to their own dates the moment they have posted any. */
    $cityPlans = function_exists('rmt_activities_in_city')
        ? array_slice(array_values(array_filter(
            rmt_activities_in_city($id, $me, date('Y-m-d'), date('Y-m-d', strtotime('+120 days')), 40),
            static fn(array $r) => empty($r['cancelled_at']))), 0, 5)
        : [];
    $pcRobots = rmt_robots_for(rmt_indexable('destination', $d + ['place_count' => (int) $placeCount]));
    rmt_page_cache_begin($pcKey);
    /* The strongest indexable places, linked straight from the city (app/design_v2.php). Off unless
       RMT_CITY_TOP_PLACES=1 or the city redesign is on: it changes internal linking on 85 pages. */
    $cityTop = rmt_city_top_places_enabled() ? rmt_city_top_places($id, 12) : [];
    $planningNote = rmt_city_planning_note((string) $d['slug']);
    // Keep dated prices out of the undated hero. The dated note below links to the authority.
    $tripIntros = [
        'amsterdam-netherlands' => 'Compare hotel taxes for your travel dates, check museum entry rules and plan how to get into town from Schiphol.',
        'barcelona-spain' => 'Check the accommodation category on your booking. The city surcharge and regional tax are separate parts of the nightly bill.',
        'vienna-austria' => 'Check the date of each night on your hotel bill. A summer rate change can split a single booking across two tax rates.',
        'san-francisco-usa' => 'Compare single cable car rides with a pass and check Alcatraz availability before setting your route.',
        'tokyo-japan' => 'Compare the nightly hotel price per guest and check which rail operators your subway pass covers.',
        'edinburgh-scotland' => 'When comparing accommodation, check the levy against the dates you booked, paid and stayed.',
        'venice-italy' => 'Visiting for the day or staying overnight? Check which access rules apply before you book your train.',
        'miami-usa' => 'Price the trip from the airport to your hotel, then check resort fees and the cost of daily transit.',
        'milan-italy' => 'Check ticket zones before combining the city centre, the Duomo and a trip beyond Milan on the same day.',
        'new-york-city-usa' => 'Compare airport transfers using the total after tolls and surcharges. Check timed tickets before planning a day of sightseeing.',
    ];
    if (isset($tripIntros[$d['slug']])) $d['summary'] = $tripIntros[$d['slug']];
    $pageDesc = rmt_destination_page_description($d);
    view(rmt_design_v2('city') ? 'destination_v2' : 'destination', compact('planningNote','cityTop','cityMap','related','nearby','cityPlans','d','trips','tripCount','reviews','editorial','tips','meetups','going','hereNow','myGoing','avg','avgByCategory','me','saved','wantCount','photos','photoCount','topPlaces','placeCount','categoryPages','relatedPosts','cityGuide','been','beenCount','beenPeople','wantPeople','comments','discovery','talk','talkCount'), [
        'title' => rmt_destination_page_title($d),
        'description' => rmt_destination_page_description($d),
        /* The shared card leads with the people, whatever the title says. Same URL, same canonical,
           same robots rule: only the words on the card change. */
        'og_title' => rmt_destination_og_title($d),
        'og_description' => rmt_destination_og_description($d),
        'robots' => $pcRobots,
        /* The purpose built card rather than the hero photograph. The card names the city and says
           what the page is for; the photograph is a nice picture of somewhere, which is what every
           other travel link on the page already looks like. */
        'og_image' => abs_url('/card/city/' . $d['slug'] . '.png'),
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Explore','url'=>url('explore')],
                          ['name'=>$d['country'],'url'=>url(rmt_country_path((string)$d['country']))],
                          ['name'=>$d['name'],'url'=>url('d/'.$d['slug'])]],
        'jsonld' => jsonld(['@context'=>'https://schema.org','@type'=>'TouristDestination','name'=>$d['name'],
            'description'=>trim((string) ($d['summary'] ?? '')) !== '' ? $d['summary'] : $pageDesc,'url'=>url('d/'.$d['slug']),
            // No aggregateRating: TouristDestination is not one of the types Google accepts for a
            // review rich result, so a rating here is reported as an invalid reviewed-item type.
            // The visible community score on the page is unaffected.
            'geo'=>['@type'=>'GeoCoordinates','latitude'=>$d['lat'],'longitude'=>$d['lng']]]),
    ]);
    rmt_page_cache_end($pcKey, $pcRobots);
}

/** GET /d/{slug}/photos — the full gallery; the destination page itself only teases 12. */
function destination_photos(array $a): void {
    $d = dest_by_slug($a['slug']); if (!$d) not_found();
    /* rmt_city_photos applies the trip visibility clause. The previous source did not, so a trip
       somebody had marked "only you" had its photographs on the city's public photo wall. */
    $photos = rmt_city_photos((int) $d['id'], current_user(), 300);
    view('destination_photos', compact('d','photos'), [
        'title' => 'Photos of '.$d['name'].', '.$d['country'].' | RuinMyTrip',
        'description' => 'Real traveler photos from trips and reviews in '.$d['name'].'.',
        'og_image' => $photos ? abs_url($photos[0]['url']) : abs_url($d['hero_url']),
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Explore','url'=>url('explore')],
                           ['name'=>$d['name'],'url'=>url('d/'.$d['slug'])],['name'=>'Photos','url'=>url('d/'.$d['slug'].'/photos')]],
    ]);
}

/**
 * GET /d/{slug}/places — everything reviewable in one destination, best-rated first.
 *
 * An unknown ?type is treated as "all" rather than 404ing: the filter is a view preference, and a
 * stale bookmark should show the page, not an error.
 */
/**
 * GET /d/<city>/n/<area> - one neighborhood.
 *
 * NOINDEX for now, deliberately. The page is real and useful and every link on it is crawlable,
 * but whether an area has enough behind it to deserve a place in the index is a question with an
 * answer -- density, uniqueness, real inventory -- and that answer belongs in one central rule
 * rather than in this function. Until that rule exists, the honest default for a new page type is
 * to be discoverable by people and invisible to the index.
 */
function neighborhood_show(array $a): void {
    $d = q_one("SELECT * FROM destinations WHERE slug = ?", [(string) $a['slug']]);
    if (!$d) { not_found(); return; }
    $nb = rmt_nb_find((int) $d['id'], (string) $a['nb']);
    if (!$nb) { not_found(); return; }

    $byType = rmt_nb_type_counts((int) $nb['id']);
    $total  = array_sum($byType);
    // The page is always real and always crawlable; whether it belongs in the index is decided in
    // one place, against the density it actually has, and not by a constant written here.
    $nbVerdict = rmt_indexable('neighborhood',
        ['kind' => (string) $nb['kind'], 'place_count' => $total, 'type_count' => count($byType)]);
    $type   = (string) input('type');
    if ($type !== '' && !isset($byType[$type])) $type = '';      // a filter that returns nothing is not offered
    $places = rmt_nb_places((int) $nb['id'], $type ?: null);
    // Two batched lookups for the whole page, never one per card -- the same shape the browse page
    // uses, so the cards here cannot drift from the cards there.
    $me = current_user();
    $ids = array_map(static fn(array $p) => (int) $p['id'], $places);
    $savedMap = rmt_saved_place_map($me ? (int) $me['id'] : null, $ids);
    $saveCounts = rmt_place_save_counts($ids);

    view('neighborhood', [
        'd' => $d, 'nb' => $nb, 'byType' => $byType, 'total' => $total,
        'type' => $type === '' ? null : $type, 'places' => $places,
        'me' => $me, 'savedMap' => $savedMap, 'saveCounts' => $saveCounts,
    ], [
        'title' => $nb['canonical_name'] . ' in ' . $d['name'] . ' | RuinMyTrip',
        'description' => 'Places in ' . $nb['canonical_name'] . ', ' . $d['name'] . ': hotels, restaurants and things to do, with what we actually know about each.',
        'robots' => rmt_robots_for($nbVerdict),
        'canonical' => url('d/' . $d['slug'] . '/n/' . $nb['slug']),
    ]);
}

/**
 * GET /d/{slug}/travelers -- the people going to a city, rather than the things in it.
 *
 * This is the page the site is for. Somebody searching "travel buddy in Lisbon" or "who is going
 * to Lisbon in March" is looking for members, and every other page we publish answers a question
 * about a building. It is also the only landing page where the thing a stranger is asked to do
 * (post your dates, host a meetup, ask the group) IS the product rather than a newsletter box.
 */
function destination_travelers(array $a): void {
    $d = dest_by_slug($a['slug']); if (!$d) not_found();
    $me = current_user();
    /* This page is on the campaign path: the city block links to it as "Everyone in {city}", so it
       is the second page a lot of arrivals read. It was recording nothing, and a session whose only
       later pages record nothing can never present our cookie back to us, which is the signal that
       tells a person from a fetcher. So it counts, as the same event under its own source, keyed
       separately from the city page so one does not swallow the other. */
    rmt_track_once_for('destination_page_view', 'travelers:' . (int) $d['id'],
                       ['source' => 'travelers', 'destination_id' => (int) $d['id']]);
    $pcKey = rmt_page_cache_key('travelers');
    if (rmt_page_cache_serve($pcKey)) return;
    $hub = rmt_city_traveler_hub((int) $d['id'], $me);
    $myGoing = $me ? rmt_going_for_user_dest((int) $me['id'], (int) $d['id']) : null;
    /* The three things that turn a city page into a room: who is here today, what it looks like,
       and which locals said they are happy to be found. All three are drawn only when they are
       real, and all three read through the same visibility and opt-in rules as everywhere else. */
    $hereNow = rmt_discover_here_now((int) $d['id'], $me, 8);
    $cityPhotos = rmt_city_photos((int) $d['id'], $me, 8);
    $locals = rmt_discover_locals((int) $d['id'], $me, 6);

    /* What people are doing here, and when.

       The window comes from the reader's own trip when they have one, because "what is happening
       in Lisbon" and "what is happening in Lisbon while I am there" are different questions and
       only the second one is useful. It can also be typed into the URL, so a filtered view is a
       link somebody can send. With no window at all this is simply everything upcoming. */
    $winFrom = (string) ($_GET['from'] ?? '');
    $winTo   = (string) ($_GET['to'] ?? '');
    $winSource = 'all';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $winFrom) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $winTo)) {
        $winFrom = $winTo = '';
    } else {
        $winSource = 'url';
    }
    if ($winFrom === '' && $myGoing && !empty($myGoing['date_from']) && !empty($myGoing['date_to'])) {
        $winFrom = (string) $myGoing['date_from'];
        $winTo   = (string) $myGoing['date_to'];
        $winSource = 'mine';
    }
    /* The filters are in the URL so a filtered view is a link somebody can send: "drinks in
       Lisbon on my dates" is a message, not a screenshot. The chip row itself is built from the
       unfiltered result, so a category only appears when somebody actually planned something in
       it. Offering "Museums" over an empty list is a small lie about how busy the city is. */
    $planCat  = (string) ($_GET['cat'] ?? '');
    if (!isset(RMT_ACTIVITY_CATEGORIES[$planCat])) $planCat = '';
    $planOpen = ($_GET['open'] ?? '') === '1';

    $cityPlansAll = rmt_activities_in_city((int) $d['id'], $me,
                                        $winFrom !== '' ? $winFrom : null,
                                        $winTo !== '' ? $winTo : null, 120);
    $planCats = [];
    foreach ($cityPlansAll as $cp) {
        $k = (string) $cp['category'];
        if (isset(RMT_ACTIVITY_CATEGORIES[$k])) $planCats[$k] = ($planCats[$k] ?? 0) + 1;
    }
    arsort($planCats);
    $planOpenCount = 0;
    foreach ($cityPlansAll as $cp) {
        if (in_array((string) $cp['join_mode'], ['ask','open'], true) && empty($cp['cancelled_at'])) $planOpenCount++;
    }
    $cityPlans = ($planCat === '' && !$planOpen)
        ? array_slice($cityPlansAll, 0, 24)
        : rmt_activities_in_city((int) $d['id'], $me,
                                 $winFrom !== '' ? $winFrom : null,
                                 $winTo !== '' ? $winTo : null, 24,
                                 ['category' => $planCat, 'joinable' => $planOpen]);
    /* Deliberately not windowed. "Worth it" does not expire on the day somebody leaves, and
       narrowing it to a date range would throw away every answer this city has. */
    $cityRecs = rmt_activity_recommended_in_city((int) $d['id'], $me, 8);
    $cityPopular = rmt_activity_popular_in_city((int) $d['id'], $me,
                                                $winFrom !== '' ? $winFrom : null,
                                                $winTo !== '' ? $winTo : null, 8);
    $pcRobots = rmt_city_member_signal((int) $d['id']) > 0 ? 'index, follow' : 'noindex,follow';
    rmt_page_cache_begin($pcKey);
    $planningPlaces = !$cityRecs && !$cityPlans && rmt_city_top_places_enabled()
        ? rmt_city_reading_list((int) $d['id']) : [];
    view('destination_travelers', ['planningPlaces' => $planningPlaces, 'd' => $d, 'me' => $me, 'hub' => $hub, 'myGoing' => $myGoing,
                                   'hereNow' => $hereNow, 'cityPhotos' => $cityPhotos,
                                   'openLocals' => $locals, 'cityPlans' => $cityPlans,
                                   'cityPopular' => $cityPopular, 'winFrom' => $winFrom,
                                   'winTo' => $winTo, 'winSource' => $winSource,
                                   'planCats' => $planCats, 'planCat' => $planCat,
                                   'planOpen' => $planOpen, 'planOpenCount' => $planOpenCount,
                                   'cityRecs' => $cityRecs], [
        // Written for the search it answers, and it is a search about people. 60-char budget on the
        // first clause so the city survives the truncation.
        'title' => 'Travelers in ' . $d['name'] . ': who is going, meetups and travel buddies',
        // An empty people page is a template, not a result. Kept live and linked, but out of the
        // index until a real member is on it (Q1, 2026-10-01). The city hub /d/{slug} stays indexed.
        'robots' => $pcRobots,
        'description' => 'Meet travelers going to ' . $d['name'] . ', ' . $d['country']
            . '. See who is there and when, join a meetup, ask the people who have been, and post your own dates.',
        // Every link posted anywhere points here, so the picture that comes with it names the city
        // and says how many people are actually going.
        'og_image' => rmt_card_url('city', (string) $d['slug']),
        'breadcrumbs' => [['name'=>'Home','url'=>url()],
                          ['name'=>$d['name'],'url'=>url('d/'.$d['slug'])],
                          ['name'=>'Travelers','url'=>url('d/'.$d['slug'].'/travelers')]],
    ]);
    rmt_page_cache_end($pcKey, $pcRobots);
}

function destination_places(array $a): void {
    $d = dest_by_slug($a['slug']); if (!$d) not_found();
    $id = (int) $d['id'];
    $type = (string) ($_GET['type'] ?? '');
    if (!in_array($type, RMT_PLACE_TYPES, true)) $type = '';
    $sort = (string) ($_GET['sort'] ?? 'best');
    if (!isset(RMT_BROWSE_SORTS[$sort])) $sort = 'best';
    /* The finer category, which is how somebody browsing actually thinks: museums, parks, bars.
       It narrows what the type filter already chose and never widens it. */
    $cat = (string) ($_GET['cat'] ?? '');
    $catCounts = rmt_place_category_counts($id);
    $catKnown = [];
    foreach ($catCounts as $c) $catKnown[(string) $c['slug']] = $c;
    if (!isset($catKnown[$cat])) $cat = '';

    $places = rmt_destination_browse($id, $type, $sort, $cat);
    /* A city with a hundred and fifty places is twenty two phone screens of scrolling, and
       nobody reaches the bottom of it. The first two dozen are shown and the rest are one tap
       away, as a plain link rather than as an endless scroll: it works without JavaScript, a
       crawler can follow it, and nothing is hidden from anybody who wants the whole list. */
    $placesTotal = count($places);
    $showAll = (string) input('all') === '1';
    if (!$showAll && $placesTotal > RMT_PLACES_PER_PAGE) {
        $places = array_slice($places, 0, RMT_PLACES_PER_PAGE);
    }
    $counts = rmt_place_type_counts($id);
    $total = array_sum($counts);
    $label = $cat !== '' ? (string) ($catKnown[$cat]['plural'] ?: $catKnown[$cat]['name'])
                         : ($type === '' ? 'Places' : rmt_place_type_label($type, true));
    // Two batched lookups for the whole page, never one per card.
    $me = current_user();
    $ids = array_map(static fn(array $p) => (int) $p['id'], $places);
    $savedMap = rmt_saved_place_map($me ? (int) $me['id'] : null, $ids);
    $saveCounts = rmt_place_save_counts($ids);
    // The sort is a way to read the same list, not a different page. Every ordering canonicalises
    // to the unsorted URL so the four of them cannot compete with each other in an index.
    // Where this view's authority belongs. A type filter that has its own landing page points at
    // it -- two URLs listing the same hotels in the same city is one page and one duplicate, and
    // the landing page is the one written for the query. Filters without a landing page (below the
    // threshold, or a sort) canonicalise to the unfiltered browse page.
    /* A fine category has no landing page of its own, so a filtered view points back at the page
       that does. One set of museums under two URLs is one page and one duplicate. */
    $catSlug = ($cat === '' && $type !== '') ? rmt_category_slug($type) : null;
    $hasLanding = $catSlug !== null
        && rmt_indexable('category', ['place_count' => (int) ($counts[$type] ?? 0)])['ok'];
    if ($hasLanding) {
        $canonical = url(ltrim('/d/'.$d['slug'].'/'.$catSlug, '/'));
        $robots = 'noindex,follow';
    } else {
        $canonical = url(ltrim('/d/'.$d['slug'].'/places', '/'));
        // A sorted or filtered view of a page is not a second page. The unfiltered browse page
        // itself stays indexable; every permutation of it does not.
        $robots = ($type === '' && $sort === 'best') ? 'index, follow' : 'noindex,follow';
    }
    view('destination_places', compact('d','places','counts','total','type','label','me','savedMap','saveCounts','sort','placesTotal','showAll','cat','catCounts'), [
        'canonical' => $canonical,
        'robots' => $robots,
        'title' => $label.' in '.$d['name'].' 2026: tickets, prices and reviews | RuinMyTrip',
        'description' => 'Hotels, restaurants, attractions and experiences in '.$d['name'].', '.$d['country'].', with current 2026 prices and official reviews.',
        'og_image' => abs_url($d['hero_url']),
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Explore','url'=>url('explore')],
                          ['name'=>$d['name'],'url'=>url('d/'.$d['slug'])],['name'=>'Places','url'=>url('d/'.$d['slug'].'/places')]],
    ]);
}

/**
 * GET /p/{slug} — one hotel/restaurant/attraction/experience, every review of it, one average.
 *
 * The aggregateRating in the markup is the community number and excludes editorial by role (see
 * rmt_place_stats), so the rating Google shows is the same one a reader sees and neither includes
 * the site's own opinion. When nobody has published a review yet there is no rating property at
 * all — an empty aggregate would be a rating claim with nothing behind it.
 */
function place_show(array $a): void {
    $p = rmt_place_by_slug($a['slug']);
    if (!$p) {
        // The slug may be one this place used to have. Identity is the row id, so a rename is a
        // permanent redirect to wherever that row lives now -- never a 404, and never a chain,
        // because the target is always read fresh from the place rather than from history.
        // Any status the public may read, not only active. A place that was renamed and later
        // closed still has the same row, the same reviews and the same inbound links; 404ing its
        // old URL would throw away both the redirect and the page it points at.
        $prev = rmt_place_for_retired_slug((string) $a['slug']);
        if ($prev && rmt_place_is_public((string) $prev['status'])) redirect_permanent(url('p/'.$prev['slug']));
        // A record we hid because it was never a real venue (migration 109) answers 410 Gone. A
        // 301 to the city page sends a crawler somewhere unrelated, which it reads as a soft 404;
        // Gone is the honest answer, and the page still links the reader on to the city.
        $hid = q_one("SELECT d.slug, d.name FROM places p JOIN destinations d ON d.id = p.destination_id
                       WHERE p.slug = ? AND p.status = 'hidden'", [(string) $a['slug']]);
        if ($hid) {
            http_response_code(410);
            view('404', ['goneCity' => $hid], ['title' => 'No longer listed | RuinMyTrip', 'canonical' => '', 'robots' => 'noindex,follow']);
            exit;
        }
        not_found();
    }
    $id = (int) $p['id'];
    // Signed out and unfiltered: the same page for everybody for a minute (app/page_cache.php).
    // The design is part of the key, so flipping RMT_PLACE_V2 never serves a minute of the other one.
    $pcKey = rmt_page_cache_key(rmt_place_v2_enabled() ? 'place-v2' : 'place');
    if (rmt_page_cache_serve($pcKey)) return;
    $stats = rmt_place_stats($id);
    $breakdown = rmt_place_rating_breakdown($id);
    // One grouped query for every aspect, not one per review. Only the aspects enough people have
    // rated are handed to the view; see RMT_ASPECT_MIN_SAMPLE.
    $aspectAverages = rmt_place_aspect_averages_shown($id);
    $reviews = rmt_place_reviews($id);
    [$editorial, $reviews] = rmt_split_editorial($reviews);
    $photos = rmt_place_gallery($id, 12);
    $photoCount = rmt_place_photo_count($id);
    $hours = rmt_place_hours($id);
    $hoursByDay = rmt_place_hours_by_day($hours);
    $openNow = rmt_place_open_now($hours, $p['timezone'] ?? null);
    $address = rmt_place_address($p);
    $coords = rmt_place_normalize_coords($p['lat'] ?? null, $p['lng'] ?? null);
    $category = rmt_place_category(isset($p['category_id']) ? (int) $p['category_id'] : null);
    $priceLabel = rmt_place_price_label(isset($p['price_level']) && $p['price_level'] !== null ? (int) $p['price_level'] : null);
    $cover = rmt_place_cover_url($id);
    $me = current_user();
    $typeLabel = rmt_place_type_label((string) $p['type']);

    $ed = rmt_place_editorial($id);
    // What is actually near this place, by distance, when we hold its coordinates. The older
    // list -- editorially covered places sharing a destination row -- stays as the fallback for a
    // place we have not located yet, so nothing regresses for the ones still unenriched.
    $nearbyGeo = rmt_places_nearby($p, '', 6);
    $nearby = $nearbyGeo ?: rmt_place_nearby($id, (int)$p['destination_id']);
    // Alternatives, which is a different question from what is close. In a city where we hold six
    // places the two lists are frequently the same three venues, and two headings over one list is
    // one module and a wasted screen -- so the weaker one is dropped rather than repeated.
    $placeArea = rmt_nb_of_place($p);
    // Guides of this city that actually name this venue. The other direction of the same
    // relationship: somebody on the Louvre page wondering what the ticket change means
    // should be able to reach the guide that explains it.
    $inGuides = rmt_guides_mentioning_place($p);
    $similar = rmt_similar_places($p, 6);
    if (rmt_similar_is_redundant($similar, $nearby)) $similar = [];
    // The lists this reader could add this place to, and whether it is already on one. Only their
    // own: a list belongs to the person who made it.
    $myLists = $me ? q_all(
        "SELECT c.id, c.title,
                (SELECT COUNT(*) FROM collection_items ci WHERE ci.collection_id = c.id AND ci.place_id = ?) has
           FROM collections c
          WHERE c.user_id = ? AND c.status <> 'deleted'
          ORDER BY c.updated_at DESC, c.id DESC LIMIT 25", [$id, (int) $me['id']]) : [];
    $saved = rmt_place_is_saved($id, $me ? (int) $me['id'] : null);
    $saveCount = rmt_place_save_count($id);
    $canonical = url(ltrim(rmt_place_path($p), '/'));

    // Address, geo, phone, price band and opening hours are all safe on any schema.org Place and
    // are emitted only for the values we actually hold -- see rmt_place_schema_attributes.
    $ld = ['@context'=>'https://schema.org', '@type'=>rmt_place_schema_type((string) $p['type'], $category['slug'] ?? null), 'name'=>$p['name'],
           'url'=>$canonical]
        + rmt_place_schema_attributes($p, $hours);
    if ($cover) $ld['image'] = abs_url($cover);
    if ($ed && !empty($ed['what_it_is'])) $ld['description'] = mb_strimwidth(strip_tags((string)$ed['what_it_is']), 0, 300, '…');
    // aggregateRating is COMMUNITY ONLY and omitted entirely at zero. An empty aggregate, or one
    // padded with our own rating, would be a consensus claim with nothing behind it.
    // ...and only on a type Google accepts as a reviewed item. An attraction is a schema.org
    // Place, which is not on that list, so hanging a rating off it is rejected as
    // "Invalid object type for field itemReviewed" (see rmt_place_review_type).
    $ratingEligible = rmt_place_review_type((string) $p['type']) !== null;
    if ($ratingEligible && $stats['c'] > 0 && $stats['a'] !== null) {
        $ld['aggregateRating'] = ['@type'=>'AggregateRating','ratingValue'=>$stats['a'],
                                  'reviewCount'=>$stats['c'],'bestRating'=>5,'worstRating'=>1];
    }
    // The editorial review is marked up as what it actually is: one Review, authored by the
    // organisation, never folded into an aggregate. That is semantically correct and it is the
    // opposite of inventing review counts.
    if ($ratingEligible && $editorial) {
        $er = $editorial[0];
        $ld['review'] = ['@type'=>'Review',
            'author'=>['@type'=>'Organization','name'=>rmt_editorial_name()],
            'name'=>$er['title'],
            'reviewRating'=>['@type'=>'Rating','ratingValue'=>(int)$er['rating'],'bestRating'=>5,'worstRating'=>1],
            'datePublished'=>substr((string)$er['created_at'], 0, 10),
            'reviewBody'=>mb_strimwidth(strip_tags((string)$er['body']), 0, 500, '…')];
    }

    // Description priority: the hand-written one, then the editorial opener, then the honest
    // "nothing here yet" line. Never a generated template sentence dressed up as a summary.
    $desc = rmt_meta_test('/p/'.$p['slug']) ?? $ed['meta_description'] ?? null;
    if (!$desc && $ed && !empty($ed['what_it_is'])) $desc = mb_strimwidth(strip_tags((string)$ed['what_it_is']), 0, 155, '…');
    if (!$desc) {
        if ($stats['c'] > 0) {
            $desc = $p['name'].' in '.$p['dest_name'].': '.$stats['a'].'/5 from '.$stats['c']
                  . ' traveler '.($stats['c']===1?'review':'reviews').'.';
        } else {
            /* What this page actually holds, said plainly. "No traveler reviews yet" was honest
               and is an advertisement for not clicking; where it is and what it is are the facts a
               searcher came with. */
            $what = $category ? mb_strtolower((string) $category['name']) : mb_strtolower($typeLabel);
            $desc = $p['name'] . (preg_match('/^[aeiou]/i', $what) ? ' is an ' : ' is a ') . $what . ' in ' . $p['dest_name'] . '.';
            if (!empty($address['lines'])) $desc .= ' ' . implode(', ', $address['lines']) . '.';
            /* Then what the page actually holds, from the rows behind it: the week's hours when we
               have them, and which ways to reach the place. The old closing line was the same
               eleven words on every page and told a searcher nothing. */
            $week = rmt_place_hours_summary($hoursByDay);
            if ($week !== '') $desc .= ' ' . $week . '.';
            $reach = array_values(array_filter([!empty($p['phone']) ? 'phone' : '', !empty($p['website_url']) ? 'website' : '']));
            $desc .= $reach ? ' ' . ucfirst(implode(', ', $reach)) . ' and directions on the page.'
                            : ' Directions on the page.';
            $desc = mb_strimwidth($desc, 0, 300, '…');
        }
    }

    // Robots from the same rule the sitemap uses, so the two can never disagree about this page.
    // Open now is a claim about today, so a closed place must not make it however complete its
    // hours are. Suppressed here rather than in the view: any other surface asking the same
    // question gets the same answer.
    if (!rmt_place_is_trading((string) $p['status'])) $openNow = null;

    $placeVerdict = rmt_indexable('place', $p + [
        'hours_count'  => count($hours),
        'photo_count'  => (int) $photoCount,
        'review_count' => (int) ($stats['c'] ?? 0),
        'editorial'    => $ed['what_it_is'] ?? '',
    ]);
    // The question a traveler actually types belongs on the page about the thing they are asking
    // about, not two clicks away on the city page.
    $talk = rmt_posts_for_place((int) $p['id'], 3);
    /* Who is going, and who went and would go again. This is what turns a page about a building
       into a page about somewhere other travelers are actually going. */
    $network = rmt_place_network($id, $me);
    $pcRobots = rmt_robots_for($placeVerdict);
    // A design preview (?design=v2) is never a page of its own in search.
    if (rmt_place_design_preview()) $pcRobots = 'noindex,follow';
    rmt_page_cache_begin($pcKey);
    view(rmt_place_v2_enabled() ? 'place_show_v2' : 'place_show', compact('network','p','stats','breakdown','aspectAverages','reviews','editorial','photos','photoCount','me','typeLabel','ed','nearby','nearbyGeo','similar','myLists','placeArea','inGuides','saved','saveCount','hours','hoursByDay','openNow','address','coords','category','priceLabel','cover','talk'), [
        /* The title claims only what this page can answer, so it needs to know what is on it:
           how many days of hours we hold, and whether there is anything to say about price. */
        'title' => rmt_place_page_title($p + ['hours_count' => count($hours),
                                              'editorial_prices' => rmt_place_title_price_text($ed, '/p/' . (string) $p['slug'])]),
        'description' => $desc,
        'canonical' => $canonical,
        'robots' => $pcRobots,
        'og_image' => $cover ? abs_url($cover) : abs_url($p['dest_hero']),
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Explore','url'=>url('explore')],
                          ['name'=>$p['dest_name'],'url'=>url('d/'.$p['dest_slug'])],
                          ['name'=>'Places','url'=>url('d/'.$p['dest_slug'].'/places')],
                          ['name'=>$p['name'],'url'=>$canonical]],
        'jsonld' => jsonld($ld),
        'css' => rmt_place_v2_enabled() ? ['assets/css/place-v2.css'] : [],
    ]);
    rmt_page_cache_end($pcKey, $pcRobots);
}

function profile(array $a): void {
    $u = q_one('SELECT u.*, p.display_name,p.bio,p.home_city,p.avatar_url,p.cover_url,p.credibility_score,p.travel_style
                FROM users u LEFT JOIN profiles p ON p.user_id=u.id WHERE u.username=?', [$a['username']]);
    if (!$u) not_found();
    $uid = (int)$u['id'];
    $me = current_user();
    $isMe = $me && (int)$me['id'] === $uid;
    // A suspended or removed account is not a traveler anybody should find. Staff can still look.
    if (($u['status'] ?? 'active') !== 'active' && !in_array($me['role'] ?? '', ['admin', 'mod'], true)) not_found();
    /* Whose profile is not recorded, and neither is whose it was not: the row carries the fact
       that a profile was read and where the reader came from, nothing else. The surface is read
       off the referring path for the length of one comparison and never stored, exactly as the
       crawler check reads the agent. A profile reached from a city page, the travelers hub or the
       overlap page was clicked out of discovery, which is the thing worth separating. */
    if (!$isMe) {
        $from = rmt_join_source((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        rmt_track_once_for('profile_viewed', (string) $uid, ['source' => $from]);
        if (in_array($from, ['destination', 'travelers', 'matches', 'meetups'], true)) {
            rmt_track_once_for('traveler_profile_clicked', (string) $uid, ['source' => $from]);
        }
        /* The narrower question: a profile opened off the overlap page is somebody looking at a
           person their dates landed on, which is the step this whole loop exists to produce. */
        if ($from === 'matches') rmt_track_once_for('overlap_profile_opened', (string) $uid, ['source' => 'matches']);
    }

    /* Trips carry dates and a visibility since migration 071, so this list has to respect both.
       Without the visibility clause a plan somebody marked "only you" would appear on their public
       profile the moment plans became trips, which is the kind of privacy bug a merge introduces
       quietly. Ordered by when the trip is, not by when the row was written. */
    [$tripVisSql, $tripVisArgs] = rmt_plan_visibility_sql('t', $me);
    $trips = q_all("SELECT t.*, d.name dest_name, d.slug dest_slug FROM trips t
                    LEFT JOIN destinations d ON d.id=t.destination_id
                    WHERE t.user_id=? AND t.status='published' AND $tripVisSql
                    ORDER BY COALESCE(CAST(t.date_from AS TEXT), t.visited_on, t.created_at) DESC, t.id DESC",
                   array_merge([$uid], $tripVisArgs));
    $upcomingTrips = [];
    $pastTrips = [];
    foreach ($trips as $t) {
        if (in_array(rmt_trip_phase($t), ['upcoming', 'current'], true)) $upcomingTrips[] = $t;
        else $pastTrips[] = $t;
    }
    // Upcoming reads soonest first: it is a plan, not an archive.
    usort($upcomingTrips, static fn(array $x, array $y) => strcmp((string) $x['date_from'], (string) $y['date_from']));
    $reviews = q_all("SELECT * FROM reviews WHERE user_id=? AND status='published' ORDER BY id DESC", [$uid]);
    $guides = q_all("SELECT * FROM guides WHERE user_id=? AND status='published' ORDER BY id DESC", [$uid]);
    // Split by kind, because a list can hold places as well as cities and "3 destinations" over a
    // list of three restaurants is the site not paying attention.
    $collections = q_all("SELECT c.*,
                            (SELECT COUNT(*) FROM collection_items ci WHERE ci.collection_id=c.id AND ci.destination_id IS NOT NULL) dest_count,
                            (SELECT COUNT(*) FROM collection_items ci WHERE ci.collection_id=c.id AND ci.place_id IS NOT NULL) place_count,
                            (SELECT COUNT(*) FROM collection_items ci WHERE ci.collection_id=c.id) item_count
                          FROM collections c WHERE c.user_id=? AND c.status='published' ORDER BY c.id DESC", [$uid]);
    $wishlist = q_all("SELECT d.id, d.slug, d.name, d.country FROM saves s JOIN destinations d ON d.id=s.target_id
                       WHERE s.user_id=? AND s.target_type='destination' ORDER BY d.name", [$uid]);

    // Every stat is a live COUNT — never a stored counter, never a placeholder.
    $stats = rmt_profile_stats($uid);
    $followers = $stats['followers'];
    $following = $stats['following'];
    $badges = rmt_user_badges($uid);
    if (function_exists('rmt_recognitions_maybe_sweep')) rmt_recognitions_maybe_sweep();
    $recog = function_exists('rmt_recognitions_for') ? rmt_recognitions_for($uid) : [];
    $compliments = rmt_compliments_received($uid);
    $myCompliments = ($me && !$isMe) ? rmt_compliments_sent_by((int)$me['id'], $uid) : [];

    // Hosting is public: the host is already named on the meetup page and the index, and somebody
    // deciding whether to meet a stranger looks here. Attending is NOT -- see rmt_meetups_* .
    $hostedMeetups = rmt_meetups_hosted_upcoming($uid);
    $attendingMeetups = $isMe ? rmt_meetups_attending_upcoming($uid) : [];
    $beenPlaces = rmt_visits_for_user($uid);
    // The profile counted photos and showed none of them, which is the least useful place a number
    // can sit. Public trips only, so a private trip's photos never surface here.
    /* Their photographs, through the same visibility clause as everything else: a follower sees a
       followers-only trip's photos and a stranger does not, where the old profile wall selected
       public trips only and silently hid a follower's own view of them. */
    $photoWall = rmt_member_photos($uid, $me, 18);
    // Where they live, when it is a city this site has a page for. Shown as a chip, because a
    // local is the person a traveler most wants to find and the profile never said so.
    $homeDest = q_one('SELECT d.name, d.slug, COALESCE(p.open_to_meeting, 0) open_to_meeting FROM profiles p JOIN destinations d ON d.id = p.home_destination_id
                        WHERE p.user_id = ?', [$uid]);
    // Trips this member posted looking for company. Public by nature; city and dates only.
    $buddyPosts = q_all("SELECT id, title, trip_type, where_text, date_from, date_to FROM buddy_posts
                          WHERE user_id = ? AND status = 'open' AND date_to >= ? ORDER BY date_from LIMIT 10", [$uid, date('Y-m-d')]);

    /* A profile with no cover was a flat teal rectangle, which is what every profile looked like,
       because almost nobody uploads one. A traveler's own most recent trip photograph is both more
       theirs than a gradient and already public: it comes out of the same $trips list, which has
       already had the visibility clause applied, so a private trip can never leak its cover here. */
    $coverUrl = trim((string) ($u['cover_url'] ?? ''));
    if ($coverUrl === '') {
        foreach ($trips as $t) {
            if (trim((string) ($t['cover_url'] ?? '')) !== '' && ($t['visibility'] ?? 'public') === 'public') {
                $coverUrl = (string) $t['cover_url'];
                break;
            }
        }
    }

    /* What they are into, and what the two of you have in common: the second is the only part a
       visitor cares about, and it is only ever computed between the viewer and the profile. */
    $interests = rmt_interests_for($uid);
    $sharedInterests = ($me && !$isMe) ? rmt_interests_shared((int) $me['id'], $uid) : [];

    $is_following = $me ? (bool) q_one('SELECT 1 FROM follows WHERE follower_id=? AND followee_id=?', [(int)$me['id'],$uid]) : false;
    $i_blocked_them = ($me && !$isMe) ? (bool) q_one('SELECT 1 FROM blocks WHERE blocker_id=? AND blocked_id=?', [(int)$me['id'],$uid]) : false;
    $is_blocked = ($me && !$isMe) ? rmt_is_blocked((int)$me['id'], $uid) : false;
    // What they have been saying lately, which on most profiles is the only recent thing there is.
    $talkPosts = rmt_posts_by_user($uid, 10);
    view('profile', compact('recog', 'talkPosts','u','trips','reviews','guides','collections','followers','following','is_following','me','stats','badges','isMe','compliments','myCompliments','is_blocked','i_blocked_them','wishlist','hostedMeetups','attendingMeetups','upcomingTrips','pastTrips','homeDest','buddyPosts','beenPlaces','photoWall','coverUrl','interests','sharedInterests'), [
        'robots' => rmt_robots_for(rmt_indexable('profile', $u + [
            'review_count' => (int) ($stats['reviews'] ?? 0),
            'guide_count'  => (int) ($stats['guides'] ?? 0),
            'trip_count'   => (int) ($stats['trips'] ?? 0),
            'list_count'   => count($collections),
        ])),
        'title' => ($u['display_name'] ?: $u['username']).' (@'.$u['username'].') | RuinMyTrip',
        'description' => $u['bio'] ?: ('Traveler profile for @'.$u['username'].' on RuinMyTrip.'),
        'og_image' => rmt_card_url('u', (string) $u['username']),
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'@'.$u['username'],'url'=>url('u/'.$u['username'])]],
        'jsonld' => jsonld(['@context'=>'https://schema.org','@type'=>'ProfilePage',
            'mainEntity'=>['@type'=>'Person','name'=>$u['display_name'] ?: $u['username'],
                           'alternateName'=>'@'.$u['username'],
                           'description'=>$u['bio'] ?: null,
                           'url'=>url('u/'.$u['username'])]]),
    ]);
}

/** GET /u/{username}/followers */
function profile_followers(array $a): void {
    $u = q_one('SELECT id, username FROM users WHERE username = ?', [$a['username']]);
    if (!$u) not_found();
    $people = rmt_followers((int)$u['id']);
    view('people_list', ['u'=>$u, 'people'=>$people, 'mode'=>'followers', 'me'=>current_user()], [
        'title' => 'Followers of @'.$u['username'].' | RuinMyTrip',
        'description' => 'Travelers following @'.$u['username'].' on RuinMyTrip.',
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'@'.$u['username'],'url'=>url('u/'.$u['username'])],
                          ['name'=>'Followers','url'=>url('u/'.$u['username'].'/followers')]],
    ]);
}

/** GET /u/{username}/following */
function profile_following(array $a): void {
    $u = q_one('SELECT id, username FROM users WHERE username = ?', [$a['username']]);
    if (!$u) not_found();
    $people = rmt_following((int)$u['id']);
    view('people_list', ['u'=>$u, 'people'=>$people, 'mode'=>'following', 'me'=>current_user()], [
        'title' => 'Travelers @'.$u['username'].' follows | RuinMyTrip',
        'description' => 'Travelers followed by @'.$u['username'].' on RuinMyTrip.',
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'@'.$u['username'],'url'=>url('u/'.$u['username'])],
                          ['name'=>'Following','url'=>url('u/'.$u['username'].'/following')]],
    ]);
}

/** GET /u/{username}/edit — owner only. The canonical edit-profile page. */
function profile_edit_form(array $a): void {
    require_login();
    $me = current_user();
    if ($me['username'] !== $a['username']) { forbidden('You can only edit your own profile.'); }
    rmt_track_once('profile_edit_started', ['source' => 'profile']);
    /* current_user() carries the handful of profile columns the header needs, not all of them, so
       the editor reads its own row. Without this the two newest fields, travel style and the open
       to meeting opt-in, rendered as unset every time somebody opened the form and were then
       saved back as unset: a setting that quietly turns itself off is worse than no setting. */
    $p = array_merge($me, q_one('SELECT display_name, bio, home_city, avatar_url, cover_url,
                                        travel_style, open_to_meeting, home_destination_id
                                   FROM profiles WHERE user_id = ?', [(int) $me['id']]) ?: []);
    $p['interests'] = rmt_interests_for((int) $me['id']);
    view('profile_edit', ['me'=>$me, 'errors'=>[], 'p'=>$p], ['title'=>'Edit your profile | RuinMyTrip']);
}

/** POST /u/{username}/edit */
function profile_edit_submit(array $a): void {
    require_login(); csrf_check();
    $me = current_user();
    /* Ensure the row before anything writes to it, not after. Six accounts on the live database
       predate profile rows being created at registration, and the avatar branch below wrote
       avatar_key before the old ensure ran: for those six that write silently did nothing and the
       key was lost, which leaves the uploaded file in storage forever with nothing pointing at
       it. Calling it twice is free; calling it late is not. */
    rmt_profile_ensure((int) $me['id']);
    if ($me['username'] !== $a['username']) { forbidden('You can only edit your own profile.'); }

    $v = rmt_profile_validate($_POST);
    if (!$v['ok']) {
        view('profile_edit', ['me'=>$me, 'errors'=>$v['errors'], 'p'=>array_merge($me, $_POST)],
             ['title'=>'Edit your profile | RuinMyTrip']); return;
    }
    $d = $v['data'];

    // An uploaded photo wins over the URL field.
    if (!empty($_FILES['avatar']['name'] ?? '')) {
        $res = rmt_upload_image($_FILES['avatar'], (int)$me['id']);
        if (!$res['ok']) {
            view('profile_edit', ['me'=>$me, 'errors'=>[$res['error']], 'p'=>array_merge($me, $_POST)],
                 ['title'=>'Edit your profile | RuinMyTrip']); return;
        }
        $d['avatar_url'] = $res['url'];
        $old = q_one('SELECT avatar_key FROM profiles WHERE user_id=?', [(int)$me['id']]);
        db()->prepare('UPDATE profiles SET avatar_key=? WHERE user_id=?')->execute([$res['key'], (int)$me['id']]);
        if (!empty($old['avatar_key'])) rmt_storage_delete((string)$old['avatar_key']);
    }

    /* The cover, uploaded through exactly the same path as everything else: size capped before
       decoding, type sniffed from content, re-encoded so no EXIF and no GPS survives. Replacing
       one deletes the file it replaced rather than leaving it in storage forever. */
    $coverUrl = null; $coverKey = null; $coverTouched = false;
    if (!empty($_FILES['cover']['name'] ?? '')) {
        $res = rmt_upload_image($_FILES['cover'], (int) $me['id']);
        if (!$res['ok']) {
            view('profile_edit', ['me'=>$me, 'errors'=>[$res['error']], 'p'=>array_merge($me, $_POST)],
                 ['title'=>'Edit your profile | RuinMyTrip']); return;
        }
        $coverUrl = $res['url']; $coverKey = $res['key']; $coverTouched = true;
    } elseif (!empty($_POST['remove_cover'])) {
        $coverTouched = true;   // both stay null: the profile goes back to its trip photo
    }
    if ($coverTouched) {
        $oldCover = q_one('SELECT cover_key FROM profiles WHERE user_id = ?', [(int) $me['id']]);
        rmt_profile_ensure((int) $me['id']);
        db()->prepare('UPDATE profiles SET cover_url = ?, cover_key = ? WHERE user_id = ?')
            ->execute([$coverUrl, $coverKey, (int) $me['id']]);
        if (!empty($oldCover['cover_key'])) rmt_storage_delete((string) $oldCover['cover_key']);
    }

    // A member whose profile row never existed would otherwise save into nothing and be told it
    // worked. Six such accounts exist on the live database.
    rmt_profile_ensure((int) $me['id']);
    db()->prepare('UPDATE profiles SET display_name=?, bio=?, home_city=?, avatar_url=?,
                                       home_destination_id=?, travel_style=?, open_to_meeting=?
                                 WHERE user_id=?')
        ->execute([$d['display_name'], $d['bio'], $d['home_city'], $d['avatar_url'],
                   $d['home_destination_id'] ?? null, $d['travel_style'] ?? null,
                   (int) ($d['open_to_meeting'] ?? 0), (int)$me['id']]);
    /* Interests, from the fixed vocabulary. Saved after the profile row is certain to exist. */
    rmt_interests_save((int) $me['id'], (array) ($_POST['interests'] ?? []));
    if (function_exists('rmt_vibe_save') && (isset($_POST['budget_level']) || isset($_POST['travel_pace']))) rmt_vibe_save((int) $me['id'], $_POST);
    rmt_languages_save((int) $me['id'], (array) ($_POST['languages'] ?? []));

    /* "Completed" is a threshold, not a save: a name somebody can recognise, a few words about
       themselves and a home city. That is the point at which a profile is worth another traveler
       clicking, and it is the number worth watching rather than how often the form was submitted.
       What is stored is the fact that a profile crossed the line, never any of the fields. */
    if (trim((string) $d['display_name']) !== ''
        && mb_strlen(trim((string) $d['bio'])) >= 20
        && trim((string) $d['home_city']) !== '') {
        rmt_track_once('profile_completed', ['source' => 'profile']);
    }

    flash('Profile updated.');
    redirect('/u/'.$me['username']);
}

/**
 * Fetch a merged, chronological activity stream across all five publishable content types
 * (trips, reviews, guides, blog posts, collections). $scopeUid null -> everyone (public
 * discover). $scopeUid set -> that user's own content plus everyone they follow (personal feed).
 * Each content type is fetched separately (their schemas differ too much for one clean UNION),
 * tagged with a $kind the view uses to link/label/excerpt correctly, then merged and sorted in
 * PHP.
 */
function rmt_activity_items(?int $scopeUid, int $limitEach = 40): array {
    /* Two deliberate acts decide what a member sees: who they follow, and which cities they saved.
       The second one used to feed nothing at all -- somebody who saved Lisbon, Porto and Naples had
       said precisely which conversations they wanted and still got an empty feed. Content with no
       destination (blog posts, lists) keeps the follows-only condition, hence two arg shapes. */
    if ($scopeUid !== null) {
        $args      = rmt_feed_scope_args($scopeUid);
        $argsPlain = rmt_feed_scope_args($scopeUid, false);
        $followedT     = rmt_feed_scope_sql('t.user_id', 't.destination_id');
        $followedR     = rmt_feed_scope_sql('r.user_id', 'r.destination_id');
        $followedG     = rmt_feed_scope_sql('g.user_id', 'g.destination_id');
        $followedP     = rmt_feed_scope_sql('p.user_id', 'p.destination_id');
        $followedM     = rmt_feed_scope_sql('m.host_id', 'm.destination_id');
        $followedPlain = rmt_feed_scope_sql('user_id');
    } else {
        $args = $argsPlain = [];
        $followedT = $followedR = $followedG = $followedP = $followedM = $followedPlain = '1=1';
    }

    /* A trip carries a visibility and this query did not read it, so a trip marked "only you"
       appeared on /discover, which is a public page, and in the feed of everybody who followed its
       author. The scope clause above decides WHOSE activity reaches a feed; it never decided
       whether the author meant it to be seen. Same clause as the rest of the site. */
    [$tripVis, $tripVisArgs] = rmt_plan_visibility_sql('t', current_user());
    $trips = q_all("SELECT t.*, d.name dest_name, d.slug dest_slug FROM trips t
                    LEFT JOIN destinations d ON d.id=t.destination_id
                    WHERE t.status='published' AND $tripVis AND $followedT
                    ORDER BY t.created_at DESC, t.id DESC LIMIT $limitEach",
                   array_merge($tripVisArgs, $args));
    foreach ($trips as &$row) {
        $row['kind'] = 'trip';
        $row['feed_url'] = url('trip/'.$row['id'].'/'.$row['slug']);
        $row['feed_excerpt'] = mb_strimwidth(strip_tags((string)$row['body']), 0, 180, '…');
    }
    unset($row);

    // The place is the point of a review, so the feed has to know which one. Without pl.name and
    // pl.slug the row could say who reviewed something and when, and not what -- a travel feed
    // whose entries do not name the venue.
    $reviews = q_all("SELECT r.*, d.name dest_name, pl.name place_name, pl.slug place_slug
                        FROM reviews r
                        LEFT JOIN destinations d ON d.id=r.destination_id
                        LEFT JOIN places pl ON pl.id=r.place_id AND pl.status='active'
                       WHERE r.status='published' AND $followedR
                       ORDER BY r.created_at DESC, r.id DESC LIMIT $limitEach", $args);
    foreach ($reviews as &$row) {
        $row['kind'] = 'review';
        $row['subject'] = $row['place_name'] ?: $row['subject_name'];
        $row['subject_url'] = $row['place_slug'] ? url('p/' . $row['place_slug']) : null;
        $row['title'] = $row['title'] ?: $row['subject_name'];
        $row['feed_url'] = url(ltrim(rmt_review_path($row), '/'));
        $row['feed_excerpt'] = mb_strimwidth(strip_tags((string)$row['body']), 0, 180, '…');
    }
    unset($row);

    $guides = q_all("SELECT g.*, d.name dest_name FROM guides g LEFT JOIN destinations d ON d.id=g.destination_id
                     WHERE g.status='published' AND $followedG
                     ORDER BY g.created_at DESC, g.id DESC LIMIT $limitEach", $args);
    foreach ($guides as &$row) {
        $row['kind'] = 'guide';
        $row['feed_url'] = url('g/'.$row['slug']);
        $row['feed_excerpt'] = mb_strimwidth(strip_tags((string)$row['summary']), 0, 180, '…');
    }
    unset($row);

    $posts = q_all("SELECT * FROM blog_posts WHERE status='published' AND $followedPlain
                    ORDER BY created_at DESC, id DESC LIMIT $limitEach", $argsPlain);
    foreach ($posts as &$row) {
        $row['kind'] = 'blog_post';
        $row['dest_name'] = null;
        $row['feed_url'] = url('blog/'.$row['slug']);
        $row['feed_excerpt'] = mb_strimwidth(strip_tags((string)$row['summary']), 0, 180, '…');
    }
    unset($row);

    // Lists can hold places as well as cities, so the cover has to look for the first CITY rather
    // than the first item -- and the summary has to count what is actually on the list. Before
    // this, a list of three restaurants had no cover and described itself as "3 destinations".
    $collections = q_all("SELECT c.*,
            (SELECT d.hero_url FROM collection_items ci JOIN destinations d ON d.id=ci.destination_id
              WHERE ci.collection_id=c.id AND ci.destination_id IS NOT NULL
              ORDER BY ci.sort, ci.id LIMIT 1) cover_url,
            (SELECT COUNT(*) FROM collection_items ci WHERE ci.collection_id=c.id AND ci.destination_id IS NOT NULL) dest_count,
            (SELECT COUNT(*) FROM collection_items ci WHERE ci.collection_id=c.id AND ci.place_id IS NOT NULL) place_count
          FROM collections c WHERE c.status='published' AND $followedPlain
          ORDER BY c.created_at DESC, c.id DESC LIMIT $limitEach", $argsPlain);
    foreach ($collections as &$row) {
        $row['kind'] = 'collection';
        $row['subject'] = $row['title'];
        $row['subject_url'] = url('c/' . $row['slug']);
        $row['dest_name'] = null;
        $row['feed_url'] = url('c/'.$row['slug']);
        $row['item_count'] = (int) $row['dest_count'] + (int) $row['place_count'];
        $row['feed_excerpt'] = $row['summary'] ?: rmt_collection_summary((int) $row['dest_count'], (int) $row['place_count']);
    }
    unset($row);

    if ($scopeUid !== null) {
        /* Dates are the one thing here with a visibility setting, so the city rule is narrower than
           everywhere else: a plan reaches somebody who follows the city only when its author made
           it public. 'followers' stays what it says -- for followers. */
        $goingSql = "(t2.user_id=? OR (
                        t2.user_id IN (SELECT followee_id FROM follows WHERE follower_id=?)
                        AND (t2.visibility='public' OR t2.visibility='followers')
                     ) OR (
                        t2.visibility='public'
                        AND t2.destination_id IN (SELECT target_id FROM saves WHERE user_id=? AND target_type='destination')
                     ))";
        $goingArgs = [$scopeUid, $scopeUid, $scopeUid];
    } else {
        $goingSql = "t2.visibility='public'";
        $goingArgs = [];
    }
    /* Upcoming trips, which used to be their own object. A trip that has been written into appears
       in the feed as a trip story; this row is the plan, so it is limited to ones still ahead. */
    $goings = q_all("SELECT t2.*, d.name dest_name, d.slug dest_slug FROM trips t2
                     JOIN destinations d ON d.id=t2.destination_id
                     WHERE t2.status='published' AND t2.date_from IS NOT NULL AND t2.date_to >= ?
                       AND $goingSql
                     ORDER BY t2.created_at DESC, t2.id DESC LIMIT $limitEach",
                    array_merge([date('Y-m-d')], $goingArgs));
    foreach ($goings as &$row) {
        $row['kind'] = 'going';
        $row['title'] = 'Heading to '.$row['dest_name'];
        $row['cover_url'] = null;
        $row['feed_url'] = url('d/'.$row['dest_slug']);
        $row['feed_excerpt'] = date('M j', strtotime((string)$row['date_from'])).' to '.date('M j, Y', strtotime((string)$row['date_to'])).'. Destination and dates only.';
    }
    unset($row);

    /* Talk belongs in the same stream as everything else. A conversation that only exists on its
       own page is a forum bolted to the side of the site; in the feed it is what makes the site
       look alive on a day when nobody published an article. */
    $talk = q_all("SELECT p.*, d.name dest_name, d.slug dest_slug,
                          o.body orig_body, ou.username orig_username
                     FROM posts p
                LEFT JOIN destinations d ON d.id=p.destination_id
                LEFT JOIN posts o ON o.id = p.repost_of AND o.status='published'
                LEFT JOIN users ou ON ou.id = o.user_id
                    WHERE p.status='published' AND $followedP
                 ORDER BY p.created_at DESC, p.id DESC LIMIT $limitEach", $args);
    foreach ($talk as &$row) {
        $row['kind'] = 'post';
        // A repost carries the original's words, credited, so the feed row says something.
        if (!empty($row['repost_of']) && trim((string) $row['body']) === '' && $row['orig_body'] !== null) {
            $row['body'] = $row['orig_body'];
            $row['subject'] = '@' . $row['orig_username'];
            $row['subject_url'] = url('u/' . $row['orig_username']);
        }
        $row['title'] = rmt_post_title($row);
        $row['cover_url'] = null;
        $row['subject'] = $row['dest_name'] ?: null;
        $row['subject_url'] = $row['dest_slug'] ? url('d/' . $row['dest_slug']) : null;
        $row['feed_url'] = url('post/' . (int) $row['id']);
        $row['feed_excerpt'] = mb_strimwidth(strip_tags((string) $row['body']), 0, 180, '…');
    }
    unset($row);

    /* Meetups were the one thing the site does that never reached the feed, so the part of the loop
       that puts two people in the same place depended entirely on somebody thinking to open
       /meetups. Cancelled ones are left out -- a called-off plan is not an invitation -- and so are
       ones that already happened. */
    $meetups = q_all("SELECT m.*, d.name dest_name, d.slug dest_slug,
                             (SELECT COUNT(*) FROM meetup_rsvps r WHERE r.meetup_id=m.id AND r.status='going') going_count
                        FROM meetups m LEFT JOIN destinations d ON d.id=m.destination_id
                       WHERE m.status='published' AND m.date_start >= ? AND $followedM
                       ORDER BY m.created_at DESC, m.id DESC LIMIT $limitEach",
                     array_merge([date('Y-m-d H:i:s')], $args));
    foreach ($meetups as &$row) {
        $row['kind'] = 'meetup';
        $row['user_id'] = $row['host_id'];        // authors_fill() reads user_id; a meetup calls it host_id
        $row['cover_url'] = null;
        $row['subject'] = $row['dest_name'] ?: null;
        $row['subject_url'] = $row['dest_slug'] ? url('d/' . $row['dest_slug']) : null;
        $row['feed_url'] = url('meetup/' . (int) $row['id']);
        $row['feed_excerpt'] = date('D, M j · g:ia', strtotime((string) $row['date_start'])) . ' · '
            . ((int) $row['going_count'] === 1 ? '1 person going' : (int) $row['going_count'] . ' people going')
            . '. ' . mb_strimwidth(strip_tags((string) $row['description']), 0, 120, '…');
    }
    unset($row);

    /* Photographs, as entries of their own.

       A trip with six photographs reached the feed once, as a trip, and the six photographs were
       behind that one link. On a travel network the photograph is the thing people stop scrolling
       for, so each one is an entry, carrying its own caption and its own page. The trip visibility
       clause is applied here as well: a picture from a private trip is exactly as private as the
       trip. Review photographs come too, because a review with a photograph of the thing is worth
       more than either half. */
    $photos = q_all("SELECT tp.id, tp.url, tp.caption, tp.created_at, t.user_id,
                            t.id trip_id, t.slug trip_slug, t.title trip_title,
                            d.name dest_name, d.slug dest_slug
                       FROM trip_photos tp
                       JOIN trips t ON t.id = tp.trip_id
                  LEFT JOIN destinations d ON d.id = t.destination_id
                      WHERE t.status = 'published' AND $tripVis AND $followedT
                   ORDER BY tp.created_at DESC, tp.id DESC LIMIT $limitEach",
                    array_merge($tripVisArgs, $args));
    foreach ($photos as &$row) {
        $row['kind'] = 'photo';
        $row['cover_url'] = $row['url'];
        $row['title'] = trim((string) $row['caption']) !== ''
            ? rmt_photo_trim((string) $row['caption'], 90)
            : ('A photo from ' . ($row['dest_name'] ?: (string) $row['trip_title']));
        $row['subject'] = $row['dest_name'] ?: null;
        $row['subject_url'] = $row['dest_slug'] ? url('d/' . $row['dest_slug']) : null;
        $row['feed_url'] = url('photo/trip/' . (int) $row['id']);
        $row['feed_excerpt'] = 'From ' . (string) $row['trip_title'];
    }
    unset($row);

    /* Plans, as entries.

       "Sarah added a Sintra day trip to her Lisbon trip" is a better feed row than most things on
       this site: it is specific, it is about a place, and it is answerable. Only plans on trips the
       reader may see, never one marked private, and never one on a trip that has already finished,
       because a plan for last March is not news. */
    [$actVisFeed, $actVisFeedArgs] = rmt_activity_visible_sql('a', current_user());
    $plans = q_all("SELECT a.id, a.title, a.day, a.start_time, a.category, a.created_at, a.user_id,
                           a.trip_id, a.location_text, a.join_mode,
                           t.slug trip_slug, t.title trip_title, t.destination_id,
                           d.name dest_name, d.slug dest_slug,
                           (SELECT COUNT(*) FROM activity_joins j WHERE j.activity_id = a.id AND j.state = 'going') going_count
                      FROM trip_activities a
                      JOIN trips t ON t.id = a.trip_id
                 LEFT JOIN destinations d ON d.id = t.destination_id
                     WHERE a.status = 'published' AND t.status = 'published'
                       AND $tripVis AND $actVisFeed AND $followedT
                       AND (t.date_to IS NULL OR t.date_to >= ?)
                  ORDER BY a.created_at DESC, a.id DESC LIMIT $limitEach",
                   array_merge($tripVisArgs, $actVisFeedArgs, $args, [date('Y-m-d')]));
    foreach ($plans as &$row) {
        $row['kind'] = 'activity';
        $row['cover_url'] = null;
        $row['subject'] = $row['dest_name'] ?: null;
        $row['subject_url'] = $row['dest_slug'] ? url('d/' . $row['dest_slug']) : null;
        $row['feed_url'] = url('trip/' . (int) $row['trip_id'] . '/' . (string) $row['trip_slug']) . '#plan';
        $bits = [];
        if (!empty($row['day'])) $bits[] = date('D j M', strtotime((string) $row['day']));
        if (!empty($row['start_time'])) $bits[] = (string) $row['start_time'];
        if (!empty($row['location_text'])) $bits[] = (string) $row['location_text'];
        if ((int) $row['going_count'] > 0) {
            $bits[] = (int) $row['going_count'] . ((int) $row['going_count'] === 1 ? ' other person coming' : ' others coming');
        }
        $row['feed_excerpt'] = implode(' · ', $bits);
    }
    unset($row);

    $items = array_merge($trips, $reviews, $guides, $posts, $collections, $goings, $talk, $meetups, $photos, $plans);
    usort($items, fn($x, $y) => strcmp((string)$y['created_at'], (string)$x['created_at']));
    $items = array_slice($items, 0, $limitEach);
    authors_fill($items);
    return $items;
}

function feed(array $a): void {
    require_login(); $me = current_user(); $uid = (int)$me['id'];
    /* The two notifications that are about the member's own trips rather than about somebody
       else's behaviour: one three days before they go, one the day after they get back. There is
       no cron for this and there cannot be from a session (pushing a workflow file needs a token
       scope this machine does not have), so it rides on a page somebody loads anyway, throttled to
       twice an hour across the whole site, exactly as the search-engine ping queue rides on a
       sitemap request. */
    rmt_lifecycle_if_due();
    /* Two scopes, named. Following is the point of following somebody; Everyone is what makes the
       site readable on the day you join and on any day your follows are quiet. */
    $scope = input('scope') === 'everyone' ? 'everyone' : 'following';
    $items = $scope === 'everyone' ? rmt_activity_items(null) : rmt_activity_items($uid);
    /* A feed scoped to who you follow is empty on the day you join, which is the day it matters
       most. Falling back to the whole site is not a lie as long as the page says so: the member
       sees a living place and can start following from it, instead of a blank page that reads as
       "nobody is here". */
    $isEveryone = $scope === 'everyone';
    if (!$items && $scope === 'following') {
        $items = rmt_activity_items(null);
        $isEveryone = (bool) $items;
    }
    /* Blocked in either direction means absent from your feed, including the Everyone scope, where
       nothing about following would otherwise have kept them out. */
    if (function_exists('rmt_without_blocked')) $items = rmt_without_blocked($items, $uid);
    if (function_exists('rmt_without_hidden')) $items = rmt_without_hidden($items, $uid, '', 'id', 'kind');
    // Named on the page, because a feed that mixes in a city's activity without saying which
    // cities reads as strangers appearing in a list you thought you had chosen.
    $cities = rmt_feed_followed_destinations($uid);
    $rails = rmt_feed_rails($uid);
    $engagement = rmt_feed_engagement($items, $uid);
    $threads = rmt_feed_comments($items);
    /* Ranked, not merely recent. A feed sorted purely by time treats a photograph from somebody
       who will be in Lisbon the same week as you exactly like a blog post about tourist taxes, and
       the only thing it knows about you is when you loaded the page. Every boost that moves a row
       also writes the line that says why it moved. */
    $items = rmt_feed_rank($items, $uid, $engagement);
    /* One line, one overlap, dismissible. The newest unread overlap notification and nothing else:
       the notifications list is the record, and this is a tap on the shoulder for the one thing
       that is worth interrupting a feed for. Dismissing it marks that notification read, so the
       feed and the notification list cannot disagree about whether it has been seen. */
    $overlapLine = q_one("SELECT n.id, u.username, p.display_name, p.avatar_url,
                                 d.name dest_name, d.slug dest_slug, t.date_from, t.date_to
                            FROM notifications n
                            JOIN users u ON u.id = n.actor_id AND u.status = 'active'
                       LEFT JOIN profiles p ON p.user_id = n.actor_id
                       LEFT JOIN trips t ON t.id = n.target_id
                       LEFT JOIN destinations d ON d.id = t.destination_id
                           WHERE n.user_id = ? AND n.type = ? AND n.read_at IS NULL
                        ORDER BY n.id DESC LIMIT 1", [$uid, RMT_MATCH_NOTIFY_TYPE]);
    /* The composer can say which city a post is about, defaulting to the next trip, so a question
       lands in that city's community instead of floating free. Names only, one query. */
    $composeDests = q_all('SELECT id, name, country FROM destinations ORDER BY name');
    $composeDest = (int) ($rails['next_trip']['destination_id'] ?? 0);
    /* While the network is young, a member's feed is mostly other people's quiet. The activity
       block puts what is actually happening at the top: in their next trip's city when they have
       one, otherwise anywhere. It steps aside once the feed has enough of its own. */
    $live = []; $liveTitle = 'Happening on RuinMyTrip'; $liveCity = null;
    if (count($items) < 15 || $isEveryone) {
        $live = rmt_live_activity($uid, 6, $composeDest ?: null);
        if ($composeDest && ($ld = dest_by_id($composeDest))) { $liveTitle = 'Happening in ' . $ld['name']; $liveCity = (string) $ld['slug']; }
    }
    view('feed', compact('items','me','isEveryone','scope','cities','rails','engagement','threads','overlapLine',
                         'composeDests','composeDest','live','liveTitle','liveCity'), [
        'title' => 'Your feed | RuinMyTrip',
        'description' => 'Latest trips, reviews, guides, collections and blog posts from travelers you follow.',
            'app_shell' => true,
    ]);
}

/** Public, no-login activity stream across the whole site -- what a logged-out visitor or a
 *  logged-in user with zero follows sees instead of an empty feed. */
function discover(array $a): void {
    $items = rmt_activity_items(null);
    $topTags = rmt_top_tags(14);
    /* The public front door for anybody who arrived without an account. It showed a stream and
       nothing to join, so the two things a stranger can actually act on -- the conversation and
       the rooms -- now sit on it. */
    $topTalk = rmt_posts_top(5);
    $communities = rmt_community_browse(4);
    view('discover', ['items'=>$items, 'me'=>current_user(), 'topTags'=>$topTags,
                      'topTalk'=>$topTalk, 'communities'=>$communities], [
        'title' => 'Discover | RuinMyTrip',
        'description' => 'The latest trips, reviews, guides, collections and blog posts from every traveler on RuinMyTrip.',
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Discover','url'=>url('discover')]],
    ]);
}

/** GET /tags — every topic in use on published content, biggest first. */
function tags_index(array $a): void {
    $tags = rmt_top_tags(100);
    view('tags_index', ['tags'=>$tags], [
        'title' => 'Topics | RuinMyTrip',
        'description' => 'Browse every topic travelers are tagging: budget travel, solo trips, scams to avoid, and more.',
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Topics','url'=>url('tags')]],
    ]);
}

/** GET /tag/{name} — published trips, reviews, guides and blog posts carrying one hashtag. */
function tag_show(array $a): void {
    $name = strtolower((string)$a['name']);
    $tag = q_one('SELECT * FROM tags WHERE name=?', [$name]);
    if (!$tag) not_found();
    $items = rmt_tag_items((int)$tag['id']);
    view('tag_show', ['tag'=>$tag, 'items'=>$items, 'me'=>current_user()], [
        'title' => '#'.$tag['name'].' | RuinMyTrip',
        'description' => 'Trips, reviews, guides and blog posts tagged #'.$tag['name'].' by real travelers.',
        'og_image' => rmt_card_url('tag', (string) $tag['name']),
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Topics','url'=>url('tags')],
                          ['name'=>'#'.$tag['name'],'url'=>url('tag/'.$tag['name'])]],
    ]);
}

/**
 * Structured data for a trip.
 *
 * TouristTrip when there are dates and a city, because that is what the page is: a journey to a
 * named place between two days. Article otherwise, for a trip written as a story after the fact.
 *
 * @return array<string,mixed>
 */
function rmt_trip_jsonld(array $t): array {
    $author = ['@type' => 'Person',
               'name' => (string) ($t['author']['display_name'] ?? $t['author']['username'] ?? '')];
    $from = trim((string) ($t['date_from'] ?? ''));
    $to   = trim((string) ($t['date_to'] ?? ''));

    if ($from === '' || $to === '' || empty($t['dest_name'])) {
        return ['@context' => 'https://schema.org', '@type' => 'Article',
                'headline' => (string) $t['title'],
                'datePublished' => (string) $t['created_at'], 'author' => $author];
    }

    $ld = [
        '@context' => 'https://schema.org',
        '@type' => 'TouristTrip',
        'name' => (string) $t['title'],
        'url' => abs_url('/trip/' . (int) $t['id'] . '/' . (string) $t['slug']),
        'startDate' => $from,
        'endDate' => $to,
        'author' => $author,
        'itinerary' => ['@type' => 'TouristDestination', 'name' => (string) $t['dest_name']]
            + (!empty($t['dest_slug']) ? ['url' => abs_url('/d/' . (string) $t['dest_slug'])] : []),
    ];
    $body = trim((string) ($t['body'] ?? ''));
    if ($body !== '') $ld['description'] = rmt_meta_description($body);
    if (trim((string) ($t['cover_url'] ?? '')) !== '') $ld['image'] = abs_url((string) $t['cover_url']);
    return $ld;
}

function trip_show(array $a): void {
    $t = q_one("SELECT t.*, d.name dest_name, d.slug dest_slug FROM trips t
                LEFT JOIN destinations d ON d.id=t.destination_id WHERE t.id=?", [(int)$a['id']]);
    if (!$t || $t['status']!=='published') not_found();
    /* Trips carry a visibility since plans became trips (migration 071), and this page predates
       that: a trip somebody marked "only you" was readable by anyone holding the link, because
       every trip used to be a public story. 404 rather than 403 on purpose -- a page that says
       "forbidden" confirms the trip exists, which is itself the thing being kept private. */
    if (!rmt_trip_visible_to($t, current_user())) not_found();
    $t['author'] = author((int)$t['user_id']);
    $photos = q_all('SELECT * FROM trip_photos WHERE trip_id=? ORDER BY sort,id', [(int)$t['id']]);
    $comments = q_all("SELECT c.*, u.username, p.avatar_url FROM comments c JOIN users u ON u.id=c.user_id
                       LEFT JOIN profiles p ON p.user_id=u.id
                       WHERE c.target_type='trip' AND c.target_id=? AND c.status='published' ORDER BY c.id", [(int)$t['id']]);
    $me = current_user();
    $likeCount = (int) q_one("SELECT COUNT(*) n FROM likes WHERE target_type='trip' AND target_id=?", [(int)$t['id']])['n'];
    $saveCount = (int) q_one("SELECT COUNT(*) n FROM saves WHERE target_type='trip' AND target_id=?", [(int)$t['id']])['n'];
    $liked = $me && q_one('SELECT 1 FROM likes WHERE user_id=? AND target_type=? AND target_id=?', [(int)$me['id'],'trip',(int)$t['id']]);
    $saved = $me && q_one('SELECT 1 FROM saves WHERE user_id=? AND target_type=? AND target_id=?', [(int)$me['id'],'trip',(int)$t['id']]);
    $tags = rmt_tags_for('trip', (int)$t['id']);
    /* The updates posted to this trip, and whether the reader is the person on it. A trip is the
       container the product is built around, so this page has to be somewhere you post while you
       are there, not a story written once. */
    $updates = rmt_posts_for_trip((int) $t['id']);
    $isOwner = $me && (int) $me['id'] === (int) $t['user_id'];
    /* A trip can be planned by more than one person now. "Owner" decides who may publish or delete
       it; "editor" decides who may add to it, which is what a person invited to help actually does. */
    $tripRole = rmt_trip_role($t, $me);
    $canEdit = rmt_trip_can_edit($t, $me);
    $members = rmt_trip_members((int) $t['id'], 'active');
    $invited = $isOwner ? rmt_trip_members((int) $t['id'], 'invited') : [];
    /* An invitation somebody can no longer accept is not offered.
       The POST already refuses it: a blocked person who presses the button gets a 403 and stays
       invited, which is the right outcome and the wrong experience. A button that looks live and
       silently does nothing is worse than no button, so the question disappears when a block
       stands between them and the trip's owner, and the page says why instead. */
    $myInvite = $me && q_one("SELECT 1 x FROM trip_members
                               WHERE trip_id = ? AND user_id = ? AND state = 'invited'",
                             [(int) $t['id'], (int) $me['id']]) ? true : false;
    $inviteBlocked = false;
    if ($myInvite && function_exists('rmt_is_blocked')
        && rmt_is_blocked((int) $me['id'], (int) $t['user_id'])) {
        $myInvite = false;
        $inviteBlocked = true;
    }
    $phase = rmt_trip_phase($t);
    /* Who else will be in that city on those days. This is the fact the page exists to carry: a
       trip with four other people on it is a reason to go, and it is the whole difference between
       a travel diary and a network. Same visibility clause as everywhere else, so a followers only
       trip shows only to a follower and a private one to nobody. */
    $alsoThere = rmt_trip_overlappers($t, $me);
    /* What they are actually doing there, which is the half of the question the site could not
       answer until now. Grouped by day in one place so the view stays a view. */
    $planActs = rmt_activities_for_trip((int) $t['id'], $me);
    $planDays = rmt_activities_by_day($planActs);
    /* The itinerary on a map, for the plans attached to a place whose coordinates we hold. The
       list below it is still the whole plan; this is the part that can honestly be drawn. */
    $tripMap = rmt_activity_map_points($planActs);

    /* The rest of what a trip page is for. A public trip is the page a stranger arrives on from a
       search or from a link somebody sent them, and until now it ended at the comments: no way to
       follow the person whose trip it is, nothing about the city, and nothing else to read. */
    $isFollowingAuthor = $me && (int) $me['id'] !== (int) $t['user_id']
        && (bool) q_one('SELECT 1 FROM follows WHERE follower_id = ? AND followee_id = ?',
                        [(int) $me['id'], (int) $t['user_id']]);

    $destGoing = 0;
    $related = [];
    $authorSaid = [];
    if (!empty($t['destination_id'])) {
        $destGoing = (int) (q_one("SELECT COUNT(*) n FROM trips
                                    WHERE destination_id = ? AND status = 'published'
                                      AND visibility = 'public' AND date_to IS NOT NULL AND date_to >= ?",
                                  [(int) $t['destination_id'], date('Y-m-d')])['n'] ?? 0);

        /* Other public trips to the same city, with something on them: a bare plan is a real page
           but not one worth sending a reader to. Newest first, and never this one. */
        $related = q_all("SELECT t2.id, t2.slug, t2.title, t2.body, t2.cover_url, t2.date_from, t2.date_to,
                                 u.username, p.avatar_url
                            FROM trips t2
                            JOIN users u ON u.id = t2.user_id AND u.status = 'active'
                       LEFT JOIN profiles p ON p.user_id = t2.user_id
                           WHERE t2.destination_id = ? AND t2.id <> ? AND t2.status = 'published'
                             AND t2.visibility = 'public'
                        ORDER BY t2.created_at DESC, t2.id DESC LIMIT 8",
                         [(int) $t['destination_id'], (int) $t['id']]);
        $related = array_values(array_filter($related,
            static fn(array $r) => trim((string) $r['body']) !== '' || trim((string) $r['cover_url']) !== ''));
        $related = array_slice($related, 0, 3);

        /* What this traveler wrote about this city afterwards. The review is the thing the trip
           was for, and the two were never linked to each other. */
        $authorSaid = q_all("SELECT r.* FROM reviews r
                              WHERE r.user_id = ? AND r.destination_id = ? AND r.status = 'published'
                           ORDER BY r.id DESC LIMIT 2",
                            [(int) $t['user_id'], (int) $t['destination_id']]);
    }
    view('trip_show', compact('tripMap','tripRole','canEdit','members','invited','myInvite','inviteBlocked',
                              't','photos','comments','likeCount','saveCount','liked','saved','tags',
                              'updates','isOwner','phase','alsoThere','isFollowingAuthor','destGoing',
                              'related','authorSaid','planDays'), [
        'title' => rmt_meta_title((string) $t['title']),
        'description' => rmt_meta_description((string) $t['body']),
        /* A trip with no cover used to share as an empty og:image, which is the same as no
           image at all in every app people paste trip links into. The generated card carries
           the city, the dates and who else is there, and only public trips have one. */
        'og_image' => trim((string) $t['cover_url']) !== '' ? abs_url((string) $t['cover_url'])
                      : (($t['visibility'] ?? 'public') === 'public' ? rmt_card_url('trip', (string) (int) $t['id']) : rmt_default_og_image()),
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>$t['dest_name']?:'Trips','url'=>$t['dest_slug']?url('d/'.$t['dest_slug']):url('explore')],['name'=>$t['title'],'url'=>url('trip/'.$t['id'])]],
        /* A trip is not an article. It is a journey to a named place between two dates, and
           schema.org has a type that says exactly that, which is what lets a result carry the city
           and the dates rather than a headline. Article stays the fallback for a trip written as a
           story with no dates on it. The dates are only ever the range the member published, never
           anything finer, and a trip that is not public is noindex anyway. */
        'jsonld' => jsonld(rmt_trip_jsonld($t)),
    ]);
}

function reviews_index(array $a): void {
    $me = current_user();
    $mine = input('mine') === '1';
    $cat  = input('category');
    $sort = input('sort') === 'helpful' ? 'helpful' : 'new';
    $reviewCities = $mine ? [] : q_all('SELECT id, slug, name, country FROM destinations ORDER BY name, country');
    $reviewCity = null;
    foreach ($reviewCities as $city) {
        if ($city['slug'] === ($_GET['city'] ?? '')) { $reviewCity = $city; break; }
    }
    $membersOnly = !$mine && ($_GET['source'] ?? '') === 'travelers';
    if (!in_array($cat, RMT_REVIEW_CATEGORIES, true)) $cat = '';

    if ($mine) {
        // A user's own reviews INCLUDING drafts — the only place drafts are listed.
        require_login();
        $reviews = q_all("SELECT r.*, d.name dest_name, d.slug dest_slug FROM reviews r
                          LEFT JOIN destinations d ON d.id=r.destination_id
                          WHERE r.user_id = ? AND r.status <> 'removed'
                          ORDER BY CASE r.status WHEN 'draft' THEN 0 ELSE 1 END, r.id DESC",
                         [(int)$me['id']]);
    } else {
        $sql = "SELECT r.*, d.name dest_name, d.slug dest_slug,
                  (SELECT COUNT(*) FROM review_votes rv WHERE rv.review_id=r.id AND rv.vote_type='useful') useful_count
                FROM reviews r LEFT JOIN destinations d ON d.id=r.destination_id
                WHERE r.status='published'";
        $args = [];
        if (in_array($cat, RMT_REVIEW_CATEGORIES, true)) { $sql .= ' AND r.subject_type = ?'; $args[] = $cat; }
        if ($reviewCity) {
            $sql .= ' AND (r.destination_id = ? OR EXISTS (SELECT 1 FROM places pl WHERE pl.id=r.place_id AND pl.destination_id=?))';
            $args[] = (int) $reviewCity['id'];
            $args[] = (int) $reviewCity['id'];
        }
        if ($membersOnly) {
            $sql .= ' AND EXISTS (SELECT 1 FROM users u WHERE u.id=r.user_id AND u.role <> ?)';
            $args[] = RMT_EDITORIAL_ROLE;
        }
        $sql .= $sort === 'helpful' ? ' ORDER BY useful_count DESC, r.id DESC LIMIT 50' : ' ORDER BY r.id DESC LIMIT 50';
        $reviews = q_all($sql, $args);
    }
    authors_fill($reviews);
    view('reviews_index', compact('reviews','mine','cat','sort','me','reviewCities','reviewCity','membersOnly'), [
        'title'=>$mine ? 'Your reviews | RuinMyTrip' : 'Travel Reviews by City, Hotel and Attraction | RuinMyTrip',
        'description'=>'Browse traveler reviews and clearly labeled editorial guides to destinations, hotels, restaurants and attractions. Share what you paid and what surprised you.',
        'breadcrumbs'=>[['name'=>'Home','url'=>url()],['name'=>'Reviews','url'=>url('reviews')]],
    ]);
}

function guides_index(array $a): void {
    $guides = q_all("SELECT g.*, d.name dest_name FROM guides g LEFT JOIN destinations d ON d.id=g.destination_id
                     WHERE g.status='published' ORDER BY g.id DESC");
    authors_fill($guides);
    view('guides_index', compact('guides'), [
        'title'=>'2026 travel guides: costs, tickets, tourist taxes and scams | RuinMyTrip',
        'description'=>'Practical 2026 city guides with current tourist taxes, ticket prices, transit fares and the friction that catches visitors off guard.',
        'breadcrumbs'=>[['name'=>'Home','url'=>url()],['name'=>'Guides','url'=>url('guides')]],
    ]);
}

function guide_show(array $a): void {
    // Merged into its city page (database/seo/merged_guides.json): one hop, to the text itself.
    if (rmt_merged_guide_target((string) $a['slug']) !== null) redirect_permanent(url('g/' . $a['slug']));
    $g = q_one("SELECT g.*, d.name dest_name, d.slug dest_slug FROM guides g
                LEFT JOIN destinations d ON d.id=g.destination_id WHERE g.slug=?", [$a['slug']]);
    if (!$g || $g['status']!=='published') not_found();
    $g['author'] = author((int)$g['user_id']);
    $me = current_user();
    $gid = (int) $g['id'];
    $comments = q_all("SELECT c.*, u.username, p.avatar_url FROM comments c JOIN users u ON u.id=c.user_id
                       LEFT JOIN profiles p ON p.user_id=u.id
                       WHERE c.target_type='guide' AND c.target_id=? AND c.status='published' ORDER BY c.id", [$gid]);
    $likeCount = (int) q_one("SELECT COUNT(*) n FROM likes WHERE target_type='guide' AND target_id=?", [$gid])['n'];
    $saveCount = (int) q_one("SELECT COUNT(*) n FROM saves WHERE target_type='guide' AND target_id=?", [$gid])['n'];
    $liked = $me && q_one('SELECT 1 FROM likes WHERE user_id=? AND target_type=? AND target_id=?', [(int)$me['id'],'guide',$gid]);
    $saved = $me && q_one('SELECT 1 FROM saves WHERE user_id=? AND target_type=? AND target_id=?', [(int)$me['id'],'guide',$gid]);
    $tags = rmt_tags_for('guide', $gid);
    // What this guide actually names, in its own destination. Computed from the text as
    // written rather than stored, so an edit changes the links immediately.
    $mentions = rmt_editorial_entities((int) ($g['destination_id'] ?? 0),
                                       (string) ($g['body'] ?? '') . ' ' . (string) ($g['summary'] ?? ''));

    /* The dated 2026 notes about this guide's own city (the same match the city page uses). A guide
       says what a ticket costs in a sentence; the note is where the price, the source and the date
       are, and before 2026-11-10 none of the 66 guides with such notes linked to one. */
    $guidePosts = !empty($g['dest_slug']) ? array_slice(rmt_blog_posts_for_destination((string) $g['dest_slug']), 0, 5) : [];

    $guidePlaces = [];
    if (!empty($g['destination_id']) && rmt_is_editorial($g)) {
        $mentioned = array_column($mentions['places'] ?? [], 'slug');
        foreach (rmt_city_reading_list((int) $g['destination_id']) as $place) {
            if (!in_array($place['slug'], $mentioned, true)) $guidePlaces[] = $place;
        }
    }
    view('guide_show', compact('guidePlaces','mentions','g','me','comments','likeCount','saveCount','liked','saved','tags','guidePosts'), [
        'title'=>rmt_meta_title(rmt_meta_test_title('/g/'.$g['slug']) ?? (string) $g['title']),
        'description'=>rmt_meta_test('/g/'.$g['slug']) ?? rmt_meta_description((string) $g['summary']),
        'og_image'=>abs_url($g['cover_url']),
        'breadcrumbs'=>[['name'=>'Home','url'=>url()],['name'=>'Guides','url'=>url('guides')],['name'=>$g['title'],'url'=>url('g/'.$g['slug'])]],
        // ISO dates, an author and the cover (crawl 2026-11-07: "2026-07-25 03:30:37", no author, no image).
        // No dateModified: updated_at moves on every editorial publish run, so it would claim edits that never happened.
        'jsonld'=>jsonld(['@context'=>'https://schema.org','@type'=>'Article','headline'=>$g['title'],
            'description'=>rmt_meta_description((string) $g['summary']),
            'datePublished'=>rmt_iso_datetime($g['created_at'] ?? null),
            'author'=>rmt_jsonld_author($g),
            'image'=>!empty($g['cover_url']) ? abs_url($g['cover_url']) : null,
            'mainEntityOfPage'=>url('g/'.$g['slug'])]),
    ]);
}

/**
 * Validate a submitted guide. Body is stored and rendered as plain text for traveler-authored
 * guides (see guide_show.php) -- only editorial/seed content is trusted with raw HTML -- so the
 * length floor is generous enough to require an actually useful guide, not a one-liner.
 * @return array{ok:bool, errors:string[], data:array<string,mixed>}
 */
function rmt_guide_validate(array $in): array {
    $errors = [];
    $title = trim((string) ($in['title'] ?? ''));
    $summary = trim((string) ($in['summary'] ?? ''));
    $body = (string) ($in['body'] ?? '');
    $dest = (int) ($in['destination_id'] ?? 0);
    $cover = trim((string) ($in['cover_url'] ?? ''));

    if (mb_strlen($title) < 5) $errors[] = 'Give your guide a title (5+ characters).';
    if (mb_strlen($title) > 140) $errors[] = 'That title is too long.';
    if (mb_strlen($summary) < 10) $errors[] = 'Add a one-line summary (10+ characters).';
    if (mb_strlen($summary) > 300) $errors[] = 'That summary is too long (300 characters max).';
    if (strlen($body) < 100) $errors[] = 'A guide needs real detail. Write at least 100 characters.';
    if (mb_strlen($body) > 20000) $errors[] = 'That guide is too long.';
    if ($cover !== '' && (!filter_var($cover, FILTER_VALIDATE_URL) || !preg_match('#^https://#i', $cover))) {
        $errors[] = 'Cover photo URL must be a full https:// web address.';
    }
    if ($dest > 0 && !dest_by_id($dest)) $errors[] = 'That destination does not exist.';

    return ['ok' => !$errors, 'errors' => $errors, 'data' => [
        'title' => $title, 'summary' => $summary, 'body' => $body,
        'destination_id' => $dest ?: null, 'cover_url' => $cover,
    ]];
}

/** Only the author may edit or delete a guide. Editorial guides are edited via the DB, not here. */
function rmt_guide_can_edit(array $g, ?array $user): bool {
    return $user !== null && (int) $g['user_id'] === (int) $user['id'];
}

function guide_new_form(array $a): void {
    require_login();
    view('guide_new', ['dests'=>all_dests(),'errors'=>[]], ['title'=>'Write a guide | RuinMyTrip','description'=>'Share a detailed, practical travel guide.']);
}

function guide_create(array $a): void {
    require_verified_email(); csrf_check(); $me = current_user();
    if (!rmt_submit_ok('guide_new', input('_submit'))) {
        flash('That guide was already submitted.'); redirect('/guides'); return;
    }
    if (!rmt_rate_ok('guide_create', (string)$me['id'], 10, 3600)) {
        view('guide_new', ['dests'=>all_dests(),'errors'=>['You are posting very fast. Try again later.']],
             ['title'=>'Write a guide | RuinMyTrip']); return;
    }
    $v = rmt_guide_validate($_POST);
    if (!$v['ok']) {
        view('guide_new', ['dests'=>all_dests(),'errors'=>$v['errors']], ['title'=>'Write a guide | RuinMyTrip']); return;
    }
    $d = $v['data'];
    $dest = $d['destination_id'] ? dest_by_id($d['destination_id']) : null;
    $cover = $d['cover_url'] ?: ($dest['hero_url'] ?? '');
    $slug = rmt_guide_unique_slug($d['title']);
    q_run("INSERT INTO guides (user_id,destination_id,slug,title,summary,body,cover_url,premium,status,created_at)
           VALUES (?,?,?,?,?,?,?,0,'published',?)",
        [(int)$me['id'], $d['destination_id'], $slug, $d['title'], $d['summary'], $d['body'], $cover, date('Y-m-d H:i:s')]);
    $gid = (int) q_one('SELECT id FROM guides WHERE slug=?', [$slug])['id'];
    rmt_sync_tags('guide', $gid, $d['title'], $d['summary'], $d['body']);
    rmt_notify_mentions('guide', $gid, (int)$me['id'], [], $d['title'], $d['summary'], $d['body']);
    flash('Guide published.');
    rmt_seo_announce('/g/'.$slug);
    redirect('/g/'.$slug);
}

/** A unique slug, appending -2/-3/... on collision. Guides (unlike trips/reviews) look up by slug alone. */
function rmt_guide_unique_slug(string $title, int $excludeId = 0): string {
    $base = slugify($title) ?: 'guide';
    $slug = $base; $n = 1;
    while (true) {
        $row = q_one('SELECT id FROM guides WHERE slug=?', [$slug]);
        if (!$row || (int)$row['id'] === $excludeId) return $slug;
        $n++; $slug = $base.'-'.$n;
    }
}

function guide_edit_form(array $a): void {
    require_login();
    $g = q_one('SELECT * FROM guides WHERE id=?', [(int)$a['id']]);
    if (!$g) not_found();
    if (!rmt_guide_can_edit($g, current_user())) { forbidden('That is not your guide.'); }
    view('guide_edit', ['g'=>$g, 'dests'=>all_dests(), 'errors'=>[]], ['title'=>'Edit guide | RuinMyTrip']);
}

function guide_edit_submit(array $a): void {
    require_login(); csrf_check();
    $g = q_one('SELECT * FROM guides WHERE id=?', [(int)$a['id']]);
    if (!$g) not_found();
    if (!rmt_guide_can_edit($g, current_user())) { forbidden('That is not your guide.'); }

    $v = rmt_guide_validate($_POST);
    if (!$v['ok']) {
        view('guide_edit', ['g'=>array_merge($g, $_POST), 'dests'=>all_dests(), 'errors'=>$v['errors']],
             ['title'=>'Edit guide | RuinMyTrip']); return;
    }
    $d = $v['data'];
    $dest = $d['destination_id'] ? dest_by_id($d['destination_id']) : null;
    $cover = $d['cover_url'] ?: ($dest['hero_url'] ?? $g['cover_url']);
    $slug = rmt_guide_unique_slug($d['title'], (int)$g['id']);
    db()->prepare("UPDATE guides SET destination_id=?, title=?, slug=?, summary=?, body=?, cover_url=?, updated_at=? WHERE id=?")
        ->execute([$d['destination_id'], $d['title'], $slug, $d['summary'], $d['body'], $cover,
                   date('Y-m-d H:i:s'), (int)$g['id']]);
    rmt_sync_tags('guide', (int)$g['id'], $d['title'], $d['summary'], $d['body']);
    rmt_notify_mentions('guide', (int)$g['id'], (int)current_user()['id'], [], $d['title'], $d['summary'], $d['body']);
    flash('Guide updated.');
    redirect('/g/'.$slug);
}

/** POST /guide/{id}/delete — soft delete. Rows are never destroyed. */
function guide_delete(array $a): void {
    require_login(); csrf_check();
    $g = q_one('SELECT * FROM guides WHERE id=?', [(int)$a['id']]);
    if (!$g) not_found();
    if (!rmt_guide_can_edit($g, current_user())) { forbidden('That is not your guide.'); }
    db()->prepare("UPDATE guides SET status='removed', updated_at=? WHERE id=?")
        ->execute([date('Y-m-d H:i:s'), (int)$g['id']]);
    flash('Guide deleted.');
    redirect('/u/'.current_user()['username']);
}

/* ---------- blog ---------- */
const RMT_BLOG_CATEGORIES = ['stories', 'tips', 'safety', 'budget', 'gear', 'news'];

/**
 * Canonical for the blog index.
 *
 * Page 2 and later of the unfiltered index name themselves. They used to name page 1, which told
 * a crawler that the only pages linking to the older articles were copies of the first page
 * (measured 2026-11-10: 108 articles, 50 a page, pages 2 and 3 both canonical to /blog).
 * Page 1 and every category view keep /blog exactly as before, so nothing else changes.
 */
function rmt_blog_index_canonical(int $page, string $cat): string {
    $filtered = in_array($cat, RMT_BLOG_CATEGORIES, true);
    return ($page > 1 && !$filtered) ? url('blog?page=' . $page) : url('blog');
}

function blog_index(array $a): void {
    $cat = input('category');
    $sql = "SELECT p.* FROM blog_posts p WHERE p.status='published'";
    $args = [];
    if (in_array($cat, RMT_BLOG_CATEGORIES, true)) { $sql .= ' AND p.category = ?'; $args[] = $cat; }
    $per = 50;
    $page = max(1, (int) input('page'));
    $total = (int) (q_one(str_replace('SELECT p.*', 'SELECT COUNT(*) c', $sql), $args)['c'] ?? 0);
    $pages = max(1, (int) ceil($total / $per));
    if ($page > $pages) not_found();
    $sql .= ' ORDER BY p.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per);
    $posts = q_all($sql, $args);
    authors_fill($posts);
    $qs = in_array($cat, RMT_BLOG_CATEGORIES, true) ? 'category=' . $cat . '&' : '';
    view('blog_index', ['posts'=>$posts,'cat'=>(string)$cat,'page'=>$page,'pages'=>$pages,'qs'=>$qs], [
        'title'=>'2026 travel notes: tourist taxes, ticket prices and rules | RuinMyTrip',
        'description'=>'Current 2026 tourist taxes, ticket prices, access fees and travel rules, plus stories from travelers who actually went.',
        'canonical'=>rmt_blog_index_canonical($page, (string) $cat),
        'breadcrumbs'=>[['name'=>'Home','url'=>url()],['name'=>'Blog','url'=>url('blog')]],
    ]);
}

function blog_show(array $a): void {
    // Merged into a place or city page (database/seo/merged_notes.json): one hop, to the text itself.
    if (($to = rmt_merged_note_target((string) $a['slug'])) !== null) redirect_permanent(url(ltrim($to, '/')) . '#' . $a['slug']);
    $p = q_one("SELECT * FROM blog_posts WHERE slug=?", [$a['slug']]);
    if (!$p || $p['status']!=='published') not_found();
    $p['author'] = author((int)$p['user_id']);
    $me = current_user();
    $pid = (int) $p['id'];
    $comments = q_all("SELECT c.*, u.username, p2.avatar_url FROM comments c JOIN users u ON u.id=c.user_id
                       LEFT JOIN profiles p2 ON p2.user_id=u.id
                       WHERE c.target_type='blog_post' AND c.target_id=? AND c.status='published' ORDER BY c.id", [$pid]);
    $likeCount = (int) q_one("SELECT COUNT(*) n FROM likes WHERE target_type='blog_post' AND target_id=?", [$pid])['n'];
    $saveCount = (int) q_one("SELECT COUNT(*) n FROM saves WHERE target_type='blog_post' AND target_id=?", [$pid])['n'];
    $liked = $me && q_one('SELECT 1 FROM likes WHERE user_id=? AND target_type=? AND target_id=?', [(int)$me['id'],'blog_post',$pid]);
    $saved = $me && q_one('SELECT 1 FROM saves WHERE user_id=? AND target_type=? AND target_id=?', [(int)$me['id'],'blog_post',$pid]);
    $tags = rmt_tags_for('blog_post', $pid);
    $isEd = rmt_is_editorial($p);
    $ld = ['@context'=>'https://schema.org','@type'=>'Article','headline'=>$p['title'],
           'description'=>$p['summary'],'datePublished'=>rmt_iso_datetime($p['created_at'] ?? null),
           'image'=>!empty($p['cover_url']) ? abs_url($p['cover_url']) : null,
           'url'=>url('blog/'.$p['slug'])];
    if ($isEd) $ld['author'] = ['@type'=>'Organization','name'=>rmt_editorial_name()];
    $askDests = all_dests();
    /* Which city this post is about. There is no column for it: the publisher appends a link to the
       destination page, so the post already says which city, and reading it back is better than
       adding a column that would then need backfilling for 143 posts. */
    $blogDest = null;
    if (preg_match('#/d/([a-z0-9\-]+)#', (string) ($p['body'] ?? ''), $bm)) {
        $blogDest = q_one('SELECT id, slug, name, country FROM destinations WHERE slug = ?', [$bm[1]]);
    }
    /* Where to read on: the city's own guide, the other 2026 notes about the same city, and the
       travel buddies page for the country. A reader who came for one ticket price is usually
       planning the whole trip, and before this the only way on from a post was "Back to blog". */
    $blogMore = ['posts' => [], 'guide' => null, 'buddies' => null];
    /* A roundup that links many cities (the tourist tax table) is about none of them in particular. */
    $blogCities = preg_match_all('#/d/([a-z0-9\-]+)#', (string) ($p['body'] ?? ''), $bmAll) ? count(array_unique($bmAll[1])) : 0;
    if ($blogDest && $blogCities <= 2) {
        $blogMore['posts'] = array_values(array_filter(rmt_blog_posts_for_destination((string) $blogDest['slug']),
            static fn(array $r) => $r['slug'] !== $p['slug']));
        $blogMore['guide'] = q_one("SELECT g.slug, g.title FROM guides g JOIN users u ON u.id = g.user_id
                                     WHERE g.destination_id = ? AND g.status = 'published' AND g.premium = 0 AND u.role = ?
                                     ORDER BY g.id LIMIT 1", [(int) $blogDest['id'], RMT_EDITORIAL_ROLE]);
        if ($isEd && $blogCities === 1 && rmt_blog_topic((string) $p['slug']) === 'tax') {
            $blogMore['places'] = rmt_city_reading_list((int) $blogDest['id']);
        }
        $blogMore['buddies'] = rmt_buddy_landing_for_dest((string) $blogDest['slug'], (string) $blogDest['country']);
    }
    /* Notes of the same kind from other cities, never one the city block above already lists. */
    $blogRelated = rmt_blog_related((string) $p['slug'],
        array_column(array_slice($blogMore['posts'], 0, 4), 'slug'));
    view('blog_show', compact('p','me','comments','likeCount','saveCount','liked','saved','tags','askDests','blogDest','blogMore','blogRelated'), [
        'title' => (rmt_meta_test_title('/blog/'.$p['slug']) ?? $p['title'].' | RuinMyTrip'),
        'description' => rmt_meta_test('/blog/'.$p['slug']) ?? $p['summary'],
        'og_image' => $p['cover_url'] ? abs_url($p['cover_url']) : rmt_default_og_image(),
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Blog','url'=>url('blog')],['name'=>$p['title'],'url'=>url('blog/'.$p['slug'])]],
        'jsonld' => jsonld($ld),
    ]);
}

/** @return array{ok:bool, errors:string[], data:array<string,mixed>} */
function rmt_blog_validate(array $in): array {
    $errors = [];
    $title = trim((string) ($in['title'] ?? ''));
    $summary = trim((string) ($in['summary'] ?? ''));
    $body = (string) ($in['body'] ?? '');
    $category = (string) ($in['category'] ?? '');
    $cover = trim((string) ($in['cover_url'] ?? ''));

    if (mb_strlen($title) < 5) $errors[] = 'Give your post a title (5+ characters).';
    if (mb_strlen($title) > 140) $errors[] = 'That title is too long.';
    if (mb_strlen($summary) < 10) $errors[] = 'Add a one-line summary (10+ characters).';
    if (mb_strlen($summary) > 300) $errors[] = 'That summary is too long (300 characters max).';
    if (strlen($body) < 200) $errors[] = 'A blog post needs real substance. Write at least 200 characters.';
    if (mb_strlen($body) > 20000) $errors[] = 'That post is too long.';
    if (!in_array($category, RMT_BLOG_CATEGORIES, true)) $errors[] = 'Choose a category.';
    if ($cover !== '' && (!filter_var($cover, FILTER_VALIDATE_URL) || !preg_match('#^https://#i', $cover))) {
        $errors[] = 'Cover photo URL must be a full https:// web address.';
    }

    return ['ok' => !$errors, 'errors' => $errors, 'data' => [
        'title' => $title, 'summary' => $summary, 'body' => $body,
        'category' => $category, 'cover_url' => $cover,
    ]];
}

/** Only the author may edit or delete a post. */
function rmt_blog_can_edit(array $p, ?array $user): bool {
    return $user !== null && (int) $p['user_id'] === (int) $user['id'];
}

/** A unique slug, appending -2/-3/... on collision. Blog posts, like guides, look up by slug alone. */
function rmt_blog_unique_slug(string $title, int $excludeId = 0): string {
    $base = slugify($title) ?: 'post';
    $slug = $base; $n = 1;
    while (true) {
        $row = q_one('SELECT id FROM blog_posts WHERE slug=?', [$slug]);
        if (!$row || (int)$row['id'] === $excludeId) return $slug;
        $n++; $slug = $base.'-'.$n;
    }
}

function blog_new_form(array $a): void {
    require_login();
    view('blog_new', ['errors'=>[]], ['title'=>'Write a blog post | RuinMyTrip','description'=>'Share a travel story, tip, or safety note with the RuinMyTrip community.']);
}

function blog_create(array $a): void {
    require_verified_email(); csrf_check(); $me = current_user();
    if (!rmt_submit_ok('blog_new', input('_submit'))) {
        flash('That post was already submitted.'); redirect('/blog'); return;
    }
    if (!rmt_rate_ok('blog_create', (string)$me['id'], 10, 3600)) {
        view('blog_new', ['errors'=>['You are posting very fast. Try again later.']],
             ['title'=>'Write a blog post | RuinMyTrip']); return;
    }
    $v = rmt_blog_validate($_POST);
    if (!$v['ok']) {
        view('blog_new', ['errors'=>$v['errors']], ['title'=>'Write a blog post | RuinMyTrip']); return;
    }
    $d = $v['data'];
    $slug = rmt_blog_unique_slug($d['title']);
    q_run("INSERT INTO blog_posts (user_id,slug,title,summary,body,cover_url,category,status,created_at)
           VALUES (?,?,?,?,?,?,?,'published',?)",
        [(int)$me['id'], $slug, $d['title'], $d['summary'], $d['body'], $d['cover_url'], $d['category'], date('Y-m-d H:i:s')]);
    $pid = (int) q_one('SELECT id FROM blog_posts WHERE slug=?', [$slug])['id'];
    rmt_sync_tags('blog_post', $pid, $d['title'], $d['summary'], $d['body']);
    rmt_notify_mentions('blog_post', $pid, (int)$me['id'], [], $d['title'], $d['summary'], $d['body']);
    flash('Post published.');
    redirect('/blog/'.$slug);
}

function blog_edit_form(array $a): void {
    require_login();
    $p = q_one('SELECT * FROM blog_posts WHERE id=?', [(int)$a['id']]);
    if (!$p) not_found();
    if (!rmt_blog_can_edit($p, current_user())) { forbidden('That is not your post.'); }
    view('blog_edit', ['p'=>$p, 'errors'=>[]], ['title'=>'Edit post | RuinMyTrip']);
}

function blog_edit_submit(array $a): void {
    require_login(); csrf_check();
    $p = q_one('SELECT * FROM blog_posts WHERE id=?', [(int)$a['id']]);
    if (!$p) not_found();
    if (!rmt_blog_can_edit($p, current_user())) { forbidden('That is not your post.'); }

    $v = rmt_blog_validate($_POST);
    if (!$v['ok']) {
        view('blog_edit', ['p'=>array_merge($p, $_POST), 'errors'=>$v['errors']],
             ['title'=>'Edit post | RuinMyTrip']); return;
    }
    $d = $v['data'];
    $slug = rmt_blog_unique_slug($d['title'], (int)$p['id']);
    db()->prepare("UPDATE blog_posts SET title=?, slug=?, summary=?, body=?, cover_url=?, category=?, updated_at=? WHERE id=?")
        ->execute([$d['title'], $slug, $d['summary'], $d['body'], $d['cover_url'], $d['category'],
                   date('Y-m-d H:i:s'), (int)$p['id']]);
    rmt_sync_tags('blog_post', (int)$p['id'], $d['title'], $d['summary'], $d['body']);
    rmt_notify_mentions('blog_post', (int)$p['id'], (int)current_user()['id'], [], $d['title'], $d['summary'], $d['body']);
    flash('Post updated.');
    redirect('/blog/'.$slug);
}

/** POST /blog/{id}/delete — soft delete. Rows are never destroyed. */
function blog_delete(array $a): void {
    require_login(); csrf_check();
    $p = q_one('SELECT * FROM blog_posts WHERE id=?', [(int)$a['id']]);
    if (!$p) not_found();
    if (!rmt_blog_can_edit($p, current_user())) { forbidden('That is not your post.'); }
    db()->prepare("UPDATE blog_posts SET status='removed', updated_at=? WHERE id=?")
        ->execute([date('Y-m-d H:i:s'), (int)$p['id']]);
    flash('Post deleted.');
    redirect('/u/'.current_user()['username']);
}

/* ---------- collections ---------- */

function collections_index(array $a): void {
    $collections = q_all("SELECT c.*,
                            (SELECT COUNT(*) FROM collection_items ci WHERE ci.collection_id=c.id) item_count
                           FROM collections c WHERE c.status='published' ORDER BY c.id DESC LIMIT 50");
    authors_fill($collections);

    // Your own lists, drafts included. Without this a list you had not published yet was reachable
    // only from a URL you no longer had -- you could make one, leave, and never find it again.
    $me = current_user();
    $mine = $me ? q_all("SELECT c.*,
                           (SELECT COUNT(*) FROM collection_items ci WHERE ci.collection_id=c.id) item_count
                          FROM collections c
                         WHERE c.user_id = ? AND c.status <> 'deleted'
                         ORDER BY c.updated_at DESC, c.id DESC LIMIT 24", [(int) $me['id']]) : [];

    view('collections_index', ['collections'=>$collections, 'mine'=>$mine], [
        'title' => 'Collections | RuinMyTrip',
        'description' => 'Traveler-curated lists of destinations, with the honest reasoning behind each pick.',
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Collections','url'=>url('collections')]],
    ]);
}

function collection_show(array $a): void {
    $c = q_one("SELECT * FROM collections WHERE slug=?", [$a['slug']]);
    if (!$c || $c['status']!=='published') not_found();
    $c['author'] = author((int)$c['user_id']);
    $me = current_user();
    $cid = (int) $c['id'];
    // LEFT JOINs, and a row is one kind or the other: the inner join here silently dropped every
    // place from a list the moment lists could hold places.
    $items = q_all("SELECT ci.*, d.slug dest_slug, d.name dest_name, d.country dest_country, d.hero_url dest_hero,
                           pl.slug place_slug, pl.name place_name, pl.type place_type, pl.neighborhood place_area,
                           pd.slug place_dest_slug, pd.name place_dest_name
                    FROM collection_items ci
                    LEFT JOIN destinations d ON d.id = ci.destination_id
                    LEFT JOIN places pl ON pl.id = ci.place_id AND pl.status = 'active'
                    LEFT JOIN destinations pd ON pd.id = pl.destination_id
                    WHERE ci.collection_id = ?
                    ORDER BY ci.pinned DESC, ci.sort, ci.id", [$cid]);
    // Who put each thing here. On a personal list this is always the owner and the view says
    // nothing; in a community it is the difference between a room and a shelf.
    $contributors = authors_by_ids(array_column($items, 'added_by'));
    foreach ($items as &$__it) $__it['contributor'] = $contributors[(int) $__it['added_by']] ?? null;
    unset($__it);
    // A place that was removed from the site leaves an item pointing at nothing. Dropping it on
    // read is better than rendering a blank card, and better than deleting somebody's list item
    // behind their back.
    $items = array_values(array_filter($items, static fn(array $i) =>
        ($i['destination_id'] !== null && $i['dest_slug'] !== null) ||
        ($i['place_id'] !== null && $i['place_slug'] !== null)));
    $comments = q_all("SELECT cm.*, u.username, p2.avatar_url FROM comments cm JOIN users u ON u.id=cm.user_id
                       LEFT JOIN profiles p2 ON p2.user_id=u.id
                       WHERE cm.target_type='collection' AND cm.target_id=? AND cm.status='published' ORDER BY cm.id", [$cid]);
    $likeCount = (int) q_one("SELECT COUNT(*) n FROM likes WHERE target_type='collection' AND target_id=?", [$cid])['n'];
    $saveCount = (int) q_one("SELECT COUNT(*) n FROM saves WHERE target_type='collection' AND target_id=?", [$cid])['n'];
    $liked = $me && q_one('SELECT 1 FROM likes WHERE user_id=? AND target_type=? AND target_id=?', [(int)$me['id'],'collection',$cid]);
    $saved = $me && q_one('SELECT 1 FROM saves WHERE user_id=? AND target_type=? AND target_id=?', [(int)$me['id'],'collection',$cid]);
    $canEdit = rmt_collection_can_edit($c, $me);
    $tags = rmt_tags_for('collection', $cid);
    $isCommunity  = rmt_is_community($c);
    $members      = $isCommunity ? rmt_community_members($cid) : [];
    $memberCount  = $isCommunity ? count($members) : 1;
    $myRole       = $isCommunity ? rmt_community_role($cid, $me ? (int) $me['id'] : null) : null;
    $canAdd       = rmt_community_can_add($c, $me);
    // The token rides in the URL so an invite link lands on the community itself, showing what is
    // inside before asking anyone to commit to joining it.
    $inviteToken  = trim((string) ($_GET['invite'] ?? '')) ?: null;
    $joinState    = $isCommunity ? rmt_community_join_state($c, $me, $inviteToken) : 'not_a_community';
    $invite       = ($isCommunity && $canEdit) ? rmt_community_invite($cid) : null;
    // The room's conversation. A community whose only content is a list of places is a shelf.
    $talk         = $isCommunity ? rmt_posts_recent(15, null, $cid) : [];
    view('collection_show', compact('c','me','items','comments','likeCount','saveCount','liked','saved','canEdit','tags',
                                    'isCommunity','members','memberCount','myRole','canAdd','joinState','invite','inviteToken','talk'), [
        'robots' => rmt_robots_for(rmt_indexable('list', $c + ['item_count' => count($items),
                                                               'member_count' => $memberCount])),
        'title' => $c['title'].' | RuinMyTrip Collections',
        'description' => $c['summary'] ?: ('A curated destination list on RuinMyTrip: '.$c['title']),
        'og_image' => $isCommunity ? rmt_card_url('c', (string) $c['slug'])
                                   : ($items ? abs_url($items[0]['dest_hero']) : rmt_default_og_image()),
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Collections','url'=>url('collections')],['name'=>$c['title'],'url'=>url('c/'.$c['slug'])]],
        'jsonld' => jsonld(['@context'=>'https://schema.org','@type'=>'ItemList','name'=>$c['title'],
            'description'=>$c['summary'],
            'itemListElement'=>array_map(fn($it,$i)=>['@type'=>'ListItem','position'=>$i+1,'name'=>$it['dest_name'],'url'=>url('d/'.$it['dest_slug'])], $items, array_keys($items))]),
    ]);
}

/** @return array{ok:bool, errors:string[], data:array<string,mixed>} */
function rmt_collection_validate(array $in): array {
    $errors = [];
    $title = trim((string) ($in['title'] ?? ''));
    $summary = trim((string) ($in['summary'] ?? ''));
    if (mb_strlen($title) < 5) $errors[] = 'Give your collection a title (5+ characters).';
    if (mb_strlen($title) > 140) $errors[] = 'That title is too long.';
    if (mb_strlen($summary) > 500) $errors[] = 'That summary is too long (500 characters max).';
    return ['ok' => !$errors, 'errors' => $errors, 'data' => ['title' => $title, 'summary' => $summary]];
}

/** Only the author may edit or delete a collection. */
function rmt_collection_can_edit(array $c, ?array $user): bool {
    return $user !== null && (int) $c['user_id'] === (int) $user['id'];
}

/** A unique slug, appending -2/-3/... on collision. */
function rmt_collection_unique_slug(string $title, int $excludeId = 0): string {
    $base = slugify($title) ?: 'collection';
    $slug = $base; $n = 1;
    while (true) {
        $row = q_one('SELECT id FROM collections WHERE slug=?', [$slug]);
        if (!$row || (int)$row['id'] === $excludeId) return $slug;
        $n++; $slug = $base.'-'.$n;
    }
}

function collection_new_form(array $a): void {
    require_login();
    view('collection_new', ['errors'=>[]], ['title'=>'Start a collection | RuinMyTrip','description'=>'Curate a list of destinations for other travelers.']);
}

function collection_create(array $a): void {
    require_verified_email(); csrf_check(); $me = current_user();
    if (!rmt_submit_ok('collection_new', input('_submit'))) {
        flash('That list was already created.'); redirect('/collections'); return;
    }
    if (!rmt_rate_ok('collection_create', (string)$me['id'], 10, 3600)) {
        view('collection_new', ['errors'=>['You are creating collections very fast. Try again later.']],
             ['title'=>'Start a collection | RuinMyTrip']); return;
    }
    $v = rmt_collection_validate($_POST);
    if (!$v['ok']) {
        view('collection_new', ['errors'=>$v['errors']], ['title'=>'Start a collection | RuinMyTrip']); return;
    }
    $d = $v['data'];
    $slug = rmt_collection_unique_slug($d['title']);
    q_run("INSERT INTO collections (user_id,slug,title,summary,status,created_at) VALUES (?,?,?,?,'published',?)",
        [(int)$me['id'], $slug, $d['title'], $d['summary'], date('Y-m-d H:i:s')]);
    $cid = (int) q_one('SELECT id FROM collections WHERE slug=?', [$slug])['id'];
    rmt_sync_tags('collection', $cid, $d['title'], $d['summary']);
    flash('List created. Add the places and cities that belong on it.');
    redirect('/collection/'.$cid.'/edit');
}

function collection_edit_form(array $a): void {
    require_login();
    $c = q_one('SELECT * FROM collections WHERE id=?', [(int)$a['id']]);
    if (!$c) not_found();
    if (!rmt_collection_can_edit($c, current_user())) { forbidden('That is not your collection.'); }
    // LEFT JOINs for the same reason as the public page: an inner join on destinations hides every
    // place the moment a list can hold one, and the owner would be looking at an editor that had
    // quietly lost half their list.
    $items = q_all("SELECT ci.*, d.name dest_name, d.country dest_country,
                           pl.name place_name, pl.slug place_slug, pl.type place_type,
                           pd.name place_dest_name
                      FROM collection_items ci
                      LEFT JOIN destinations d ON d.id = ci.destination_id
                      LEFT JOIN places pl ON pl.id = ci.place_id
                      LEFT JOIN destinations pd ON pd.id = pl.destination_id
                     WHERE ci.collection_id = ? ORDER BY ci.sort, ci.id", [(int)$c['id']]);
    $usedIds = array_values(array_filter(array_column($items, 'destination_id'), static fn($v) => $v !== null));
    $available = $usedIds
        ? q_all('SELECT id,name,country FROM destinations WHERE id NOT IN ('.implode(',', array_fill(0, count($usedIds), '?')).') ORDER BY name', $usedIds)
        : all_dests();
    view('collection_edit', ['c'=>$c, 'items'=>$items, 'available'=>$available, 'errors'=>[]], ['title'=>'Edit collection | RuinMyTrip']);
}

function collection_edit_submit(array $a): void {
    require_login(); csrf_check();
    $c = q_one('SELECT * FROM collections WHERE id=?', [(int)$a['id']]);
    if (!$c) not_found();
    if (!rmt_collection_can_edit($c, current_user())) { forbidden('That is not your collection.'); }

    $v = rmt_collection_validate($_POST);
    if (!$v['ok']) {
        $items = q_all('SELECT ci.*, d.name dest_name, d.country dest_country FROM collection_items ci
                        JOIN destinations d ON d.id=ci.destination_id WHERE ci.collection_id=? ORDER BY ci.sort, ci.id', [(int)$c['id']]);
        view('collection_edit', ['c'=>array_merge($c, $_POST), 'items'=>$items, 'available'=>[], 'errors'=>$v['errors']],
             ['title'=>'Edit collection | RuinMyTrip']); return;
    }
    $d = $v['data'];
    $slug = rmt_collection_unique_slug($d['title'], (int)$c['id']);
    // The two decisions that turn a list into a community, and they are separate on purpose.
    $policy = (string) input('join_policy');
    if (!in_array($policy, RMT_JOIN_POLICIES, true)) $policy = (string) $c['join_policy'];
    $canAdd = input('members_can_add') ? 1 : 0;
    db()->prepare("UPDATE collections SET title=?, slug=?, summary=?, join_policy=?, members_can_add=?, updated_at=? WHERE id=?")
        ->execute([$d['title'], $slug, $d['summary'], $policy, $canAdd, date('Y-m-d H:i:s'), (int)$c['id']]);
    rmt_sync_tags('collection', (int)$c['id'], $d['title'], $d['summary']);
    flash('Collection updated.');
    redirect('/collection/'.(int)$c['id'].'/edit');
}

/** POST /collection/{id}/delete — soft delete. Items rows are left in place; the show page 404s
 *  once status is no longer 'published', same as every other content type here. */
function collection_delete(array $a): void {
    require_login(); csrf_check();
    $c = q_one('SELECT * FROM collections WHERE id=?', [(int)$a['id']]);
    if (!$c) not_found();
    if (!rmt_collection_can_edit($c, current_user())) { forbidden('That is not your collection.'); }
    db()->prepare("UPDATE collections SET status='removed', updated_at=? WHERE id=?")
        ->execute([date('Y-m-d H:i:s'), (int)$c['id']]);
    flash('Collection deleted.');
    redirect('/u/'.current_user()['username']);
}

/** POST /collection/{id}/items — owner-only, adds one destination (+ optional note) to the list. */
function collection_item_add(array $a): void {
    require_login(); csrf_check();
    // The list is named in the URL when editing a list, and chosen from a select when adding from
    // a place page. Same permission check either way -- which is the reason this is one function
    // and not two.
    $listId = (int) ($a['id'] ?? 0) ?: (int) input('list_id');
    $c = q_one('SELECT * FROM collections WHERE id=?', [$listId]);
    if (!$c) not_found();
    // Was owner-only, and stays owner-only for a personal list. A community widens it to members
    // the founder has handed the pen to, which is the whole difference between a list and a place
    // people contribute to.
    if (!rmt_community_can_add($c, current_user())) { forbidden('You cannot add to that collection.'); }

    // A list item is a city or a venue, exactly one. The database says the same thing with a
    // check constraint; this is the readable half of that rule.
    $did = (int) input('destination_id');
    $pid = (int) input('place_id');
    $note = trim((string) input('note'));
    $back = rmt_safe_return_path((string) input('return')) ?: '/collection/'.(int)$c['id'].'/edit';
    if (mb_strlen($note) > 500) {
        flash('That note is too long (500 characters max).'); redirect($back); return;
    }
    if (($did > 0) === ($pid > 0)) redirect($back);          // neither, or both
    if ($did > 0 && !dest_by_id($did)) redirect($back);
    if ($pid > 0 && !q_one("SELECT 1 FROM places WHERE id = ? AND status = 'active'", [$pid])) redirect($back);

    $count = (int) (q_one('SELECT COUNT(*) n FROM collection_items WHERE collection_id=?', [(int)$c['id']])['n'] ?? 0);
    if ($count >= 50) {
        flash('A list can hold at most 50 items.'); redirect($back); return;
    }
    $nextSort = (int) (q_one('SELECT COALESCE(MAX(sort),-1) n FROM collection_items WHERE collection_id=?', [(int)$c['id']])['n'] ?? -1) + 1;
    try {
        q_run('INSERT INTO collection_items (collection_id,destination_id,place_id,note,sort,added_by) VALUES (?,?,?,?,?,?)',
            [(int)$c['id'], $did > 0 ? $did : null, $pid > 0 ? $pid : null, $note !== '' ? $note : null, $nextSort,
             (int) current_user()['id']]);
        flash($pid > 0 ? 'Added to your list.' : 'Added.');
    } catch (\PDOException $e) {
        // The unique index means it is already in the list, which is not an error worth a 500.
        if ($e->getCode() !== '23505' && $e->getCode() !== '23000') throw $e;
        flash('That is already on the list.');
    }
    redirect(rmt_community_can_manage($c, current_user()) ? '/collection/'.(int)$c['id'].'/edit' : '/c/'.$c['slug']);
}

/** POST /collection/{id}/items/{item_id}/delete — owner-only. */
function collection_item_remove(array $a): void {
    require_login(); csrf_check();
    $c = q_one('SELECT * FROM collections WHERE id=?', [(int)$a['id']]);
    if (!$c) not_found();
    $me = current_user();
    $item = q_one('SELECT * FROM collection_items WHERE id=? AND collection_id=?', [(int)$a['item_id'], (int)$c['id']]);
    if (!$item) not_found();
    // A member may retract what they contributed. They may not edit the room.
    if (!rmt_community_can_remove_item($c, $me, $item)) { forbidden('That is not yours to remove.'); }
    db()->prepare('DELETE FROM collection_items WHERE id=? AND collection_id=?')->execute([(int)$a['item_id'], (int)$c['id']]);
    redirect(rmt_community_can_manage($c, $me) ? '/collection/'.(int)$c['id'].'/edit' : '/c/'.$c['slug']);
}

function meetups_index(array $a): void {
    /* Upcoming only. A page that asks somebody to come along should not be mostly things that
       already happened, and a meetup last August is not an invitation. */
    $meetups = q_all("SELECT m.*, d.name dest_name, d.slug dest_slug,
                      (SELECT COUNT(*) FROM meetup_rsvps r WHERE r.meetup_id=m.id AND r.status='going') going
                      FROM meetups m LEFT JOIN destinations d ON d.id=m.destination_id
                      WHERE m.status='published' AND m.date_start >= ? ORDER BY m.date_start",
                     [date('Y-m-d H:i:s')]);
    $hosts = authors_by_ids(array_column($meetups, 'host_id'));
    foreach ($meetups as &$m) $m['host'] = $hosts[(int)$m['host_id']] ?? null; unset($m);
    $me = current_user();
    $canHost = can_host_meetups($me);

    /* A plan somebody opened to other travelers is a meetup. It was only ever a separate word
       because it is stored in a different table, and nobody arriving on this page cares which
       table a Friday drink is in. Both are listed here, soonest first, and a plan keeps its own
       page and its own join rules. */
    $openPlans = function_exists('rmt_open_plans_upcoming') ? rmt_open_plans_upcoming($me, null, 24) : [];

    /* One list, in the order the days happen. Two lists side by side would just be the two tables
       showing through. A plan with no day yet sorts with its trip's first day, because that is
       when it will be. */
    $items = [];
    foreach ($meetups as $m) {
        $items[] = ['kind' => 'meetup', 'when' => (string) $m['date_start'], 'row' => $m];
    }
    foreach ($openPlans as $pl) {
        $when = (string) ($pl['day'] ?: $pl['trip_from'] ?: '9999-12-31');
        $items[] = ['kind' => 'plan', 'when' => $when, 'row' => $pl];
    }
    usort($items, static fn(array $x, array $y) => strcmp($x['when'], $y['when']));

    view('meetups_index', compact('meetups', 'me', 'canHost', 'openPlans', 'items'), [
        'title'=>'Travel meetups: meet other travelers in person',
        'description'=>'Meetups and open plans posted by members: coffee, a walk, a match, dinner with other travelers in the city you are in. Never precise location, always 18+.',
        'breadcrumbs'=>[['name'=>'Home','url'=>url()],['name'=>'Meetups','url'=>url('meetups')]],
    ]);
}

function meetup_show(array $a): void {
    $m = q_one("SELECT m.*, d.name dest_name, d.slug dest_slug, d.country dest_country FROM meetups m
                LEFT JOIN destinations d ON d.id=m.destination_id WHERE m.id=?", [(int)$a['id']]);
    // A cancelled meetup still renders. People RSVPed to it and are holding the link; 404ing them
    // tells them nothing, and "it vanished" is the worst version of "it is off".
    if (!$m || !in_array($m['status'], RMT_MEETUP_STATUSES, true)) not_found();
    $m['host'] = author((int)$m['host_id']);
    $rsvps = q_all("SELECT r.*, u.username, p.avatar_url, p.display_name FROM meetup_rsvps r
                    JOIN users u ON u.id=r.user_id LEFT JOIN profiles p ON p.user_id=u.id
                    WHERE r.meetup_id=? AND r.status='going'", [(int)$m['id']]);
    $me = current_user();
    $mine = $me ? (bool) q_one('SELECT 1 FROM meetup_rsvps WHERE meetup_id=? AND user_id=?', [(int)$m['id'],(int)$me['id']]) : false;
    $isHost = rmt_meetup_can_edit($m, $me);
    $going = count($rsvps);
    $isFull = rmt_meetup_is_full($m, $going);
    $isPast = rmt_meetup_is_past($m);
    // A stranger deciding whether to turn up should be able to see who is asking without leaving
    // the page. Every number here is a live count of things the host actually posted -- there is
    // no self-declared reputation on this site and there is not going to be one.
    $hostStats = rmt_profile_stats((int) $m['host_id']);
    $hostBadges = rmt_user_badges((int) $m['host_id']);
    $hostSince = q_one('SELECT created_at FROM users WHERE id=?', [(int)$m['host_id']])['created_at'] ?? null;
    /* Comments have always been accepted on a meetup by the interaction endpoints; the page just
       never rendered them, the same gap guides had. "Which exit of the metro" and "is this
       beginner friendly" are the questions that decide whether somebody turns up. */
    $mid = (int) $m['id'];
    $comments = q_all("SELECT c.*, u.username, p.avatar_url FROM comments c JOIN users u ON u.id=c.user_id
                       LEFT JOIN profiles p ON p.user_id=u.id
                       WHERE c.target_type='meetup' AND c.target_id=? AND c.status='published' ORDER BY c.id", [$mid]);
    $likeCount = (int) q_one("SELECT COUNT(*) n FROM likes WHERE target_type='meetup' AND target_id=?", [$mid])['n'];
    $saveCount = (int) q_one("SELECT COUNT(*) n FROM saves WHERE target_type='meetup' AND target_id=?", [$mid])['n'];
    $liked = $me && q_one('SELECT 1 FROM likes WHERE user_id=? AND target_type=? AND target_id=?', [(int)$me['id'],'meetup',$mid]);
    $saved = $me && q_one('SELECT 1 FROM saves WHERE user_id=? AND target_type=? AND target_id=?', [(int)$me['id'],'meetup',$mid]);
    view('meetup_show', compact('m','rsvps','me','mine','isHost','going','isFull','isPast','hostStats','hostBadges','hostSince',
                                'comments','likeCount','saveCount','liked','saved'), [
        'title'=>$m['title'].' | RuinMyTrip meetup',
        'description'=>mb_substr((string)$m['description'],0,150),
        'og_image'=>rmt_card_url('meetup', (string) (int) $m['id']),
        // A dated public event with a host, a city and an attendee count was being served as an
        // anonymous page of text. Every field here is already printed on the page.
        'jsonld'=>jsonld(rmt_meetup_jsonld($m, $going)),
        'breadcrumbs'=>[['name'=>'Home','url'=>url()],['name'=>'Meetups','url'=>url('meetups')],['name'=>$m['title'],'url'=>url('meetup/'.$m['id'])]],
    ]);
}

/**
 * GET /meetup/new -- the form. 18+ only, the same gate RSVP already applies, checked here too so
 * somebody under 18 is told before writing the whole thing rather than after submitting it.
 */
function meetup_new_form(array $a): void {
    require_login();
    if (!can_host_meetups(current_user())) {
        rmt_adult_gate(current_user(), '/meetup/new', 'You must be 18+ to host a meetup.', '/meetups');
    }
    /* Arriving from a trip match, where the city and the days are already known. Making somebody
       retype what the page they came from just told them is how a good idea dies between screens. */
    $pre = [];
    $dSlug = trim((string) input('d'));
    if ($dSlug !== '') {
        $d = q_one('SELECT id FROM destinations WHERE slug=?', [$dSlug]);
        if ($d) $pre['destination_id'] = (int) $d['id'];
    }
    $start = trim((string) input('start'));
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) $pre['date_start'] = $start . ' 18:00:00';
    view('meetup_new', ['dests' => all_dests(), 'errors' => [], 'm' => $pre], [
        'title' => 'Host a meetup | RuinMyTrip',
        'description' => 'Host a public, optional, safety-first travel meetup in a destination.',
    ]);
}

function meetup_create(array $a): void {
    require_verified_email(); csrf_check(); $me = current_user();
    if (!can_host_meetups($me)) rmt_adult_gate($me, '/meetup/new', 'You must be 18+ to host a meetup.', '/meetups');

    $opts = ['title' => 'Host a meetup | RuinMyTrip'];
    if (!rmt_submit_ok('meetup_new', input('_submit'))) {
        flash('That meetup was already created.'); redirect('/meetups'); return;
    }
    if (!rmt_rate_ok('meetup_create', (string) $me['id'], 5, 3600)) {
        view('meetup_new', ['dests'=>all_dests(), 'errors'=>['You are creating meetups very fast. Try again later.'], 'm'=>$_POST], $opts);
        return;
    }
    $v = rmt_meetup_validate($_POST);
    if (!$v['ok']) {
        view('meetup_new', ['dests'=>all_dests(), 'errors'=>$v['errors'], 'm'=>$_POST], $opts);
        return;
    }
    $d = $v['data'];
    $id = (int) q_run("INSERT INTO meetups (host_id,destination_id,title,description,date_start,date_end,
                                            visibility,capacity,safety_ack,status,created_at)
                       VALUES (?,?,?,?,?,?, 'public', ?,?, 'published', ?)",
        [(int)$me['id'], $d['destination_id'], $d['title'], $d['description'], $d['date_start'],
         $d['date_end'], $d['capacity'], $d['safety_ack'], date('Y-m-d H:i:s')]);

    // The host is going. Leaving them out means a brand new meetup reads "0 going" while the
    // person who organised it is standing there, and it makes capacity off by one.
    try {
        db()->prepare("INSERT INTO meetup_rsvps (meetup_id,user_id,status) VALUES (?,?, 'going')")
            ->execute([$id, (int)$me['id']]);
    } catch (\PDOException $e) {
        if ($e->getCode() !== '23505' && $e->getCode() !== '23000') throw $e;
    }
    // The people most likely to come are the ones who already said they will be in that city on
    // that day. The site knew who they were and, until this, never told them.
    rmt_meetup_notify_travelers($id, (int) $me['id'], (int) $d['destination_id'], (string) $d['date_start']);
    /* And the people who saved the city, who may have no dates at all yet. A meetup is the thing
       most likely to give them some. Deduped inside, so the two notifiers cannot both land on one
       person for one meetup. */
    rmt_city_notify((int) $d['destination_id'], 'city_meetup', (int) $me['id'], 'meetup', $id);
    flash('Meetup published. Travelers with dates in town have been told.');
    redirect('/meetup/' . $id);
}

function meetup_edit_form(array $a): void {
    require_login();
    $m = q_one('SELECT * FROM meetups WHERE id=?', [(int)$a['id']]);
    if (!$m) not_found();
    if (!rmt_meetup_can_edit($m, current_user())) forbidden('That is not your meetup.');
    view('meetup_edit', ['m' => $m, 'dests' => all_dests(), 'errors' => []], ['title' => 'Edit meetup | RuinMyTrip']);
}

function meetup_edit_submit(array $a): void {
    require_login(); csrf_check();
    $m = q_one('SELECT * FROM meetups WHERE id=?', [(int)$a['id']]);
    if (!$m) not_found();
    if (!rmt_meetup_can_edit($m, current_user())) forbidden('That is not your meetup.');

    // The stored start is passed through so a meetup that has already happened can still be
    // corrected. Only a CHANGED date has to be in the future.
    $v = rmt_meetup_validate($_POST, (string) $m['date_start']);
    if (!$v['ok']) {
        view('meetup_edit', ['m' => array_merge($m, $_POST), 'dests' => all_dests(), 'errors' => $v['errors']],
             ['title' => 'Edit meetup | RuinMyTrip']);
        return;
    }
    $d = $v['data'];
    // Capacity is not allowed to drop below the people already holding a place. Nobody gets
    // silently un-invited by a number, and there is no un-RSVP-someone-else action on this site.
    $going = rmt_meetup_going_count((int) $m['id']);
    if ($d['capacity'] > 0 && $d['capacity'] < $going) {
        view('meetup_edit', ['m' => array_merge($m, $_POST), 'dests' => all_dests(),
             'errors' => ["$going people have already RSVPed. Capacity cannot be lower than that."]],
             ['title' => 'Edit meetup | RuinMyTrip']);
        return;
    }
    db()->prepare('UPDATE meetups SET destination_id=?, title=?, description=?, date_start=?, date_end=?,
                                      capacity=?, updated_at=? WHERE id=?')
        ->execute([$d['destination_id'], $d['title'], $d['description'], $d['date_start'], $d['date_end'],
                   $d['capacity'], date('Y-m-d H:i:s'), (int)$m['id']]);
    // Only a move in TIME notifies. Fixing a typo in the title should not ping everybody who
    // RSVPed; moving the start by three hours has to, or they arrive to an empty corner.
    $told = 0;
    if (rmt_meetup_time_changed($m, $d)) {
        $told = rmt_meetup_notify(rmt_meetup_going_user_ids((int)$m['id'], (int)$m['host_id']),
                                  'meetup_changed', (int)$m['host_id'], (int)$m['id']);
    }
    flash($told > 0
        ? "Meetup updated. $told " . ($told === 1 ? 'person has' : 'people have') . ' been told the time changed.'
        : 'Meetup updated.');
    redirect('/meetup/' . (int)$m['id']);
}

/**
 * POST /meetup/{id}/cancel -- called off, not deleted.
 *
 * Guides and trips soft-delete to 'removed' and disappear. A meetup cannot: people have arranged
 * their day around it and are holding the link. It keeps its page, says plainly that it is
 * cancelled, and drops out of the index. That is the difference between withdrawing something you
 * wrote and calling off something other people are turning up to.
 */
function meetup_cancel(array $a): void {
    require_login(); csrf_check();
    $m = q_one('SELECT * FROM meetups WHERE id=?', [(int)$a['id']]);
    if (!$m) not_found();
    if (!rmt_meetup_can_edit($m, current_user())) forbidden('That is not your meetup.');
    db()->prepare("UPDATE meetups SET status='cancelled', updated_at=? WHERE id=?")
        ->execute([date('Y-m-d H:i:s'), (int)$m['id']]);
    // Told, not left to find out by turning up. This is the whole reason the page stays readable.
    $told = rmt_meetup_notify(rmt_meetup_going_user_ids((int)$m['id'], (int)$m['host_id']),
                              'meetup_cancelled', (int)$m['host_id'], (int)$m['id']);
    flash($told > 0
        ? "Meetup cancelled. $told " . ($told === 1 ? 'person has' : 'people have') . ' been notified.'
        : 'Meetup cancelled. Everyone who RSVPed can still see the page and that it is off.');
    redirect('/meetup/' . (int)$m['id']);
}

function going_index(array $a): void {
    $me = current_user();
    [$visSql, $visArgs] = rmt_going_visibility_sql('t', $me);

    /* This page held every upcoming trip on the site in one undifferentiated list, which answers
       "is anybody here" and never "is anybody where I am going, when I am going". Two filters turn
       the same rows into the question a traveler actually arrives with. Both are read from the
       query string so a filtered view is a link somebody can send. */
    $filterDest  = (int) ($_GET['city'] ?? 0);
    $filterMonth = (string) ($_GET['month'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}$/', $filterMonth)) $filterMonth = '';

    $where = ["u.status='active'", "t.status='published'",
              't.date_from IS NOT NULL', 't.date_to IS NOT NULL', 't.date_to >= ?'];
    $args  = [date('Y-m-d')];
    if ($filterDest > 0) { $where[] = 't.destination_id = ?'; $args[] = $filterDest; }
    if ($filterMonth !== '') {
        /* A trip is "in" a month when it is happening at any point during it, which is what
           somebody means when they ask who is in Lisbon in March. Compared as ISO strings so the
           same clause works on the TEXT column in development and the DATE column in production. */
        $first = $filterMonth . '-01';
        $last  = date('Y-m-t', strtotime($first));
        $where[] = 't.date_from <= ? AND t.date_to >= ?';
        $args[] = $last;
        $args[] = $first;
    }
    $where[] = $visSql;

    /* Interpolated rather than concatenated so the clause is visible inside the SQL string: the
       safety audit reads these queries as text and cannot see a WHERE that is glued on afterwards. */
    $whereSql = implode(' AND ', $where);
    $rows = q_all("SELECT t.*, d.name dest_name, d.slug dest_slug, u.username, p.avatar_url, p.display_name
                   FROM trips t JOIN destinations d ON d.id=t.destination_id JOIN users u ON u.id=t.user_id
                   LEFT JOIN profiles p ON p.user_id=u.id
                   WHERE $whereSql
                   ORDER BY t.date_from LIMIT 120", array_merge($args, $visArgs));

    /* The next six months, named, for the month filter. Generated rather than queried: a month
       with nobody in it still has to be offerable, or the filter can only ever confirm what the
       page already shows. */
    $months = [];
    for ($i = 0; $i < 6; $i++) {
        $ts = strtotime("first day of +$i month");
        $months[date('Y-m', $ts)] = date('F Y', $ts);
    }
    $dests = all_dests();
    /* Cities with somebody in them first. This page is where a search for "travel buddy" or "who is
       going to X" lands, and the useful next click from it is the city, not another explanation. */
    $cities = q_all("SELECT d.slug, d.name,
                            (SELECT COUNT(*) FROM trips t WHERE t.destination_id=d.id
                               AND t.visibility='public' AND t.status='published'
                               AND t.date_from IS NOT NULL AND t.date_to >= ?) going_count,
                            (SELECT COUNT(*) FROM meetups m WHERE m.destination_id=d.id
                               AND m.status='published' AND m.date_start >= ?) meetup_count
                       FROM destinations d
                   ORDER BY going_count DESC, meetup_count DESC, d.name", [date('Y-m-d'), date('Y-m-d H:i:s')]);
    view('going_index', compact('rows','me','dests','cities','filterDest','filterMonth','months'), [
        'title'=>'Who is going where, and when: find a travel buddy',
        'description'=>'Travelers post the city and the dates they will be there, so you can find the ones whose trip overlaps yours. Destination and date range only, never a precise location.',
        'breadcrumbs'=>[['name'=>'Home','url'=>url()],['name'=>"Who's going",'url'=>url('going')]],
    ]);
}

function going_save(array $a): void {
    require_verified_email();
    csrf_check();
    $me = current_user();
    if (!rmt_rate_ok('going', (string)$me['id'], 30, 3600)) {
        flash('You are posting plans very fast. Try again shortly.');
        redirect(rmt_return_to('/going'));
    }
    $v = rmt_going_validate($_POST);
    if (!$v['ok']) {
        flash($v['errors'][0]);
        redirect(rmt_return_to('/going'));
    }
    $prev = rmt_going_for_user_dest((int)$me['id'], (int)$v['data']['destination_id']);
    $gid = rmt_going_upsert((int)$me['id'], $v['data']);
    if ($v['data']['visibility'] === 'public' && (!$prev || $prev['visibility'] !== 'public')) {
        rmt_going_notify_followers((int)$me['id'], $gid, 'public');
    }
    // The people already holding dates in that city are the ones this plan is news to.
    rmt_match_notify((int)$me['id'], $gid, (int)$v['data']['destination_id'],
                     (string)$v['data']['date_from'], (string)$v['data']['date_to'], $v['data']['visibility']);
    flash('Saved. Destination and dates only, never a precise location.');
    $d = dest_by_id((int)$v['data']['destination_id']);
    redirect($d ? '/d/'.$d['slug'] : '/going');
}

function going_delete(array $a): void {
    require_login();
    csrf_check();
    $me = current_user();
    $did = (int) input('destination_id');
    if ($did > 0) rmt_going_delete((int)$me['id'], $did);
    flash('Plan removed.');
    $d = $did ? dest_by_id($did) : null;
    redirect($d ? '/d/'.$d['slug'] : '/going');
}

function travelers_index(array $a): void {
    $me = current_user();
    /* Blocks apply to the directory too. Every other list of people on the site hides somebody you
       blocked and somebody who blocked you; this one, the page literally called Travelers, did not.
       The trip count is public trips only for the same reason: a directory is a public page. */
    $dirBlock = '1=1'; $dirBlockArgs = [];
    if ($me) { [$dirBlock] = rmt_match_block_sql('u.id'); $dirBlockArgs = [(int) $me['id'], (int) $me['id']]; }
    $people = q_all("SELECT u.id, u.username, u.role, p.display_name, p.bio, p.home_city, p.avatar_url,
                        (SELECT COUNT(*) FROM reviews r WHERE r.user_id=u.id AND r.status='published') AS reviews,
                        (SELECT COUNT(*) FROM trips t WHERE t.user_id=u.id AND t.status='published'
                           AND COALESCE(t.visibility,'public')='public') AS trips
                     FROM users u LEFT JOIN profiles p ON p.user_id=u.id
                     WHERE u.status='active' AND u.role <> ? AND $dirBlock AND " . rmt_not_qa_sql() . "
                     ORDER BY reviews DESC, trips DESC, u.id DESC LIMIT 80",
                    array_merge([RMT_EDITORIAL_ROLE], $dirBlockArgs));
    /* Six ways to find somebody, not one. The page was a directory ordered by review count, which
       answers "who writes the most here" rather than "who will be where I am going". */
    $find = $me ? rmt_discover_all((int) $me['id']) : ['overlapping' => [], 'same_city' => [],
                                                      'kindred' => [], 'meetup_peers' => [], 'suggested' => []];
    $suggested = $find['suggested'];
    $matchCount = $me ? rmt_match_count((int) $me['id']) : 0;
    /* A city can be asked directly, so the page works for somebody with no trip posted, which is
       everybody on their first visit. */
    $cityId = (int) ($_GET['city'] ?? 0);
    $cityRow = $cityId > 0 ? q_one('SELECT id, name, slug FROM destinations WHERE id = ?', [$cityId]) : null;
    $hereNow = $cityRow ? rmt_discover_here_now((int) $cityRow['id'], $me, 12) : [];
    /* The same question over a date range, with two optional narrowings. Every input is checked
       against a fixed shape, so a hand-edited URL can only ever ask a smaller question. */
    $isDay = static fn(string $v): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false;
    $fFrom = (string) ($_GET['from'] ?? ''); $fTo = (string) ($_GET['to'] ?? '');
    $fFrom = $isDay($fFrom) ? $fFrom : ''; $fTo = $isDay($fTo) ? $fTo : '';
    $fInterest = (string) ($_GET['interest'] ?? '');
    $fInterest = defined('RMT_INTERESTS') && isset(RMT_INTERESTS[$fInterest]) ? $fInterest : '';
    $fOpen = ($_GET['open'] ?? '') === '1';
    $filters = ['from' => $fFrom, 'to' => $fTo, 'interest' => $fInterest, 'open' => $fOpen];
    $filtered = null;
    if ($cityRow && ($fFrom !== '' || $fTo !== '' || $fInterest !== '' || $fOpen)) {
        $a1 = $fFrom !== '' ? $fFrom : date('Y-m-d');
        $a2 = $fTo !== '' ? $fTo : date('Y-m-d', strtotime($a1 . ' +90 days'));
        $filtered = rmt_discover_in_city((int) $cityRow['id'], $me, $a1, $a2,
                                         $fInterest !== '' ? $fInterest : null, $fOpen, 24);
        $filters['from_eff'] = min($a1, $a2); $filters['to_eff'] = max($a1, $a2);
    }
    $cityLocals = $cityRow ? rmt_discover_locals((int) $cityRow['id'], $me, 8) : [];
    $allDests = all_dests();
    /* Every city's people page hangs off this one. Cities with somebody in them come first, because
       a browse list whose first ten entries are empty rooms teaches the reader to stop clicking. */
    $cities = q_all("SELECT d.id, d.slug, d.name, d.country,
                            (SELECT COUNT(*) FROM trips t WHERE t.destination_id=d.id AND t.visibility='public'
                               AND t.status='published' AND t.date_from IS NOT NULL AND t.date_to >= ?) going_count,
                            (SELECT COUNT(*) FROM meetups m WHERE m.destination_id=d.id
                               AND m.status='published' AND m.date_start >= ?) meetup_count,
                            (SELECT COUNT(*) FROM posts p2 WHERE p2.destination_id=d.id AND p2.status='published') talk_count
                       FROM destinations d
                       ORDER BY going_count DESC, meetup_count DESC, talk_count DESC, d.name",
                    [date('Y-m-d'), date('Y-m-d H:i:s')]);
    view('travelers_index', ['people'=>$people, 'me'=>$me, 'suggested'=>$suggested, 'cities'=>$cities,
                             'find'=>$find, 'matchCount'=>$matchCount, 'cityRow'=>$cityRow,
                             'hereNow'=>$hereNow, 'cityLocals'=>$cityLocals, 'allDests'=>$allDests,
                             'filters'=>$filters, 'filtered'=>$filtered], [
        'title' => 'Travelers: meet the people going where you are going',
        'description' => 'Real members of RuinMyTrip, and the city pages that show who is going where and when. Follow the travelers whose trips and reviews you trust.',
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Travelers','url'=>url('travelers')]],
    ]);
}

function welcome_form(array $a): void {
    require_login();
    $me = current_user();
    $dests = q_all('SELECT id, slug, name, country FROM destinations ORDER BY name');
    /* The twelve cities with the most going on, for the row a new member actually reads. The full
       list is still below it in a disclosure: eighty four checkboxes as the first screen after
       signing up is a form, and a form is what somebody closes. */
    $popular = q_all("SELECT d.id, d.slug, d.name, d.country, d.hero_url,
                             (SELECT COUNT(*) FROM trips t WHERE t.destination_id = d.id
                                AND t.status = 'published') trips
                        FROM destinations d
                    ORDER BY trips DESC, d.name LIMIT 12");
    // Rooms that already have somebody in them. An empty one is a worse first experience than none.
    $communities = rmt_community_browse(6);
    // And people. A social site whose first screen asks only about places is still a directory.
    $suggested = rmt_follow_suggestions((int) $me['id'], 5);
    $saved = [];
    foreach (q_all("SELECT target_id FROM saves WHERE user_id=? AND target_type='destination'", [(int)$me['id']]) as $r) {
        $saved[(int)$r['target_id']] = true;
    }
    $me = $me + (q_one('SELECT home_city, travel_style, display_name, bio, avatar_url FROM profiles
                         WHERE user_id = ?', [(int) $me['id']]) ?: []);
    /* Said on the screen, because "people can find you" is not true while nobody has posted. */
    $upcomingTrips = 0;
    try {
        $role = defined('RMT_EDITORIAL_ROLE') ? RMT_EDITORIAL_ROLE : 'editorial';
        $upcomingTrips = (int) (q_one("SELECT COUNT(*) c FROM trips t JOIN users u ON u.id = t.user_id
                                        WHERE u.status = 'active' AND u.role <> ?
                                          AND t.status = 'published' AND COALESCE(t.visibility, 'public') = 'public'
                                          AND t.date_from IS NOT NULL AND t.date_to >= ?",
                                      [$role, date('Y-m-d')])['c'] ?? 0);
    } catch (Throwable $e) { /* a missing column must not block the welcome screen */ }
    view('welcome', compact('dests','saved','me','communities','suggested','popular','upcomingTrips'), [
        'title' => 'Start your traveler profile | RuinMyTrip',
        'description' => 'Add your name, one sentence, and your home city. A trip is optional: city and dates only.',
    ]);
}

function welcome_submit(array $a): void {
    require_login();
    csrf_check();
    $me = current_user();
    $uid = (int)$me['id'];
    /* Where they live and how they travel, through the profile validator rather than a second set
       of rules: the home city is resolved to one of our cities the same way, and a travel style
       that is not on the list is treated as not said. Only written when something was actually
       filled in, so a member who skipped this screen keeps whatever they had. */
    $ident = rmt_profile_validate($_POST + [
        'display_name' => $me['display_name'] ?? null,
        'bio' => $me['bio'] ?? null,
        'avatar_url' => $me['avatar_url'] ?? null,
    ]);
    $postedName = trim((string) ($_POST['display_name'] ?? ''));
    $postedBio = trim((string) ($_POST['bio'] ?? ''));
    if ($ident['ok'] && ($postedName !== '' || $postedBio !== ''
                         || trim((string) ($_POST['home_city'] ?? '')) !== ''
                         || (string) ($_POST['travel_style'] ?? '') !== '')) {
        rmt_profile_ensure($uid);
        db()->prepare('UPDATE profiles SET display_name = CASE WHEN ? <> \'\' THEN ? ELSE display_name END,
                                          bio = CASE WHEN ? <> \'\' THEN ? ELSE bio END,
                                          home_city = COALESCE(?, home_city),
                                          home_destination_id = COALESCE(?, home_destination_id),
                                          travel_style = COALESCE(?, travel_style)
                        WHERE user_id = ?')
            ->execute([
                $postedName, $postedName, $postedBio, $postedBio,
                $ident['data']['home_city'], $ident['data']['home_destination_id'] ?? null,
                $ident['data']['travel_style'] ?? null, $uid,
            ]);
        $done = q_one('SELECT display_name, bio, home_city FROM profiles WHERE user_id = ?', [$uid]) ?: [];
        if (trim((string) ($done['display_name'] ?? '')) !== ''
            && mb_strlen(trim((string) ($done['bio'] ?? ''))) >= 20
            && trim((string) ($done['home_city'] ?? '')) !== ''
            && function_exists('rmt_track_once')) {
            rmt_track_once('profile_completed', ['source' => 'profile']);
        }
    }

    /* Optional, and only written when somebody ticked something: skipping the step must never
       wipe interests set on the profile page. */
    if (!empty($_POST['interests']) && is_array($_POST['interests']) && function_exists('rmt_interests_save')) {
        rmt_interests_save($uid, array_map('strval', $_POST['interests']));
    }

    $wants = array_slice(array_unique(array_map('intval', (array)($_POST['want'] ?? []))), 0, 12);
    $now = date('Y-m-d H:i:s');
    foreach ($wants as $did) {
        if ($did < 1 || !dest_by_id($did)) continue;
        $has = q_one("SELECT 1 FROM saves WHERE user_id=? AND target_type='destination' AND target_id=?", [$uid, $did]);
        if ($has) continue;
        try {
            db()->prepare("INSERT INTO saves (user_id,target_type,target_id,created_at) VALUES (?,'destination',?,?)")
               ->execute([$uid, $did, $now]);
        } catch (\PDOException $e) {
            if ($e->getCode() !== '23505' && $e->getCode() !== '23000') throw $e;
        }
    }
    /* Dates are the most valuable thing on this screen and they used to be the one that threw the
       screen away: an unverified member -- which is every member, thirty seconds after signing up
       -- was bounced to /verify-email with the rooms unjoined, the follows undone and their first
       sentence deleted. The gate stays; the work is held instead of discarded. */
    $datesHeld = false;
    if (trim((string)($_POST['date_from'] ?? '')) !== '' || trim((string)($_POST['date_to'] ?? '')) !== '') {
        $v = rmt_going_validate($_POST);
        if (!$v['ok']) {
            flash($v['errors'][0]);
            redirect('/welcome');
        }
        if (email_is_verified($me)) {
            $gid = rmt_going_upsert($uid, $v['data']);
            rmt_going_notify_followers($uid, $gid, $v['data']['visibility']);
        } else {
            rmt_pending_stash(['going' => $_POST]);
            $datesHeld = true;
        }
    }
    /* Joining rooms and saying something are the two actions that decide whether somebody comes
       back, and both were left for later. Both are optional here, and both fail quietly: a new
       member's first screen is not the place to bounce them to an error page. */
    $joined = 0;
    foreach (array_slice(array_unique(array_map('intval', (array) ($_POST['join'] ?? []))), 0, 6) as $cidJoin) {
        if ($cidJoin < 1) continue;
        $c = q_one("SELECT * FROM collections WHERE id=? AND status='published'", [$cidJoin]);
        if ($c && rmt_community_join($c, $me) === 'joined') $joined++;
    }

    $followed = 0;
    foreach (array_slice(array_unique(array_map('intval', (array) ($_POST['follow'] ?? []))), 0, 10) as $fid) {
        if ($fid < 1 || $fid === $uid) continue;
        if (rmt_is_blocked($uid, $fid)) continue;
        try {
            db()->prepare('INSERT INTO follows (follower_id, followee_id, created_at) VALUES (?,?,?)')
               ->execute([$uid, $fid, $now]);
            $followed++;
        } catch (\PDOException $e) {
            if ($e->getCode() !== '23505' && $e->getCode() !== '23000') throw $e;
        }
    }

    $said = false;
    $hello = trim((string) ($_POST['hello'] ?? ''));
    if ($hello !== '') {
        $pv = rmt_post_validate(['body' => $hello], $me);
        if (!$pv['ok']) {
            flash($pv['errors'][0]);
        } elseif (email_is_verified($me)) {
            rmt_post_create($uid, $pv['data']);
            $said = true;
        } else {
            // Held alongside the dates, in one slot, so confirming the address publishes both.
            $held = (array) ($_SESSION[RMT_PENDING_KEY] ?? []);
            $held['hello'] = ['body' => $hello];
            rmt_pending_stash($held);
            $datesHeld = true;
        }
    }

    // Land them where their own answers point: dates mean matches, words mean the conversation.
    if ($datesHeld) {
        flash('Saved. Confirm your email and your dates and your first post go live straight away.');
        redirect('/verify-email');
    }
    /* Ticked "host" or "meet travelers in my city": the page that sets that role up comes next. */
    if (!empty($_POST['role_host']) && !rmt_hosting_paused()) {
        if (function_exists('rmt_track')) rmt_track('welcome_role_host');
        flash('Profile saved. Tell us about the space you could offer.');
        redirect('/hosts-locals/become-a-host');
    }
    if (!empty($_POST['role_local'])) {
        if (function_exists('rmt_track')) rmt_track('welcome_role_local');
        flash('Profile saved. Pick your city and what you would be happy to do.');
        redirect('/hosts-locals/me#local');
    }
    if ($wants && (trim((string) ($_POST['date_from'] ?? '')) !== '')) {
        flash('Profile started. Here is who else will be there.');
        redirect('/matches');
    }
    if ($wants || $joined || $followed || $said || $datesHeld || trim((string) ($_POST['date_from'] ?? '')) !== '') {
        rmt_track('join_first_action');
    }
    if ($said || $joined || $followed) {
        flash($joined ? 'You are in. This is what people are saying.' : 'Posted. This is what people are saying.');
        redirect('/talk');
    }
    flash('Profile started. Add a trip or a review whenever you are ready.');
    redirect('/feed');
}

function leaderboard(array $a): void {
    $slug = trim((string)($_GET['d'] ?? ''));
    $dest = $slug !== '' ? q_one('SELECT * FROM destinations WHERE slug=?', [$slug]) : null;
    $rows = rmt_top_reviewers($dest ? (int)$dest['id'] : null, 25);
    foreach ($rows as &$row) $row['badges'] = rmt_user_badges((int)$row['id']);
    unset($row);
    $destinations = q_all('SELECT slug, name FROM destinations ORDER BY name');

    $breadcrumbs = [['name'=>'Home','url'=>url()]];
    if ($dest) $breadcrumbs[] = ['name'=>$dest['name'],'url'=>url('d/'.$dest['slug'])];
    $breadcrumbs[] = ['name'=>'Top Reviewers','url'=>url('leaderboard'.($dest?('?d='.$dest['slug']):''))];

    view('leaderboard', ['rows'=>$rows, 'dest'=>$dest, 'destinations'=>$destinations], [
        'title' => ($dest ? 'Top Reviewers in '.$dest['name'] : 'Top Reviewers').' | RuinMyTrip',
        'description' => $dest
            ? 'The most trusted travel reviewers writing about '.$dest['name'].' on RuinMyTrip, ranked by published reviews and community votes.'
            : 'The most trusted travel reviewers on RuinMyTrip, ranked by published reviews, community votes, and compliments.',
        'breadcrumbs' => $breadcrumbs,
    ]);
}

/**
 * Real full-text search (migration 015): Postgres tsvector+GIN in prod, SQLite FTS5 locally —
 * see app/controllers.php's search() and database/migrations/015_fulltext_search.*. Ranked by
 * relevance, not just "contains the substring", and now covers reviews and people too (the old
 * LIKE search never searched review content or usernames at all).
 */
/**
 * GET /suggest?q= — the autocomplete endpoint. JSON, public, rate limited.
 *
 * One endpoint for every entity type rather than four the browser has to fan out to and stitch
 * together: the ranking that decides what actually leads the list can only be done where all the
 * candidates are, and doing it in the client would mean shipping the scoring rules to it.
 */
/**
 * GET /suggest/places?q=&dest=  -- places in one city, for the "where" field on a plan.
 *
 * The composer used to offer a datalist of sixty names, which is fine for a city with sixty places
 * and useless for one with four hundred: the place somebody means is simply not in the list. This
 * asks the server for what matches, in the city the trip is to, and matches on aliases as well, so
 * "Tile Museum" finds the Museu Nacional do Azulejo.
 *
 * Public because a place is public, scoped to one city because that is the whole point, and
 * rate limited because it runs a query per keystroke-ish.
 */
function suggest_places_json(array $a): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $who = rmt_client_ip();
    if (!rmt_rate_ok('suggest_places', $who, 240, 60)) {
        http_response_code(429);
        echo json_encode(['places' => [], 'throttled' => true]);
        return;
    }

    $q = trim((string) ($_GET['q'] ?? ''));
    /* By id, or by slug, because a page knows its city by slug and should not have to look up a
       number to ask a question about it. */
    $dest = (int) ($_GET['dest'] ?? 0);
    $citySlug = trim((string) ($_GET['city'] ?? ''));
    if ($dest < 1 && $citySlug !== '') {
        $dest = (int) (q_one('SELECT id FROM destinations WHERE slug = ?', [$citySlug])['id'] ?? 0);
    }
    if (mb_strlen($q) < 2 || $dest < 1) { echo json_encode(['places' => []]); return; }

    /* Matched on the folded name, so "geolog" finds "Museu Geologico" and "sao" finds "Sao Jorge".
       Somebody typing on a phone keyboard in their own language should not have to produce the
       right accent to find a restaurant. Aliases are folded the same way. */
    $norm = function_exists('rmt_search_norm') ? rmt_search_norm($q) : mb_strtolower($q);
    $like = '%' . $norm . '%';
    $rows = q_all(
        "SELECT p.id, p.name, p.slug, p.type
           FROM places p
          WHERE p.destination_id = ? AND p.status = 'active'
            AND (COALESCE(p.name_norm, LOWER(p.name)) LIKE ?
                 OR EXISTS (SELECT 1 FROM place_aliases pa
                             WHERE pa.place_id = p.id AND pa.alias_key LIKE ?))
       ORDER BY CASE WHEN COALESCE(p.name_norm, LOWER(p.name)) LIKE ? THEN 0 ELSE 1 END,
                LENGTH(p.name), p.name
          LIMIT 8",
        [$dest, $like, $like, $norm . '%']
    );
    $out = [];
    foreach ($rows as $r) {
        $out[] = ['name' => (string) $r['name'], 'slug' => (string) $r['slug'],
                  'type' => rmt_place_type_label((string) $r['type'])];
    }
    echo json_encode(['places' => $out], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function suggest_json(array $a): void {
    $q = trim((string) ($_GET['q'] ?? ''));

    // A public endpoint that runs several queries per call is worth a limit. Keyed by IP, generous
    // enough that a fast typist with a 180ms debounce never sees it.
    $who = rmt_client_ip();
    if (!rmt_rate_ok('suggest', $who, 240, 60)) {
        http_response_code(429);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['groups' => [], 'count' => 0, 'throttled' => true]);
        return;
    }

    $res = rmt_search_suggest($q);

    // Logged only for a query long enough to mean something, and only the normalised text: no user,
    // no session, no address. A zero-result query is the most useful row in the table.
    if (mb_strlen($res['query']) >= RMT_SUGGEST_MIN_CHARS) {
        rmt_search_log($res['query'], (int) $res['count']);
    }

    header('Content-Type: application/json; charset=utf-8');
    // Private and short: suggestions are cheap to recompute and a shared cache would hand one
    // person's typing to the next.
    header('Cache-Control: private, max-age=30');
    echo json_encode(rmt_suggest_public($res), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

/**
 * POST /suggest/click — which suggestion was taken, and where it sat.
 *
 * Fire and forget: the browser sends it with sendBeacon and navigates immediately. Analytics does
 * not get to stand between a person and the page they asked for.
 */
function suggest_click(array $a): void {
    // A beacon can carry a form field, so it carries the same CSRF token every other POST does.
    // Without it this is an open endpoint for writing rows into an analytics table from any page
    // on the internet, which is a small hole but a pointless one to leave.
    csrf_check();
    if (!rmt_rate_ok('suggest_click', rmt_client_ip(), 120, 60)) {
        http_response_code(204);
        return;
    }
    $q = rmt_search_norm((string) ($_POST['q'] ?? ''));
    $type = (string) ($_POST['type'] ?? '');
    $id = (string) ($_POST['id'] ?? '');
    $pos = (int) ($_POST['position'] ?? 0);
    if ($q !== '' && $type !== '') rmt_search_log_click($q, $type, $id, $pos);
    http_response_code(204);
}

function search(array $a): void {
    $qs = trim((string)($_GET['q'] ?? ''));
    $dests=$trips=$guides=$reviews=$people=$posts=$collections=$places=$talk=$activities=[];
    $me = current_user();

    /* City context. "Time Out Market" means the one in Lisbon when the reader is reading about
       Lisbon, and full text ranking has no idea about that: it scores a name against a name.

       The context is whichever is true first: a city named in the URL, because that is the reader
       saying it out loud; then the city they are going to soonest, because somebody with Lisbon
       dates in a fortnight is asking about Lisbon. It REORDERS what the search already found and
       never adds a row, so nothing here can widen what somebody may see. */
    $inSlug = trim((string) ($_GET['in'] ?? ''));
    $ctx = null;
    if ($inSlug !== '') $ctx = q_one('SELECT id, name, slug FROM destinations WHERE slug = ?', [$inSlug]);
    if (!$ctx && $me) {
        $ctx = q_one("SELECT d.id, d.name, d.slug
                        FROM trips t JOIN destinations d ON d.id = t.destination_id
                       WHERE t.user_id = ? AND t.status = 'published'
                         AND t.date_to IS NOT NULL AND t.date_to >= ?
                    ORDER BY t.date_from LIMIT 1", [(int) $me['id'], date('Y-m-d')]);
    }
    $ctxId = $ctx ? (int) $ctx['id'] : 0;

    if ($qs !== '') {
        $driver = $GLOBALS['config']['db_driver'];
        /* Trips are the one searchable type that carries a visibility, and this page did not read
           it: a trip marked "only you" was findable by typing a word from it into the search box.
           Third place this has been wrong, after the feed and the photo walls, which is why the
           clause is a function and why the test plants a canary in all of them. */
        [$tripVis, $tripVisArgs] = rmt_plan_visibility_sql('t', $me);
        if ($driver === 'pgsql') {
            $tsq = "plainto_tsquery('english', ?)";
            $dests = q_all("SELECT * FROM destinations WHERE search_vector @@ $tsq
                            ORDER BY ts_rank(search_vector, $tsq) DESC LIMIT 10", [$qs,$qs]);
            $trips = q_all("SELECT t.*,d.slug dest_slug FROM trips t LEFT JOIN destinations d ON d.id=t.destination_id
                            WHERE t.status='published' AND $tripVis AND t.search_vector @@ $tsq
                            ORDER BY ts_rank(t.search_vector, $tsq) DESC LIMIT 10",
                           array_merge($tripVisArgs, [$qs, $qs]));
            $guides = q_all("SELECT * FROM guides WHERE status='published' AND search_vector @@ $tsq
                             ORDER BY ts_rank(search_vector, $tsq) DESC LIMIT 10", [$qs,$qs]);
            $reviews = q_all("SELECT r.*,d.slug dest_slug,d.name dest_name FROM reviews r LEFT JOIN destinations d ON d.id=r.destination_id
                              WHERE r.status='published' AND r.search_vector @@ $tsq
                              ORDER BY ts_rank(r.search_vector, $tsq) DESC LIMIT 10", [$qs,$qs]);
            $posts = q_all("SELECT * FROM blog_posts WHERE status='published' AND search_vector @@ $tsq
                            ORDER BY ts_rank(search_vector, $tsq) DESC LIMIT 10", [$qs,$qs]);
            $collections = q_all("SELECT * FROM collections WHERE status='published' AND search_vector @@ $tsq
                                  ORDER BY ts_rank(search_vector, $tsq) DESC LIMIT 10", [$qs,$qs]);
            /* The city comes first INSIDE the query rather than after it. Reordering ten rows
               cannot promote a Paris hotel that global ranking never returned, which is exactly
               what happened: searching "hotel" while reading about Paris led with Lisbon. */
            $places = q_all("SELECT p.*, d.name dest_name, d.country dest_country FROM places p
                             JOIN destinations d ON d.id=p.destination_id
                             WHERE p.status='active' AND p.search_vector @@ $tsq
                             ORDER BY CASE WHEN p.destination_id = ? THEN 0 ELSE 1 END,
                                      ts_rank(p.search_vector, $tsq) DESC LIMIT 10",
                            [$qs, $ctxId, $qs]);
        } else {
            $dests = q_all("SELECT d.* FROM destinations d JOIN destinations_fts f ON f.rowid=d.id
                            WHERE destinations_fts MATCH ? ORDER BY rank LIMIT 10", [$qs]);
            $trips = q_all("SELECT t.*,dd.slug dest_slug FROM trips t JOIN trips_fts f ON f.rowid=t.id
                            LEFT JOIN destinations dd ON dd.id=t.destination_id
                            WHERE trips_fts MATCH ? AND t.status='published' AND $tripVis
                            ORDER BY rank LIMIT 10", array_merge([$qs], $tripVisArgs));
            $guides = q_all("SELECT g.* FROM guides g JOIN guides_fts f ON f.rowid=g.id
                             WHERE guides_fts MATCH ? AND g.status='published' ORDER BY rank LIMIT 10", [$qs]);
            $reviews = q_all("SELECT r.*,dd.slug dest_slug,dd.name dest_name FROM reviews r JOIN reviews_fts f ON f.rowid=r.id
                              LEFT JOIN destinations dd ON dd.id=r.destination_id
                              WHERE reviews_fts MATCH ? AND r.status='published' ORDER BY rank LIMIT 10", [$qs]);
            $posts = q_all("SELECT p.* FROM blog_posts p JOIN blog_posts_fts f ON f.rowid=p.id
                            WHERE blog_posts_fts MATCH ? AND p.status='published' ORDER BY rank LIMIT 10", [$qs]);
            $collections = q_all("SELECT c.* FROM collections c JOIN collections_fts f ON f.rowid=c.id
                                  WHERE collections_fts MATCH ? AND c.status='published' ORDER BY rank LIMIT 10", [$qs]);
            $places = q_all("SELECT p.*, dd.name dest_name, dd.country dest_country FROM places p
                             JOIN places_fts f ON f.rowid=p.id
                             JOIN destinations dd ON dd.id=p.destination_id
                             WHERE places_fts MATCH ? AND p.status='active'
                             ORDER BY CASE WHEN p.destination_id = ? THEN 0 ELSE 1 END, rank
                             LIMIT 10", [$qs, $ctxId]);
        }
        /* And the places found by the KIND somebody typed. Full text runs over a name and an
           address, so "museum tokyo" finds the one Tokyo museum with an English name and none of
           the eleven called something in Japanese. Appended rather than merged into the ranking:
           a place whose name you actually typed still comes first. */
        /* Three ways to find a place, in the order of how sure each one is, and every row is
           checked against what is already on the list so nothing appears twice.

           The third exists because full text lexes whole words and matches the name as written,
           so "Rijks" and "Museu Geologico" both answered with nothing at all while the suggestion
           box had been finding them since the day it shipped. Same normalised match, same accent
           folding, run once here rather than reinvented. */
        if (count($places) < 10) {
            $have = array_flip(array_map(static fn(array $r) => (int) $r['id'], $places));
            /* Name before kind, and the order is the whole point.
               "Park Guell" and "Time Out Market" both contain a word that is also a category, so
               the category pass ran first and filled all ten slots with every park and every
               market in alphabetical order. Amstelpark led a search for Park Guell, which never
               appeared at all. Somebody typing a name means the place; somebody typing "parks"
               means the category; the name pass is the more certain of the two and now goes
               first. */
            foreach ([rmt_places_by_name_norm($qs, $ctxId, 10),
                      rmt_places_by_kind_words($qs, $ctxId, 10)] as $more) {
                foreach ($more as $row) {
                    if (isset($have[(int) $row['id']])) continue;
                    $have[(int) $row['id']] = true;
                    $places[] = $row;
                    if (count($places) >= 10) break 2;
                }
            }
        }
        // People: usernames/display names are short strings where substring matching is what
        // users actually expect ("mar" finding "maya_wanders") — full-text stemming would miss
        // that, so this stays LIKE-based on purpose.
        $like = '%'.mb_strtolower($qs).'%';
        /* Blocks apply here as they do everywhere else people are listed. Somebody who blocked you
           should not be findable by typing their name, and neither should somebody you blocked. */
        $blockSql = '1=1'; $blockArgs = [];
        if ($me) { [$blockSql] = rmt_match_block_sql('u.id'); $blockArgs = [(int) $me['id'], (int) $me['id']]; }
        $people = q_all("SELECT u.id, u.username, p.display_name, p.avatar_url, p.home_city FROM users u
                         LEFT JOIN profiles p ON p.user_id=u.id
                         WHERE u.status='active' AND " . rmt_not_qa_sql() . " AND (LOWER(u.username) LIKE ? OR LOWER(p.display_name) LIKE ?)
                           AND $blockSql
                         LIMIT 10", array_merge([$like, $like], $blockArgs));
        /* Talk is searched with LIKE rather than the full-text index the long-form types use. A
           post is a few sentences somebody typed in a hurry: stemming buys little on that length,
           and a missing FTS row would silently hide a whole content type from search. */
        $talk = q_all("SELECT p.id, p.user_id, p.body, p.created_at, u.username, d.name dest_name
                         FROM posts p JOIN users u ON u.id=p.user_id
                    LEFT JOIN destinations d ON d.id=p.destination_id
                        WHERE p.status='published' AND u.status='active' AND LOWER(p.body) LIKE ?
                     ORDER BY p.created_at DESC LIMIT 10", [$like]);
        /* Search is one more list of what people wrote, so blocks and hides apply to it too. */
        $searcher = current_user();
        if ($searcher) {
            $talk = rmt_without_hidden(rmt_without_blocked($talk, (int) $searcher['id']), (int) $searcher['id'], 'post');
        }
    }
    /* Plans are searchable too, which is what makes "benfica" or "sintra" a useful thing to type
       into this site: it finds the people who are going, not only the pages about the place. LIKE
       rather than full text, for the same reason talk uses it: a plan is a handful of words, and a
       missing index row would hide a whole content type silently. */
    if ($qs !== '') {
        [$actVisSearch, $actVisSearchArgs] = rmt_activity_visible_sql('a', $me);
        $activities = q_all("SELECT a.id, a.title, a.day, a.start_time, a.category, a.trip_id, a.destination_id,
                                    a.location_text, t.slug trip_slug, u.username,
                                    d.name dest_name, d.slug dest_slug
                               FROM trip_activities a
                               JOIN trips t ON t.id = a.trip_id
                               JOIN users u ON u.id = a.user_id AND u.status = 'active'
                          LEFT JOIN destinations d ON d.id = a.destination_id
                              WHERE a.status = 'published' AND t.status = 'published'
                                AND $tripVis AND $actVisSearch
                                AND (LOWER(a.title) LIKE ? OR LOWER(COALESCE(a.location_text,'')) LIKE ?)
                           ORDER BY CASE WHEN a.day IS NULL THEN 1 ELSE 0 END, a.day, a.id DESC
                              LIMIT 10",
                            array_merge($tripVisArgs, $actVisSearchArgs, [$like, $like]));
    } else {
        $activities = [];
    }


    /* Places whose category is the word that was typed, in the city being read about. "museum" in
       Barcelona finds nothing by name, because every museum there is called Museu, and the category
       is the word this site already holds in the reader's language. Merged in front, deduplicated,
       and capped, so it improves the ten rows rather than replacing them. */
    if ($ctxId > 0 && $qs !== '') {
        $byCat = rmt_places_by_category_term($ctxId, $qs, 6);
        if ($byCat) {
            $seenPlace = [];
            $merged = [];
            foreach (array_merge($byCat, $places) as $pl) {
                $pid = (int) ($pl['id'] ?? 0);
                if ($pid === 0 || isset($seenPlace[$pid])) continue;
                $seenPlace[$pid] = true;
                $merged[] = $pl;
            }
            $places = array_slice($merged, 0, 10);
        }
    }

    /* Which list leads.
       The order used to be fixed: travelers, then cities, then places, and so on down. Type
       "Sagrada Familia" and the answer was the sixth heading, under two empty ones. The sections
       are the same sections with the same contents; they are simply put in the order of how well
       their best row answers what was actually typed, and a tie keeps the order they had, which is
       the order that is right when nothing matches by name. */
    $sectionOrder = rmt_search_section_order($qs, [
        'people'      => array_map(static fn($r) => (string) ($r['display_name'] ?: $r['username']), $people),
        'dests'       => array_column($dests, 'name'),
        'places'      => array_column($places, 'name'),
        'reviews'     => array_map(static fn($r) => (string) ($r['title'] ?: $r['subject_name']), $reviews),
        'trips'       => array_column($trips, 'title'),
        'guides'      => array_column($guides, 'title'),
        'activities'  => array_column($activities, 'title'),
        'talk'        => [],
        'posts'       => array_column($posts, 'title'),
        'collections' => array_column($collections, 'title'),
    ]);

    // A search results page is a view of the index we already have, in somebody's words.
    $events = ($qs !== '' && function_exists('rmt_acq_events_for_query')) ? rmt_acq_events_for_query($qs) : [];
    view('search', compact('ctx','qs','dests','places','trips','guides','reviews','people','posts','collections','talk','activities','sectionOrder','events'), [
        'title'=>($qs!==''?('Search: '.$qs.' | '):'Search | ').'RuinMyTrip',
        'description'=>'Search destinations, places, trips, reviews, guides, collections, blog posts, and travelers across RuinMyTrip.',
        // Never a page in the index. A results page is a view of content we already publish, in
        // somebody else's words, and one per query is an infinite set of near-duplicates.
        'robots' => rmt_robots_for(rmt_indexable('search')),
    ]);
}

/** POST /push/subscribe — a device registers for push. Form-encoded, CSRF like every other write. */
function push_subscribe(array $a): void {
    require_login(); csrf_check(); $me = current_user();
    header('Content-Type: application/json');
    if (!rmt_push_enabled()) { echo json_encode(['ok' => false, 'error' => 'push_disabled']); exit; }
    $ok = rmt_push_subscribe((int) $me['id'], input('endpoint'), input('p256dh'), input('auth'),
                             (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    echo json_encode(['ok' => $ok]); exit;
}

/** POST /push/unsubscribe */
function push_unsubscribe(array $a): void {
    require_login(); csrf_check(); $me = current_user();
    rmt_push_unsubscribe(input('endpoint'), (int) $me['id']);
    header('Content-Type: application/json');
    echo json_encode(['ok' => true]); exit;
}

/** GET /cron/push?key= — sweep anything the request-time flush did not reach (GET-created rows, retries). */
function cron_push(array $a): void {
    $key = (string) (getenv('CRON_KEY') ?: '');
    $given = rmt_cron_key_given();
    if ($key === '' || $given === '' || !hash_equals($key, $given)) not_found();
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex');
    echo 'sent=' . rmt_push_flush(200) . "\n";
    exit;
}

/** GET /invite — a member's personal link, who it brought, and the words to send with it. */
function invite_page(array $a): void {
    require_login(); $me = current_user();
    view('invite', [
        'me' => $me, 'link' => rmt_invite_link($me), 'message' => rmt_invite_message($me),
        'count' => rmt_invite_count((int) $me['id']), 'recent' => rmt_invite_recent((int) $me['id']),
    ], ['title' => 'Invite a traveler | RuinMyTrip', 'description' => 'Bring somebody who has a story about a trip that went sideways.',
        'robots' => 'noindex, follow']);
}

/**
 * Collapse repeats of the same thing on the same object into one row.
 *
 * "Three people liked your review" is the version nobody turns off; three separate lines saying
 * the same sentence with a different name is the version that teaches somebody to stop looking.
 * Only the kinds where a name is interchangeable are rolled: a like and a save. An ask to join, a
 * reply and a message are each addressed to the reader personally and stay one row each.
 *
 * The newest row of a group is kept, so its id, its read state and its position are the group's.
 *
 * @param list<array<string,mixed>> $items newest first
 * @return list<array<string,mixed>>
 */
function rmt_notifications_rollup(array $items): array {
    $rollable = ['like' => true, 'save' => true, 'helpful' => true];
    $out = [];
    $index = [];
    foreach ($items as $n) {
        $type = (string) $n['type'];
        if (!isset($rollable[$type])) { $out[] = $n; continue; }
        $key = $type . '|' . (string) $n['target_type'] . '|' . (int) $n['target_id'];
        if (!isset($index[$key])) {
            $n['others'] = 0;
            $n['also'] = [];
            $index[$key] = count($out);
            $out[] = $n;
            continue;
        }
        $at = $index[$key];
        $out[$at]['others'] = (int) $out[$at]['others'] + 1;
        // The second name is worth saying. After that it is a number.
        if (count($out[$at]['also']) < 1 && !empty($n['actor'])) $out[$at]['also'][] = (string) $n['actor'];
    }
    return $out;
}

function notifications(array $a): void {
    require_login(); $me = current_user();
    /* The actor's face comes with the row: a list of sentences all starting with a bold @name is
       read as text, and a list with faces in it is read as people. */
    $items = q_all("SELECT n.*, u.username actor, p.avatar_url actor_avatar
                      FROM notifications n
                 LEFT JOIN users u ON u.id = n.actor_id
                 LEFT JOIN profiles p ON p.user_id = n.actor_id
                     WHERE n.user_id = ? ORDER BY n.id DESC LIMIT 50", [(int)$me['id']]);
    /* Blocked in either direction: what they did before the block stops being news after it. */
    $items = rmt_without_blocked($items, (int) $me['id'], 'actor_id');
    /* Which of these were new when the page was asked for. The update below marks everything read,
       so without capturing it first the one thing the page is opened to find out, what is new, is
       destroyed by the act of looking. */
    /* Named unreadIds, not $unseen: view() extracts into its own scope and then requires the
       layout header, which sets its own $unseen for the nav badge. The header runs after the
       extract and before the page, so a page variable sharing that name is quietly replaced by an
       integer, and every row renders as already read. */
    $unreadIds = [];
    foreach ($items as $n) if (empty($n['read_at'])) $unreadIds[(int) $n['id']] = true;

    /* One event when an overlap notification is actually read, not when the page is opened: a page
       with nothing new on it is not somebody seeing an overlap. */
    foreach ($items as $n) {
        if (empty($n['read_at']) && (string) $n['type'] === RMT_MATCH_NOTIFY_TYPE) {
            rmt_track('overlap_notification_viewed');
            break;
        }
    }

    $items = rmt_notifications_rollup($items);

    /* Everything the plan rows need, in one query rather than two per row. A page of fifty
       notifications was a hundred round trips on a free instance, and the join lifecycle is the
       type that arrives in bursts, so this is the row that multiplies. */
    $actMap = [];
    $hasAct = false;
    foreach ($items as $n) if ((string) $n['target_type'] === 'activity') { $hasAct = true; break; }
    if ($hasAct) {
        /* Scoped through the member's own notifications rather than through a list of ids
           collected in PHP. It reads the same rows either way, and this way the scope is in the
           query, where the safety audit and the next person to read it can both see it. */
        foreach (q_all("SELECT a.id, a.title, a.day, a.cancelled_at, d.name dest_name
                          FROM trip_activities a
                          JOIN notifications n ON n.target_type = 'activity' AND n.target_id = a.id
                                              AND n.user_id = ?
                     LEFT JOIN destinations d ON d.id = a.destination_id
                         WHERE a.status = 'published'
                      GROUP BY a.id, a.title, a.day, a.cancelled_at, d.name",
                       [(int) $me['id']]) as $r) {
            $actMap[(int) $r['id']] = $r;
        }
    }
    db()->prepare("UPDATE notifications SET read_at=? WHERE user_id=? AND read_at IS NULL")->execute([date('Y-m-d H:i:s'),(int)$me['id']]);
    view('notifications', compact('items','me','unreadIds','actMap'), [
        'title' => 'Notifications | RuinMyTrip',
        'description' => 'Your RuinMyTrip activity.',
        'app_shell' => true,
    ]);
}

/**
 * Unsubscribe from the weekly digest email. Token-based (rmt_unsubscribe_verify), not
 * login-gated -- a signed-out recipient clicking a link in their inbox is exactly the case
 * this exists for.
 */
function unsubscribe_action(array $a): void {
    $uid = (int) ($_GET['u'] ?? 0);
    $token = (string) ($_GET['t'] ?? '');
    $ok = $uid > 0 && rmt_unsubscribe_verify($uid, $token);
    if ($ok) {
        /* Same reason as the profile editor: a member with no row would be told they had
           unsubscribed and would keep getting the email. */
        rmt_profile_ensure($uid);
        db()->prepare('UPDATE profiles SET digest_opt_out=1 WHERE user_id=?')->execute([$uid]);
    }
    view('unsubscribe', ['ok' => $ok], [
        'title' => 'Unsubscribe | RuinMyTrip',
        'description' => 'Manage RuinMyTrip email preferences.',
    ]);
}

/* ---------- forms & writes ---------- */
function trip_new_form(array $a): void {
    rmt_track_once('trip_create_started', ['source' => 'trip']);
    /* Signed out, the trip comes first and the account after it. Every "post your dates" link on
       the site points here, and this used to be a sign in wall. */
    if (!is_logged_in()) {
        $q = ['cta' => 'cta_dates'];
        if ((int) input('destination_id') > 0) $q['destination_id'] = (int) input('destination_id');
        foreach (['date_from' => 'from', 'date_to' => 'to'] as $k => $to) if (input($k) !== '') $q[$to] = (string) input($k);
        redirect('/plan?' . http_build_query($q));
    }
    require_login();
    view('trip_new', ['dests'=>all_dests(),'errors'=>[]], ['title'=>'Share a trip | RuinMyTrip','description'=>'Post a trip story with photos.']);
}
/**
 * Validate a submitted trip. Shared by trip_create and trip_edit_submit so the two rule sets
 * can never drift apart.
 * @return array{ok:bool, errors:string[], data:array<string,mixed>}
 */
function rmt_trip_validate(array $in): array {
    $errors = [];
    $title = (string) ($in['title'] ?? '');
    $body = (string) ($in['body'] ?? '');
    $dest = (int) ($in['destination_id'] ?? 0);
    $cover = trim((string) ($in['cover_url'] ?? ''));
    $visited = (string) ($in['visited_on'] ?? '');

    /* What a trip minimally is.

       This used to demand a five character title and a twenty character story, which meant the
       sentence the whole product is built around, "I am going to Lisbon on the 3rd", could not be
       posted on the page called Share a trip. Somebody with dates and no story had to invent a
       paragraph or give up, and most people give up.

       A trip is now valid when it is EITHER a plan (a city and both dates) OR a story (a title and
       something written). A plan with nothing written gets its title from the city and the dates,
       the way rmt_plan_upsert has always titled one, so nothing downstream sees an untitled row. */
    $from0 = trim((string) ($in['date_from'] ?? ''));
    $to0   = trim((string) ($in['date_to'] ?? ''));
    $isPlan = $dest > 0 && $from0 !== '' && $to0 !== '';

    if (!$isPlan) {
        if (strlen($title) < 5) {
            $errors[] = 'Pick a city and both dates, or give your trip a title (5+ characters).';
        }
        if (strlen($body) < 20) {
            $errors[] = 'Pick a city and both dates, or add a bit more to your story (20+ characters).';
        }
    } elseif ($title !== '' && strlen($title) < 5) {
        $errors[] = 'That title is too short (5+ characters), or leave it blank and we will name it.';
    } elseif ($body !== '' && strlen($body) < 20) {
        $errors[] = 'That story is very short. Write a bit more, or leave it blank for now.';
    }
    if (mb_strlen($title) > 140) $errors[] = 'That title is too long.';
    if (mb_strlen($body) > 20000) $errors[] = 'That story is too long.';
    // Same restriction as profile photos: an unvalidated URL rendered into <img src> is a
    // javascript:/data: delivery vector.
    if ($cover !== '' && (!filter_var($cover, FILTER_VALIDATE_URL) || !preg_match('#^https://#i', $cover))) {
        $errors[] = 'Cover photo URL must be a full https:// web address.';
    }
    if ($dest > 0 && !dest_by_id($dest)) $errors[] = 'That destination does not exist.';
    if ($visited !== '' && (strtotime($visited) === false || strtotime($visited) > time())) {
        $errors[] = 'That trip date is not valid.';
    }

    /* Dates and visibility, which the form never asked for because a trip used to be a story about
       something already over. A trip is the container now: it can be one you are going on, and the
       dates are what put it in front of the other travelers who will be there. Both dates or
       neither -- half a range tells nobody anything. */
    $from = trim((string) ($in['date_from'] ?? ''));
    $to   = trim((string) ($in['date_to'] ?? ''));
    $fromTs = $from !== '' ? strtotime($from) : false;
    $toTs   = $to !== '' ? strtotime($to) : false;
    if (($from !== '') !== ($to !== '')) {
        $errors[] = 'Give both the day you arrive and the day you leave, or neither.';
    } elseif ($from !== '' && ($fromTs === false || $toTs === false
        || date('Y-m-d', $fromTs) !== $from || date('Y-m-d', $toTs) !== $to)) {
        $errors[] = 'Those dates are not real dates.';
    } elseif ($from !== '' && $toTs < $fromTs) {
        $errors[] = 'The day you leave cannot be before the day you arrive.';
    } elseif ($from !== '' && (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days > 400) {
        $errors[] = 'Choose a stay of 400 nights or fewer.';
    }
    /* How they are travelling this time, from the same four words a profile uses rather than a
       second vocabulary meaning the same thing. Unanswered is a real answer and stays null: the
       card falls back to the profile, and a blank is never filled in on somebody's behalf. */
    $style = (string) ($in['travel_style'] ?? '');
    if ($style !== '' && !isset(RMT_TRAVEL_STYLES[$style])) $style = '';

    /* Whether they want to be introduced to the people whose dates land on theirs. Three states,
       and the third one is the point: null is unstated and behaves the way the site always has,
       1 is yes, 0 is a no that every match list has to honour. */
    $meet = array_key_exists('open_to_meeting', $in) ? (string) $in['open_to_meeting'] : '';
    $meetVal = $meet === '' ? null : ($meet === '1' ? 1 : 0);

    /* Name it after the city and the dates when nobody named it, which is what a person would
       say out loud: "Lisbon, 3 to 10 October". Same helper the plan form has always used. */
    if (trim($title) === '' && $isPlan && function_exists('rmt_plan_title')) {
        $title = rmt_plan_title($dest, date('Y-m-d', (int) strtotime($from0)), date('Y-m-d', (int) strtotime($to0)));
    }

    // An older form that only knows visited_on still works: one day is a range of one day.
    if (!$fromTs && $visited !== '' && strtotime($visited)) {
        $fromTs = $toTs = strtotime($visited);
    }

    $vis = (string) ($in['visibility'] ?? 'public');
    if (!in_array($vis, RMT_PLAN_VISIBILITIES, true)) $vis = 'public';

    // The kind of trip, so travel buddy searches for a road trip or a resort week find it.
    $tripType = (string) ($in['trip_type'] ?? '');
    if (!defined('RMT_BUDDY_TYPES') || !isset(RMT_BUDDY_TYPES[$tripType])) $tripType = '';

    return ['ok' => !$errors, 'errors' => $errors, 'data' => [
        'title' => $title, 'body' => $body, 'destination_id' => $dest ?: null,
        'cover_url' => $cover, 'visited_on' => $visited ?: null,
        'date_from' => $fromTs !== false ? date('Y-m-d', $fromTs) : null,
        'date_to'   => $toTs !== false ? date('Y-m-d', $toTs) : null,
        'visibility' => $vis,
        'travel_style' => $style ?: null,
        'open_to_meeting' => $meetVal,
        'trip_type' => $tripType ?: null,
    ]];
}

/**
 * POST /trip/{id}/going-too -- copy somebody's dates into a plan of your own.
 *
 * The site could already tell you that a stranger's trip overlapped yours and then left you to
 * type the same dates into a different form. This is that form, pressed once.
 */
/**
 * POST /trip/{id}/invite -- ask somebody to help plan this trip.
 *
 * Everything that could go wrong is decided in rmt_trip_invite(), in one place, because an
 * invitation is a write to somebody else's notifications and a block has to hold here as it does
 * everywhere else.
 */
/**
 * POST /trip/{id}/photos -- a photograph from anybody planning the trip.
 *
 * Photographs used to go through the trip form, which is the owner's. On a trip two people are
 * planning, and especially on a trip two people are ON, the person with the picture is as often
 * the one who was invited. The photo is recorded against whoever uploaded it, like every other
 * photograph on the site.
 */
function trip_photos_add(array $a): void {
    require_verified_email(); csrf_check();
    $me = current_user();
    $t = q_one("SELECT * FROM trips WHERE id = ? AND status = 'published'", [(int) $a['id']]);
    if (!$t) not_found();
    if (!rmt_trip_can_edit($t, $me)) forbidden('Only the travelers planning this trip can add to it.');

    $errors = rmt_attach_trip_photos((int) $t['id'], (int) $me['id']);
    flash($errors ? implode(' ', $errors) : 'Added.');
    redirect('/trip/' . (int) $t['id'] . '/' . (string) $t['slug'] . '#photos');
}

function trip_invite(array $a): void {
    require_verified_email(); csrf_check();
    $me = current_user();
    $t = q_one("SELECT * FROM trips WHERE id = ? AND status = 'published'", [(int) $a['id']]);
    if (!$t) not_found();
    $res = rmt_trip_invite($t, $me, (string) input('username'));
    flash($res['ok'] ? 'Invitation sent.' : (string) $res['error']);
    redirect('/trip/' . (int) $t['id'] . '/' . (string) $t['slug'] . '#who');
}

/** POST /trip/{id}/invite/answer -- yes or no. A no is remembered rather than forgotten. */
function trip_invite_answer(array $a): void {
    require_login(); csrf_check();
    $me = current_user();
    $t = q_one("SELECT * FROM trips WHERE id = ? AND status = 'published'", [(int) $a['id']]);
    if (!$t) not_found();
    $yes = (string) input('answer') === 'yes';
    if (!rmt_trip_invite_answer((int) $t['id'], (int) $me['id'], $yes)) {
        flash('That invitation is no longer open.');
        redirect('/feed');
    }
    flash($yes ? 'You are on the trip.' : 'Declined.');
    // A no should not leave somebody sitting on a page they can no longer see.
    redirect($yes ? '/trip/' . (int) $t['id'] . '/' . (string) $t['slug'] : '/feed');
}

/** POST /trip/{id}/member/remove -- the owner removes somebody, or somebody leaves. */
function trip_member_remove(array $a): void {
    require_login(); csrf_check();
    $me = current_user();
    $t = q_one("SELECT * FROM trips WHERE id = ? AND status = 'published'", [(int) $a['id']]);
    if (!$t) not_found();
    $who = (int) input('user_id');
    $res = rmt_trip_member_remove($t, $me, $who);
    flash($res['ok'] ? ($who === (int) $me['id'] ? 'You left the trip.' : 'Removed.')
                     : (string) $res['error']);
    if ($res['ok'] && $who === (int) $me['id'] && !rmt_trip_visible_to($t, $me)) redirect('/feed');
    redirect('/trip/' . (int) $t['id'] . '/' . (string) $t['slug'] . '#who');
}

function trip_going_too(array $a): void {
    require_verified_email(); csrf_check();
    $me = current_user();
    $t = q_one("SELECT * FROM trips WHERE id=? AND status='published'", [(int) $a['id']]);
    if (!$t) not_found();
    // You can only copy dates off a trip you are allowed to be reading in the first place.
    if (!rmt_trip_visible_to($t, $me)) not_found();
    if (rmt_blocked_from((int) $me['id'], 'trip', (int) $t['id'])) {
        flash('You cannot do that.');
        redirect(rmt_return_to('/trip/' . (int) $t['id']));
    }
    /* "Going too" on a stranger's trip notifies them and puts you both in each other's matches,
       which is the doorway to a meeting: 18+ on both sides, as for travel buddies. */
    if ((int) $t['user_id'] !== (int) $me['id']) {
        if (!can_host_meetups($me)) rmt_adult_gate($me, '/trip/' . (int) $t['id'], 'Meeting other travelers is 18+.', '/trip/' . (int) $t['id']);
        if (!rmt_user_is_adult((int) $t['user_id'])) {
            flash('That is not available.');
            redirect(rmt_return_to('/trip/' . (int) $t['id']));
        }
    }
    $r = rmt_plan_join($t, $me);
    flash($r['ok']
        ? 'Your dates are posted. You will see each other on the city page and in matches.'
        : $r['error']);
    redirect(rmt_return_to('/trip/' . (int) $t['id']));
}

/**
 * Write one validated trip and everything that hangs off it. Returns the new id.
 *
 * Pulled out of trip_create() so the deferred path can use it too: a trip posted before the
 * confirmation email came back is held in the session and written by this same function the
 * moment the address is confirmed, rather than the member's work being thrown away.
 *
 * @param array $d output of rmt_trip_validate()
 */
function rmt_trip_create_row(int $userId, array $d): int {
    $dest = $d['destination_id'] ? dest_by_id($d['destination_id']) : null;
    $cover = $d['cover_url'] ?: ($dest['hero_url'] ?? '');
    $id = (int) q_run("INSERT INTO trips (user_id,destination_id,title,slug,body,cover_url,visited_on,
                                         date_from,date_to,visibility,travel_style,open_to_meeting,trip_type,
                                         verified,status,created_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'published', ?)",
        [$userId, $d['destination_id'], $d['title'], slugify($d['title']), $d['body'], $cover,
         $d['visited_on'], $d['date_from'], $d['date_to'], $d['visibility'],
         $d['travel_style'] ?? null, $d['open_to_meeting'] ?? null, $d['trip_type'] ?? null, 0, date('Y-m-d H:i:s')]);
    rmt_sync_tags('trip', $id, $d['title'], $d['body']);
    /* Here rather than in trip_create(), so a trip held back for email confirmation and written
       the moment it arrives is counted once, on the same line, as one that published straight
       away. A funnel that missed exactly the new members is the wrong funnel. */
    rmt_track('trip_created', ['source' => 'trip', 'destination_id' => $d['destination_id'] ?: null]);
    /* The people already holding dates in that city are the ones this trip is news to. It was
       wired to the old /going form and to nothing else, so every trip posted through the form
       people actually use told nobody at all. Here, in the row writer, so a trip held for email
       confirmation tells them at the moment it goes live rather than never. */
    if (!empty($d['destination_id']) && !empty($d['date_from']) && !empty($d['date_to'])) {
        $sent = rmt_match_notify($userId, $id, (int) $d['destination_id'],
                                 (string) $d['date_from'], (string) $d['date_to'],
                                 (string) ($d['visibility'] ?? 'public'));
        if ($sent > 0) rmt_track('overlap_notification_created', ['destination_id' => (int) $d['destination_id']]);
        // And the travel buddy posts it lands on, whose owners have no trip row for the above to find.
        if (function_exists('rmt_buddy_notify_matches')) rmt_buddy_notify_matches('trip', $id);
    }
    rmt_notify_mentions('trip', $id, $userId, [], $d['title'], $d['body']);
    return $id;
}

function trip_create(array $a): void {
    /* The gate stays exactly where it was: a trip is not published by somebody whose address has
       not come back. What changed is what happens to the work. It used to be discarded, so a
       member who signed up two minutes earlier, chose a city, typed their dates and wrote a
       paragraph was bounced to a page about email with all of it gone. Now it is validated here,
       held, and written the instant the address is confirmed. */
    require_login(); csrf_check(); $me = current_user();
    if (!email_is_verified($me)) {
        $hold = rmt_trip_validate($_POST);
        if ($hold['ok']) {
            rmt_pending_stash(['trip' => $_POST]);
            flash('Your trip is saved. It goes live the moment you confirm your email address.');
        } else {
            flash('Confirm your email address before posting. Check your inbox for the link.');
        }
        redirect('/verify-email');
    }
    if (!rmt_submit_ok('trip_new', input('_submit'))) {
        flash('That trip was already submitted.'); redirect('/'); return;
    }
    if (!rmt_rate_ok('trip_create', (string)$me['id'], 20, 3600)) {
        view('trip_new', ['dests'=>all_dests(),'errors'=>['You are posting very fast. Try again later.']],
             ['title'=>'Share a trip | RuinMyTrip']); return;
    }
    $v = rmt_trip_validate($_POST);
    if (!$v['ok']) {
        view('trip_new', ['dests'=>all_dests(),'errors'=>$v['errors']], ['title'=>'Share a trip | RuinMyTrip']); return;
    }
    $d = $v['data'];
    /* The same city on the same two dates, posted twice. The one-use submit token already stops a
       double click; this stops the other version, which is somebody going back, not seeing their
       trip and posting it again. Two identical trips are never what anybody meant, and on the
       matching page they read as "and 1 other trip", which is a lie made of a mistake. */
    if (!empty($d['destination_id']) && !empty($d['date_from'])) {
        $dupe = q_one("SELECT id, slug FROM trips
                        WHERE user_id = ? AND destination_id = ? AND date_from = ? AND date_to = ?
                          AND status = 'published'",
                      [(int) $me['id'], (int) $d['destination_id'], $d['date_from'], $d['date_to']]);
        if ($dupe) {
            flash('You have already posted that trip. Here is who else will be there.');
            redirect('/matches?new=' . (int) $dupe['id']);
        }
    }
    $id = rmt_trip_create_row((int) $me['id'], $d);
    // Photo failures must never be silent, and must never cost the user their written story --
    // same rule as reviews (rmt_attach_review_photos).
    $photoErrors = rmt_attach_trip_photos($id, (int)$me['id']);
    $msg = 'Trip published.';
    if ($photoErrors) $msg .= ' Some photos were not added: ' . implode(' ', array_unique($photoErrors));
    flash($msg);
    rmt_seo_announce('/trip/'.$id.'/'.slugify($d['title']));
    /* The answer to "I am going here" is "here is who else is", and it is worth nothing a day
       later on a page nobody goes back to. A trip with a city and dates lands on the people it
       just put this traveler in front of; a trip that is only a story has nobody to show, so it
       lands on itself, which is where its photographs and its text are. */
    if (!empty($d['destination_id']) && !empty($d['date_from'])) {
        redirect('/matches?new=' . $id);
    }
    redirect('/trip/'.$id.'/'.slugify($d['title']));
}

function trip_edit_form(array $a): void {
    require_login();
    $t = q_one('SELECT * FROM trips WHERE id=?', [(int)$a['id']]);
    if (!$t) not_found();
    /* The trip form carries the dates, the story and, critically, who may see it. Somebody invited
       to help plan a holiday adds plans, places and photographs; they do not get to publish it. */
    if (!rmt_trip_can_admin($t, current_user())) { forbidden('That is not your trip.'); }
    $photos = q_all('SELECT * FROM trip_photos WHERE trip_id=? ORDER BY sort, id', [(int)$t['id']]);
    view('trip_edit', ['t'=>$t, 'dests'=>all_dests(), 'errors'=>[], 'photos'=>$photos],
         ['title'=>'Edit trip | RuinMyTrip']);
}

function trip_edit_submit(array $a): void {
    require_login(); csrf_check();
    $t = q_one('SELECT * FROM trips WHERE id=?', [(int)$a['id']]);
    if (!$t) not_found();
    /* The trip form carries the dates, the story and, critically, who may see it. Somebody invited
       to help plan a holiday adds plans, places and photographs; they do not get to publish it. */
    if (!rmt_trip_can_admin($t, current_user())) { forbidden('That is not your trip.'); }

    $v = rmt_trip_validate($_POST);
    if (!$v['ok']) {
        $photos = q_all('SELECT * FROM trip_photos WHERE trip_id=? ORDER BY sort, id', [(int)$t['id']]);
        view('trip_edit', ['t'=>array_merge($t, $_POST), 'dests'=>all_dests(), 'errors'=>$v['errors'], 'photos'=>$photos],
             ['title'=>'Edit trip | RuinMyTrip']); return;
    }
    $d = $v['data'];
    $dest = $d['destination_id'] ? dest_by_id($d['destination_id']) : null;
    $cover = $d['cover_url'] ?: ($dest['hero_url'] ?? $t['cover_url']);
    $slug = slugify($d['title']);
    db()->prepare("UPDATE trips SET destination_id=?, title=?, slug=?, body=?, cover_url=?, visited_on=?,
                                   date_from=?, date_to=?, visibility=?, trip_type=?, updated_at=? WHERE id=?")
        ->execute([$d['destination_id'], $d['title'], $slug, $d['body'], $cover, $d['visited_on'],
                   $d['date_from'], $d['date_to'], $d['visibility'], $d['trip_type'],
                   date('Y-m-d H:i:s'), (int)$t['id']]);
    rmt_sync_tags('trip', (int)$t['id'], $d['title'], $d['body']);
    rmt_notify_mentions('trip', (int)$t['id'], (int)current_user()['id'], [], $d['title'], $d['body']);
    /* Dates moved, so the overlaps this trip caused have to be re-asked in both directions. The
       people it still lands on keep what they were sent, the people it no longer lands on have
       theirs taken back if they have not read it, and anybody it lands on for the first time is
       told. rmt_match_notify() is idempotent per recipient per trip, so the ones who already know
       are not told twice. */
    $rmtMoved = (string) ($d['date_from'] ?? '')    !== (string) ($t['date_from'] ?? '')
             || (string) ($d['date_to'] ?? '')      !== (string) ($t['date_to'] ?? '')
             || (int)    ($d['destination_id'] ?? 0) !== (int)    ($t['destination_id'] ?? 0)
             || (string) ($d['visibility'] ?? '')    !== (string) ($t['visibility'] ?? 'public');
    if ($rmtMoved) {
        $rmtOpen = !empty($d['destination_id']) && !empty($d['date_from']) && !empty($d['date_to'])
                   && (string) $d['visibility'] === 'public';
        $still = $rmtOpen
            ? rmt_trip_match_user_ids((int) $t['user_id'], (int) $d['destination_id'],
                                      (string) $d['date_from'], (string) $d['date_to'])
            : [];
        rmt_match_notify_clear((int) $t['id'], $still);
        if ($still) {
            $sent = rmt_match_notify((int) $t['user_id'], (int) $t['id'], (int) $d['destination_id'],
                                     (string) $d['date_from'], (string) $d['date_to'], (string) $d['visibility']);
            if ($sent > 0) rmt_track('overlap_notification_created', ['destination_id' => (int) $d['destination_id']]);
        }
        if ($rmtOpen && function_exists('rmt_buddy_notify_matches')) rmt_buddy_notify_matches('trip', (int) $t['id']);
    }
    /* Captions on photos already attached. A caption is the difference between a photograph and
       an image, and until now there was nowhere at all to type one. */
    foreach ((array) ($_POST['caption'] ?? []) as $pid => $cap) {
        $pid = (int) $pid;
        if ($pid < 1) continue;
        $own = q_one('SELECT id FROM trip_photos WHERE id = ? AND trip_id = ?', [$pid, (int) $t['id']]);
        if (!$own) continue;
        $cap = trim((string) $cap);
        db()->prepare('UPDATE trip_photos SET caption = ? WHERE id = ?')
            ->execute([$cap === '' ? null : mb_substr($cap, 0, 300), $pid]);
    }
    $photoErrors = rmt_attach_trip_photos((int)$t['id'], (int)current_user()['id']);

    // Remove any photos the author unticked.
    foreach ((array)($_POST['remove_photo'] ?? []) as $pid) {
        $ph = q_one('SELECT * FROM trip_photos WHERE id=? AND trip_id=?', [(int)$pid, (int)$t['id']]);
        if ($ph) {
            db()->prepare('DELETE FROM trip_photos WHERE id=?')->execute([(int)$ph['id']]);
            if (!empty($ph['storage_key'])) rmt_storage_delete((string)$ph['storage_key']);
        }
    }

    $msg = 'Trip updated.';
    if ($photoErrors) $msg .= ' Some photos were not added: ' . implode(' ', array_unique($photoErrors));
    flash($msg);
    redirect('/trip/'.(int)$t['id'].'/'.$slug);
}

/** POST /trip/{id}/delete — soft delete. Rows are never destroyed. */
function trip_delete(array $a): void {
    require_login(); csrf_check();
    $t = q_one('SELECT * FROM trips WHERE id=?', [(int)$a['id']]);
    if (!$t) not_found();
    /* The trip form carries the dates, the story and, critically, who may see it. Somebody invited
       to help plan a holiday adds plans, places and photographs; they do not get to publish it. */
    if (!rmt_trip_can_admin($t, current_user())) { forbidden('That is not your trip.'); }
    db()->prepare("UPDATE trips SET status='removed', updated_at=? WHERE id=?")
        ->execute([date('Y-m-d H:i:s'), (int)$t['id']]);
    // The trip row itself is soft-deleted (matches every other content type), but the uploaded
    // photo BLOBS in the media table are not cheap DB rows -- left alone, they stayed in storage
    // and stayed reachable at their direct /media/{key} URL forever, even after the owner
    // "deleted" the trip that showed them. Same cleanup trip_edit_submit already does per-photo
    // when a photo is unticked; a deleted trip just does it for all of them at once.
    foreach (q_all('SELECT storage_key FROM trip_photos WHERE trip_id=?', [(int)$t['id']]) as $ph) {
        if (!empty($ph['storage_key'])) rmt_storage_delete((string)$ph['storage_key']);
    }
    // And the news it caused, where nobody has read it yet. See rmt_match_notify_clear().
    rmt_match_notify_clear((int) $t['id']);
    flash('Trip deleted.');
    redirect('/u/'.current_user()['username']);
}

/**
 * Store any photos submitted with a trip. Same shape as rmt_attach_review_photos(): upload
 * failures are reported but never discard the trip itself.
 * @return string[] error messages
 */
function rmt_attach_trip_photos(int $tripId, int $ownerId): array {
    $errors = [];
    if (empty($_FILES['photos']) || !is_array($_FILES['photos']['name'] ?? null)) return $errors;

    $existing = (int)(q_one('SELECT COUNT(*) c FROM trip_photos WHERE trip_id=?', [$tripId])['c'] ?? 0);
    $slots = max(0, 6 - $existing);   // cap photos per trip, same as reviews

    $n = count($_FILES['photos']['name']);
    for ($i = 0; $i < $n; $i++) {
        if ((int)$_FILES['photos']['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        if ($slots <= 0) { $errors[] = 'You can attach up to 6 photos per trip.'; break; }
        if (!rmt_rate_ok('upload', (string)$ownerId, 40, 3600)) { $errors[] = 'Too many uploads. Try again later.'; break; }

        $file = [
            'name'     => $_FILES['photos']['name'][$i],
            'type'     => $_FILES['photos']['type'][$i],
            'tmp_name' => $_FILES['photos']['tmp_name'][$i],
            'error'    => $_FILES['photos']['error'][$i],
            'size'     => $_FILES['photos']['size'][$i],
        ];
        $res = rmt_upload_image($file, $ownerId);
        if (!$res['ok']) { $errors[] = $res['error']; continue; }

        /* A caption typed in the row beside the file, and the owner recorded on the photo itself
           (migration 077), because a photograph is now a thing people like and reply to and every
           other target of those knows who it belongs to. */
        $cap = trim((string) ($_POST['photo_caption'][$i] ?? ''));
        if ($cap !== '') $cap = mb_substr($cap, 0, 300);
        q_run('INSERT INTO trip_photos (trip_id, user_id, url, storage_key, caption, width, height, bytes, sort, status, created_at)
               VALUES (?,?,?,?,?,?,?,?,?,?,?)',
              [$tripId, $ownerId, $res['url'], $res['key'], $cap !== '' ? $cap : null,
               $res['w'], $res['h'], $res['bytes'], $existing + $i, 'published', date('Y-m-d H:i:s')]);
        $slots--;
    }
    return $errors;
}

/**
 * GET /contribute — a way in for somebody who has a trip in their head rather than a URL.
 *
 * Most reviews will start from a place page. This is for the rest: a traveler who just got back
 * and wants to write about four things, none of which they are currently looking at. Without it,
 * the only path to writing is remembering how to find each place first, and that is enough
 * friction to lose the review.
 */
/**
 * POST /event — a funnel event the browser is in a position to see and the server is not.
 *
 * Only clicks and restores: a CTA press, a suggestion picked, a saved draft put back. Everything
 * the server can observe for itself is recorded there instead, because a client-reported step is
 * one a client can decline to report.
 *
 * CSRF-checked and rate limited like any other write. Answers 204 always: analytics is never worth
 * an error the person can see.
 */
function contribution_event(array $a): void {
    csrf_check();
    // Completed conversions originate in the account, trip and review handlers only.
    if (in_array(input('event'), ['join_created', 'trip_created', 'review_publish_success'], true)) {
        http_response_code(204);
        return;
    }
    if (rmt_rate_ok('contrib_event', rmt_client_ip(), 180, 60)) {
        rmt_track((string) input('event'), [
            'source'         => (string) input('source'),
            'place_id'       => (int) input('place_id'),
            'destination_id' => (int) input('destination_id'),
            // Both checked against their own rules inside rmt_track: a closed label and a bare path.
            'detail'         => (string) input('detail'),
            'path'           => (string) input('path'),
        ]);
    }
    http_response_code(204);
}

function contribute_page(array $a): void {
    $me = current_user();
    $myReviews = $me ? (int) (q_one("SELECT COUNT(*) c FROM reviews WHERE user_id = ? AND status = 'published'",
                                    [(int) $me['id']])['c'] ?? 0) : 0;
    // Destinations that actually have places in them, biggest first. Not a "popular" list: we have
    // no popularity signal worth the name yet, and inventing one would be the first lie on a page
    // whose whole purpose is honest contribution.
    $recentDestinations = q_all(
        "SELECT d.slug, d.name,
                (SELECT COUNT(*) FROM places p WHERE p.destination_id = d.id AND p.status = 'active') places
           FROM destinations d
          ORDER BY places DESC, d.name
          LIMIT 12");
    $recentDestinations = array_values(array_filter($recentDestinations, static fn($r) => (int) $r['places'] > 0));

    // Arriving from a search that found nothing: the traveler has already typed the name of the
    // thing we are missing, so ask them to type it a second time only if we lost it.
    $prefillName = trim((string) ($_GET['name'] ?? ''));
    if ($prefillName !== '' && !rmt_search_suggestable($prefillName)) $prefillName = '';
    $prefillName = mb_substr($prefillName, 0, 200);

    view('contribute', compact('me', 'recentDestinations', 'myReviews', 'prefillName'), [
        'title' => 'Review a place you went to | RuinMyTrip',
        'description' => 'Write about a hotel, restaurant or attraction you actually visited. Real traveler reviews, not imported listings.',
    ]);
}

/**
 * POST /contribute/suggest-place — a traveler tells us about a place we do not have.
 *
 * Creates a QUEUE ROW, never a place. Nothing here becomes public, nothing becomes indexable, and
 * nothing skips the deduplication that keeps one venue on one page. A suggestion that matches
 * something we already hold is answered with that page instead, on the spot, because the person
 * wanting to review the Louvre under a slightly different name should be writing their review a
 * second later rather than waiting on a queue.
 */
function contribute_suggest_place(array $a): void {
    csrf_check();
    // A suggestion is a private queue row checked by hand, so a visitor without an account may send
    // one too; the hidden field and a per address limit keep scripts out.
    $me = current_user();
    if (!$me && trim((string) ($_POST['hp_note'] ?? '')) !== '') {
        flash('That could not be sent. If you are a person, reload the page and try again.');
        redirect('/contribute');
    }

    if (!rmt_rate_ok('suggest_place', $me ? (string) $me['id'] : 'ip:' . rmt_client_ip(), $me ? 10 : 5, 3600)) {
        flash('That is a lot of suggestions at once. Try again a bit later.');
        redirect('/contribute');
    }

    $name = trim((string) input('name'));
    $city = trim((string) input('city'));
    $type = (string) input('type');
    if (!in_array($type, RMT_PLACE_TYPES, true)) $type = 'attraction';
    $website = rmt_place_normalize_website((string) input('website_url'));

    if ($name === '' || $city === '' || mb_strlen($name) > 200 || mb_strlen($city) > 120) {
        flash('Tell us at least the name and the city.');
        redirect('/contribute');
    }

    // Already here under this or a near name? Send them to it rather than into a queue.
    $key = rmt_place_name_key($name);
    $existing = q_one("SELECT p.slug FROM places p JOIN destinations d ON d.id = p.destination_id
                        WHERE p.status = 'active' AND p.name_key = ? AND LOWER(d.name) = LOWER(?)",
                      [$key, $city]);
    if ($existing) {
        flash('We already have that one. Here it is.');
        redirect('/review/new?place=' . (int) (q_one('SELECT id FROM places WHERE slug = ?', [$existing['slug']])['id'] ?? 0));
    }

    q_run("INSERT INTO place_suggestions (name, city, type, website_url, suggested_by, status, created_at)
           VALUES (?,?,?,?,?,'pending',?)",
          [$name, $city, $type, $website, $me ? (int) $me['id'] : null, date('Y-m-d H:i:s')]);
    rmt_track('place_suggested', ['source' => 'contribute']);
    flash('Thanks. We will check it and add it. Places are added by hand, so it is not instant.');
    redirect('/contribute');
}

/**
 * GET /ruined — every "what ruined it" line on one page, and the box that asks for yours.
 * The page a stranger lands on from a shared quote, and the page that turns them into a writer.
 */
function ruined_page(array $a): void {
    $slug = trim((string) input('d'));
    $dest = $slug !== '' ? q_one('SELECT * FROM destinations WHERE slug=?', [$slug]) : null;
    $destId = $dest ? (int) $dest['id'] : null;
    /* Two lists, never one: what travelers told us, and what our own research found. The page used
       to call all of it "from people who were there" while every line on it was the house account's. */
    $memberRows = rmt_reviews_ruined(60, $destId, true);
    $memberTotal = rmt_reviews_ruined_count($destId, true);
    $researchRows = rmt_reviews_ruined(60, $destId, false, true);
    $researchTotal = rmt_reviews_ruined_count($destId, false, true);
    $dests = all_dests();
    $crumbs = [['name' => 'Home', 'url' => url()], ['name' => 'What ruined it', 'url' => url('ruined')]];
    if ($dest) $crumbs[] = ['name' => (string) $dest['name'], 'url' => url('ruined?d=' . $dest['slug'])];
    view('ruined', compact('memberRows', 'memberTotal', 'researchRows', 'researchTotal', 'dests', 'dest'), [
        'title' => ($dest ? 'What ruined trips to ' . $dest['name'] . ': traps and warnings' : 'Travel warnings: tourist scams and traps by city') . ' | RuinMyTrip',
        'description' => $dest
            ? 'Warnings about ' . $dest['name'] . ' before you go: one-line warnings from travelers, and researched traps labelled as ours. Add what nearly ruined yours.'
            : 'Tourist scams and traps by city, from official travel advice with sources, plus what travelers say went wrong. Read before you go; warn the next traveler after.',
        'robots' => rmt_robots_for(rmt_indexable($dest ? 'filter' : 'static')),
        'breadcrumbs' => $crumbs,
    ]);
}

function review_new_form(array $a): void {
    // Recorded BEFORE require_login sends an anonymous visitor away, because "wanted the form and
    // had no account" is the single most important step in this funnel and it is invisible after
    // the redirect.
    /* Write first, join after (2026-10-02). The form used to sit behind require_login, so a visitor
       who wanted to review a place was sent to a sign in form before typing a word. Now a signed out
       visitor gets the same form; on submit the review is held in their session and the account
       step shows it back to them (plan_first.php, same path a trip or a question takes). */
    $guest = !is_logged_in();
    if ($guest) {
        rmt_track('review_signup_required', [
            'source' => (string) (input('src') ?: 'place'),
            'place_id' => (int) input('place'),
            'destination_id' => (int) input('destination'),
        ]);
    }
    // A "Share your experience" link from a destination page should not dump the writer back
    // into an empty type-ahead they have to re-search -- that extra step is exactly the kind of
    // friction that keeps a real review from ever getting written.
    // A review started from a place page is bound to that place outright: its destination, type and
    // exact name are filled in and locked, so the one thing that decides which page the review lands
    // on is not left to the writer re-spelling a name in a free-text box.
    /* ?place= is an id everywhere this site links it, but a hand-typed or shared link often carries
       the slug, which (int) turned into 0 and silently dropped: the writer got an unbound form with
       no word about why. Accept either. */
    $placeArg = trim((string) input('place'));
    $bound = ctype_digit($placeArg) ? rmt_place_by_id((int) $placeArg)
           : ($placeArg !== '' ? rmt_place_by_slug($placeArg) : null);
    /* A review this visitor already wrote and the site is holding (session or the server copy,
       app/review_drafts.php) opens back up in the form instead of a blank one. Only for the same
       place, or for the unbound form when the held review had no place either. */
    $held = rmt_review_draft_current();
    if ($held && (int) ($held['place_id'] ?? 0) !== (int) ($bound['id'] ?? 0)) $held = null;
    if ($held) rmt_track('review_draft_restored', ['source' => 'review', 'place_id' => (int) ($bound['id'] ?? 0)]);
    if ($bound) {
        $r = ['destination_id' => (int) $bound['destination_id'],
              'subject_type'   => $bound['type'],
              'subject_name'   => $bound['name']];
        if ($held) $r = array_merge($held, $r);
        if (($ruined = trim((string) input('ruined'))) !== '') {
            $r['what_ruined'] = mb_substr($ruined, 0, 2000);
            // The sentence they typed is the review: it opens in the main box, not a folded field.
            if (trim((string) ($r['body'] ?? '')) === '') $r['body'] = $r['what_ruined'];
        }
        // A tap on one of the "Been here?" stars arrives as ?rating=; the form opens with it chosen.
        $stars = (int) input('rating');
        if ($stars >= 1 && $stars <= 5) $r['rating'] = $stars;
        rmt_track('review_form_start', ['source' => (string) (input('src') ?: 'place'),
                                        'place_id' => (int) $bound['id'],
                                        'destination_id' => (int) $bound['destination_id']]);
        view('review_new', ['dests'=>all_dests(), 'errors'=>[], 'r'=>$r, 'placeOptions'=>[], 'boundPlace'=>$bound,
                            'aspectValues'=>$held ? rmt_posted_aspect_values($held) : [], 'guest'=>$guest, 'restored'=>(bool) $held],
             ['title'=>'Review '.$bound['name'].' | RuinMyTrip', 'robots'=>'noindex,follow', 'canonical'=>'']);
        return;
    }
    $preselect = (int) input('destination');
    $preDest = $preselect ? dest_by_id($preselect) : null;
    $r = $preDest ? ['destination_id' => $preselect] : null;
    /* "Been to Phuket?" stars on a blog post (2026-10-17) review the city itself: what is being
       reviewed is already known, so it is filled in, and the star they tapped is chosen. */
    $boundDest = null;
    if ($preDest && input('about') === 'destination') {
        $r += ['subject_type' => 'destination', 'subject_name' => (string) $preDest['name']];
        $boundDest = $preDest;
    }
    $stars = (int) input('rating');
    if ($stars >= 1 && $stars <= 5) $r = ($r ?? []) + ['rating' => $stars];
    // The front-door question ("What ruined your trip?") arrives here as ?ruined=; it opens the
    // form with the sentence already in the box, which is the whole point of asking for it first.
    if (($ruined = trim((string) input('ruined'))) !== '') {
        $r = ($r ?? []) + ['what_ruined' => mb_substr($ruined, 0, 2000)];
        /* The homepage says "one sentence is enough" (2026-11-07). The sentence used to land only in
           the folded "what nearly ruined it" field, under an empty main box that wanted 40 more
           characters, so the writer met a form that seemed to have lost their words. */
        if (trim((string) ($r['body'] ?? '')) === '') $r['body'] = $r['what_ruined'];
    }
    if ($held) $r = array_merge($held, $r ?? []);
    rmt_track('review_form_start', ['source' => (string) (input('src') ?: 'contribute'),
                                    'destination_id' => $preselect]);
    view('review_new', ['dests'=>all_dests(), 'errors'=>[], 'r'=>$r, 'placeOptions'=>rmt_place_suggestions(), 'boundPlace'=>null, 'boundDest'=>$boundDest,
                        'aspectValues'=>$held ? rmt_posted_aspect_values($held) : [], 'guest'=>$guest, 'restored'=>(bool) $held],
         ['title'=>'Write a review | RuinMyTrip', 'robots'=>'noindex,follow', 'canonical'=>'']);
}

/**
 * The review form's token check, without throwing the review away.
 *
 * csrf_check() answers a stale token with a bare 403 and nothing else: the writer's text is gone
 * and nothing is recorded, which is exactly what the Zurich visitor on 2026-10-10 may have hit
 * (four minutes on the form, then a fresh form). Re-showing the form with what was posted and a
 * new token changes nothing on the server, so it is safe: the attack a token stops is a write, and
 * no write happens until the second, valid submit.
 */
function rmt_review_csrf_or_rerender(callable $render, bool $guest): bool {
    if (csrf_valid()) return true;
    $noCookie = !isset($_COOKIE[session_name()]);
    rmt_track('review_publish_failure', ['reason' => $noCookie ? 'no_cookie' : 'csrf', 'source' => $guest ? 'guest' : 'member']);
    $render([$noCookie
        ? 'Your browser did not send back our cookie, so we could not post this yet. Your review is still here: allow cookies for ruinmytrip.com and press Post review again.'
        : 'Your page sat open long enough for its security check to expire. Nothing you wrote was lost: press Post review again.']);
    return false;
}

function review_create(array $a): void {
    rmt_track('review_submit_attempt', ['source' => (string) (input('src') ?: 'place'),
                                        'place_id' => (int) input('place_id')]);
    if (!is_logged_in()) { review_guest_hold(); return; }
    require_login(); $me = current_user();
    // Re-renders below must keep the place binding, or a writer who tripped one validation error
    // would be handed back the unbound form and lose the page they started from.
    $bound = rmt_place_by_id((int) input('place_id'));
    $opts  = static fn(array $extra) => $extra + ['dests'=>all_dests(), 'placeOptions'=>$bound ? [] : rmt_place_suggestions(),
                                                 'boundPlace'=>$bound, 'aspectValues'=>rmt_posted_aspect_values($_POST)];
    if (!rmt_review_csrf_or_rerender(static function (array $errors) use ($opts): void {
            view('review_new', $opts(['errors'=>$errors, 'r'=>$_POST]), ['title'=>'Write a review | RuinMyTrip']);
        }, false)) return;
    if (!rmt_submit_ok('review_new', input('_submit'))) {
        flash('That review was already submitted.'); redirect('/'); return;
    }
    if (!rmt_rate_ok('review_create', (string)$me['id'], 20, 3600)) {
        rmt_track('review_publish_failure', ['reason' => 'rate_limit']);
        view('review_new', $opts(['errors'=>['You are posting very fast. Try again later.'], 'r'=>$_POST]),
             ['title'=>'Write a review | RuinMyTrip']); return;
    }
    $res = rmt_review_save($me, $_POST, $bound, input('action') === 'draft');
    if (!$res['ok']) {
        view('review_new', $opts(['errors'=>$res['errors'], 'r'=>$_POST]),
             ['title'=>'Write a review | RuinMyTrip']); return;
    }
    $id = $res['id']; $slug = $res['slug']; $isDraft = $res['draft']; $holdForVerification = $res['held'];
    rmt_review_draft_js_clear_next($_POST);   // saved on the server; the browser's copy can go

    // Photo failures must never be silent: the review still publishes (losing written text
    // because one image failed would be worse), but the user is told exactly what happened.
    $photoErrors = rmt_attach_review_photos($id, (int)$me['id']);

    $msg = $isDraft ? 'Draft saved. Only you can see it.' : 'Your review is live.';
    if ($holdForVerification) {
        $msg = 'Saved as a draft, nothing was lost. Confirm your email address and it publishes itself.';
    }
    if ($photoErrors) $msg .= ' Some photos were not added: ' . implode(' ', array_unique($photoErrors));
    flash($msg);
    if ($holdForVerification) redirect('/verify-email');
    // ?published=1 asks the review page for the "what next" panel. Landing on your own review and
    // being shown two useful things to do next is the difference between one review and a habit;
    // a bare redirect back to the page is where a first-time contributor stops.
    redirect($isDraft ? '/reviews?mine=1' : '/review/'.$id.'/'.$slug.'?published=1');
}

/**
 * Validate and store one review for $me from a posted field set. Shared by the form above and by
 * the account step that publishes a review written before its author had an account
 * (rmt_plan_first_hand_over). Photos are the caller's business: a held guest review has none.
 *
 * Publishing still needs a confirmed email; an unconfirmed author's review is saved as a draft
 * marked held_for_verification and rmt_publish_held_reviews() publishes it on the confirm click.
 *
 * @return array{ok:bool, errors:list<string>, id:int, slug:string, draft:bool, held:bool}
 */
/** A review by this member of the same place written in the last 24 hours, published or held for their email. */
function rmt_review_recent_duplicate(int $uid, ?int $placeId, int $destId, string $subject): ?array {
    $since = date('Y-m-d H:i:s', time() - 86400);
    $where = $placeId ? 'place_id = ?' : 'place_id IS NULL AND destination_id = ? AND LOWER(subject_name) = ?';
    $args = $placeId ? [$placeId] : [$destId, mb_strtolower(trim($subject))];
    $row = q_one("SELECT id, slug, status, held_for_verification FROM reviews
                   WHERE user_id = ? AND $where AND created_at >= ?
                     AND (status = 'published' OR (status = 'draft' AND held_for_verification = 1))
                ORDER BY id DESC LIMIT 1", array_merge([$uid], $args, [$since]));
    return $row ?: null;
}

function rmt_review_save(array $me, array $post, ?array $bound, bool $isDraft): array {
    $uid = (int) $me['id'];
    $holdForVerification = !$isDraft && !email_is_verified($me);
    if ($holdForVerification) {
        $isDraft = true;
        rmt_track('review_verification_required', ['reason' => 'verification']);
    }
    $v = rmt_review_validate($post, $isDraft);
    // Aspect ratings are parsed against the category being submitted, not against whatever the
    // browser happened to render, and a malformed set stops the save alongside any other error.
    $asp = rmt_review_parse_aspects($post, (string) ($post['subject_type'] ?? ''));
    if (!$v['ok'] || !$asp['ok']) {
        rmt_track('review_publish_failure', ['reason' => 'validation']);
        return ['ok' => false, 'errors' => array_merge($v['errors'], $asp['errors']), 'id' => 0, 'slug' => '',
                'draft' => $isDraft, 'held' => $holdForVerification];
    }
    $d = $v['data'];
    $travelerType = rmt_traveler_type_clean($post['traveler_type'] ?? null);
    $now = date('Y-m-d H:i:s');
    $status = $isDraft ? 'draft' : 'published';
    // Resolve what was reviewed to a real place row so every review of the same hotel collects on
    // one page. Returns null for destination-level reviews and for drafts with no name yet — the
    // column is nullable and the review renders from subject_name either way.
    $placeId = ($bound ? rmt_place_bound_id((int)$bound['id'], $d['destination_id'], $d['subject_name']) : null)
        ?? rmt_place_resolve($d['destination_id'], $d['subject_type'], $d['subject_name'], $uid);
    /* The same review twice (2026-10-11): a double tap, a retried request, or the account step
       handing over a review that already went in. Within a day, a second review by the same member
       of the same place is the first one, returned as it is, not a new row. A later visit can
       still be reviewed again. Deliberate drafts are not matched. */
    if (!$isDraft || $holdForVerification) {
        $dup = rmt_review_recent_duplicate($uid, $placeId, (int) ($d['destination_id'] ?? 0), (string) $d['subject_name']);
        if ($dup) {
            rmt_track('review_publish_failure', ['reason' => 'duplicate']);
            return ['ok' => true, 'errors' => [], 'id' => (int) $dup['id'], 'slug' => (string) $dup['slug'],
                    'draft' => $dup['status'] !== 'published', 'held' => (int) $dup['held_for_verification'] === 1, 'duplicate' => true];
        }
    }
    $id = (int) q_run("INSERT INTO reviews
        (user_id,destination_id,place_id,subject_type,subject_name,rating,title,body,what_great,what_ruined,
         visited_on,safety_rating,value_rating,traveler_type,verified,status,held_for_verification,created_at,updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,0,?,?,?,?)",
        [$uid, $d['destination_id'], $placeId, $d['subject_type'], $d['subject_name'], $d['rating'],
         $d['title'], $d['body'], $d['what_great'], $d['what_ruined'], $d['visited_on'],
         $d['safety_rating'], $d['value_rating'], $travelerType, $status,
         // Marked here so confirming the address can finish the job they already asked for. A
         // deliberate draft is not marked and is never published by anything but its author.
         $holdForVerification ? 1 : 0, $now, $now]);

    // Written after the insert because they need the review id. rmt_review_save_aspects() also
    // re-derives safety_rating and value_rating from the aspect rows, so the two legacy columns end
    // up correct whether the submission came from the new form or an older one.
    rmt_review_save_aspects($id, $asp['values']);

    $slug = rmt_review_slug($d + ['id'=>$id]);
    db()->prepare('UPDATE reviews SET slug = ? WHERE id = ?')->execute([$slug, $id]);
    rmt_sync_tags('review', $id, $d['title'], $d['body'], $d['what_great'], $d['what_ruined']);
    // Drafts must not ping anyone; the mention fires when the review later publishes via edit.
    if ($status === 'published') {
        rmt_notify_mentions('review', $id, $uid, [], $d['title'], $d['body'], $d['what_great'], $d['what_ruined']);
        /* And the people who saved this city. A review is the thing this site is for, and until now
           saving a city told you when somebody was going there or hosting something, but not when
           somebody had actually written about it. */
        if (!empty($d['destination_id'])) {
            rmt_city_notify((int) $d['destination_id'], 'city_review', $uid, 'review', $id);
        }
    }

    // Badges are evaluated against real activity, never granted by hand.
    if (!$isDraft) rmt_award_badges($uid);
    if (!$isDraft) {
        rmt_track('review_publish_success', ['place_id' => (int) $placeId,
                                             'destination_id' => (int) $d['destination_id']]);
        // A published review ends this attempt; the next one is counted separately.
        rmt_journey_rotate();
        rmt_seo_announce('/review/'.$id.'/'.$slug);
    }
    return ['ok' => true, 'errors' => [], 'id' => $id, 'slug' => $slug, 'draft' => $isDraft, 'held' => $holdForVerification];
}

/**
 * POST /review/new from somebody with no account: check it, hold it in their session and send them
 * to the account step. Nothing is written for a signed out visitor; a review nobody finishes costs
 * nothing and is visible to nobody.
 */
function review_guest_hold(): void {
    $bound = rmt_place_by_id((int) input('place_id'));
    $render = static function (array $errors) use ($bound): void {
        view('review_new', ['dests'=>all_dests(), 'errors'=>$errors, 'r'=>$_POST, 'guest'=>true,
                            'placeOptions'=>$bound ? [] : rmt_place_suggestions(), 'boundPlace'=>$bound,
                            'aspectValues'=>rmt_posted_aspect_values($_POST)],
             ['title'=>'Write a review | RuinMyTrip', 'robots'=>'noindex,follow', 'canonical'=>'']);
    };
    if (!rmt_review_csrf_or_rerender($render, true)) return;
    if (trim((string) ($_POST['hp_note'] ?? '')) !== '') {
        // The hidden field was filled in: a script, not a person. Nothing is held or stored.
        rmt_track('review_publish_failure', ['reason' => 'other', 'source' => 'guest']);
        $render(['That could not be posted. If you are a person, reload the page and try again.']); return;
    }
    if (!rmt_rate_ok('review_guest', rmt_client_ip(), 20, 3600)) {
        rmt_track('review_publish_failure', ['reason' => 'rate_limit', 'source' => 'guest']);
        $render(['That was a lot of reviews in an hour. Try again a little later.']); return;
    }
    $v = rmt_review_validate($_POST, false);
    $asp = rmt_review_parse_aspects($_POST, (string) ($_POST['subject_type'] ?? ''));
    if (!$v['ok'] || !$asp['ok']) {
        rmt_track('review_publish_failure', ['reason' => 'validation', 'source' => 'guest']);
        $render(array_merge($v['errors'], $asp['errors'])); return;
    }
    // Only what the form posts as text. Held twice: in the session (the fast path) and on the
    // server against an HttpOnly cookie (app/review_drafts.php), so a lapsed session, a closed tab
    // or a confirmation opened in another browser cannot lose it.
    $keep = rmt_review_draft_clean($_POST);
    $_SESSION[RMT_PLAN_DRAFT_KEY] = ['review' => $keep];
    rmt_review_draft_put($keep);
    // The server has it now, so the browser's own copy (review-draft.js) can go.
    rmt_review_draft_js_clear_next($keep);
    rmt_track('review_held_for_join', ['place_id' => $bound ? (int) $bound['id'] : 0,
                                       'destination_id' => (int) $v['data']['destination_id']]);
    redirect('/plan/join');
}

/**
 * Store any photos submitted with a review. Upload failures are reported to the user but never
 * discard the review itself — losing written text because one image failed would be worse than
 * a missing photo.
 * @return string[] error messages
 */
function rmt_attach_review_photos(int $reviewId, int $ownerId): array {
    $errors = [];
    if (empty($_FILES['photos']) || !is_array($_FILES['photos']['name'] ?? null)) return $errors;

    $existing = (int)(q_one('SELECT COUNT(*) c FROM review_photos WHERE review_id=?', [$reviewId])['c'] ?? 0);
    $slots = max(0, 6 - $existing);   // cap photos per review

    $n = count($_FILES['photos']['name']);
    for ($i = 0; $i < $n; $i++) {
        if ((int)$_FILES['photos']['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        if ($slots <= 0) { $errors[] = 'You can attach up to 6 photos per review.'; break; }
        if (!rmt_rate_ok('upload', (string)$ownerId, 40, 3600)) { $errors[] = 'Too many uploads. Try again later.'; break; }

        $file = [
            'name'     => $_FILES['photos']['name'][$i],
            'type'     => $_FILES['photos']['type'][$i],
            'tmp_name' => $_FILES['photos']['tmp_name'][$i],
            'error'    => $_FILES['photos']['error'][$i],
            'size'     => $_FILES['photos']['size'][$i],
        ];
        $res = rmt_upload_image($file, $ownerId);
        if (!$res['ok']) { $errors[] = $res['error']; continue; }

        q_run('INSERT INTO review_photos (review_id, url, storage_key, caption, width, height, bytes, sort, created_at)
               VALUES (?,?,?,?,?,?,?,?,?)',
              [$reviewId, $res['url'], $res['key'], null, $res['w'], $res['h'], $res['bytes'],
               $existing + $i, date('Y-m-d H:i:s')]);
        $slots--;
    }
    return $errors;
}

/** GET /review/{id}/{slug} — public permalink. */
function review_show(array $a): void {
    $r = rmt_review_get((int)$a['id']);
    if (!$r) not_found();
    $me = current_user();
    if (!rmt_review_can_view($r, $me)) not_found();

    // Canonicalise: a wrong or missing slug redirects to the real one rather than serving the
    // same content on many URLs.
    $slug = $r['slug'] ?: rmt_review_slug($r);
    if (($a['slug'] ?? '') !== $slug) redirect_permanent(rmt_review_path($r));

    $author = author((int)$r['user_id']);
    $photos = q_all('SELECT * FROM review_photos WHERE review_id = ? ORDER BY sort, id', [(int)$r['id']]);
    $voteCounts = rmt_review_vote_counts((int)$r['id']);
    $myVotes = $me ? rmt_review_my_votes((int)$r['id'], (int)$me['id']) : [];
    $comments = q_all("SELECT c.*, u.username, p.avatar_url FROM comments c JOIN users u ON u.id=c.user_id
                       LEFT JOIN profiles p ON p.user_id=u.id
                       WHERE c.target_type='review' AND c.target_id=? AND c.status='published' ORDER BY c.id", [(int)$r['id']]);
    $tags = rmt_tags_for('review', (int)$r['id']);
    // No robots directive: a draft/hidden review 404s for anyone but its author (see
    // rmt_review_can_view), so crawlers cannot reach it. Access control, not noindex.
    $aspectValues = rmt_review_aspect_values((int)$r['id']);
    // Shown once, straight after publishing, and only to the person who wrote it.
    $justPublished = input('published') === '1' && $me && (int) $me['id'] === (int) $r['user_id']
                     && $r['status'] === 'published';
    // Whether this is their FIRST. A first review is a different moment from a fiftieth: somebody
    // has just done a thing they had never done before, on a site that had nothing from them, and
    // saying so once is worth more than saying "thanks" identically forever.
    $isFirstReview = $justPublished && (int) (q_one(
        "SELECT COUNT(*) c FROM reviews WHERE user_id = ? AND status = 'published'",
        [(int) $r['user_id']])['c'] ?? 0) === 1;
    /* A review that ends in nothing is a leaf: the reader arrived from a search result and has
       nowhere to go but back to it. Two neighbours -- what else people said about this city, and
       what they are asking about this exact place -- keep the visit going and give the crawler a
       reason to walk deeper than one page. */
    $moreReviews = $r['destination_id'] ? q_all(
        "SELECT r2.id, r2.slug, r2.title, r2.subject_name, r2.rating, u.username
           FROM reviews r2 JOIN users u ON u.id = r2.user_id
          WHERE r2.destination_id = ? AND r2.status='published' AND r2.id <> ? AND u.status='active'
       ORDER BY r2.created_at DESC, r2.id DESC LIMIT 4",
        [(int) $r['destination_id'], (int) $r['id']]) : [];
    $placeTalk = $r['place_id'] ? rmt_posts_for_place((int) $r['place_id'], 3) : [];

    view('review_show', compact('r','author','photos','me','voteCounts','myVotes','comments','tags','aspectValues','justPublished','isFirstReview','moreReviews','placeTalk'), [
        'title' => rmt_meta_title((string) ($r['title'] ?: $r['subject_name'])),
        'description' => rmt_meta_description((string) $r['body']),
        'og_image' => $photos ? abs_url((string) $photos[0]['url']) : rmt_card_url('review', (string) (int) $r['id']),
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Reviews','url'=>url('reviews')],
                          ['name'=>$r['title'] ?: $r['subject_name'],'url'=>url(ltrim(rmt_review_path($r),'/'))]],
        'jsonld' => rmt_review_jsonld($r),
    ]);
}

function review_edit_form(array $a): void {
    require_login();
    $r = rmt_review_get((int)$a['id']);
    if (!$r) not_found();
    if (!rmt_review_can_edit($r, current_user())) { forbidden('That is not your review.'); }
    $photos = q_all('SELECT * FROM review_photos WHERE review_id=? ORDER BY sort, id', [(int)$r['id']]);
    view('review_edit', ['r'=>$r, 'dests'=>all_dests(), 'errors'=>[], 'photos'=>$photos, 'placeOptions'=>rmt_place_suggestions(),
                         'aspectValues'=>rmt_review_aspect_values((int)$r['id'])],
         ['title'=>'Edit review | RuinMyTrip']);
}

function review_edit_submit(array $a): void {
    require_login(); csrf_check();
    $r = rmt_review_get((int)$a['id']);
    if (!$r) not_found();
    if (!rmt_review_can_edit($r, current_user())) { forbidden('That is not your review.'); }

    $isDraft = input('action') === 'draft';
    // Same rule as creating one: hold it as a draft rather than discarding the edit.
    $holdForVerification = !$isDraft && !email_is_verified(current_user());
    if ($holdForVerification) $isDraft = true;
    $v = rmt_review_validate($_POST, $isDraft);
    $asp = rmt_review_parse_aspects($_POST, (string) ($_POST['subject_type'] ?? ''));
    if (!$v['ok'] || !$asp['ok']) {
        $photos = q_all('SELECT * FROM review_photos WHERE review_id=? ORDER BY sort, id', [(int)$r['id']]);
        view('review_edit', ['r'=>array_merge($r, $_POST), 'dests'=>all_dests(), 'errors'=>array_merge($v['errors'], $asp['errors']),
                             'photos'=>$photos, 'placeOptions'=>rmt_place_suggestions(),
                             'aspectValues'=>rmt_posted_aspect_values($_POST)],
             ['title'=>'Edit review | RuinMyTrip']); return;
    }
    $d = $v['data'];
    $travelerType = rmt_traveler_type_clean($_POST['traveler_type'] ?? null);
    // A hidden/removed review stays that way on edit — editing must not let a user undo moderation.
    $status = in_array($r['status'], ['hidden','removed'], true)
        ? $r['status']
        : ($isDraft ? 'draft' : 'published');
    $slug = rmt_review_slug($d + ['id'=>(int)$r['id']]);
    // Re-resolve on every edit: renaming the subject, or moving the review to another destination,
    // must move the review to the place it now describes rather than leaving it counted against the
    // old one. Re-resolving to null (subject cleared) correctly detaches it.
    $placeId = rmt_place_resolve($d['destination_id'], $d['subject_type'], $d['subject_name'], (int)current_user()['id']);
    db()->prepare("UPDATE reviews SET destination_id=?, place_id=?, subject_type=?, subject_name=?, rating=?, title=?,
                   body=?, what_great=?, what_ruined=?, visited_on=?, safety_rating=?, value_rating=?,
                   traveler_type=?, status=?, slug=?, held_for_verification=?, updated_at=? WHERE id=?")
        ->execute([$d['destination_id'], $placeId, $d['subject_type'], $d['subject_name'], $d['rating'], $d['title'],
                   $d['body'], $d['what_great'], $d['what_ruined'], $d['visited_on'], $d['safety_rating'],
                   $d['value_rating'], $travelerType, $status, $slug, $holdForVerification ? 1 : 0, date('Y-m-d H:i:s'), (int)$r['id']]);

    // Inserts new ratings, updates changed ones and deletes the ones the author cleared. Aspects
    // belonging to a category this review is no longer filed under are left alone rather than
    // half-deleted, and the mirror columns are re-derived from whatever survives.
    rmt_review_save_aspects((int)$r['id'], $asp['values']);
    rmt_sync_tags('review', (int)$r['id'], $d['title'], $d['body'], $d['what_great'], $d['what_ruined']);
    if ($status === 'published') {
        rmt_notify_mentions('review', (int)$r['id'], (int)current_user()['id'], [], $d['title'], $d['body'], $d['what_great'], $d['what_ruined']);
    }
    $photoErrors = rmt_attach_review_photos((int)$r['id'], (int)current_user()['id']);

    // Remove any photos the author unticked.
    foreach ((array)($_POST['remove_photo'] ?? []) as $pid) {
        $ph = q_one('SELECT * FROM review_photos WHERE id=? AND review_id=?', [(int)$pid, (int)$r['id']]);
        if ($ph) {
            db()->prepare('DELETE FROM review_photos WHERE id=?')->execute([(int)$ph['id']]);
            rmt_storage_delete((string)$ph['storage_key']);
        }
    }

    if ($status === 'published') rmt_award_badges((int)current_user()['id']);
    $msg = $holdForVerification
        ? 'Saved as a draft, your changes are kept. Confirm your email address and you can publish it.'
        : 'Review updated.';
    if ($photoErrors) $msg .= ' Some photos were not added: ' . implode(' ', array_unique($photoErrors));
    flash($msg);
    if ($holdForVerification) redirect('/verify-email');
    redirect($status === 'draft' ? '/reviews?mine=1' : '/review/'.(int)$r['id'].'/'.$slug);
}

/** POST /review/{id}/delete — soft delete. Rows are never destroyed. */
function review_delete(array $a): void {
    require_login(); csrf_check();
    $r = rmt_review_get((int)$a['id']);
    if (!$r) not_found();
    if (!rmt_review_can_edit($r, current_user())) { forbidden('That is not your review.'); }
    db()->prepare("UPDATE reviews SET status='removed', updated_at=? WHERE id=?")
        ->execute([date('Y-m-d H:i:s'), (int)$r['id']]);
    // Same gap as trip_delete() had: the review row soft-deletes, but its uploaded photo BLOBS
    // in the media table stayed reachable at their direct /media/{key} URL forever otherwise.
    foreach (q_all('SELECT storage_key FROM review_photos WHERE review_id=?', [(int)$r['id']]) as $ph) {
        if (!empty($ph['storage_key'])) rmt_storage_delete((string)$ph['storage_key']);
    }
    flash('Review deleted.');
    redirect('/u/'.current_user()['username']);
}

/**
 * What state a toggle button is asking for, rather than what it is toggling away from.
 *
 * A POST that means "flip it" reverses the member's intent whenever it arrives twice, and it
 * arrives twice all the time: a double tap on a phone, a browser retrying on a flaky connection,
 * somebody pressing back and forward. Joining a plan was written that way and four rapid presses
 * left people off a plan they had asked to be on.
 *
 * So every one of these buttons now says which state it wants. A repeat asks for the same state
 * again and is a no-op, which is what the member meant both times. A form that has not been
 * updated sends nothing and falls back to flipping, so nothing breaks while they are converted.
 *
 * @param bool $isOn the state right now
 * @return bool the state wanted
 */
function rmt_want_on(bool $isOn): bool {
    $want = (string) (input('want') ?? '');
    if ($want === 'on')  return true;
    if ($want === 'off') return false;
    return !$isOn;
}


/**
 * POST /connect — "I would like to meet on this trip."
 *
 * Deliberately the smallest thing that can be said between two strangers on this site: no words,
 * nothing private disclosed, and nothing that changes the other person's trip. They decide.
 */
function connect_request(array $a): void {
    require_login(); csrf_check();
    $me = current_user();
    $tripId = (int) input('trip_id');
    // Asking to meet a stranger on their trip is a travel buddy request in all but name: 18+, the
    // same gate as /buddy/{id}/interest, enforced here and not only by hiding the button.
    if (!can_host_meetups($me)) rmt_adult_gate($me, rmt_return_to('/matches'), 'Meeting other travelers is 18+.', '/matches');
    // Both ends: an accepted connect opens messaging, so a trip whose owner is not an adult takes
    // no requests at all. Said as "not available", which names nobody's age.
    $owner = q_one('SELECT user_id FROM trips WHERE id = ?', [$tripId]);
    if ($owner && !rmt_user_is_adult((int) $owner['user_id'])) {
        flash('That is not available.');
        redirect(rmt_return_to('/matches'));
    }
    /* Same ceiling as follows, and for the same reason: this creates a notification, and anything
       that creates a notification is a way to bother a lot of people quickly. */
    if (!rmt_rate_ok('connect', (string) $me['id'], 60, 3600)) {
        flash('You are doing that very fast. Try again shortly.');
        redirect(rmt_return_to('/matches'));
    }
    $r = rmt_connect_request((int) $me['id'], $tripId);
    if (!$r['ok']) {
        flash($r['reason'] ?? 'That is not available.');
        redirect(rmt_return_to('/matches'));
    }
    if ($r['created']) {
        $trip = q_one('SELECT * FROM trips WHERE id = ?', [$tripId]);
        if ($trip) {
            q_run('INSERT INTO notifications (user_id,type,actor_id,target_type,target_id,created_at) VALUES (?,?,?,?,?,?)',
                  [(int) $trip['user_id'], RMT_CONNECT_NOTIFY_TYPE, (int) $me['id'], 'trip', $tripId, date('Y-m-d H:i:s')]);
            /* A request is a person waiting on an answer, and messaging is gated behind that
               answer, so an unseen request stops the conversation before it starts. The in app
               notification is still the record; this makes it reachable.
               It names nobody and no dates: a trip somebody posted, and a page to answer on. The
               helper refuses unverified addresses, opt outs, and more than one an hour per person,
               and the created flag above means a repeat press sends nothing. */
            rmt_notify_email_direct(
                (int) $trip['user_id'],
                'Somebody wants to connect on your trip',
                'A traveler asked to connect on a trip you posted.',
                '/matches',
                'somebody asked to connect on your trip'
            );
        }
        rmt_track('trip_connect_requested', ['destination_id' => $trip['destination_id'] ?? null]);
        flash('Said. They will see it and decide.');
    } else {
        // A repeat press is not an error and is not a second request. It is the state they are in.
        flash($r['state'] === 'declined' ? 'That traveler has already answered.' : 'Already said.');
    }
    redirect(rmt_return_to('/matches'));
}

/** POST /connect/{id}/decide — the trip owner answers, yes or no. */
function connect_decide(array $a): void {
    require_login(); csrf_check();
    $me = current_user();
    $answer = input('answer') === 'accept' ? 'accept' : 'decline';
    // Accepting opens messaging with a stranger: 18+. Declining stays open to everybody.
    if ($answer === 'accept' && !can_host_meetups($me)) rmt_adult_gate($me, '/matches', 'Meeting other travelers is 18+.', '/matches');
    $r = rmt_connect_decide((int) $me['id'], (int) $a['id'], $answer);
    if (!$r['ok']) { forbidden('That is not yours to answer.'); }
    if ($r['changed'] && $r['state'] === 'accepted') {
        $c = q_one('SELECT * FROM trip_connects WHERE id = ?', [(int) $a['id']]);
        if ($c) {
            q_run('INSERT INTO notifications (user_id,type,actor_id,target_type,target_id,created_at) VALUES (?,?,?,?,?,?)',
                  [(int) $c['from_user_id'], RMT_CONNECT_NOTIFY_TYPE, (int) $me['id'], 'connect', (int) $c['id'], date('Y-m-d H:i:s')]);
            /* Acceptance is the moment messaging opens. Both sides said yes and until now neither
               was told, so the mutual opt in we built carefully ended in silence. Only the asker is
               mailed: the person accepting just did it and knows. */
            rmt_notify_email_direct(
                (int) $c['from_user_id'],
                'You can message each other now',
                'A traveler accepted your connection request. You can message each other.',
                '/messages',
                'a traveler accepted your connection request'
            );
        }
        rmt_track('trip_connect_accepted');
        flash('You both said yes. You can message each other now.');
    } elseif ($r['changed']) {
        /* A no is not announced. Being told somebody declined you is a notification nobody has
           ever been glad to receive, and the asker can see the answer on their own page. */
        flash('Declined. They are not told.');
    }
    redirect(rmt_return_to('/matches'));
}

/**
 * POST /notifications/dismiss — put one notification away without opening it.
 *
 * The feed line and the notifications list have to agree about what has been seen, so dismissing
 * the line marks the row read rather than hiding it somewhere the list cannot see. Only ever the
 * caller's own row.
 */
function notification_dismiss(array $a): void {
    require_login(); csrf_check();
    $id = (int) input('id');
    if ($id > 0) {
        db()->prepare('UPDATE notifications SET read_at = ? WHERE id = ? AND user_id = ? AND read_at IS NULL')
            ->execute([date('Y-m-d H:i:s'), $id, (int) current_user()['id']]);
    }
    redirect(rmt_return_to('/feed'));
}

/** POST /connect/{id}/withdraw — the asker changes their mind, while it is still a question. */
function connect_withdraw(array $a): void {
    require_login(); csrf_check();
    rmt_connect_withdraw((int) current_user()['id'], (int) $a['id']);
    flash('Taken back.');
    redirect(rmt_return_to('/matches'));
}

function follow_action(array $a): void {
    require_login(); csrf_check(); $me=current_user();
    $target=(int)input('user_id');
    if (!$target || $target===(int)$me['id']) redirect(rmt_return_to());
    // The target must be a real, active user. Without this, following a bogus id throws an
    // uncaught FK violation (500) — which also happens naturally if the followee deleted their
    // account between the page loading and the click.
    if (!q_one("SELECT 1 FROM users WHERE id=? AND status='active'", [$target])) {
        flash('That traveler is no longer available.'); redirect(rmt_return_to());
    }
    if (rmt_is_blocked((int)$me['id'], $target)) redirect(rmt_return_to());
    // Follows create notifications, so cap them to blunt notification-spam.
    if (!rmt_rate_ok('follow', (string)$me['id'], 120, 3600)) {
        flash('You are doing that very fast. Try again shortly.'); redirect(rmt_return_to());
    }
    $exists = (bool) q_one('SELECT 1 FROM follows WHERE follower_id=? AND followee_id=?', [(int)$me['id'],$target]);
    $want = rmt_want_on($exists);
    if ($exists === $want) redirect(rmt_return_to());   // already where they asked to be
    if (!$want) db()->prepare('DELETE FROM follows WHERE follower_id=? AND followee_id=?')->execute([(int)$me['id'],$target]);
    else {
        // Same double-click race as react_action: the (follower_id,followee_id) primary key
        // stops a duplicate follow row, but without this catch the loser of the race got an
        // uncaught PDOException (500 page) instead of a no-op.
        try {
            q_run('INSERT INTO follows (follower_id,followee_id,created_at) VALUES (?,?,?)', [(int)$me['id'],$target,date('Y-m-d H:i:s')]);
        } catch (\PDOException $e) {
            if ($e->getCode() !== '23505' && $e->getCode() !== '23000') throw $e;
            redirect(rmt_return_to());
        }
        q_run('INSERT INTO notifications (user_id,type,actor_id,target_type,target_id,created_at) VALUES (?,?,?,?,?,?)',
            [$target,'follow',(int)$me['id'],'user',(int)$me['id'],date('Y-m-d H:i:s')]);
    }
    redirect(rmt_return_to());
}

/**
 * Interactable content types -> table. Same allow-list discipline as reports: a type that
 * reaches a table name is never taken raw from the request.
 */
const RMT_INTERACT_TARGETS = [
    'trip'        => 'trips',
    'review'      => 'reviews',
    'guide'       => 'guides',
    'meetup'      => 'meetups',
    'blog_post'   => 'blog_posts',
    'collection'  => 'collections',
    'destination' => 'destinations',
    'post'        => 'posts',
    /* A photograph is a thing people react to, so it is a target like any other. Migration 077
       gave both photo tables the owner and status columns every target here needs. The visibility
       of the trip a photo belongs to is checked separately, in rmt_photo_visible_to(): this map
       only says what a row is, never who may see it. */
    'trip_photo'   => 'trip_photos',
    'review_photo' => 'review_photos',
    /* A plan is where people coordinate: where are we meeting, I will be there at half past, does
       anybody want to share a taxi. That is a comment thread on the plan, not a private message,
       and it is deliberately not a second messaging system. */
    'activity'     => 'trip_activities',
    'buddy'        => 'buddy_posts',
];

/**
 * Is $tt#$tid something $user is allowed to interact with (comment on, like, save)?
 *
 * You may only touch content you can actually SEE. Without this, a stranger could comment on and
 * like another user's unpublished draft purely by guessing its id — the draft 404s for them, but
 * the interaction endpoints never checked. Proven before this fix: @snoop landed a comment and a
 * like on a draft they could not view.
 */
/**
 * Which column names the owner, for each interactable type.
 *
 * Meetups call theirs `host_id`. Everything else uses `user_id`, and the code that reads an owner
 * assumed that everywhere -- so `SELECT user_id FROM meetups` threw a PDOException, which is a 500
 * page, on every attempt to comment on or like a meetup. Confirmed locally before this fix:
 * rmt_can_interact('meetup', 1, $user) threw SQLSTATE[HY000] no such column: user_id.
 */
const RMT_INTERACT_OWNER_COLUMN = ['meetup' => 'host_id'];

function rmt_interact_owner_column(string $tt): string {
    return RMT_INTERACT_OWNER_COLUMN[$tt] ?? 'user_id';
}

/** The id of whoever owns $tt#$tid, or 0 if there is no such row or no such type. */
function rmt_content_owner_id(string $tt, int $tid): int {
    if ($tt === 'destination') return 0; // destinations are not owned by a member
    $table = RMT_INTERACT_TARGETS[$tt] ?? null;
    if (!$table || $tid < 1) return 0;
    $col = rmt_interact_owner_column($tt);
    return (int) (q_one("SELECT {$col} AS owner_id FROM {$table} WHERE id = ?", [$tid])['owner_id'] ?? 0);
}

/**
 * Is $userId blocked from ADDING an interaction to $tt#$tid?
 *
 * rmt_is_blocked() is symmetric: it does not matter who blocked whom, the two of them have stopped
 * interacting. Following, complimenting and messaging already honoured that. Commenting, liking,
 * saving, voting and RSVPing did not, so a block stopped somebody sending you a message and left
 * them free to turn up in the comments under your review -- or at your meetup.
 *
 * Only the ADD direction is gated. Someone who liked your review before you blocked them must
 * still be able to unlike it, and someone who RSVPed must still be able to withdraw; being stuck
 * holding an interaction you cannot take back is the wrong way for this to fail.
 */
function rmt_blocked_from(int $userId, string $tt, int $tid): bool {
    $owner = rmt_content_owner_id($tt, $tid);
    return $owner > 0 && $owner !== $userId && rmt_is_blocked($userId, $owner);
}

function rmt_can_interact(string $tt, int $tid, ?array $user): bool {
    $table = RMT_INTERACT_TARGETS[$tt] ?? null;
    if (!$table || $tid < 1) return false;
    // Destinations are global rows with no owner/status. Talking on a city page is the
    // social action that exists before anyone has written a trip or review.
    if ($tt === 'destination') {
        return (bool) q_one('SELECT id FROM destinations WHERE id = ?', [$tid]);
    }

    /* A photo carries its parent's privacy, so "can I act on this" is "can I see this". Without
       this, a stranger who guessed the id of a photo on a private trip could like it, and the
       owner would be told that somebody they have never heard of liked a photograph nobody was
       supposed to be able to open. */
    if ($tt === 'trip_photo' || $tt === 'review_photo') {
        $photo = rmt_photo_get($tt === 'trip_photo' ? 'trip' : 'review', $tid);
        return $photo !== null && rmt_photo_visible_to($photo, $user);
    }
    /* A travel buddy post is open or closed rather than published; either is a real trip to save. */
    if ($tt === 'buddy') {
        return (bool) q_one("SELECT id FROM buddy_posts WHERE id = ? AND status IN ('open','closed','completed')", [$tid]);
    }
    if ($tt === 'activity') {
        $act = rmt_activity_get($tid);
        return $act !== null && empty($act['cancelled_at']) && rmt_activity_visible_to($act, $user);
    }

    $col = rmt_interact_owner_column($tt);
    $row = q_one("SELECT {$col} AS user_id, status FROM {$table} WHERE id = ?", [$tid]);
    if (!$row) return false;                       // must exist, no ghost interactions
    if (($row['status'] ?? '') === 'published') return true;
    if (!$user) return false;
    if ((int) ($row['user_id'] ?? 0) === (int) $user['id']) return true;   // own draft
    return in_array($user['role'] ?? '', ['admin', 'mod'], true);
}

function react_action(array $a): void {
    require_login(); csrf_check(); $me = current_user();
    $kind = input('kind', 'like') === 'save' ? 'save' : 'like';
    $tbl  = $kind === 'save' ? 'saves' : 'likes';
    $tt   = (string) input('target_type');
    $tid  = (int) input('target_id');

    if (!rmt_can_interact($tt, $tid, $me)) redirect(rmt_return_to());
    if (!rmt_rate_ok('react', (string)$me['id'], 120, 3600)) {
        flash('You are doing that very fast. Try again shortly.');
        redirect(rmt_return_to());
    }

    $has = q_one("SELECT 1 FROM $tbl WHERE user_id=? AND target_type=? AND target_id=?", [(int)$me['id'],$tt,$tid]);
    // Un-liking and un-saving stay open either way; only the add branch below is gated.
    if ($has) db()->prepare("DELETE FROM $tbl WHERE user_id=? AND target_type=? AND target_id=?")->execute([(int)$me['id'],$tt,$tid]);
    else {
        if (rmt_blocked_from((int)$me['id'], $tt, $tid)) redirect(rmt_return_to());
        // A double-click can fire two near-simultaneous requests that both see $has as false; the
        // table's (user_id,target_type,target_id) primary key stops a duplicate row, but the
        // loser previously surfaced as an uncaught PDOException (500 page) instead of just no-op'ing
        // into the same end state the winner already produced.
        try { db()->prepare("INSERT INTO $tbl (user_id,target_type,target_id" . ($kind === 'save' ? ',created_at' : '') . ") VALUES (?,?,?" . ($kind === 'save' ? ',?' : '') . ")")
                  ->execute($kind === 'save' ? [(int)$me['id'],$tt,$tid,date('Y-m-d H:i:s')] : [(int)$me['id'],$tt,$tid]); }
        catch (\PDOException $e) { if ($e->getCode() !== '23505' && $e->getCode() !== '23000') throw $e; }

        /* Somebody liking what you wrote was, until now, invisible to you. It is the smallest
           signal the site produces and the one people come back for.

           Saves now count too, but without a name on them. The original rule here was that a save
           is a note to yourself about somebody else's page and telling them turns a private
           bookmark into a public act, which is right about the person who saved and wrong about
           the person who wrote: "four people saved this trip" is the most useful thing you can
           tell an author, and it says nothing about who. So the signal goes out and the identity
           does not. */
        if ($kind === 'like') rmt_notify_like((int) $me['id'], $tt, $tid);
        if ($kind === 'save') rmt_notify_save($tt, $tid);
        // The add branch only. Taking a like back is not a reaction, and counting it as one would
        // report a page as twice as engaging as it is.
        rmt_track('reaction_created');
    }
    redirect(rmt_return_to());
}

/**
 * Tell an author that something of theirs was saved, without saying by whom.
 *
 * A save is a private bookmark and the person who made it never appears here: the notification
 * carries no actor, and the copy counts rather than names. Once a day per thing at most, so a
 * trip that is being saved steadily does not turn into a stream of identical rows.
 */
function rmt_notify_save(string $tt, int $tid): void {
    $owner = rmt_content_owner_id($tt, $tid);
    if ($owner < 1) return;
    $recent = q_one("SELECT 1 x FROM notifications
                      WHERE user_id = ? AND type = 'save' AND target_type = ? AND target_id = ?
                        AND created_at > ?",
                    [$owner, $tt, $tid, date('Y-m-d H:i:s', strtotime('-1 day'))]);
    if ($recent) return;
    q_run('INSERT INTO notifications (user_id,type,actor_id,target_type,target_id,created_at) VALUES (?,?,?,?,?,?)',
          [$owner, 'save', null, $tt, $tid, date('Y-m-d H:i:s')]);
}

/** How many people have saved one thing. Used by the notification copy, which never names them. */
function rmt_save_count(string $tt, int $tid): int {
    return (int) (q_one('SELECT COUNT(*) n FROM saves WHERE target_type = ? AND target_id = ?',
                        [$tt, $tid])['n'] ?? 0);
}

/**
 * Tell an author their work was liked, once per person per thing.
 *
 * Once ever, not once per like: unliking and liking again is a thing people do by accident with a
 * double tap, and it must not ring somebody's bell twice.
 */
function rmt_notify_like(int $actorId, string $tt, int $tid): void {
    $owner = rmt_content_owner_id($tt, $tid);
    if ($owner < 1 || $owner === $actorId) return;
    if (rmt_is_blocked($owner, $actorId)) return;
    $seen = q_one("SELECT 1 x FROM notifications
                    WHERE user_id=? AND type='like' AND actor_id=? AND target_type=? AND target_id=?",
                  [$owner, $actorId, $tt, $tid]);
    if ($seen) return;
    q_run('INSERT INTO notifications (user_id,type,actor_id,target_type,target_id,created_at) VALUES (?,?,?,?,?,?)',
          [$owner, 'like', $actorId, $tt, $tid, date('Y-m-d H:i:s')]);
}

/**
 * Somebody found a review helpful: the one piece of news that tells a writer the warning worked,
 * and the best reason to come back and write the next one (2026-11-07; before this a helpful vote
 * told its author nothing). Same rules as a like: once per voter per review, never across a block,
 * never for your own, rolled up in the list, in-site only (no email).
 */
function rmt_notify_helpful(int $actorId, int $reviewId): void {
    $owner = rmt_content_owner_id('review', $reviewId);
    if ($owner < 1 || $owner === $actorId) return;
    if (rmt_is_blocked($owner, $actorId)) return;
    if (q_one("SELECT 1 x FROM notifications WHERE user_id=? AND type='helpful' AND actor_id=? AND target_type='review' AND target_id=?",
              [$owner, $actorId, $reviewId])) return;
    q_run('INSERT INTO notifications (user_id,type,actor_id,target_type,target_id,created_at) VALUES (?,?,?,?,?,?)',
          [$owner, 'helpful', $actorId, 'review', $reviewId, date('Y-m-d H:i:s')]);
}

/** POST /destination/been — self-asserted "I've been". Not a review, not a rating. */
function destination_been_action(array $a): void {
    require_login(); csrf_check(); $me = current_user();
    if (rmt_is_editorial($me)) { flash('Editorial accounts do not stamp visits.'); redirect(rmt_return_to()); }
    $did = (int) input('destination_id');
    if (!$did || !dest_by_id($did)) redirect(rmt_return_to());
    if (!rmt_rate_ok('react', (string)$me['id'], 120, 3600)) {
        flash('You are doing that very fast. Try again shortly.');
        redirect(rmt_return_to());
    }
    $on = rmt_visit_toggle((int)$me['id'], $did);
    flash($on ? "Marked as a place you've been. This is not a review and is not a rating." : 'Removed the been stamp.');
    redirect(rmt_return_to());
}

function start_page(array $a): void {
    view('start', [], [
        'title' => 'How to launch RuinMyTrip: join, stamp cities, write a review',
        'description' => 'The site is already live. Create an account, confirm email, mark cities you have been to, and publish one honest review. That is the launch.',
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Start','url'=>url('start')]],
    ]);
}

function founding(array $a): void {
    $n = (int) (q_one("SELECT COUNT(*) c FROM users WHERE status='active' AND role <> ?", [RMT_EDITORIAL_ROLE])['c'] ?? 0);
    $left = max(0, 100 - $n);
    view('founding', compact('n','left'), [
        'title' => 'Founding Traveler: first 100 reviewers on RuinMyTrip',
        'description' => 'Join RuinMyTrip as one of the first 100 travelers to publish a review and earn the Founding Traveler badge. No fake members. No invented reviews.',
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Founding Traveler','url'=>url('founding')]],
    ]);
}

function destination_save_action(array $a): void {
    require_login(); csrf_check(); $me = current_user();
    $did = (int) input('destination_id');
    /* The press, before anything can refuse it. Recorded against the intent rather than the
       outcome, because the gap between the two is the whole point of having both. */
    rmt_track('destination_follow_click', ['source' => 'destination', 'destination_id' => $did ?: null]);
    if (!$did || !dest_by_id($did)) redirect(rmt_return_to());
    if (!rmt_rate_ok('react', (string)$me['id'], 120, 3600)) {
        flash('You are doing that very fast. Try again shortly.');
        redirect(rmt_return_to());
    }
    $uid = (int) $me['id'];
    $has = (bool) q_one("SELECT 1 FROM saves WHERE user_id=? AND target_type='destination' AND target_id=?", [$uid, $did]);
    $wantSaved = rmt_want_on($has);
    if ($has === $wantSaved) redirect(rmt_return_to());   // a retry asks for the state it is in
    if (!$wantSaved) {
        db()->prepare("DELETE FROM saves WHERE user_id=? AND target_type='destination' AND target_id=?")->execute([$uid, $did]);
    } else {
        try {
            db()->prepare("INSERT INTO saves (user_id,target_type,target_id,created_at) VALUES (?, 'destination', ?, ?)")
                ->execute([$uid, $did, date('Y-m-d H:i:s')]);
        } catch (\PDOException $e) {
            if ($e->getCode() !== '23505' && $e->getCode() !== '23000') throw $e;
        }
    }
    if ($wantSaved) rmt_track('destination_follow_success', ['source' => 'destination', 'destination_id' => $did]);
    redirect(rmt_return_to());
}

/**
 * POST /place/save -- collect a place, or un-collect it. Same toggle shape and the same reasoning
 * as destination_save_action above: places are global rows shared by everyone, not user-owned
 * drafts, so rmt_can_interact()'s ownership/visibility model does not apply to them.
 *
 * Only an active place can be saved. A hidden one is not something a visitor can see, and a save
 * is a public-facing count, so it must not be possible to run one up on a page nobody can reach.
 */
function place_save_action(array $a): void {
    require_login(); csrf_check(); $me = current_user();
    $pid = (int) input('place_id');
    $p   = $pid ? rmt_place_by_id($pid) : null;      // any place a visitor can see, closed included

    // Nothing posted means the place's own page, which is where the button lives.
    $return = rmt_return_to($p ? rmt_place_path($p) : '/');

    if (!$p) redirect($return);

    if (!rmt_rate_ok('react', (string) $me['id'], 120, 3600)) {
        flash('You are doing that very fast. Try again shortly.');
        redirect($return);
    }

    $uid = (int) $me['id'];
    $isSaved = rmt_place_is_saved($pid, $uid);
    $wantSaved = rmt_want_on($isSaved);
    if ($isSaved === $wantSaved) redirect($return);     // a second tap asks for the same thing
    if (!$wantSaved) {
        db()->prepare('DELETE FROM saves WHERE user_id=? AND target_type=? AND target_id=?')
            ->execute([$uid, RMT_SAVE_PLACE, $pid]);
        flash('Removed from your saved places.');
    } else {
        // The primary key (user_id,target_type,target_id) already makes a second row impossible.
        // A double-tap -- easy on mobile -- races two requests that both read "not saved"; the
        // loser must land on the same end state as the winner, not on a 500.
        try {
            db()->prepare('INSERT INTO saves (user_id,target_type,target_id,created_at) VALUES (?,?,?,?)')
                ->execute([$uid, RMT_SAVE_PLACE, $pid, date('Y-m-d H:i:s')]);
        } catch (\PDOException $e) {
            if ($e->getCode() !== '23505' && $e->getCode() !== '23000') throw $e;
        }
        flash('Saved. Find it any time under Saved.');
    }
    redirect($return);
}

/**
 * GET /saved -- everything this user has collected, in one place.
 *
 * Three groups because they answer three different questions: places are specific spots to go to,
 * destinations are the older "want to visit" bucket list, and the reading list is saved writing.
 * Until now only the destination bucket had anywhere to appear (buried on the profile) and a saved
 * guide or blog post was effectively write-only -- the save button worked and the save was never
 * shown back to the person who made it.
 *
 * Unpublished and deleted targets fall out via each join's status filter, so a list never links
 * to something the reader cannot open.
 */
function saved_index(array $a): void {
    require_login(); $me = current_user(); $uid = (int) $me['id'];

    $places = rmt_saved_places($uid);

    $dests = q_all("SELECT d.id, d.slug, d.name, d.country, s.created_at saved_at
                      FROM saves s JOIN destinations d ON d.id = s.target_id
                     WHERE s.user_id = ? AND s.target_type = 'destination'
                     ORDER BY COALESCE(s.created_at,'') DESC, d.name", [$uid]);

    // Each query returns the same three columns -- kind, title, and the id/slug the path is built
    // from -- so the view renders one list instead of five near-identical blocks. The path itself is
    // assembled in PHP: SQL string concatenation is not portable (`||` concatenates on Postgres and
    // SQLite but is logical OR on MySQL), and a URL built by the database is a URL nothing tests.
    $reading = [];
    $sources = [
        "SELECT 'guide' kind, g.title, g.id, g.slug, s.created_at saved_at, g.user_id
           FROM saves s JOIN guides g ON g.id = s.target_id AND g.status = 'published'
          WHERE s.user_id = ? AND s.target_type = 'guide'",
        "SELECT 'blog_post' kind, b.title, b.id, b.slug, s.created_at saved_at, b.user_id
           FROM saves s JOIN blog_posts b ON b.id = s.target_id AND b.status = 'published'
          WHERE s.user_id = ? AND s.target_type = 'blog_post'",
        "SELECT 'collection' kind, c.title, c.id, c.slug, s.created_at saved_at, c.user_id
           FROM saves s JOIN collections c ON c.id = s.target_id AND c.status = 'published'
          WHERE s.user_id = ? AND s.target_type = 'collection'",
        "SELECT 'trip' kind, t.title, t.id, t.slug, s.created_at saved_at, t.user_id
           FROM saves s JOIN trips t ON t.id = s.target_id AND t.status = 'published'
          WHERE s.user_id = ? AND s.target_type = 'trip'",
        "SELECT 'review' kind, COALESCE(NULLIF(r.title,''), r.subject_name) title, r.id, r.slug,
                s.created_at saved_at, r.user_id
           FROM saves s JOIN reviews r ON r.id = s.target_id AND r.status = 'published'
          WHERE s.user_id = ? AND s.target_type = 'review'",
        // Saving a post has worked since posts existed; the saved page just never showed them,
        // which is the version of a bug where the button lies.
        "SELECT 'post' kind, p.body title, p.id, '' slug, s.created_at saved_at, p.user_id
           FROM saves s JOIN posts p ON p.id = s.target_id AND p.status = 'published'
          WHERE s.user_id = ? AND s.target_type = 'post'",
        // A meetup you are still deciding about. Cancelled ones stay listed rather than vanishing:
        // the whole reason you saved it was that you were planning around the date.
        "SELECT 'meetup' kind, m.title, m.id, '' slug, s.created_at saved_at, m.host_id user_id
           FROM saves s JOIN meetups m ON m.id = s.target_id
          WHERE s.user_id = ? AND s.target_type = 'meetup'",
        // A travel buddy trip somebody is thinking about joining.
        "SELECT 'buddy' kind, b.title, b.id, '' slug, s.created_at saved_at, b.user_id
           FROM saves s JOIN buddy_posts b ON b.id = s.target_id AND b.status IN ('open','closed','completed')
          WHERE s.user_id = ? AND s.target_type = 'buddy'",
    ];
    foreach ($sources as $sql) {
        foreach (q_all($sql, [$uid]) as $row) {
            $row['path'] = rmt_saved_path((string) $row['kind'], (int) $row['id'], (string) ($row['slug'] ?? ''));
            $reading[] = $row;
        }
    }
    // Sorted in PHP: five separate queries cannot be ordered against each other in SQL without a
    // UNION that would have to agree on column types across drivers for no real gain at this size.
    usort($reading, static fn(array $x, array $y) => strcmp((string)($y['saved_at'] ?? ''), (string)($x['saved_at'] ?? '')));
    authors_fill($reading);

    view('saved', compact('me', 'places', 'dests', 'reading'), [
        'title' => 'Saved | RuinMyTrip',
        'description' => 'The places, destinations and travel writing you have saved on RuinMyTrip.',
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Saved','url'=>url('saved')]],
            'app_shell' => true,
    ]);
}

/**
 * POST /review/{id}/vote — Yelp-style useful/funny/cool. A user can hold any subset of the
 * three at once (three independent toggles), which is why this isn't routed through react_action:
 * that endpoint's tables key on (user,target_type,target_id) with no room for a vote flavor.
 */
function review_vote_action(array $a): void {
    require_login(); csrf_check(); $me = current_user();
    $rid  = (int) $a['id'];
    $type = (string) input('vote_type');

    if (!in_array($type, RMT_REVIEW_VOTE_TYPES, true)) redirect(rmt_return_to());
    if (!rmt_can_interact('review', $rid, $me)) redirect(rmt_return_to());

    $r = q_one('SELECT user_id FROM reviews WHERE id=?', [$rid]);
    if (!$r) redirect(rmt_return_to());
    // Voting your own review up is not a signal from another traveler — it's not one at all.
    if ((int) $r['user_id'] === (int) $me['id']) redirect(rmt_return_to());
    if (rmt_blocked_from((int) $me['id'], 'review', $rid)) redirect(rmt_return_to());

    if (!rmt_rate_ok('review_vote', (string) $me['id'], 120, 3600)) {
        flash('You are doing that very fast. Try again shortly.');
        redirect(rmt_return_to());
    }

    $has = q_one('SELECT 1 FROM review_votes WHERE review_id=? AND user_id=? AND vote_type=?', [$rid, (int) $me['id'], $type]);
    if ($has) {
        db()->prepare('DELETE FROM review_votes WHERE review_id=? AND user_id=? AND vote_type=?')
            ->execute([$rid, (int) $me['id'], $type]);
    } else {
        try {
            q_run('INSERT INTO review_votes (review_id,user_id,vote_type,created_at) VALUES (?,?,?,?)',
                  [$rid, (int) $me['id'], $type, date('Y-m-d H:i:s')]);
        } catch (\PDOException $e) {
            if ($e->getCode() !== '23505' && $e->getCode() !== '23000') throw $e;
            redirect(rmt_return_to());
        }
        rmt_award_badges((int) $r['user_id']); // votes received can newly qualify the author for Elite Traveler
        if ($type === 'useful') rmt_notify_helpful((int) $me['id'], $rid);
    }
    redirect(rmt_return_to());
}

/**
 * POST /compliment — send another traveler's profile a Yelp-style compliment. Add-only (there is
 * no "un-compliment"): a duplicate of the same type from the same sender is just a silent no-op,
 * same spirit as the report-dedup check, so double-clicking the button can't inflate the count.
 */
function compliment_action(array $a): void {
    require_login(); csrf_check(); $me = current_user();
    $toId = (int) input('user_id');
    $type = (string) input('type');

    if (!isset(RMT_COMPLIMENT_TYPES[$type])) redirect(rmt_return_to());
    if (!$toId || $toId === (int) $me['id']) redirect(rmt_return_to());
    if (!q_one("SELECT 1 FROM users WHERE id=? AND status='active'", [$toId])) {
        flash('That traveler is no longer available.'); redirect(rmt_return_to());
    }
    if (rmt_is_blocked((int) $me['id'], $toId)) redirect(rmt_return_to());
    if (!rmt_rate_ok('compliment', (string) $me['id'], 40, 3600)) {
        flash('You are doing that very fast. Try again shortly.');
        redirect(rmt_return_to());
    }

    try {
        q_run('INSERT INTO compliments (from_user_id,to_user_id,type,created_at) VALUES (?,?,?,?)',
              [(int) $me['id'], $toId, $type, date('Y-m-d H:i:s')]);
        q_run('INSERT INTO notifications (user_id,type,actor_id,target_type,target_id,created_at) VALUES (?,?,?,?,?,?)',
              [$toId, 'compliment', (int) $me['id'], 'user', (int) $me['id'], date('Y-m-d H:i:s')]);
        flash('Compliment sent.');
    } catch (\PDOException $e) {
        if ($e->getCode() !== '23505' && $e->getCode() !== '23000') throw $e;
        flash('You already sent that compliment.');
    }
    redirect(rmt_return_to());
}

function comment_action(array $a): void {
    require_login(); csrf_check(); $me = current_user();
    $tt   = (string) input('target_type');
    $tid  = (int) input('target_id');
    $body = trim((string) input('body'));

    if ($body === '' || !rmt_can_interact($tt, $tid, $me)) redirect(rmt_return_to());
    // A block stopped somebody messaging you and left them free to turn up in your comments.
    if (rmt_blocked_from((int)$me['id'], $tt, $tid)) {
        flash('You cannot comment on that.');
        redirect(rmt_return_to());
    }
    // An over-limit comment used to be silently truncated at 2000 chars (mb_substr) with no
    // indication to the author -- silent data loss instead of the validation error every other
    // body-length limit in the app (trip/guide/review) gives.
    if (mb_strlen($body) > 2000) {
        flash('That comment is too long (2000 characters max). Please shorten it and try again.');
        redirect(rmt_return_to());
    }
    if (function_exists('rmt_quality_check') && ($why = rmt_quality_check($body, $me, 'comment')) !== null) {
        flash($why); redirect(rmt_return_to());
    }
    if (!rmt_submit_ok('comment_'.$tt.'_'.$tid, input('_submit'))) {
        flash('That comment was already posted.'); redirect(rmt_return_to());
    }
    if (!rmt_rate_ok('comment', (string)$me['id'], 30, 3600)) {
        flash('You are commenting very fast. Try again shortly.');
        redirect(rmt_return_to());
    }

    /* A reply belongs to one comment on the same thing. Anything else -- a parent from another
       post, a removed one, a reply to a reply -- is flattened into a plain comment rather than
       refused: the words are what the person came to say. */
    $parentId = (int) input('parent_id');
    if ($parentId > 0) {
        $parent = q_one("SELECT id, target_type, target_id, parent_id, status FROM comments WHERE id=?", [$parentId]);
        $parentId = ($parent && $parent['status'] === 'published' && empty($parent['parent_id'])
                     && $parent['target_type'] === $tt && (int) $parent['target_id'] === $tid)
            ? (int) $parent['id'] : 0;
    }

    q_run("INSERT INTO comments (user_id,target_type,target_id,body,status,created_at,parent_id) VALUES (?,?,?,?, 'published', ?,?)",
        [(int)$me['id'], $tt, $tid, $body, date('Y-m-d H:i:s'), $parentId ?: null]);
    rmt_track('comment_created');   // that one happened. Never what it said, never who it was to.

    // Tell the content's author someone commented (follows and compliments already notified, but
    // comments never did). Skip self-comments; @mentions in the body ping their own recipients,
    // minus the author if they were both mentioned and would get this comment notification.
    $owner = rmt_content_owner_id($tt, $tid);
    if ($owner && $owner !== (int)$me['id']) {
        q_run('INSERT INTO notifications (user_id,type,actor_id,target_type,target_id,created_at) VALUES (?,?,?,?,?,?)',
            [$owner, 'comment', (int)$me['id'], $tt, $tid, date('Y-m-d H:i:s')]);
        $href = rmt_notification_target_url($tt, $tid, $owner);
        if ($href) {
            /* Said as what it is: an answer to their question about a city, a comment on their
               trip. A vague "somebody replied" is the email people learn to ignore. Same caps as
               every direct email (one an hour, six a day, confirmed addresses, opt out honoured). */
            [$subj, $line] = rmt_comment_email_words($tt, $tid, (string) $me['username']);
            rmt_notify_email_direct($owner, $subj, $line, $href, 'somebody replied to something you posted');
        }
    }
    // The person actually being answered. Skipped when they wrote the thing anyway: one
    // notification for one event, not two.
    if ($parentId > 0) {
        $parentAuthor = (int) (q_one('SELECT user_id FROM comments WHERE id=?', [$parentId])['user_id'] ?? 0);
        if ($parentAuthor > 0 && $parentAuthor !== (int) $me['id'] && $parentAuthor !== $owner) {
            q_run('INSERT INTO notifications (user_id,type,actor_id,target_type,target_id,created_at) VALUES (?,?,?,?,?,?)',
                [$parentAuthor, 'comment', (int)$me['id'], $tt, $tid, date('Y-m-d H:i:s')]);
            // The person answered hears it by email too, under the same caps as everything else.
            $pHref = rmt_notification_target_url($tt, $tid, $parentAuthor);
            if ($pHref) {
                rmt_notify_email_direct($parentAuthor, 'Somebody replied to your comment on RuinMyTrip',
                    '@' . $me['username'] . ' replied to your comment.', $pHref, 'somebody replied to your comment');
            }
        }
    }
    /* A meetup is a plan other people arranged their day around, so a new line on its page is
       news to everyone going, not only to the host. Without this the discussion existed and
       nobody was told it did: the question "where exactly are we meeting" sat unread until
       somebody happened to reload. The host is not in this list -- the comment notification
       above already reached them. */
    $meetupCrowd = [];
    if ($tt === 'meetup') {
        $hostId = (int) (q_one('SELECT host_id FROM meetups WHERE id=?', [$tid])['host_id'] ?? 0);
        $meetupCrowd = rmt_meetup_discussion_recipients($tid, (int) $me['id'], $hostId);
        rmt_meetup_notify($meetupCrowd, 'meetup_comment', (int) $me['id'], $tid);
    }
    rmt_notify_mentions($tt, $tid, (int)$me['id'], array_merge([$owner], $meetupCrowd), $body);
    redirect(rmt_return_to());
}

/**
 * The subject and line for "somebody commented on your thing", named for the thing.
 *
 * @return array{0:string,1:string}
 */
function rmt_comment_email_words(string $tt, int $tid, string $actor): array {
    $who = '@' . $actor;
    if ($tt === 'post') {
        $city = (string) (q_one('SELECT d.name FROM posts p JOIN destinations d ON d.id = p.destination_id WHERE p.id = ?', [$tid])['name'] ?? '');
        if ($city !== '') return ['Somebody answered your question about ' . $city, $who . ' answered what you asked the ' . $city . ' community.'];
        return ['Somebody replied to your post', $who . ' replied to your post on RuinMyTrip.'];
    }
    if ($tt === 'trip') {
        $city = (string) (q_one('SELECT d.name FROM trips t JOIN destinations d ON d.id = t.destination_id WHERE t.id = ?', [$tid])['name'] ?? '');
        return ['Somebody commented on your ' . ($city !== '' ? $city . ' ' : '') . 'trip', $who . ' commented on your ' . ($city !== '' ? $city . ' ' : '') . 'trip.'];
    }
    if ($tt === 'review') return ['Somebody commented on your review', $who . ' commented on your review on RuinMyTrip.'];
    return ['Somebody replied to you on RuinMyTrip', $who . ' replied to something you wrote.'];
}

/** POST /comment/{id}/delete — author only. Soft delete, same as reviews and trips. */
function comment_delete(array $a): void {
    require_login(); csrf_check(); $me = current_user();
    $c = q_one('SELECT * FROM comments WHERE id=?', [(int)$a['id']]);
    if (!$c) not_found();
    if ((int)$c['user_id'] !== (int)$me['id']) { forbidden('That is not your comment.'); }
    db()->prepare("UPDATE comments SET status='removed' WHERE id=?")->execute([(int)$c['id']]);
    redirect(rmt_return_to());
}

/**
 * POST /comment/{id}/edit - fix your own words. Same length limit and quality rules as posting,
 * and the comment says it was edited, so a reply that answered the original still makes sense.
 */
function comment_edit(array $a): void {
    require_login(); csrf_check(); $me = current_user();
    $c = q_one("SELECT * FROM comments WHERE id=? AND status='published'", [(int) $a['id']]);
    if (!$c) not_found();
    if ((int) $c['user_id'] !== (int) $me['id']) { forbidden('That is not your comment.'); }
    $body = trim((string) input('body'));
    if ($body === '' || $body === (string) $c['body']) redirect(rmt_return_to());
    if (mb_strlen($body) > 2000) {
        flash('That comment is too long (2000 characters max).'); redirect(rmt_return_to());
    }
    if (!rmt_rate_ok('comment_edit', (string) $me['id'], 30, 3600)) {
        flash('You are editing very fast. Try again shortly.'); redirect(rmt_return_to());
    }
    if (function_exists('rmt_quality_check') && ($why = rmt_quality_check($body, $me, 'comment')) !== null) {
        flash($why); redirect(rmt_return_to());
    }
    q_run('UPDATE comments SET body = ?, updated_at = ? WHERE id = ?', [$body, date('Y-m-d H:i:s'), (int) $c['id']]);
    redirect(rmt_return_to());
}

function meetup_rsvp(array $a): void {
    require_login(); csrf_check(); $me=current_user();
    if (!can_host_meetups($me)) rmt_adult_gate($me, '/meetup/'.(int)$a['id'], 'You must be 18+ to RSVP to meetups.', '/meetup/'.(int)$a['id']);
    $mid=(int)$a['id']; $m=q_one('SELECT * FROM meetups WHERE id=?', [$mid]); if(!$m) not_found();
    $has = q_one('SELECT 1 FROM meetup_rsvps WHERE meetup_id=? AND user_id=?', [$mid,(int)$me['id']]);
    // Withdrawing is always allowed -- including from something cancelled or in the past, because
    // being stuck on the going list of a meetup you are not attending is the annoying direction of
    // this check. Only joining is gated.
    if ($has) db()->prepare('DELETE FROM meetup_rsvps WHERE meetup_id=? AND user_id=?')->execute([$mid,(int)$me['id']]);
    else {
        // A meetup is the one place a block has to hold physically: it puts the two of them in
        // the same spot. Withdrawing above is still allowed; only joining is refused.
        if (rmt_blocked_from((int)$me['id'], 'meetup', $mid)) {
            flash('You cannot RSVP to that meetup.'); redirect('/meetup/'.$mid);
        }
        if ($m['status'] === 'cancelled') { flash('That meetup was cancelled.'); redirect('/meetup/'.$mid); }
        if (rmt_meetup_is_past($m))       { flash('That meetup has already happened.'); redirect('/meetup/'.$mid); }
        // Capacity was a published number nothing enforced: a meetup that said 8 accepted forty.
        // Checked here rather than only in the template, because the button is not the door.
        if (rmt_meetup_is_full($m))       { flash('That meetup is full.'); redirect('/meetup/'.$mid); }
        // Same double-click race as react_action/follow_action: the (meetup_id,user_id) primary
        // key stops a duplicate RSVP row, but without this catch the loser of the race got an
        // uncaught PDOException (500 page) instead of a no-op. This one was missed when the other
        // three toggle actions were fixed.
        try {
            db()->prepare("INSERT INTO meetup_rsvps (meetup_id,user_id,status) VALUES (?,?, 'going')")->execute([$mid,(int)$me['id']]);
            // The host had no way of knowing anyone had signed up. Only on a new row, so the
            // loser of a double-tap race does not send a second notification for one RSVP.
            rmt_meetup_notify([(int)$m['host_id']], 'meetup_rsvp', (int)$me['id'], $mid);
        } catch (\PDOException $e) {
            if ($e->getCode() !== '23505' && $e->getCode() !== '23000') throw $e;
        }
    }
    redirect('/meetup/'.$mid);
}

/* ---------- auth ---------- */
function login_form(array $a): void {
    if (is_logged_in()) redirect('/feed');
    view('auth/login', ['errors'=>[], 'return'=>rmt_safe_return_path((string) input('return'))], ['title'=>'Sign in | RuinMyTrip']);
}
function login_submit(array $a): void {
    csrf_check();
    $email = input('email');
    $return = rmt_safe_return_path((string) input('return'));
    // Two limits: per-IP stops broad credential stuffing, per-email stops a targeted attack on
    // one account from a botnet. Either tripping blocks the attempt.
    if (!rmt_rate_ok('login_ip', rmt_client_ip(), 20, 900) || !rmt_rate_ok('login_email', $email, 10, 900)) {
        $mins = (int)ceil(rmt_rate_retry_after(900) / 60);
        view('auth/login', ['errors'=>["Too many sign-in attempts. Try again in about {$mins} minute(s)."], 'return'=>$return],
             ['title'=>'Sign in | RuinMyTrip']); return;
    }
    // A logged-out visit to a protected route redirects here with ?return= set (see
    // require_login()) so signing in lands back where the user was actually headed, not always
    // on /feed -- most noticeable on mobile, where re-finding a page by hand is worse.
    if (attempt_login($email, input('password'))) {
        // Only interesting when it was a review the person was trying to reach.
        if (str_contains($return, '/review/new')) {
            rmt_track('review_login_completed');
            rmt_track('review_return_after_auth');
        }
        rmt_track('login_completed', ['source' => rmt_join_source($return)]);
        flash('Welcome back.');
        redirect($return);
    }
    view('auth/login', ['errors'=>['Incorrect email or password.'], 'return'=>$return], ['title'=>'Sign in | RuinMyTrip']);
}
/**
 * GET /register
 *
 * Carries `return` the way /login does. Somebody who clicked "Write a review" on a place page and
 * had no account was being handed a signup form that had forgotten which place they meant, and
 * landed on the email-verification page afterwards with no way back to it. Intent that survives a
 * sign-in and not a sign-up is intent lost for exactly the people we most need: the ones who have
 * never written a review here before.
 */
function register_form(array $a): void {
    if (is_logged_in()) redirect('/feed');
    $return = rmt_safe_return_path((string) input('return'));
    // Which page talked them into it. Recorded here rather than on submit, because the drop
    // between seeing this form and finishing it is the number worth watching.
    rmt_track('join_view', ['source' => rmt_join_source($return)]);
    view('auth/register', ['errors' => [], 'return' => $return],
         ['title' => 'Join RuinMyTrip']);
}
function register_submit(array $a): void {
    csrf_check();
    $return = rmt_safe_return_path((string) input('return'));
    if ($stop = rmt_join_blocked()) {
        rmt_track('join_failure', ['source' => rmt_join_source($return), 'reason' => $stop['reason']]);
        view('auth/register', ['errors' => [$stop['error']], 'return' => $return],
             ['title' => 'Join RuinMyTrip']); return;
    }
    rmt_track('join_submit', ['source' => rmt_join_source($return)]);
    $t0 = microtime(true);
    $r = rmt_register_quick((string) input('email'), (string) input('password'), input('age_ok') === '1', (string) input('username'));
    if (!empty($r['exists'])) {
        /* The address already has an account. The answer goes to the same place a new signup's
           does, so the response to this POST says nothing about membership; the owner gets an
           email telling them how to get in (rmt_register_existing). It counts toward the join
           limit like a signup, which caps how fast anyone can probe addresses from one place. */
        rmt_join_rate_record();
        rmt_track('join_failure', ['source' => rmt_join_source($return), 'reason' => 'exists']);
        rmt_auth_time_floor($t0);
        flash(RMT_REGISTER_EXISTING_MSG);
        redirect($return !== '' && $return !== '/feed' ? $return : '/plan?welcome=1');
    }
    if ($r['ok']) {
        rmt_auth_time_floor($t0);
        rmt_join_rate_record();
        rmt_track('join_created', ['source' => rmt_join_source($return)]);
        $mailed = (bool) ($r['mail_ok'] ?? false);
        // Somebody who came here to write a review goes back to writing it. Publishing still needs
        // a confirmed email, and the flash says so rather than the redirect silently deciding it:
        // being bounced to a verification page you did not ask for, from a form you were halfway
        // through, is how a first review stops being written.
        /* Whether the email actually went is carried to the page rather than only announced in a
           flash, because the page asserts "We sent a link to you" on its own and the two used to
           contradict each other on the first screen a new member ever sees. A raw path printed in
           the sentence has also gone: the button that requests a new link is already on it. */
        $heading = $mailed
            ? 'Welcome to RuinMyTrip. Check your email to confirm your address.'
            : 'Welcome to RuinMyTrip. The confirmation email did not go out. You can ask for another one below.';
        $_SESSION['rmt_mail_ok'] = $mailed ? '1' : '0';
        if ($return !== '' && $return !== '/feed') {
            if (str_contains($return, '/review/new')) {
                rmt_track('review_signup_completed');
                rmt_track('review_return_after_auth');
            }
            flash($heading . ' You can write now and save a draft; confirming lets you publish.');
            redirect($return);
        }
        /* The first thing a new member is asked is where they are going next (2026-10-01). The
           confirmation link is in their inbox; a trip they add now is held and goes live on the
           click, and the verify page is one tap away from the flash. */
        flash($heading . ' Meanwhile: where are you going next?');
        redirect('/plan?welcome=1');
    }
    rmt_track('join_failure', ['source' => rmt_join_source($return), 'reason' => 'validation']);
    view('auth/register', ['errors'=>$r['errors'], 'return'=>$return], ['title'=>'Join RuinMyTrip']);
}
/**
 * GET /logout renders a page with a Sign out button and changes nothing. Signing out used to be
 * a GET, so any page anywhere could sign a member out with an <img src="/logout">; the action is
 * now POST /logout with the CSRF token (logout_action). Old links and bookmarks still land here
 * rather than on a 404.
 */
function logout_form(array $a): void {
    view('auth/logout', ['me' => current_user()],
         ['title' => 'Sign out | RuinMyTrip', 'robots' => 'noindex,nofollow', 'canonical' => '']);
}
/** POST /logout */
function logout_action(array $a): void { csrf_check(); logout(); flash('Signed out.'); redirect('/'); }

/* ---------- email verification ---------- */

/** GET /verify-email — with ?token= consumes it; without, shows the "check your inbox" page. */
/**
 * GET /verify-email
 *
 * With ?token=, this ONLY validates the token and renders a confirm page — it does NOT consume
 * it. A GET must be safe: email security scanners and link-preview bots (Gmail, Outlook Safe
 * Links, corporate proxies) prefetch every URL in a message, so a GET that burned a single-use
 * token verified the account as the BOT and left the human with "invalid or expired". The
 * destructive step is POST /verify-email/confirm, which bots do not issue. Reproduced on prod:
 * a GoogleImageProxy GET consumed the token before the user clicked.
 */
function verify_email(array $a): void {
    /* noindex, nofollow, no canonical on every branch below. One of these URLs carries a
       single-use token in the query string, and the others are a per-account interstitial that
       says nothing to a stranger. None of the four is a page a search engine should hold, and a
       canonical would invite it to. */
    $raw = (string) input('token');
    if ($raw === '') {
        $me = current_user();
        /* Read once. If the send failed the page has to say so instead of claiming it sent, and
           on the next visit we no longer know, so it says the neutral thing. */
        $mailSent = !isset($_SESSION['rmt_mail_ok']) || $_SESSION['rmt_mail_ok'] === '1';
        unset($_SESSION['rmt_mail_ok']);
        view('auth/verify_notice', ['me'=>$me, 'verified'=>email_is_verified($me), 'mailSent'=>$mailSent],
             ['title'=>'Confirm your email | RuinMyTrip', 'robots'=>'noindex,nofollow', 'canonical'=>'']);
        return;
    }
    $row = rmt_token_lookup($raw, 'verify');
    if (!$row) {
        // Token missing/used/expired. If it was already used the account is likely verified, so
        // point them at sign-in rather than a dead-end error.
        view('auth/verify_notice', ['me'=>current_user(), 'verified'=>false,
             'errors'=>['This confirmation link has already been used or has expired. '
                      . 'If you already confirmed, just sign in. Otherwise request a new link below.']],
             ['title'=>'Confirm your email | RuinMyTrip', 'robots'=>'noindex,nofollow', 'canonical'=>'']);
        return;
    }
    // Valid token — show a one-click confirm page. Nothing is consumed on GET.
    view('auth/verify_confirm', ['token'=>$raw, 'email'=>$row['email'] ?? null],
         ['title'=>'Confirm your email | RuinMyTrip', 'robots'=>'noindex,nofollow', 'canonical'=>'']);
}

/** POST /verify-email/confirm — the actual, human-triggered verification. */
function verify_email_confirm(array $a): void {
    csrf_check();
    $raw = (string) input('token');
    $row = rmt_token_lookup($raw, 'verify');
    if (!$row) {
        view('auth/verify_notice', ['me'=>current_user(), 'verified'=>false,
             'errors'=>['This confirmation link has already been used or has expired. '
                      . 'If you already confirmed, just sign in. Otherwise request a new link below.']],
             ['title'=>'Confirm your email | RuinMyTrip', 'robots'=>'noindex,nofollow', 'canonical'=>'']);
        return;
    }
    $firstConfirm = empty(q_one('SELECT email_verified_at FROM users WHERE id = ?', [(int) $row['user_id']])['email_verified_at'] ?? null);
    db()->prepare('UPDATE users SET email_verified_at = COALESCE(email_verified_at, ?) WHERE id = ?')
        ->execute([date('Y-m-d H:i:s'), (int)$row['user_id']]);
    rmt_token_consume((int)$row['id']);
    rmt_track('join_confirmed');
    if ($firstConfirm && function_exists('rmt_welcome_email')) rmt_welcome_email((int) $row['user_id']);
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$row['user_id'];
    /* Whatever they wrote before the email arrived goes live now, in the same request. Making
       somebody retype their travel dates as the price of confirming an address is how a new
       member's first five minutes end. */
    /* Read the account by id, not through current_user(): that caches its first answer for the
       request, and in a browser that was signed out a moment ago (the mail app that opened this
       link) the first answer was nobody. Everything held was then applied to user 0, which wrote
       nothing, so a trip confirmed from a phone's mail app never went live. */
    $confirmed = (array) q_one("SELECT u.*, p.display_name, p.avatar_url FROM users u
                                  LEFT JOIN profiles p ON p.user_id = u.id
                                 WHERE u.id = ? AND u.status = 'active'", [(int) $row['user_id']]);
    $applied = $confirmed ? rmt_pending_apply($confirmed) : ['going' => false, 'hello' => false, 'trip' => false, 'buddy' => false, 'post' => false];
    $released = rmt_reviews_release_held((int) $row['user_id']);
    // Match alerts set with this address before the account existed become its trips and follows.
    if ($confirmed && function_exists('rmt_alerts_adopt')) rmt_alerts_adopt($confirmed);
    /* A first trip that was waiting on this click is the most valuable thing that just happened,
       and it gets the landing. Being told "email confirmed" and dropped on a welcome page, while
       the trip you wrote ten minutes ago sits somewhere unmentioned, is how the moment is lost. */
    if (!empty($applied['buddy_needs_age'])) {
        // The buddy post is waiting on the 18+ step; it is asked now, then they land where they would have.
        $after = !empty($applied['trip_id']) ? '/matches?new=' . (int) $applied['trip_id'] : '/buddies';
        flash(!empty($applied['trip_id'])
            ? 'Email confirmed. Your trip is live. One question before it is listed for travel buddies.'
            : 'Email confirmed. One question before your travel buddy post goes up.');
        redirect('/account/age?return=' . rawurlencode($after));
    }
    if (!empty($applied['trip']) && !empty($applied['trip_id'])) {
        /* Same landing as posting a trip while already confirmed: the people, not the page about
           the trip. A traveler who has just written where they are going is asking one question,
           and it is not "what does my own trip look like". */
        flash(!empty($applied['buddy_id'])
            ? 'Email confirmed. Your trip and your travel buddy post are live. Here is who else will be there.'
            : 'Email confirmed. Your trip is live. Here is who else will be there.');
        redirect('/matches?new=' . (int) $applied['trip_id']);
    }
    if (!empty($applied['post']) && !empty($applied['post_id'])) {
        // A question asked on a city page before the account existed: back to that city's thread.
        flash('Email confirmed. Your question is live, and you will hear when somebody answers.');
        redirect('/post/' . (int) $applied['post_id']);
    }
    if (!empty($applied['buddy']) && !empty($applied['buddy_id'])) {
        flash('Email confirmed. Your travel buddy post is live.');
        redirect('/buddy/' . (int) $applied['buddy_id']);
    }
    if ($applied['going'] && $applied['hello']) {
        flash('Email confirmed. Your dates and your first post are live.');
        redirect('/matches');
    }
    if ($applied['going']) {
        flash('Email confirmed. Your dates are live. Here is who else will be there.');
        redirect('/matches');
    }
    if ($applied['hello']) {
        flash('Email confirmed. Your first post is live.');
        redirect('/talk');
    }
    if ($released) {
        flash($released === 1 ? 'Email confirmed. Your review is live.'
                              : 'Email confirmed. Your ' . $released . ' reviews are live.');
        if ($released === 1 && ($one = q_one("SELECT id, slug FROM reviews WHERE user_id = ? AND status = 'published'
                                               ORDER BY updated_at DESC, id DESC LIMIT 1", [(int) $row['user_id']]))) {
            redirect('/review/' . (int) $one['id'] . '/' . $one['slug'] . '?published=1');
        }
        redirect('/reviews?mine=1');
    }
    /* Somebody who came in on a campaign about a real window arrived to do one thing, and this is
       the moment they can finally do it. Back to the trip form with the city and the dates already
       in it, rather than to a welcome page that asks them to start again. Nothing is created for
       them: they still choose and submit. */
    if (function_exists('rmt_acq_window') && ($w = rmt_acq_window()) !== null) {
        flash('Email confirmed. Add your ' . $w['label'] . ' dates and see who else will be there.');
        redirect(str_replace(rtrim((string) cfg('app_url'), '/'), '', rmt_acq_trip_link($w)));
    }
    flash('Email confirmed. Welcome to RuinMyTrip.');
    redirect('/welcome');
}

/** POST /verify-email/resend */
function verify_email_resend(array $a): void {
    require_login(); csrf_check();
    $me = current_user();
    if (email_is_verified($me)) { flash('Your email is already confirmed.'); redirect('/feed'); }
    if (!rmt_rate_ok('verify_resend', (string)$me['email'], 3, 3600)) {
        flash('Too many emails requested. Try again in an hour.'); redirect('/verify-email');
    }
    [$ok, $detail] = send_verification_email($me);
    flash($ok ? 'Confirmation email sent. Check your inbox.'
              : 'We could not send that email right now. Please try again shortly.');
    redirect('/verify-email');
}

/* ---------- password reset ---------- */

function forgot_form(array $a): void {
    view('auth/forgot', ['errors'=>[], 'sent'=>false], ['title'=>'Reset your password | RuinMyTrip']);
}

/**
 * POST /forgot-password
 * Always renders the same "if that address exists, we sent a link" result — revealing whether
 * an email is registered would leak membership, which for a travel/meetup product is a privacy
 * problem, not just an auth one.
 */
function forgot_submit(array $a): void {
    csrf_check();
    $email = strtolower(trim(input('email')));
    $t0 = microtime(true);
    $allowed = rmt_rate_ok('forgot_ip', rmt_client_ip(), 10, 3600)
            && rmt_rate_ok('forgot_email', $email, 3, 3600);
    if ($allowed && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $u = q_one('SELECT * FROM users WHERE email = ?', [$email]);
        if ($u && $u['status'] !== 'suspended') send_password_reset_email($u);
    }
    // Sending happens only for a registered address; the floor keeps that off the clock.
    rmt_auth_time_floor($t0);
    view('auth/forgot', ['errors'=>[], 'sent'=>true], ['title'=>'Reset your password | RuinMyTrip']);
}

function reset_form(array $a): void {
    $raw = (string) input('token');
    $row = rmt_token_lookup($raw, 'reset');
    view('auth/reset', ['token'=>$raw, 'valid'=>(bool)$row, 'errors'=>[]],
         ['title'=>'Choose a new password | RuinMyTrip']);
}

function reset_submit(array $a): void {
    csrf_check();
    $raw = (string) input('token');
    $row = rmt_token_lookup($raw, 'reset');
    if (!$row) {
        view('auth/reset', ['token'=>$raw, 'valid'=>false, 'errors'=>['That reset link is invalid or has expired.']],
             ['title'=>'Choose a new password | RuinMyTrip']); return;
    }
    $pw = (string) input('password');
    $pw2 = (string) input('password_confirm');
    $errors = [];
    if (strlen($pw) < 8) $errors[] = 'Password must be at least 8 characters.';
    if ($pw !== $pw2)    $errors[] = 'Those passwords do not match.';
    if ($errors) {
        view('auth/reset', ['token'=>$raw, 'valid'=>true, 'errors'=>$errors],
             ['title'=>'Choose a new password | RuinMyTrip']); return;
    }
    $uid = (int) $row['user_id'];
    // Claim the link before acting on it: of two submissions racing on one link, only one wins.
    if (!rmt_token_consume((int)$row['id'])) {
        view('auth/reset', ['token'=>$raw, 'valid'=>false, 'errors'=>['That reset link is invalid or has expired.']],
             ['title'=>'Choose a new password | RuinMyTrip']); return;
    }
    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($pw, PASSWORD_BCRYPT), $uid]);
    rmt_token_burn_all($uid, 'reset');   // any other outstanding reset links die with this one

    // Completing a reset proves control of the mailbox, so it also confirms the address.
    db()->prepare('UPDATE users SET email_verified_at = COALESCE(email_verified_at, ?) WHERE id = ?')
        ->execute([date('Y-m-d H:i:s'), $uid]);

    session_regenerate_id(true);
    // A reset is how a member takes back an account somebody else got into: every other session
    // signed in as them ends here, or the intruder stays signed in with the new password set.
    rmt_sessions_end_for_user($uid, session_id());
    $_SESSION['uid'] = $uid;
    flash('Password updated. You are signed in.');
    redirect('/feed');
}

function settings_form(array $a): void {
    // /settings predates /u/{username}/edit and is still linked from older pages. Keep it working
    // by sending it to the canonical editor rather than maintaining two forms that can drift.
    require_login();
    redirect('/u/'.current_user()['username'].'/edit');
}
function settings_save(array $a): void {
    require_login(); csrf_check(); $me = current_user();
    $v = rmt_profile_validate($_POST);
    if (!$v['ok']) {
        view('profile_edit', ['me'=>$me, 'errors'=>$v['errors'], 'p'=>array_merge($me, $_POST)],
             ['title'=>'Edit your profile | RuinMyTrip']); return;
    }
    $d = $v['data'];
    // A member whose profile row never existed would otherwise save into nothing and be told it
    // worked. Six such accounts exist on the live database.
    rmt_profile_ensure((int) $me['id']);
    db()->prepare('UPDATE profiles SET display_name=?, bio=?, home_city=?, avatar_url=?,
                                       home_destination_id=?, travel_style=?, open_to_meeting=?
                                 WHERE user_id=?')
        ->execute([$d['display_name'], $d['bio'], $d['home_city'], $d['avatar_url'],
                   $d['home_destination_id'] ?? null, $d['travel_style'] ?? null,
                   (int) ($d['open_to_meeting'] ?? 0), (int)$me['id']]);
    if (function_exists('rmt_vibe_save') && (isset($_POST['budget_level']) || isset($_POST['travel_pace']))) rmt_vibe_save((int) $me['id'], $_POST);
    flash('Profile updated.'); redirect('/u/'.$me['username']);
}

/* ---------- report & admin ---------- */
/**
 * Reportable content types -> the table each lives in. An allow-list, not a free-text field:
 * target_type reaching a table name must never be attacker-controlled.
 */
const RMT_REPORT_TARGETS = [
    'review'     => 'reviews',
    'trip'       => 'trips',
    'guide'      => 'guides',
    'blog_post'  => 'blog_posts',
    'meetup'     => 'meetups',
    'buddy'      => 'buddy_posts',
    'comment'    => 'comments',
    'user'       => 'users',
    'collection' => 'collections',
    'post'       => 'posts',
    /* A plan can now be the thing somebody needs to report: strangers turn up to these. */
    'activity'   => 'trip_activities',
    /* Photographs, each in their own table, because a picture is the thing most likely to need
       taking down quickly and the report route was the one way to reach a moderator. */
    'trip_photo'     => 'trip_photos',
    'review_photo'   => 'review_photos',
    'activity_photo' => 'activity_photos',
    /* A message. Reporting one is the only way a moderator ever learns about a private message,
       and blocking alone leaves the sender free to do the same thing to somebody else. */
    'message'    => 'messages',
    /* A line in a trip chat, which only the people on the trip can see, for the same reason. */
    'trip_message' => 'trip_messages',
    /* A line in a sailing chat, which only the members on that sailing can see. */
    'sailing_message' => 'sailing_messages',
    /* A line in a city room, which only travelers checked in to that city can see. */
    'room_message' => 'city_room_messages',
    /* A reference one member wrote about another. Its subject reports it to dispute it. */
    'reference'    => 'member_references',
    /* A stay, reported by its guest or its host. */
    'stay'         => 'stay_requests',
];

/**
 * Which column holds the author, where it is not `user_id`.
 *
 * A meetup calls its owner `host_id` and a message calls it `sender_id`. Reading the wrong one
 * silently returns nothing, which here meant the "you cannot report your own content" check quietly
 * passed on both types.
 */
const RMT_REPORT_OWNER_COLUMN = [
    'reference' => 'from_user_id',
    // A stay has two people in it and both may report it, so report_submit() skips the own-content
    // check for stays and asks rmt_stay_party() instead. guest_id is listed so the column exists.
    'stay'      => 'guest_id',
    'meetup'  => 'host_id',
    'message' => 'sender_id',
];
const RMT_REPORT_REASONS = ['abuse', 'spam', 'misinformation', 'unsafe', 'off_topic', 'other'];

function report_form(array $a): void {
    require_login();
    view('report', ['tt'=>input('target_type'),'tid'=>input('target_id'),'errors'=>[]],
         ['title'=>'Report content | RuinMyTrip']);
}

/**
 * POST /report
 *
 * A report queue is only useful if what lands in it is real. Without these checks the queue is
 * trivially floodable: before this, one account filed 31 reports on the same review, plus a
 * report against a nonexistent id and one with an invented target_type.
 */
function report_submit(array $a): void {
    require_login(); csrf_check(); $me = current_user();

    $tt     = (string) input('target_type');
    $tid    = (int) input('target_id');
    $reason = (string) input('reason');
    $details= trim((string) input('details'));
    $errors = [];

    if (!isset(RMT_REPORT_TARGETS[$tt])) $errors[] = 'That is not something you can report.';
    if (!in_array($reason, RMT_REPORT_REASONS, true)) $errors[] = 'Choose a reason for the report.';
    if (mb_strlen($details) > 2000) $errors[] = 'Please keep the details under 2000 characters.';

    // The target must actually exist — a queue full of reports against nothing wastes the one
    // resource moderation has, which is attention.
    if (!$errors) {
        $table = RMT_REPORT_TARGETS[$tt];
        if (!q_one("SELECT 1 FROM {$table} WHERE id = ?", [$tid])) {
            $errors[] = 'That content no longer exists.';
        }
        /* A trip chat line is only reportable by somebody who can read it. */
        if (!$errors && $tt === 'stay' && !rmt_stay_party(rmt_stay($tid), $me)) $errors[] = 'That content no longer exists.';
        if (!$errors && $tt === 'trip_message') {
            $tr = q_one('SELECT t.* FROM trip_messages m JOIN trips t ON t.id = m.trip_id WHERE m.id = ?', [$tid]);
            if (!rmt_trip_chat_allowed($tr, $me)) $errors[] = 'That content no longer exists.';
        }
        if (!$errors && $tt === 'sailing_message') {
            $sr = q_one('SELECT r.* FROM sailing_messages m JOIN sailing_rooms r ON r.id = m.room_id WHERE m.id = ?', [$tid]);
            if (!$sr || !rmt_sailing_chat_allowed((string) $sr['ship_key'], (string) $sr['sail_date'], $me)) $errors[] = 'That content no longer exists.';
        }
        /* A city room line is reportable by anybody who has been checked in to that city, now or
           before: the reporter's own check-in may have run out by the time they report. */
        if (!$errors && $tt === 'room_message' && !q_one(
                'SELECT 1 FROM city_room_messages m JOIN city_rooms r ON r.id = m.room_id
                   JOIN active_checkins c ON c.destination_id = r.destination_id AND c.user_id = ?
                  WHERE m.id = ? LIMIT 1', [(int) $me['id'], $tid])) {
            $errors[] = 'That content no longer exists.';
        }
    }

    // You cannot report your own content, and you cannot report the same thing twice while the
    // first report is still open.
    if (!$errors && !in_array($tt, ['user', 'stay'], true)) {
        $table = RMT_REPORT_TARGETS[$tt];
        $col   = RMT_REPORT_OWNER_COLUMN[$tt] ?? 'user_id';
        $owner = q_one("SELECT {$col} owner_id FROM {$table} WHERE id = ?", [$tid]);
        if ($owner && (int)($owner['owner_id'] ?? 0) === (int)$me['id']) {
            $errors[] = 'You cannot report your own content. Edit or delete it instead.';
        }
    }
    if (!$errors && $tt === 'user' && $tid === (int)$me['id']) {
        $errors[] = 'You cannot report yourself.';
    }
    if (!$errors) {
        $dupe = q_one("SELECT 1 FROM reports WHERE reporter_id=? AND target_type=? AND target_id=? AND status='open'",
                      [(int)$me['id'], $tt, $tid]);
        if ($dupe) $errors[] = 'You have already reported this. Our moderators are looking at it.';
    }

    // Rate limit regardless of outcome, so probing for what exists is also throttled.
    if (!rmt_rate_ok('report', (string)$me['id'], 10, 3600)) {
        $errors[] = 'You have sent a lot of reports. Try again later.';
    }

    if ($errors) {
        view('report', ['tt'=>$tt, 'tid'=>$tid, 'errors'=>$errors],
             ['title'=>'Report content | RuinMyTrip']); return;
    }

    q_run("INSERT INTO reports (reporter_id,target_type,target_id,reason,details,status,created_at)
           VALUES (?,?,?,?,?, 'open', ?)",
        [(int)$me['id'], $tt, $tid, $reason, $details ?: null, date('Y-m-d H:i:s')]);
    rmt_report_alert_staff($tt, $reason);
    flash('Thanks. Our moderators will review this.');
    redirect('/');
}

function admin_dashboard(array $a): void {
    require_role('admin','mod');
    $reports = q_all("SELECT r.*, u.username reporter FROM reports r JOIN users u ON u.id=r.reporter_id
                      WHERE r.status='open' ORDER BY r.id DESC");
    $stats = [
        'users'=>(int)(q_one('SELECT COUNT(*) c FROM users')['c']??0),
        'trips'=>(int)(q_one('SELECT COUNT(*) c FROM trips')['c']??0),
        'reviews'=>(int)(q_one('SELECT COUNT(*) c FROM reviews')['c']??0),
        'meetups'=>(int)(q_one('SELECT COUNT(*) c FROM meetups')['c']??0),
        'open_reports'=>count($reports),
    ];
    view('admin', compact('reports','stats'), ['title'=>'Moderation | RuinMyTrip']);
}
/* ===========================================================================
 * Admin place editor
 * ======================================================================== */

/** GET /admin/places — everything an editor might want to fill in, with a filter. */
/**
 * POST /admin/places/import -- pull real places for one city from a provider.
 *
 * The same work the CLI script does, behind a button, because the person who decides which cities
 * this site should cover should not need a shell to act on it. Admin only, rate limited, and it
 * runs one city and one type at a time: a public Overpass endpoint answers a narrow question and
 * times out on a greedy one.
 */
function admin_places_import(array $a): void {
    require_role('admin');
    csrf_check();

    $slug = trim((string) input('city'));
    $type = (string) input('type');
    $limit = max(1, min(120, (int) input('limit') ?: 40));
    $back = '/admin/places';

    $dest = q_one('SELECT * FROM destinations WHERE slug = ?', [$slug]);
    if (!$dest) { flash('No city with that slug.'); redirect($back); }
    if (!in_array($type, RMT_PLACE_TYPES, true)) { flash('Pick a kind of place.'); redirect($back); }

    /* One import at a time. Overpass is a free public service run by volunteers and hammering it
       is how this site loses access to the only place data it is allowed to keep. */
    if (!rmt_rate_ok('place_import', 'global', 6, 600)) {
        flash('That is a lot of importing at once. Give the provider a few minutes.');
        redirect($back);
    }

    $pull = rmt_osm_places_for_destination($dest, $type, $limit);
    if (!$pull['ok']) { flash('The provider did not answer: ' . (string) $pull['error']); redirect($back); }

    $res = rmt_place_import_batch((int) $dest['id'], $pull['rows']);
    foreach ($res['details'] as $i => $d) {
        $ref = (string) ($pull['rows'][$i]['source_ref'] ?? '');
        if (!$d['place_id'] || $ref === '') continue;
        foreach ($pull['aliases'][$ref] ?? [] as $alias) {
            rmt_place_alias_add((int) $d['place_id'], $alias, 'openstreetmap');
        }
    }
    flash(sprintf('%s: %d new, %d updated, %d skipped.', (string) $dest['name'],
                  $res['created'], $res['updated'], $res['skipped']));
    redirect($back);
}

function admin_places_index(array $a): void {
    require_role('admin', 'mod');
    $q = trim((string) input('q'));
    $rows = rmt_admin_places($q);
    foreach ($rows as &$r) $r['completeness'] = rmt_place_completeness($r);
    unset($r);
    view('admin_places', ['rows' => $rows, 'q' => $q,
                          'coverage' => rmt_place_coverage(),
                          'refusals' => rmt_enrichment_refusals(),
                          'stale'    => rmt_stale_places(180, 50)],
         ['title' => 'Places | RuinMyTrip admin']);
}

/**
 * GET /admin/search — what people looked for and what they found.
 *
 * Internal. A query that returns nothing is the clearest statement a traveler can make about what
 * this site does not have yet, and it costs nothing to listen to. Nothing here identifies anybody:
 * the log holds a normalised query, a count and a timestamp.
 */
function admin_search_report(array $a): void {
    require_role('admin', 'mod');
    $days = max(1, min(365, (int) (input('days') ?: 90)));
    view('admin_search', [
        'days'     => $days,
        'zero'     => rmt_search_zero_results($days, 60),
        'low'      => rmt_search_low_results($days, 30, 2),
        'top'      => q_all("SELECT query_norm, COUNT(*) searches, MAX(result_count) best
                               FROM search_log WHERE result_count >= 0 AND created_at >= ?
                              GROUP BY query_norm ORDER BY searches DESC LIMIT 25",
                            [date('Y-m-d H:i:s', strtotime('-' . $days . ' days'))]),
        'clicks'   => q_all("SELECT clicked_type, COUNT(*) clicks, ROUND(AVG(clicked_position * 1.0), 2) avg_position
                               FROM search_log WHERE clicked_type IS NOT NULL AND created_at >= ?
                              GROUP BY clicked_type ORDER BY clicks DESC",
                            [date('Y-m-d H:i:s', strtotime('-' . $days . ' days'))]),
        'total'    => (int) (q_one('SELECT COUNT(*) c FROM search_log WHERE created_at >= ?',
                            [date('Y-m-d H:i:s', strtotime('-' . $days . ' days'))])['c'] ?? 0),
    ], ['title' => 'Search | RuinMyTrip admin']);
}

/**
 * GET /admin/destinations — where the data actually is.
 *
 * Internal. This is the view that will eventually decide which destinations can carry a category
 * landing page without it being thin, so it counts the things that make a page worth having:
 * places by kind, how many are located, how many neighborhoods emerged, community reviews, and
 * when somebody last wrote one.
 */
function admin_destinations_report(array $a): void {
    require_role('admin', 'mod');
    $rows = rmt_destination_quality(400);
    foreach ($rows as &$r) {
        foreach (['places','hotels','restaurants','attractions','located','neighborhoods','reviews',
                  'reviewers','places_reviewed','places_rankable','photos'] as $k) {
            $r[$k] = (int) ($r[$k] ?? 0);
        }
        // A destination is "ready" when there is enough to fill a discovery page honestly: places
        // across more than one kind, coordinates on most of them, and reviews behind them.
        $kinds = ($r['hotels'] > 0 ? 1 : 0) + ($r['restaurants'] > 0 ? 1 : 0) + ($r['attractions'] > 0 ? 1 : 0);
        $r['ready'] = $r['places'] >= 5 && $kinds >= 2 && $r['reviews'] >= 5
                      && $r['located'] >= (int) ceil($r['places'] * 0.6);
        // Separately: is there enough COMMUNITY here for a ranked page to say anything? Three
        // rankable places from at least three different people. Place data readiness and community
        // readiness are different questions and a destination can pass one and fail the other --
        // today every destination does exactly that.
        $r['community_ready'] = $r['places_rankable'] >= 3 && $r['reviewers'] >= 3;
    }
    unset($r);
    usort($rows, static fn($x, $y) => [$y['ready'], $y['places']] <=> [$x['ready'], $x['places']]);
    view('admin_destinations', ['rows' => $rows], ['title' => 'Destinations | RuinMyTrip admin']);
}

/**
 * GET /admin/funnel — where people give up between wanting to write and having written.
 *
 * Internal. Counts attempts, not people: nothing here can name anybody, and the questions it
 * answers do not need it to.
 */
/**
 * GET /admin/seo - what is in the index, what is not, and why not.
 *
 * Built so expansion is a decision made against a number rather than a guess. Every row comes from
 * the same rmt_indexable() the sitemap and the page's robots tag use, so this view cannot show a
 * verdict that differs from the one crawlers actually get.
 */
/** GET /about - what this site is, in the site's own words, with live numbers. */
function page_about(array $a): void {
    $one = static fn(string $sql, array $args = []): int => (int) (q_one($sql, $args)['c'] ?? 0);
    $counts = [
        'destinations' => $one('SELECT COUNT(*) c FROM destinations'),
        'places'       => $one("SELECT COUNT(*) c FROM places WHERE status = 'active'"),
        // The number that matters, counted the same way every other honest count on this site is:
        // published, and not ours.
        'community_reviews' => $one("SELECT COUNT(*) c FROM reviews r JOIN users u ON u.id = r.user_id
                                      WHERE r.status = 'published' AND u.role <> ?", [RMT_EDITORIAL_ROLE]),
        'reviewers' => $one("SELECT COUNT(DISTINCT r.user_id) c FROM reviews r JOIN users u ON u.id = r.user_id
                              WHERE r.status = 'published' AND u.role <> ?", [RMT_EDITORIAL_ROLE]),
    ];
    view('legal/about', ['counts' => $counts], [
        'title' => 'About RuinMyTrip: what this site is and what it promises',
        'description' => 'A travel discovery and review community built on honest traveler experiences. What we promise, what we are not, and how editorial content is kept separate.',
        'breadcrumbs' => [['name' => 'Home', 'url' => url()], ['name' => 'About', 'url' => url('about')]],
    ]);
}

/** GET /contact - where to send what, with the in-product routes first. */
function page_contact(array $a): void {
    view('legal/contact', ['errors' => [], 'sent' => false], [
        'title' => 'Contact RuinMyTrip',
        'description' => 'How to report a wrong address or opening hours, report a review, tell us about a missing place, or reach us about anything else.',
        'breadcrumbs' => [['name' => 'Home', 'url' => url()], ['name' => 'Contact', 'url' => url('contact')]],
    ]);
}

/**
 * GET /p/<slug>/correct - tell us something on this place page is wrong.
 *
 * No account needed. A correction we never hear about because the form wanted a login is worse for
 * the next reader than one we hear about anonymously and have to check ourselves.
 */
function place_correct_form(array $a): void {
    $p = rmt_place_by_slug((string) $a['slug']);
    // Any public status: "it reopened" or "it moved" is exactly the correction a closed page needs.
    if (!$p || !rmt_place_is_public((string) $p['status'])) { not_found(); return; }
    view('place_correct', ['p' => $p, 'errors' => [], 'sent' => false], [
        'title' => 'Suggest a correction to ' . $p['name'] . ' - RuinMyTrip',
        'description' => 'Tell us if the address, opening hours or details for ' . $p['name'] . ' are wrong.',
        // A form is not a page anybody should arrive at from a search result.
        'robots' => rmt_robots_for(rmt_indexable('filter')),
        'canonical' => url(ltrim(rmt_place_path($p), '/')),
    ]);
}

/** POST /p/<slug>/correct */
function place_correct_submit(array $a): void {
    csrf_check();
    $p = rmt_place_by_slug((string) $a['slug']);
    if (!$p || !rmt_place_is_public((string) $p['status'])) { not_found(); return; }
    $me = current_user();

    // Rate limited by connection rather than by account, because the form deliberately does not
    // need one. Generous: a person correcting several places in a sitting is doing us a favour.
    if (!rmt_rate_ok('feedback', $me ? (string) $me['id'] : rmt_client_ip(), 20, 3600)) {
        view('place_correct', ['p' => $p, 'sent' => false,
                               'errors' => ['That is a lot of corrections at once. Try again shortly.']], [
            'title' => 'Suggest a correction - RuinMyTrip', 'robots' => 'noindex,follow']);
        return;
    }

    // The hidden field a person never sees: a bot that fills it is thanked and nothing is stored.
    if (rmt_honeypot_tripped()) {
        view('place_correct', ['p' => $p, 'errors' => [], 'sent' => true], [
            'title' => 'Thank you - RuinMyTrip', 'robots' => 'noindex,follow']);
        return;
    }
    $r = rmt_feedback_submit((string) input('kind'), (int) $p['id'], (string) input('message'),
                             $me ? (int) $me['id'] : null, (string) input('contact_email'));
    if (!$r['ok']) {
        view('place_correct', ['p' => $p, 'sent' => false, 'errors' => [$r['error']]], [
            'title' => 'Suggest a correction - RuinMyTrip', 'robots' => 'noindex,follow']);
        return;
    }
    view('place_correct', ['p' => $p, 'errors' => [], 'sent' => true], [
        'title' => 'Thank you - RuinMyTrip', 'robots' => 'noindex,follow']);
}

/** POST /contact - the general form, for things that are not about one place. */
function page_contact_submit(array $a): void {
    csrf_check();
    $me = current_user();
    if (!rmt_rate_ok('feedback', $me ? (string) $me['id'] : rmt_client_ip(), 20, 3600)) {
        view('legal/contact', ['errors' => ['That is a lot of messages at once. Try again shortly.'], 'sent' => false],
             ['title' => 'Contact RuinMyTrip', 'robots' => 'noindex,follow']);
        return;
    }
    // The December script left "Test" here 253 times. A signed out visitor gets a slower door.
    $stop = $me ? '' : (rmt_form_too_fast() ? 'That was very quick. Please press Send once more.'
          : (!preg_match('/\S\s+\S/u', $msg = trim((string) input('message'))) && mb_strlen($msg) < 12 ? 'Tell us what happened, in a sentence or two.'
          : (!rmt_rate_ok('contact_day', rmt_ip_unit(), 5, 86400) ? 'That is a lot of messages from one connection today. Try again tomorrow.'
          : (!rmt_turnstile_ok('contact') ? 'We could not check that you are a person. Please try once more.' : ''))));
    if ($stop !== '' && !rmt_honeypot_tripped()) {
        view('legal/contact', ['errors' => [$stop], 'sent' => false], ['title' => 'Contact RuinMyTrip', 'robots' => 'noindex,follow']);
        return;
    }
    if (rmt_honeypot_tripped()) {
        view('legal/contact', ['errors' => [], 'sent' => true], ['title' => 'Contact RuinMyTrip', 'robots' => 'noindex,follow']);
        return;
    }
    $kind = (string) input('kind');
    if (in_array($kind, RMT_FEEDBACK_PLACE_KINDS, true)) $kind = 'general';   // no place attached here
    $r = rmt_feedback_submit($kind, null, (string) input('message'),
                             $me ? (int) $me['id'] : null, (string) input('contact_email'));
    view('legal/contact', ['errors' => $r['ok'] ? [] : [$r['error']], 'sent' => $r['ok']],
         ['title' => 'Contact RuinMyTrip', 'robots' => 'noindex,follow']);
}

/** GET /admin/feedback - the queue. */
function admin_feedback(array $a): void {
    require_role('admin', 'mod');
    $status = (string) (input('status') ?: 'pending');
    if (!in_array($status, RMT_FEEDBACK_STATUSES, true)) $status = 'pending';
    view('admin_feedback', [
        'rows'    => rmt_feedback_queue($status),
        'status'  => $status,
        'pending' => rmt_feedback_pending_count(),
    ], ['title' => 'Feedback and corrections - RuinMyTrip', 'robots' => 'noindex,follow']);
}

/** POST /admin/feedback/resolve - close one, without touching the place. */
function admin_feedback_resolve(array $a): void {
    require_role('admin', 'mod');
    csrf_check();
    $me = current_user();
    $ok = rmt_feedback_resolve((int) input('id'), (int) $me['id'],
                               (string) input('status'), (string) input('note'));
    flash($ok ? 'Marked. The place itself is unchanged, so edit it if the correction was right.'
              : 'Could not update that item.');
    redirect('/admin/feedback');
}

function admin_seo(array $a): void {
    require_role('admin', 'mod');

    $groups = [];
    $groups['destinations'] = [
        'label' => 'Destinations',
        'rule'  => 'Indexable with at least ' . RMT_IDX_DEST_MIN_PLACES . ' place, or editorial written about it.',
        'rows'  => array_map(static fn(array $r) => [
            'label' => $r['name'], 'metric' => $r['place_count'] . ' places', 'verdict' => $r['verdict'],
        ], rmt_index_destinations()),
    ];
    $groups['categories'] = [
        'label' => 'Category landing pages',
        'rule'  => 'Indexable at ' . RMT_IDX_CAT_MIN_PLACES . '+ places of that kind in the city.',
        'rows'  => array_map(static fn(array $r) => [
            'label' => rmt_category_heading((string) $r['type'], (string) $r['dest_name']),
            'metric' => $r['place_count'] . ' places', 'verdict' => $r['verdict'],
        ], rmt_index_categories()),
    ];
    $groups['neighborhoods'] = [
        'label' => 'Neighborhoods',
        'rule'  => 'Indexable at ' . RMT_IDX_NB_MIN_PLACES . '+ places and ' . RMT_IDX_NB_MIN_TYPES . '+ kinds. Boroughs never.',
        'rows'  => array_map(static fn(array $r) => [
            'label' => $r['name'] . ', ' . $r['dest_name'],
            'metric' => $r['place_count'] . ' places / ' . $r['type_count'] . ' kinds',
            'verdict' => $r['verdict'],
        ], rmt_index_neighborhoods()),
    ];
    $groups['profiles'] = [
        'label' => 'Profiles',
        'rule'  => 'Indexable once the traveler has published something.',
        'rows'  => array_map(static fn(array $r) => [
            'label' => '@' . $r['username'],
            'metric' => ((int) $r['review_count'] + (int) $r['guide_count'] + (int) $r['trip_count'] + (int) $r['list_count']) . ' published',
            'verdict' => $r['verdict'],
        ], rmt_index_profiles()),
    ];
    $groups['lists'] = [
        'label' => 'Public lists',
        'rule'  => 'Indexable at ' . RMT_IDX_LIST_MIN_ITEMS . '+ items with a description.',
        'rows'  => array_map(static fn(array $r) => [
            'label' => $r['title'], 'metric' => $r['item_count'] . ' items', 'verdict' => $r['verdict'],
        ], rmt_index_lists()),
    ];
    $places = rmt_index_places();
    $groups['places'] = [
        'label' => 'Places',
        'rule'  => 'Indexable when we hold something useful about them. Community reviews are NOT required.',
        'rows'  => array_map(static fn(array $r) => [
            'label' => $r['name'], 'metric' => '', 'verdict' => $r['verdict'],
        ], $places),
    ];

    $sitemap = rmt_sitemap_parts();
    // Where the editorial work should go next, on the page that already answers "what is indexed".
    // The two questions are the same one asked twice: a destination is worth deepening for the same
    // reasons its pages are worth indexing.
    $depth = array_slice(rmt_destination_depth(), 0, 12);
    view('admin_seo', [
        'depth'     => $depth,
        'groups'    => $groups,
        'sitemap'   => $sitemap,
        'totalUrls' => array_sum(array_map(static fn(array $r) => (int) $r['url_count'], $sitemap)),
        'generated' => $sitemap ? (string) $sitemap[0]['generated_at'] : null,
    ], ['title' => 'SEO readiness - RuinMyTrip', 'robots' => 'noindex,follow']);
}

function admin_funnel(array $a): void {
    require_role('admin', 'mod');
    $days = (int) (input('days') !== '' ? input('days') : 30);
    if (!in_array($days, [1, 7, 30, 0], true)) $days = 30;
    view('admin_funnel', [
        'days'      => $days,
        'scorecard' => rmt_growth_scorecard($days),
        'activation' => function_exists('rmt_activation_funnel') ? rmt_activation_funnel($days) : [],
        /* The social funnel leads the page. The review funnel below it measures somebody writing
           something finished; this measures the loop the product is built around, which is the one
           that has to work first. */
        'social'    => rmt_social_funnel($days),
        'acq'       => rmt_acq_report($days),
        'cc'        => rmt_acq_command_center($days > 0 ? $days : 3650),
        'socialC'   => rmt_social_counts($days),
        'visitors'  => rmt_visitor_counts($days),
        'topCities' => rmt_top_communities($days),
        'attrib'    => rmt_signup_attribution($days),
        'board'     => rmt_community_scoreboard(),
        'steps'     => rmt_funnel_steps($days),
        'byAuth'    => rmt_funnel_by_auth($days),
        'bySource'  => rmt_funnel_by_source($days),
        'failures'  => rmt_funnel_failures($days),
        'counts'    => rmt_funnel_counts($days),
        // The join funnel sits above the contribution one now, because a site with no members has
        // no contributions to measure and the order of the page should say which problem is first.
        'signup'    => rmt_signup_funnel($days),
        /* Counted from the product's own rows rather than from this table, which is why it
           sits in the same view but comes from a different module: the event log answers
           "how many arrived", and the rows answer everything after that. */
        'growth'    => rmt_growth_funnel($days),
        'inventory' => rmt_growth_inventory(),
        'overlap'   => rmt_growth_overlap(),
    ], ['title' => 'Signup and contribution funnels | RuinMyTrip admin']);
}

/**
 * GET /admin/moderation — the queue, with enough of each item to decide on it.
 *
 * Reports about the same thing are grouped: five reports about one review is one decision. The
 * count is information, never a rule.
 */
function admin_moderation(array $a): void {
    require_role('admin', 'mod');
    view('admin_moderation', [
        'queue'   => rmt_moderation_queue(100),
        'history' => rmt_moderation_history(40),
        'trust'   => rmt_trust_mod_queue(50),
    ], ['title' => 'Moderation queue | RuinMyTrip admin']);
}

/**
 * POST /admin/moderation/act — act on something without a report attached.
 *
 * A moderator who finds spam themselves should not have to report it first in order to remove it.
 * Same single path, same log.
 */
function admin_moderation_act(array $a): void {
    require_role('admin', 'mod'); csrf_check();
    $res = rmt_moderate((int) current_user()['id'], (string) input('target_type'),
                        (int) input('target_id'), (string) input('action'), null, (string) input('note'));
    flash($res['ok'] ? 'Done, and recorded.' : ($res['error'] ?? 'That could not be done.'));
    redirect('/admin/moderation');
}

/** POST /admin/moderation/account — suspend or reinstate the account behind a report (app/moderation.php). */
function admin_moderation_account(array $a): void {
    require_role('admin', 'mod'); csrf_check();
    $res = rmt_account_set_status((int) current_user()['id'], (int) input('user_id'), (string) input('action'),
                                  (int) input('report_id') ?: null, (string) input('note'));
    flash($res['ok'] ? ($res['to'] === 'suspended' ? 'Account suspended, and recorded.' : 'Account reinstated, and recorded.')
                     : ($res['error'] ?? 'That could not be done.'));
    redirect('/admin/moderation');
}

/** GET /admin/suggestions — places travelers have asked us to add. */
function admin_suggestions(array $a): void {
    require_role('admin', 'mod');
    $rows = q_all("SELECT ps.*, u.username FROM place_suggestions ps
                    LEFT JOIN users u ON u.id = ps.suggested_by
                    ORDER BY (ps.status = 'pending') DESC, ps.created_at DESC LIMIT 200");
    view('admin_suggestions', ['rows' => $rows], ['title' => 'Suggested places | RuinMyTrip admin']);
}

/**
 * POST /admin/suggestions/resolve — mark one handled.
 *
 * Deliberately does NOT create the place. Adding it is a decision with a destination, a type, a
 * name and a dedupe check behind it, and that is what the place editor is for; a one-click "accept"
 * here would be exactly the unreviewed entity creation the queue exists to prevent.
 */
function admin_suggestions_resolve(array $a): void {
    require_role('admin', 'mod'); csrf_check();
    $id = (int) input('id');
    $status = (string) input('status');
    if (!in_array($status, ['pending', 'added', 'rejected', 'duplicate'], true)) $status = 'pending';
    q_run('UPDATE place_suggestions SET status = ?, resolved_by = ?, resolved_at = ? WHERE id = ?',
          [$status, (int) current_user()['id'], date('Y-m-d H:i:s'), $id]);
    flash('Suggestion marked ' . $status . '.');
    redirect('/admin/suggestions');
}

/** GET /admin/place/{id} — the editor. */
function admin_place_form(array $a): void {
    require_role('admin', 'mod');
    $p = rmt_place_by_id((int) $a['id']);
    if (!$p) not_found();
    admin_place_render($p, [], []);
}

/** Shared render so a failed save comes back with the values that were typed, not a blank form. */
function admin_place_render(array $p, array $errors, array $posted): void {
    $id = (int) $p['id'];
    view('admin_place_edit', [
        'p'          => $posted ? array_merge($p, $posted) : $p,
        'orig'       => $p,
        'errors'     => $errors,
        'categories' => rmt_place_categories_for((string) $p['type']),
        'grid'       => rmt_admin_hours_grid($id),
        'photos'     => q_all("SELECT * FROM place_photos WHERE place_id = ? ORDER BY is_cover DESC, sort, id", [$id]),
        'reviewPhotos' => q_all("SELECT rp.id, rp.url, rp.storage_key, rp.caption
                                   FROM review_photos rp JOIN reviews r ON r.id = rp.review_id
                                  WHERE r.place_id = ? AND r.status = 'published'
                                  ORDER BY rp.id DESC LIMIT 24", [$id]),
    ], ['title' => 'Edit ' . $p['name'] . ' | RuinMyTrip admin']);
}

/**
 * POST /admin/place/{id} — save attributes and hours together.
 *
 * Both halves are validated before either is written, and the write runs in one transaction, so a
 * bad closing time cannot leave an address saved and the hours half-applied.
 */
function admin_place_save(array $a): void {
    require_role('admin', 'mod'); csrf_check();
    $p = rmt_place_by_id((int) $a['id']);
    if (!$p) not_found();
    $id = (int) $p['id'];

    $hours = rmt_admin_parse_hours_grid((array) ($_POST['hours'] ?? []));
    $errors = $hours['errors'];

    $name = trim((string) input('name'));
    $renameTo = ($name !== '' && $name !== $p['name']) ? $name : null;

    $attrs = [];
    foreach (['street_address','neighborhood','region','postal_code','phone','website_url',
              'timezone','data_source','data_source_url','lat','lng','price_level','category_id'] as $f) {
        if (array_key_exists($f, $_POST)) $attrs[$f] = $_POST[$f];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $attrErrors = rmt_place_update_attributes($id, $attrs);
        $errors = array_merge($errors, array_values($attrErrors));
        if (!$errors) {
            $hoursErrors = rmt_place_set_hours($id, $hours['intervals']);
            $errors = array_merge($errors, array_values($hoursErrors));
        }
        // Closing a place is an editor's deliberate act, never a consequence of a report. The
        // correction queue can tell us a restaurant has shut; only this line acts on it, and only
        // when a person chose the value.
        if (!$errors && array_key_exists('status', $_POST)) {
            $newStatus = rmt_place_status((string) $_POST['status']);
            if ($newStatus !== rmt_place_status((string) $p['status'])) {
                q_run('UPDATE places SET status = ?, updated_at = ? WHERE id = ?',
                      [$newStatus, date('Y-m-d H:i:s'), $id]);
            }
        }
        if (!$errors && $renameTo !== null) {
            // Renaming retires the old slug into place_slug_history, so the URL this place has been
            // published under keeps working as a 301. The row id never changes.
            rmt_place_rename($id, $renameTo);
        }
        if ($errors) { $pdo->rollBack(); }
        else { $pdo->commit(); }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    if ($errors) {
        admin_place_render($p, array_values(array_unique($errors)), $_POST);
        return;
    }
    flash('Saved.');
    redirect('/admin/place/' . $id);
}

/**
 * POST /admin/place/{id}/photo — set a cover, adopt a traveler photo, or remove one.
 *
 * Adopting a review photo stores a REFERENCE (its storage key and review_photo_id), never a copy:
 * one blob, two rows pointing at it, and deleting the review takes the reference with it.
 */
function admin_place_photo(array $a): void {
    require_role('admin', 'mod'); csrf_check();
    $p = rmt_place_by_id((int) $a['id']);
    if (!$p) not_found();
    $id = (int) $p['id'];
    $action = (string) input('do');

    if ($action === 'adopt') {
        $rp = q_one("SELECT rp.* FROM review_photos rp JOIN reviews r ON r.id = rp.review_id
                      WHERE rp.id = ? AND r.place_id = ? AND r.status = 'published'",
                    [(int) input('review_photo_id'), $id]);
        if ($rp) {
            $already = q_one('SELECT id FROM place_photos WHERE review_photo_id = ?', [(int) $rp['id']]);
            if ($already) {
                q_run('UPDATE place_photos SET is_cover = 0 WHERE place_id = ?', [$id]);
                q_run('UPDATE place_photos SET is_cover = 1 WHERE id = ?', [(int) $already['id']]);
            } else {
                rmt_place_photo_add($id, [
                    'review_photo_id' => (int) $rp['id'],
                    'storage_key' => $rp['storage_key'] ?: null,
                    'url' => $rp['url'] ?: null,
                    'caption' => $rp['caption'] ?: null,
                    'alt_text' => trim((string) input('alt_text')) ?: null,
                    'credit' => 'Traveler photo',
                    'is_cover' => true,
                    'uploaded_by' => (int) current_user()['id'],
                ]);
            }
            flash('Cover set from a traveler photo.');
        } else {
            flash('That photo does not belong to this place.');
        }
    } elseif ($action === 'cover') {
        $ph = q_one('SELECT id FROM place_photos WHERE id = ? AND place_id = ?', [(int) input('photo_id'), $id]);
        if ($ph) {
            q_run('UPDATE place_photos SET is_cover = 0 WHERE place_id = ?', [$id]);
            q_run('UPDATE place_photos SET is_cover = 1 WHERE id = ?', [(int) $ph['id']]);
            flash('Cover updated.');
        }
    } elseif ($action === 'remove') {
        $ph = q_one('SELECT * FROM place_photos WHERE id = ? AND place_id = ?', [(int) input('photo_id'), $id]);
        if ($ph) {
            // Only delete the underlying blob when this row OWNS it. A photo adopted from a review
            // shares the review's media, and destroying it would blank the review too.
            if (empty($ph['review_photo_id']) && !empty($ph['storage_key'])) {
                rmt_storage_delete((string) $ph['storage_key']);
            }
            q_run('DELETE FROM place_photos WHERE id = ?', [(int) $ph['id']]);
            flash('Photo removed.');
        }
    }
    redirect('/admin/place/' . $id);
}

function admin_resolve(array $a): void {
    require_role('admin','mod'); csrf_check(); $me = current_user();
    $rid = (int) input('report_id');
    $action = (string) input('action');
    $rep = q_one('SELECT * FROM reports WHERE id=?', [$rid]);
    if (!$rep) redirect('/admin');

    // One path for every moderation decision, so every one of them is logged. Nothing here reads
    // a report count and nothing reads a rating: volume is not a verdict and criticism is not a
    // violation.
    if (!in_array($action, RMT_MOD_ACTIONS, true)) $action = 'dismiss';
    $res = rmt_moderate((int) $me['id'], (string) $rep['target_type'], (int) $rep['target_id'],
                        $action, $rid, (string) input('note'));
    if (!$res['ok']) { flash($res['error'] ?? 'That could not be done.'); redirect('/admin'); }

    // Every open report about the same thing is settled by the one decision -- a moderator should
    // not have to press the same button five times for five reports of one review.
    db()->prepare("UPDATE reports SET status='resolved', resolved_by=?
                    WHERE status='open' AND target_type=? AND target_id=?")
        ->execute([(int)$me['id'], (string) $rep['target_type'], (int) $rep['target_id']]);

    flash(match ($action) {
        'hide'    => 'Content hidden and the reports resolved.',
        'remove'  => 'Content removed and the reports resolved.',
        'restore' => 'Content restored and the reports resolved.',
        default   => 'Reports dismissed. Nothing was changed.',
    });
    redirect('/admin/moderation');
}

/* ---------- media ---------- */
/**
 * GET /media/{key} — serve a stored file.
 *
 * Content-Type is taken from the DB (set when we re-encoded the image), never from the request,
 * and X-Content-Type-Options: nosniff stops a browser second-guessing it. Together with the
 * re-encode on upload, a stored file cannot be coerced into executing as HTML or script.
 */
function media_show(array $a): void {
    $key = (string) ($a['key'] ?? '');
    if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $key)) not_found();
    $access = rmt_media_access($key, current_user());
    if ($access === 'deny') not_found();
    $m = rmt_storage_get($key);
    if (!$m) not_found();

    header('Content-Type: ' . $m['mime']);
    header('X-Content-Type-Options: nosniff');
    header('Content-Security-Policy: default-src \'none\'; sandbox');
    header('Content-Length: ' . strlen($m['bytes']));
    header('Cache-Control: ' . rmt_media_cache_header($access));
    echo $m['bytes'];
}

/**
 * Who may fetch a stored photo (2026-10-30).
 *
 * A photo on a trip or a plan item used to be served to anyone holding its URL, so a private
 * trip's photos stayed readable signed out, and because the response said public and immutable,
 * Cloudflare could keep a copy and hand it to anybody. The photo now follows the thing it is on,
 * through the same rules the trip and activity pages use.
 *
 * Returns 'public' (anyone, cache it forever), 'trip' (on a trip anyone can see today but its owner
 * could make private tomorrow, so cached an hour at most), 'private' (this viewer only) or 'deny'. A key
 * that is on no trip and no activity (avatars, covers, reviews, posts, places) is 'public', exactly
 * as before. 404 rather than 403, as on trip_show: a refusal confirms the photo exists.
 */
function rmt_media_access(string $key, ?array $viewer): string {
    $isMod = $viewer && in_array($viewer['role'] ?? '', ['admin', 'mod'], true);
    $found = false;
    $restricted = false;
    $tp = q_all("SELECT p.status, t.id, t.user_id, t.visibility, t.status trip_status
                   FROM trip_photos p JOIN trips t ON t.id = p.trip_id
                  WHERE p.storage_key = ?", [$key]);
    foreach ($tp as $r) {
        $found = true;
        $isOwner = $viewer && (int) $viewer['id'] === (int) $r['user_id'];
        if ($r['trip_status'] !== 'published' || ($r['status'] ?? 'published') !== 'published') {
            if (!$isOwner && !$isMod) return 'deny';
            $restricted = true;
            continue;
        }
        if (!rmt_trip_visible_to($r, $viewer)) return 'deny';
        if (($r['visibility'] ?? 'public') !== 'public') $restricted = true;
    }
    // An activity's own photo (trip_activities.storage_key) and the album under it.
    $ap = q_all("SELECT activity_id, user_id, status FROM activity_photos WHERE storage_key = ?
                 UNION ALL
                 SELECT id, user_id, 'published' FROM trip_activities WHERE storage_key = ?", [$key, $key]);
    foreach ($ap as $r) {
        $found = true;
        $act = rmt_activity_get((int) $r['activity_id']);
        $isOwner = $viewer && (int) $viewer['id'] === (int) $r['user_id'];
        if (!$act || ($r['status'] ?? 'published') !== 'published') {
            if (!$isOwner && !$isMod) return 'deny';
            $restricted = true;
            continue;
        }
        if (!rmt_activity_visible_to($act, $viewer)) return 'deny';
        if (($act['visibility'] ?? 'trip') !== 'trip' || ($act['trip_visibility'] ?? 'public') !== 'public') $restricted = true;
    }
    if ($restricted) return 'private';
    return $found ? 'trip' : 'public';
}

/** The Cache-Control a photo gets for a verdict from rmt_media_access(). */
function rmt_media_cache_header(string $access): string {
    return match ($access) {
        // Keys are random and content-addressed in practice, so a key's bytes never change.
        'public' => 'public, max-age=31536000, immutable',
        // Cacheable for an hour only, so a trip made private stops being served from the edge soon after.
        'trip'   => 'public, max-age=3600',
        default  => 'private, no-store',
    };
}

/**
 * GET /media/w/{480|960}/{key}.webp: a stored photo resized for a phone or a tablet (Q4,
 * 2026-10-01). A city hero was a 1280 px JPEG of about 400 KB on every phone. The variant is
 * drawn once with GD, kept in the container's temp dir, and served immutable like the original;
 * a key's bytes never change, so neither does its resize. Only the two widths the pages ask for
 * exist, so the route cannot be used to make the server draw arbitrary sizes.
 */
function media_variant(array $a): void {
    $key = (string) ($a['key'] ?? '');
    $w = (int) ($a['w'] ?? 0);
    if (!in_array($w, [480, 960], true) || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $key)) not_found();
    $access = rmt_media_access($key, current_user());
    if ($access === 'deny') not_found();
    $dir = rtrim(sys_get_temp_dir(), '/' . chr(92)) . '/rmt_media_w';
    $file = $dir . '/' . $w . '_' . substr($key, 0, 32) . '.webp';
    $bytes = is_file($file) ? (string) @file_get_contents($file) : '';
    if ($bytes === '') {
        $m = rmt_storage_get($key);
        if (!$m) not_found();
        $src = @imagecreatefromstring($m['bytes']);
        if (!$src || !function_exists('imagewebp')) { media_show(['key' => $key]); return; }
        $sw = imagesx($src); $sh = imagesy($src);
        $tw = min($w, $sw); $th = (int) max(1, round($sh * $tw / $sw));
        $dst = imagecreatetruecolor($tw, $th);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $sw, $sh);
        ob_start(); imagewebp($dst, null, 78); $bytes = (string) ob_get_clean();
        imagedestroy($src); imagedestroy($dst);
        if ($bytes === '') { media_show(['key' => $key]); return; }
        if (is_dir($dir) || @mkdir($dir, 0700, true)) {
            $tmp = $file . '.' . getmypid() . '.tmp';
            if (@file_put_contents($tmp, $bytes) !== false) @rename($tmp, $file);
        }
    }
    header('Content-Type: image/webp');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('Content-Length: ' . strlen($bytes));
    header('Cache-Control: ' . rmt_media_cache_header($access));
    echo $bytes;
}

/** srcset for a stored photo, or '' when the URL is not one of ours. */
function rmt_media_srcset(?string $url): string {
    if (!$url) return '';
    /* A Wikimedia Commons thumbnail: the same file at the smaller standard thumbnail widths. */
    if (preg_match('#^(https://upload\.wikimedia\.org/wikipedia/commons/thumb/.+/)1280px-([^/]+)$#', $url, $w)) {
        return $w[1] . '500px-' . $w[2] . ' 500w, ' . $w[1] . '960px-' . $w[2] . ' 960w, ' . $url . ' 1280w';
    }
    if (!preg_match('#/media/([a-f0-9]{32}\.(?:jpg|png|webp))$#', $url, $m)) return '';
    return url('media/w/480/' . $m[1]) . ' 480w, ' . url('media/w/960/' . $m[1]) . ' 960w, '
         . abs_url($url) . ' 1280w';
}

/* ---------- admin diagnostics ---------- */
/**
 * GET /admin/mail-check — admin-only. Reports whether this container can actually send mail and
 * which transport it would use. Exposes no secret values (key length only, never the key).
 */
function admin_mail_check(array $a): void {
    require_role('admin');
    header('Content-Type: text/plain');
    foreach (rmt_mail_diagnostics() as $k => $v) {
        printf("%-16s %s
", $k, is_bool($v) ? ($v ? 'yes' : 'NO') : (string)$v);
    }
    // Optional: /admin/mail-check?smtp=1 probes whether this host can open an outbound SMTP
    // connection at all. Render is documented (and previously measured on another service) to
    // block outbound SMTP; this measures it from THIS container rather than assuming.
    if (input('smtp') === '1') {
        foreach ([['smtp.gmail.com',465],['smtp.gmail.com',587],['smtp.gmail.com',2525]] as [$h,$port]) {
            $t0 = microtime(true);
            $fp = @fsockopen($h, $port, $errno, $errstr, 8);
            $ms = (int)round((microtime(true)-$t0)*1000);
            if ($fp) { $banner = trim((string)@fgets($fp, 128)); fclose($fp);
                       printf("smtp %s:%-5d OPEN  %dms  banner=%s
", $h, $port, $ms, substr($banner,0,40)); }
            else     { printf("smtp %s:%-5d BLOCKED %dms  (%d %s)
", $h, $port, $ms, $errno, substr($errstr,0,40)); }
        }
    }

    // Optional live probe: /admin/mail-check?send=1 sends one email to the admin's own address.
    if (input('send') === '1') {
        $me = current_user();
        [$ok, $detail] = rmt_mail_send((string)$me['email'], 'RuinMyTrip mail check',
            '<p>Transport probe from production. If you received this, outbound mail works.</p>');
        printf("
%-16s %s
%-16s %s
", 'probe_sent', $ok ? 'yes' : 'NO', 'probe_detail', $detail);
    }
}

/* ---------- legal / safety ---------- */
function page_terms(array $a): void { view('legal/terms', [], ['title'=>'Terms of Service | RuinMyTrip',
    'description'=>'RuinMyTrip Terms of Service in plain language: who can join (16+, 18+ for meetups), owning what you post, acceptable use, meetups, honest reviews and liability.']); }
function page_privacy(array $a): void { view('legal/privacy', [], ['title'=>'Privacy Policy | RuinMyTrip',
    'description'=>'How RuinMyTrip handles your data: we never share your precise or live location, never sell personal data, and count site use with our own software.']); }
function page_guidelines(array $a): void { view('legal/guidelines', [], ['title'=>'Community Guidelines | RuinMyTrip',
    'description'=>'Community guidelines: honest reviews are welcome, critical ones included. What crosses the line, how reports work, and why nobody can pay for a rating.']); }
function page_affiliate(array $a): void { view('legal/affiliate', [], ['title'=>'Affiliate Disclosure | RuinMyTrip',
    'description'=>'Some RuinMyTrip links to hotels, tours and travel services may be affiliate links. How commissions work and why they never change our reviews or rankings.']); }
function page_safety(array $a): void { view('legal/safety', [], ['title'=>'Meetup Safety | RuinMyTrip',
    'description'=>'Meetup safety on RuinMyTrip: meet in public places, how location stays private, what to check before you go, and the report, block and age rules behind it.']); }
function page_editorial(array $a): void {
    view('legal/editorial', [], [
        'title' => 'Editorial policy: how RuinMyTrip labels its own content',
        'description' => 'RuinMyTrip publishes researched editorial reviews under one official account, always labelled, never counted in community ratings, and never presented as a traveler visit.',
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Editorial policy','url'=>url('editorial-policy')]],
    ]);
}

/* ---------- health check (Render) ---------- */
// Liveness only — NO DB call, so health never flaps on DB latency (that caused Render edge 404s).
function healthz(array $a): void {
    header('Content-Type: text/plain');
    echo 'ok';
}
// Separate readiness probe that DOES check the DB (for manual/diagnostic use, not the Render health path).
function readyz(array $a): void {
    header('Content-Type: text/plain');
    try {
        db()->query('SELECT 1');
        /* Which migration the running database is actually at. A green deploy is not a migration:
           071 rolled back once while the deploy went live, and the only way anybody found out was
           a page falling over hours later. This is the cheapest possible way to check from
           outside, without opening the database firewall to ask. */
        $m = q_one('SELECT COUNT(*) n, MAX(version) latest FROM schema_migrations');
        echo 'ready db=ok migrations=' . (int) ($m['n'] ?? 0) . ' latest=' . (string) ($m['latest'] ?? 'none');
    } catch (Throwable $e) {
        http_response_code(503);
        echo 'db=down';
    }
}

/* ---------- sitemap ---------- */
/**
 * GET /sitemap.xml - the index. Children are generated and cached; this lists them.
 *
 * Regeneration on a stale read is a fallback, not the plan: the maintenance script runs at deploy
 * and on a schedule. It exists so a crawler arriving at a cold cache gets a correct sitemap
 * rather than an empty one.
 */
function sitemap(array $a): void {
    if (rmt_sitemap_is_stale()) rmt_sitemap_generate();
    /* A crawler asking what we have is the moment to tell the ones that take a push. The cost of
       the call lands here, on a robot, rather than on a member mid-publish. */
    rmt_seo_flush_if_due();
    /* The trip reminders used to run only when a signed in member opened their feed, which on a
       quiet day is never. Crawlers ask for the sitemap every day; it is throttled to every 30 minutes. */
    if (function_exists('rmt_lifecycle_if_due')) rmt_lifecycle_if_due();
    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>'."\n";
    echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
    foreach (rmt_sitemap_parts() as $row) {
        echo '  <sitemap><loc>'
           . e(url(rmt_sitemap_filename((string) $row['group_key'], (int) $row['part'])))
           . '</loc>';
        $mod = rmt_sitemap_part_mod($row);
        if ($mod) echo '<lastmod>'.e($mod).'</lastmod>';
        echo "</sitemap>\n";
    }
    echo '</sitemapindex>';
}

/** GET /sitemap-<group>[-<part>].xml - one cached child, served exactly as stored. */
function sitemap_child(array $a): void {
    $group = (string) $a['group'];
    $part  = isset($a['part']) && $a['part'] !== '' ? (int) $a['part'] : 1;
    if (!in_array($group, RMT_SITEMAP_GROUPS, true)) { not_found(); return; }
    $row = q_one("SELECT xml FROM sitemap_cache WHERE group_key = ? AND part = ?", [$group, $part]);
    if (!$row && rmt_sitemap_is_stale()) {
        rmt_sitemap_generate();
        $row = q_one("SELECT xml FROM sitemap_cache WHERE group_key = ? AND part = ?", [$group, $part]);
    }
    // A group with nothing in it has no file. Serving an empty <urlset> would put a URL in the
    // index that promises content and delivers none.
    if (!$row) { not_found(); return; }
    header('Content-Type: application/xml; charset=utf-8');
    echo $row['xml'];
}

/**
 * GET /d/<city>/<category> - "Hotels in Paris", and the pilot's entire footprint.
 *
 * A landing page rather than a filtered view: it exists only where rmt_indexable() says the
 * inventory is real, and below that threshold the route 404s rather than serving a thin page that
 * happens to be reachable. The value is the inventory, so there is no introductory paragraph about
 * how Paris is a beautiful city -- the reader came for hotels.
 */
function destination_category(array $a): void {
    $d = dest_by_slug((string) $a['slug']);
    if (!$d) { not_found(); return; }
    $type = rmt_category_type((string) $a['cat']);
    if ($type === null) { not_found(); return; }

    $id = (int) $d['id'];
    // Indexable places only, and the same numbers the threshold used -- a page that counts one way
    // and is judged another will eventually print a count that contradicts its own existence.
    $counts = rmt_indexable_type_counts($id);
    $verdict = rmt_indexable('category', ['place_count' => (int) ($counts[$type] ?? 0)]);
    // Below the threshold this is not a page. The destination browse view still shows the same
    // places, so nothing becomes unreachable -- it stops being a separate URL.
    if (!$verdict['ok']) { not_found(); return; }

    $sort = (string) ($_GET['sort'] ?? 'best');
    if (!isset(RMT_BROWSE_SORTS[$sort])) $sort = 'best';
    $places = rmt_destination_browse($id, $type, $sort);

    $me = current_user();
    $ids = array_map(static fn(array $p) => (int) $p['id'], $places);
    $savedMap = rmt_saved_place_map($me ? (int) $me['id'] : null, $ids);
    $saveCounts = rmt_place_save_counts($ids);
    $areas = rmt_nb_for_destination($id);
    $heading = rmt_category_heading($type, (string) $d['name']);

    // One canonical per landing page. A sort is a way to read the same list, so every ordering
    // points back at the unsorted URL instead of competing with it.
    $canonical = url(ltrim('/d/'.$d['slug'].'/'.$a['cat'], '/'));

    view('destination_category', compact('d','places','counts','type','sort','heading','me',
                                         'savedMap','saveCounts','areas','verdict'), [
        'title' => $heading . ' 2026: prices, hours and honest reviews | RuinMyTrip',
        'description' => $heading . ': ' . (int) ($counts[$type] ?? 0) . ' places with addresses, opening hours and what they actually cost.',
        'canonical' => $canonical,
        'robots' => $sort === 'best' ? 'index, follow' : 'noindex,follow',
        'breadcrumbs' => [
            ['name' => 'Home', 'url' => url()],
            ['name' => 'Explore', 'url' => url('explore')],
            ['name' => (string) $d['name'], 'url' => url('d/'.$d['slug'])],
            ['name' => $heading, 'url' => $canonical],
        ],
    ]);
}

/**
 * GET /feed.xml — site-wide RSS 2.0 of the public activity stream (same data as /discover:
 * trips, reviews, guides, blog posts, collections from every traveler). Reuses
 * rmt_activity_items() rather than re-querying each content type, so a feed entry's title/link/
 * excerpt can never drift from what the discover page shows for the same item.
 */
function feed_rss(array $a): void {
    header('Content-Type: application/rss+xml; charset=utf-8');
    $items = rmt_activity_items(null, 60);
    echo '<?xml version="1.0" encoding="UTF-8"?>'."\n";
    echo '<rss version="2.0"><channel>'."\n";
    echo '<title>RuinMyTrip</title>'."\n";
    echo '<link>'.e(url()).'</link>'."\n";
    echo '<description>Honest, real traveler trips, reviews, guides, collections and blog posts.</description>'."\n";
    echo '<language>en-us</language>'."\n";
    foreach ($items as $it) {
        $who = $it['author']['username'] ?? '';
        echo '<item>'."\n";
        echo '  <title>'.e($it['title']).'</title>'."\n";
        echo '  <link>'.e($it['feed_url']).'</link>'."\n";
        echo '  <guid isPermaLink="true">'.e($it['feed_url']).'</guid>'."\n";
        echo '  <pubDate>'.e(date(DATE_RSS, strtotime((string)$it['created_at']))).'</pubDate>'."\n";
        if ($who !== '') echo '  <author>'.e($who).'</author>'."\n";
        echo '  <description>'.e($it['feed_excerpt']).'</description>'."\n";
        echo '</item>'."\n";
    }
    echo '</channel></rss>';
}

/* ============================================================================ communities
 *
 * A collection with a door. Everything below is the door, who holds the key, and the founder
 * tools that make a room worth walking into. The collection itself -- its page, its items, its
 * comments, its moderation -- is unchanged and lives above.
 */

/** POST /c/{slug}/join */
function community_join(array $a): void {
    require_login(); csrf_check();
    $c = q_one('SELECT * FROM collections WHERE slug=?', [$a['slug']]);
    if (!$c) not_found();
    $token = trim((string) input('invite')) ?: null;
    $state = rmt_community_join($c, current_user(), $token);
    flash(match ($state) {
        'joined'          => 'You are in. Say something.',
        'already_member'  => 'You are already a member.',
        'invite_required' => 'That community is invite only.',
        'removed'         => 'You are not able to rejoin that community.',
        default           => 'That community cannot be joined.',
    });
    redirect('/c/'.$c['slug']);
}

/** POST /c/{slug}/leave */
function community_leave(array $a): void {
    require_login(); csrf_check();
    $c = q_one('SELECT * FROM collections WHERE slug=?', [$a['slug']]);
    if (!$c) not_found();
    $state = rmt_community_leave($c, current_user());
    flash(match ($state) {
        'left'               => 'You have left the community.',
        'owner_cannot_leave' => 'You founded this community, so you cannot leave it. Delete it instead.',
        default              => 'You were not a member.',
    });
    redirect('/c/'.$c['slug']);
}

/** GET /c/{slug}/members */
function community_members(array $a): void {
    $c = q_one('SELECT * FROM collections WHERE slug=?', [$a['slug']]);
    if (!$c || $c['status'] !== 'published') not_found();
    $me = current_user();
    $members = rmt_community_members((int) $c['id']);
    $canEdit = rmt_community_can_manage($c, $me);
    // The founder is the only one who needs to see who was removed, and only so they can undo it.
    $removed = $canEdit
        ? q_all("SELECT m.*, u.username FROM collection_members m JOIN users u ON u.id=m.user_id
                  WHERE m.collection_id=? AND m.status='removed' ORDER BY m.removed_at DESC", [(int) $c['id']])
        : [];
    view('community_members', compact('c','me','members','removed','canEdit'), [
        'robots' => rmt_robots_for(rmt_indexable('private')),   // a member list is for the community, not for search
        'title'  => 'Members of '.$c['title'].' | RuinMyTrip',
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Communities','url'=>url('communities')],
                          ['name'=>$c['title'],'url'=>url('c/'.$c['slug'])],
                          ['name'=>'Members','url'=>url('c/'.$c['slug'].'/members')]],
    ]);
}

/** POST /collection/{id}/members/{user_id}/remove */
function community_member_remove(array $a): void {
    require_login(); csrf_check();
    $c = q_one('SELECT * FROM collections WHERE id=?', [(int) $a['id']]);
    if (!$c) not_found();
    $state = rmt_community_remove_member($c, current_user(), (int) $a['user_id']);
    if ($state === 'forbidden') forbidden('That is not your community.');
    flash($state === 'removed' ? 'Member removed.' : 'Nothing to remove.');
    redirect('/c/'.$c['slug'].'/members');
}

/** POST /collection/{id}/members/{user_id}/reinstate */
function community_member_reinstate(array $a): void {
    require_login(); csrf_check();
    $c = q_one('SELECT * FROM collections WHERE id=?', [(int) $a['id']]);
    if (!$c) not_found();
    $state = rmt_community_reinstate_member($c, current_user(), (int) $a['user_id']);
    if ($state === 'forbidden') forbidden('That is not your community.');
    flash($state === 'reinstated' ? 'Member reinstated.' : 'Nothing to reinstate.');
    redirect('/c/'.$c['slug'].'/members');
}

/** POST /collection/{id}/invite — issue a link, which retires the previous one. */
function community_invite_rotate(array $a): void {
    require_login(); csrf_check();
    $c = q_one('SELECT * FROM collections WHERE id=?', [(int) $a['id']]);
    if (!$c) not_found();
    if (rmt_community_rotate_invite($c, current_user()) === null) forbidden('That is not your community.');
    flash('New invite link created. The previous link no longer works.');
    redirect('/collection/'.(int) $c['id'].'/edit');
}

/** POST /collection/{id}/invite/revoke */
function community_invite_revoke(array $a): void {
    require_login(); csrf_check();
    $c = q_one('SELECT * FROM collections WHERE id=?', [(int) $a['id']]);
    if (!$c) not_found();
    if (!rmt_community_revoke_invite($c, current_user())) forbidden('That is not your community.');
    flash('Invite link revoked.');
    redirect('/collection/'.(int) $c['id'].'/edit');
}

/** GET /join/{token} — an invite link. Lands on the community, carrying the token. */
function community_invite_landing(array $a): void {
    $c = rmt_community_by_invite((string) $a['token']);
    if (!$c) {
        flash('That invite link is no longer active.');
        redirect('/communities'); return;
    }
    redirect('/c/'.$c['slug'].'?invite='.urlencode((string) $a['token']));
}

/** POST /collection/{id}/items/{item_id}/pin */
function community_item_pin(array $a): void {
    require_login(); csrf_check();
    $c = q_one('SELECT * FROM collections WHERE id=?', [(int) $a['id']]);
    if (!$c) not_found();
    $pin = (string) input('pinned') === '1';
    if (!rmt_community_set_pinned($c, current_user(), (int) $a['item_id'], $pin)) forbidden('That is not your community.');
    flash($pin ? 'Pinned to the top.' : 'Unpinned.');
    redirect('/c/'.$c['slug']);
}

/** GET /communities — only the ones a stranger should be shown. */
function communities_index(array $a): void {
    $communities = rmt_community_browse(30);
    $me = current_user();
    $mine = $me ? rmt_community_memberships((int) $me['id']) : [];
    view('communities_index', compact('communities','mine','me'), [
        'title' => 'Communities | RuinMyTrip',
        'description' => 'Travel communities started by travelers. Join one, or start your own.',
        'breadcrumbs' => [['name'=>'Home','url'=>url()],['name'=>'Communities','url'=>url('communities')]],
    ]);
}

/**
 * Trip matches: the answer to "who else will be there when I am".
 *
 * Private by construction -- it is a list of other people's plans assembled for one viewer, so it
 * is never indexed and never shown signed out.
 */
function matches_index(array $a): void {
    rmt_track_once('overlapping_traveler_viewed', ['source' => 'matches']);
    require_login();
    $me = current_user();
    $uid = (int) $me['id'];
    $matches = rmt_trip_matches($uid);

    /* Grouped by city, because that is the unit a traveler acts on: they are not deciding about a
       person, they are deciding what to do about one trip. */
    $byDest = [];
    foreach ($matches as $m) {
        $byDest[(string) $m['dest_slug']]['dest'] = ['slug' => $m['dest_slug'], 'name' => $m['dest_name'],
                                                     'my_from' => $m['my_from'], 'my_to' => $m['my_to']];
        $byDest[(string) $m['dest_slug']]['people'][] = $m;
    }

    /* The trip somebody has this second posted, if they arrived here from posting it. It leads the
       page and says so, because "you are going to Bangkok on the 12th" is the sentence that makes
       the list underneath it mean something. Only ever their own trip: the id comes from a URL. */
    $newTrip = null;
    if (($newId = (int) input('new')) > 0) {
        $newTrip = q_one("SELECT t.*, d.slug dest_slug, d.name dest_name
                            FROM trips t LEFT JOIN destinations d ON d.id = t.destination_id
                           WHERE t.id = ? AND t.user_id = ? AND t.status = 'published'", [$newId, $uid]);
    }

    /* Near misses: the same city, dates that do not touch. On a network this small the true answer
       to "who else is going" is often nobody, and the person who was there last week is the next
       best thing rather than nothing at all. Grouped by city like everything else on this page. */
    $nearByTrip = [];
    foreach (rmt_trip_near_misses($uid) as $n) {
        $nearByTrip[(int) $n['my_trip_id']][] = $n;
    }
    /* Keyed by MY trip rather than by the city. Somebody with two trips to Bangkok had the second
       one's near misses drawn under the first one's dates, so a card read "six days before you
       arrive" under a heading saying a date two months later. A gap is measured from one trip, so
       it belongs to that trip. */
    $peopleByTrip = [];
    foreach ($matches as $mrow) {
        $peopleByTrip[(int) $mrow['my_trip_id']][] = $mrow;
    }

    // What is already happening while they are there, so the next step is not "message a stranger".
    foreach ($byDest as $slug => $g) {
        $d = $g['dest'];
        $byDest[$slug]['meetups'] = rmt_meetups_in_window((int) $g['people'][0]['dest_id'],
                                                          (string) $d['my_from'], (string) $d['my_to']);
    }

    $wishlist = rmt_wishlist_matches($uid);
    $shared = rmt_match_shared_destinations($uid, array_column($wishlist, 'user_id'));
    $myPlans = rmt_going_list_for_profile($uid, $me);

    /* Every city this page is about, whether or not anybody overlaps there. A city with no matches
       is exactly where the page has to keep being useful, so it gets the same treatment: what is
       being asked there, who has actually been, and the controls to join in. */
    $cities = [];
    foreach ($myPlans as $mp) {
        if (empty($mp['destination_id']) || empty($mp['date_from'])) continue;
        if ((string) $mp['date_to'] < gmdate('Y-m-d')) continue;      // over is not upcoming
        $slug = (string) ($mp['dest_slug'] ?? '');
        if ($slug === '') continue;
        $tripId = (int) $mp['id'];
        $destId = (int) $mp['destination_id'];
        $cities[$tripId] = [
            'id' => $destId, 'slug' => $slug, 'name' => (string) ($mp['dest_name'] ?? $slug),
            'trip_id' => (int) $mp['id'],
            'my_from' => (string) $mp['date_from'], 'my_to' => (string) $mp['date_to'],
            'people'  => $peopleByTrip[$tripId] ?? [],
            'meetups' => rmt_meetups_in_window($destId, (string) $mp['date_from'], (string) $mp['date_to']),
            'near'    => $nearByTrip[$tripId] ?? [],
            // Real activity in that city, never a placeholder for it.
            'talk'    => function_exists('rmt_posts_for_destination') ? rmt_posts_for_destination($destId, 3) : [],
            /* Filtered by the same control as the match list. Somebody who said they are not
               looking to meet should not be a face to click on a page whose whole subject is
               meeting people, even under a heading about where they have been. */
            'been'    => function_exists('rmt_city_travelers')
                ? array_slice(array_values(array_filter(rmt_city_travelers($destId, 12),
                    static fn(array $b) => !q_one("SELECT 1 FROM trips WHERE user_id = ? AND destination_id = ?
                                                     AND status = 'published' AND open_to_meeting = 0",
                                                  [(int) $b['user_id'], $destId]))), 0, 6)
                : [],
            'following' => (bool) q_one("SELECT 1 FROM saves WHERE user_id=? AND target_type='destination' AND target_id=?",
                                        [$uid, $destId]),
        ];
    }
    /* The trip just posted leads, then the soonest. A page that opened on next April while the
       reader was thinking about the trip they wrote ten seconds ago would be answering somebody
       else's question. */
    uasort($cities, static function (array $a, array $b) use ($newTrip): int {
        if ($newTrip) {
            $an = (int) $a['trip_id'] === (int) $newTrip['id'] ? 0 : 1;
            $bn = (int) $b['trip_id'] === (int) $newTrip['id'] ? 0 : 1;
            if ($an !== $bn) return $an <=> $bn;
        }
        return strcmp((string) $a['my_from'], (string) $b['my_from']);
    });

    /* Interests for everybody named on the page, in one query rather than one per card. */
    $faces = [];
    foreach ($cities as $c) {
        foreach ($c['people'] as $r) $faces[] = (int) $r['user_id'];
        foreach ($c['near'] as $r)   $faces[] = (int) $r['user_id'];
    }
    foreach ($wishlist as $w) $faces[] = (int) $w['user_id'];
    $interests = function_exists('rmt_interests_for_many') ? rmt_interests_for_many($faces) : [];

    /* Connects, both directions, in two queries rather than one per card: what this reader has
       asked of other people's trips, and who is waiting on an answer about theirs. */
    $theirTrips = [];
    foreach ($cities as $c) {
        foreach ($c['people'] as $r) $theirTrips[] = (int) $r['their_trip_id'];
        foreach ($c['near'] as $r)   $theirTrips[] = (int) $r['their_trip_id'];
    }
    $connectState = rmt_connect_state_for($uid, $theirTrips);
    $myConnects   = [];
    foreach ($connectState['sent'] as $tripId => $row) $myConnects[(int) $tripId] = $row;
    $connectsIn   = $connectState['received'];

    /* Who the reader already follows, so a card can say "Following" instead of offering it again. */
    $followingIds = [];
    if ($faces) {
        $in = implode(',', array_fill(0, count(array_unique($faces)), '?'));
        foreach (q_all("SELECT followee_id FROM follows WHERE follower_id = ? AND followee_id IN ($in)",
                       array_merge([$uid], array_values(array_unique($faces)))) as $f) {
            $followingIds[(int) $f['followee_id']] = true;
        }
    }

    /* Who is coming to where you live. Everywhere else on this site "matching" means two people
       travelling to the same place; for somebody at home it means a visitor, and the person who
       lives there is the one a visitor most wants to meet. Reads the home city they set on their
       profile, which until now only ever put them in a list on that city's page. */
    $home = q_one('SELECT d.id, d.slug, d.name FROM profiles p JOIN destinations d ON d.id = p.home_destination_id
                    WHERE p.user_id = ?', [$uid]);
    $visitors = [];
    $neighbours = [];
    if ($home) {
        $visitors = rmt_plans_for_destination((int) $home['id'], $me, 12);
        // Drop yourself: a plan to the city you live in is a real trip, just not a visitor to meet.
        $visitors = array_values(array_filter($visitors, static fn(array $v) => (int) $v['user_id'] !== $uid));
        $neighbours = array_values(array_filter(rmt_city_locals((int) $home['id'], 12),
                                                static fn(array $l) => $l['user_id'] !== $uid));
    }

    view('matches', compact('byDest', 'wishlist', 'shared', 'myPlans', 'me', 'home', 'visitors', 'neighbours',
                            'newTrip', 'cities', 'interests', 'followingIds', 'myConnects', 'connectsIn'), [
        'title' => 'Your trip matches | RuinMyTrip',
        'description' => 'Travelers whose dates overlap yours, and people who want to go where you want to go.',
        'robots' => rmt_robots_for(rmt_indexable('private')),  // other people's plans, assembled for one reader
        'breadcrumbs' => [['name' => 'Home', 'url' => url()], ['name' => 'Matches', 'url' => url('matches')]],
            'app_shell' => true,
    ]);
}

/* ------------------------------------------------------------------ posts / talk */

/**
 * GET /talk — the conversation surface.
 *
 * Public on purpose. Somebody who found the site through a search result should be able to read
 * what travelers are saying before deciding whether to join, and the fastest way to lose them is
 * a sign-in wall over a conversation.
 */
function posts_index(array $a): void {
    $me = current_user();
    $destSlug = trim((string) input('d'));
    $comSlug  = trim((string) input('c'));
    $placeSlug = trim((string) input('p'));
    $place = $placeSlug !== '' ? q_one("SELECT * FROM places WHERE slug=? AND status='active'", [$placeSlug]) : null;
    $dest = $destSlug !== '' ? q_one('SELECT * FROM destinations WHERE slug=?', [$destSlug]) : null;
    $community = $comSlug !== '' ? q_one("SELECT * FROM collections WHERE slug=? AND status='published'", [$comSlug]) : null;

    /* Two orders, both honest. Latest is the default because a conversation surface that hides
       the newest thing feels broken; Top answers "I have five minutes, what did I miss". */
    $sort = input('sort') === 'top' ? 'top' : 'latest';
    $destId = $dest ? (int) $dest['id'] : null;
    $comId  = $community ? (int) $community['id'] : null;
    $placeId = $place ? (int) $place['id'] : null;
    $posts = ($sort === 'top' && !$placeId)
        ? rmt_posts_top(50, $destId, $comId)
        : rmt_posts_recent(50, $destId, $comId, $placeId);
    // A quiet week has nothing inside the window; showing an empty Top tab would read as breakage.
    if ($sort === 'top' && !$posts) $posts = rmt_posts_recent(50, $destId, $comId, $placeId);
    $dests = $me ? all_dests() : [];
    $myCommunities = $me ? rmt_community_memberships((int) $me['id']) : [];

    $title = 'Travel talk';
    if ($place) $title = 'Questions about ' . $place['name'];
    elseif ($dest) $title = 'Travelers talking about ' . $dest['name'];
    if ($community) $title = $community['title'] . ': discussion';

    $topTags = rmt_top_tags(12);
    $polls = rmt_polls_for_posts(array_column($posts, 'id'), $me ? (int) $me['id'] : null);
    view('posts_index', compact('posts', 'me', 'dests', 'myCommunities', 'dest', 'community', 'topTags', 'sort', 'place', 'polls'), [
        'title' => $title . ' | RuinMyTrip',
        'description' => 'What travelers are saying right now: questions, warnings and what a place is actually like.',
        // A filtered view of a stream is a filter, and the unfiltered one is the page worth indexing.
        'robots' => rmt_robots_for(rmt_indexable($dest || $community || $place ? 'filter' : 'static')),
        'breadcrumbs' => [['name' => 'Home', 'url' => url()], ['name' => 'Talk', 'url' => url('talk')]],
    ]);
}

function post_show(array $a): void {
    $p = rmt_post_get((int) $a['id']);
    if (!$p || $p['status'] !== 'published') not_found();
    $author = q_one("SELECT status FROM users WHERE id=?", [(int) $p['user_id']]);
    if (!$author || $author['status'] !== 'active') not_found();
    $p['author'] = author((int) $p['user_id']);
    $me = current_user();

    $comments = q_all("SELECT c.*, u.username, pr.avatar_url FROM comments c
                         JOIN users u ON u.id=c.user_id
                    LEFT JOIN profiles pr ON pr.user_id=u.id
                        WHERE c.target_type='post' AND c.target_id=? AND c.status='published'
                     ORDER BY c.id", [(int) $p['id']]);
    $likeCount = (int) q_one("SELECT COUNT(*) n FROM likes WHERE target_type='post' AND target_id=?", [(int) $p['id']])['n'];
    $saveCount = (int) q_one("SELECT COUNT(*) n FROM saves WHERE target_type='post' AND target_id=?", [(int) $p['id']])['n'];
    $liked = $me && q_one('SELECT 1 FROM likes WHERE user_id=? AND target_type=? AND target_id=?', [(int) $me['id'], 'post', (int) $p['id']]);
    $saved = $me && q_one('SELECT 1 FROM saves WHERE user_id=? AND target_type=? AND target_id=?', [(int) $me['id'], 'post', (int) $p['id']]);

    $original = !empty($p['repost_of']) ? rmt_post_get((int) $p['repost_of']) : null;
    if ($original && $original['status'] !== 'published') $original = null;
    if ($original) $original['author'] = author((int) $original['user_id']);
    $repostCount = rmt_post_repost_count((int) $p['id']);

    $crumbs = [['name' => 'Home', 'url' => url()], ['name' => 'Talk', 'url' => url('talk')]];
    if ($p['dest_slug']) $crumbs[] = ['name' => (string) $p['dest_name'], 'url' => url('d/' . $p['dest_slug'])];

    $related = rmt_posts_related($p, 4);
    $poll = rmt_poll_for_post((int) $p['id'], $me ? (int) $me['id'] : null);
    view('post_show', compact('p', 'comments', 'likeCount', 'saveCount', 'liked', 'saved', 'me', 'original', 'repostCount', 'related', 'poll'), [
        'title' => rmt_meta_title(rmt_post_title($p)),
        'description' => rmt_meta_description((string) $p['body']),
        // A post with a photo previews as the photo; one without previews as what it says.
        'og_image' => !empty($p['image_url']) ? abs_url((string) $p['image_url']) : rmt_card_url('post', (string) (int) $p['id']),
        'robots' => rmt_robots_for(rmt_indexable('post', $p + ['reply_count' => count($comments)])),
        'breadcrumbs' => $crumbs,
        /* Two shapes for two different things; see rmt_post_jsonld(). A question with answers is
           a Q&A page, which is what the place pages now collect and what Google shows question
           results from. */
        'jsonld' => jsonld(rmt_post_jsonld($p, $comments, $likeCount)),
    ]);
}

function post_create(array $a): void {
    require_verified_email(); csrf_check();
    $me = current_user();
    if (!rmt_rate_ok('post', (string) $me['id'], 20, 3600)) {
        flash('You are posting very fast. Try again shortly.');
        redirect(rmt_return_to('/talk'));
    }
    if (!rmt_submit_ok('post_new', input('_submit'))) {
        flash('That post was already published.');
        redirect(rmt_return_to('/talk'));
    }
    $v = rmt_post_validate($_POST, $me);
    $poll = rmt_poll_validate($_POST);
    if (!$v['ok'] || !$poll['ok']) {
        flash($v['ok'] ? $poll['errors'][0] : $v['errors'][0]);
        redirect(rmt_return_to('/talk'));
    }
    $id = rmt_post_create((int) $me['id'], $v['data']);
    if ($poll['options']) rmt_poll_create($id, $poll['options'], $poll['days']);
    /* An update on a trip is news to the people who will be in that city on those days: they said
       so by posting their own dates, which is the same set the matching page pairs up anyway. */
    if (!empty($v['data']['trip_id'])) {
        $trip = q_one("SELECT * FROM trips WHERE id=? AND status='published'", [(int) $v['data']['trip_id']]);
        if ($trip) rmt_trip_update_notify($trip, $id, (int) $me['id']);
    }
    rmt_sync_tags('post', $id, (string) $v['data']['body']);
    if (!empty($_FILES['photo'])) {
        $img = rmt_post_attach_image($id, $_FILES['photo'], (int) $me['id']);
        if (!$img['ok']) flash($img['error']);   // the words are already posted; say what happened
    }
    rmt_notify_mentions('post', $id, (int) $me['id'], [], (string) $v['data']['body']);
    rmt_track('post_created', ['destination_id' => $v['data']['destination_id'] ?? null]);
    if (!empty($v['data']['destination_id'])) {
        rmt_track('question_posted', ['source' => 'destination', 'destination_id' => (int) $v['data']['destination_id']]);
    }
    rmt_seo_announce('/post/' . $id);
    /* Back where it was written, when the composer says so. A question asked on a city page is
       part of that city's conversation, and throwing the reader onto a bare post page takes them
       out of the room they were standing in. The composers that name no return still land on the
       post itself, which is the old behaviour and the right one from a bare compose box. */
    redirect(rmt_return_to('/post/' . $id));
}

function post_edit_form(array $a): void {
    require_login();
    $p = rmt_post_get((int) $a['id']);
    if (!$p || $p['status'] !== 'published') not_found();
    if (!rmt_post_can_edit($p, current_user())) forbidden('That is not your post.');
    view('post_edit', ['p' => $p, 'me' => current_user()], [
        'title' => 'Edit post | RuinMyTrip',
        'robots' => rmt_robots_for(rmt_indexable('private')),
    ]);
}

function post_edit_submit(array $a): void {
    require_login(); csrf_check();
    $p = rmt_post_get((int) $a['id']);
    if (!$p || $p['status'] !== 'published') not_found();
    if (!rmt_post_can_edit($p, current_user())) forbidden('That is not your post.');
    $body = trim((string) input('body'));
    if (mb_strlen($body) < RMT_POST_MIN || mb_strlen($body) > RMT_POST_MAX) {
        flash('A post is between ' . RMT_POST_MIN . ' and ' . RMT_POST_MAX . ' characters.');
        redirect('/post/' . (int) $p['id'] . '/edit');
    }
    rmt_post_update((int) $p['id'], $body);
    rmt_sync_tags('post', (int) $p['id'], $body);
    flash('Post updated.');
    redirect('/post/' . (int) $p['id']);
}

function post_delete(array $a): void {
    require_login(); csrf_check();
    $p = rmt_post_get((int) $a['id']);
    if (!$p) not_found();
    $me = current_user();
    if (!rmt_post_can_remove($p, $me)) forbidden('That is not your post.');
    rmt_post_drop_image($p);
    rmt_post_delete((int) $p['id']);
    flash('Post removed.');
    redirect($p['community_slug'] ? '/c/' . $p['community_slug'] : '/talk');
}

/**
 * GET /communities/new — starting a community as one step.
 *
 * It took three before: make a collection, find the edit page, discover that a join policy exists
 * and change it. Every one of those was a place to lose somebody who arrived wanting to start a
 * group, and "start your own" was the whole invitation on the browse page.
 */
function community_new_form(array $a): void {
    require_login();
    view('community_new', ['errors' => [], 'me' => current_user()], [
        'title' => 'Start a community | RuinMyTrip',
        'description' => 'Start a group other travelers can join, about how you travel rather than where.',
        'breadcrumbs' => [['name' => 'Home', 'url' => url()],
                          ['name' => 'Communities', 'url' => url('communities')],
                          ['name' => 'Start one', 'url' => url('communities/new')]],
    ]);
}

function community_create(array $a): void {
    require_verified_email(); csrf_check(); $me = current_user();
    $opts = ['title' => 'Start a community | RuinMyTrip'];
    if (!rmt_submit_ok('community_new', input('_submit'))) {
        flash('That community was already created.'); redirect('/communities'); return;
    }
    if (!rmt_rate_ok('collection_create', (string) $me['id'], 10, 3600)) {
        view('community_new', ['errors' => ['You are creating these very fast. Try again later.'], 'me' => $me], $opts);
        return;
    }
    $v = rmt_collection_validate($_POST);
    if (!$v['ok']) { view('community_new', ['errors' => $v['errors'], 'me' => $me], $opts); return; }

    $policy = (string) input('join_policy', 'open');
    if (!in_array($policy, ['open', 'invite'], true)) $policy = 'open';   // a closed one is a list, not a community
    $membersCanAdd = input('members_can_add') ? 1 : 0;

    $d = $v['data'];
    $slug = rmt_collection_unique_slug($d['title']);
    $now = date('Y-m-d H:i:s');
    q_run("INSERT INTO collections (user_id,slug,title,summary,status,created_at,join_policy,members_can_add)
           VALUES (?,?,?,?,'published',?,?,?)",
          [(int) $me['id'], $slug, $d['title'], $d['summary'], $now, $policy, $membersCanAdd]);
    $cid = (int) q_one('SELECT id FROM collections WHERE slug=?', [$slug])['id'];
    // The founder is a member. Without this the room has an owner and nobody in it, and every
    // membership check treats the person who made it as a stranger.
    q_run('INSERT INTO collection_members (collection_id,user_id,role,status,joined_at) VALUES (?,?,?,?,?)',
          [$cid, (int) $me['id'], 'owner', 'active', $now]);
    rmt_sync_tags('collection', $cid, $d['title'], $d['summary']);
    rmt_seo_announce('/c/' . $slug);
    flash('Your community exists. Put a few places in it and say something, then invite people.');
    redirect('/c/' . $slug);
}

/**
 * GET /cron/indexnow — flush the announce queue.
 *
 * The web service already holds the only credentials that reach the database, so a scheduled job
 * that curls this needs none: no firewall to open, no connection string to hand out, nothing that
 * has to be re-locked afterwards if the run dies halfway.
 *
 * Unset CRON_KEY means the endpoint does not exist. A wrong one gets the same 404 as a wrong path,
 * because telling a scanner that it found a real endpoint with the wrong key is free information.
 */
function cron_indexnow(array $a): void {
    $key = (string) (getenv('CRON_KEY') ?: '');
    $given = rmt_cron_key_given();
    if ($key === '' || $given === '' || !hash_equals($key, $given)) not_found();
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex');
    /* One time catch up for pages that existed before anything announced them.
       Editorial is written by the deploy script and only announces what it just changed, which is
       right for every run after the first and wrong for the pages published before the announcing
       existed at all. This enqueues every published editorial URL once. It cannot double announce:
       the queue is unique on url, so anything already sent is refused by the index and skipped. */
    if ((string) input('announce') === 'editorial') {
        $queued = 0;
        foreach (q_all("SELECT slug FROM blog_posts WHERE status = 'published'") as $r) {
            rmt_seo_announce('/blog/' . $r['slug']); $queued++;
        }
        foreach (q_all("SELECT slug FROM guides WHERE status = 'published'") as $r) {
            if (rmt_merged_guide_target((string) $r['slug']) !== null) continue;
            rmt_seo_announce('/g/' . $r['slug']); $queued++;
        }
        foreach (q_all("SELECT DISTINCT p.slug FROM places p
                          JOIN reviews r ON r.place_id = p.id AND r.status = 'published'
                          JOIN users u ON u.id = r.user_id AND u.role = ?
                         WHERE p.status = 'active'", [RMT_EDITORIAL_ROLE]) as $r) {
            rmt_seo_announce('/p/' . $r['slug']); $queued++;
        }
        echo "offered={$queued}\n";
    }
    // One time catch up for the travel buddy landing pages (app/buddy_landing.php), same rules.
    if ((string) input('announce') === 'buddy_pages' && function_exists('rmt_buddy_landing_path')) {
        $queued = 0;
        foreach (array_keys(RMT_BUDDY_LANDING) as $slug) { rmt_seo_announce('/' . rmt_buddy_landing_path($slug)); $queued++; }
        echo "offered={$queued}\n";
    }

    $pending = count(rmt_seo_pending(500));
    $sent = rmt_seo_flush(500);
    echo "pending={$pending} submitted={$sent}\n";
}

/** POST /post/{id}/repost — pass it on, with or without a comment of your own. */
/** POST /post/{id}/vote — cast or move a poll vote. A vote is one click; it needs an account, not a confirmed email. */
/**
 * GET /card/{kind}/{key}.png — the link preview image for a post, review, community, profile,
 * meetup or topic. See app/cards.php. Public, cached a day, 404 for anything the page would 404.
 */
/**
 * GET /photo/{kind}/{id} — one photograph, with its own page.
 *
 * A photo that only exists inside a grid cannot be sent to anybody, cannot carry a preview into a
 * chat window, and cannot be the thing a stranger arrives on. This page is deliberately plain: the
 * picture as large as the screen allows, what it is of, who took it, where, and the way back into
 * the album it belongs to.
 */
function photo_show(array $a): void {
    $photo = rmt_photo_get((string) $a['kind'], (int) $a['id']);
    if (!$photo) not_found();
    $me = current_user();
    /* 404 rather than 403 on purpose, the same as a private trip: "forbidden" confirms the photo
       exists, which is itself the thing being kept private. */
    if (!rmt_photo_visible_to($photo, $me)) not_found();

    $sib = rmt_photo_siblings($photo);
    $target = $photo['kind'] === 'review' ? 'review_photo' : 'trip_photo';
    $canReact = $photo['kind'] !== 'post';   // a post photo is the post; react on the post itself
    $likeCount = $canReact ? (int) (q_one("SELECT COUNT(*) n FROM likes WHERE target_type=? AND target_id=?",
                                          [$target, (int) $photo['id']])['n'] ?? 0) : 0;
    $liked = $canReact && $me && q_one('SELECT 1 FROM likes WHERE user_id=? AND target_type=? AND target_id=?',
                                       [(int) $me['id'], $target, (int) $photo['id']]);
    $comments = $canReact ? q_all("SELECT c.*, u.username, p.avatar_url
                                     FROM comments c JOIN users u ON u.id = c.user_id
                                LEFT JOIN profiles p ON p.user_id = u.id
                                    WHERE c.target_type = ? AND c.target_id = ? AND c.status = 'published'
                                 ORDER BY c.id", [$target, (int) $photo['id']]) : [];
    $isPrivate = ($photo['visibility'] ?? 'public') !== 'public';
    $title = $photo['caption'] !== ''
        ? rmt_photo_trim($photo['caption'], 60)
        : ($photo['dest_name'] ? 'Photo from ' . $photo['dest_name'] : 'Traveler photo');

    view('photo_show', compact('photo', 'sib', 'me', 'isPrivate', 'target', 'canReact',
                                'likeCount', 'liked', 'comments'), [
        'title' => rmt_meta_title($title),
        'description' => $photo['caption'] !== ''
            ? rmt_meta_description($photo['caption'])
            : trim(('A traveler photo' . ($photo['dest_name'] ? ' from ' . $photo['dest_name'] : ''))
                   . ' on RuinMyTrip, posted by @' . ($photo['author']['username'] ?? '')),
        'og_image' => abs_url((string) $photo['url']),
        /* A photo on a trip that is not public is never offered to a crawler, and neither is one
           with nothing said about it: an image with no caption on its own URL is a thin page. */
        'robots' => $isPrivate ? 'noindex, nofollow' : 'index, follow',
        'breadcrumbs' => array_values(array_filter([
            ['name' => 'Home', 'url' => url()],
            $photo['dest_slug'] ? ['name' => (string) $photo['dest_name'], 'url' => url('d/' . $photo['dest_slug'])] : null,
            ['name' => (string) $photo['parent_title'], 'url' => (string) $photo['parent_url']],
        ])),
        'jsonld' => $isPrivate ? null : jsonld([
            '@context' => 'https://schema.org', '@type' => 'ImageObject',
            'contentUrl' => abs_url((string) $photo['url']),
            'caption' => $photo['caption'] !== '' ? $photo['caption'] : null,
            'uploadDate' => (string) $photo['created_at'],
            'creator' => ['@type' => 'Person', 'name' => (string) ($photo['author']['display_name'] ?? $photo['author']['username'] ?? '')],
            'contentLocation' => $photo['dest_name'] ? ['@type' => 'Place', 'name' => (string) $photo['dest_name']] : null,
        ]),
    ]);
}

/**
 * GET /activity/{id} — one plan, as a page of its own.
 *
 * A plan inside somebody's itinerary can be read and not acted on. On its own page it answers the
 * three questions that matter to a stranger who overlaps those dates: what is happening, who is
 * involved, and can I come. It is also the thing somebody sends to a friend, so it has a share
 * row and a preview image.
 */
function activity_show(array $a): void {
    $act = rmt_activity_get((int) $a['id']);
    if (!$act) not_found();
    $me = current_user();
    if (!rmt_activity_visible_to($act, $me)) not_found();

    $isOwner = $me && (int) $me['id'] === (int) $act['user_id'];
    $myState = rmt_activity_join_state((int) $act['id'], $me);
    $going = rmt_activity_requests((int) $act['id'], $me, 'going', 24);
    $interested = rmt_activity_requests((int) $act['id'], $me, 'interested', 24);
    /* Pending asks are the owner's business and nobody else's: a list of people who asked and were
       not answered is a list of people who can be embarrassed. */
    $requests = $isOwner ? rmt_activity_requests((int) $act['id'], $me, 'requested', 30) : [];
    $photos = rmt_activity_photos((int) $act['id']);
    $comments = q_all("SELECT c.*, u.username, p.avatar_url
                         FROM comments c JOIN users u ON u.id = c.user_id
                    LEFT JOIN profiles p ON p.user_id = u.id
                        WHERE c.target_type = 'activity' AND c.target_id = ? AND c.status = 'published'
                     ORDER BY c.id", [(int) $act['id']]);
    $showPoint = rmt_activity_meeting_point_visible($act, $me);
    $isPrivate = ($act['visibility'] ?? 'trip') === 'private' || ($act['trip_visibility'] ?? 'public') !== 'public';

    $when = '';
    if (!empty($act['day'])) {
        $when = date('l j F', strtotime((string) $act['day']));
        if (!empty($act['start_time'])) $when .= ', ' . (string) $act['start_time'];
    }

    view('activity_show', compact('act', 'me', 'isOwner', 'myState', 'going', 'interested',
                                  'requests', 'photos', 'comments', 'showPoint', 'isPrivate', 'when'), [
        'title' => rmt_meta_title((string) $act['title'] . ($act['dest_name'] ? ', ' . $act['dest_name'] : '')),
        'description' => trim((string) $act['title'] . ($when !== '' ? ' on ' . $when : '')
            . ($act['dest_name'] ? ' in ' . $act['dest_name'] : '')
            . '. A plan on RuinMyTrip, posted by @' . (string) $act['username'] . '.'),
        /* A photograph of the thing beats a drawn card every time. Failing that, the card says
           what it is, when, and whether the reader can come, which the site default does not. */
        'og_image' => $photos ? abs_url((string) $photos[0]['url'])
            : (!$isPrivate ? rmt_card_url('activity', (string) (int) $act['id']) : rmt_default_og_image()),
        /* A plan on a trip that is not public, or marked private, is never offered to a crawler,
           and neither is a thin one. The same question decides the sitemap row, so the two can
           never disagree about the same page. */
        'robots' => ($isPrivate || !rmt_activity_has_substance(
                        $act + ['photo_count' => count($photos),
                                'going_count' => rmt_activity_going_count((int) $act['id'])]))
            ? 'noindex, nofollow' : 'index, follow',
        'breadcrumbs' => array_values(array_filter([
            ['name' => 'Home', 'url' => url()],
            $act['dest_slug'] ? ['name' => (string) $act['dest_name'], 'url' => url('d/' . $act['dest_slug'])] : null,
            ['name' => (string) $act['trip_title'], 'url' => url('trip/' . (int) $act['trip_id'] . '/' . (string) $act['trip_slug'])],
        ])),
    ]);
}

/**
 * POST /activity/{id}/decide — the owner answers an ask.
 *
 * The half that was missing. Somebody asking to join and never being answered is worse than not
 * being able to ask: they are left waiting for a decision nobody can make.
 */
function trip_activity_decide(array $a): void {
    require_login(); csrf_check();
    $me = current_user();
    $act = rmt_activity_get((int) $a['id']);
    if (!$act) not_found();
    if (!rmt_activity_can_edit($act, $me)) forbidden('Only the travelers planning this trip can answer.');

    $who = (int) input('user_id');
    $decision = (string) input('decision');
    $back = '/activity/' . (int) $act['id'];
    if ($who < 1 || !in_array($decision, ['accept', 'decline', 'remove'], true)) redirect($back);

    $row = q_one('SELECT state FROM activity_joins WHERE activity_id = ? AND user_id = ?', [(int) $act['id'], $who]);
    if (!$row) redirect($back);

    if ($decision === 'accept') {
        /* The seat is taken inside a lock rather than checked and then taken. Two people accepted
           onto the last place at the same moment both used to read "one left" and both got it. */
        $took = rmt_activity_take_seat($act, static function () use ($act, $me, $who): void {
            db()->prepare("UPDATE activity_joins SET state = 'going', decided_at = ?, decided_by = ?
                            WHERE activity_id = ? AND user_id = ?")
                ->execute([date('Y-m-d H:i:s'), (int) $me['id'], (int) $act['id'], $who]);
        });
        if (!$took) {
            flash('That plan is full. Remove somebody first, or raise the limit.');
            redirect($back);
        }
        $type = 'activity_accepted';
        flash('Accepted.');
    } elseif ($decision === 'decline') {
        db()->prepare("UPDATE activity_joins SET state = 'declined', decided_at = ?, decided_by = ?
                        WHERE activity_id = ? AND user_id = ?")
            ->execute([date('Y-m-d H:i:s'), (int) $me['id'], (int) $act['id'], $who]);
        $type = 'activity_declined';
        flash('Declined.');
    } else {
        /* Removing somebody already accepted. The row goes rather than being marked declined: the
           person was in and is now not, and a "declined" row would misdescribe what happened. */
        db()->prepare('DELETE FROM activity_joins WHERE activity_id = ? AND user_id = ?')
            ->execute([(int) $act['id'], $who]);
        $type = 'activity_removed';
        flash('Removed from the plan.');
    }

    /* The requester is told, once per decision, because the whole problem with the first version
       was somebody waiting for an answer they never saw. */
    q_run('INSERT INTO notifications (user_id,type,actor_id,target_type,target_id,created_at) VALUES (?,?,?,?,?,?)',
          [$who, $type, (int) $me['id'], 'activity', (int) $act['id'], date('Y-m-d H:i:s')]);

    /* A yes is worth an email and a no is not. Somebody who has been accepted onto a dinner on
       Friday has something to do about it today; somebody who was declined has nothing to do at
       all, and mailing them about it is just making them read it twice. */
    if ($type === 'activity_accepted' && function_exists('rmt_notify_email_direct')) {
        rmt_notify_email_direct($who, 'You are in',
            '@' . (string) $me['username'] . ' said yes: ' . (string) $act['title'] . '.',
            '/activity/' . (int) $act['id']);
    }
    redirect($back);
}

/** POST /activity/{id}/cancel-request — the asker takes it back. */
function trip_activity_cancel_request(array $a): void {
    require_login(); csrf_check();
    $me = current_user();
    $act = rmt_activity_get((int) $a['id']);
    if (!$act) not_found();
    db()->prepare("DELETE FROM activity_joins WHERE activity_id = ? AND user_id = ? AND state IN ('requested','interested','going')")
        ->execute([(int) $act['id'], (int) $me['id']]);
    flash('Withdrawn.');
    redirect('/activity/' . (int) $act['id']);
}

/**
 * POST /activity/{id}/cancel — the owner calls the plan off.
 *
 * Cancelled rather than deleted: people said they were coming, and they need to be told, and the
 * page they have the link to has to say what happened rather than becoming a 404.
 */
function trip_activity_cancel(array $a): void {
    require_login(); csrf_check();
    $me = current_user();
    $act = rmt_activity_get((int) $a['id']);
    if (!$act) not_found();
    if (!rmt_activity_can_edit($act, $me)) forbidden('Only the travelers planning this trip can cancel it.');

    $on = empty($act['cancelled_at']);
    db()->prepare('UPDATE trip_activities SET cancelled_at = ?, updated_at = ? WHERE id = ?')
        ->execute([$on ? date('Y-m-d H:i:s') : null, date('Y-m-d H:i:s'), (int) $act['id']]);

    if ($on) {
        foreach (q_all("SELECT user_id FROM activity_joins WHERE activity_id = ? AND state IN ('going','requested','interested')",
                       [(int) $act['id']]) as $r) {
            if ((int) $r['user_id'] === (int) $me['id']) continue;
            q_run('INSERT INTO notifications (user_id,type,actor_id,target_type,target_id,created_at) VALUES (?,?,?,?,?,?)',
                  [(int) $r['user_id'], 'activity_cancelled', (int) $me['id'], 'activity', (int) $act['id'],
                   date('Y-m-d H:i:s')]);
            /* The one message on this whole site that somebody must not miss: they were going to
               turn up somewhere and now nobody will be there. */
            if (function_exists('rmt_notify_email_direct')) {
                rmt_notify_email_direct((int) $r['user_id'], 'Cancelled: ' . (string) $act['title'],
                    '@' . (string) $me['username'] . ' called it off, so do not turn up.',
                    '/activity/' . (int) $act['id']);
            }
        }
    }
    flash($on ? 'Cancelled, and everybody coming has been told.' : 'Back on.');
    redirect('/activity/' . (int) $act['id']);
}

/**
 * POST /activity/{id}/settings — the owner changes how social a plan is, after the fact.
 *
 * Almost nobody decides on capacity and a meeting point while typing "drinks in Bairro Alto". They
 * decide once two people have said they are coming, which is why this lives on the plan's page
 * rather than only in the composer.
 */
function trip_activity_settings(array $a): void {
    require_login(); csrf_check();
    $me = current_user();
    $act = rmt_activity_get((int) $a['id']);
    if (!$act) not_found();
    if (!rmt_activity_can_edit($act, $me)) forbidden('Only the travelers planning this trip can change it.');

    $back = '/activity/' . (int) $act['id'];
    $trip = q_one('SELECT * FROM trips WHERE id = ?', [(int) $act['trip_id']]);
    $v = rmt_activity_validate($_POST + ['title' => (string) $act['title']], $trip ?: []);
    if (!$v['ok']) { flash(implode(' ', $v['errors'])); redirect($back); }
    $d = $v['data'];

    /* Lowering the capacity below the number already coming would silently un-invite somebody.
       It is refused instead, and the owner is told exactly how many are already coming, because
       "more people are already coming than that" leaves them to work out the number themselves.

       Read and written inside the same lock the seats use, so a join that commits while the owner
       is typing cannot slip underneath the check. Without it, a plan of six could be set to six by
       an owner looking at five, and a seventh arriving in that gap would leave the plan over its
       own limit. */
    $cap = (int) ($d['capacity'] ?? 0);
    $tooMany = 0;
    $saved = rmt_activity_take_seat(['id' => (int) $act['id'], 'capacity' => 1],
        static function () use ($act, $cap, $d, &$tooMany): void {
            $going = rmt_activity_going_count((int) $act['id']);
            if ($cap > 0 && $cap < $going) { $tooMany = $going; return; }
            db()->prepare('UPDATE trip_activities SET join_mode = ?, capacity = ?, meeting_point = ?,
                                                      start_time = ?, end_time = ?, updated_at = ?
                            WHERE id = ?')
                ->execute([$d['join_mode'], $cap ?: null, $d['meeting_point'],
                           $d['start_time'] ?: $act['start_time'], $d['end_time'],
                           date('Y-m-d H:i:s'), (int) $act['id']]);
        });
    if ($tooMany > 0) {
        flash($tooMany . ' people are already coming, so the limit cannot go below ' . $tooMany
            . '. Remove somebody first if that is what you meant.');
        redirect($back);
    }
    if (!$saved) { flash('Somebody was joining just then. Try that again.'); redirect($back); }

    /* People who said they would be somewhere at a time are the one group who has to be told when
       that time or that place moves. Nobody else is told anything: a capacity change, a join-mode
       change and a typo fix are the owner's business. */
    $movedTime  = (string) ($d['start_time'] ?: $act['start_time']) !== (string) ($act['start_time'] ?? '');
    $movedPlace = (string) $d['meeting_point'] !== (string) ($act['meeting_point'] ?? '');
    if ($movedTime || $movedPlace) rmt_activity_notify_changed((int) $act['id'], (int) $me['id']);

    flash('Updated.');
    redirect($back);
}

/**
 * Tell the people who are coming that the plan moved.
 *
 * Once per hour at most, per plan. Somebody fiddling with a meeting point five times in a row is
 * one change as far as anybody else is concerned, and five buzzes is how a person turns
 * notifications off for good.
 */
function rmt_activity_notify_changed(int $activityId, int $actorId): void {
    $since = date('Y-m-d H:i:s', time() - 3600);
    $rows = q_all("SELECT user_id FROM activity_joins WHERE activity_id = ? AND state = 'going'",
                  [$activityId]);
    $now = date('Y-m-d H:i:s');
    foreach ($rows as $r) {
        $uid = (int) $r['user_id'];
        if ($uid === $actorId) continue;
        $dup = q_one("SELECT 1 FROM notifications
                       WHERE user_id = ? AND type = 'activity_changed' AND target_type = 'activity'
                         AND target_id = ? AND created_at > ?",
                     [$uid, $activityId, $since]);
        if ($dup) continue;
        q_run('INSERT INTO notifications (user_id,type,actor_id,target_type,target_id,created_at)
               VALUES (?,?,?,?,?,?)',
              [$uid, 'activity_changed', $actorId, 'activity', $activityId, $now]);
    }
}

/** POST /activity/{id}/photos — the owner adds photographs, during or after. */
function trip_activity_photos(array $a): void {
    require_verified_email(); csrf_check();
    $me = current_user();
    $act = rmt_activity_get((int) $a['id']);
    if (!$act) not_found();
    if (!rmt_activity_can_edit($act, $me)) forbidden('Only the travelers planning this trip can add photos here.');
    $errors = rmt_activity_attach_photos((int) $act['id'], (int) $me['id']);
    flash($errors ? implode(' ', array_unique($errors)) : 'Photos added.');
    redirect('/activity/' . (int) $act['id']);
}

/* ---------- trip activities: what somebody is actually doing there ---------- */

/**
 * POST /trip/{id}/activity — add one plan to a trip.
 *
 * Deliberately one endpoint and one line of typing. The composer on the trip page posts a title
 * and, usually, a day; everything else is optional and most of it is never filled in, which is the
 * point: an itinerary tool that needs six fields per dinner is one nobody uses twice.
 */
function trip_activity_add(array $a): void {
    require_verified_email(); csrf_check();
    $me = current_user();
    $t = q_one("SELECT * FROM trips WHERE id = ? AND status = 'published'", [(int) $a['id']]);
    if (!$t) not_found();
    /* Anybody planning this trip, which since collaborative trips means the owner or somebody they
       invited. The plan is stored against the person who added it, so a shared itinerary still
       says who put each line on it. */
    if (!rmt_trip_can_edit($t, $me)) forbidden('Only the travelers planning this trip can add to it.');

    $back = '/trip/' . (int) $t['id'] . '/' . (string) $t['slug'];
    if (!rmt_rate_ok('activity', (string) $me['id'], 120, 3600)) {
        flash('You are adding plans very fast. Try again shortly.');
        redirect($back);
    }
    $v = rmt_activity_validate($_POST, $t);
    if (!$v['ok']) {
        flash(implode(' ', $v['errors']));
        redirect($back);
    }
    rmt_activity_add($t, $v['data'], (int) $me['id']);
    flash('Added to your trip.');
    redirect($back . '#plan');
}

/** POST /activity/{id}/delete — the owner removes a plan. */
function trip_activity_delete(array $a): void {
    require_login(); csrf_check();
    $me = current_user();
    $act = rmt_activity_get((int) $a['id']);
    if (!$act) not_found();
    if (!rmt_activity_can_edit($act, $me)) forbidden('Only the travelers planning this trip can change it.');
    db()->prepare("UPDATE trip_activities SET status = 'removed', updated_at = ? WHERE id = ?")
        ->execute([date('Y-m-d H:i:s'), (int) $act['id']]);
    flash('Removed.');
    redirect('/trip/' . (int) $act['trip_id'] . '/' . (string) $act['trip_slug'] . '#plan');
}

/**
 * POST /activity/{id}/join — another traveler says they are interested or coming.
 *
 * Only for an activity whose owner opened it, only for somebody who can see it, and never for the
 * owner themselves. Pressing it again takes it back, which is the same shape as every other toggle
 * on this site.
 */
function trip_activity_join(array $a): void {
    require_verified_email(); csrf_check();
    $me = current_user();
    $act = rmt_activity_get((int) $a['id']);
    if (!$act) not_found();
    if (!rmt_activity_visible_to($act, $me)) not_found();

    $back = '/activity/' . (int) $act['id'];
    if ((int) $act['user_id'] === (int) $me['id']) redirect($back);
    // Joining somebody else's plan means meeting them: 18+, as for meetups and travel buddies.
    if (!can_host_meetups($me)) rmt_adult_gate($me, $back, 'Joining other travelers\' plans is 18+.', $back);
    if (($act['join_mode'] ?? 'no') === 'no' || !rmt_user_is_adult((int) $act['user_id'])) {
        flash('That plan is not open to others.');
        redirect($back);
    }
    if (rmt_blocked_from((int) $me['id'], 'trip', (int) $act['trip_id'])) redirect($back);
    if (!rmt_rate_ok('activity_join', (string) $me['id'], 60, 3600)) {
        flash('You are doing that very fast. Try again shortly.');
        redirect($back);
    }

    if (!empty($act['cancelled_at'])) {
        flash('That plan was cancelled.');
        redirect($back);
    }

    /* An open plan takes a yes directly, subject to room. An ask-to-join plan takes a request,
       which the owner then answers: pressing the button on one of those is asking, not arriving. */
    $want = (string) input('state');
    if (!in_array($want, RMT_ACTIVITY_JOIN_STATES, true)) $want = 'interested';
    if (($act['join_mode'] ?? 'no') === 'ask') $want = 'requested';
    if ($want === 'going' && !rmt_activity_has_room($act)) {
        flash('That plan is full.');
        redirect($back);
    }

    /* A no is remembered. Somebody who was declined cannot ask again by pressing the same button,
       which is the difference between a request and a way to pester people. */
    if (rmt_activity_join_state((int) $act['id'], $me) === 'declined') {
        flash('You asked already and the traveler said no.');
        redirect($back);
    }

    /* Pressing the same button twice leaves you where the first press put you.
       This used to toggle: a second "I am going too" deleted the row, so a double click, or a
       browser retrying a POST on a slow connection, silently took somebody OFF a plan they had
       just joined and told them nothing. Leaving has its own button and its own route, which is
       where a decision to leave belongs. Verified by firing four simultaneous joins from one
       person: with the toggle they cancelled each other out to nothing. */
    $current = rmt_activity_join_state((int) $act['id'], $me);
    if ($current === $want) redirect($back);
    /* Saying "I am going" to an open plan takes a seat, and takes it under the same lock the owner
       accepting somebody uses. Checking for room and then writing are two statements, and two
       people pressing the button on the last place at the same moment both read "one left". An
       interest or an ask takes no seat and is written directly. */
    $write = static function () use ($act, $me, $want, $current): void {
        if ($current === null) {
            try {
                q_run('INSERT INTO activity_joins (activity_id, user_id, state, created_at) VALUES (?,?,?,?)',
                      [(int) $act['id'], (int) $me['id'], $want, date('Y-m-d H:i:s')]);
            } catch (\PDOException $e) {
                if ($e->getCode() !== '23505' && $e->getCode() !== '23000') throw $e;
            }
        } else {
            db()->prepare('UPDATE activity_joins SET state = ? WHERE activity_id = ? AND user_id = ?')
                ->execute([$want, (int) $act['id'], (int) $me['id']]);
        }
    };
    if ($want === 'going') {
        if (!rmt_activity_take_seat($act, $write)) {
            flash('That plan filled up while you were looking at it.');
            redirect($back);
        }
    } else {
        $write();
    }

    /* Tell the traveler whose plan it is, once per person per plan: somebody saying they will come
       to your dinner is the most useful notification this site can send. */
    $type = $want === 'requested' ? 'activity_request' : 'activity_join';
    $seen = q_one("SELECT 1 x FROM notifications
                    WHERE user_id = ? AND type = ? AND actor_id = ?
                      AND target_type = 'activity' AND target_id = ?",
                  [(int) $act['user_id'], $type, (int) $me['id'], (int) $act['id']]);
    if (!$seen) {
        q_run('INSERT INTO notifications (user_id,type,actor_id,target_type,target_id,created_at) VALUES (?,?,?,?,?,?)',
              [(int) $act['user_id'], $type, (int) $me['id'], 'activity', (int) $act['id'],
               date('Y-m-d H:i:s')]);

        /* An ask is somebody waiting on an answer with a date attached, which is the one shape of
           notification that goes stale. The owner is mailed, at most once an hour by the cap in
           rmt_notify_email_direct(), so a plan that fills up does not fill an inbox. */
        if ($type === 'activity_request' && function_exists('rmt_notify_email_direct')) {
            rmt_notify_email_direct((int) $act['user_id'], 'Somebody wants to join you',
                '@' . (string) $me['username'] . ' asked to join ' . (string) $act['title'] . '.',
                '/activity/' . (int) $act['id']);
        }
    }
    redirect($back);
}

/**
 * POST /activity/{id}/done — the post-trip half.
 *
 * The same row that was a plan becomes the answer to "how was it": did you go, was it worth it,
 * would you send somebody else. That loop is what makes one traveler's planning useful to the
 * next one, and it costs two taps.
 */
function trip_activity_done(array $a): void {
    require_login(); csrf_check();
    $me = current_user();
    $act = rmt_activity_get((int) $a['id']);
    if (!$act) not_found();
    /* Two people can answer this, and they answer in different places. The plan belongs to whoever
       is planning the trip, so their answer is written onto it. Somebody who joined and went has
       an answer worth exactly as much, and it is written onto their own join row, where it cannot
       overwrite the host's and the host cannot overwrite theirs. Anybody else is neither. */
    $canEdit = rmt_activity_can_edit($act, $me);
    $joined = !$canEdit && q_one("SELECT 1 x FROM activity_joins
                                   WHERE activity_id = ? AND user_id = ? AND state = 'going'",
                                 [(int) $act['id'], (int) $me['id']]);
    if (!$canEdit && !$joined) forbidden('Only the travelers who planned this or went to it can answer.');

    $done = input('done') === '0' ? 0 : 1;
    $rating = (int) input('rating');
    if ($rating < 1 || $rating > 5) $rating = 0;
    $rec = input('recommend');
    $recommend = $rec === '' || $rec === null ? null : ((string) $rec === '1' ? 1 : 0);

    if ($canEdit) {
        db()->prepare('UPDATE trip_activities SET done = ?, rating = ?, recommend = ?, updated_at = ? WHERE id = ?')
            ->execute([$done, $rating ?: null, $recommend, date('Y-m-d H:i:s'), (int) $act['id']]);
    } else {
        db()->prepare('UPDATE activity_joins SET recommend = ?, answered_at = ?
                        WHERE activity_id = ? AND user_id = ?')
            ->execute([$recommend, date('Y-m-d H:i:s'), (int) $act['id'], (int) $me['id']]);
    }
    flash($done ? 'Marked as done.' : 'Marked as not done.');
    // Answered from the feed, the answer should not throw somebody onto a different page.
    redirect(rmt_return_to('/trip/' . (int) $act['trip_id'] . '/' . (string) $act['trip_slug'] . '#plan'));
}

function share_card(array $a): void {
    if (!rmt_card_available()) not_found();
    $spec = rmt_card_spec((string) $a['kind'], (string) $a['key']);
    if (!$spec) not_found();
    $etag = '"' . substr(sha1(json_encode($spec) ?: ''), 0, 20) . '"';
    header('Cache-Control: public, max-age=86400');
    header('ETag: ' . $etag);
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
    $png = rmt_card_render($spec);
    header('Content-Type: ' . (strncmp($png, chr(255) . chr(216), 2) === 0 ? 'image/jpeg' : 'image/png'));
    header('X-Content-Type-Options: nosniff');
    echo $png;
    exit;
}

function post_vote(array $a): void {
    require_login(); csrf_check();
    $me = current_user();
    $p = rmt_post_get((int) $a['id']);
    if (!$p || $p['status'] !== 'published') not_found();
    if (!rmt_rate_ok('react', (string) $me['id'], 120, 3600)) {
        flash('You are doing that very fast. Try again shortly.');
        redirect(rmt_return_to('/post/' . (int) $p['id']));
    }
    $r = rmt_poll_vote((int) $p['id'], (int) input('option_id'), (int) $me['id']);
    if (!$r['ok']) flash($r['error']);
    redirect(rmt_return_to('/post/' . (int) $p['id']));
}

function post_repost(array $a): void {
    require_verified_email(); csrf_check();
    $me = current_user();
    if (!rmt_rate_ok('post', (string) $me['id'], 20, 3600)) {
        flash('You are posting very fast. Try again shortly.');
        redirect(rmt_return_to('/talk'));
    }
    $orig = rmt_post_get((int) $a['id']);
    if (!$orig) not_found();
    // A block stops somebody amplifying the person who blocked them, the same way it stops them
    // commenting. Reposting is a louder act than a comment, not a quieter one.
    if (rmt_is_blocked((int) $me['id'], (int) $orig['user_id'])) {
        flash('You cannot repost that.');
        redirect(rmt_return_to('/talk'));
    }
    $res = rmt_post_repost((int) $me['id'], (int) $a['id'], (string) input('body'));
    if (!$res['ok']) {
        flash($res['error']);
        redirect(rmt_return_to('/post/' . (int) $a['id']));
    }
    $id = (int) $res['id'];
    rmt_sync_tags('post', $id, (string) input('body'));
    // The author hears about it. Being passed on is the thing worth knowing.
    $ownerId = (int) $orig['user_id'];
    if ($ownerId !== (int) $me['id']) {
        q_run('INSERT INTO notifications (user_id,type,actor_id,target_type,target_id,created_at) VALUES (?,?,?,?,?,?)',
              [$ownerId, 'repost', (int) $me['id'], 'post', $id, date('Y-m-d H:i:s')]);
    }
    rmt_notify_mentions('post', $id, (int) $me['id'], [$ownerId], (string) input('body'));
    rmt_seo_announce('/post/' . $id);
    flash('Reposted to your followers.');
    redirect('/post/' . $id);
}

/**
 * GET /suggest/users?q= — who you might be about to @mention.
 *
 * Signed in only. The list of every member with a prefix search over it is exactly the shape a
 * scraper wants, and a mention box is only useful to somebody who can post anyway.
 */
function suggest_users_json(array $a): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $me = current_user();
    if (!$me) { http_response_code(403); echo json_encode(['users' => []]); return; }
    if (!rmt_rate_ok('suggest_users', (string) $me['id'], 240, 60)) {
        http_response_code(429); echo json_encode(['users' => [], 'throttled' => true]); return;
    }
    $q = trim((string) input('q'));
    if (mb_strlen($q) < 1) { echo json_encode(['users' => []]); return; }

    /* Prefix first, then anywhere: typing "ma" should offer @maya before @normanmartin, and offer
       @normanmartin at all rather than pretending it does not exist. */
    $like = mb_strtolower($q) . '%';
    $anywhere = '%' . mb_strtolower($q) . '%';
    $rows = q_all("SELECT u.id, u.username, p.display_name, p.avatar_url
                     FROM users u LEFT JOIN profiles p ON p.user_id = u.id
                    WHERE u.status='active' AND u.id <> ?
                      AND (LOWER(u.username) LIKE ? OR LOWER(COALESCE(p.display_name,'')) LIKE ?)
                      AND NOT EXISTS (SELECT 1 FROM blocks b
                                       WHERE (b.blocker_id = ? AND b.blocked_id = u.id)
                                          OR (b.blocker_id = u.id AND b.blocked_id = ?))
                 ORDER BY CASE WHEN LOWER(u.username) LIKE ? THEN 0 ELSE 1 END, u.username
                    LIMIT 8",
                  [(int) $me['id'], $anywhere, $anywhere, (int) $me['id'], (int) $me['id'], $like]);
    echo json_encode(['users' => array_map(static fn(array $r): array => [
        'username' => (string) $r['username'],
        'name' => (string) ($r['display_name'] ?? ''),
    ], $rows)]);
}

/**
 * POST /hide - take one item out of your own feed and lists. Nobody else is affected and the author
 * is not told. Only types that can be interacted with can be hidden, and never your own.
 */
function hide_action(array $a): void {
    require_login(); csrf_check(); $me = current_user();
    $tt  = (string) input('target_type');
    $tid = (int) input('target_id');
    if ($tt === 'going') $tt = 'trip';
    if (isset(RMT_INTERACT_TARGETS[$tt]) && $tid > 0 && rmt_content_owner_id($tt, $tid) > 0
        && rmt_content_owner_id($tt, $tid) !== (int) $me['id']) {
        rmt_hide_content((int) $me['id'], $tt, $tid);
        flash('Hidden. You will not see that again. If it breaks the rules, report it too.');
    }
    redirect(rmt_return_to('/feed'));
}

/* ---- The travel map (app/travel_map.php) ---- */

/** /map, or /u/{name}/map: pick countries, share the link, keep it on a profile. */
function travel_map_page(array $a): void {
    $me = current_user();
    /* A map somebody asked to keep before they had an account (travel_map_save below, signed out)
       is saved the first time they reach the map signed in, which is where joining returns them.
       It only ever comes from their own session, set by a form that passed the CSRF check. */
    if ($me && isset($_SESSION['rmt_map_pending'])) {
        $pending = rmt_map_codes((string) $_SESSION['rmt_map_pending']);
        unset($_SESSION['rmt_map_pending']);
        if ($pending) {
            // Added to what they already had, never replacing it: somebody who signs in to an
            // existing account rather than joining keeps the countries they saved before.
            $pending = rmt_map_codes(array_merge(rmt_map_for_user((int) $me['id']), $pending));
            rmt_map_save((int) $me['id'], $pending);
            try { rmt_track('map_saved', ['source' => 'map_join']); } catch (Throwable $e) {}
            flash('Saved. Your map is on your profile: ' . rmt_map_count_label(count($pending)) . '.');
            redirect('/u/' . rawurlencode((string) $me['username']) . '/map');
        }
    }
    $owner = null;
    if (!empty($a['username'])) {
        $owner = q_one("SELECT u.id, u.username, u.status, p.display_name FROM users u
                         LEFT JOIN profiles p ON p.user_id = u.id WHERE u.username = ?", [$a['username']]);
        if (!$owner || ($owner['status'] ?? 'active') !== 'active') not_found();
    }
    $fromUrl = input('c') !== '';
    if ($owner) {
        $codes = rmt_map_for_user((int) $owner['id']);
    } elseif ($fromUrl) {
        $codes = rmt_map_codes(input('c'));
    } else {
        $codes = $me ? rmt_map_for_user((int) $me['id']) : [];
    }
    $saved = $me ? rmt_map_for_user((int) $me['id']) : [];
    /* A link from "Share my map" (2026-10-12). It used to open for the friend as "I've been to N
       countries" with the sharer's countries already in, theirs to edit, so the one moment a
       stranger meets the map it was somebody else's map wearing their name. It is now shown as the
       sharer's, read only, with "make your own" as the next step. */
    $shared = !$owner && $fromUrl && input('from') === 'share' && $codes;
    try { rmt_track('map_view', ['source' => $owner ? 'profile' : ($shared ? 'share' : 'browse')]); } catch (Throwable $e) {}
    $isOwnerView = $owner && $me && (int) $me['id'] === (int) $owner['id'];
    $n = count($codes);
    $who = $owner ? ((string) ($owner['display_name'] ?: '@' . $owner['username'])) : null;
    $title = $owner
        ? $who . "'s travel map: " . rmt_map_count_label($n) . ' | RuinMyTrip'
        : ($fromUrl && $n > 0 ? 'My travel map: ' . rmt_map_count_label($n) . ' | RuinMyTrip'
                              : 'Countries visited map: color in where you have been | RuinMyTrip');
    $mapLd = '';
    if (!$owner && !$fromUrl) {
        $mapLd = jsonld(['@context' => 'https://schema.org', '@type' => 'WebApplication', 'name' => 'RuinMyTrip travel map',
                         'url' => url('map'), 'applicationCategory' => 'TravelApplication', 'operatingSystem' => 'Any',
                         'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD']])
            . jsonld(['@context' => 'https://schema.org', '@type' => 'FAQPage',
                      'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => $f[0],
                          'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], rmt_map_faq())]);
    }
    view('travel_map', [
        'codes' => $codes, 'saved' => $saved, 'owner' => $owner, 'isOwnerView' => $isOwnerView,
        'who' => $who, 'me' => $me, 'names' => rmt_map_names(), 'shared' => (bool) $shared,
    ], [
        'title' => $title,
        'description' => $n > 0
            ? rmt_map_headline($codes) . '. Make your own travel map in a minute, share it, and meet travelers going where you are going next.'
            : 'Tap every country you have visited and get a map you can share, with totals by continent. Free, no account needed. Keep it on your RuinMyTrip profile and meet travelers going where you are going.',
        'og_title' => $n > 0 ? rmt_map_headline($codes) : 'Where have you been? Make your travel map',
        'og_image' => rmt_map_card_url($codes),
        'canonical' => url('map'),
        'jsonld' => $mapLd,
    ]);
}

/** GET /tourist-tax-calculator: one URL, the answer rendered by the server from the query string. */
function tourist_tax_page(array $a): void {
    $cities = rmt_tt_cities();
    $slug = input('city');
    $city = $cities[$slug] ?? null;
    if ($city === null) $slug = '';
    $clamp = static fn(string $k, int $d, int $max): int => max(1, min($max, (int) (input($k) !== '' ? input($k) : $d)));
    $nights = $clamp('nights', 3, 60);
    $people = $clamp('people', 2, 20);
    $rooms = $clamp('rooms', 1, 10);
    $tierKey = input('tier');
    $priceIn = input('price');
    $arrival = in_array($slug, ['vienna', 'tokyo'], true) ? input('arrival') : '';
    $stayError = false;
    $result = null;
    if ($city) {
        if (!isset($city['tiers'][$tierKey])) $tierKey = (string) array_key_first($city['tiers']);
        $needsPrice = rmt_tt_needs($city)['price'];
        $price = is_numeric($priceIn) ? max(0.0, min(100000000.0, (float) $priceIn)) : null;
        if (!$needsPrice || $price !== null) {
            if ($needsPrice) $priceIn = (string) $price;
            if ($slug === 'tokyo' && $arrival !== '') {
                $result = rmt_tt_tokyo_stay($arrival, $nights, $people, (float) $priceIn);
                $stayError = $result === null;
            } elseif ($slug === 'vienna') {
                $result = rmt_tt_vienna_stay($arrival, $nights, $rooms, (float) $priceIn);
                $stayError = $result === null;
            } else {
                $result = rmt_tt_estimate($city, $city['tiers'][$tierKey], $nights, $people, $rooms, (float) $priceIn);
            }
        }
    }
    $meta = [
        'title' => 'Tourist tax calculator by city | 2026 rates and 2027 changes',
        'description' => 'Work out the 2026 tourist tax for your stay in ' . count($cities) . ' cities, from Paris and Rome to Tokyo and New York. Free, no account needed, with the sources for every rate.',
        'canonical' => url('tourist-tax-calculator'),
    ];
    if (($_SERVER['QUERY_STRING'] ?? '') !== '') {
        $meta['robots'] = 'noindex, follow';
    } else {
        $meta['jsonld'] = jsonld(['@context' => 'https://schema.org', '@type' => 'WebApplication', 'name' => 'Tourist tax calculator',
                                  'url' => url('tourist-tax-calculator'), 'applicationCategory' => 'TravelApplication', 'operatingSystem' => 'Any',
                                  'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD']])
            . jsonld(['@context' => 'https://schema.org', '@type' => 'FAQPage',
                      'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => $f[0],
                          'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], rmt_tt_faq())]);
    }
    view('tourist_tax', compact('arrival', 'stayError', 'cities', 'slug', 'city', 'tierKey', 'nights', 'people', 'rooms', 'priceIn', 'result'), $meta);
}

/** POST /map/save: keep the map on the member's profile. Signed out goes to Join and comes back. */
function travel_map_save(array $a): void {
    csrf_check();
    /* Signed out, "Keep it on a free profile" used to send the reader to join and back to the map
       with nothing kept: they pressed keep, made an account, and had to find and press save again
       (2026-10-12, found by the staging check). The countries now wait in their session and are
       saved when they arrive back signed in (travel_map_page above). */
    if (!is_logged_in()) {
        $codes = rmt_map_codes(input('c'));
        if ($codes) $_SESSION['rmt_map_pending'] = rmt_map_key($codes);
        redirect('/register?return=' . rawurlencode('/map' . ($codes ? '?c=' . rmt_map_key($codes) : '')));
    }
    $me = current_user();
    if (!rmt_rate_ok('map_save', (string) $me['id'], 60, 3600)) {
        flash('You are doing that very fast. Try again shortly.');
        redirect('/map');
    }
    $codes = rmt_map_codes(input('c'));
    rmt_map_save((int) $me['id'], $codes);
    try { rmt_track('map_saved', ['source' => 'profile']); } catch (Throwable $e) {}
    flash($codes ? 'Saved. Your map is on your profile: ' . rmt_map_count_label(count($codes)) . '.' : 'Your map is cleared.');
    redirect('/u/' . rawurlencode((string) $me['username']) . '/map');
}

/** /card/map/{key}.png, the share image for a set of countries. */
function travel_map_card(array $a): void {
    if (!rmt_card_available()) not_found();
    $key = (string) ($a['key'] ?? '');
    $codes = $key === 'none' ? [] : rmt_map_codes($key);
    $etag = '"m' . substr(sha1('v1|' . rmt_map_key($codes)), 0, 20) . '"';
    header('Cache-Control: public, max-age=604800');
    header('ETag: ' . $etag);
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
    header('Content-Type: image/png');
    header('X-Content-Type-Options: nosniff');
    echo rmt_map_card_png($codes);
    exit;
}
