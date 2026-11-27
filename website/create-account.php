<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_member()) { header('Location: ' . site_url('member-dashboard.php')); exit; }
$planKey = get_str('plan', 'free');
$plan = plan_by_key($planKey);
if (!$plan) { $planKey='free'; $plan=plan_by_key('free'); }
$disabled = !empty($plan['settings']['signup_disabled']);
$formName = (($plan['settings']['signup_form']??'')==='checkout_free_form' || ((float)$plan['monthly']<=0 && (float)$plan['yearly']<=0)) ? 'checkout_free_form' : 'checkout_paid_form';
render_header(['title'=>'Create Account', 'extra_head' => $formName === 'checkout_free_form' ? '' : '<script src="https://checkout.razorpay.com/v1/checkout.js" defer></script>']);
?>
<section class="container account-page">
  <p class="eyebrow">Create Account</p>
  <h1><?= e($plan['name']) ?> Membership</h1>
  <p class="account-plan"><?= e($site['currency']) . number_format((float)$plan['monthly'],0) ?>/month · <?= e($site['currency']) . number_format((float)$plan['yearly'],0) ?>/year</p>
  <div class="card form-card account-form-card">
    <h2><?= $formName === 'checkout_free_form' ? 'Create Your Free Account' : 'Enter Your Details' ?></h2>
    <p><?= $formName === 'checkout_free_form' ? 'Complete the required fields to create your member account.' : 'Complete your details and choose a billing period. You will continue to secure payment checkout.' ?></p>
    <?php if($disabled):?><div class="mjd-alert">Signups for this plan are currently unavailable. Please choose another membership plan.</div><a class="btn btn-primary" href="<?=e(site_url('membership-plans.php'))?>">View available plans</a><?php else:?><?= do_shortcodes('[form='.$formName.']', ['plan'=>$planKey]) ?><?php endif?>
  </div>
</section>
<?php render_footer(); ?>
