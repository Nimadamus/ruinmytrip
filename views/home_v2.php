<?php
/**
 * The home page (app/design_v2.php, surface "home"). Rebuilt 2026-12-26 around the one thing people
 * came from search for: what a trip really costs before you book it. Order: search and four tools,
 * hotel tax for a sample stay, the 2027 changes, cruise gratuities and port fees, city warnings,
 * our labelled reviews, cities, then travel buddies as a secondary tool.
 *
 * Every figure is read from the same data the tool page prints (app/tourist_tax.php,
 * app/tax_study.php, app/cruise_tips.php, app/cruise_fees.php), so the two can never disagree.
 * A section with no rows is left out; nothing here asks a stranger to fill an empty box.
 *
 * @var list<array> $v2Cities @var int $v2CityCount @var int $stat_places
 * @var list<array> $v2Reviews @var list<array> $v2Official @var list<array> $v2Notes
 */
$p1Top = function_exists('rmt_p1_top_cities') ? rmt_p1_top_cities(6) : [];
$p1Going = !function_exists('rmt_phase1_on') || !rmt_phase1_on() || rmt_social_on('going');

$rxStay = array_slice(rmt_tt_compare(), 0, 6);
$rxPick = ['amsterdam', 'vienna', 'barcelona', 'glasgow', 'aberdeen', 'cardiff'];
$rx27 = array_values(array_filter(rmt_tt27_rows(), static fn(array $r): bool => $r['date'] !== '' && in_array($r['key'], $rxPick, true)));
usort($rx27, static fn(array $a, array $b): int => strcmp($a['date'], $b['date']) ?: strcmp($a['city'], $b['city']));
$rxDay = static fn(string $d): string => date('j F Y', (int) strtotime($d));

/* Every city page the home page links: the photo grid shows some, the row of names the rest. */
$rxScam = array_keys(rmt_city_scams_all());
$rxSlugs = array_values(array_unique(array_merge(
    ['santorini-greece', 'bangkok-thailand', 'lisbon-portugal', 'barcelona-spain', 'cancun-mexico', 'rome-italy'],
    array_column($featuredCities ?? [], 'slug'), array_slice($rxScam, 0, 12))));
