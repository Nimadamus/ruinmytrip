<?php /* Unnamed, detached controls keep amounts out of trip validation and submission. */ ?>
<details class="trip-budget" data-trip-budget hidden>
  <summary>Estimate your trip cost</summary>
  <p>Use one currency for all costs. These numbers stay on this page and won’t be posted or saved.</p>
  <div class="budget-grid">
    <label>Travelers<input form="budget-only" type="number" min="1" max="100" step="1" value="1" inputmode="numeric" data-people></label>
    <?php foreach (['stay' => 'Lodging per night for everyone', 'daily' => 'Daily spending per person',
                    'travel' => 'Return travel per person', 'shared' => 'Other shared costs for the trip',
                    'limit' => 'Budget per person (optional)'] as $key => $label): ?>
      <label><?= e($label) ?><input form="budget-only" type="number" min="0" max="100000000" step="0.01" inputmode="decimal" placeholder="0" data-cost="<?= e($key) ?>"></label>
    <?php endforeach; ?>
  </div>
  <p class="hint">Daily spending includes arrival and departure days. Shared costs are split equally. Blank costs count as zero.</p>
  <output aria-live="polite" aria-atomic="true"></output>
  <button type="button" class="btn btn-ghost btn-sm" data-clear-budget>Clear costs</button>
</details>
<script defer src="<?= e(rmt_asset('assets/js/trip-budget.js')) ?>"></script>
