<?php
declare(strict_types=1);

require_once __DIR__ . '/csp.php';

function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function cfg(string $k, $default = null) { return $GLOBALS['config'][$k] ?? $default; }

function url(string $path = ''): string {
    $path = ltrim($path, '/');
    if (function_exists('rmt_merged_path')) $path = rmt_merged_path($path);
    return rtrim((string)cfg('app_url'), '/') . '/' . rmt_url_escape($path);
}

/**
 * Make a path safe to put in a URL, without disturbing anything already there.
 *
 * Only bytes above ASCII are escaped. That is the whole rule, and it is deliberately that narrow:
 * every existing caller passes a path that may already contain a query string, a slash or an
 * ampersand, and rawurlencode() would eat all three. A place whose only name is written in
 * Japanese has a slug written in Japanese, and this is what makes that slug legal in an href, in
 * a Location header, and in the sitemap, all of which are ASCII-only by specification.
 *
 * A browser shows the decoded form in the address bar, so the reader sees the name and the wire
 * sees percent-encoded UTF-8.
 */
function rmt_url_escape(string $path): string {
    $out = "";
    $n = strlen($path);
    for ($i = 0; $i < $n; $i++) {
        $c = $path[$i];
        // Byte by byte on purpose: anything above ASCII is escaped and everything else,
        // including a query string a caller passed in, is left exactly as it was.
        $out .= ord($c) < 0x80 ? $c : "%" . strtoupper(bin2hex($c));
    }
    return $out;
}


/** Public asset URL with mtime cache-bust. */
function rmt_asset(string $rel): string {
    $rel = ltrim($rel, '/');
    $file = BASE_PATH . '/public/' . $rel;
    $v = is_file($file) ? (string) filemtime($file) : '1';
    return url($rel) . '?v=' . $v;
}

function redirect(string $path): never { header('Location: ' . $path); exit; }

/**
 * A 301, for a URL that has moved for good.
 *
 * Separate from redirect() because the difference matters to a crawler and is irreversible in
 * practice: a 302 keeps the old URL indexed and splits the signals between two addresses, while a
 * 301 passes them to the new one. Used for retired place slugs, where the entity is the same row
 * and only its presentation changed.
 */
function redirect_permanent(string $path): never { header('Location: ' . $path, true, 301); exit; }

/**
 * Canonical path for one saved item. Kept out of SQL so a URL is never assembled by the
 * database (`||` concatenates on Postgres and SQLite but is logical OR on MySQL), and kept here
 * rather than in the controller so it can be unit tested on its own.
 *
 * A trip or review whose slug went missing still gets a working link: both routes take the slug as
 * an optional trailing segment, so dropping it is a shorter URL, not a broken one.
 */
function rmt_saved_path(string $kind, int $id, string $slug): string {
    return match ($kind) {
        'guide'      => '/g/' . $slug,
        'blog_post'  => '/blog/' . $slug,
        'collection' => '/c/' . $slug,
        'trip'       => '/trip/' . $id . ($slug !== '' ? '/' . $slug : ''),
        'review'     => '/review/' . $id . ($slug !== '' ? '/' . $slug : ''),
        'post'       => '/post/' . $id,
        'meetup'     => '/meetup/' . $id,
        'buddy'      => '/buddy/' . $id,
        default      => '/',
    };
}

function slugify(string $s): string {
    /* Accents are folded before anything is stripped, or they are not letters at all: "Plaça de la
       Sagrada Família" became "pla-a-de-la-sagrada-fam-lia", a URL with two holes in it where two
       perfectly ordinary characters used to be. rmt_search_norm() already holds the mapping the
       search box matches on, so the address and the search agree on what a name is by
       construction. It is loaded before this in bootstrap; the guard is for the few tests that
       take helpers.php on its own. */
    $s = function_exists('rmt_search_norm') ? rmt_search_norm($s) : mb_strtolower(trim($s));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim((string)$s, '-') ?: 'item';
}

function rmt_country_slug(string $country): string {
    return slugify($country);
}

/**
 * Country hubs that moved for good to their travel buddy page (Q7, approved 2026-10-01). Each
 * /in/{slug} here answers with a 301 to /travel-buddies/{slug}; every other /in page is unchanged.
 */
