<?php
declare(strict_types=1);

function current_user(): ?array {
    static $cached = false, $user = null;
    if ($cached) return $user;
    $cached = true;
    $id = $_SESSION['uid'] ?? null;
    if (!$id) return $user = null;
    // Every other status-sensitive check in the app (follow, founding-traveler badge, password
    // reset, sitemap) already gates on status='active' -- but this one, the single function every
    // authenticated action goes through, did not. Suspending or removing a user had zero effect on
    // a session they already held: they kept full access until they happened to log out.
    $user = q_one("SELECT u.*, p.display_name, p.avatar_url, p.bio, p.home_city, p.credibility_score
                   FROM users u LEFT JOIN profiles p ON p.user_id = u.id WHERE u.id = ? AND u.status = 'active'", [$id]);
    return $user;
}

function is_logged_in(): bool { return current_user() !== null; }

/**
 * Href for a report link.
 *
 * GET /report always requires an account and sends a signed-out visitor to
 * /login. Public pages must link at that login URL, with the same return
 * path, so the link is not a redirect. Signed-in visitors still go to
 * /report, and report_form() still refuses a signed-out request.
 */
function rmt_report_href(string $query = ''): string {
    $query = ltrim($query, '?');
    $path = '/report' . ($query !== '' ? '?' . $query : '');
    if (is_logged_in()) {
        return url(ltrim($path, '/'));
    }
    return url('login?return=' . rawurlencode($path));
}

function require_login(): void {
    if (!is_logged_in()) {
        // A logged-out visit to any protected route (a notification link, a deep link, a bookmark)
        // always dropped the user on /feed after signing in, discarding wherever they were actually
        // headed -- most noticeable on mobile, where re-finding a specific page by hand is worse.
        //
        // POST-only action endpoints (comment, react, follow, report, meetup RSVP) have no GET
        // route at all -- capturing their own REQUEST_URI as the return target sent a freshly
        // logged-in user to a dead 404 instead of back to the page they were actually on
        // (confirmed live: a session expiring mid comment-submit redirected to /login?return=
        // %2Fcomment, and GET /comment is a 404). Those forms already carry their own `return`
        // field pointing at that real page for their own post-success redirect; prefer it here.
        $return = (string) (input('return') ?: ($_SERVER['REQUEST_URI'] ?? '/'));
        // Which door. Every protected route sent everybody to "Welcome back / Sign in to your
        // RuinMyTrip account", including a stranger who had just typed the thing that ruined their
        // trip into the box on the homepage: their sentence vanished and they were asked to sign
        // in to an account they have never had. That is the wrong door for the only visitors this
        // site is short of. A route somebody reaches by trying to CONTRIBUTE opens on Join, which
        // carries the same return target and links Sign in for the members who do have an account;
        // a notification link or a bookmark still opens on Sign in, because that is a member.
        if (rmt_return_is_join_intent($return)) {
            flash('Make an account and we will take you straight back.');
            redirect('/register?return=' . urlencode($return));
        }
        flash('Please sign in to continue.');
        redirect('/login?return=' . urlencode($return));
    }
}

/**
 * Only ever redirect back to a same-site relative path. Without this, `return` becomes an open
 * redirect: /login?return=https://evil.example would send a freshly-authenticated user straight
 * to an attacker's page right after they typed their password.
 *
 * Action forms (comment, react, follow, report, meetup RSVP) build their `return` field with
 * url(), which always returns a same-origin ABSOLUTE URL, not a bare path -- confirmed live: one
 * of those return values reached this function as "https://ruinmytrip.com/trip/22/...", which
 * the checks below correctly reject on their own (it contains "://"), so it fell back to /feed
 * instead of the trip page. Strip a same-origin prefix down to a plain path first so those
 * values validate normally; anything that ISN'T our own origin is untouched by the strip and
 * still gets rejected by the checks that follow.
 */
function rmt_safe_return_path(string $path): string {
    $appUrl = rtrim((string) cfg('app_url'), '/');
    if ($appUrl !== '') {
        if ($path === $appUrl) $path = '/';
        elseif (str_starts_with($path, $appUrl . '/')) $path = substr($path, strlen($appUrl));
    }
    if (!rmt_return_path_ok($path)) return '/feed';
    return $path;
}

/**
 * Is this a same-origin path a Location header can carry without leaving the site?
 *
 * Beyond absolute and protocol-relative URLs, browsers rewrite a backslash to a forward slash and
 * silently drop tabs and newlines anywhere in a URL, so "/\evil.example" and "/<TAB>/evil.example"
 * both arrive as "//evil.example": somebody else's host, reached through our link.
 */
function rmt_return_path_ok(string $path): bool {
    return $path !== '' && $path[0] === '/' && !str_starts_with($path, '//') && !str_contains($path, '://')
        && !preg_match('/[\\\\\x00-\x1F\x7F]/', $path);
}

/**
 * Where a POST-only action endpoint sends the browser when it is done.
 *
 * Every one of these forms carries its own `return` field naming the page the button was pressed
 * on, and every one of them used to be followed verbatim. That is an open redirect: a link to
 * ruinmytrip.com/... that lands the visitor on somebody else's site, wearing our domain in the
 * link they clicked. It is the standard way a phishing page borrows a trusted host.
 *
 * The value is normalised through rmt_safe_return_path(), which strips our own origin and rejects
 * anything that is not a same-origin path, so a hostile value ends up somewhere harmless on this
 * site instead of off it. An absent value falls back to $fallback rather than to /feed, so an
 * endpoint that knows where the user was can say so.
 */
function rmt_return_to(string $fallback = '/'): string {
    $posted = trim((string) input('return'));
    return $posted === '' ? $fallback : rmt_safe_return_path($posted);
}

function require_role(string ...$roles): void {
    $u = current_user();
    if (!$u || !in_array($u['role'], $roles, true)) { forbidden('You are not authorized to view this page.'); }
}

function attempt_login(string $email, string $password): bool {
    $u = q_one('SELECT * FROM users WHERE email = ?', [strtolower($email)]);
    if (!$u || $u['status'] === 'suspended') {
        // Spend roughly the same time as a real verify so response timing doesn't reveal
        // whether the address exists.
        password_verify($password, '$2y$10$.TVLLE5WC34GSFSW9bRMhOatS3vShRWfsTR9wnBl9O9I9rbXeStbG');
        return false;
    }
    if (!password_verify($password, $u['password_hash'])) return false;
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    return true;
}

/**
 * Is this account's email confirmed?
 *
 * Accounts created BEFORE email verification existed have email_verified_at = NULL but must not
 * be locked out — they are grandfathered by created_at. Only accounts created from the cutover
 * onward are held to verification.
 */
const RMT_VERIFY_ENFORCED_FROM = '2026-07-17 12:00:00';

function email_is_verified(?array $u): bool {
    if (!$u) return false;
    if (!empty($u['email_verified_at'])) return true;
    return strtotime((string)($u['created_at'] ?? '')) < strtotime(RMT_VERIFY_ENFORCED_FROM);
}

/**
 * Gate for actions that publish content. Reading is never gated — an unverified account can
 * browse, it just cannot post until it confirms an address we can actually reach.
 */
function require_verified_email(): void {
    require_login();
    if (!email_is_verified(current_user())) {
        flash('Confirm your email address before posting. Check your inbox for the link.');
        redirect('/verify-email');
    }
}

/** Issue a verification token and email it. Returns [ok, detail]; never throws. */
function send_verification_email(array $u): array {
    try {
        // A flood of unconfirmed signups stops all confirmation email (app/bot_guard.php).
        if (function_exists('rmt_confirm_mail_allowed') && !rmt_confirm_mail_allowed()) return [false, 'paused'];
        $raw = rmt_token_issue((int)$u['id'], 'verify');
        $link = rtrim(cfg('app_url'), '/') . '/verify-email?token=' . $raw;
        return rmt_mail_verification((string)$u['email'], (string)$u['username'], $link);
    } catch (Throwable $e) {
        return [false, 'token/mail error: ' . $e->getMessage()];
    }
}

/** Issue a reset token and email it. Returns [ok, detail]; never throws. */
function send_password_reset_email(array $u): array {
    try {
        $raw = rmt_token_issue((int)$u['id'], 'reset');
        $link = rtrim(cfg('app_url'), '/') . '/reset-password?token=' . $raw;
        return rmt_mail_password_reset((string)$u['email'], (string)$u['username'], $link);
    } catch (Throwable $e) {
        return [false, 'token/mail error: ' . $e->getMessage()];
    }
}

function register_user(string $username, string $email, string $password, string $birthdate,
                       bool $ageConfirmed = false, bool $sendMail = true): array {
    $errors = [];
    $username = trim($username); $email = strtolower(trim($email)); $birthdate = trim($birthdate);
    if (!preg_match('/^[a-zA-Z0-9_]{3,24}$/', $username)) $errors[] = 'Username must be 3 to 24 letters, numbers, or underscores.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
    if (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters.';
    // A date of birth when one is given; otherwise the 16+ confirmation (app/quick_join.php).
    if ($birthdate !== '' ? age_from($birthdate) < 16 : !$ageConfirmed) $errors[] = 'You must be at least 16 to join RuinMyTrip.';
    // Usernames are public, so saying one is taken leaks nothing. Whether an EMAIL has an account
    // is private: the answer for a registered address must read exactly like a fresh signup (see
    // rmt_register_existing()), so it is only looked at once everything else has passed.
    if (!$errors && q_one('SELECT id FROM users WHERE username = ?', [$username])) $errors[] = 'That username is taken.';
    if ($errors) return ['ok' => false, 'errors' => $errors];
    if (q_one('SELECT id FROM users WHERE email = ?', [$email])) return rmt_register_existing($email, $password, $sendMail);

    $hash = password_hash($password, PASSWORD_BCRYPT);
    // The two uniqueness checks above are check-then-act: two near-simultaneous submissions (a
    // double-click on a slow connection, or two tabs) for the same email/username can both pass
    // them before either INSERT lands. The UNIQUE constraints on users.username/email stop the
    // duplicate row, but without this catch the loser got an uncaught PDOException (500 page)
    // instead of the same friendly "already taken" message the pre-check gives everyone else.
    try {
        $id = q_run('INSERT INTO users (username, email, password_hash, role, birthdate, status, created_at)
                     VALUES (?,?,?,?,?,?,?)',
                    [$username, $email, $hash, 'user', $birthdate !== '' ? $birthdate : null, 'active', date('Y-m-d H:i:s')]);
    } catch (\PDOException $e) {
        if ($e->getCode() !== '23505' && $e->getCode() !== '23000') throw $e;
        if (q_one('SELECT id FROM users WHERE username = ?', [$username])) return ['ok' => false, 'errors' => ['That username is taken.']];
        if (q_one('SELECT id FROM users WHERE email = ?', [$email])) return rmt_register_existing($email, '', $sendMail);
        return ['ok' => false, 'errors' => ['That did not go through. Try again.']];
    }
    q_run('INSERT INTO profiles (user_id, display_name, credibility_score) VALUES (?,?,0)', [$id, $username]);
    if (function_exists('rmt_invite_attach')) rmt_invite_attach((int) $id);
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$id;

    // Send the confirmation link. A mail failure must NOT fail the signup — the account exists
    // and the user can request a fresh link from /verify-email.
    if (!$sendMail) return ['ok' => true, 'id' => (int)$id, 'mail_ok' => true, 'mail_detail' => 'not needed'];
    $mail = send_verification_email(['id' => (int)$id, 'email' => $email, 'username' => $username]);
    return ['ok' => true, 'id' => (int)$id, 'mail_ok' => $mail[0], 'mail_detail' => $mail[1]];
}

/** What a registration for an address that has an account says to the person who submitted it. */
const RMT_REGISTER_EXISTING_MSG = 'Check your email. We sent a message to that address with the next step.';

/**
 * A signup for an address that already has an account.
 *
 * Account enumeration: the old "that email is taken" style answer told anyone with a list of addresses
 * which of them are members, and for a travel and meetup product membership itself is private.
 * So the submitter is told only to check their inbox, and the inbox owner is told what happened
 * and how to get in (sign in, or reset the password). The owner is mailed at most twice a day per
 * address, so the form cannot be used to flood somebody. The password is still hashed so the
 * request costs the same CPU as a real signup, and the session id is still rotated so the
 * response carries the same cookie a real signup does. Nobody is signed in.
 *
 * @return array{ok:false, exists:true, errors:list<string>}
 */
function rmt_register_existing(string $email, string $password, bool $sendMail = true): array {
    password_hash($password !== '' ? $password : 'x', PASSWORD_BCRYPT);
    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
    if ($sendMail) {
        $u = q_one('SELECT id, username, email, status FROM users WHERE email = ?', [strtolower(trim($email))]);
        $allowed = !function_exists('rmt_rate_ok') || rmt_rate_ok('exists_notice', strtolower(trim($email)), 2, 86400);
        if ($u && ($u['status'] ?? '') !== 'suspended' && $allowed && function_exists('rmt_mail_account_exists')) {
            $base = rtrim((string) cfg('app_url'), '/');
            try { rmt_mail_account_exists((string) $u['email'], (string) $u['username'], $base . '/login', $base . '/forgot-password'); }
            catch (Throwable $e) { error_log('[register] exists notice: ' . $e->getMessage()); }
        }
    }
    return ['ok' => false, 'exists' => true, 'errors' => [RMT_REGISTER_EXISTING_MSG]];
}

/**
 * Hold an auth response until a fixed amount of time has passed since $start, plus a little jitter.
 *
 * Signup and password reset send an email only when the address is (or is not) registered, and a
 * call to the mail provider takes long enough to see from outside. Padding both answers to the
 * same floor hides it. Skipped in the test environment so the suites stay fast.
 */
function rmt_auth_time_floor(float $start, float $floor = 1.0): void {
    if ((string) cfg('app_env') === 'test' || getenv('RMT_AUTH_FLOOR') === '0') return;
    $until = $start + $floor + random_int(0, 150) / 1000;
    $wait = $until - microtime(true);
    if ($wait > 0) usleep((int) ($wait * 1000000));
}

function logout(): void { $_SESSION = []; session_destroy(); }

function can_host_meetups(?array $u): bool {
    return $u && !empty($u['birthdate']) && age_from($u['birthdate']) >= 18;
}

/**
 * What the visitor was on their way to do, said back to them on the join form.
 *
 * A signup form that says "build your traveler profile" is asking a stranger to want something
 * abstract. Somebody who clicked join from Lisbon's travelers page wants one concrete thing, and
 * the form should say that thing: it is the difference between a generic pitch and finishing the
 * sentence they started.
 *
 * Returns null when the destination is not one of the paths that carries an obvious intent, in
 * which case the page keeps its general pitch.
 */
/**
 * Is this somewhere a person goes to GIVE the site something, rather than to read their own mail?
 *
 * The list is deliberately the contribution routes only. Getting it wrong in the generous direction
 * costs a member one extra click through "Already have an account? Sign in"; getting it wrong in
 * the other direction costs the site the signup entirely, which is the whole reason this exists.
 */
function rmt_return_is_join_intent(string $return): bool {
    $path = (string) (parse_url($return, PHP_URL_PATH) ?: '');
    if ($path === '') return false;
    $exact = ['/review/new', '/trip/new', '/going', '/contribute', '/matches', '/talk', '/meetups', '/map', '/map/save'];
    if (in_array($path, $exact, true)) return true;
    return (bool) preg_match('#^/d/[a-z0-9\-]+/(travelers|going)$#', $path)
        || str_starts_with($path, '/meetup/') || str_starts_with($path, '/buddies') || str_starts_with($path, '/buddy/');
}

function rmt_join_intent_line(string $return): ?string {
    if ($return === '') return null;
    $path = (string) (parse_url($return, PHP_URL_PATH) ?: '');
    if ($path === '/map') return 'Join to keep your travel map on your profile, and meet travelers going where you are going next.';
    if (preg_match('#^/d/([a-z0-9\-]+)/travelers$#', $path, $m)) {
        $d = q_one('SELECT name FROM destinations WHERE slug = ?', [$m[1]]);
        if ($d) return 'Join and see who else is going to ' . $d['name'] . ', post your own dates, and meet them there.';
    }
    /* The campaign path, and until now the one this function had nothing to say about. Somebody
       clicks "Post your Munich dates", the whole link is preserved, and they arrive at a signup page
       that does not mention Munich or the dates they just chose. The city and the dates are already
       in the return address, so the page can say what it is for. */
    if ($path === '/trip/new') {
        parse_str((string) (parse_url($return, PHP_URL_QUERY) ?: ''), $q);
        $did  = (int) ($q['destination_id'] ?? 0);
        $from = (string) ($q['date_from'] ?? '');
        $to   = (string) ($q['date_to'] ?? '');
        $d = $did > 0 ? q_one('SELECT name FROM destinations WHERE id = ?', [$did]) : null;
        if ($d && $from !== '' && $to !== '' && strtotime($from) && strtotime($to)) {
            return 'Join and post your ' . $d['name'] . ' dates, '
                 . date('j F', (int) strtotime($from)) . ' to ' . date('j F', (int) strtotime($to))
                 . '. They are already filled in, and you will see which travelers overlap them.';
        }
        if ($d) return 'Join and post your ' . $d['name'] . ' dates. You will see which travelers overlap them.';
        return 'Join and post your dates. Travelers whose trips overlap yours will see them.';
    }
    if ($path === '/going')    return 'Join and post your dates. Travelers whose trips overlap yours will see them.';
    if ($path === '/matches')  return 'Join to see which travelers have dates that overlap yours.';
    if ($path === '/meetups' || str_starts_with($path, '/meetup/')) {
        return 'Join to RSVP. Meetups are public, 18+, and you can leave any time.';
    }
    if ($path === '/buddies/new') {
        parse_str((string) (parse_url($return, PHP_URL_QUERY) ?: ''), $q);
        $line  = mb_substr(trim((string) ($q['line'] ?? '')), 0, 60);
        $where = mb_substr(trim((string) ($q['where'] ?? '')), 0, 60);
        if ($line !== '')  return 'Join free at 16. Posting your ' . $line . ' sailing is 18+, and nobody can message you until you accept them.';
        if ($where !== '') return 'Join free at 16. Posting your ' . $where . ' trip is 18+, and nobody can message you until you accept them.';
    }
    if (str_starts_with($path, '/buddies') || str_starts_with($path, '/buddy/')) {
        return 'Join free at 16 to find a travel buddy. Posting a trip is 18+, and nobody can message you until you accept them.';
    }
    if ($path === '/talk')     return 'Join and ask the travelers who have actually been.';
    // A question typed into a place page, carried here in the return address. Search traffic lands
    // on those pages, so this is the commonest thing a stranger has written by the time they are
    // asked to make an account, and showing it back is the whole reason they finish.
    if (preg_match('#^/p/[a-z0-9\-]+$#', $path)) {
        parse_str((string) (parse_url($return, PHP_URL_QUERY) ?: ''), $q);
        $ask = trim((string) ($q['ask'] ?? ''));
        if ($ask !== '') {
            return 'Your question is saved: "' . mb_strimwidth($ask, 0, 140, '...')
                 . '" Make an account and travelers who have been there can answer it.';
        }
        return null;
    }
    if ($path === '/review/new' || $path === '/contribute') {
        parse_str((string) (parse_url($return, PHP_URL_QUERY) ?: ''), $q);
        $line = trim((string) ($q['ruined'] ?? ''));
        if ($line !== '') {
            return 'Your line is saved: "' . mb_strimwidth($line, 0, 140, '...')
                 . '" Make an account and it becomes your first review.';
        }
        return 'Join and your review is published under your name, next to the people who were there.';
    }
    return null;
}
