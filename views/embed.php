<?php
/**
 * A standalone page for an iframe on another site (app/embeds.php). No site layout on purpose.
 *
 * @var string $key
 * @var array $embed
 * @var string $more
 */
$guests = min(8, max(1, (int) (input('guests') ?: 2)));
$nights = min(60, max(1, (int) (input('nights') ?: 7)));
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex, follow">
<title><?= e($embed['title']) ?> | RuinMyTrip</title>
<link rel="canonical" href="<?= e(url($embed['page'])) ?>">
<style>
*{box-sizing:border-box}
body{margin:0;font:15px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#16243a;background:transparent}
.w{max-width:560px;padding:16px;background:#fff;border:1px solid #dde6f0;border-top:4px solid #00b8d9;border-radius:12px}
h1{margin:0 0 10px;font-size:18px;line-height:1.3;color:#071a35}
label{display:block;margin:0 0 10px;font-size:13px;font-weight:600;color:#52637a}
select,input{display:block;width:100%;min-height:44px;margin-top:4px;padding:9px 10px;font:inherit;font-size:16px;color:#16243a;background:#fff;border:1px solid #c3d0df;border-radius:8px}
.r{display:flex;gap:10px}.r label{flex:1;min-width:0}
button{width:100%;min-height:44px;border:0;border-radius:8px;background:#071a35;color:#fff;font:inherit;font-weight:700;cursor:pointer}
.o{margin:12px 0 0;padding:12px;background:#eef7fd;border-radius:8px}
.o b{display:block;font-size:26px;line-height:1.2;color:#071a35}.o p{margin:4px 0 0;font-size:13px}
table{width:100%;border-collapse:collapse;font-size:14px}td{padding:8px 0;border-top:1px solid #eaf0f7;vertical-align:top}td:last-child{padding-left:12px;text-align:right;font-weight:700;white-space:nowrap}
.n{margin:10px 0 0;font-size:12px;color:#52637a}a{color:#0b5f86}
.t{max-height:330px;overflow:auto;padding-right:8px}.t small{display:block;font-size:12px;color:#52637a}
.rmt-ttc{max-width:none!important;padding:0!important;border:0!important}
</style>
</head>
<body>
<div class="w">
<?php if ($key === 'tourist-tax'): ?>
  <div data-rmt-tax-calc data-city="<?= e(preg_replace('/[^a-z0-9-]/', '', (string) input('city'))) ?>"></div>
  <script src="<?= e(url('embed/tourist-tax.js')) ?>" nonce="<?= e(rmt_csp_nonce()) ?>" async></script>
  <noscript><a href="<?= e($more) ?>" target="_blank" rel="noopener">Open the tourist tax calculator</a></noscript>
<?php elseif ($key === 'cruise-gratuities'):
    [$line, $tier] = array_pad(explode('-', (string) (input('cabin') ?: 'royal-1'), 2), 2, '0');
    if (!isset(RMT_CRUISE_TIPS[$line]['tiers'][(int) $tier])) { $line = 'royal'; $tier = 1; }
    $tier = (int) $tier;
    [$label, $rate] = RMT_CRUISE_TIPS[$line]['tiers'][$tier]; ?>
  <h1><?= e($embed['title']) ?></h1>
  <form method="get" action="<?= e(url('embed/cruise-gratuities')) ?>">
    <label>Line and cabin
      <select name="cabin">
        <?php foreach (RMT_CRUISE_TIPS as $k => $l): ?><optgroup label="<?= e($l['name']) ?>">
          <?php foreach ($l['tiers'] as $i => [$n, $r]): ?><option value="<?= e($k . '-' . $i) ?>"<?= $k === $line && $i === $tier ? ' selected' : '' ?>><?= e($l['name'] . ', ' . $n . ' (' . rmt_tips_money($r) . ')') ?></option>
          <?php endforeach; ?></optgroup>
        <?php endforeach; ?>
      </select>
    </label>
    <div class="r">
      <label>Guests<input type="number" name="guests" min="1" max="8" value="<?= $guests ?>" required></label>
      <label>Nights<input type="number" name="nights" min="1" max="60" value="<?= $nights ?>" required></label>
    </div>
    <button type="submit">Work it out</button>
  </form>
  <div class="o"><b><?= e(rmt_tips_money(rmt_tips_total($rate, $guests, $nights))) ?></b>
    <p><?= e(RMT_CRUISE_TIPS[$line]['name'] . ', ' . $label) ?>: <?= e(rmt_tips_money($rate)) ?> a day x <?= $guests ?> guest<?= $guests === 1 ? '' : 's' ?> x <?= $nights ?> night<?= $nights === 1 ? '' : 's' ?>.</p></div>
  <p class="n">Rates read on each line's own page, <?= e(date('j F Y', strtotime(RMT_CRUISE_TIPS_READ))) ?>. <a href="<?= e($more) ?>" target="_blank" rel="noopener">Sources and every line on RuinMyTrip</a></p>
<?php elseif ($key === 'travel-fees-2027'):
    $type = (string) input('type');
    if (!isset(RMT_TFI_TYPES[$type])) $type = 'tax2027';
    $fees = array_filter(rmt_tfi_sorted(RMT_TFI_DEFAULT, 'high'), static fn($r) => $r['type'] === $type); ?>
  <h1><?= e($embed['title']) ?></h1>
  <form method="get" action="<?= e(url('embed/travel-fees-2027')) ?>">
    <label>Charge
      <select name="type"><?php foreach (RMT_TFI_TYPES as $k => $label): ?><option value="<?= e($k) ?>"<?= $k === $type ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
    </label>
    <button type="submit">Show</button>
  </form>
  <div class="o"><p><strong>Cost for a family of 4 (7 nights)</strong></p>
    <div class="t" tabindex="0" role="region" aria-label="Rates"><table><?php foreach ($fees as $r): ?><tr><td><?= e($r['place']) ?><small><?= e($r['rate']) ?></small></td><td><?= e(rmt_tfi_range($r['cost'])) ?></td></tr><?php endforeach; ?></table></div></div>
  <p class="n">Two adults, two children, one $<?= RMT_TFI_DEFAULT['price'] ?> room a night, or one port call. Checked <?= e(date('j F Y', (int) strtotime(RMT_TFI_CHECKED))) ?>. <a href="<?= e($more) ?>" target="_blank" rel="noopener">Sources and your own trip on RuinMyTrip</a></p>
<?php else:
    $port = (string) input('port');
    if (!isset(RMT_CRUISE_FEES[$port])) $port = (string) array_key_first(RMT_CRUISE_FEES);
    $f = RMT_CRUISE_FEES[$port]; ?>
  <h1><?= e($embed['title']) ?></h1>
  <form method="get" action="<?= e(url('embed/cruise-port-fees')) ?>">
    <label>Where the ship stops
      <select name="port"><?php foreach (RMT_CRUISE_FEES as $k => $p): ?><option value="<?= e($k) ?>"<?= $k === $port ? ' selected' : '' ?>><?= e($p['place']) ?></option><?php endforeach; ?></select>
    </label>
    <button type="submit">Show the fee</button>
  </form>
  <div class="o"><table><?php foreach ($f['rows'] as [$when, $amount]): ?><tr><td><?= e($when) ?></td><td><?= e($amount) ?></td></tr><?php endforeach; ?></table>
    <p>Charged <?= e($f['unit']) ?>.</p></div>
  <p class="n">Source: <a href="<?= e($f['source']) ?>" target="_blank" rel="nofollow noopener"><?= e($f['source_name']) ?></a>. <a href="<?= e($more . '#' . $port) ?>" target="_blank" rel="noopener">Rules and exemptions on RuinMyTrip</a></p>
<?php endif; ?>
</div>
</body>
</html>
