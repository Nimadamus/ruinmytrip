<?php /** @var array $me @var array $errors @var array $p */ ?>
<div class="wrap"><div class="form-card form-wide">
  <h1>Edit your profile</h1>
  <p class="hint" style="margin:-4px 0 14px"><a href="<?= e(url('settings/email')) ?>">Email settings</a> &middot; <a href="<?= e(url('hosts-locals/me')) ?>">Hosts &amp; Locals roles</a> &middot; <a href="<?= e(url('account/delete')) ?>">Delete account</a></p>
  <p class="muted">This is what other travelers see at
    <a href="<?= e(url('u/'.$me['username'])) ?>">ruinmytrip.com/u/<?= e($me['username']) ?></a>.</p>
  <?php if ($errors): ?><div class="errors"><ul><?php foreach($errors as $er):?><li><?= e($er) ?></li><?php endforeach;?></ul></div><?php endif; ?>

  <form method="post" enctype="multipart/form-data" action="<?= e(url('u/'.$me['username'].'/edit')) ?>"><?= csrf_field() ?>
    <label for="pe-username">Username</label>
    <input type="text" id="pe-username" value="<?= e($me['username']) ?>" disabled>
    <p class="muted" style="margin:.3rem 0 1rem;font-size:.9rem">
      Your username is permanent: it is your public profile address and other travelers' links to you depend on it.
    </p>

    <label for="display_name">Display name</label>
    <input type="text" id="display_name" name="display_name" maxlength="60"
           value="<?= e($p['display_name'] ?? '') ?>" placeholder="How your name appears on your profile">

    <label for="avatar">Profile photo</label>
    <?php if (!empty($p['avatar_url'])): ?>
      <img class="avatar" style="width:72px;height:72px;margin-bottom:8px" src="<?= e(avatar_url($p['avatar_url']??null)) ?>" alt="">
    <?php endif; ?>
    <input type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/webp">
    <p class="muted" style="margin:.3rem 0 1rem;font-size:.9rem">
      JPEG, PNG or WebP, up to 8MB. Your photo is resized and re-saved on upload, which removes
      camera metadata such as GPS location.
    </p>

    <label for="avatar_url">…or paste a photo URL</label>
    <input type="url" id="avatar_url" name="avatar_url" maxlength="500"
           value="<?= e(editable_url_value($p['avatar_url'] ?? null)) ?>" placeholder="https://…">

    <?php /* A cover. profiles.cover_url has been in the schema since the beginning and nothing
             could set it, so every profile fell back to a gradient and then to the member's own
             most recent trip photograph. This is the way to put a real one there. */ ?>
    <label for="cover">Cover photo <span class="hint">(optional, wide works best)</span></label>
    <?php if (!empty($p['cover_url'])): ?>
      <img src="<?= e(abs_url((string) $p['cover_url'])) ?>" alt=""
           style="width:100%;max-width:380px;aspect-ratio:3/1;object-fit:cover;border-radius:10px;display:block;margin-bottom:8px">
      <label class="opt-in" style="padding:8px 12px">
        <input type="checkbox" name="remove_cover" value="1">
        <span><b>Remove this cover</b>
          <span class="hint">Your profile goes back to using your most recent trip photo.</span></span>
      </label>
    <?php endif; ?>
    <input type="file" id="cover" name="cover" accept="image/jpeg,image/png,image/webp">
    <p class="muted" style="margin:.3rem 0 1rem;font-size:.9rem">
      An uploaded file takes priority over this field.
    </p>

    <label for="bio">Bio</label>
    <textarea aria-describedby="bio-help" id="bio" name="bio" rows="4" maxlength="600"
              placeholder="Where you have been, what you look for in a trip."><?= e($p['bio'] ?? '') ?></textarea>
    <p class="hint" id="bio-help">Describe your travel pace and what you enjoy doing with other travelers. Keep hotel names, exact plans and contact details private.</p>
    <output for="bio" hidden data-bio-count aria-live="off"></output>
    <script defer src="<?= e(rmt_asset('assets/js/travel-inputs.js')) ?>"></script>

    <?php /* Optional, and a short list rather than a text box, because this is something other
             travelers filter by: "solo travelers in Lisbon" is a question the site can only answer
             if the answers are comparable. */ ?>
    <?php /* What you are into, from a fixed list. Free text cannot be matched on, so it would be
             decoration; a fixed list is a signal, and it is the one that answers the question two
             strangers actually have, which is whether they want to do the same thing on Tuesday. */ ?>
    <label>What are you into?</label>
    <div class="pick-chips" style="max-height:none">
      <?php $mine = (array) ($p['interests'] ?? []); ?>
      <?php foreach (RMT_INTERESTS as $k => $label): ?>
        <label class="chip pick-chip">
          <input type="checkbox" name="interests[]" value="<?= e($k) ?>"<?= in_array($k, $mine, true) ? ' checked' : '' ?>>
          <?= e($label) ?>
        </label>
      <?php endforeach; ?>
    </div>
    <p class="muted" style="margin:.3rem 0 1rem;font-size:.9rem">Shown on your profile, and used to
      say what you and another traveler have in common. Nothing else.</p>

    <?php /* Optional. The first practical question about meeting somebody is whether you can talk. */ ?>
    <label>Languages you speak</label>
    <div class="pick-chips" style="max-height:none">
      <?php $myLangs = function_exists('rmt_languages_for_user') ? rmt_languages_for_user((int) ($me['id'] ?? 0)) : []; ?>
      <?php foreach (RMT_LANGUAGES as $code => $label): ?>
        <label class="chip pick-chip">
          <input type="checkbox" name="languages[]" value="<?= e($code) ?>"<?= in_array($code, $myLangs, true) ? ' checked' : '' ?>>
          <?= e($label) ?>
        </label>
      <?php endforeach; ?>
    </div>
    <p class="muted" style="margin:.3rem 0 1rem;font-size:.9rem">Optional. Shown on your profile so
      other travelers know whether you can talk.</p>

    <?php /* Opt in, off by default, and described exactly as what it is. Living somewhere is
             never taken as consent to be listed as available to strangers, so this is a box
             somebody has to find and tick, and the sentence under it is the whole promise. */ ?>
    <label class="opt-in">
      <input type="checkbox" name="open_to_meeting" value="1"<?= !empty($p['open_to_meeting']) ? ' checked' : '' ?>>
      <span>
        <b>I am open to meeting travelers in my city</b>
        <span class="hint">Puts you on your city's page under "locals open to meeting travelers".
          It means you are happy to answer a question or meet in a public place. It shares nothing
          else: no address, no live location, and you can untick it at any time.
          <a href="<?= e(url('hosts-locals/me#local')) ?>">Choose what you offer travelers</a>.</span>
      </span>
    </label>

    <label for="travel_style">How you usually travel <span class="hint">(optional)</span></label>
    <select id="travel_style" name="travel_style">
      <option value="">Rather not say</option>
      <?php foreach (RMT_TRAVEL_STYLES as $k => $label): ?>
        <option value="<?= e($k) ?>"<?= ($p['travel_style'] ?? '') === $k ? ' selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    <p class="muted" style="margin:.3rem 0 1rem;font-size:.9rem">
      Shown on your profile and used to answer "who else is travelling solo here". Leave it unset
      and nothing about it is displayed.
    </p>

    <?php $vibe = function_exists('rmt_vibe_for') ? rmt_vibe_for((int) $me['id']) : ['budget_level' => null, 'travel_pace' => null];
          $vibeB = (string) ($_POST['budget_level'] ?? $vibe['budget_level'] ?? ''); $vibeP = (string) ($_POST['travel_pace'] ?? $vibe['travel_pace'] ?? ''); ?>
    <div style="display:flex;gap:12px;flex-wrap:wrap">
      <div style="flex:1;min-width:180px">
        <label for="budget_level">Your usual budget <span class="hint">(optional)</span></label>
        <select id="budget_level" name="budget_level">
          <option value="">Rather not say</option>
          <?php foreach (RMT_VIBE_BUDGETS as $k => $label): ?><option value="<?= e($k) ?>"<?= $vibeB === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div style="flex:1;min-width:180px">
        <label for="travel_pace">Your usual pace <span class="hint">(optional)</span></label>
        <select id="travel_pace" name="travel_pace">
          <option value="">Rather not say</option>
          <?php foreach (RMT_VIBE_PACES as $k => $label): ?><option value="<?= e($k) ?>"<?= $vibeP === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
      </div>
    </div>
    <p class="muted" style="margin:.3rem 0 1rem;font-size:.9rem">
      Shown on your profile, and travelers can search for a budget or a pace that suits them.
      Leave them unset and nothing about them is displayed.
    </p>

    <label for="home_city">Home location</label>
    <input type="text" id="home_city" name="home_city" maxlength="80"
           value="<?= e($p['home_city'] ?? '') ?>" placeholder="e.g. Lisbon, PT">
    <p class="muted" style="margin:.3rem 0 1rem;font-size:.9rem">
      City-level only. Never a precise address. If it is a city we have a page for, you will be
      listed as a local there, where travelers heading over can find you.
    </p>

    <div style="margin-top:18px;display:flex;gap:10px;flex-wrap:wrap">
      <button class="btn btn-primary">Save profile</button>
      <a class="btn btn-ghost" href="<?= e(url('u/'.$me['username'])) ?>">View my profile</a>
    </div>
  </form>
  <div class="muted" style="margin-top:22px;font-size:.9rem">Done for now? <form class="signout-form" method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button type="submit" class="link-btn">Sign out</button></form></div>
  <section class="account-delete-section" id="delete-account" style="margin-top:28px;padding-top:18px;border-top:1px solid var(--line)">
    <h2 style="font-size:1.1rem;margin:0 0 6px">Delete account</h2>
    <?php if ($why = rmt_account_delete_blocked_reason($me)): ?>
      <p class="muted" style="font-size:.9rem;margin:0"><?= e($why) ?></p>
    <?php else: ?>
      <p class="muted" style="font-size:.9rem;margin:0 0 10px">Removes your profile, your content and your photos for good,
        and signs you out everywhere. The next page explains exactly what is deleted and what is kept.</p>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('account/delete')) ?>">Delete my account</a>
      <p class="muted" style="font-size:.85rem;margin:10px 0 0">You can also
        <a href="<?= e(url('contact?kind=privacy_request')) ?>">send us a privacy request</a> for a copy of your data,
        a correction, or a deletion handled by us.</p>
    <?php endif; ?>
  </section>
</div></div>
