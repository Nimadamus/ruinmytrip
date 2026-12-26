<?php /** @var array $__meta */ $me = current_user(); ?><!doctype html>
<html lang="en"<?php if (rmt_design_v2_any()): /* the redesign is drawn for a light page only, so the dark palette in app.css stands down */ ?> class="rmt-light"<?php endif; ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($__meta['title']) ?></title>
<meta name="description" content="<?= e($__meta['description']) ?>">
<?php if (($__meta['canonical'] ?? '') !== ''): ?><link rel="canonical" href="<?= e($__meta['canonical']) ?>"><?php endif; ?>
<?php /* One robots tag, and one place that decides what it says. It was hardcoded to
         "index, follow" on every page including the ones that should never be indexed; a page
         type that has not earned a place in the index now says so from its controller. */ ?>
<meta name="robots" content="<?= e((string) ($__meta['robots'] ?? 'index, follow')) ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= e((string) ($__meta['og_title'] ?? '') !== '' ? (string) $__meta['og_title'] : $__meta['title']) ?>">
<meta property="og:description" content="<?= e((string) ($__meta['og_description'] ?? '') !== '' ? (string) $__meta['og_description'] : $__meta['description']) ?>">
<?php if (($__meta['canonical'] ?? '') !== ''): ?><meta property="og:url" content="<?= e($__meta['canonical']) ?>"><?php endif; ?>
<meta property="og:image" content="<?= e($__meta['og_image']) ?>">
<?php /* Share cards are always drawn at 1200x630. Saying so lets Facebook and LinkedIn render the
         picture on the very first share instead of fetching it first and showing a bare link. */ ?>
<?php if (str_contains((string) $__meta['og_image'], '/card/')): ?><meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630"><?php endif; ?>
<meta property="og:image:alt" content="<?= e((string) ($__meta['og_title'] ?? '') !== '' ? (string) $__meta['og_title'] : $__meta['title']) ?>">
<meta property="og:site_name" content="RuinMyTrip">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#0f1b2d">
<link rel="manifest" href="<?= e(url('manifest.webmanifest')) ?>">
<?php if (!empty($me) && function_exists('rmt_push_enabled') && rmt_push_enabled()): ?>
<meta name="vapid-key" content="<?= e(rmt_push_public_key()) ?>">
<script src="<?= e(url('assets/js/push.js')) ?>" defer></script>
<?php endif; ?>
<link rel="apple-touch-icon" href="<?= e(url('assets/img/icon-192.png')) ?>">
<?php /* The autocomplete click beacon posts a CSRF token like every other write on the site. */ ?>
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<link rel="icon" href="<?= e(url('assets/img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="alternate" type="application/rss+xml" title="RuinMyTrip" href="<?= e(url('feed.xml')) ?>">
<?php /* The two faces the stylesheet asks for, fetched in parallel with it rather than after it.
         Without this the browser only learns the fonts exist once the CSS has parsed, which is one
         round trip too late and shows a frame of fallback type on every first visit. */ ?>
