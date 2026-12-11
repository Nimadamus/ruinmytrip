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
    <button class="btn btn-primary tt-wide" type="submit">Make my checklist</button>
  </form>

  <?php if (($ship !== '' || $date !== '') && !$ok): ?>
    <p class="muted">Add your ship and a sail day as a full date to see your list.</p>
  <?php endif; ?>

  <?php if ($ok): ?>
    <section class="card cp-card" data-cp data-cp-key="<?= e($storeKey) ?>">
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
          <a class="cp-room" href="<?= e(url(ltrim($path, '/'))) ?>"><?= $members ? 'See who is on it' : 'Open the room and be first' ?></a></p>
      <?php endif; ?>
      <?php $lk = rmt_cp_line($ship); if ($lk !== null && $days >= 0): $r = RMT_CRUISE_LINE_RULES[$lk]; ?>
        <div class="cp-line">
          <h3><?= e($r['name']) ?> final payment dates for this sail day</h3>
          <ul class="cp-list">
            <?php foreach ($r['rows'] as [$who, $before]): ?>
              <li><?= e($who) ?>: <strong><?= e((new DateTimeImmutable($date))->modify('-' . $before . ' days')->format('j M Y')) ?></strong>
                <span class="muted">(<?= (int) $before ?> days before)</span></li>
            <?php endforeach; ?>
          </ul>
          <?php if ($r['note'] !== ''): ?><p class="muted"><?= e($r['note']) ?></p><?php endif; ?>
          <?php if ($r['checkin'] !== ''): ?><p><?= e($r['checkin']) ?> <a href="<?= e($r['checkin_source']) ?>" rel="noopener" style="text-decoration:underline">Check in page</a></p><?php endif; ?>
          <p class="muted">From <a href="<?= e($r['source']) ?>" rel="noopener"><?= e($r['name']) ?>'s US policy page</a>, read <?= e((new DateTimeImmutable(RMT_CRUISE_RULES_READ))->format('j M Y')) ?>. Group, charter and non US bookings can differ, and your booking confirmation decides.</p>
        </div>
      <?php endif; ?>
      <?php foreach ($stages as $i => $s): ?>
        <h3<?= $i === $cur ? ' aria-current="step"' : '' ?>><?= e($s['label']) ?><?= $i === $cur ? ' (you are here)' : '' ?>
          <?php if ($s['from'] < 90000): $d = (new DateTimeImmutable($date))->modify('-' . $s['from'] . ' days')->format('j M Y'); ?>
            <small class="muted">from <?= e($d) ?></small><?php endif; ?></h3>
        <ul class="cp-list">
          <?php foreach ($s['items'] as $it): ?>
            <li>
              <label><input type="checkbox" data-cp-item="<?= e($it[0]) ?>"><strong><?= e($it[1]) ?></strong></label>
              <div class="muted"><?= e($it[2]) ?></div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endforeach; ?>
      <p class="muted">Ticks stay in this browser only. This list tells you what to check; the terms of your booking and your cruise line's own pages decide what applies to you.</p>
    </section>
    <script src="<?= e(rmt_asset('assets/js/cruise-plan.js')) ?>" defer></script>
  <?php else: ?>
    <?php /* Before a ship and date are entered the page still carries the whole list, undated, so a
             reader (and a search engine) sees what the tool gives before typing anything. */ ?>
    <section class="card cp-card cp-preview">
      <h2>The cruise checklist, stage by stage</h2>
      <p>This is the list the planner dates for you. Add your ship and sail day above and each stage gets its start date, a count of days left and boxes to tick.</p>
      <?php foreach ($stages as $s): ?>
        <h3><?= e($s['label']) ?></h3>
        <ul class="cp-list">
          <?php foreach ($s['items'] as $it): ?>
            <li><strong><?= e($it[1]) ?></strong>
              <div class="muted"><?= e($it[2]) ?></div></li>
          <?php endforeach; ?>
        </ul>
      <?php endforeach; ?>
      <p class="muted">This list tells you what to check; the terms of your booking and your cruise line's own pages decide what applies to you.</p>
    </section>
    <section class="card cp-card">
      <h2>Already booked? Meet the people on your sailing</h2>
      <p>Every ship and sail day has its own room. Members on the same sailing can plan a port day or share a tour, and nobody sees your cabin or contact details.</p>
      <p><a class="btn btn-ghost" href="<?= e(url('buddies/cruise')) ?>" data-cta="planner_cruise_buddies">Find cruise buddies</a></p>
    </section>
  <?php endif; ?>
  <p class="muted">Budgeting for the trip? <a href="<?= e(url('cruise-gratuities')) ?>" data-cta="planner_gratuities">See what your line adds in daily gratuities</a>.</p>
</div>
