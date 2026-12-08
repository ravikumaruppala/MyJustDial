<?php
require __DIR__ . '/includes/bootstrap.php';
$site['currency'] = '₹';
// Allow visitors to inspect a plan even when a member session exists; submission remains protected.
$planKey = get_str('plan', 'free');
$plan = plan_by_key($planKey);
if (!$plan) { http_response_code(404); render_header(['title'=>'Plan unavailable']); echo '<p class="container">This membership plan is unavailable.</p>'; render_footer(); exit; }
$disabled = !empty($plan['settings']['signup_disabled']);
$formName = !membership_is_paid($plan) ? 'checkout_free_form' : 'checkout_paid_form';
render_header(['title'=>'Create Account', 'extra_head' => $formName === 'checkout_free_form' ? '' : '<script src="https://checkout.razorpay.com/v1/checkout.js" defer></script>']);
?>
<section class="container account-page signup-page signup-reference">
  <header class="signup-intro"><p class="signup-heading">Create Account</p><h1><?= e($plan['name']) ?></h1></header>
  <div class="card form-card account-form-card signup-card">
    <?php if($disabled):?><div class="mjd-alert">Signups for this plan are currently unavailable. Please choose another membership plan.</div><a class="btn btn-primary" href="<?=e(site_url('membership-plans.php'))?>">View available plans</a><?php else:?>
      <h2>Enter Email and Create Password</h2>
      <?php
      $formHtml = do_shortcodes('[form='.$formName.']', ['plan'=>$planKey]);
      if ($formName === 'checkout_paid_form') {
          $billingOptions = membership_billing_options($plan);
          $billingJson = json_encode(array_map(static fn($o)=>$o['amount'],$billingOptions), JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP);
          $setupFee = membership_signup_setup_fee($plan);
          $trialDays = max(0, (int)($plan['settings']['trial_new_days'] ?? 0));
          $trialNotice = !empty($plan['settings']['trial_new_enabled']) && $trialDays > 0
              ? '<div class="signup-free-trial"><strong>This plan includes a ' . $trialDays . ' DAY FREE TRIAL</strong><p>Your free-trial settings are saved. Payment is collected through the current checkout flow.</p></div>'
              : '';
          $defaultCycle = membership_default_cycle($plan);
          $defaultPrice = (float)$billingOptions[$defaultCycle]['amount'];
          $paymentTemplate = <<<'HTML'
<section class="signup-payment col-12"><p class="signup-price-note">One-time Setup Fee: __CURRENCY____SETUP__ (One Time Fee)</p><div class="signup-payment-panels"><div class="signup-promo-panel"><div class="input-group" data-promo-slot><button class="btn btn-success" type="button" disabled title="Promo codes are not configured">Apply</button></div></div><div class="signup-summary" data-billing-prices="__PRICES__" data-setup-fee="__SETUP_RAW__" data-currency="__CURRENCY_RAW__"><h3>Order Summary</h3><div><span>Membership</span><strong data-order-cycle>__CYCLE__</strong></div><div><span>Subtotal</span><strong data-order-subtotal>__CURRENCY__ __PRICE__</strong></div><div><span>One-time setup fee</span><strong>__CURRENCY__ __SETUP__</strong></div><div class="signup-total"><span>Total due today</span><strong data-order-total>__CURRENCY__ __TOTAL__</strong></div></div></div></section><section class="signup-billing col-12"><h2>Enter Billing Information</h2><div class="signup-rzp-note"><strong><i class="fa fa-lock" aria-hidden="true"></i> Secure payment with Razorpay</strong><p>Payment is securely processed by Razorpay Checkout. Your card details are not stored on this website.</p></div><p class="signup-terms">By creating an account, you agree to our terms &amp; conditions.</p></section>
HTML;
          $paymentHtml = $trialNotice . strtr($paymentTemplate, [
              '__CURRENCY__'=>e($site['currency']), '__CURRENCY_RAW__'=>e($site['currency']),
              '__SETUP__'=>number_format($setupFee,2), '__SETUP_RAW__'=>e((string)$setupFee),
              '__PRICES__'=>e((string)$billingJson), '__CYCLE__'=>e($billingOptions[$defaultCycle]['label']),
              '__PRICE__'=>number_format($defaultPrice,2), '__TOTAL__'=>number_format($defaultPrice+$setupFee,2),
          ]);
          $submitAt = strpos($formHtml, '<div class="mjd-field mjd-submit">');
          if ($submitAt !== false) $formHtml = substr_replace($formHtml, $paymentHtml, $submitAt, 0); else $formHtml = str_replace("</form>", $paymentHtml."</form>", $formHtml);
      }
      echo $formHtml;
      ?>
    <?php endif?>
  </div>
</section>
<?php render_footer(); ?>