const RMT_COUNTRY_MOVED = ['colombia', 'croatia', 'france', 'greece', 'iceland', 'italy', 'japan',
                           'mexico', 'morocco', 'peru', 'portugal', 'spain', 'thailand', 'vietnam'];

/** Site path (no leading slash) of a country's hub, so links never point at a redirect. */
function rmt_country_path(string $country): string {
    $slug = rmt_country_slug($country);
    return (in_array($slug, RMT_COUNTRY_MOVED, true) ? 'travel-buddies/' : 'in/') . $slug;
}

/** Canonical country name for a slug, or null. */
function rmt_country_from_slug(string $slug): ?string {
    foreach (q_all('SELECT DISTINCT country FROM destinations WHERE country IS NOT NULL AND country <> \'\'') as $r) {
        if (rmt_country_slug((string) $r['country']) === $slug) return (string) $r['country'];
    }
    return null;
}

function old(string $k, $default = '') { return $_SESSION['_old'][$k] ?? $default; }
function flash(?string $msg = null): ?string {
    if ($msg !== null) { $_SESSION['_flash'] = $msg; return null; }
    $m = $_SESSION['_flash'] ?? null; unset($_SESSION['_flash']); return $m;
}

function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }

function input(string $k, $default = ''): string { return trim((string)($_POST[$k] ?? $_GET[$k] ?? $default)); }

/**
 * The cron key a request presented. The X-Cron-Key header first (2026-10-11): a key in the query
 * string is written into every access log line the host keeps. ?key= still works so nothing that
 * calls the cron routes breaks while callers move to the header.
 */
function rmt_cron_key_given(): string {
    $h = trim((string) ($_SERVER['HTTP_X_CRON_KEY'] ?? ''));
    return $h !== '' ? $h : input('key');
}

/** Human "3 days ago" style. */
function ago(string $ts): string {
    $t = strtotime($ts); if (!$t) return '';
    $d = time() - $t;
    if ($d < 60) return 'just now';
    if ($d < 3600) return floor($d/60) . 'm ago';
    if ($d < 86400) return floor($d/3600) . 'h ago';
    if ($d < 604800) return floor($d/86400) . 'd ago';
    return date('M j, Y', $t);
}

/**
 * Absolute URL for a stored asset path.
 *
 * Images are stored root-relative ("/media/abc.jpg") so the same row works on localhost, a
 * preview, and production. og:image is the one place that must be absolute, because scrapers
 * resolve it out of context.
 */
function abs_url(?string $u): string {
    $u = (string) $u;
    /* Not the SVG. Every scraper that matters refuses one: Facebook, LinkedIn, X and iMessage all
       skip an SVG og:image and show a link with no picture at all, which is exactly what a city
       with no hero photograph was sharing as. The default is the same photograph the home page
       shares, so there is one default share image on this site rather than two, and it is a
       format every one of them renders. */
    if ($u === '') return rmt_default_og_image();
    if (preg_match('#^https?://#i', $u)) return $u;
    return url(ltrim($u, '/'));
}

/**
 * Avatar <img> src, falling back to a real placeholder icon instead of an empty string.
 *
 * An empty src attribute renders as a broken-image icon in every browser -- with zero real
 * users yet, that was the single most common "looks unfinished" thing on the site. The old
 * fallback (og-default.svg, a 1200x630 wordmark banner) isn't a fix either: cropped to a 34px
 * circle it shows an unreadable sliver of text, not a placeholder that reads as intentional.
 */
function avatar_url(?string $u): string {
    $u = (string) $u;
    if ($u === '') return url('assets/img/avatar-default.svg');
    if (preg_match('#^https?://#i', $u)) return $u;
    return url(ltrim($u, '/'));
}

/**
 * Value to pre-fill into a `type="url"` edit-form field. Some stored URLs (a destination's
 * fallback photo, copied onto a trip at creation) are relative paths -- fine in an <img src>, but
 * a relative value in a type="url" input fails the browser's native constraint validation and
 * silently blocks the whole form from submitting. Only ever show a value the user could have
 * typed here themselves; anything else is treated as unset.
 */
