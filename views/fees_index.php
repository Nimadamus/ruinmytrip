<?php
/**
 * The 2027 travel fees index (app/fees_index.php).
 * @var list<array> $rows rows with 'cost', already in the asked order
 * @var array $in nights, adults, kids, price
 * @var string $sort
 * @var string $type '' for all
 * @var array{0:string,1:string} $pair the two rows compared
 * @var list<array> $faq
 * @var list<array> $pending
 */
$d = static fn(string $x): string => date('j M Y', (int) strtotime($x));
$byId = array_column($rows, null, 'id');
$counts = array_count_values(array_column($rows, 'type'));
$max = max(1, ...array_map(static fn($r) => $r['cost'][1], $rows));
$th = static fn(string $key, string $label, string $now, string $dir): string => '<th scope="col"' . ($now !== '' ? ' aria-sort="' . $now . '"' : '') . '><button type="button" data-sort="' . $dir . '">' . $label . '</button></th>';
?>
<style>
.fi{max-width:1160px}
.fi-top{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,400px);gap:24px 40px;align-items:start}
.fi-facts{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:22px 0 0;padding:0;list-style:none}
.fi-facts li{padding:14px 0 0;border-top:3px solid var(--fi-c)}
.fi-facts b{display:block;font-size:1.7rem;line-height:1.1;color:var(--ink)}
.fi-facts span{font-size:.86rem;color:var(--muted)}
.fi-tax2027{--fi-c:#0b5f86}.fi-ushotel{--fi-c:#b45309}.fi-cruise{--fi-c:#0f766e}.fi-port{--fi-c:#7c3aed}
.fi-calc{padding:20px;overflow:visible}
.fi-calc h2{margin:0 0 4px;font-size:1.25rem}
.fi-calc .muted{margin:0 0 14px;font-size:.9rem}
.fi-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.fi label{display:flex;flex-direction:column;gap:5px;font-weight:600;font-size:.9rem;min-width:0}
.fi select,.fi input{width:100%;min-height:44px;padding:8px 10px;border:1px solid var(--line);border-radius:10px;background:var(--card);color:var(--text);font:inherit}
.fi-calc .btn{width:100%;margin-top:14px}
.fi-vs{margin:30px 0 0;padding:20px;overflow:visible}
.fi-vs h2{margin:0 0 12px;font-size:1.25rem}
.fi-pair{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}
.fi-pair output{display:block;margin-top:10px;font-size:1.9rem;font-weight:750;line-height:1.15;color:var(--ink)}
.fi-pair small{display:block;margin-top:2px;color:var(--muted)}
.fi-say{margin:14px 0 0;padding-top:14px;border-top:1px solid var(--line);font-weight:600}
.fi-bar{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;justify-content:space-between;margin:14px 0}
.fi-bar label{flex:0 1 230px}
.fi-pick{display:flex;flex-wrap:wrap;gap:12px;flex:1 1 480px}
.fi-t{width:100%;border-collapse:collapse}
.fi-t th{padding:0 10px 8px;text-align:left;font-size:.86rem;border-bottom:2px solid var(--line);white-space:nowrap}
.fi-t th button{all:unset;cursor:pointer;font-weight:700;min-height:32px}
.fi-t th button:focus-visible{outline:2px solid var(--brand);outline-offset:2px}
.fi-t th button::after{content:"\2195";margin-left:6px;color:var(--muted);font-weight:400}
.fi-t th[aria-sort=ascending] button::after{content:"\2191";color:inherit}
.fi-t th[aria-sort=descending] button::after{content:"\2193";color:inherit}
.fi-t td{padding:14px 10px;border-bottom:1px solid var(--line);vertical-align:top;font-size:.93rem;overflow-wrap:normal}
.fi-t tr{scroll-margin-top:90px}
.fi-t tr:target td{background:var(--tint)}
.fi-t td b{color:var(--ink)}
.fi-t small{display:block;color:var(--muted);font-size:.83rem;line-height:1.4;margin-top:3px}
.fi-t a{text-decoration:underline;text-underline-offset:2px}
.fi-tag{display:inline-block;margin-top:6px;padding:2px 8px;border-radius:99px;border:1px solid var(--fi-c);font-size:.75rem;font-weight:650;white-space:nowrap}
.fi-c-place{width:20%}.fi-c-rate{width:34%}.fi-c-when{width:13%}.fi-c-cost{width:14%;white-space:nowrap}
.fi-c-cost b{font-size:1.05rem}
.fi-c-cost i{display:block;height:5px;margin-top:8px;border-radius:3px;background:var(--fi-c);min-width:2px}
.fi-cite{padding:20px;margin:34px 0 0}
.fi-cite h2{margin:0 0 6px;font-size:1.25rem}
.fi-cite blockquote{margin:12px 0;padding:10px 14px;border-left:3px solid var(--line);overflow-wrap:anywhere}
.fi-cite .em-bar{margin:0}
.fi-acts{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
.fi-text{max-width:760px}
.fi-text p{margin:0 0 12px}
.fi-text p a,.fi-text li a{text-decoration:underline;text-underline-offset:2px}
@media (max-width:900px){.fi-top{grid-template-columns:minmax(0,1fr)}}
@media (max-width:720px){
 .fi-facts{grid-template-columns:repeat(2,minmax(0,1fr))}
 .fi-pick label{flex:1 1 130px}
 .fi-pair{gap:12px}.fi-pair output{font-size:1.35rem}
 .fi-t thead{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}
 .fi-t,.fi-t tbody{display:block}
 .fi-t tr{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:6px 14px;padding:16px 0;border-bottom:1px solid var(--line)}
 .fi-t tr[hidden]{display:none}
 .fi-t td{display:block;width:auto;padding:0;border:0}
 .fi-c-place{grid-area:1/1}.fi-c-cost{grid-area:1/2;text-align:right}
 .fi-c-rate,.fi-c-when,.fi-c-src{grid-column:1/-1}
}
</style>
<div class="wrap tt fi" data-fi>
  <div class="fi-top">
    <header class="tt-head">
      <p class="tt-kicker">Annual index, checked <?= e(date('j F Y', (int) strtotime(RMT_TFI_CHECKED))) ?></p>
      <h1><?= e(RMT_TFI_NAME) ?></h1>
      <p><?= count($rows) ?> charges that are easy to miss when you book: every 2027 tourist tax change we have confirmed, hotel tax in <?= $counts['ushotel'] ?> US cities, daily cruise gratuities and cruise port fees. Each row links to the official or company page it was read on, with the cost for your own trip beside it.</p>
      <p class="tt-links"><a href="<?= e(url(RMT_TFI_PATH . '.csv')) ?>">Download the table (CSV)</a> <a href="#cite">Cite or embed it</a> <a href="#method">How we worked it out</a></p>
      <ul class="fi-facts">
        <li class="fi-tax2027"><b><?= $counts['tax2027'] ?></b><span>tourist tax changes in 2027</span></li>
        <li class="fi-ushotel"><b><?= $counts['ushotel'] ?></b><span>US city hotel taxes</span></li>
        <li class="fi-cruise"><b><?= $counts['cruise'] ?></b><span>cruise line gratuities</span></li>
        <li class="fi-port"><b><?= $counts['port'] ?></b><span>cruise port fees</span></li>
      </ul>
    </header>
    <form class="card fi-calc" method="get" action="<?= e(url(RMT_TFI_PATH)) ?>" data-fi-form>
      <h2>Cost for a Family of 4 (7 Nights)</h2>
      <p class="muted">Change any number and every row is priced again.</p>
      <div class="fi-grid">
        <label><span>Adults</span><input type="number" name="adults" min="1" max="6" value="<?= $in['adults'] ?>" required></label>
        <label><span>Children, 3 to 16</span><input type="number" name="kids" min="0" max="6" value="<?= $in['kids'] ?>" required></label>
        <label><span>Nights</span><input type="number" name="nights" min="1" max="30" value="<?= $in['nights'] ?>" required></label>
        <label><span>Room a night, US$</span><input type="number" name="price" min="1" max="5000" value="<?= $in['price'] ?>" required></label>
      </div>
      <input type="hidden" name="a" value="<?= e($pair[0]) ?>"><input type="hidden" name="b" value="<?= e($pair[1]) ?>">
      <button class="btn btn-primary" type="submit">Price every row</button>
    </form>
  </div>

  <form class="card fi-vs" method="get" action="<?= e(url(RMT_TFI_PATH)) ?>" data-fi-vs>
    <h2>Compare two places or cruise lines</h2>
    <?php foreach (['adults', 'kids', 'nights', 'price'] as $k): ?><input type="hidden" name="<?= $k ?>" value="<?= $in[$k] ?>"><?php endforeach; ?>
    <div class="fi-pair">
      <?php foreach (['a', 'b'] as $i => $n): $p = $byId[$pair[$i]]; ?>
      <div>
        <label><span><?= $i ? 'Second' : 'First' ?></span>
          <select name="<?= $n ?>">
            <?php foreach (RMT_TFI_TYPES as $t => $label): ?><optgroup label="<?= e($label) ?>">
              <?php foreach ($rows as $r): if ($r['type'] !== $t) continue; ?><option value="<?= e($r['id']) ?>"<?= $r['id'] === $p['id'] ? ' selected' : '' ?>><?= e($r['place']) ?></option><?php endforeach; ?>
            </optgroup><?php endforeach; ?>
          </select></label>
        <output data-fi-out="<?= $n ?>"><?= e(rmt_tfi_range($p['cost'])) ?></output>
        <small data-fi-rate="<?= $n ?>"><?= e($p['rate']) ?></small>
      </div>
      <?php endforeach; ?>
    </div>
    <p class="fi-say" data-fi-say aria-live="polite"><?= e(rmt_tfi_say($byId[$pair[0]], $byId[$pair[1]])) ?></p>
    <noscript><button class="btn btn-ghost btn-sm" type="submit">Compare</button></noscript>
  </form>

  <section class="tt-faq" id="table">
    <h2>The index</h2>
    <p class="muted">Priced for <span data-fi-party><?= e(rmt_tfi_party($in)) ?></span>, one room at $<span data-fi-price><?= number_format($in['price']) ?></span> a night before tax, or one port call. Whole US dollars. A range covers the cabin, season, hotel size or zone.</p>
    <form class="fi-bar" method="get" action="<?= e(url(RMT_TFI_PATH)) ?>#table" data-fi-pick>
      <?php foreach (['adults', 'kids', 'nights', 'price'] as $k): ?><input type="hidden" name="<?= $k ?>" value="<?= $in[$k] ?>"><?php endforeach; ?>
      <div class="fi-pick">
        <label><span>Show</span><select name="type"><option value="">Everything (<?= count($rows) ?>)</option>
          <?php foreach (RMT_TFI_TYPES as $t => $label): ?><option value="<?= $t ?>"<?= $t === $type ? ' selected' : '' ?>><?= e($label) ?> (<?= $counts[$t] ?>)</option><?php endforeach; ?></select></label>
        <label><span>Sort by</span><select name="sort"><?php foreach (RMT_TFI_SORTS as $k => $label): ?><option value="<?= $k ?>"<?= $k === $sort ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <noscript><button class="btn btn-ghost btn-sm" type="submit">Show</button></noscript>
      </div>
    </form>
    <table class="fi-t">
      <thead><tr>
        <?= $th('place', 'Place', $sort === 'place' ? 'ascending' : '', 'place') ?>
        <th scope="col">Rate</th>
        <?= $th('date', 'Starts', $sort === 'date' ? 'ascending' : '', 'date') ?>
        <?= $th('high', 'Your cost', ['high' => 'descending', 'low' => 'ascending'][$sort] ?? '', 'high') ?>
        <th scope="col">Source</th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r): $data = ['type' => $r['type'], 'place' => $r['place'], 'sort' => $r['sort'], 'kids' => $r['kids'], 'opts' => $r['opts']]; ?>
        <tr id="<?= e($r['id']) ?>" class="fi-<?= $r['type'] ?>" data-row="<?= e((string) json_encode($data, JSON_UNESCAPED_UNICODE)) ?>"<?= $type !== '' && $type !== $r['type'] ? ' hidden' : '' ?>>
          <td class="fi-c-place"><b><a href="<?= e(url($r['more'])) ?>"><?= e($r['place']) ?></a></b><small><?= e($r['sub']) ?></small><span class="fi-tag"><?= e(RMT_TFI_TYPES[$r['type']]) ?></span></td>
          <td class="fi-c-rate"><b><?= e($r['rate']) ?></b><?php if ($r['was'] !== ''): ?><small><?= e($r['was']) ?></small><?php endif; ?><small><?= e($r['note']) ?></small></td>
          <td class="fi-c-when"><?= e($r['when']) ?></td>
          <td class="fi-c-cost"><b data-cost><?= e(rmt_tfi_range($r['cost'])) ?></b><i data-bar style="width:<?= round(100 * $r['cost'][1] / $max, 1) ?>%"></i></td>
          <td class="fi-c-src"><a href="<?= e($r['source']) ?>" rel="noopener" target="_blank"><?= e($r['source_name']) ?></a><?php foreach ($r['also'] as [$n, $u]): ?><small><a href="<?= e($u) ?>" rel="noopener" target="_blank"><?= e($n) ?></a></small><?php endforeach; ?><small>Read <?= e($d($r['read'])) ?></small></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>

  <?php if ($pending): ?>
  <section class="tt-faq fi-text">
    <h2>Coming in 2027, rate not final</h2>
    <ul><?php foreach ($pending as $p): ?><li><b><?= e($p['city']) ?>:</b> <?= e($p['rate']) ?>. <?= e($p['notes']) ?> <a href="<?= e($p['sources'][0]['url']) ?>" rel="noopener" target="_blank"><?= e($p['sources'][0]['publisher']) ?></a>, read <?= e($d(rmt_tt27_checked())) ?>.</li><?php endforeach; ?></ul>
  </section>
  <?php endif; ?>

  <section class="card fi-cite" id="cite">
    <h2>Cite or embed this index</h2>
    <p class="muted">Free for journalists, bloggers and teachers under <a href="https://creativecommons.org/licenses/by/4.0/" rel="license noopener" target="_blank">CC BY 4.0</a>: quote it, chart it or republish it with a link to this page.</p>
    <blockquote><?= e(rmt_tfi_citation()) ?></blockquote>
    <div class="fi-acts">
      <button class="btn btn-ghost btn-sm" type="button" data-copy="<?= e(rmt_tfi_citation()) ?>">Copy the citation</button>
      <a class="btn btn-ghost btn-sm" href="<?= e(url(RMT_TFI_PATH . '.csv')) ?>">Download CSV</a>
      <?php $embedKey = 'travel-fees-2027'; include __DIR__ . '/_embed_button.php'; ?>
    </div>
  </section>

  <section class="tt-faq fi-text" id="method">
    <h2>How we worked it out</h2>
    <p>A rate is in the table only when we read it on a government page, a tourism authority page or the cruise line's own page. Where a row has a second page, it holds the part the first one leaves out. A new tax counts as confirmed when a council or government has approved it.</p>
    <p>The trip is the same in every row so places can be compared: one room at one price before tax, and the same family. Flat amounts are charged per person for each night, cruise gratuities for each night on board, port fees once for one call or departure. Barcelona and the rest of Catalonia do not charge guests aged 16 and under, so children are left out there. For Stirling the cost stops at 7 nights, because the levy on later nights can be refunded.</p>
    <p>Hotel tax is worked out on the room rate only. Resort fees, city district charges named in a row as not counted, and VAT are extra. Where a tax goes by hotel class, the row uses a four star hotel.</p>
    <p>Amounts in other currencies use the <a href="<?= e(RMT_TFI_FX_SRC) ?>" rel="noopener" target="_blank">European Central Bank reference rates</a> of <?= e(date('j F Y', (int) strtotime(RMT_TFI_FX_DATE))) ?>: one euro was 1.0695 US dollars, 0.83718 pounds, 173.21 yen, 135.80 Icelandic kronur and 10.6640 Norwegian kroner.</p>
    <p>Rates change, so your booking is the final word. Found a mistake? <a href="<?= e(url('contact')) ?>">Tell us</a> and we will check it.</p>
  </section>

  <section class="tt-faq fi-text">
    <h2>Questions</h2>
    <?php foreach ($faq as [$q, $a]): ?><h3><?= e($q) ?></h3><p><?= e($a) ?></p><?php endforeach; ?>
    <p class="tt-links"><a href="<?= e(url('tourist-tax-calculator')) ?>">Tourist tax calculator</a> <a href="<?= e(url('cruise-gratuities')) ?>">Cruise gratuities</a> <a href="<?= e(url('cruise-port-fees')) ?>">Cruise port fees</a> <a href="<?= e(url('trip-claim-checker')) ?>">Trip went wrong? Check what you can claim</a></p>
  </section>
</div>
<script src="<?= e(rmt_asset('assets/js/fees-index.js')) ?>" defer></script>
