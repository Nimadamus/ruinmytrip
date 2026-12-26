<?php
declare(strict_types=1);

/**
 * Editorial blog posts live in database/editorial/blog.json and are upserted by slug.
 * Called from migrate.php on production boot (so a deploy publishes them) and from
 * publish_editorial.php. Idempotent: unchanged rows are left alone so lastmod does not bounce.
 */
function rmt_editorial_blog_path(): string {
    return BASE_PATH . '/database/editorial/blog.json';
}

/** @return list<array<string,mixed>> */
function rmt_editorial_blog_items(): array {
    $path = rmt_editorial_blog_path();
    if (!is_file($path)) return [];
    $json = json_decode((string) file_get_contents($path), true);
    return is_array($json) ? array_values($json['posts'] ?? []) : [];
}

/**
 * Insert or update editorial blog posts. Returns how many rows were written (0 if unchanged).
 */
function rmt_upsert_editorial_blog(): int {
    $ed = q_one("SELECT id FROM users WHERE role = ? ORDER BY id LIMIT 1", [RMT_EDITORIAL_ROLE]);
    if (!$ed) return 0;
    $uid = (int) $ed['id'];
    $allowed = ['stories', 'tips', 'safety', 'budget', 'gear', 'news'];
    $written = 0;
    foreach (rmt_editorial_blog_items() as $p) {
        $slug = trim((string) ($p['slug'] ?? ''));
        $title = trim((string) ($p['title'] ?? ''));
        $summary = trim((string) ($p['summary'] ?? ''));
        $body = (string) ($p['body'] ?? '');
        $cat = (string) ($p['category'] ?? 'news');
        if ($slug === '' || $title === '' || $summary === '' || mb_strlen(strip_tags($body)) < 400) continue;
        if (!in_array($cat, $allowed, true)) $cat = 'news';
        foreach ([$title, $summary, $body] as $chunk) {
            if (str_contains($chunk, "\u{2014}")) continue 2;
        }
        $cover = null;
        if (!empty($p['destination_slug'])) {
            $d = q_one('SELECT name, hero_url FROM destinations WHERE slug = ?', [$p['destination_slug']]);
            $cover = $d['hero_url'] ?? null;
            // A post about a city links the city page, and the city page lists the post because of
            // that link (rmt_blog_posts_for_destination matches on /d/<slug>). Without it a post is
            // reachable only from the sitemap, which is a page nobody is sent to.
            if ($d && !str_contains($body, '/d/' . $p['destination_slug'])) {
                $body = rtrim($body) . '<p>More on <a href="' . e(url('d/' . $p['destination_slug'])) . '">' . e((string) $d['name'])
                      . '</a>: places, reviews and what travelers say went wrong.</p>';
            }
        }
        $created = (string) ($p['created_at'] ?? gmdate('Y-m-d\TH:i:s\Z'));
        $have = q_one('SELECT id, title, summary, body, cover_url, category, status FROM blog_posts WHERE slug = ?', [$slug]);
        /* A merged note keeps its row (and anything members attached to it) but is no longer a page:
           status 'merged' keeps it out of the blog index, search, feeds and sitemap. Only a move
           into or out of 'merged' counts as a change, so a post a moderator removed stays removed. */
        $status = rmt_is_merged_note($slug) ? 'merged' : 'published';
        if ($have
            && ((string) $have['status'] === 'merged') === ($status === 'merged')
            && (string) $have['title'] === $title
            && (string) $have['summary'] === $summary
            && (string) $have['body'] === $body
            && (string) ($have['cover_url'] ?? '') === (string) ($cover ?? '')
            && (string) $have['category'] === $cat) {
            continue;
        }
        $now = gmdate('Y-m-d\TH:i:s\Z');
        if ($have) {
            db()->prepare('UPDATE blog_posts SET user_id=?, title=?, summary=?, body=?, cover_url=?, category=?, status=?, updated_at=? WHERE id=?')
               ->execute([$uid, $title, $summary, $body, $cover, $cat, $status, $now, (int) $have['id']]);
        } else {
            db()->prepare('INSERT INTO blog_posts (user_id, slug, title, summary, body, cover_url, category, status, created_at, updated_at)
                           VALUES (?,?,?,?,?,?,?,?,?,?)')
               ->execute([$uid, $slug, $title, $summary, $body, $cover, $cat, $status, $created, $now]);
        }
        /* Tell the search engines this page exists.
           Member written pages have announced themselves since the queue was built: a guide, a
           trip, a review, a post and a community all call rmt_seo_announce as they publish.
           Editorial never did, because it is written by a deploy script rather than by a request,
           so every editorial page ever published reached IndexNow only if a crawler happened to
           re-read the sitemap. Announced here rather than for the whole file, because the upsert
           above has already skipped everything unchanged: only a genuinely new or edited page
           gets announced, which is the only thing IndexNow is for. */
        if (function_exists('rmt_seo_announce')) rmt_seo_announce('/blog/' . $slug);
        if ($status === 'merged' && function_exists('rmt_seo_announce') && ($to = rmt_merged_note_target($slug)) !== null) {
            rmt_seo_announce($to);
        }
        $written++;
    }
    return $written;
}

/**
 * Published blog posts that actually mention this destination. Used on /d/{slug} so the
 * 2026 tax/ticket notes get internal links from the city pages they describe, not a
 * hand-maintained mapping that can drift.
 */
function rmt_blog_posts_for_destination(string $slug): array {
    $slug = trim($slug);
    if ($slug === '' || !preg_match('/^[a-z0-9\-]+$/', $slug)) return [];
    return q_all(
        "SELECT slug, title, summary FROM blog_posts
         WHERE status = 'published' AND body LIKE ?
         ORDER BY id DESC LIMIT 6",
        ['%/d/'.$slug.'%']
    );
}

/**
 * What kind of 2026 note a post is, read from its slug: 'tax', 'ticket' or '' for anything else.
 * The slug is written by the publisher from the subject, so it is the one field that says this
 * without a column. Tax is tested first: "santorini-cruise-fee" is a charge, not a ticket.
 */
function rmt_blog_topic(string $slug): string {
    if (preg_match('/(^|-)(tax|taxes|levy|fee|fees|ortstaxe|iva|gst)(-|$)/', $slug)) return 'tax';
    if (preg_match('/(^|-)(ticket|tickets|pass|price|prices)(-|$)/', $slug)) return 'ticket';
    return '';
}

/**
 * Other notes of the same kind, for the foot of a post: tax notes under a tax note, ticket prices
 * under a ticket price. A reader comparing the Berlin city tax is usually comparing cities.
 *
 * Measured 2026-11-10: 45 of 108 articles had two or fewer pages linking to them, because the only
 * links were the paginated blog index and the post's own city. The choice is the post's neighbours
 * in publishing order within its kind, wrapping round, so every post of a kind is linked from the
 * same number of others and no handful of favourites collects them all. It is stable between
 * requests (no randomness, so the cached page and the built page agree) and it never repeats a
 * post already listed in the city block above it.
 *
 * @param list<string> $skip slugs already linked on the page
 * @return list<array{slug:string,title:string}>
 */
function rmt_blog_related(string $slug, array $skip = [], int $n = 4): array {
    /* A post that is neither a tax nor a ticket note (a city overview, a how-to) is matched with
       the other posts of no kind. Before 2026-11-10 these eight got no block at all, and two of
       them were linked from nothing but the blog index. */
    $topic = rmt_blog_topic($slug);
    if ($n < 1) return [];
    $ring = [];
    foreach (q_all("SELECT slug, title FROM blog_posts WHERE status = 'published' ORDER BY id") as $r) {
        if (rmt_blog_topic((string) $r['slug']) === $topic) $ring[] = ['slug' => (string) $r['slug'], 'title' => (string) $r['title']];
    }
    $at = array_search($slug, array_column($ring, 'slug'), true);
    $count = count($ring);
    if ($at === false || $count < 2) return [];
    $skip = array_flip($skip);
    $out = [];
    // Nearest first, alternating after and before: +1, -1, +2, -2 ...
    for ($step = 1; $step < $count && count($out) < $n; $step++) {
        foreach ([$step, -$step] as $off) {
            $cand = $ring[(($at + $off) % $count + $count) % $count];
            if ($cand['slug'] === $slug || isset($skip[$cand['slug']]) || isset($out[$cand['slug']])) continue;
            $out[$cand['slug']] = $cand;
            if (count($out) >= $n) break;
        }
    }
    return array_values($out);
}

/**
 * The newest dated 2026 notes, for one quiet line on the homepage.
 *
 * Measured 2026-11-10: the homepage linked exactly one article, so a new note sat two clicks from
 * the front door at best. Three text links, not a section: the homepage is about people and
 * places, and this keeps the newest research one click away without turning it into a blog.
 * Only tax and ticket notes (the posts with a number and a source in them), newest real change
 * first, and only the house account's, so a member's post never appears here by accident.
 *
 * @return list<array{slug:string,title:string}>
 */
function rmt_home_recent_notes(int $n = 3): array {
    if ($n < 1) return [];
    $args = [];
    $sql = "SELECT p.slug, p.title FROM blog_posts p";
    if (defined('RMT_EDITORIAL_ROLE')) { $sql .= " JOIN users u ON u.id = p.user_id AND u.role = ?"; $args[] = RMT_EDITORIAL_ROLE; }
    $sql .= " WHERE p.status = 'published' ORDER BY COALESCE(p.updated_at, p.created_at) DESC, p.id DESC LIMIT 40";
    $out = [];
    foreach (q_all($sql, $args) as $r) {
        if (rmt_blog_topic((string) $r['slug']) === '') continue;
        $out[] = ['slug' => (string) $r['slug'], 'title' => (string) $r['title']];
        if (count($out) >= $n) break;
    }
    return $out;
}

/** Place slug => ticket note slug, from database/seo/place_ticket_notes.json. */
function rmt_place_ticket_pairs(): array {
    static $m = null;
    if ($m !== null) return $m;
    $raw = json_decode((string) @file_get_contents(BASE_PATH . '/database/seo/place_ticket_notes.json'), true);
    $m = [];
    foreach ((array) ($raw['pairs'] ?? []) as $place => $note) {
        if (is_string($place) && is_string($note) && $place !== '' && $note !== '') $m[$place] = $note;
    }
    return $m;
}

/** The merge list, database/seo/merged_notes.json: ['on' => day, 'notes' => slug => true]. */
function rmt_merged_notes_config(): array {
    static $m = null;
    if ($m !== null) return $m;
    $raw = json_decode((string) @file_get_contents(BASE_PATH . '/database/seo/merged_notes.json'), true);
    $m = ['on' => (string) ($raw['merged_on'] ?? ''), 'notes' => []];
    foreach ((array) ($raw['notes'] ?? []) as $s) if (is_string($s) && $s !== '') $m['notes'][$s] = $m['on'];
    // Later batches carry their own day, so an old page's lastmod does not move when a new one is merged.
    foreach ((array) ($raw['later'] ?? []) as $b) {
        foreach ((array) ($b['notes'] ?? []) as $s) if (is_string($s) && $s !== '') $m['notes'][$s] = (string) ($b['merged_on'] ?? '');
    }
    return $m;
}

function rmt_is_merged_note(string $slug): bool {
    return isset(rmt_merged_notes_config()['notes'][$slug]);
}

/**
 * Where a merged note now lives: '/p/<place>' for its paired place while that place is active, else
 * '/d/<city>'. Null when the slug is not merged or neither page exists, so nothing redirects to a 404.
 */
function rmt_merged_note_target(string $slug): ?string {
    if (!rmt_is_merged_note($slug)) return null;
    $place = array_search($slug, rmt_place_ticket_pairs(), true);
    if (is_string($place) && q_one("SELECT 1 x FROM places WHERE slug = ? AND status = 'active'", [$place])) return '/p/' . $place;
    foreach (rmt_editorial_blog_items() as $p) {
        if (($p['slug'] ?? '') !== $slug) continue;
        $city = (string) ($p['destination_slug'] ?? '');
        return $city !== '' && q_one('SELECT 1 x FROM destinations WHERE slug = ?', [$city]) ? '/d/' . $city : null;
    }
    return null;
}

/**
 * The merged notes printed on one page ('/d/<slug>' or '/p/<slug>'), full text. Headings inside a
 * note drop two levels, because the note itself now sits under an h2 and an h3.
 *
 * @return list<array{slug:string,title:string,summary:string,body:string}>
 */
function rmt_merged_notes_for(string $path): array {
    $kind = substr($path, 0, 3);
    $slug = substr($path, 3);
    $pairs = rmt_place_ticket_pairs();
    $out = [];
    foreach (rmt_editorial_blog_items() as $p) {
        $s = (string) ($p['slug'] ?? '');
        if (!rmt_is_merged_note($s)) continue;
        // Cheap test first: only a note about this page is worth a database look, and a city note with
        // no paired place needs none, because the city page asking already exists.
        $mine = $kind === '/p/' ? ($pairs[$slug] ?? null) === $s : ($p['destination_slug'] ?? null) === $slug;
        if (!$mine) continue;
        if (($kind === '/p/' || in_array($s, $pairs, true)) && rmt_merged_note_target($s) !== $path) continue;
        $out[] = ['slug' => $s, 'title' => (string) $p['title'], 'summary' => (string) $p['summary'],
                  'body' => (string) preg_replace('#<(/?)h2\b#', '<$1h4', (string) $p['body'])];
    }
    return $out;
}

/** The day text last arrived on this page from a merged note or guide, or null. */
function rmt_merged_day(string $path): ?string {
    $on = rmt_merged_notes_config()['notes'];
    $days = array_map(static fn(array $n): string => $on[$n['slug']], rmt_merged_notes_for($path));
    if (str_starts_with($path, '/d/') && in_array(substr($path, 3), rmt_merged_guides()['guides'], true)) $days[] = rmt_merged_guides()['on'];
    return $days ? max($days) : null;
}

/** Editorial guides that now live on their city page, database/seo/merged_guides.json: ['on' => day, 'guides' => slug => city]. */
function rmt_merged_guides(): array {
    static $m = null;
    if ($m !== null) return $m;
    $raw = json_decode((string) @file_get_contents(BASE_PATH . '/database/seo/merged_guides.json'), true);
    $m = ['on' => (string) ($raw['merged_on'] ?? ''), 'guides' => []];
    foreach ((array) ($raw['guides'] ?? []) as $s => $d) if (is_string($s) && is_string($d) && $d !== '') $m['guides'][$s] = $d;
    return $m;
}

/** '/d/<city>' for a merged guide, or null when it is not merged or the city page does not exist.
 *  A page that has already loaded its own city passes it as $known, which saves the lookup. */
function rmt_merged_guide_target(string $slug, ?string $known = null): ?string {
    static $seen = [];
    if ($known !== null) $seen[$known] = true;
    $city = rmt_merged_guides()['guides'][$slug] ?? null;
    if ($city === null) return null;
    $seen[$city] ??= (bool) q_one('SELECT 1 x FROM destinations WHERE slug = ?', [$city]);
    return $seen[$city] ? '/d/' . $city : null;
}

/**
 * 'g/<slug>' or 'blog/<slug>' of a merged page as the address its text has now, anything else as is.
 * url() asks this, so no link on the site ever goes through the 301.
 */
function rmt_merged_path(string $path): string {
    if (!preg_match('#^(g|blog)/([a-z0-9\-]+)$#', $path, $m)) return $path;
    static $seen = [];
    if (!array_key_exists($path, $seen)) {
        $seen[$path] = $m[1] === 'g' ? rmt_merged_guide_target($m[2]) : rmt_merged_note_target($m[2]);
    }
    return $seen[$path] === null ? $path : ltrim($seen[$path], '/') . '#' . $m[2];
}

/**
 * Every tourist, hotel and visitor tax note, for the index on /blog/tourist-taxes-2026, so no
 * tax note is left without a hub linking to it. Sorted by title. ['slug','title'] each.
 */
function rmt_tax_note_index(): array {
    $out = [];
    foreach (rmt_editorial_blog_items() as $p) {
        $slug = (string) ($p['slug'] ?? '');
        if ($slug === '' || $slug === 'tourist-taxes-2026') continue;
        if (!preg_match('/(tax|levy|ortstaxe)/', $slug)) continue;
        $out[] = ['slug' => $slug, 'title' => (string) ($p['title'] ?? $slug)];
    }
    usort($out, static fn($a, $b) => strcasecmp($a['title'], $b['title']));
    return $out;
}
