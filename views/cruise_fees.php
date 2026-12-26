<?php
/** Cruise port fees page (app/cruise_fees.php). */
?>
<style>.cf-table{width:100%;table-layout:auto}.tt-table .cf-table td:first-child,.cf-table td,.cf-table th{white-space:normal;word-break:normal;overflow-wrap:normal}.cf-table .cf-n{white-space:nowrap;text-align:right}</style>
<div class="wrap tt">
  <header class="tt-head">
    <p class="tt-kicker">Free travel tool</p>
    <h1>Cruise port fees 2026</h1>
    <p class="muted">Some countries and cities now charge cruise passengers per port, per day or per departure. Your line usually adds it to your onboard account, so it shows up on the last night, not in the fare. <a href="<?= e(url('trip-claim-checker?problem=cruise')) ?>">Ship skipped a port?</a></p>
  </header>
  <?php $embedKey = 'cruise-port-fees'; include __DIR__ . '/_embed_button.php'; ?>

  <?php foreach (RMT_CRUISE_FEES as $k => $f): ?>
    <section class="tt-table" id="<?= e($k) ?>">
      <h2><?= e($f['place']) ?></h2>
      <div class="tt-scroll"><table class="cf-table">
        <thead><tr><th>When it applies</th><th>Amount</th></tr></thead>
        <tbody>
          <?php foreach ($f['rows'] as [$when, $amount]): ?>
            <tr><td><?= e($when) ?></td><td class="cf-n"><?= e($amount) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
      <p><strong>Charged <?= e($f['unit']) ?>.</strong> <?= e($f['note']) ?></p>
      <p class="muted">Source: <a href="<?= e($f['source']) ?>" rel="nofollow noopener" target="_blank"><?= e($f['source_name']) ?></a>.</p>
    </section>
  <?php endforeach; ?>

  <section class="tt-table">
    <h2>Before you sail</h2>
    <p>Each amount was read on the official page linked under it on <?= e(date('j F Y', strtotime(RMT_CRUISE_FEES_READ))) ?>, unless its note gives a later date. Places change these charges, so your booking and your line's notices are the final word.</p>
    <p>Daily crew charges are a separate line on the same bill: <a href="<?= e(url('cruise-gratuities')) ?>">see what your line adds per day</a>. Already booked? <a href="<?= e(url('cruise-planner')) ?>">Get a dated checklist for your sailing</a>, free, no account.</p>
  </section>

  <section class="tt-faq">
    <h2>Questions</h2>
    <?php foreach (rmt_fees_faq() as [$q, $a]): ?>
      <h3><?= e($q) ?></h3>
      <p><?= e($a) ?></p>
    <?php endforeach; ?>
  </section>
</div>
