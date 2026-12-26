<?php
declare(strict_types=1);

// Maintenance scripts define it themselves before requiring this file; defining it twice printed
// a PHP warning into every deploy log (two per deploy, from the entrypoint's scripts).
if (!defined('BASE_PATH')) define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/loadconfig.php';
$config = rmt_load_config();
$GLOBALS['config'] = $config;
require BASE_PATH . '/app/errors.php';

require BASE_PATH . '/app/db.php';
require BASE_PATH . '/app/helpers.php';
require BASE_PATH . '/app/csrf.php';
require BASE_PATH . '/app/page_cache.php';
require BASE_PATH . '/app/place_v2.php';
require BASE_PATH . '/app/design_v2.php';
rmt_design_init();
require BASE_PATH . '/app/idempotency.php';
require BASE_PATH . '/app/mail.php';
require BASE_PATH . '/app/tokens.php';
require BASE_PATH . '/app/ratelimit.php';
require BASE_PATH . '/app/bot_guard.php';
require BASE_PATH . '/app/auth.php';
require BASE_PATH . '/app/quick_join.php';
require BASE_PATH . '/app/reviews.php';
require BASE_PATH . '/app/review_aspects.php';
require BASE_PATH . '/app/editorial.php';
require BASE_PATH . '/app/city_scams.php';
require BASE_PATH . '/app/partners.php';
require BASE_PATH . '/app/editorial_blog.php';
require BASE_PATH . '/app/places.php';
require BASE_PATH . '/app/place_data.php';
require BASE_PATH . '/app/indexability.php';
require BASE_PATH . '/app/neighborhoods.php';
require BASE_PATH . '/app/sitemap.php';
require BASE_PATH . '/app/tourist_tax.php';
require BASE_PATH . '/app/tax_embed.php';
require BASE_PATH . '/app/embeds.php';
require BASE_PATH . '/app/llms.php';
require BASE_PATH . '/app/tax_study.php';
require BASE_PATH . '/app/similar_places.php';
require BASE_PATH . '/app/editorial_links.php';
require BASE_PATH . '/app/destination_modules.php';
require BASE_PATH . '/app/contribution_events.php';
require BASE_PATH . '/app/growth_funnel.php';
require BASE_PATH . '/app/moderation.php';
require BASE_PATH . '/app/feedback.php';
require BASE_PATH . '/app/admin_places.php';
require BASE_PATH . '/app/destination_new.php';
require BASE_PATH . '/app/meetups.php';
require BASE_PATH . '/app/vibe.php';
require BASE_PATH . '/app/buddies.php';
require BASE_PATH . '/app/checkins.php';
require BASE_PATH . '/app/trust_reviews.php';
require BASE_PATH . '/app/hubs.php';
require BASE_PATH . '/app/buddy_examples.php';
require BASE_PATH . '/app/buddy_landing.php';
require BASE_PATH . '/app/plans.php';
require BASE_PATH . '/app/going.php';
require BASE_PATH . '/app/feed_scope.php';
require BASE_PATH . '/app/travelers_hub.php';
require BASE_PATH . '/app/occasions.php';
require BASE_PATH . '/app/city_watch.php';
require BASE_PATH . '/app/locals.php';
require BASE_PATH . '/app/onboarding_pending.php';
require BASE_PATH . '/app/plan_first.php';
require BASE_PATH . '/app/review_drafts.php';
require BASE_PATH . '/app/match_alerts.php';
require BASE_PATH . '/app/sailings.php';
require BASE_PATH . '/app/sailing_chat.php';
require BASE_PATH . '/app/cruise_plan.php';
require BASE_PATH . '/app/cruise_tips.php';
require BASE_PATH . '/app/cruise_fees.php';
require BASE_PATH . '/app/fees_index.php';
require BASE_PATH . '/app/affiliate_slots.php';
require BASE_PATH . '/app/claim_checker.php';
require BASE_PATH . '/app/before_you_go.php';
require BASE_PATH . '/app/before_you_book.php';
require BASE_PATH . '/app/trip_checklist.php';
require BASE_PATH . '/app/going_cards.php';
require BASE_PATH . '/app/recognitions.php';
require BASE_PATH . '/app/growth_scorecard.php';
require BASE_PATH . '/app/kpi.php';
require BASE_PATH . '/app/proof.php';
require BASE_PATH . '/app/acquire_board.php';
require BASE_PATH . '/app/members_report.php';
require BASE_PATH . '/app/live_activity.php';
require BASE_PATH . '/app/social_landing.php';
require BASE_PATH . '/app/communities.php';
require BASE_PATH . '/app/matching.php';
require BASE_PATH . '/app/feed_home.php';
require BASE_PATH . '/app/photos.php';
require BASE_PATH . '/app/discovery.php';
require BASE_PATH . '/app/lifecycle.php';
require BASE_PATH . '/app/activities.php';
require BASE_PATH . '/app/trip_members.php';
require BASE_PATH . '/app/trip_group.php';
require BASE_PATH . '/app/traveler_stories.php';
require BASE_PATH . '/app/phase1.php';
require BASE_PATH . '/app/trap_alerts.php';
require BASE_PATH . '/app/trust.php';
require BASE_PATH . '/app/place_import.php';
require BASE_PATH . '/app/place_provider_osm.php';
require BASE_PATH . '/app/osm_hours.php';
require BASE_PATH . '/app/places_cron.php';
require BASE_PATH . '/app/posts.php';
require BASE_PATH . '/app/content_quality.php';
require BASE_PATH . '/app/polls.php';
require BASE_PATH . '/app/cards.php';
require BASE_PATH . '/app/invites.php';
require BASE_PATH . '/app/digest.php';
require BASE_PATH . '/app/notify_email.php';
require BASE_PATH . '/app/visits.php';
require BASE_PATH . '/app/profiles.php';
require BASE_PATH . '/app/tags.php';
require BASE_PATH . '/app/mentions.php';
require BASE_PATH . '/app/messages.php';
require BASE_PATH . '/app/trip_chat.php';
require BASE_PATH . '/app/hosts_locals.php';
require BASE_PATH . '/app/stays.php';
require BASE_PATH . '/app/safety_signals.php';
require BASE_PATH . '/app/connects.php';
require BASE_PATH . '/app/visitor_questions.php';
require BASE_PATH . '/app/traffic_shape.php';
require BASE_PATH . '/app/acquisition.php';
require BASE_PATH . '/app/push.php';
require BASE_PATH . '/app/storage.php';
require BASE_PATH . '/app/search_suggest.php';
require BASE_PATH . '/app/seo.php';
require BASE_PATH . '/app/session.php';
require BASE_PATH . '/app/travel_map.php';
require BASE_PATH . '/app/age_gate.php';
require BASE_PATH . '/app/account_delete.php';