function editable_url_value(?string $u): string {
    return preg_match('#^https://#i', (string) $u) ? (string) $u : '';
}

/**
 * The picture a page shares with when it has nothing better of its own.
 *
 * It is named rather than repeated because a page that wants the default back, after deciding it
 * cannot use its own image, has to be able to ask for it by name instead of copying the key.
 */
function rmt_default_og_image(): string {
    return function_exists('rmt_card_available') && rmt_card_available()
        ? url('card/site/home.png') : url('assets/img/og-default.jpg');
}

/** The arrival event, shared by view() and the page cache so a cached page counts the same. */
function rmt_track_landing(string $robots): void {
    if (function_exists('rmt_track_once')
        && !str_contains($robots, 'noindex')
        && !(function_exists('is_logged_in') && is_logged_in())) {
        // The path, and only the path, so the page that recruited a member can be named later.
        rmt_track_once('landing_view', ['path' => (string) ($_SERVER['REQUEST_URI'] ?? '')]);
    }
}

/** Screens that are only a form to sign in, join or reset with. Nothing on them answers a search. */
function rmt_form_only_view(string $view): bool {
    return str_starts_with($view, 'auth/');
}

/** Render a view within the layout. */
function view(string $name, array $data = [], array $meta = []): void {
    extract($data, EXTR_SKIP);
    $__meta = array_merge([
        'title' => cfg('app_name'),
        'description' => 'RuinMyTrip: a trustworthy travel community for real trips, honest reviews, and safe meetups.',
        'canonical' => rmt_current_url(),
        /* The social preview can say something different from the page title, and on a community
           page it has to. A title is read by somebody who already searched for the city; a shared
           card is read by somebody scrolling past a friend's link, and "costs, tickets, taxes" is
           not why they would stop. Defaults to the title and the description, so every page that
           does not care is unaffected, and the SEO title experiment is untouched by design: these
           are separate fields rather than a second opinion about the same one. */
        'og_title' => null,
        'og_description' => null,
        'og_image' => rmt_default_og_image(),
        'jsonld' => null,
        // Indexable unless a page says otherwise. A page type that has not earned a place in the
        // index says 'noindex,follow': invisible to the index, still crawled for its links.
        'robots' => 'index, follow',
        'breadcrumbs' => [],
        /* A conversation is not an article. The site footer is a thirty link sitemap nearly a
           thousand pixels tall on a phone, which is right at the bottom of a city page and wrong
           directly under a two message chat, where it is most of the screen. A page can say it is
           an app surface rather than a content one and get the slim footer instead. */
        'app_shell' => false,
    ], $meta);
    /* Sign in, join and password reset are doors, not destinations (2026-10-29): /login was earning
       search impressions for a form. Kept out of the index, links still followed. */
    if (str_starts_with($name, 'auth/') && $__meta['robots'] === 'index, follow') $__meta['robots'] = 'noindex,follow';
    // A design preview (?design=v2, app/design_v2.php) is never a page of its own in search.
    if (function_exists('rmt_design_query_preview') && rmt_design_query_preview()) $__meta['robots'] = 'noindex,follow';
    /* An arrival is the first public page a signed out visitor sees, not the home page.
       It used to fire only on the marketing homepage, which was fine while that was the only door.
       It is wrong now: somebody who finds the Miami Art Week page in a search and signs up from it
       never arrived at all as far as the funnel was concerned, so the one channel we can actually
       use was the one channel we could not measure.

       Guarded three ways and it has to stay that way. Signed out, because a member opening their
       own feed is not an arrival. Indexable, because a noindex page is not a door, and it keeps
       404s, admin and the verification pages out of the count. Once per session, in rmt_track_once,
       so a visitor who reads three pages is one arrival rather than three. Crawlers are refused
       inside rmt_track itself. */
    rmt_track_landing((string) $__meta['robots']);
    /* Nima's standing rule (2026-06-23, repeated 2026-11-18): never noindex a page. If Google does not
       want a page it will not index it. The page's own verdict above still decides the landing count
       and the sitemap; the tag itself says index on every page except a member's private account
       screens (his 2026-09-13 exception). */
    $__meta['robots'] = (!empty($__meta['private']) || rmt_private_account_path()) ? 'noindex, nofollow' : 'index, follow';
    /* The one other exception, his order of 2026-12-25: sign in, join, password reset and the other
       form only screens are doors, not pages. Every content page stays indexed. */
    if (rmt_form_only_view($name) && $__meta['robots'] === 'index, follow') $__meta['robots'] = 'noindex, follow';

    $__view = BASE_PATH . '/views/' . $name . '.php';
    require BASE_PATH . '/views/layout/header.php';
    require $__view;
    require BASE_PATH . '/views/layout/footer.php';
}

