<?php
/**
 * @var string $ship
 * @var string $date
 * @var bool $ok
 * @var ?int $days
 * @var array $members
 * @var ?string $path
 */
$stages = rmt_cp_stages();
$cur = $ok && $days !== null ? rmt_cp_stage_index($days) : -1;
$storeKey = $ok ? 'rmt-cp:' . rmt_sailing_ship_slug($ship) . ':' . $date : '';
?>
<div class="wrap tt">
  <header class="tt-head">
    <p class="tt-kicker">Free travel tool</p>
    <h1>Cruise countdown planner</h1>
    <p class="muted">Enter your ship and the day it sails. You get a dated checklist of what to check and decide before you go. No account needed.</p>
  </header>

  <form class="tt-form card" method="get" action="<?= e(url('cruise-planner')) ?>">
    <label class="tt-wide"><span>Ship</span>
      <input type="text" name="ship" maxlength="60" value="<?= e($ship) ?>" placeholder="For example Norwegian Encore" required>
    </label>
    <label class="tt-wide"><span>Sail day</span>
      <input type="date" name="date" value="<?= e($date) ?>" required>
    </label>
    <button class="btn" type="submit">Make my checklist</button>
  </form>

  <?php if (($ship !== '' || $date !== '') && !$ok): ?>
    <p class="muted">Add your ship and a sail day as a full date to see your list.</p>
  <?php endif; ?>

  <?php if ($ok): ?>
    <section class="card" data-cp data-cp-key="<?= e($storeKey) ?>">
      <h2><?= e($ship) ?>, <?= e(rmt_sailing_date_label($date)) ?></h2>
      <p>
        <?php if ($days > 0): ?><strong><?= (int) $days ?> day<?= $days === 1 ? '' : 's' ?> to go.</strong>
        <?php elseif ($days === 0): ?><strong>It sails today.</strong>
        <?php else: ?><strong>This sailing has left.</strong> Pick a future day for a useful list.<?php endif; ?>
        <span class="muted" data-cp-count></span>
      </p>
      <?php if ($path !== null): ?>
        <p><?php if ($members): ?><strong><?= count($members) ?> member<?= count($members) === 1 ? ' is' : 's are' ?> on this sailing.</strong>
          <?php else: ?>Nobody has joined this sailing yet.<?php endif; ?>
          <a href="<?= e(url(ltrim($path, '/'))) ?>"><?= $members ? 'See who is on it' : 'Open the room and be first' ?></a></p>
      <?php endif; ?>
      <?php foreach ($stages as $i => $s): ?>
        <h3<?= $i === $cur ? ' aria-current="step"' : '' ?>><?= e($s['label']) ?><?= $i === $cur ? ' (you are here)' : '' ?>
          <?php if ($s['from'] < 90000): $d = (new DateTimeImmutable($date))->modify('-' . $s['from'] . ' days')->format('j M Y'); ?>
            <small class="muted">from <?= e($d) ?></small><?php endif; ?></h3>
        <ul class="tt-list" style="list-style:none;padding-left:0">
          <?php foreach ($s['items'] as $it): ?>
            <li style="margin:.6rem 0">
              <label><input type="checkbox" data-cp-item="<?= e($it[0]) ?>"> <strong><?= e($it[1]) ?></strong></label>
              <div class="muted" style="margin-left:1.6rem"><?= e($it[2]) ?></div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endforeach; ?>
      <p class="muted">Ticks stay in this browser only. This list tells you what to check; the terms of your booking and your cruise line's own pages decide what applies to you.</p>
    </section>
    <script src="<?= e(rmt_asset('assets/js/cruise-plan.js')) ?>" defer></script>
  <?php endif; ?>
</div>
