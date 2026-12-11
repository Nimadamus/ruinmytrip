</main>
<?php /* An app surface ends where its content ends. Everything the big footer links to is one tap
         away in the bar at the bottom of the screen, so repeating it under a chat is noise the
         reader has to scroll past to reach nothing. */ ?>
<?php if (!empty($meta['app_shell'])): ?>
  <footer class="site-footer site-footer-slim">
    <div class="wrap"><p class="muted" style="margin:0">
      <a href="<?= e(url('safety')) ?>">Safety</a> &middot;
      <a href="<?= e(url('about')) ?>">About</a> &middot;
      <a href="<?= e(url('privacy')) ?>">Privacy</a> &middot;
      <a href="<?= e(url('terms')) ?>">Terms</a>
    </p></div>
  </footer>
<?php else: ?>
<footer class="site-footer">
  <div class="wrap footer-grid">
    <div>
      <a class="brand" href="<?= e(url()) ?>"><span class="brand-mark">◈</span> Ruin<span>My</span>Trip</a>
      <p class="muted"><?php if (rmt_social_on('meetups')): ?>Real trips. Honest reviews. Safe, optional meetups. A travel community built on trust.<?php else: ?>Hidden fees, scams and tourist traps, flagged by official sources and travelers before you go.<?php endif; ?></p>
    </div>
    <div>
      <h4>Explore</h4>
      <?php if (rmt_social_on('going')): ?><a href="<?= e(url('buddies')) ?>">Travel buddies</a><?php endif; ?>
      <?php if (rmt_social_on('going')): ?><a href="<?= e(url('buddies/cruise')) ?>">Cruise buddies</a><?php endif; ?>
      <a href="<?= e(url('map')) ?>">Travel map</a>
      <a href="<?= e(url('tourist-tax-calculator')) ?>">Tourist tax calculator</a>
      <a href="<?= e(url('cruise-planner')) ?>">Cruise checklist planner</a>
      <a href="<?= e(url('cruise-gratuities')) ?>">Cruise gratuity calculator</a>
      <a href="<?= e(url('cruise-port-fees')) ?>">Cruise port fees</a>
      <a href="<?= e(url('blog/trip-went-wrong-what-you-can-claim')) ?>">Trip went wrong? What to claim</a>
      <a href="<?= e(url('ruined')) ?>">Travel warnings</a>
      <?php if (rmt_social_on('going')): ?><a href="<?= e(url('travelers')) ?>">Travelers</a><?php endif; ?>
      <?php if (rmt_social_on('going')): ?><a href="<?= e(url('going')) ?>">Who's going</a><?php endif; ?>
      <?php if (rmt_social_on('meetups')): ?><a href="<?= e(url('meetups')) ?>">Meetups</a><?php endif; ?>
      <?php if (rmt_social_on('talk')): ?><a href="<?= e(url('talk')) ?>">Travel talk</a><?php endif; ?>
      <a href="<?= e(url('explore')) ?>">Destinations</a>
      <?php if (rmt_social_on('events')): ?><a href="<?= e(url('events')) ?>">Upcoming events</a><?php endif; ?>
      <a href="<?= e(url('contribute')) ?>">Write a review</a>
      <a href="<?= e(url('reviews')) ?>">Reviews</a>
      <?php if (rmt_social_on('communities')): ?><a href="<?= e(url('communities')) ?>">Communities</a><?php endif; ?>
      <?php if (rmt_social_on('collections')): ?><a href="<?= e(url('collections')) ?>">Collections</a><?php endif; ?>
<?php /* Signed out this is a redirect to /login, which is a link worth nothing to a reader
             and a wasted crawl to everybody else. */ ?>
      <?php if (current_user()): ?><a href="<?= e(url('matches')) ?>">Your matches</a><?php endif; ?>
      <?php if (rmt_social_on('reviewers')): ?><a href="<?= e(url('leaderboard')) ?>">Top Reviewers</a><?php endif; ?>
      <a href="<?= e(url('tags')) ?>">Topics</a>
    </div>
    <div>
      <?php if (rmt_social_on('meetups')): ?><h4>Community</h4>
      <a href="<?= e(url('safety')) ?>">Meetup Safety</a><?php else: ?><h4>Get started</h4>
      <a href="<?= e(url('safety')) ?>">Safety</a><?php endif; ?>
      <a href="<?= e(url('register')) ?>">Create an account</a>
      <a href="<?= e(url('founding')) ?>">Founding Traveler</a>
      <a href="<?= e(url('start')) ?>">How to start</a>
    </div>
    <div>
      <?php /* "Legal" is where terms and privacy belong. How the site works, what it promises and
               how to reach it are not legal documents, and filing them under that heading is how
               nobody reads them. */ ?>
      <h4>Trust</h4>
      <a href="<?= e(url('about')) ?>">About RuinMyTrip</a>
      <a href="<?= e(url('editorial-policy')) ?>">Editorial standards</a>
      <a href="<?= e(url('guidelines')) ?>">Community guidelines</a>
      <a href="<?= e(url('contact')) ?>">Contact and corrections</a>
      <a href="https://www.instagram.com/ruinmytripcom/" rel="me noopener" target="_blank">Instagram</a>
    </div>
    <div>
      <h4>Legal</h4>
      <a href="<?= e(url('terms')) ?>">Terms</a>
      <a href="<?= e(url('privacy')) ?>">Privacy</a>
      <a href="<?= e(url('affiliate')) ?>">Affiliate Disclosure</a>
    </div>
  </div>
  <div class="wrap footer-base muted">
    © <?= date('Y') ?> RuinMyTrip · Travel boldly, travel safe · <a href="<?= e(url('safety')) ?>">Safety first</a>
  </div>