/**
 * A readable excerpt: never cuts a word in half, and returns the whole thing when it already fits.
 *
 * mb_strimwidth() truncates by width, so "eleven pieces with rolls, soup and dessert" becomes
 * "...with rolls, soup and dess...". On a site whose content is people's sentences, the last word
 * of every excerpt being a fragment is a small constant reminder that nothing here was laid out
 * for reading.
 */
function excerpt(string $text, int $max = 400): string {
    $text = trim(preg_replace('/\s+/u', ' ', strip_tags($text)) ?? '');
    if ($text === '' || mb_strlen($text) <= $max) return $text;
    $cut = mb_substr($text, 0, $max);
    $sp = mb_strrpos($cut, ' ');
    if ($sp !== false && $sp > $max * 0.6) $cut = mb_substr($cut, 0, $sp);
    return rtrim($cut, " ,;:-") . "\u{2026}";
}

function age_from(string $birthdate): int {
    $b = strtotime($birthdate); if (!$b) return 0;
    return (int)floor((time() - $b) / 31557600);
}

/**
 * Is there a real verification system behind the "Verified" badge?
 *
 * No. Nothing in the codebase ever sets trips.verified / reviews.verified to 1 — only the
 * demo seed did, and that data is gone. Showing the badge would assert a trust signal the
 * product cannot currently earn, so every render site is gated on this.
 *
 * Flip to true ONLY when geo-checkin / receipt / EXIF verification actually exists and writes
 * the column. The badge markup is left in place so that work is a one-line switch.
 */
function verification_system_exists(): bool {
    // Test-only escape hatch so the editorial-exclusion guard in show_verified() below can be
    // exercised as if verification were live, instead of trivially passing because this is off.
    // Never defined outside tests/editorial_test.php; production behavior is unchanged.
    return defined('RMT_TEST_FORCE_VERIFICATION_EXISTS') ? RMT_TEST_FORCE_VERIFICATION_EXISTS : false;
}

/**
 * Show the "verified" badge only when the row is flagged AND a real system stands behind it.
 *
 * Editorial content is excluded first and unconditionally: nobody from the team necessarily
 * visited (see app/editorial.php), so no future write to a row's `verified` column can ever
 * make this true for editorial content, independent of whether verification_system_exists().
 */
function show_verified(?array $row): bool {
    if (rmt_is_editorial($row)) return false;
    return verification_system_exists() && !empty($row['verified']);
}

/** Our live QA members (a "+rmtqa" email alias, approved 2026-10-12) stay out of public lists of people. */
function rmt_not_qa_sql(string $alias = 'u'): string { return "COALESCE($alias.email, '') NOT LIKE '%+rmtqa%'"; }
function rmt_is_qa_user(int $uid): bool {
    return str_contains((string) (q_one('SELECT email FROM users WHERE id = ?', [$uid])['email'] ?? ''), '+rmtqa');
}

/** A member's own private screens (account, inbox, settings, admin): the only pages that are noindex. */
function rmt_private_account_path(?string $path = null): bool {
    $path = $path ?? (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
    if (preg_match('#^/trip/\d+/chat$#', $path)) return true;
    foreach (['/admin', '/account', '/settings', '/messages', '/notifications', '/saved', '/trust',
              '/verify-email', '/reset-password', '/logout', '/alerts', '/updates', '/hosts-locals/me',
              '/buddies/mine', '/stays', '/stay/', '/cron', '/welcome', '/join/', '/city-room'] as $pre) {
        if ($path === $pre || str_starts_with($path, rtrim($pre, '/') . '/') || ($pre !== rtrim($pre, '/') && str_starts_with($path, $pre))) return true;
    }
    return false;
}
