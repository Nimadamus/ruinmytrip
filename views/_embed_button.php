<?php /** "Embed this calculator": the button and its dialog. @var string $embedKey a key of RMT_EMBEDS */
$embedCode = rmt_embed_snippet($embedKey); ?>
<p class="em-bar"><button class="btn btn-ghost btn-sm" type="button" data-embed-open="embed-<?= e($embedKey) ?>"><?= ['cruise-port-fees' => 'Embed this fee table', 'travel-fees-2027' => 'Embed this 2027 table'][$embedKey] ?? 'Embed this calculator' ?></button>
  <span class="muted">Free for travel blogs, cruise groups and agents.</span></p>
<dialog class="em-dialog" id="embed-<?= e($embedKey) ?>" aria-labelledby="em-h-<?= e($embedKey) ?>">
  <button class="em-x" type="button" data-embed-close aria-label="Close">&times;</button>
  <h2 id="em-h-<?= e($embedKey) ?>">Put this on your site</h2>
  <p class="muted">Copy the code and paste it into your page. It uses the same sourced rates as this page and updates when we update them. No sign up, no cookies.</p>
  <textarea class="em-code" rows="6" readonly aria-label="Embed code" data-select-on-click><?= e($embedCode) ?></textarea>
  <div class="em-actions">
    <button class="btn btn-primary" type="button" data-copy="<?= e($embedCode) ?>">Copy the code</button>
    <a class="btn btn-ghost" href="<?= e(url('embed/' . $embedKey)) ?>" target="_blank" rel="nofollow noopener">See it on its own</a>
  </div>
</dialog>
