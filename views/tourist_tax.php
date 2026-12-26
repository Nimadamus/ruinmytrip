<?php
/**
 * @var array<string,array> $cities
 * @var string $slug    the chosen city, or ''
 * @var ?array $city
 * @var string $tierKey
 * @var int $nights
 * @var int $people
 * @var int $rooms
 * @var string $priceIn
 * @var ?array $result
 */
$needs = $city ? rmt_tt_needs($city) : null;
$tiers = $city ? array_filter($city['tiers'], static fn(array $t) => ($t['label'] ?? '') !== '') : [];
?>
<div class="wrap tt">
  <header class="tt-head">
    <p class="tt-kicker">Free travel tool</p>
    <h1>Tourist tax calculator</h1>
    <p class="muted">Choose a city to estimate your stay. Rates are for 2026 unless a later period is shown. Tokyo and Vienna use your arrival date.</p>
  </header>

  <form class="tt-form card" method="get" action="<?= e(url('tourist-tax-calculator')) ?>" data-tt-form>
    <label class="tt-wide"><span>City</span>
      <select name="city" data-tt-city>
        <option value="">Choose a city</option>
        <?php foreach ($cities as $k => $c): ?>
          <option value="<?= e($k) ?>"<?= $k === $slug ? ' selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php if ($city): ?>
      <?php if ($tiers): ?>
        <label class="tt-wide"><span>Where you are staying</span>
          <select name="tier">
            <?php foreach ($tiers as $k => $t): ?>
              <option value="<?= e((string) $k) ?>"<?= (string) $k === $tierKey ? ' selected' : '' ?>><?= e($t['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      <?php endif; ?>
      <?php if ($slug === 'tokyo'): ?>
        <label class="tt-wide"><span>Tokyo arrival</span>
          <input type="date" name="arrival" required min="2026-01-01" max="2027-12-31" value="<?= e($arrival) ?>">
          <small>Enter the taxable nightly price for one person in whole yen. Nights from 1 April 2027 use the new rate.</small>
        </label>
        <a class="tt-wide" href="https://www.tax.metro.tokyo.lg.jp/kazei/leisure/shuk/jigyousha/qa">Tokyo tax office examples</a>
      <?php elseif ($slug === 'vienna'): ?>
        <label class="tt-wide"><span>Vienna arrival for 2026 or 2027</span>
          <input name="arrival" type="date" min="2026-07-01" max="2027-12-31" value="<?= e($arrival) ?>" required>
          <small>The rate changes on 1 July 2027.
            <a href="https://www.wien.gv.at/pdf/ma06/ortstaxe-faq.pdf">Vienna tax office FAQ (PDF, German)</a></small>
        </label>
      <?php endif; ?>
      <label><span>Nights</span><input type="number" name="nights" required min="1" max="60" value="<?= e((string) $nights) ?>" inputmode="numeric"></label>
      <?php if ($needs['people']): ?>
        <label><span>People who pay</span><input type="number" name="people" required min="1" max="20" value="<?= e((string) $people) ?>" inputmode="numeric"></label>
      <?php endif; ?>
      <?php if ($needs['rooms']): ?>
        <label><span>Rooms</span><input type="number" name="rooms" required min="1" max="10" value="<?= e((string) $rooms) ?>" inputmode="numeric"></label>
      <?php endif; ?>
      <?php if ($needs['price']): ?>
        <label class="tt-wide"><span><?= $needs['per_person_price'] ? 'Price per person per night' : 'Room price per night' ?><?= $slug === 'amsterdam' ? ' before VAT' : ($slug === 'vienna' ? ' excluding breakfast, VAT and local tax' : '') ?> (<?= e($city['cur']) ?>)</span>
          <input type="number" name="price" min="0" max="100000000" step="<?= $slug === 'tokyo' ? '1' : '0.01' ?>" value="<?= e($priceIn) ?>" inputmode="decimal" required></label>
      <?php endif; ?>
    <?php endif; ?>
    <button class="btn btn-accent tt-wide" type="submit"><?= $city ? 'Work it out' : 'Next' ?></button>
  </form>

  <?php $embedKey = 'tourist-tax'; include __DIR__ . '/_embed_button.php'; ?>

  <?php if ($stayError): ?>
    <p role="alert">Enter a valid arrival date. Every night must fall between <?= $slug === 'tokyo' ? '1 January 2026' : '1 July 2026' ?> and 31 December 2027.<?= $slug === 'tokyo' ? ' Use whole yen.' : '' ?></p>
  <?php endif; ?>
  <?php if ($result): ?>
    <section class="tt-result card" aria-live="polite">
      <p class="tt-kicker"><?= e($city['name']) ?> tourist tax · <?= isset($result['detail']) ? 'stay estimate' : '2026 estimate' ?></p>
      <p class="tt-total"><?= e(rmt_tt_money($result['total'], $city['cur'])) ?></p>
      <?php if (isset($result['detail'])): ?>
        <p><?= e($result['detail']) ?></p>
      <?php else: ?>
      <p class="muted"><?= e(rmt_tt_money($result['per_night'], $city['cur'])) ?> a night for <?= e((string) $result['paid_nights']) ?> <?= $result['paid_nights'] === 1 ? 'night' : 'nights' ?><?php if ($result['paid_nights'] < $result['nights']): ?>. <?= e($city['name']) ?> stops charging after <?= e((string) $result['paid_nights']) ?>, so the rest of your <?= e((string) $result['nights']) ?> nights are free of it<?php endif; ?>.</p>
      <?php endif; ?>
      <?php if ($next = rmt_tt_amsterdam_comparison($slug, $nights, $rooms, (float) $priceIn)): ?>
        <aside aria-label="Amsterdam 2027 comparison">
          <h2>Same stay in 2027</h2>
          <p><strong><?= e(rmt_tt_money($next['total'], $city['cur'])) ?></strong> at <?= e((string) $next['pct']) ?>% of the room price before VAT.
            That adds <?= e(rmt_tt_money($next['total'] - $result['total'], $city['cur'])) ?> compared with 2026.</p>
          <p>Each estimate assumes all nights fall in one year. For a stay over New Year, confirm the split with your accommodation.</p>
          <a href="https://www.amsterdam.nl/nieuws-uit-b-en-w-23-september-2026">Amsterdam’s 2027 rate announcement</a>
        </aside>
      <?php endif; ?>
      <?php if ($city['tip'] !== ''): ?><p><?= e($city['tip']) ?></p><?php endif; ?>
      <p class="tt-links">
        <?php if ($authority = rmt_tt_source($slug)): ?>
          <a href="<?= e($authority) ?>">Official tax reference for <?= e($city['name']) ?></a>
        <?php endif; ?>
        <a href="<?= e(url('blog/' . $city['note'])) ?>">How <?= e($city['name']) ?> charges it, with sources</a>
        <?php if ($city['dest'] !== ''): ?><a data-cta="tax_travelers" href="<?= e(url('d/' . $city['dest'] . '/travelers')) ?>">See who is going to <?= e($city['name']) ?></a><?php endif; ?>
      </p>
      <?php /* Email me this calculation (2026-11-23): the answer they just got, kept, plus reminders if they add a date. */
            $ttPage = '/tourist-tax-calculator?' . http_build_query(array_filter(['city' => $slug, 'tier' => $tierKey, 'nights' => $nights, 'people' => $people, 'rooms' => $rooms, 'price' => $priceIn, 'arrival' => $arrival], static fn($v) => $v !== '' && $v !== null)); ?>
      <form method="post" action="<?= e(url('updates')) ?>" class="ma-form" id="byg" style="margin:14px 0 0;padding:12px 0 0;border-top:1px solid #e5e7eb">
        <?= csrf_field() ?>
        <input type="hidden" name="topic" value="tax"><input type="hidden" name="city" value="<?= e($slug) ?>">
        <input type="hidden" name="source" value="tax_calc"><input type="hidden" name="page" value="<?= e($ttPage) ?>">
        <input type="hidden" name="return" value="<?= e($ttPage . '#byg') ?>">
        <div class="ma-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <p style="margin:0 0 8px"><b>Email me this calculation.</b> <span class="hint">Add your trip date and we remind you 14 and 3 days before, with anything that changed. No password.</span></p>
        <div class="ma-row" style="grid-template-columns:repeat(auto-fit,minmax(170px,1fr));max-width:520px">
          <label class="ma-email">Email<input type="email" name="email" required autocomplete="email" maxlength="254" placeholder="you@example.com"></label>
          <label>Trip starts (optional)<input type="date" name="travel_date" min="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d', strtotime('+730 days'))) ?>"></label>
        </div>
        <button class="btn btn-accent btn-sm" type="submit">Email me this</button>
      </form>
    </section>
  <?php endif; ?>
  <?php if ($city): $clDest = (string) $city['dest']; $clName = (string) $city['name']; include __DIR__ . '/_checklist_cta.php'; endif; ?>

  <section class="tt-table">
    <h2>2026 tourist tax by city</h2>
    <div class="tt-scroll" role="region" tabindex="0" aria-label="2026 rates by city"><table>
      <thead><tr><th>City</th><th>2026 rate</th><th><span class="sr-only">Calculator</span></th></tr></thead>
      <tbody>
        <?php foreach ($cities as $k => $c): ?>
          <tr><td><a href="<?= e(url('blog/' . $c['note'])) ?>"><?= e($c['name']) ?></a></td><td><?= e($c['rate']) ?></td>
            <td><a href="<?= e(url('tourist-tax-calculator?city=' . $k)) ?>" aria-label="Work out <?= e($c['name']) ?>">Work it out</a></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="muted">Rates come from our <a href="<?= e(url('blog/tourist-taxes-2026')) ?>">2026 tourist tax notes</a>, which cite the city or tax office. This is an estimate: your booking is the final word.</p>
  </section>

  <?php $cmp = rmt_tt_compare(); ?>
  <section class="tt-table" id="same-trip">
    <h2>Same trip, <?= count($cmp) ?> euro cities: what the tax adds</h2>
    <p class="muted">Two adults, one room, four nights at 200 euros a night before VAT, in a four star hotel where the city charges by category (Dubrovnik in high season).</p>
    <div class="tt-scroll" role="region" tabindex="0" aria-label="Compare annual estimates"><table>
      <thead><tr><th>City</th><th>2026 tax</th><th>2027</th></tr></thead>
      <tbody>
        <?php foreach ($cmp as $r): ?>
          <tr><td><a href="<?= e(url('blog/' . $r['note'])) ?>"><?= e($r['name']) ?></a></td>
            <td><?= e(rmt_tt_money($r['now'], 'EUR')) ?></td>
            <td><?= $r['next'] !== null ? e(rmt_tt_money($r['next'], 'EUR')) . '<br><span class="muted">' . e($r['status']) . '</span>' : '<span class="muted">' . e($r['status']) . '</span>' ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="muted">Worked out from the same rates as the calculator above. VAT and booking fees are not included.</p>
    <p class="tt-links"><a href="<?= e(url('tourist-tax-2027')) ?>">Compare 2027 tourist tax changes</a> <a href="<?= e(url('tourist-tax-calculator/embed')) ?>">Put this calculator on your site</a></p>
  </section>

  <?php if (!$result): $byg = ['topic' => 'tax', 'city' => $slug, 'name' => (string) ($city['name'] ?? ''), 'source' => 'tax_calc',
                'return' => '/tourist-tax-calculator' . ($slug !== '' ? '?city=' . rawurlencode($slug) : '') . '#byg'];
        include __DIR__ . '/_byg_form.php'; endif; ?>
  <?php if ($slug !== ''): $story = ['topic' => 'tax:' . $slug, 'name' => (string) ($city['name'] ?? ''), 'return' => '/tourist-tax-calculator?city=' . rawurlencode($slug) . '#story'];
        include __DIR__ . '/_story_form.php'; endif; ?>

  <section class="tt-faq">
    <h2>Questions</h2>
    <?php foreach (rmt_tt_faq() as [$q, $a]): ?>
      <h3><?= e($q) ?></h3>
      <p><?= e($a) ?></p>
    <?php endforeach; ?>
  </section>
</div>
<script src="<?= e(rmt_asset('assets/js/tourist-tax.js')) ?>" defer></script>
