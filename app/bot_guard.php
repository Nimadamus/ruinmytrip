<?php
/**
 * Keeping scripts from using our forms, and our mail, against strangers (2026-12-25).
 *
 * From 2026-12-23 one script made 181 accounts with other people's email addresses. Each one had
 * us mail somebody who never asked, which is how a sending domain loses its reputation. It worked
 * slowly: never more than 14 accounts in one hour, spread over four connections. So the defense is
 * several cheap layers rather than one:
 *
 *   1. a field no person can see (rmt_honeypot_tripped, app/feedback.php);
 *   2. a form sent within seconds of the first page (rmt_form_too_fast, app/csrf.php);
 *   3. a limit per connection and per neighbourhood of connections (rmt_join_rate_ok);
 *   4. Cloudflare Turnstile, when its two keys are configured;
 *   5. a site wide stop on confirmation email, whatever got through the rest.
 *
 * Nothing here deletes an account or turns a member away.
 */
declare(strict_types=1);

/* ---- Turnstile: off until TURNSTILE_SITE_KEY and TURNSTILE_SECRET_KEY are both set ---- */

function rmt_turnstile_site_key(): string { return trim((string) getenv('TURNSTILE_SITE_KEY')); }

function rmt_turnstile_enabled(): bool {
    return rmt_turnstile_site_key() !== '' && trim((string) getenv('TURNSTILE_SECRET_KEY')) !== '';
}

/** The widget for a form, or nothing at all when it is not configured. */
function rmt_turnstile_field(string $action): string {
    if (!rmt_turnstile_enabled()) return '';
    return '<div class="cf-turnstile" data-sitekey="' . e(rmt_turnstile_site_key()) . '" data-action="' . e($action)
         . '" data-appearance="interaction-only" data-size="flexible"></div>'
         . '<noscript><p class="hint">This form needs JavaScript for a quick check that you are a person.</p></noscript>'
         . '<script async defer src="https://challenges.cloudflare.com/turnstile/v0/api.js"></script>';
}

/**
 * Did this POST pass Turnstile? True when it is not configured.
 *
 * A missing or refused token is a no. If Cloudflare itself cannot be reached the answer is yes: the
 * other layers still stand, and an outage on their side must not close our signup.
 *
 * @param ?callable $post fn(array $fields): ?string  the response body, for tests
 */
function rmt_turnstile_ok(string $action, ?callable $post = null): bool {
    if (!rmt_turnstile_enabled()) return true;
    $token = $_POST['cf-turnstile-response'] ?? '';
    if (!is_string($token) || $token === '' || strlen($token) > 2048) return false;
    $body = ($post ?? 'rmt_turnstile_post')([
        'secret' => trim((string) getenv('TURNSTILE_SECRET_KEY')), 'response' => $token, 'remoteip' => rmt_client_ip(),
    ]);
    $r = is_string($body) ? json_decode($body, true) : null;
    if (!is_array($r)) { error_log('[turnstile] no answer from siteverify; the form was let through'); return true; }
    if (empty($r['success'])) {
        $codes = (array) ($r['error-codes'] ?? []);
        // Our own misconfiguration is not the visitor's fault.
        if (array_intersect($codes, ['missing-input-secret', 'invalid-input-secret', 'internal-error'])) {
            error_log('[turnstile] ' . implode(',', array_map('strval', $codes)) . '; the form was let through');
            return true;
        }
        return false;
    }
    return !isset($r['action']) || $r['action'] === '' || $r['action'] === $action;
}

function rmt_turnstile_post(array $fields): ?string {
    $url = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    $body = http_build_query($fields);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
                                CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 5]);
        $out = curl_exec($ch);
        return is_string($out) ? $out : null;
    }
    $out = @file_get_contents($url, false, stream_context_create(['http' => [
        'method' => 'POST', 'header' => 'Content-Type: application/x-www-form-urlencoded', 'content' => $body, 'timeout' => 5]]));
    return is_string($out) ? $out : null;
}

/* ---- One question for every join form ---- */

/**
 * Why this join POST should not go through, or null when it may. The sentence is shown to whoever
 * sent it, so it never names the hidden field.
 *
 * @return ?array{reason:string,error:string}
 */