$rxShown = array_merge(array_column($v2Cities, 'slug'), array_column($p1Top, 'slug'));
$rxSlugs = array_values(array_diff($rxSlugs, $rxShown));
$rxMore = $rxSlugs ? q_all('SELECT slug, name FROM destinations WHERE slug IN (' . implode(',', array_fill(0, count($rxSlugs), '?')) . ') ORDER BY name', $rxSlugs) : [];
$hxIco = [
  'warn'   => '<path d="M12 3.5 2.5 20h19L12 3.5z"/><path d="M12 10v4.5"/><path d="M12 17.5h.01"/>',
  'pin'    => '<circle cx="12" cy="10" r="3"/><path d="M12 21s-7-5.6-7-11a7 7 0 0 1 14 0c0 5.4-7 11-7 11z"/>',
  'star'   => '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9L12 3z"/>',
  'people' => '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c.6-3.4 3-5.4 6-5.4s5.4 2 6 5.4"/><circle cx="17" cy="9" r="2.5"/><path d="M16.5 14.6c2.3.3 4 2 4.5 5"/>',
  'arrow'  => '<path d="M5 12h14"/><path d="m13 6 6 6-6 6"/>',
  'shield' => '<path d="M12 3 19 6v6c0 4.4-2.9 7.4-7 9-4.1-1.6-7-4.6-7-9V6l7-3z"/><path d="m9 12 2.2 2.2L15.5 10"/>',
  'check'  => '<circle cx="12" cy="12" r="9"/><path d="m8 12.3 2.7 2.7L16.3 9.4"/>',
  'bolt'   => '<path d="M13 2.5 4.5 13.5H12l-1 8 8.5-11H12l1-8z"/>',
  'calc'   => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8.5 7h7"/><path d="M8.5 12h.01M12 12h.01M15.5 12h.01M8.5 16h.01M12 16h.01M15.5 16h.01"/>',
  'cal'    => '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
  'ship'   => '<path d="M4 14.5 12 12l8 2.5-2 5H6l-2-5z"/><path d="M7 13.4V8h10v5.4"/><path d="M12 8V4.5"/><path d="M3 21.5c1.5 0 1.5-1 3-1s1.5 1 3 1 1.5-1 3-1 1.5 1 3 1 1.5-1 3-1 1.5 1 3 1"/>',
  'plane'  => '<path d="M21 4.5c-.9-.9-2.3-.9-3.2 0L14 8.3 5.6 5.8 4 7.4l6.6 4.1-3.4 3.4-2.6-.4L3.4 15.7l3.4 1.5 1.5 3.4 1.2-1.2-.4-2.6 3.4-3.4 4.1 6.6 1.6-1.6-2.5-8.4 3.8-3.8c.9-.9.9-2.3 0-3.2z"/>',
];
$hxSvg = static fn(string $k, int $s = 24): string => '<svg viewBox="0 0 24 24" width="' . $s . '" height="' . $s . '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $hxIco[$k] . '</svg>';
?>
<section class="v2-hx rx-hero" aria-labelledby="hx-title">
  <div class="wrap v2-hx-in">
    <div class="v2-hx-top">
      <p class="v2-hx-eyebrow">Fees, taxes &amp; traps, checked</p>
      <h1 class="v2-hx-h1 p1-hx-h1" id="hx-title">Avoid hidden travel fees, tourist taxes <span class="v2-hx-accent">and traps.<svg class="v2-hx-swoosh" viewBox="0 0 300 18" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path d="M4 13.5C70 5 175 2.5 296 8.5" fill="none" stroke="currentColor" stroke-width="4.5" stroke-linecap="round"/></svg></span></h1>
      <p class="v2-hx-lede">Check your hotel tax, cruise gratuities, port fees and the scams reported in your city before you pay. Every rate links to its source.</p>
      <form class="v2-hx-search" action="<?= e(url('search')) ?>" method="get" role="search"
            data-suggest-url="<?= e(url('suggest')) ?>" data-suggest-click="<?= e(url('suggest/click')) ?>">
        <svg class="v2-hx-search-ico" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.8-3.8"/></svg>
        <label class="sr-only" for="v2-home-q">Where are you going?</label>
        <input type="search" name="q" id="v2-home-q" placeholder="Where are you going?" autocomplete="off">
        <button class="v2-hx-search-btn" type="submit">Search <?= $hxSvg('arrow', 20) ?></button>
      </form>
    </div>
    <ul class="v2-hx-cards rx-tools" aria-label="Tools">
      <?php foreach ([
        ['tourist-tax-calculator', 'home_tax', 'calc', 'rev', 'Hotel & tourist tax calculator', 'What the city adds to your room bill.'],
        ['tourist-tax-2027', 'home_tax_changes', 'cal', 'dest', '2027 fee changes', 'New and rising tourist taxes, with dates.'],
        ['cruise-gratuities', 'home_cruise_tips', 'ship', 'bud', 'Cruise gratuities & port fees', 'Daily tips by line, plus port charges.'],
        ['ruined', 'home_warn', 'warn', 'warn', 'City trap warnings', 'Scams, tourist traps and surprise costs.'],
      ] as [$path, $cta, $icon, $tone, $label, $detail]): ?>
        <li><a class="v2-hx-card v2-hx-card-<?= e($tone) ?>" href="<?= e(url($path)) ?>" data-cta="<?= e($cta) ?>">
          <span class="v2-hx-card-ico"><?= $hxSvg($icon, 36) ?></span>
          <span class="v2-hx-card-txt"><b><?= e($label) ?></b><span><?= e($detail) ?></span></span>
        </a></li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>
<script src="<?= e(rmt_asset('assets/js/home-hero.js')) ?>" defer></script>

