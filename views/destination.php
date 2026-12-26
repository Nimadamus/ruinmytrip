<?php /** @var array $d @var array $trips @var array $reviews @var array $editorial @var array $tips @var array $meetups @var array $going @var array $avg @var array $avgByCategory @var ?array $me @var bool $saved @var int $wantCount @var array $photos @var int $photoCount @var array $discovery @var array $talk */ // reviews/editorial rows also carry 'useful_count' ?>
<div class="wrap">
  <?php if (empty($v2Body)): /* views/destination_v2.php draws its own hero and includes the rest */ ?>
  <p class="crumbs"><a href="<?= e(url()) ?>">Home</a> / <a href="<?= e(url('explore')) ?>">Explore</a> / <a href="<?= e(url(rmt_country_path((string)$d['country']))) ?>"><?= e($d['country']) ?></a> / <?= e($d['name']) ?></p>
  <div class="dest-hero"<?= empty($d['hero_url']) ? ' style="min-height:220px;background:linear-gradient(135deg,#0b1f2a,#0f766e)"' : '' ?>>
    <?php $heroSet = rmt_media_srcset($d['hero_url'] ?? null); ?>
    <?php if (!empty($d['hero_url'])): ?><img src="<?= e(abs_url($d['hero_url'])) ?>"<?php if ($heroSet !== ''): ?> srcset="<?= e($heroSet) ?>" sizes="(max-width: 1140px) 100vw, 1100px"<?php endif; ?> fetchpriority="high" alt="<?= e($d['name'].', '.$d['country']) ?>"><?php endif; ?>
    <div class="overlay">
      <div>
        <span class="chip chip-cap"><?= e($d['category']) ?></span>
        <h1><?= e($d['name']) ?>, <?= e($d['country']) ?></h1>
        <p style="color:#e8eef5;margin:.2rem 0 0;max-width:60ch"><?= e($d['summary']) ?></p>
      </div>
      <div style="margin-left:auto;text-align:right">
        <?php if ($me): ?>
          <div style="display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end">
          <form method="post" action="<?= e(url('destination/been')) ?>">
            <?= csrf_field() ?><input type="hidden" name="destination_id" value="<?= (int)$d['id'] ?>">
            <input type="hidden" name="return" value="<?= e(url('d/'.$d['slug'])) ?>">
            <button class="btn <?= !empty($been) ? 'btn-primary' : 'btn-ghost' ?> btn-sm"><?= !empty($been) ? "Been ✓" : "I've been" ?></button>
          </form>
          </div>
        <?php else: ?>
          <?php /* Signed out, "I've been" used to be "Join to mark been": an account before anything
                   happened, and nobody in the first month pressed it. It now opens the travel map with
                   this country already coloured in, which needs no account and is worth sharing; saving
                   it is where joining comes in. nofollow: /map?c= is canonical to /map. */
                $beenCode = rmt_map_country_code($d['country'] ?? null); ?>
          <?php if ($beenCode !== null): ?>
            <a class="btn btn-ghost btn-sm" rel="nofollow" data-cta="dest_been_map" href="<?= e(url('map?c=' . $beenCode)) ?>">I've been: color in <?= e($d['country']) ?></a>
          <?php else: ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('register?return=' . rawurlencode('/d/' . $d['slug']))) ?>">Join to mark been</a>
          <?php endif; ?>
        <?php endif; ?>
        <?php /* Following the city used to be a small ghost button up here, next to "I've been",
                 reading "want to visit" and competing with a photograph for attention. It is the
                 main action on the page, so it is in the community strip immediately below this
                 hero where it is full sized and thumb sized, and it is not also here: two buttons
                 for one idea, in two different words, is how a reader ends up trusting neither. */ ?>
      </div>
    </div>
  </div>
  <?= rmt_photo_credit_html($d) ?>
  <?php include __DIR__ . '/_planning_note.php'; ?>
  <?php if (!empty($cityTop)) include __DIR__ . '/_city_top_places.php'; ?>
  <?php endif; ?>
  <?php /* Phase 1 (app/phase1.php): the city's warnings lead the page, and the social parts below
           are drawn only where their flag is on for this city. With RMT_PHASE1=0 every flag is on. */
        $p1 = rmt_phase1_on();
        $p1Going = rmt_social_on('going', (string) $d['slug']);
        $p1Meet = rmt_social_on('meetups', (string) $d['slug']);
        $p1Talk = rmt_social_on('talk', (string) $d['slug']);
        if ($p1) include __DIR__ . '/_p1_warnings.php'; ?>

  <?php /* The people, directly under the hero. This page had a "Who's going" card, and it was in
           the sidebar below the guides, which is to say below everything the site wrote about the
           city and above nothing. On a page somebody reaches by searching a city name, the fact
           that four travelers will be there next month is the most interesting thing on it.

           Drawn only when it is true. A strip reading "0 going, 0 meetups" is an advert for an
           empty room, and this site's rule is that a count appears when it is real. */ ?>
  <?php $rmt_meets = array_slice($meetups ?? [], 0, 3); ?>
  <?php if (($p1Going || $p1Meet) && (!empty($going) || !empty($hereNow) || $rmt_meets)): ?>
    <div class="city-people">
      <?php if (!empty($hereNow)): ?>
        <?php /* Today beats next month. Somebody whose published dates cover today is somebody a
                 reader can act on now, so they lead the strip and are labelled as such. Still a
                 city and a date range: this is not a location feature. */ ?>
        <div class="city-people-row" style="margin-bottom:10px">
          <?php foreach (array_slice($hereNow, 0, 6) as $hn): ?>
            <a class="city-face" href="<?= e(url('u/'.$hn['username'])) ?>" title="@<?= e((string) $hn['username']) ?>, here until <?= e(date('j M', strtotime((string) $hn['date_to']))) ?>">
              <img class="avatar" src="<?= e(avatar_url($hn['avatar_url'] ?? null)) ?>" alt="@<?= e((string) $hn['username']) ?>">
            </a>
          <?php endforeach; ?>
          <span class="city-people-said">
            <b><?= count($hereNow) ?> <?= count($hereNow) === 1 ? 'traveler is' : 'travelers are' ?>
              in <?= e($d['name']) ?> right now</b>
            <span class="hint">Their own published dates cover today.</span>
          </span>
        </div>
      <?php endif; ?>
      <?php if (!empty($going)): ?>
        <div class="city-people-row">
          <?php foreach (array_slice($going, 0, 6) as $g): ?>
            <a class="city-face" href="<?= e(url('u/'.$g['username'])) ?>" title="@<?= e($g['username']) ?>">
              <img class="avatar" src="<?= e(avatar_url($g['avatar_url'] ?? null)) ?>" alt="@<?= e($g['username']) ?>">
            </a>
          <?php endforeach; ?>
          <span class="city-people-said">
            <b><?= count($going) ?> <?= count($going) === 1 ? 'traveler is' : 'travelers are' ?>
              going to <?= e($d['name']) ?></b>
            <span class="hint">Destination and dates only. See whose overlap yours.</span>
          </span>
        </div>
      <?php endif; ?>
      <?php if ($rmt_meets): ?>
        <p class="hint" style="margin:<?= empty($going) ? '0' : '10px 0 0' ?>">
          <?= count($rmt_meets) === 1 ? 'A meetup is' : count($rmt_meets) . ' meetups are' ?> planned here:
          <?php foreach ($rmt_meets as $i => $mm): ?><?= $i ? ', ' : '' ?><a href="<?= e(url('meetup/'.(int) $mm['id'])) ?>"><?= e((string) $mm['title']) ?></a><?php endforeach; ?>
        </p>
      <?php endif; ?>
      <?php /* What those people are actually doing. The difference between "twelve travelers are
               going to Lisbon", which is a statistic, and "somebody is going to the Benfica match
               on the 13th and you can come", which is a reason to join. */ ?>
      <?php if (!empty($cityPlans)): ?>
        <ul class="city-plans" style="margin-top:12px">
          <?php foreach ($cityPlans as $cp): ?>
            <li>
              <a class="city-plan-who" href="<?= e(url('u/'.$cp['username'])) ?>" aria-label="@<?= e((string) $cp['username']) ?>">
                <img class="avatar" style="width:26px;height:26px" src="<?= e(avatar_url($cp['avatar_url'] ?? null)) ?>" alt=""></a>
              <span>
                <a href="<?= e(url('activity/'.(int) $cp['id'])) ?>"><b><?= e((string) $cp['title']) ?></b></a>
                <?php if (in_array((string) $cp['join_mode'], ['ask','open'], true)): ?>
                  <span class="chip chip-join"><?= (string) $cp['join_mode'] === 'open' ? 'Join' : 'Ask to join' ?></span>
                <?php endif; ?>
                <span class="hint">@<?= e((string) $cp['username']) ?><?php
                  if (!empty($cp['day'])): ?> &middot; <?= e(date('D j M', strtotime((string) $cp['day']))) ?><?php endif; ?><?php
                  if ((int) ($cp['going_count'] ?? 0) > 0): ?> &middot; <?= (int) $cp['going_count'] ?> going<?php endif; ?></span>
              </span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>

      <?php /* Searching from a city page should mean searching that city. A restaurant name typed
               here finds the one on this page rather than one with the same name somewhere else. */ ?>
      <form class="city-search" method="get" action="<?= e(url('search')) ?>">
        <input type="hidden" name="in" value="<?= e((string) $d['slug']) ?>">
        <label class="sr-only" for="city-q">Search <?= e($d['name']) ?></label>
        <input type="search" id="city-q" name="q" placeholder="Search <?= e($d['name']) ?>: a place, a plan, a traveler">
        <button class="btn btn-ghost btn-sm">Search</button>
      </form>

      <div class="city-people-acts">
        <a class="btn btn-primary btn-sm" href="<?= e(url('d/'.$d['slug'].'/travelers')) ?>">Who is going, and when</a>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('buddies?dest='.rawurlencode($d['slug']))) ?>">Find a travel buddy</a>
        <a class="btn btn-ghost btn-sm" href="<?= e($me ? url('trip/new?destination_id='.(int) $d['id']) : url('plan?cta=cta_dates&d='.rawurlencode($d['slug']))) ?>">Post your dates</a>
      </div>
    </div>
  <?php endif; ?>
  <?php if ($p1Going && function_exists('rmt_occasion_for_city') && ($cityOcc = rmt_occasion_for_city((string) $d['slug']))): ?>
    <p class="city-occ"><b><?= e((string) $cityOcc['name']) ?></b>, <?= e((string) ($cityOcc['when'] ?? (date('j M', strtotime((string) $cityOcc['from'])) . ' to ' . date('j M Y', strtotime((string) $cityOcc['to']))))) ?>.
      <a href="<?= e(url('e/' . $cityOcc['slug'])) ?>">See who is going and add your dates</a></p>
  <?php endif; ?>
  <?php if (!$me && $p1Going):
      $ma = ['dest' => $d, 'occ' => '', 'from' => '', 'to' => '', 'source' => 'destination', 'return' => '/d/' . $d['slug']];
      include __DIR__ . '/_match_alert.php';
  endif; ?>
  <?php if ($p1Going && $bl = rmt_buddy_landing_for_dest((string) $d['slug'], (string) $d['country'])): ?><p class="hint" style="margin:14px 0 0">Seeing more of <?= e($bl['name']) ?>? <a href="<?= e(url(rmt_buddy_landing_path($bl['slug']))) ?>">Travel buddies in <?= e($bl['name']) ?></a></p><?php endif; ?>

  <?php if (in_array((string) $d['slug'], RMT_CRUISE_PORTS, true)) { $ccName = (string) $d['name']; $ccFrom = 'city'; include __DIR__ . '/_cruise_cta.php'; } ?>

  <?php /* The community, before anything this site wrote. See views/_city_community.php. */ ?>
  <?php if ($p1Talk || $p1Going) include __DIR__ . '/_city_community.php'; ?>

  <?php /* Two ratings, never blended. The community score is what travelers said; the editorial
            score is the site's own research-based assessment and is labelled as such. */ ?>
  <div class="card" style="margin-top:18px"><div class="card-body">
    <div class="rating-split">
      <?php /* No traveler reviews yet: show nothing rather than an empty score (2026-11-23). */ if ((int)$avg['c'] > 0): ?>
      <div class="rs-item">
        <p class="rs-label">Community rating</p>
          <p class="rs-value"><span class="stars"><?= stars((int)round((float)$avg['a'])) ?></span> <?= e((string)$avg['a']) ?><span class="muted" style="font-weight:400"> from <?= (int)$avg['c'] ?> traveler <?= (int)$avg['c'] === 1 ? 'review' : 'reviews' ?></span></p>
          <?php if ($avg['safety_c'] > 0 || $avg['value_c'] > 0): ?>
            <p class="hint" style="margin:0">
              <?php if ($avg['safety_c'] > 0): ?>Safety <?= e((string)$avg['safety_a']) ?>/5 <span class="muted">(<?= $avg['safety_c'] ?>)</span><?php endif; ?>
              <?php if ($avg['safety_c'] > 0 && $avg['value_c'] > 0): ?> · <?php endif; ?>
              <?php if ($avg['value_c'] > 0): ?>Value <?= e((string)$avg['value_a']) ?>/5 <span class="muted">(<?= $avg['value_c'] ?>)</span><?php endif; ?>
            </p>
          <?php endif; ?>
      </div>
      <?php endif; ?>
      <?php foreach ($editorial as $ed): ?>
        <div class="rs-item">
          <p class="rs-label"><?= rmt_editorial_badge('review') ?> rating</p>
          <p class="rs-value"><span class="stars"><?= stars((int)$ed['rating']) ?></span> <?= (int)$ed['rating'] ?>/5</p>
          <?php if ($ed['safety_rating'] || $ed['value_rating']): ?>
            <p class="hint" style="margin:0">
              <?php if ($ed['safety_rating']): ?>Safety <?= (int)$ed['safety_rating'] ?>/5<?php endif; ?>
              <?php if ($ed['safety_rating'] && $ed['value_rating']): ?> · <?php endif; ?>
              <?php if ($ed['value_rating']): ?>Value <?= (int)$ed['value_rating'] ?>/5<?php endif; ?>
            </p>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div></div>

  <?php $rmt_catBreakdown = array_filter($avgByCategory, fn($c) => $c['subject_type'] !== 'destination'); ?>
  <?php if ($rmt_catBreakdown): ?>
    <div class="card" style="margin-top:12px"><div class="card-body">
      <p class="rs-label" style="margin:0 0 8px">By what travelers actually reviewed</p>
      <div style="display:flex;gap:18px;flex-wrap:wrap">
        <?php foreach ($rmt_catBreakdown as $cat): ?>
          <div>
            <p class="muted" style="margin:0;text-transform:capitalize"><?= e($cat['subject_type']) ?>s</p>
            <p style="margin:0"><span class="stars" style="font-size:.9rem"><?= stars((int)round((float)$cat['a'])) ?></span> <?= e((string)$cat['a']) ?> <span class="muted">(<?= (int)$cat['c'] ?>)</span></p>
          </div>
        <?php endforeach; ?>
      </div>
    </div></div>
  <?php endif; ?>

  <?php if (!empty($beenPeople) || !empty($wantPeople)): ?>
    <div class="card" style="margin-top:12px"><div class="card-body">
      <?php if (!empty($beenPeople)): ?>
        <p class="rs-label" style="margin:0 0 8px">Been here</p>
        <div class="meta-row" style="flex-wrap:wrap;margin:0 0 10px">
          <?php foreach ($beenPeople as $bp): ?>
            <a href="<?= e(url('u/'.$bp['username'])) ?>" title="@<?= e($bp['username']) ?>"><img class="avatar" src="<?= e(avatar_url($bp['avatar_url']??null)) ?>" alt=""></a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php if (!empty($wantPeople)): ?>
        <p class="rs-label" style="margin:0 0 8px">Want to visit</p>
        <div class="meta-row" style="flex-wrap:wrap;margin:0">
          <?php foreach ($wantPeople as $wp): ?>
            <a href="<?= e(url('u/'.$wp['username'])) ?>" title="@<?= e($wp['username']) ?>"><img class="avatar" src="<?= e(avatar_url($wp['avatar_url']??null)) ?>" alt=""></a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div></div>
  <?php endif; ?>

  <div class="grid g-2" style="margin-top:26px;align-items:start">
    <div>
      <?php foreach ($editorial as $ed): ?>
        <div class="card ed-panel" style="margin-bottom:18px"><div class="card-body">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
            <?= rmt_editorial_badge('review') ?>
            <span class="stars"><?= stars((int)$ed['rating']) ?></span>
          </div>
          <h2 class="h-section" style="margin:.5rem 0 .2rem">
            <a href="<?= e(url('review/'.(int)$ed['id'].'/'.($ed['slug'] ?: rmt_review_slug($ed)))) ?>"><?= e($ed['title'] ?: $ed['subject_name']) ?></a>
          </h2>
          <p class="muted" style="margin:0">By <?= e(rmt_editorial_name()) ?></p>
          <p style="margin:.7rem 0 0"><?= e(mb_strimwidth((string)$ed['body'], 0, 420, '…')) ?></p>
          <?php if ($ed['what_ruined']): ?>
            <p style="margin:.7rem 0 0;font-size:.95rem"><b class="ed-ruin">What nearly ruins it:</b> <?= e(mb_strimwidth((string)$ed['what_ruined'], 0, 180, '…')) ?></p>
          <?php endif; ?>
          <p style="margin:.9rem 0 0"><a class="btn btn-ghost btn-sm" href="<?= e(url('review/'.(int)$ed['id'].'/'.($ed['slug'] ?: rmt_review_slug($ed)))) ?>">Read the full editorial review</a></p>
          <p class="ed-note"><?= rmt_editorial_disclosure() ?></p>
        </div></div>
      <?php endforeach; ?>

      <?php if ($tips): ?>
        <div class="card" style="margin-bottom:18px"><div class="card-body">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
            <h2 class="h-card" style="margin:0">Practical tips</h2>
            <?= rmt_editorial_badge() ?>
          </div>
          <ul class="tips-list" style="margin-top:12px">
            <?php foreach ($tips as $t): ?><li><?= e($t['body']) ?></li><?php endforeach; ?>
          </ul>
        </div></div>
      <?php endif; ?>

      <?php include __DIR__ . '/_hub_partners.php'; ?>
      <?php if (!$p1) include __DIR__ . '/_city_scams.php'; /* Phase 1 shows them in full above */ ?>

      <?php
      /* Discovery. Every row here is built from rows this site holds, and a row with nothing
         behind it is not rendered at all -- no "Top hotels / no hotels found" shells. */
      $dcounts = array_filter($discovery['counts'] ?? []);
      $typeHeadings = ['hotel' => 'Top hotels', 'restaurant' => 'Top restaurants',
                       'attraction' => 'Top things to do', 'experience' => 'Top experiences'];
      $renderRow = static function (array $cards) {
          // Discovery rows are for skimming, not choosing, so the cards carry no controls.
          $cardActions = false;
          echo '<div class="place-row">';
          foreach ($cards as $card) { include __DIR__ . '/_place_card.php'; }
          echo '</div>';
      };
      ?>

      <?php /* Browse by kind. The counts are real and a kind with none of them is simply absent. */ ?>
      <?php if ($dcounts): ?>
        <nav class="chip-row" aria-label="Browse <?= e($d['name']) ?> by category" style="margin:0 0 26px">
          <?php foreach ($dcounts as $ctype => $cn): ?>
            <a class="chip" href="<?= e(url('d/'.$d['slug'].'/places').'?type='.urlencode((string) $ctype)) ?>">
              <?= e(rmt_place_type_label((string) $ctype, true)) ?>
              <span class="chip-count"><?= (int) $cn ?></span>
            </a>
          <?php endforeach; ?>
          <a class="chip" href="<?= e(url('d/'.$d['slug'].'/places')) ?>">All places
            <span class="chip-count"><?= (int) array_sum($dcounts) ?></span></a>
        </nav>
      <?php endif; ?>

      <?php /* Ranked by a rating pulled toward this city's average in proportion to how few reviews
               are behind it, so three five-star reviews cannot outrank forty at 4.7. A place needs
               RMT_TOP_MIN_REVIEWS community reviews before it appears here at all. */ ?>
      <?php foreach ($typeHeadings as $ttype => $heading): ?>
        <?php $cards = $discovery['top'][$ttype] ?? []; if (!$cards) continue; ?>
        <section style="margin:0 0 30px">
          <div class="section-rule">
            <h2><?= e($heading) ?> in <?= e($d['name']) ?></h2>
            <a class="section-more" href="<?= e(url('d/'.$d['slug'].'/places').'?type='.urlencode((string) $ttype)) ?>">See all &rarr;</a>
          </div>
          <?php $renderRow($cards); ?>
        </section>
      <?php endforeach; ?>

      <?php /* No community reviews yet, so nothing can honestly be called top. The places are
               still listed, ones we have written about first, so the page leads somewhere. */ ?>
      <?php if (!empty($discovery['fallback'])): ?>
        <section style="margin:0 0 30px">
          <div class="section-rule">
            <h2>Places in <?= e($d['name']) ?></h2>
            <a class="section-more" href="<?= e(url('d/'.$d['slug'].'/places')) ?>">See all &rarr;</a>
          </div>
          <p class="hint" style="margin:-6px 0 12px">
            Places we cover, unranked until travelers review them. Been to one? Your review ranks it.
          </p>
          <?php $renderRow($discovery['fallback']); ?>
        </section>
      <?php endif; ?>

      <?php /* Quality and volume are different stories and get different rows. Shown only when
               enough places have cleared the threshold for the distinction to mean anything. */ ?>
      <?php if (($discovery['qualified'] ?? 0) >= 2 && !empty($discovery['highest_rated'])): ?>
        <section style="margin:0 0 30px">
          <div class="section-rule"><h2>Highest rated in <?= e($d['name']) ?></h2></div>
          <p class="hint" style="margin:-6px 0 12px">
            Places with at least <?= RMT_TOP_MIN_REVIEWS ?> traveler reviews, weighed against how much
            evidence there is rather than by raw average.
          </p>
          <?php $renderRow($discovery['highest_rated']); ?>
        </section>
      <?php endif; ?>

      <?php if (!empty($discovery['most_reviewed']) && count($discovery['most_reviewed']) > 1): ?>
        <section style="margin:0 0 30px">
          <div class="section-rule"><h2>Most reviewed in <?= e($d['name']) ?></h2></div>
          <p class="hint" style="margin:-6px 0 12px">What travelers here have written about most. Volume, not a recommendation.</p>
          <?php $renderRow($discovery['most_reviewed']); ?>
        </section>
      <?php endif; ?>

      <?php if (!empty($discovery['recent'])): ?>
        <section style="margin:0 0 30px">
          <div class="section-rule"><h2>Recently reviewed</h2></div>
          <div class="grid" style="gap:10px">
            <?php foreach ($discovery['recent'] as $rr): ?>
              <article class="card"><div class="card-body" style="padding:12px 14px">
                <div style="display:flex;justify-content:space-between;gap:12px;align-items:baseline;flex-wrap:wrap">
                  <span>
                    <a href="<?= e(url('p/'.$rr['place_slug'])) ?>"><strong><?= e((string) $rr['place_name']) ?></strong></a>
                    <span class="muted"> &middot; <?= e(rmt_place_type_label((string) $rr['place_type'])) ?><?php
                      if (!empty($rr['neighborhood'])): ?> &middot; <?= e((string) $rr['neighborhood']) ?><?php endif; ?></span>
                  </span>
                  <span class="stars" style="white-space:nowrap"><?= stars((int) $rr['rating']) ?></span>
                </div>
                <?php if (!empty($rr['title'])): ?>
                  <p style="margin:.35rem 0 .1rem;font-size:.96rem">
                    <a href="<?= e(url(ltrim(rmt_review_path($rr), '/'))) ?>"><?= e((string) $rr['title']) ?></a>
                  </p>
                <?php endif; ?>
                <p class="muted" style="margin:0;font-size:.9rem">
                  <?= e(mb_strimwidth(strip_tags((string) $rr['body']), 0, 130, '&hellip;')) ?>
                </p>
                <p class="hint" style="margin:.35rem 0 0">
                  <?php if (!empty($rr['author']['username'])): ?>
                    <a href="<?= e(url('u/'.$rr['author']['username'])) ?>">@<?= e((string) $rr['author']['username']) ?></a> &middot;
                  <?php endif; ?>
                  <?= e(date('M j, Y', strtotime((string) $rr['created_at']))) ?>
                </p>
              </div></article>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endif; ?>

      <?php /* Moved above the place rows and the neighborhoods. "What is there to do, where do
               I eat, where do I stay" is the first question a city page is asked, and it was
               being answered after three rows of individual venues and a list of districts.
               Only categories with real inventory appear, so the row is a set of answers
               rather than a set of promises. */ ?>
      <?php /* The category pages this city qualifies for. Only ones that exist -- a link to a page
               that 404s below the threshold would be worse than no link -- and each says how many
               places are behind it, so the row is a description of what is there rather than a set
               of promises. This is the path a reader takes from a city to "hotels in Paris", and
               the one a crawler takes to reach those pages at all. */ ?>
      <?php if (!empty($categoryPages)): ?>
        <section style="margin:0 0 26px">
          <div class="section-rule"><h2>Browse <?= e($d['name']) ?> by kind</h2></div>
          <div class="chip-row">
            <?php foreach ($categoryPages as $cp): ?>
              <a class="chip" href="<?= e(url('d/'.$d['slug'].'/'.$cp['slug'])) ?>"><?= e($cp['label']) ?>
                <span class="chip-count"><?= (int) $cp['n'] ?></span></a>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endif; ?>

      <?php /* Neighborhoods a place actually sits in, never invented, and only ones with more than
               one place behind them. An area that has been given canonical identity carries a slug
               and becomes a link; raw grouped text has nowhere to point and stays a plain chip,
               which is the honest difference between "we know this area" and "we have seen this
               string". */ ?>
      <?php if (!empty($discovery['neighborhoods'])): ?>
        <section style="margin:0 0 30px">
          <div class="section-rule"><h2>Neighborhoods</h2></div>
          <div class="chip-row">
            <?php foreach ($discovery['neighborhoods'] as $nb): ?>
              <?php if (!empty($nb['slug'])): ?>
                <a class="chip" href="<?= e(url('d/' . $d['slug'] . '/n/' . $nb['slug'])) ?>"><?= e((string) $nb['name']) ?>
                  <span class="chip-count"><?= (int) $nb['places'] ?></span></a>
              <?php else: ?>
                <span class="chip"><?= e((string) $nb['name']) ?>
                  <span class="chip-count"><?= (int) $nb['places'] ?></span></span>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endif; ?>

      <?php /* Wider areas, under their own heading. Manhattan holds more of our places than any real
               neighborhood does and is still a borough: calling it a neighborhood would be a small
               lie for the sake of a fuller module, and leaving it unlinked would make a real page
               nothing points at. */ ?>
      <?php if (!empty($discovery['wider_areas'])): ?>
        <section style="margin:0 0 30px">
          <div class="section-rule"><h2>Wider areas</h2></div>
          <div class="chip-row">
            <?php foreach ($discovery['wider_areas'] as $wa): ?>
              <a class="chip" href="<?= e(url('d/' . $d['slug'] . '/n/' . $wa['slug'])) ?>"><?= e((string) $wa['name']) ?>
                <span class="chip-count"><?= (int) $wa['places'] ?></span></a>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endif; ?>


      <?php if ($placeCount > 0): ?>
        <p style="margin:0 0 26px"><a href="<?= e(url('d/'.$d['slug'].'/places')) ?>">See all <?= (int) $placeCount ?> places in <?= e($d['name']) ?> &rarr;</a></p>
      <?php endif; ?>

      <div class="section-rule" id="reviews">
        <h2>Traveler reviews</h2>
        <span class="count"><?= (int)$avg['c'] ?></span>
      </div>
      <?php if (!$reviews): ?>
        <div class="empty-cta">
          <h3>Be the first traveler to review <?= e($d['name']) ?></h3>
          <p class="muted" style="margin:0">Been to <?= e($d['name']) ?>? Tell the next traveler what went wrong, not only what went right.</p>
          <ol class="empty-steps">
            <li>Rate it out of five, plus safety and value.</li>
            <li>Say what was great, in specifics.</li>
            <li>Say what nearly ruined the trip. This field is required.</li>
          </ol>
          <p style="margin:16px 0 0">
            <a class="btn btn-accent" data-review-cta="destination" data-destination-id="<?= (int) $d['id'] ?>"
             href="<?= e(url('review/new?destination='.(int)$d['id'].'&src=destination')) ?>">Share your experience</a>
          </p>
          <?php
            $shareLabel = 'Ask a friend who went';
            $shareText = 'Been to ' . $d['name'] . '? What would you recommend or skip? Share your own review.';
            $shareUrl = url('review/new?destination=' . (int) $d['id'] . '&src=destination');
            $shareCampaign = 'city-review-invite';
            include __DIR__ . '/_share.php';
          ?>
        </div>
      <?php endif; ?>
      <?php foreach ($reviews as $r): ?>
        <div class="card" style="margin-bottom:14px"><div class="card-body">
          <div style="display:flex;justify-content:space-between;align-items:center">
            <span class="stars"><?= stars((int)$r['rating']) ?></span>
            <?php if (show_verified($r)): ?><span class="verified">Verified</span><?php endif; ?>
          </div>
          <h3 style="margin:.3rem 0 .1rem;font-size:1.1rem">
            <a href="<?= e(url('review/'.(int)$r['id'].'/'.($r['slug'] ?: rmt_review_slug($r)))) ?>"><?= e($r['title'] ?: $r['subject_name']) ?></a>
          </h3>
          <p class="muted" style="margin:0"><?= e($r['subject_name']) ?> · <span style="text-transform:capitalize"><?= e($r['subject_type']) ?></span> · @<?= e($r['author']['username']??'') ?><?php if ($r['visited_on']): ?> · visited <?= e(date('M Y', strtotime((string)$r['visited_on']))) ?><?php endif; ?><?php if (!empty($r['useful_count'])): ?> · 👍 <?= (int)$r['useful_count'] ?><?php endif; ?><?php if (rmt_review_is_stale($r)): ?> · ⏳<?php endif; ?></p>
          <p style="margin:.5rem 0 0"><?= e(mb_strimwidth((string)$r['body'], 0, 240, '…')) ?></p>
          <?php if ($r['what_ruined']): ?>
            <p class="muted" style="margin:.5rem 0 0;font-size:.92rem"><b style="color:#b42318">Nearly ruined it:</b> <?= e(mb_strimwidth((string)$r['what_ruined'], 0, 120, '…')) ?></p>
          <?php endif; ?>
        </div></div>
      <?php endforeach; ?>

      <?php /* The photographs moved up into the community block, where a face and a street are
               part of what a reader meets first rather than a gallery four sections down. Same
               grid, same photo pages, same wall behind "see all". */ ?>

      <?php /* The conversation used to sit here, under everything this site wrote about the city.
               It is the first thing on the page now, in views/_city_community.php. */ ?>

      <?php /* The redesign (views/destination_v2.php) leaves out empty shells: a heading over
               "none yet" is a room nobody is in. The current page keeps them. */ ?>
      <?php if (empty($v2Body) || $trips): ?>
      <div class="section-rule">
        <h2>Trip stories</h2>
        <span class="count"><?= $tripCount ?></span>
      </div>
      <?php endif; ?>
      <?php if (!$trips && empty($v2Body)): ?>
        <p class="muted">No trip stories from <?= e($d['name']) ?> yet. <a href="<?= e(url('trip/new')) ?>">Share the first one.</a></p>
      <?php endif; ?>
      <div class="grid" style="gap:16px">
        <?php foreach ($trips as $t): ?>
          <article class="card"><a href="<?= e(url('trip/'.$t['id'].'/'.$t['slug'])) ?>">
            <img class="card-media" loading="lazy" src="<?= e(abs_url($t['cover_url'])) ?>" alt="<?= e($t['title']) ?>">
            <div class="card-body"><h3><?= e($t['title']) ?></h3>
              <div class="meta-row"><img class="avatar" src="<?= e(avatar_url($t['author']['avatar_url']??null)) ?>" alt="">@<?= e($t['author']['username']??'') ?>
              <?php if (show_verified($t)): ?><span class="verified">Verified visit</span><?php endif; ?></div>
            </div></a></article>
        <?php endforeach; ?>
      </div>

      <?php /* What this site actually holds for the city, by the word a person would use. Only the
           categories with something in them, only when there is more than one, and a link into the
           full list. A city with four places does not need a directory front page. */ ?>
  <?php $rmt_cats = function_exists('rmt_place_category_counts')
          ? array_slice(rmt_place_category_counts((int) $d['id']), 0, 10) : []; ?>
  <?php if (count($rmt_cats) > 1): ?>
    <div class="section-rule" style="margin-top:30px"><h2>Places in <?= e($d['name']) ?></h2></div>
    <div class="tag-list" style="margin-bottom:18px">
      <?php foreach ($rmt_cats as $rc): ?>
        <a class="chip" href="<?= e(url('d/'.$d['slug'].'/places?cat='.$rc['slug'])) ?>">
          <?= e((string) ($rc['plural'] ?: $rc['name'])) ?> <span class="hint"><?= (int) $rc['n'] ?></span></a>
      <?php endforeach; ?>
      <a class="chip" href="<?= e(url('d/'.$d['slug'].'/places')) ?>">All places</a>
    </div>
  <?php endif; ?>

  <?php /* The city as a shape rather than a list. Places we hold, with a link into each one. */ ?>
  <?php $mapPoints = $cityMap ?? []; $mapId = 'city-map'; $mapTitle = 'On a map';
        include __DIR__ . '/_map.php'; ?>

  <?php /* Where the travelers who came here also went. Nothing is inferred and nothing is
               recommended: these are people who posted dates for both cities, counted. If nobody
               has, the section is not here, which is the honest version of "no suggestions". */ ?>
      <?php if (!empty($related)): ?>
        <div class="section-rule" style="margin-top:34px"><h2>Travelers here also go to</h2></div>
        <div class="tag-list">
          <?php foreach ($related as $rd): ?>
            <a class="chip" href="<?= e(url('d/'.$rd['slug'])) ?>"><?= e((string) $rd['name']) ?>
              <span class="hint"><?= (int) $rd['n'] ?> <?= (int) $rd['n'] === 1 ? 'traveler' : 'travelers' ?></span></a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php /* Geography, not a guess: the cities this site covers that are nearest on the map, the
               same country first, with the straight line distance. See rmt_nearby_destinations(). */ ?>
      <?php if (!empty($nearby)): ?>
        <div class="section-rule" style="margin-top:34px"><h2>Near <?= e($d['name']) ?></h2></div>
        <div class="tag-list">
          <?php foreach ($nearby as $nd): ?>
            <a class="chip" href="<?= e(url('d/'.$nd['slug'])) ?>"><?= e($nd['name']) ?><?= $nd['same_country'] ? '' : ', ' . e($nd['country']) ?>
              <span class="hint"><?= number_format($nd['km']) ?> km</span></a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php /* Ticket and pass notes that used to be their own /blog pages (database/seo/merged_notes.json). */
            $mergedNotes = rmt_merged_notes_for('/d/' . $d['slug']); if ($mergedNotes):
            $mnTax = (bool) array_filter($mergedNotes, static fn(array $n): bool => rmt_blog_topic($n['slug']) !== 'ticket');
            $mnTick = (bool) array_filter($mergedNotes, static fn(array $n): bool => rmt_blog_topic($n['slug']) === 'ticket'); ?>
        <div class="section-rule" style="margin-top:34px"><h2><?= $mnTax ? ($mnTick ? 'Taxes, fees and tickets' : 'Taxes and fees') : 'Tickets and passes' ?> in <?= e($d['name']) ?>, 2026</h2></div>
        <p class="hint" style="margin:0">Researched by the RuinMyTrip team from official sources. <?= rmt_editorial_badge() ?></p>
        <?php include __DIR__ . '/_merged_notes.php'; ?>
      <?php endif; ?>

      <?php /* The city's own guide, whole, when it is merged here (database/seo/merged_guides.json). */
            if (!empty($cityGuide) && rmt_merged_guide_target((string) $cityGuide['slug']) !== null): ?>
        <section class="city-guide" id="<?= e($cityGuide['slug']) ?>">
          <div class="section-rule" style="margin-top:34px"><h2><?= e((string) $cityGuide['title']) ?></h2></div>
          <p class="hint" style="margin:0">Researched by the RuinMyTrip team from official sources. <?= rmt_editorial_badge() ?></p>
          <p class="merged-note-lead"><?= e((string) $cityGuide['summary']) ?></p>
          <?= preg_replace('#<(/?)h2\b#', '<$1h3', (string) $cityGuide['body']) ?>
        </section>
      <?php $cityGuide = null; endif; ?>

      <?php /* Our own 2026 notes that cite this city (taxes, tickets, entry rules), matched on a link
               to this page inside the post body, and the city's own guide. Labelled as ours, below
               everything travelers wrote. */ ?>
      <?php if (!empty($relatedPosts) || !empty($cityGuide)): ?>
        <div class="section-rule" style="margin-top:34px"><h2>Plan <?= e($d['name']) ?>: guide and 2026 costs</h2></div>
        <p class="hint" style="margin:0 0 8px">Researched by the RuinMyTrip team from official sources. <?= rmt_editorial_badge() ?></p>
        <ul class="list-plain">
          <?php if (!empty($cityGuide)): ?>
            <li style="margin:0 0 6px"><a href="<?= e(url('g/'.$cityGuide['slug'])) ?>"><?= e((string) $cityGuide['title']) ?></a></li>
          <?php endif; ?>
          <?php foreach ($relatedPosts as $rp): ?>
            <li style="margin:0 0 6px"><a href="<?= e(url('blog/'.$rp['slug'])) ?>"><?= e((string) $rp['title']) ?></a></li>
          <?php endforeach; ?>
          <?php if (($ttKey = rmt_tt_key_for_dest((string) $d['slug'])) !== null): ?>
            <li style="margin:0 0 6px"><a href="<?= e(url('tourist-tax-calculator?city=' . $ttKey)) ?>">Work out the tourist tax on your <?= e($d['name']) ?> stay</a></li>
          <?php endif; ?>
        </ul>
      <?php endif; ?>

      <p style="margin:18px 0 0">
        <button class="btn btn-ghost btn-sm" type="button" data-copy="<?= e(url('d/'.$d['slug'])) ?>">Copy link</button>
      </p>

      <?php
        $targetType = 'destination'; $targetId = (int)$d['id']; $ownerId = 0;
        $returnUrl = url('d/'.$d['slug']);
        $likeCount = 0; $saveCount = 0; $liked = false; $saved = $saved ?? false;
        $showActionsBar = false;
        include __DIR__ . '/_engagement.php';
      ?>
    </div>

    <aside>
      <?php if ($p1Going): ?>
      <div class="card"><div class="card-body">
        <h3>Who's going</h3>
        <p class="hint">Destination + date range only. Never precise location.</p>
        <?php if (!$going): ?><p class="muted">Going to <?= e($d['name']) ?>? Add your trip.</p><?php endif; ?>
        <ul class="list-plain">
          <?php foreach ($going as $g): ?>
            <li class="meta-row" style="justify-content:flex-start">
              <img class="avatar" src="<?= e(avatar_url($g['avatar_url']??null)) ?>" alt="">
              <span><a href="<?= e(url('u/'.$g['username'])) ?>">@<?= e($g['username']) ?></a> · <?= e(date('M j', strtotime((string)$g['date_from']))) ?> to <?= e(date('M j', strtotime((string)$g['date_to']))) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php if ($me): ?>
          <?php $dests = [['id'=>$d['id'],'name'=>$d['name'],'country'=>$d['country']]]; $current = $myGoing; $lockDestId = (int)$d['id']; include __DIR__.'/_going_form.php'; ?>
        <?php else: ?>
          <a class="btn btn-accent btn-sm btn-block" style="margin-top:10px" href="<?= e(url('plan?cta=cta_dates&d=' . rawurlencode((string) $d['slug']))) ?>">Post your dates</a>
        <?php endif; ?>
        <a class="btn btn-ghost btn-sm btn-block" style="margin-top:10px" href="<?= e(url('d/'.$d['slug'].'/travelers')) ?>">Travelers in <?= e($d['name']) ?></a>
      </div></div>
      <?php endif; ?>

      <?php if ($p1Meet && (empty($v2Body) || $meetups)): ?>
      <div class="card" style="margin-top:18px"><div class="card-body">
        <h3>Meetups here</h3>
        <?php if (!$meetups): ?><p class="muted">Planning something? Create the first meetup. Public places only.</p><?php endif; ?>
        <ul class="list-plain">
          <?php foreach ($meetups as $m): ?><li style="padding:6px 0"><a href="<?= e(url('meetup/'.$m['id'])) ?>"><?= e($m['title']) ?></a><br><span class="hint"><?= e(date('M j, g:ia', strtotime((string)$m['date_start']))) ?></span></li><?php endforeach; ?>
        </ul>
      </div></div>
      <?php endif; ?>

      <?php if (empty($v2Body)): /* the redesigned hero already carries both actions */ ?>
      <div style="margin-top:18px;display:grid;gap:8px">
        <a class="btn btn-accent btn-block" data-review-cta="destination" data-destination-id="<?= (int) $d['id'] ?>"
             href="<?= e(url('review/new?destination='.(int)$d['id'].'&src=destination')) ?>">Share your experience</a>
        <a class="btn btn-primary btn-block" href="<?= e(url('trip/new')) ?>">Share a trip here</a>
      </div>
      <?php endif; ?>
    </aside>
  </div>
  <?php if ($p1) include __DIR__ . '/_p1_report.php'; ?>
</div>
