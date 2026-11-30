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
    <p class="muted">Pick a city and see what its 2026 tourist tax adds to your stay. No account needed.</p>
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
      <label><span>Nights</span><input type="number" name="nights" min="1" max="60" value="<?= e((string) $nights) ?>" inputmode="numeric"></label>
      <?php if ($needs['people']): ?>
        <label><span>People who pay</span><input type="number" name="people" min="1" max="20" value="<?= e((string) $people) ?>" inputmode="numeric"></label>
      <?php endif; ?>
      <?php if ($needs['rooms']): ?>
        <label><span>Rooms</span><input type="number" name="rooms" min="1" max="10" value="<?= e((string) $rooms) ?>" inputmode="numeric"></label>
      <?php endif; ?>
      <?php if ($needs['price']): ?>
        <label class="tt-wide"><span><?= $needs['per_person_price'] ? 'Price per person per night' : 'Room price per night' ?> (<?= e($city['cur']) ?>)</span>
          <input type="number" name="price" min="0" step="any" value="<?= e($priceIn) ?>" inputmode="decimal" required></label>
      <?php endif; ?>
    <?php endif; ?>
    <button class="btn btn-accent tt-wide" type="submit"><?= $city ? 'Work it out' : 'Next' ?></button>
  </form>

  <?php if ($result): ?>
    <section class="tt-result card" aria-live="polite">
      <p class="tt-kicker"><?= e($city['name']) ?> tourist tax for this stay</p>
      <p class="tt-total"><?= e(rmt_tt_money($result['total'], $city['cur'])) ?></p>
      <p class="muted"><?= e(rmt_tt_money($result['per_night'], $city['cur'])) ?> a night for <?= e((string) $result['paid_nights']) ?> <?= $result['paid_nights'] === 1 ? 'night' : 'nights' ?><?php if ($result['paid_nights'] < $result['nights']): ?>. <?= e($city['name']) ?> stops charging after <?= e((string) $result['paid_nights']) ?>, so the rest of your <?= e((string) $result['nights']) ?> nights are free of it<?php endif; ?>.</p>
      <?php if ($city['tip'] !== ''): ?><p><?= e($city['tip']) ?></p><?php endif; ?>
      <p class="tt-links">
        <a href="<?= e(url('blog/' . $city['note'])) ?>">How <?= e($city['name']) ?> charges it, with sources</a>
        <?php if ($city['dest'] !== ''): ?><a href="<?= e(url('d/' . $city['dest'])) ?>">See who is going to <?= e($city['name']) ?></a><?php endif; ?>
      </p>
      <?php /* Email me this calculation (2026-11-23): the answer they just got, kept, plus reminders if they add a date. */
            $ttPage = '/tourist-tax-calculator?' . http_build_query(array_filter(['city' => $slug, 'tier' => $tierKey, 'nights' => $nights, 'people' => $people, 'rooms' => $rooms, 'price' => $priceIn], static fn($v) => $v !== '' && $v !== null)); ?>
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
    <div class="tt-scroll"><table>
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
    <div class="tt-scroll"><table>
      <thead><tr><th>City</th><th>Tax now</th><th>2027</th></tr></thead>
      <tbody>
        <?php foreach ($cmp as $r): ?>
          <tr><td><a href="<?= e(url('blog/' . $r['note'])) ?>"><?= e($r['name']) ?></a></td>
            <td><?= e(rmt_tt_money($r['now'], 'EUR')) ?></td>
            <td><?= $r['next'] !== null ? e(rmt_tt_money($r['next'], 'EUR')) . '<br><span class="muted">' . e($r['status']) . '</span>' : '<span class="muted">' . e($r['status']) . '</span>' ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="muted">Worked out from the same rates as the calculator above. VAT and booking fees are not included.</p>
    <p class="tt-links"><a href="<?= e(url('tourist-tax-2027')) ?>">Every European tourist tax change for 2027, ranked</a> <a href="<?= e(url('tourist-tax-calculator/embed')) ?>">Put this calculator on your site</a></p>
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