<section class="v2-section" aria-labelledby="rx-tax">
  <div class="wrap">
    <div class="v2-sec-head"><div>
      <h2 class="v2-h2" id="rx-tax">What will the city add to your hotel bill?</h2>
      <p class="v2-sub">Pick a city. We work out the tax for four nights, two people and one room at 200 a night, and you can change all of it.</p>
    </div></div>
    <form class="rx-quick" method="get" action="<?= e(url('tourist-tax-calculator')) ?>">
      <label class="sr-only" for="rx-city">City</label>
      <select id="rx-city" name="city" required>
        <option value="">Choose a city</option>
        <?php $rxAll = rmt_tt_cities(); uasort($rxAll, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));
        foreach ($rxAll as $k => $c): ?><option value="<?= e((string) $k) ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
      </select>
      <input type="hidden" name="nights" value="4"><input type="hidden" name="people" value="2"><input type="hidden" name="price" value="200">
      <button class="v2-btn v2-btn-primary" type="submit" data-cta="home_tax_quick">Work out my tax</button>
    </form>
    <div class="rx-two">
      <div class="rx-panel">
        <h3>Same stay, very different tax</h3>
        <p class="rx-note">Four nights, two adults, one room at €200 a night. Four star rate where the city charges by stars.</p>
        <table class="rx-table"><thead><tr><th scope="col">City</th><th scope="col" class="num">Now</th><th scope="col" class="num">2027</th></tr></thead><tbody>
        <?php foreach ($rxStay as $r): ?>
          <tr><th scope="row"><a href="<?= e(url('tourist-tax-calculator?city=' . $r['key'])) ?>" rel="nofollow" data-cta="home_tax_city"><?= e($r['name']) ?></a></th>
            <td class="num"><?= e(rmt_tt_money($r['now'], 'EUR')) ?></td>
            <td class="num<?= $r['next'] !== null ? ' rx-up' : '' ?>"><?= $r['next'] !== null ? e(rmt_tt_money((float) $r['next'], 'EUR')) . (stripos((string) $r['status'], 'estimate') !== false ? ' <small>estimate</small>' : '') : 'No change listed' ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
        <a class="v2-link" href="<?= e(url('tourist-tax-calculator')) ?>" data-cta="home_tax">All <?= count($rxAll) ?> cities and their sources →</a>
      </div>
      <?php if ($rx27): ?>
      <div class="rx-panel">
        <h3>What changes in 2027</h3>
        <p class="rx-note">From official city and government pages, checked <?= e($rxDay(rmt_tt27_checked())) ?>.</p>
        <ul class="rx-changes">
        <?php foreach ($rx27 as $r): ?>
          <li><span class="rx-when"><?= e($rxDay($r['date'])) ?></span>
            <b><?php if ($r['note']): ?><a href="<?= e(url('blog/' . $r['note'])) ?>" data-cta="home_note"><?= e($r['city']) ?></a><?php else: ?><?= e($r['city']) ?><?php endif; ?><?= $r['new'] ? ' <span class="rx-new">New</span>' : '' ?></b>
            <span><?= $r['new'] ? '' : e($r['rate_2026']) . ' becomes ' ?><?= e($r['rate_2027']) ?></span></li>
        <?php endforeach; ?>
        </ul>
        <a class="v2-link" href="<?= e(url('tourist-tax-2027')) ?>" data-cta="home_tax_changes">Every 2027 change →</a>
        <a class="v2-link" href="<?= e(url('trip-claim-checker')) ?>" data-cta="home_claims">Trip already ruined? See what you can claim →</a>
      </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="v2-section v2-section-tint" aria-labelledby="rx-cruise">
  <div class="wrap">
    <div class="v2-sec-head"><div>
      <h2 class="v2-h2" id="rx-cruise">What a cruise adds after the fare</h2>
      <p class="v2-sub">From the cruise lines and port authorities, read <?= e($rxDay(RMT_CRUISE_TIPS_READ)) ?>.</p>
    </div><a class="v2-link" href="<?= e(url('cruise-planner')) ?>" data-cta="home_cruise_planner">Cruise checklist planner →</a></div>
    <div class="rx-two">
      <div class="rx-panel">
        <h3>Automatic gratuities, standard cabin</h3>
        <table class="rx-table"><thead><tr><th scope="col">Cruise line</th><th scope="col" class="num">Per person, per day</th><th scope="col" class="num">Two people, 7 nights</th></tr></thead><tbody>
        <?php foreach (RMT_CRUISE_TIPS as $line): $rate = (float) $line['tiers'][count($line['tiers']) - 1][1]; ?>
          <tr><th scope="row"><?= e($line['name']) ?></th><td class="num"><?= e(rmt_tips_money($rate)) ?></td><td class="num"><?= e(rmt_tips_money(rmt_tips_total($rate, 2, 7))) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
        <a class="v2-link" href="<?= e(url('cruise-gratuities')) ?>" data-cta="home_cruise_tips">Work out your cruise →</a>
      </div>
      <div class="rx-panel">
        <h3>Port and passenger fees</h3>
        <table class="rx-table"><thead><tr><th scope="col">Where</th><th scope="col" class="num">Fee</th></tr></thead><tbody>
        <?php foreach (RMT_CRUISE_FEES as $f): ?>
          <tr><th scope="row"><?= e($f['place']) ?><small><?= e($f['rows'][0][0]) ?>, <?= e($f['unit']) ?></small></th><td class="num"><?= e($f['rows'][0][1]) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
        <a class="v2-link" href="<?= e(url('cruise-port-fees')) ?>" data-cta="home_port_fees">Every port fee and its source →</a>
      </div>
    </div>
  </div>
</section>

