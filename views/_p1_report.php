<?php
/** Phase 1: the question at the end of every city page, opening the three step report. @var array $d */
?>
<section class="p1-report" id="report" aria-labelledby="p1-rep-h">
  <h2 id="p1-rep-h">Have you been to <?= e((string) $d['name']) ?>? Did any surprise fee or trap catch you off guard?</h2>
  <?php /* The three step form lives on /report-a-trap (2026-12-08): carried inline it put the same
           150 words of form copy on every city page. */ ?>
  <p><a class="v2-btn v2-btn-primary btn btn-primary" data-cta="p1_report_yes" href="<?= e(url('report-a-trap?d=' . rawurlencode((string) $d['slug']))) ?>">Yes, tell the next traveler</a></p>
</section>
