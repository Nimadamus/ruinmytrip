<?php /** @var array $reviews @var bool $mine @var string $cat @var string $sort @var ?array $me */ ?>
<?php
$reviewCity = $reviewCity ?? null;
$membersOnly = $membersOnly ?? false;
$reviewPath = static function (array $changes) use ($reviewCity, $membersOnly, $sort, $cat): string {
    $query = http_build_query(array_filter($changes + [
        'city' => $reviewCity['slug'] ?? '', 'source' => $membersOnly ? 'travelers' : '',
        'sort' => $sort === 'helpful' ? $sort : '', 'category' => $cat,
    ]));
    return url('reviews' . ($query === '' ? '' : '?' . $query));
};
$writePath = url('review/new' . ($reviewCity ? '?destination=' . (int) $reviewCity['id'] : ''));
?>
<section class="block"><div class="wrap">
  <div class="section-head">
    <div>
      <h1><?= $mine ? 'Your reviews' : 'Traveler reviews' ?></h1>
      <p class="muted"><?= $mine
        ? 'Everything you have written, including drafts only you can see.'
        : 'Honest reviews of destinations, stays, food, attractions and experiences.' ?></p>
      <?php if (!$mine) { $purposeHere = 'reviews'; include __DIR__ . '/_site_purpose.php'; } ?>
    </div>
    <a class="btn btn-accent btn-sm" href="<?= e($writePath) ?>">Write a Review</a>
  </div>

  <?php if (!$mine): ?>
    <form role="search" aria-label="Find reviews" class="trip-filter review-search" method="get" action="<?= e(url('reviews')) ?>">
      <label>Destination
        <select name="city">
          <option value="">All destinations</option>
          <?php foreach ($reviewCities as $rc): ?>
            <option value="<?= e($rc['slug']) ?>"<?= $reviewCity === $rc ? ' selected' : '' ?>><?= e($rc['name'] . ', ' . $rc['country']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Written by
        <select name="source">
          <option value="">Everyone, including editors</option>
          <option value="travelers"<?= $membersOnly ? ' selected' : '' ?>>Travelers only</option>
        </select>
      </label>
      <?php if ($cat): ?><input type="hidden" name="category" value="<?= e($cat) ?>"><?php endif; ?>
      <?php if ($sort === 'helpful'): ?><input type="hidden" name="sort" value="helpful"><?php endif; ?>
      <button type="submit" class="btn btn-primary">Find reviews</button>
      <?php if ($reviewCity || $membersOnly || $cat || $sort === 'helpful'): ?><a class="btn btn-ghost" href="<?= e(url('reviews')) ?>">Reset</a><?php endif; ?>
    </form>
    <?php if ($reviewCity): ?>
      <nav class="trip-shortcuts" aria-label="Destination links">
        <a data-cta="hub_city" href="<?= e(url('d/'.$reviewCity['slug'])) ?>"><?= e($reviewCity['name']) ?> travel guide</a>
        <?php if (rmt_social_on('meetups', $reviewCity['slug'])): ?>
          <a data-cta="city_locals" href="<?= e(url('hosts-locals/destinations/'.$reviewCity['slug'])) ?>">Meet locals in <?= e($reviewCity['name']) ?></a>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
  <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:18px">
    <?php if (!$mine): ?>
      <a class="chip" href="<?= e($reviewPath(['category'=>''])) ?>" style="<?= $cat==='' ? 'background:var(--ink);color:#fff' : '' ?>">All</a>
      <?php foreach (RMT_REVIEW_CATEGORIES as $c): ?>
        <a class="chip" href="<?= e($reviewPath(['category'=>$c])) ?>"
           style="<?= $cat===$c ? 'background:var(--ink);color:#fff' : '' ?>"><?= e(ucfirst($c)) ?></a>
      <?php endforeach; ?>
    <?php endif; ?>
    <?php if ($me): ?>
      <a class="chip" href="<?= e(url($mine ? 'reviews' : 'reviews?mine=1')) ?>"
         style="<?= $mine ? 'background:var(--ink);color:#fff' : '' ?>"><?= $mine ? 'All reviews' : 'My reviews & drafts' ?></a>
    <?php endif; ?>
  </div>

  <?php if (!$mine): ?>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin:-6px 0 18px">
      <span class="muted" style="font-size:.9rem;align-self:center">Sort:</span>
      <a class="chip" href="<?= e($reviewPath(['sort'=>''])) ?>" style="<?= $sort==='new' ? 'background:var(--ink);color:#fff' : '' ?>">Newest</a>
      <a class="chip" href="<?= e($reviewPath(['sort'=>'helpful'])) ?>" style="<?= $sort==='helpful' ? 'background:var(--ink);color:#fff' : '' ?>">Most helpful</a>
    </div>
  <?php endif; ?>

  <?php if (!$reviews): ?>
    <div class="empty-cta">
      <h3><?= $mine ? 'You have not written a review yet.' : 'Visited recently? Help the next traveler.' ?></h3>
      <p class="muted" style="margin:0"><?= $mine
        ? 'Start with the last trip you took. The bad parts are the useful parts.'
        : 'No published reviews match these filters yet. Try a wider search or share what you experienced.' ?></p>
      <p style="margin:16px 0 0"><a class="btn btn-accent" href="<?= e($writePath) ?>">Share your experience</a></p>
    </div>
  <?php elseif (!$mine): ?>
    <p class="hint" style="margin:-6px 0 16px">Reviews marked <?= rmt_editorial_badge('review') ?> are written by our own team from research, never counted in a destination's community rating.</p>
  <?php endif; ?>

  <div class="grid" style="gap:14px">
    <?php foreach ($reviews as $r): ?>
      <?php $href = url('review/'.(int)$r['id'].'/'.($r['slug'] ?: rmt_review_slug($r))); ?>
      <article class="card"><div class="card-body">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px">
          <?php if (rmt_is_editorial($r)): ?>
            <span>Researched by RuinMyTrip</span>
          <?php else: ?>
            <span class="stars" role="img" aria-label="<?= (int) $r['rating'] ?> out of 5 stars"><?= stars((int)$r['rating']) ?></span>
          <?php endif; ?>
          <span style="display:flex;gap:6px;align-items:center">
            <?php if ($r['status'] === 'draft'): ?>
              <span class="chip" style="background:#fef3c7;color:#92400e">Draft</span>
            <?php elseif (in_array($r['status'], ['hidden','removed'], true)): ?>
              <span class="chip" style="background:#fee2e2;color:#b42318"><?= e(ucfirst($r['status'])) ?></span>
            <?php endif; ?>
            <?php if (rmt_is_editorial($r)): ?><?= rmt_editorial_badge('review') ?>
            <?php elseif (show_verified($r)): ?><span class="verified">Verified</span><?php endif; ?>
          </span>
        </div>
        <h2 class="h-card" style="margin:.35rem 0 .2rem">
          <a href="<?= e($href) ?>"><?= e($r['title'] ?: $r['subject_name']) ?></a>
        </h2>
        <p class="muted" style="margin:0">
          <?= e($r['subject_name']) ?> · <span style="text-transform:capitalize"><?= e($r['subject_type']) ?></span>
          <?php if ($r['dest_name']): ?> · <?= e($r['dest_name']) ?><?php endif; ?>
        </p>
        <p style="margin:.5rem 0 0"><?= e(mb_strimwidth((string)$r['body'], 0, 160, '…')) ?></p>
        <div class="meta-row" style="justify-content:space-between">
          <span><?= rmt_is_editorial($r) ? e(rmt_editorial_name()) : '@'.e($r['author']['username'] ?? 'traveler') ?> · <?= e(ago((string)$r['created_at'])) ?><?php if (!empty($r['useful_count'])): ?> · 👍 <?= (int)$r['useful_count'] ?> found this useful<?php endif; ?><?php if (rmt_review_is_stale($r)): ?> · <span class="hint">⏳ may be outdated</span><?php endif; ?></span>
          <?php if (rmt_review_can_edit($r, $me)): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('review/'.(int)$r['id'].'/edit')) ?>">Edit</a>
          <?php endif; ?>
        </div>
      </div></article>
    <?php endforeach; ?>
  </div>
</div></section>