<?php if ($p1Top): ?>
<section class="rx-dark" aria-labelledby="rx-traps">
  <div class="wrap">
    <div class="v2-sec-head"><div>
      <h2 class="v2-h2 v2-on-dark" id="rx-traps">Know before you go</h2>
      <p class="v2-sub">Published warnings about scams, fees and local rules, city by city.</p>
    </div><a class="v2-link" href="<?= e(url('ruined')) ?>" data-cta="home_warn">All travel warnings →</a></div>
      <ul class="p1-top-grid">
        <?php foreach ($p1Top as $i => $pc):
          $pSet = function_exists('rmt_media_srcset') ? rmt_media_srcset((string) $pc['hero_url']) : '';
          $pSrc = $pSet !== '' ? (string) strtok($pSet, ' ') : abs_url((string) $pc['hero_url']);
          $pv = $pc['preview']; ?>
        <li class="p1-top-card">
          <a class="p1-top-img" href="<?= e(url('d/' . $pc['slug']) . '#warnings') ?>" data-cta="home_city" tabindex="-1" aria-hidden="true"><img src="<?= e($pSrc) ?>"<?php if ($pSet !== ''): ?> srcset="<?= e($pSet) ?>" sizes="(max-width: 700px) 92vw, (max-width: 1100px) 46vw, 380px"<?php endif; ?> alt="" width="380" height="200" loading="<?= $i < 1 ? 'eager' : 'lazy' ?>" decoding="async"></a>
          <div class="p1-top-txt">
            <h3><a href="<?= e(url('d/' . $pc['slug']) . '#warnings') ?>" data-cta="home_city"><?= e((string) $pc['name']) ?></a></h3>
            <p class="p1-top-n"><?= (int) $pc['count'] ?> <?= (int) $pc['count'] === 1 ? 'warning' : 'warnings' ?></p>
            <?php if ($pv): ?><p class="p1-top-pv"><span class="p1-tag"><?= e(RMT_P1_IMPACT[$pv['cat']] ?? 'Traveler Report') ?></span> <?= e((string) $pv['title']) ?><?php if (!empty($pv['cost'])): ?> <span class="p1-cost"><?= e((string) $pv['cost']) ?></span><?php endif; ?></p><?php endif; ?>
            <a class="p1-top-go" href="<?= e(url('d/' . $pc['slug']) . '#warnings') ?>" data-cta="home_checklist">See <?= e((string) $pc['name']) ?> checklist <?= $hxSvg('arrow', 14) ?></a>
          </div>
        </li>
        <?php endforeach; ?>
      </ul>
    <p class="rx-report">Caught by a fee or a scam that is not listed? <a href="<?= e(url('report-a-trap')) ?>" data-cta="home_report">Report a trap</a> and the next traveler sees it.</p>
  </div>
</section>
<?php endif; ?>