function rmt_join_blocked(): ?array {
    if (rmt_honeypot_tripped()) {
        return ['reason' => 'bot', 'error' => 'That did not go through. Please reload the page and try again.'];
    }
    if (rmt_form_too_fast()) {
        return ['reason' => 'too_fast', 'error' => 'That was very quick. Please press Create account once more.'];
    }
    if (!rmt_join_rate_ok()) {
        return ['reason' => 'rate_limit', 'error' => 'Too many tries from this connection. Try again in an hour.'];
    }
    if (!rmt_turnstile_ok('join')) {
        return ['reason' => 'bot', 'error' => 'We could not check that you are a person. Please try once more.'];
    }
    return null;
}

/* ---- The stop on confirmation email ---- */

/** Unconfirmed signups, or confirmation emails, in the last hour and the last day before sending stops. */
const RMT_CONFIRM_MAIL_HOUR = 15;
/* The December script never passed 14 an hour, so an hourly number alone would have mailed all 181. */
const RMT_CONFIRM_MAIL_DAY = 30;

/** Accounts made in the last $seconds that have not confirmed an address. */
function rmt_unconfirmed_since(int $seconds, ?int $now = null): int {
    return (int) (q_one("SELECT COUNT(*) c FROM users WHERE role = 'user' AND email_verified_at IS NULL AND created_at >= ?",
                        [date('Y-m-d H:i:s', ($now ?? time()) - $seconds)])['c'] ?? 0);
}

/**
 * May one more confirmation email go out? Asked before every email to an address nobody has proved
 * they own: signup, "send it again", and the confirm step of the email alerts.
 *
 * When the answer is no the account or alert still exists and the person can ask for the email
 * again later. Sending resumes by itself once the flood is an hour (or a day) old.
 */
function rmt_confirm_mail_allowed(?int $now = null): bool {
    try {
        $hour = rmt_unconfirmed_since(3600, $now);
        $day = rmt_unconfirmed_since(86400, $now);
        $why = $hour > RMT_CONFIRM_MAIL_HOUR ? $hour . ' unconfirmed signups in the last hour'
             : ($day > RMT_CONFIRM_MAIL_DAY ? $day . ' unconfirmed signups in the last 24 hours' : '');
        if ($why === '' && !rmt_rate_ok('confirm_mail_hour', 'site', RMT_CONFIRM_MAIL_HOUR, 3600)) {
            $why = 'more than ' . RMT_CONFIRM_MAIL_HOUR . ' confirmation emails this hour';
        }
        if ($why === '' && !rmt_rate_ok('confirm_mail_day', 'site', RMT_CONFIRM_MAIL_DAY, 86400)) {
            $why = 'more than ' . RMT_CONFIRM_MAIL_DAY . ' confirmation emails today';
        }
    } catch (\Throwable $e) {
        error_log('[confirm_mail] check failed: ' . $e->getMessage());
        return true;
    }
    if ($why === '') return true;
    error_log('[confirm_mail] PAUSED: ' . $why);
    rmt_confirm_mail_alert($why);
    return false;
}

/** Tell staff, at most once in six hours. Their addresses are confirmed ones, read from the database. */
function rmt_confirm_mail_alert(string $why): int {
    $n = 0;
    try {
        if (!rmt_rate_ok('confirm_mail_alert', 'site', 1, 21600)) return 0;
        $staff = q_all("SELECT email FROM users WHERE role IN ('admin','mod') AND status='active'
                         AND email_verified_at IS NOT NULL AND email LIKE '%@%'");
        $line = 'Confirmation email is paused on RuinMyTrip: ' . $why . '. Signups still work. Sending starts again by itself when the flood stops.';
        foreach ($staff as $s) {
            rmt_mail_send((string) $s['email'], 'RuinMyTrip: signup flood, confirmation email paused',
                rmt_mail_layout('Confirmation email is paused', '<p>' . e($line) . '</p>'), $line);
            $n++;
        }
    } catch (\Throwable $e) { error_log('[confirm_mail] alert failed: ' . $e->getMessage()); }
    return $n;
}
