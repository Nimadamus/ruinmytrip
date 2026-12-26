<?php
/**
 * @var string $line
 * @var int $tier
 * @var int $guests
 * @var int $nights
 * @var ?array $result
 */
?>
<style>.ct-table .ct-n,.ct-table th{white-space:nowrap}.ct-table td{word-break:normal;overflow-wrap:normal}@media (max-width:480px){.ct-table .ct-wk{display:none}}</style>
<div class="wrap tt">
  <header class="tt-head">
    <p class="tt-kicker">Free travel tool</p>
    <h1>Cruise gratuity calculator</h1>
    <p class="muted">Most big lines add a daily crew charge to your onboard account for every guest. Pick your line and cabin to see what it comes to for your trip.</p>
  </header>

  <form class="tt-form card" method="get" action="<?= e(url('cruise-gratuities')) ?>">
    <label class="tt-wide"><span>Line and cabin</span>
      <select name="cabin" required>
        <option value="">Choose your line and cabin</option>
        <?php foreach (RMT_CRUISE_TIPS as $k => $l): ?>
          <optgroup label="<?= e($l['name']) ?>">
            <?php foreach ($l['tiers'] as $i => [$label, $rate]): ?>
              <option value="<?= e($k . '-' . $i) ?>"<?= $line === $k && $tier === $i ? ' selected' : '' ?>><?= e($l['name'] . ', ' . $label . ' (' . rmt_tips_money($rate) . ' a day)') ?></option>
            <?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
      </select>
    </label>
    <label><span>Guests in the cabin</span>
      <input type="number" name="guests" min="1" max="8" value="<?= (int) $guests ?>" required>
    </label>
    <label><span>Nights</span>
      <input type="number" name="nights" min="1" max="60" value="<?= (int) $nights ?>" required>
    </label>
    <button class="btn btn-primary tt-wide" type="submit">Work it out</button>
  </form>

  <?php $embedKey = 'cruise-gratuities'; include __DIR__ . '/_embed_button.php'; ?>

  <?php if ($result): ?>
    <section class="card cp-card" aria-live="polite">
      <h2><?= e(rmt_tips_money($result['total'])) ?> in gratuities</h2>
      <p><?= e($result['line']) ?>, <?= e($result['tier']) ?>: <?= e(rmt_tips_money($result['rate'])) ?> a day x <?= (int) $guests ?> guest<?= $guests === 1 ? '' : 's' ?> x <?= (int) $nights ?> night<?= $nights === 1 ? '' : 's' ?>.</p>
      <p class="muted"><?= e(RMT_CRUISE_TIPS[$line]['extra']) ?> Check your booking: some fares and packages already include gratuities, and kids' rules differ by line.</p>
    </section>
  <?php endif; ?>

  <section class="tt-table">
    <h2>Daily gratuities by cruise line, per guest</h2>
    <div class="tt-scroll"><table class="ct-table">
      <thead><tr><th>Line</th><th>Cabin</th><th>Per day</th><th class="ct-wk">Week for 2</th></tr></thead>
      <tbody>
        <?php foreach (RMT_CRUISE_TIPS as $k => $l): foreach ($l['tiers'] as $i => [$label, $rate]): ?>
          <tr><td><?= $i === 0 ? '<a href="' . e($l['source']) . '" rel="nofollow noopener" target="_blank">' . e($l['name']) . '</a>' : '' ?></td>
            <td><?= e($label) ?></td><td class="ct-n"><?= e(rmt_tips_money($rate)) ?></td><td class="ct-n ct-wk"><?= e(rmt_tips_money(rmt_tips_total($rate, 2, 7))) ?></td></tr>
        <?php endforeach; endforeach; ?>
      </tbody>
    </table></div>
    <p class="muted">Week for 2 means 7 nights, 2 guests. Each rate comes from the line's own US page (linked on its name), read <?= e(date('j F Y', strtotime(RMT_CRUISE_TIPS_READ))) ?>. Lines change these amounts, so your booking is the final word.</p>
  </section>

  <section class="tt-table">
    <h2>Other charges and rules by line</h2>
    <ul>
      <?php foreach (RMT_CRUISE_TIPS as $l): ?>
        <li><strong><?= e($l['name']) ?>:</strong> <?= e($l['extra']) ?></li>
      <?php endforeach; ?>
    </ul>
    <p>Ports add their own charges too: <a href="<?= e(url('cruise-port-fees')) ?>">see cruise port fees by country</a>, or <a href="<?= e(url('2027-travel-fees-index')) ?>">every line and port in one table</a>.</p>
    <p>Already booked? <a href="<?= e(url('cruise-planner')) ?>">Get a dated checklist for your sailing</a>, free, no account.</p>
  </section>

  <section class="tt-faq">
    <h2>Questions</h2>
    <?php foreach (rmt_tips_faq() as [$q, $a]): ?>
      <h3><?= e($q) ?></h3>
      <p><?= e($a) ?></p>
    <?php endforeach; ?>
  </section>
</div>