<?php /* Same URL as the @font-face in app.css, no ?v=: a different URL is a second download. */ ?>
<?php if (rmt_design_v2('home') && parse_url(rmt_current_url(), PHP_URL_PATH) === '/'): ?>
<link rel="preload" as="image" type="image/webp" fetchpriority="high" media="(max-width:700px)" href="<?= e(url('assets/img/hero-santorini-m.webp')) ?>">
<link rel="preload" as="image" type="image/webp" fetchpriority="high" media="(min-width:701px)" href="<?= e(url('assets/img/hero-santorini.webp')) ?>">
<?php endif; ?>
<link rel="preload" as="font" type="font/woff2" crossorigin href="<?= e(url('assets/fonts/inter-latin.woff2')) ?>">
<?php if (!rmt_design_v2('nav')): ?><link rel="preload" as="font" type="font/woff2" crossorigin href="<?= e(url('assets/fonts/fraunces-latin.woff2')) ?>">
<?php endif; ?><link rel="stylesheet" href="<?= e(rmt_asset('assets/css/app.css')) ?>">
<?php if (rmt_design_v2_any() || getenv('RMT_CITY_TOP_PLACES') === '1'): /* the redesign's own sheet (app/design_v2.php), all .v2- classes */ ?>
<link rel="stylesheet" href="<?= e(rmt_asset('assets/css/design-v2.css')) ?>">
<?php endif; ?>
<?php if (function_exists('rmt_phase1_on') && rmt_phase1_on()): /* Phase 1 (app/phase1.php) */ ?>
<link rel="stylesheet" href="<?= e(rmt_asset('assets/css/phase1.css')) ?>">
<?php endif; ?>
<?php if (rmt_design_v2('nav')): /* one look for every page */ ?>
<link rel="stylesheet" href="<?= e(rmt_asset('assets/css/brand.css')) ?>">
<?php endif; ?>
<?php foreach ((array) ($__meta['css'] ?? []) as $__css): /* a page's own stylesheet, after the shared one */ ?>
<link rel="stylesheet" href="<?= e(rmt_asset((string) $__css)) ?>">
<?php endforeach; ?>
<?= $__meta['jsonld'] ?? '' ?>
<?php if (!empty($__meta['breadcrumbs'])) echo breadcrumb_jsonld($__meta['breadcrumbs']); ?>
</head>
<body<?php if (rmt_design_v2('nav')): ?> class="v2-nav"<?php endif; ?> data-event-url="<?= e(url('event')) ?>"<?php if ($me): ?> data-suggest-users="<?= e(url('suggest/users')) ?>"<?php endif; ?>>
<a class="skip" href="#main">Skip to content</a>
<?php if (rmt_design_v2('nav')): include __DIR__ . '/nav_v2.php'; else: ?>
<header class="site-header">
  <div class="wrap header-inner">
    <a class="brand" href="<?= e(url()) ?>">
      <span class="brand-mark">◈</span> Ruin<span>My</span>Trip
    </a>
    <form class="nav-search" action="<?= e(url('search')) ?>" method="get" role="search"
          data-suggest-url="<?= e(url('suggest')) ?>" data-suggest-click="<?= e(url('suggest/click')) ?>">
      <input type="search" name="q" placeholder="Search destinations, trips, guides…" aria-label="Search" value="<?= e($_GET['q'] ?? '') ?>">
    </form>
    <button class="nav-toggle" aria-label="Menu" data-toggle-body="nav-open">☰</button>
    <nav class="site-nav" aria-label="Primary">
      <form class="nav-search-mobile" action="<?= e(url('search')) ?>" method="get" role="search"
              data-suggest-url="<?= e(url('suggest')) ?>" data-suggest-click="<?= e(url('suggest/click')) ?>">
        <input type="search" name="q" placeholder="Search destinations, trips, guides…" aria-label="Search" value="<?= e($_GET['q'] ?? '') ?>">
      </form>
      <?php /* People first, and only a handful of them. The nav used to carry thirteen links and
               two buttons, which is what a product looks like when every feature is argued for one
               at a time: nothing was wrong with any single link, and together they read as a
               directory rather than a place. The four that lead now are the four a member opens
               daily. Guides and the blog stay on their own URLs and out of this menu: a link on
               every page is what we ask a crawler to treat as the site. */ ?>
      <?php if ($me): ?>
        <a href="<?= e(url('feed')) ?>">Feed</a>
      <?php endif; ?>
      <?php if (rmt_social_on('going')): ?><a href="<?= e(url('buddies')) ?>" title="Find people going where you are going">Meet travelers</a><?php endif; ?>
