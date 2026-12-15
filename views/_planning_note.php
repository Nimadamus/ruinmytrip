<?php if (($d['slug'] ?? '') === 'banff-canada'): ?>
  <section class="callout" aria-labelledby="banff-check">
    <h2 id="banff-check">Is Banff safe to visit?</h2>
    <p>Decide by route and day. A walk in town and a hike near Lake Louise can have very different conditions.
      Check the <a href="https://parks.canada.ca/pn-np/ab/banff/activ/randonnee-hiking/etat-sentiers-trail-conditions">Parks Canada trail report</a>
      for the trail name, latest update and closures before you set out.</p>
    <p>For wildlife viewing, <a href="https://parks.canada.ca/pn-np/ab/banff/visit/faune-wildlife/espace-space">Parks Canada</a>
      recommends at least 100 metres from bears, wolves, cougars and coyotes, and 30 metres from deer, elk, sheep and moose.</p>
  </section>
<?php endif; ?>
<?php if (!empty($planningNote)): ?>
  <aside class="travel-note" aria-label="Planning note">
    <div>
      <strong><?= e($planningNote['title']) ?></strong>
      <p><?= e($planningNote['body']) ?></p>
    </div>
    <div>
      <a href="<?= e($planningNote['url']) ?>">Source · <?= e(preg_replace('/^www\./', '', (string) parse_url($planningNote['url'], PHP_URL_HOST))) ?></a>
      <small>Checked <time datetime="<?= e($planningNote['checked']) ?>"><?= e(date('j M Y', strtotime($planningNote['checked']))) ?></time></small>
    </div>
  </aside>
<?php endif; ?>