</footer>
<?php endif; ?>
<?php /* The app bar. Most of this site's readers arrive on a phone, where the whole navigation was
         behind a hamburger: five taps to reach the thing they came for. These are the five places
         worth a permanent thumb-reach target, and the middle one is the only thing we actually want
         people to do. Server rendered like everything else, so it costs nothing in speed or SEO. */ ?>
<?php $rmt_me = current_user(); $rmt_path = parse_url(rmt_current_url(), PHP_URL_PATH) ?: '/'; ?>
<?php if (rmt_design_v2('nav')): include __DIR__ . '/tabbar_v2.php'; else: ?>
<nav class="tabbar" aria-label="Primary mobile">
  <a href="<?= e(url()) ?>" class="<?= $rmt_path === '/' ? 'on' : '' ?>" aria-label="Home">
    <span aria-hidden="true">&#8962;</span><span class="tabbar-l">Home</span></a>
  <a href="<?= e(url('buddies')) ?>" class="<?= str_starts_with($rmt_path, '/buddies') || str_starts_with($rmt_path, '/travelers') || str_starts_with($rmt_path, '/meetups') || str_starts_with($rmt_path, '/explore') ? 'on' : '' ?>" aria-label="Meet travelers">
    <span aria-hidden="true">&#9906;</span><span class="tabbar-l">Meet</span></a>
  <?php
    /* One tap to the thing the site is for. Where that leads depends on where the reader is
       standing: on a city page it is that city's composer, because somebody looking at Lisbon who
       taps + means "say something about Lisbon", and sending them to a generic form is how the
       thought gets lost on the way. */
    $rmt_post_to = '/going';
    $rmt_post_label = 'Post your dates';
    if (preg_match('#^/d/([a-z0-9\-]+)#', $rmt_path, $rmt_m)) {
        $rmt_post_to = '/d/' . $rmt_m[1] . '/travelers#say';
        $rmt_post_label = 'Post about this city';
    } elseif (str_starts_with($rmt_path, '/talk') || str_starts_with($rmt_path, '/post/')) {
        $rmt_post_to = '/talk#say';
        $rmt_post_label = 'Say something';
    }
  ?>
  <a class="tabbar-post" aria-label="<?= e($rmt_post_label) ?>"
     href="<?= e($rmt_me ? url(ltrim($rmt_post_to, '/')) : ($rmt_post_to === '/going' ? url('plan?cta=nav_plan') : url('register?return=' . rawurlencode($rmt_post_to)))) ?>">
    <span aria-hidden="true">+</span></a>
  <?php if (rmt_social_on('talk')): ?><a href="<?= e(url('talk')) ?>" class="<?= str_starts_with($rmt_path, '/talk') || str_starts_with($rmt_path, '/post/') ? 'on' : '' ?>" aria-label="Talk">
    <span aria-hidden="true">&#9993;</span><span class="tabbar-l">Talk</span></a><?php else: ?><a href="<?= e(url('report-a-trap')) ?>" aria-label="Report a trap"><span aria-hidden="true">!</span><span class="tabbar-l">Report</span></a><?php endif; ?>
  <?php if ($rmt_me): ?>
    <a href="<?= e(url('notifications')) ?>" class="<?= str_starts_with($rmt_path, '/notifications') ? 'on' : '' ?>" aria-label="Notifications">
      <span aria-hidden="true">&#9788;</span><span class="tabbar-l">Alerts</span>
      <?php $rmt_n = rmt_unread_notification_count((int) $rmt_me['id']); if ($rmt_n): ?>
        <span class="tabbar-dot" aria-hidden="true"></span>
      <?php endif; ?></a>
  <?php else: ?>
    <a href="<?= e(url('register')) ?>" aria-label="Join"><span aria-hidden="true">&#9734;</span><span class="tabbar-l">Join</span></a>
  <?php endif; ?>
</nav>
<?php endif; ?>

<script src="<?= e(rmt_asset('assets/js/app.js')) ?>" defer></script>
<?php if (function_exists('rmt_phase1_on') && rmt_phase1_on()): ?><script src="<?= e(rmt_asset('assets/js/phase1.js')) ?>" defer></script><?php endif; ?>
<script src="<?= e(rmt_asset('assets/js/suggest.js')) ?>" defer></script>
<script src="<?= e(rmt_asset('assets/js/contribute-track.js')) ?>" defer></script>
<?php /* A review the server now holds (app/review_drafts.php): the browser's own copy goes, here,
         on the page after the save, never at the moment of pressing publish. */
$rmtClear = (string) ($_SESSION['rmt_clear_draft'] ?? '');
if ($rmtClear !== '') { unset($_SESSION['rmt_clear_draft']); }
if (preg_match('/^new-\d+-\d+$/', $rmtClear)): ?>
<script nonce="<?= e(rmt_csp_nonce()) ?>">try { window.localStorage.removeItem('rmt.draft.<?= $rmtClear ?>'); } catch (e) {}</script>
<?php endif; ?>
<script src="<?= e(rmt_asset('assets/js/review-draft.js')) ?>" defer></script>
</body>
</html>
