<?php
/** Ticket and pass notes merged into this page, full text. Expects $mergedNotes (rmt_merged_notes_for). */
foreach ($mergedNotes as $mn): ?>
  <article class="merged-note" id="<?= e($mn['slug']) ?>">
    <h3><?= e($mn['title']) ?></h3>
    <p class="merged-note-lead"><?= e($mn['summary']) ?></p>
    <?= $mn['body'] ?>
  </article>
<?php endforeach; ?>