<?php if (rmt_social_on('talk')): ?><a href="<?= e(url('talk')) ?>">Talk</a><?php endif; ?>
      <a href="<?= e(url('explore')) ?>">Explore</a>
      <a href="<?= e(url('events')) ?>">Events</a>
      <details class="nav-more">
        <summary aria-label="More of the site">More</summary>
        <div class="nav-more-panel">
          <?php if (rmt_social_on('going')): ?><a href="<?= e(url('going')) ?>">Who is going</a><?php endif; ?>
          <a href="<?= e(url('travelers')) ?>">All travelers</a>
          <?php if (rmt_social_on('meetups')): ?><a href="<?= e(url('meetups')) ?>">Meetups</a><?php endif; ?>
          <a href="<?= e(url('communities')) ?>">Communities</a>
          <a href="<?= e(url('ruined')) ?>">Ruined</a>
          <a href="<?= e(url('reviews')) ?>">Reviews</a>
          <?php if (rmt_social_on('collections')): ?><a href="<?= e(url('collections')) ?>">Collections</a><?php endif; ?>
          <a href="<?= e(url('leaderboard')) ?>">Top travelers</a>
          <a href="<?= e(url('tags')) ?>">Topics</a>
          <?php if ($me): ?>
            <a href="<?= e(url('matches')) ?>">Matches</a>
            <a href="<?= e(url('buddies/mine')) ?>">Your travel buddies</a>
            <a href="<?= e(url('saved')) ?>">Saved</a>
            <a href="<?= e(url('invite')) ?>">Invite a traveler</a>
            <a href="<?= e(url('settings')) ?>">Settings</a>
            <form class="signout-form" method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button type="submit" class="link-btn">Sign out</button></form>
            <?php if (in_array($me['role'], ['admin', 'mod'], true)): ?><a href="<?= e(url('admin')) ?>">Admin</a><?php endif; ?>
          <?php endif; ?>
        </div>
      </details>
      <?php if ($me): ?>
        <?php /* Messages and notifications are glyphs with a count, the way every social product
                 does it, because they are checked rather than read. */ ?>
        <a class="nav-icon" href="<?= e(url('messages')) ?>" title="Messages" aria-label="Messages">&#9993;<?php
          $unread = rmt_unread_message_count((int) $me['id']);
          if ($unread): ?><span class="nav-badge"><?= $unread ?></span><?php endif; ?></a>
        <a class="nav-icon" href="<?= e(url('notifications')) ?>" title="Notifications" aria-label="Notifications">&#128276;<?php
          $unseen = rmt_unread_notification_count((int) $me['id']);
          if ($unseen): ?><span class="nav-badge nav-badge-alert"><?= $unseen ?></span><?php endif; ?></a>
        <a class="nav-me" href="<?= e(url('u/'.$me['username'])) ?>" title="Your profile">
          <img class="avatar" style="width:30px;height:30px"
               src="<?= e(avatar_url(rmt_profile_avatar((int) $me['id']))) ?>" alt="">
          <span class="nav-me-name">@<?= e($me['username']) ?></span>
        </a>
        <a class="btn btn-primary btn-sm" href="<?= e(url('trip/new')) ?>">Post a trip</a>
      <?php else: ?>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('login')) ?>">Sign in</a>
        <a class="btn btn-primary btn-sm" data-cta="nav_join" href="<?= e(url('register')) ?>">Join free</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<?php endif; ?>
<?php /* A restricted member is told on every page, never left to find out by a message failing. */
      if (function_exists('rmt_trust_restricted') && ($rmtTrustMe = current_user()) && rmt_trust_restricted((int) $rmtTrustMe['id'])): ?>
<div class="wrap trust-notice" role="status" style="margin-top:12px;margin-bottom:14px"><div style="padding:10px 14px;border-left:4px solid #b45309;background:#fff7ed;color:#7c2d12;border-radius:8px">
  <b>Your account is restricted.</b> A moderator paused your messaging after reviewing flags from travelers you met.
  <a href="<?= e(url('trust')) ?>" style="color:inherit;text-decoration:underline">See the reason and how to appeal</a>.
</div></div>
<?php endif; ?>
<?php if ($f = flash()): ?><div class="flash wrap"><?= e($f) ?></div><?php endif; ?>
<?php /* Arrived from one of our social posts: say which, and offer what it asked (app/social_landing.php). */
      if (function_exists('rmt_social_landing') && ($rmtSocial = rmt_social_landing())): ?>
  <div class="wrap"><div class="social-land">
    <span class="hint">From our <?= e(ucfirst((string) input('utm_source'))) ?> post</span>
    <b><?= e(rmt_social_question($rmtSocial)) ?></b>
    <span class="social-land-acts">
      <a class="btn btn-primary btn-sm" data-cta="social_answer" href="<?= e(rmt_social_answer_url($rmtSocial)) ?>">Answer it here</a>
      <a class="btn btn-ghost btn-sm" data-cta="social_plan" href="<?= e(url('plan?cta=social_plan')) ?>">Going somewhere soon? Post your trip</a>
    </span>
  </div></div>
<?php endif; ?>
<main id="main">
