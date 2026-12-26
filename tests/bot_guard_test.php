<?php
/**
 * The layers that keep scripts from making accounts and mailing strangers (app/bot_guard.php,
 * 2026-12-25): hidden field, limits per connection and neighbourhood, Turnstile, and the stop on
 * confirmation email. The last block replays the December pattern, 14 signups an hour.
 */
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
$GLOBALS['config'] = ['app_env' => 'test', 'app_url' => 'https://example.test', 'app_name' => 'RuinMyTrip',
                      'db_driver' => 'sqlite', 'sqlite_path' => ':memory:'];
putenv('RESEND_API_KEY'); putenv('TURNSTILE_SITE_KEY'); putenv('TURNSTILE_SECRET_KEY');
foreach (['db', 'helpers', 'csrf', 'mail', 'tokens', 'feedback', 'ratelimit', 'bot_guard', 'auth'] as $f) require BASE_PATH . "/app/$f.php";
if (session_status() !== PHP_SESSION_ACTIVE) $_SESSION = [];
ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');

$fails = 0;
function ok(string $name, bool $cond, string $detail = ''): void {
    global $fails;
    if ($cond) { echo "  PASS  $name\n"; return; }
    $fails++; echo "  FAIL  $name" . ($detail !== '' ? "  ($detail)" : '') . "\n";
}
$pdo = db();
$pdo->exec("CREATE TABLE IF NOT EXISTS rate_limits (bucket TEXT NOT NULL, window_start INTEGER NOT NULL, hits INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (bucket, window_start))");
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT, email TEXT, role TEXT DEFAULT 'user', status TEXT DEFAULT 'active', created_at TEXT, email_verified_at TEXT)");
function from_ip(string $ip): void { $_SERVER['REMOTE_ADDR'] = $ip; $_SERVER['HTTP_CF_CONNECTING_IP'] = $ip; }
function wipe(): void { q_run('DELETE FROM rate_limits'); q_run('DELETE FROM users'); }
function signup(int $n, int $ago, bool $confirmed = false): void {
    for ($i = 0; $i < $n; $i++) q_run('INSERT INTO users (username,email,created_at,email_verified_at) VALUES (?,?,?,?)',
        ['u' . uniqid('', true), uniqid('', true) . '@example.test', date('Y-m-d H:i:s', time() - $ago), $confirmed ? date('Y-m-d H:i:s') : null]);
}

echo "\nConnections and neighbourhoods:\n";
ok('IPv4 is itself', rmt_ip_unit('203.0.113.7') === '203.0.113.7', rmt_ip_unit('203.0.113.7'));
ok('IPv4 /24', rmt_ip_subnet('203.0.113.7') === '203.0.113.0/24');
ok('IPv6 is its /64', rmt_ip_unit('2001:db8:1:2:aaaa::9') === '2001:db8:1:2::/64', rmt_ip_unit('2001:db8:1:2:aaaa::9'));
ok('IPv6 /48', rmt_ip_subnet('2001:db8:1:2:aaaa::9') === '2001:db8:1::/48');
ok('nonsense stays one bucket', rmt_ip_unit('unknown') === 'unknown');

echo "\nThe hidden field:\n";
$_POST = ['website' => 'https://x.example'];
$_SESSION['_csrf_at'] = microtime(true) - 60;
from_ip('203.0.113.1');
$b = rmt_join_blocked();
ok('filled is refused', ($b['reason'] ?? '') === 'bot');
ok('and the message does not say why', !preg_match('/bot|field|website|spam/i', (string) ($b['error'] ?? '')));
ok('an array in it is refused, not a crash', ($_POST = ['website' => ['a']]) && rmt_honeypot_tripped());
$_POST = ['website' => ''];
ok('empty is a person', rmt_join_blocked() === null);
$_SESSION['_csrf_at'] = microtime(true);
ok('sent at once is too fast', (rmt_join_blocked()['reason'] ?? '') === 'too_fast');
$_SESSION['_csrf_at'] = microtime(true) - 60;
$fields = file_get_contents(BASE_PATH . '/views/auth/_quick_join_fields.php');
ok('the shared join fields carry it, off screen and out of the tab order',
   (bool) preg_match('/class="hp-field" aria-hidden="true".*name="website".*tabindex="-1"/', $fields));

echo "\nLimits:\n";
wipe(); from_ip('198.51.100.5');
for ($i = 0; $i < 3; $i++) { ok('account ' . ($i + 1) . ' may be made', rmt_join_rate_ok()); rmt_join_rate_record(); }
ok('a fourth in the hour may not', !rmt_join_rate_ok());
from_ip('198.51.100.6'); ok('a neighbour still can', rmt_join_rate_ok());
for ($i = 0; $i < 3; $i++) rmt_join_rate_record();
from_ip('198.51.100.7'); ok('six from the neighbourhood is the end of it', !rmt_join_rate_ok());
from_ip('192.0.2.9'); ok('somebody elsewhere is not affected', rmt_join_rate_ok());
wipe(); $n = 0; while ($n < 50 && rmt_join_rate_ok()) $n++;
ok('ten presses an hour, so a mistyper is not shut out', $n === 10, (string) $n);
wipe(); for ($i = 0; $i < 6; $i++) rmt_rate_ok('register_ip_day', rmt_ip_unit(), 6, 86400);
ok('six accounts in a day is the end of the day', !rmt_join_rate_ok());

