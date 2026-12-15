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
