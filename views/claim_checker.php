<?php
/**
 * "Trip ruined? Check what you can claim" (app/claim_checker.php).
 * @var array $in the answers
 * @var array $res what rmt_claim_result() made of them
 * @var list<array> $faq
 */
$words = ['yes' => 'You have a claim', 'maybe' => 'Worth asking', 'no' => 'Not much to claim'];
?>
<style>
.cc{max-width:1120px}
.cc-top{display:grid;grid-template-columns:minmax(0,350px) minmax(0,1fr);gap:28px 40px;align-items:start;margin-top:22px}
.cc-form{padding:20px;display:grid;gap:14px;overflow:visible}
.cc-form label{display:flex;flex-direction:column;gap:5px;font-weight:600;font-size:.9rem;min-width:0}
.cc-form [hidden]{display:none}
.cc-form select{width:100%;min-height:46px;padding:8px 10px;border:1px solid var(--line);border-radius:10px;background:var(--card);color:var(--text);font:inherit;text-overflow:ellipsis}
.cc-form .btn{width:100%}
.cc-res{min-width:0}
.cc-yes{--cc:#0f766e}.cc-maybe{--cc:#b45309}.cc-no{--cc:#64748b}
.cc-ans{padding:20px 22px;border-left:5px solid var(--cc);background:var(--tint);border-radius:0 12px 12px 0}
.cc-ans p{margin:0}
.cc-ans .cc-v{font-weight:700;font-size:.9rem;color:var(--ink)}
.cc-ans h2{margin:4px 0 8px;font-size:clamp(1.45rem,3.2vw,2rem);line-height:1.15;color:var(--ink);text-wrap:balance}
.cc-you{display:none}
.cc-res h3{margin:26px 0 10px;font-size:1.12rem}
.cc-steps{list-style:none;margin:0;padding:0}
.cc-steps label{display:grid;grid-template-columns:22px minmax(0,1fr);gap:12px;padding:11px 0;border-bottom:1px solid var(--line);cursor:pointer}
.cc-steps input{width:20px;height:20px;margin:2px 0 0;accent-color:var(--cc)}
.cc-steps input:checked+span{color:var(--muted);text-decoration:line-through}
.cc-dates{display:grid;grid-template-columns:max-content minmax(0,1fr);gap:8px 18px;margin:0}
.cc-dates dt{font-weight:700;color:var(--ink)}.cc-dates dd{margin:0}
.cc-rules{margin:0;padding:0;list-style:none}
.cc-rules li{padding:11px 0;border-bottom:1px solid var(--line)}
.cc-rules a{display:block;margin-top:3px;font-size:.86rem;text-decoration:underline;text-underline-offset:2px;overflow-wrap:anywhere}
.cc-act{display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin-top:22px}
.cc-aff{margin-top:22px;padding:16px 18px}
.cc-aff p{margin:0 0 8px}
.cc-text{max-width:760px}
@media (max-width:860px){.cc-top{grid-template-columns:minmax(0,1fr)}.cc-ans{padding:16px 18px}}
@media print{
 header.v2-header,.site-header,.v2-more-panel,.v2-sheet,footer,.v2-tabbar,.cc-form,.cc-act,.cc-aff,.cc-faq,.cc .tt-head p,.skip-link{display:none!important}
 .cc-top{display:block;margin:0}.cc-you{display:block;margin:0 0 12px}
 .cc-ans{background:none;padding:0 0 0 14px}.cc-steps li,.cc-rules li{break-inside:avoid}
 .cc-rules a::after{content:" " attr(href)}
}
</style>
<div class="wrap tt cc" data-cc>
  <header class="tt-head">
    <p class="tt-kicker">Free, no account, rules checked <?= e(date('j F Y', (int) strtotime(RMT_CLAIM_CHECKED))) ?></p>
    <h1>Trip ruined? Check what you can claim</h1>
    <p>Say what went wrong and where. You get the rule that applies, the amount if there is one, and a checklist to print. Nothing you pick is saved.</p>
  </header>
  <div class="cc-top">
    <form class="card cc-form" method="get" action="<?= e(url(RMT_CLAIM_PATH)) ?>" data-cc-form>
      <?php foreach (RMT_CLAIM_ASK as $k => $q): $on = rmt_claim_applies($k, $in); ?>
      <label data-cc-q="<?= $k ?>"<?= $on ? '' : ' hidden' ?>><span><?= e($q['label']) ?></span>
        <select name="<?= $k ?>"<?= $on ? '' : ' disabled' ?>><?php foreach ($q['options'] as $v => $t): ?><option value="<?= $v ?>"<?= $in[$k] === (string) $v ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></label>
      <?php endforeach; ?>
      <button class="btn btn-primary" type="submit">Check my claim</button>
    </form>

    <div class="cc-res cc-<?= $res['verdict'] ?>" id="result" data-cc-result>
      <p class="cc-you"><?php foreach (RMT_CLAIM_ASK as $k => $q) if (rmt_claim_applies($k, $in)) echo e($q['label']), ' <b>', e($q['options'][$in[$k]]), '</b><br>'; ?></p>
      <div class="cc-ans" aria-live="polite">
        <p class="cc-v"><?= $words[$res['verdict']] ?></p>
        <h2><?= e($res['headline']) ?></h2>
        <p><?= e($res['sum']) ?></p>
      </div>
      <h3>Do this, in order</h3>
      <ul class="cc-steps"><?php foreach ($res['steps'] as $s): ?><li><label><input type="checkbox"><span><?= e($s) ?></span></label></li><?php endforeach; ?></ul>
      <?php if ($res['dates']): ?>
      <h3>Time limits</h3>
      <dl class="cc-dates"><?php foreach ($res['dates'] as [$t, $for]): ?><dt><?= e($t) ?></dt><dd><?= e($for) ?></dd><?php endforeach; ?></dl>
      <?php endif; ?>
      <h3>The rules behind this answer</h3>
      <?php if (!$res['rules']): ?><p>We have not checked a rule for <?= $in['problem'] === 'cruise' ? 'this cruise line. Your cruise contract decides it, and the steps above work with any line.' : 'this country. Its consumer protection office can tell you what applies, and the steps above work anywhere.' ?></p><?php endif; ?>
      <ul class="cc-rules"><?php foreach ($res['rules'] as [$t, $src]): [$href, $name] = RMT_CLAIM_SRC[$src]; ?><li><?= e($t) ?> <a href="<?= e($href) ?>" rel="noopener" target="_blank"><?= e($name) ?></a></li><?php endforeach; ?></ul>
      <p class="cc-act"><button class="btn btn-ghost btn-sm" type="button" data-cc-print>Print the checklist</button> <span class="muted">A summary of published rules, not legal advice.</span></p>
      <?php foreach (rmt_affiliate_slots($in) as $s): ?>
      <aside class="card cc-aff" aria-label="Paid link">
        <p><b><?= e($s['title']) ?></b></p>
        <p class="muted"><?= e($s['text']) ?></p>
        <p><a class="btn btn-ghost btn-sm" href="<?= e($s['url']) ?>" rel="sponsored noopener" target="_blank" data-cta="slot_<?= e($s['key']) ?>"><?= e($s['cta']) ?></a></p>
        <p class="hint">Paid link: we may earn a commission. It never changes the answer above. <a href="<?= e(url('affiliate')) ?>">How this works</a></p>
      </aside>
      <?php endforeach; ?>
    </div>
  </div>

  <section class="tt-faq cc-text cc-faq">
    <h2>Questions</h2>
    <?php foreach ($faq as [$q, $a]): ?><h3><?= e($q) ?></h3><p><?= e($a) ?></p><?php endforeach; ?>
    <p class="tt-links"><a href="<?= e(url('blog/trip-went-wrong-what-you-can-claim')) ?>">The full claims guide</a> <a href="<?= e(url('2027-travel-fees-index')) ?>">2027 travel fees index</a> <a href="<?= e(url('ruined')) ?>">Travel warnings</a></p>
  </section>
</div>
<script src="<?= e(rmt_asset('assets/js/claim-checker.js')) ?>" defer></script>
