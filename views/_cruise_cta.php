<?php
/**
 * The cruise checklist planner (/cruise-planner), offered on cruise port cities and cruise notes
 * (2026-12-08). Organic visitors land on city pages and tax notes, not on /buddies; this is the one
 * door from those pages to the planner.
 *
 * @var string $ccName  port or city name, may be ''
 * Cruise port cities: RMT_CRUISE_PORTS in app/cruise_plan.php.
 *
 * @var string $ccFrom  where it is shown, for the CTA label: city | blog
 */
$ccName = (string) ($ccName ?? '');
$ccFrom = (string) ($ccFrom ?? 'city');
?>
<section class="card cc-cta" style="margin:18px 0;border-left:4px solid #1f5fa8"><div class="card-body">
  <h2 class="h-card" style="margin:0 0 6px"><?= $ccName !== '' ? 'On a cruise that stops in ' . e($ccName) . '?' : 'Booked a cruise?' ?></h2>
  <p class="hint" style="margin:0 0 10px">Pick your ship and sail date and get a dated checklist: what to sort 90, 30 and 7 days before you board, through sailing day. Free, no account needed.</p>
  <a class="v2-btn v2-btn-primary btn btn-primary" style="color:#fff" data-cta="cruise_planner_<?= e($ccFrom) ?>" href="<?= e(url('cruise-planner')) ?>">Make my cruise checklist</a>
</div></section>
