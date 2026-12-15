<?php /** @var array $meetups @var ?array $me @var bool $canHost @var array $openPlans */
$openPlans = $openPlans ?? [];
$items = $items ?? [];
$anything = (bool) $items; ?>
<?php $meetOn = 'meetups'; include __DIR__ . '/_meet_nav.php'; ?>
<div class="wrap">
  <p class="crumbs"><a href="<?= e(url()) ?>">Home</a> / Meetups</p>
  <div class="section-head">
    <div><h1 style="margin:0">Travel meetups and open plans</h1>
      <p class="hint" style="margin:.3rem 0 0">Find a public meetup or join a plan another traveler has opened up.
        Want company for a whole trip or a cruise? <a href="<?= e(url('buddies')) ?>">Find a travel buddy</a>.</p></div>
    <?php /* The host route is offered to everyone, signed in or not. A page that says "when a
             traveler hosts one, it shows up here" and never shows anyone how is the reason there
             were none. The 18+ rule is enforced on the route, and stated here rather than hiding
             the button, so an under-18 member is told why instead of wondering. */ ?>
    <?php if (!$me): ?>
      <a data-cta="meetup_host" class="btn btn-accent btn-sm" href="<?= e(url('register?return=' . rawurlencode('/meetup/new'))) ?>">Host a meetup</a>
    <?php elseif ($canHost): ?>
      <a data-cta="meetup_host" class="btn btn-accent btn-sm" href="<?= e(url('meetup/new')) ?>">Host a meetup</a>
    <?php else: ?>
      <span class="hint">Hosting and attending are 18+.</span>
    <?php endif; ?>
  </div>
  <nav class="trip-shortcuts" aria-label="More ways to connect">
    <a href="<?= e(url('hosts-locals')) ?>">Meet locals by city</a>
    <a href="<?= e(url('reviews')) ?>">Read travel reviews</a>
    <a href="<?= e(url('hosts-locals/how-it-works')) ?>">How local hosting works</a>
  </nav>
  <div class="callout"><b>Optional, public, and safety-first.</b> Meetups are a way to meet fellow travelers in a destination, <b>not hookups</b>. We never share precise or real-time location. <a href="<?= e(url('safety')) ?>">Read the safety guidance →</a></div>
  <?php if (!$anything): ?>
    <div class="empty-cta" style="margin:14px 0 50px">
      <h3>No upcoming public meetups yet</h3>
      <p class="muted" style="margin:0">Check who is traveling on your dates. Adults can also host a public meetup or open a plan from an existing trip.</p>
      <form data-buddy-search class="trip-filter" action="<?= e(url('buddies')) ?>" method="get" role="search" aria-label="Find travel buddies">
        <label>City or country<input name="where" type="text" maxlength="80" placeholder="Where are you going?"></label>
        <label>From<input name="from" type="date"></label>
        <label>Through<input name="to" type="date"></label>
        <button data-cta="meetup_dates" class="btn btn-primary" type="submit">Find travelers by date</button>
        <small>Your search appears in the address bar. It won’t post a trip.</small>
      </form>
      <script defer src="<?= e(rmt_asset('assets/js/travel-inputs.js')) ?>"></script>
      <p style="margin:16px 0 0">
        <?php if (!$me): ?><a class="btn btn-accent" data-cta="meetup_host" href="<?= e(url('register?return=' . rawurlencode('/meetup/new'))) ?>">Join to host a meetup</a><?php endif; ?>
        <?php if ($canHost): ?><a data-cta="meetup_host" class="btn btn-accent" href="<?= e(url('meetup/new')) ?>">Host a meetup</a><?php endif; ?>

        <a class="btn btn-ghost" href="<?= e(url('explore')) ?>">Explore destinations</a>
      </p>
    </div>
  <?php else: ?>
    <fieldset class="trip-filter" data-meet-filter hidden>
      <legend>Filter these plans</legend>
      <label>City <select><option value="">All cities</option></select></label>
      <label>From <input type="date"></label>
      <label>Through <input type="date"></label>
      <button type="button" class="btn btn-ghost">Clear</button>
      <output aria-live="polite"></output>
      <div data-buddy-fallback hidden>
        <a class="btn btn-ghost" data-cta="meetup_dates" href="<?= e(url('buddies')) ?>">Find travel buddies instead</a>
        <small>Opens a search with these filters in the address bar.</small>
      </div>
    </fieldset>
    <script defer src="<?= e(rmt_asset('assets/js/travel-inputs.js')) ?>"></script>
    <div class="grid g-2" style="padding:14px 0 50px">
      <?php foreach ($items as $it): $r = $it['row']; ?>
        <?php if ($it['kind'] === 'meetup'): ?>
          <article class="card" data-meet-city="<?= e((string) ($r['dest_name'] ?? '')) ?>"
            data-first="<?= e(substr($it['when'], 0, 10)) ?>"
            data-last="<?= e(substr((string) (empty($r['day']) && !empty($r['trip_to']) ? $r['trip_to'] : $it['when']), 0, 10)) ?>"><div class="card-body">
            <span class="chip"><?= e((string) $r['dest_name']) ?></span>
            <h3 style="margin:.4rem 0 .2rem"><a href="<?= e(url('meetup/'.(int) $r['id'])) ?>"><?= e((string) $r['title']) ?></a></h3>
            <p class="muted" style="margin:0"><?= e(date('l, M j, Y · g:ia', strtotime((string) $r['date_start']))) ?></p>
            <p style="margin:.5rem 0"><?= e(mb_strimwidth((string) $r['description'], 0, 140, '…')) ?></p>
            <div class="meta-row">Hosted by @<?= e($r['host']['username'] ?? '') ?> &middot;
              <?= (int) $r['going'] ?> going<?php if ((int) $r['capacity'] > 0): ?> of <?= (int) $r['capacity'] ?><?php endif; ?>
              <?php if (rmt_meetup_is_full($r, (int) $r['going'])): ?> &middot; <span class="chip">Full</span><?php endif; ?>
            </div>
          </div></article>
        <?php else: ?>
          <?php /* A plan somebody opened to other travelers. Same card, because it is the same
                   offer: turn up on this day and you will not be on your own. */ ?>
          <article class="card" data-meet-city="<?= e((string) ($r['dest_name'] ?? '')) ?>"
            data-first="<?= e(substr($it['when'], 0, 10)) ?>"
            data-last="<?= e(substr((string) (empty($r['day']) && !empty($r['trip_to']) ? $r['trip_to'] : $it['when']), 0, 10)) ?>"><div class="card-body">
            <?php if (!empty($r['dest_name'])): ?><span class="chip"><?= e((string) $r['dest_name']) ?></span><?php endif; ?>
            <h3 style="margin:.4rem 0 .2rem"><a href="<?= e(url('activity/'.(int) $r['id'])) ?>"><?= e((string) $r['title']) ?></a></h3>
            <p class="muted" style="margin:0"><?php
              if (!empty($r['day'])) {
                  echo e(date('l, M j, Y', strtotime((string) $r['day'])));
                  if (!empty($r['start_time'])) echo ' &middot; ' . e((string) $r['start_time']);
              } elseif (!empty($r['trip_from'])) {
                  echo 'Some time between ' . e(rmt_card_date_range((string) $r['trip_from'], (string) $r['trip_to']));
              } ?></p>
            <?php if (!empty($r['notes'])): ?>
              <p style="margin:.5rem 0"><?= e(mb_strimwidth((string) $r['notes'], 0, 140, '…')) ?></p>
            <?php endif; ?>
            <div class="meta-row">Planned by @<?= e((string) $r['username']) ?> &middot;
              <?= (int) $r['going_count'] ?> going<?php if ((int) ($r['capacity'] ?? 0) > 0): ?> of <?= (int) $r['capacity'] ?><?php endif; ?></div>
            <p style="margin:.4rem 0 0"><a class="btn btn-ghost btn-sm" href="<?= e(url('activity/'.(int) $r['id'])) ?>"><?= (string) $r['join_mode'] === 'open' ? 'Join this' : 'Ask to join' ?></a></p>
          </div></article>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
