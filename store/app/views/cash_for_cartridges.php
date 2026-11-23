<?php
/** @var array $errors  One-page advert: we buy new, sealed cartridges. */
$err = fn($k) => isset($errors[$k]) ? '<span class="error-text">' . e($errors[$k]) . '</span>' : '';
$waLink = 'https://wa.me/' . e(wa_number(setting('whatsapp'))) . '?text=' . rawurlencode('Hi Setwel, I want to sell new, sealed cartridges. Here are photos and codes:');
$ho = old('handover');
?>
<section class="lp-hero">
  <div class="wrap">
    <p class="lp-kicker">We buy ink &amp; toner</p>
    <h1>Cash for your new, sealed cartridges</h1>
    <p class="lp-lead">HP · Brother · Canon · Lexmark. Send photos, get our offer, get paid by EFT or cash.</p>
    <a class="btn btn-wa btn-lg btn-block" data-track="wa_click" data-label="cash for cartridges hero" href="<?= $waLink ?>" target="_blank" rel="noopener"><?= icon('whatsapp', 22) ?> Send photos on WhatsApp</a>
    <p class="lp-or"><?= e(setting('whatsapp')) ?> · or <a href="#sell-form">fill in the form</a></p>
  </div>
</section>

<section class="wrap lp-section">
  <h2>How it works</h2>
  <ol class="lp-steps">
    <li><strong>Send photos</strong><span>Photos of the boxes and the cartridge codes, with how many you have.</span></li>
    <li><strong>Get our offer</strong><span>We reply on WhatsApp with a price for your cartridges.</span></li>
    <li><strong>Get paid</strong><span>EFT once we have checked them, or cash when you drop off.</span></li>
  </ol>
</section>

<section class="wrap lp-section lp-two">
  <div class="lp-card lp-yes">
    <h2>We buy</h2>
    <ul>
      <li>New, unused cartridges</li>
      <li>Sealed, in the original box</li>
      <li>Original HP, Brother, Canon and Lexmark ink &amp; toner</li>
    </ul>
  </div>
  <div class="lp-card lp-no">
    <h2>We don't buy</h2>
    <ul>
      <li>Empty or used cartridges</li>
      <li>Opened or refilled cartridges</li>
      <li>Compatible / non-original brands</li>
    </ul>
  </div>
</section>

<section class="wrap lp-section">
  <h2>Getting them to us</h2>
  <ul class="lp-list">
    <li><strong>Drop off:</strong> <?= e(setting('collection_address')) ?> (<?= e(setting('hours')) ?>). Cash or EFT.</li>
    <li><strong>We collect:</strong> anywhere in Cape Town.</li>
    <li><strong>Outside Cape Town:</strong> courier them to us from anywhere in South Africa. WhatsApp us first so we can agree the offer.</li>
  </ul>
</section>

<section class="wrap lp-section" id="sell-form">
  <div class="lp-card">
    <h2>Get an offer</h2>
    <?php if (!empty($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>
    <form method="post" class="form" action="<?= url('cashforcartridges') ?>#sell-form" novalidate>
      <?= csrf_field() ?><?= honeypot() ?>
      <label><span class="req">Cartridge codes and quantities</span><textarea name="items" rows="4" required placeholder="e.g. HP 730 cyan × 3, Brother TN-3607XXL × 2"><?= e(old('items')) ?></textarea><?= $err('items') ?></label>
      <label><span class="req">Your name</span><input type="text" name="name" value="<?= e(old('name')) ?>" required autocomplete="name"><?= $err('name') ?></label>
      <label><span class="req">WhatsApp / phone</span><input type="tel" name="phone" value="<?= e(old('phone')) ?>" required autocomplete="tel" placeholder="e.g. 082 123 4567"><?= $err('phone') ?></label>
      <label>Email (optional)<input type="email" name="email" value="<?= e(old('email')) ?>" autocomplete="email"><?= $err('email') ?></label>
      <label>Town / city<input type="text" name="town" value="<?= e(old('town')) ?>" autocomplete="address-level2"></label>
      <fieldset class="lp-radios"><legend>How will we get them?</legend>
        <label class="check"><input type="radio" name="handover" value="dropoff" <?= $ho === 'dropoff' ? 'checked' : '' ?>> <span>I'll drop off in Cape Town</span></label>
        <label class="check"><input type="radio" name="handover" value="collect" <?= $ho === 'collect' ? 'checked' : '' ?>> <span>Please collect (Cape Town)</span></label>
        <label class="check"><input type="radio" name="handover" value="courier" <?= $ho === 'courier' ? 'checked' : '' ?>> <span>Courier from outside Cape Town</span></label>
      </fieldset>
      <label class="check"><input type="checkbox" name="sealed" value="1" <?= old('sealed') ? 'checked' : '' ?>> <span>The cartridges are new, unused and sealed in the original box.</span></label><?= $err('sealed') ?>
      <label class="check"><input type="checkbox" name="consent" value="1" <?= old('consent') ? 'checked' : '' ?>> <span>I agree that <?= e(setting('business_name')) ?> may contact me about this offer (see our <a href="<?= url('page/privacy') ?>">privacy policy</a>).</span></label><?= $err('consent') ?>
      <button class="btn btn-gold btn-lg btn-block" type="submit">Send — get my offer</button>
      <p class="hint" style="text-align:center;margin-top:8px">Next, you send the photos on WhatsApp. No obligation to sell.</p>
    </form>
  </div>
</section>

<div class="lp-sticky"><a class="btn btn-wa btn-block" data-track="wa_click" data-label="cash for cartridges sticky" href="<?= $waLink ?>" target="_blank" rel="noopener"><?= icon('whatsapp', 20) ?> WhatsApp photos: <?= e(setting('whatsapp')) ?></a></div>