echo "\nThe stop on confirmation email:\n";
wipe(); signup(15, 600);
ok('15 unconfirmed in an hour still sends', rmt_confirm_mail_allowed());
signup(1, 600);
ok('the 16th stops it', !rmt_confirm_mail_allowed());
[$sent, $why] = send_verification_email(['id' => 1, 'email' => 'a@example.test', 'username' => 'a']);
ok('no email leaves send_verification_email', $sent === false && $why === 'paused', (string) $why);
wipe(); signup(40, 600, true);
ok('confirmed members never count', rmt_confirm_mail_allowed());
wipe(); signup(16, 3700);
ok('an hour later it sends again', rmt_confirm_mail_allowed());
wipe(); $n = 0; while ($n < 100 && rmt_confirm_mail_allowed()) $n++;
ok('repeat requests on few accounts are counted too', $n === RMT_CONFIRM_MAIL_HOUR, (string) $n);
wipe(); q_run("INSERT INTO users (username,email,role,created_at,email_verified_at) VALUES ('s','staff@example.test','admin','2026-01-01','2026-01-01')");
ok('one alert to staff', rmt_confirm_mail_alert('test') === 1);
ok('and not a second one straight after', rmt_confirm_mail_alert('test') === 0);
wipe(); $mailed = 0;
for ($h = 12; $h >= 0; $h--) for ($i = 0; $i < 14; $i++) {
    if (rmt_unconfirmed_since(3600) <= RMT_CONFIRM_MAIL_HOUR && rmt_unconfirmed_since(86400) <= RMT_CONFIRM_MAIL_DAY) $mailed++;
    signup(1, $h * 3600 + 60);
}
ok('182 signups at 14 an hour get at most 31 emails, not 182', $mailed <= RMT_CONFIRM_MAIL_DAY + 1, (string) $mailed);

echo "\nTurnstile:\n";
$_POST = [];
ok('off without keys: nothing on the page', rmt_turnstile_field('join') === '' && rmt_turnstile_ok('join'));
ok('and the policy is unchanged', !str_contains(rmt_csp_report_only('n'), 'challenges.cloudflare.com'));
putenv('TURNSTILE_SITE_KEY=site'); ok('one key alone is still off', !rmt_turnstile_enabled());
putenv('TURNSTILE_SECRET_KEY=secret');
$html = rmt_turnstile_field('join');
ok('on: the widget has the site key and never the secret', str_contains($html, 'data-sitekey="site"') && !str_contains($html, 'secret'));
ok('on: the policy allows its script and frame', substr_count(rmt_csp_report_only('n'), 'https://challenges.cloudflare.com') >= 2);
$says = static fn(?string $r) => static fn(array $f): ?string => $r;
ok('no token is refused', !rmt_turnstile_ok('join', $says('{"success":true}')));
$_POST = ['cf-turnstile-response' => 'tok'];
ok('a good token passes', rmt_turnstile_ok('join', $says('{"success":true,"action":"join"}')));
ok('a bad one does not', !rmt_turnstile_ok('join', $says('{"success":false,"error-codes":["invalid-input-response"]}')));
ok('a token from another form does not', !rmt_turnstile_ok('join', $says('{"success":true,"action":"contact"}')));
ok('Cloudflare down does not close signup', rmt_turnstile_ok('join', $says(null)));
ok('our own wrong secret does not close signup', rmt_turnstile_ok('join', $says('{"success":false,"error-codes":["invalid-input-secret"]}')));
putenv('TURNSTILE_SITE_KEY'); putenv('TURNSTILE_SECRET_KEY');

echo "\nEvery way in uses them:\n";
$ctl = file_get_contents(BASE_PATH . '/app/controllers.php'); $plan = file_get_contents(BASE_PATH . '/app/plan_first.php');
ok('/register asks before it makes an account', (bool) preg_match('/function register_submit.*?rmt_join_blocked\(\).*?rmt_register_quick/s', $ctl));
ok('a blocked post is not counted as a join attempt', (bool) preg_match("/function register_submit.*?rmt_join_blocked\(\).*?'join_submit'/s", $ctl));
ok('/plan/join does too', str_contains($plan, 'rmt_join_blocked()'));
foreach (['match_alerts' => 'rmt_alert_send_confirm', 'sailings' => 'rmt_sailing_send_confirm', 'before_you_go' => 'rmt_byg_send_confirm'] as $f => $fn)
    ok("$fn respects the stop", (bool) preg_match("/function $fn\(.*?\n.*rmt_confirm_mail_allowed/", file_get_contents(BASE_PATH . "/app/$f.php")));

echo $fails ? "\n$fails FAILED\n" : "\nall passed\n";
exit($fails ? 1 : 0);
