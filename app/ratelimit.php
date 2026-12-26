<?php
declare(strict_types=1);

/**
 * Fixed-window rate limiting, backed by the DB so it holds across container restarts and
 * multiple instances (an in-process counter would reset on every deploy and is useless on
 * a horizontally-scaled tier).
 *
 * Buckets are "<action>:<identifier>" where identifier is an IP or an email — never a raw
 * password or token. Windows are aligned to the clock, so a caller gets at most N hits per
 * window rather than a sliding average. Good enough to stop credential stuffing and mail
 * bombing; not a substitute for a WAF.
 */

/** Client IP, honouring Render's proxy header but never trusting it blindly for auth. */
function rmt_client_ip(): string {
    /* Cloudflare sits in front of the site and sets CF-Connecting-IP itself (2026-10-11). The first
       X-Forwarded-For entry is whatever the client chose to send, so a rate limit keyed on it could
       be dodged by sending a new fake address with every request. */
    $cf = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '';
    if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP)) return $cf;
    $fwd = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    if ($fwd !== '') {
        $first = trim(explode(',', $fwd)[0]);
        if (filter_var($first, FILTER_VALIDATE_IP)) return $first;
    }
    $ra = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return filter_var($ra, FILTER_VALIDATE_IP) ? $ra : '0.0.0.0';
}

/**
 * Record a hit and report whether the caller is now over the limit.
 * Returns true when the request should be ALLOWED, false when it should be blocked.
 */
function rmt_rate_ok(string $action, string $identifier, int $limit, int $windowSeconds): bool {
    $bucket = $action . ':' . strtolower(trim($identifier));
    $windowStart = intdiv(time(), $windowSeconds) * $windowSeconds;
    $driver = $GLOBALS['config']['db_driver'];

    if ($driver === 'pgsql') {
        $sql = 'INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?,?,1)
                ON CONFLICT (bucket, window_start) DO UPDATE SET hits = rate_limits.hits + 1';
    } elseif ($driver === 'mysql') {
        $sql = 'INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?,?,1)
                ON DUPLICATE KEY UPDATE hits = hits + 1';
    } else {
        $sql = 'INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?,?,1)
                ON CONFLICT(bucket, window_start) DO UPDATE SET hits = hits + 1';
    }
    db()->prepare($sql)->execute([$bucket, $windowStart]);

    $row = q_one('SELECT hits FROM rate_limits WHERE bucket = ? AND window_start = ?', [$bucket, $windowStart]);
    $hits = (int) ($row['hits'] ?? 0);

    // Opportunistic cleanup: drop windows older than a day. Cheap, and keeps the table from
    // growing without bound on a site with no cron.
    if (random_int(1, 50) === 1) {
        db()->prepare('DELETE FROM rate_limits WHERE window_start < ?')->execute([time() - 86400]);
    }
    return $hits <= $limit;
}

/** How long until the current window rolls over (for user-facing messages). */
function rmt_rate_retry_after(int $windowSeconds): int {
    $windowStart = intdiv(time(), $windowSeconds) * $windowSeconds;
    return max(1, ($windowStart + $windowSeconds) - time());
}

/** A connection as one identifier: an IPv4 address, or the /64 a home or phone is given in IPv6. */
function rmt_ip_unit(?string $ip = null): string { return rmt_ip_prefix($ip ?? rmt_client_ip(), 32, 64); }

/** Its neighbourhood: the IPv4 /24 or IPv6 /48, which is what one hosting customer usually holds. */
function rmt_ip_subnet(?string $ip = null): string { return rmt_ip_prefix($ip ?? rmt_client_ip(), 24, 48); }

function rmt_ip_prefix(string $ip, int $v4bits, int $v6bits): string {
    $bin = @inet_pton($ip);
    if ($bin === false) return $ip;
    $bits = strlen($bin) === 4 ? $v4bits : $v6bits;
    $keep = intdiv($bits, 8);
    $out = inet_ntop(substr($bin, 0, $keep) . str_repeat("\0", strlen($bin) - $keep));
    return $bits === strlen($bin) * 8 ? (string) $out : $out . '/' . $bits;
}

/** How often a bucket was hit in the current window, without adding a hit. */
function rmt_rate_hits(string $action, string $identifier, int $windowSeconds): int {
    $windowStart = intdiv(time(), $windowSeconds) * $windowSeconds;
    $row = q_one('SELECT hits FROM rate_limits WHERE bucket = ? AND window_start = ?', [$action . ':' . strtolower(trim($identifier)), $windowStart]);
    return (int) ($row['hits'] ?? 0);
}

/** Accounts made: per connection an hour and a day, per neighbourhood an hour. Then presses an hour. */
const RMT_JOIN_IP_HOUR = 3;
const RMT_JOIN_IP_DAY = 6;
const RMT_JOIN_NET_HOUR = 6;
const RMT_JOIN_TRIES_IP = 10;
const RMT_JOIN_TRIES_NET = 30;

/**
 * The join limit: three accounts an hour from one connection, counting accounts actually made.
 *
 * It used to count every press of Create account, so a traveler who mistyped an email and then a
 * password twice was shut out for the hour and told "Too many accounts created" with none made
 * (reproduced in the member journey check, 2026-10-11). Phones on one carrier often share an
 * address, which made that worse. Presses are still capped, at a level a person does not reach, so
 * a script cannot hammer the form either. Tightened 2026-12-25 from five an hour with no daily or
 * subnet limit, which four connections used to make 181 accounts (app/bot_guard.php).
 */
function rmt_join_rate_ok(): bool {
    $ip = rmt_ip_unit(); $net = rmt_ip_subnet();
    $ipOk = rmt_rate_ok('register_try', $ip, RMT_JOIN_TRIES_IP, 3600);
    $netOk = rmt_rate_ok('register_try_net', $net, RMT_JOIN_TRIES_NET, 3600);
    return $ipOk && $netOk
        && rmt_rate_hits('register_ip', $ip, 3600) < RMT_JOIN_IP_HOUR
        && rmt_rate_hits('register_ip_day', $ip, 86400) < RMT_JOIN_IP_DAY
        && rmt_rate_hits('register_net', $net, 3600) < RMT_JOIN_NET_HOUR;
}

/** Count one account made from this connection toward rmt_join_rate_ok(). */
function rmt_join_rate_record(): void {
    rmt_rate_ok('register_ip', rmt_ip_unit(), RMT_JOIN_IP_HOUR, 3600);
    rmt_rate_ok('register_ip_day', rmt_ip_unit(), RMT_JOIN_IP_DAY, 86400);
    rmt_rate_ok('register_net', rmt_ip_subnet(), RMT_JOIN_NET_HOUR, 3600);
}