<?php if (!empty($v2Official)): ?>
<section class="v2-section v2-section-proof">
  <div class="wrap">
    <div class="v2-sec-head">
      <div>
        <h2 class="v2-h2">Is it worth the ticket?</h2>
        <p class="v2-sub">Our own reviews, written from official sources and labelled as ours.</p>
      </div>
      <a class="v2-link" href="<?= e(url('editorial-policy')) ?>">How we write these →</a>
    </div>
    <div class="v2-proof-grid">
      <?php foreach ($v2Official as $or): ?>
        <a class="v2-proof" href="<?= e(url('p/' . $or['slug'])) ?>" data-cta="home_official">
          <span class="v2-proof-top">
            <span class="ed-badge">Official Review</span>
            <span class="v2-proof-stars" aria-label="<?= (int) $or['rating'] ?> of 5"><?= str_repeat('★', (int) $or['rating']) ?><span class="v2-dim"><?= str_repeat('★', 5 - (int) $or['rating']) ?></span></span>
          </span>
          <span class="v2-proof-meta"><?= e(rmt_place_type_label((string) $or['type'])) ?> · <?= e((string) $or['dest_name']) ?></span>
          <b class="v2-proof-name"><?= e((string) $or['name']) ?></b>
          <span class="v2-proof-title"><?= e((string) $or['title']) ?></span>
          <span class="v2-proof-foot">Editorial, not counted in traveler ratings</span>
        </a>
      <?php endforeach; ?>
    </div>
    <?php if (!empty($v2Notes)): ?>
      <p class="v2-sub" style="margin:18px 0 0">New notes:
        <?php foreach ($v2Notes as $ni => $vn): ?><?= $ni ? ' · ' : ' ' ?><a href="<?= e(url('blog/' . $vn['slug'])) ?>" data-cta="home_note"><?= e((string) $vn['title']) ?></a><?php endforeach; ?>
        · <a class="v2-link" href="<?= e(url('blog')) ?>">All notes →</a>
      </p>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<section class="v2-section v2-section-tint">
  <div class="wrap">
    <div class="v2-sec-head">
      <div>
        <h2 class="v2-h2">Check your city</h2>
        <?php if ($stat_places > 0): ?><p class="v2-sub"><?= number_format($stat_places) ?> places in <?= (int) $v2CityCount ?> cities, with prices, opening hours and warnings.</p><?php endif; ?>
      </div>
      <a class="v2-link" href="<?= e(url('explore')) ?>" data-cta="home_explore">All <?= (int) $v2CityCount ?> cities →</a>
    </div>
    <div class="v2-city-grid">
      <?php foreach ($v2Cities as $i => $c): ?>
        <a class="v2-city<?= $i === 0 ? ' v2-city-lg' : '' ?>" href="<?= e(url('d/' . $c['slug'])) ?>" data-cta="home_city">
          <?php $cSet = function_exists('rmt_media_srcset') ? rmt_media_srcset((string) $c['hero_url']) : ''; ?>
          <img loading="lazy" src="<?= e(abs_url((string) $c['hero_url'])) ?>"<?php if ($cSet !== ''): ?> srcset="<?= e($cSet) ?>" sizes="<?= $i === 0 ? '(max-width: 900px) 100vw, 50vw' : '(max-width: 900px) 50vw, 25vw' ?>"<?php endif; ?> alt="">
          <span class="v2-city-txt">
            <b><?= e((string) $c['name']) ?></b>
            <small><?= e((string) $c['country']) ?><?php if ((int) $c['places'] > 0): ?> · <?= (int) $c['places'] ?> places<?php endif; ?></small>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
    <?php if ($rxMore): ?>
      <div class="v2-chips v2-chips-wrap v2-home-chips"><?php foreach ($rxMore as $c): ?><a class="v2-chip v2-chip-sm" href="<?= e(url('d/' . $c['slug'])) ?>" data-cta="home_city"><?= e((string) $c['name']) ?></a><?php endforeach; ?></div>
    <?php endif; ?>
  </div>
</section>

<?php if (!empty($v2Reviews)): ?>
<section class="v2-section">
  <div class="wrap">
    <div class="v2-sec-head"><h2 class="v2-h2">Latest from travelers</h2><a class="v2-link" href="<?= e(url('reviews')) ?>">All reviews →</a></div>
    <div class="v2-review-row">
      <?php foreach (array_slice($v2Reviews, 0, 3) as $rv): ?>
        <a class="v2-review" href="<?= e(url('review/' . (int) $rv['id'] . '/' . ($rv['slug'] ?: rmt_review_slug($rv)))) ?>">
          <span class="v2-review-stars" aria-label="<?= (int) $rv['rating'] ?> of 5"><?= str_repeat('★', (int) $rv['rating']) ?><span class="v2-dim"><?= str_repeat('★', 5 - (int) $rv['rating']) ?></span></span>
          <b><?= e((string) $rv['title']) ?></b>
          <small>@<?= e((string) ($rv['username'] ?? $rv['author']['username'] ?? 'traveler')) ?></small>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($p1Going): ?>
<section class="v2-band rx-band">
  <div class="wrap v2-band-in">
    <div>
      <h2 class="v2-h2 v2-on-dark">Traveling solo or on a cruise?</h2>
      <p>Leave your dates and we email you only when a real traveler overlaps them. Nobody can message you until you say yes.</p>
    </div>
    <div class="v2-band-acts">
      <a class="v2-btn v2-btn-glass" data-cta="home_buddy" href="<?= e(url('buddies')) ?>">Travel buddies</a>
      <a class="v2-btn v2-btn-glass" data-cta="home_buddy_cruise" href="<?= e(url('buddies/cruise')) ?>">Cruise buddies</a>
    </div>
  </div>
  <div class="wrap v2-band-links">
    <span>Popular:</span>
    <a href="<?= e(url('buddies/backpacking')) ?>">Backpacking</a>
    <a href="<?= e(url('buddies/road-trip')) ?>">Road trips</a>
    <?php foreach (['greece', 'thailand', 'japan', 'italy', 'bali', 'mexico', 'royal-caribbean', 'carnival', 'norwegian'] as $bl): if (!($lp = rmt_buddy_landing($bl))) continue; ?>
      <a href="<?= e(url(rmt_buddy_landing_path($bl))) ?>"><?= e($lp['kind'] === 'cruise' ? $lp['line'] . ' cruises' : $lp['name']) ?></a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