// Auto-migrate + seed on local SQLite so the site runs out of the box (before any session read).
// CLI tools that build their own database define RMT_NO_AUTOSEED first: they must not have a
// demo-seeded DB conjured underneath them just because the default file was absent.
if (!defined('RMT_NO_AUTOSEED') && $config['db_driver'] === 'sqlite' && !file_exists($config['sqlite_path'])) {
    require BASE_PATH . '/app/migrator.php';
    require BASE_PATH . '/database/seed.php';
    rmt_migrate_and_seed(db());
}

// DB-backed sessions: logins survive container restarts/deploys and work across instances.
// CLI has no session and no cookies, and starting one there hits the sessions table before a
// maintenance script has had the chance to create it.
// Content Security Policy headers (app/csp.php): set before any output, once per request.
rmt_csp_send();

if (PHP_SAPI !== 'cli') {
    session_set_save_handler(new DbSessionHandler(), true);
    session_name($config['session_name']);
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => ($config['app_env'] === 'production')]);
    session_start();
    // A visitor who arrived on somebody's invite link is remembered until they sign up.
    rmt_invite_capture();
    // Every notification written during a POST is pushed to the recipient's devices after the
    // response is sent. See rmt_push_flush(); without VAPID keys this is a no-op.
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') register_shutdown_function('rmt_push_flush_at_shutdown');
    // Stay reminders are written by whichever request comes first after half an hour; see rmt_stay_reminders_maybe().
    register_shutdown_function('rmt_stay_reminders_maybe');
}
