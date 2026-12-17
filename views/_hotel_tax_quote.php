<?php /** @var array $usq rmt_tt_us_quote(): the answer and the form, first thing on a US hotel tax note. */
$usCity = $usq['city']; $usName = (string) $usCity['name']; $usNy = $usq['key'] === 'new-york'; ?>
<section class="callout hotel-quote" aria-labelledby="hotel-quote">
  <h2 id="hotel-quote">What tax adds to a <?= e($usName) ?> hotel room</h2>
  <p><?= e(ucfirst((string) $usCity['rate'])) ?><?= $usNy ? ', before sales tax' : '' ?>. <?= $usq['tiers'] ? 'For one night in a $300 room:' : 'For one night:' ?></p>
  <table class="hotel-quote-table">
    <thead><tr><th scope="col"><?= $usq['tiers'] ? 'Where you stay' : 'Room price' ?></th><th scope="col">Tax</th><th scope="col"><?= $usNy ? 'Total before sales tax' : 'Room plus tax' ?></th></tr></thead>
    <tbody><?php foreach ($usq['rows'] as [$usLabel, $usTax, $usPrice]): ?>
      <tr><th scope="row"><?= e($usLabel) ?></th><td>$<?= number_format($usTax, 2) ?></td><td>$<?= number_format($usPrice + $usTax, 2) ?></td></tr><?php endforeach; ?>
    </tbody>
  </table>
  <form class="trip-filter" action="<?= e(url('tourist-tax-calculator')) ?>" method="get">
    <input type="hidden" name="city" value="<?= e($usq['key']) ?>">
    <input type="hidden" name="rooms" value="1">
    <?php if ($usq['tiers']): ?><label>Where you stay<select name="tier"><?php foreach ($usq['tiers'] as $usK => $usT): ?><option value="<?= e((string) $usK) ?>"><?= e($usT['label']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    <label>Room price per night (USD)<input type="number" name="price" min="0.01" max="100000000" step="0.01" required inputmode="decimal"></label>
    <label>Nights<input type="number" name="nights" min="1" max="29" value="1" required inputmode="numeric"></label>
    <button class="btn btn-primary" type="submit" data-cta="city_tax">Estimate room tax</button>
  </form>
  <small>One room. Resort, destination and parking fees are not included. <?= e((string) $usCity['tip']) ?></small>
</section>
