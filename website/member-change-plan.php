<?php
require __DIR__ . '/includes/bootstrap.php';
$member = require_member_account();
$memberId = (int)$member['user_id'];
$currentPlan = null;
foreach (($site['plans'] ?? []) as $p) if ((int)$p['subscription_id'] === (int)$member['subscription_id']) $currentPlan = $p;
$jsonRequest = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $jsonRequest) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if (!hash_equals(csrfToken(), (string)($_POST['csrf_token'] ?? ''))) throw new RuntimeException('Your session expired. Refresh this page and try again.');
        $currentId = (int)$member['subscription_id'];
        $currentPlan = null;
        foreach (($site['plans'] ?? []) as $p) if ((int)$p['subscription_id'] === $currentId) $currentPlan = $p;
        $targetKey = (string)($_POST['plan'] ?? ''); $target = plan_by_key($targetKey);
        $allowed = (array)($member['plan_settings']['upgrade_plan_ids'] ?? []);
        if (!$target || (int)$target['subscription_id'] === $currentId || !isset($allowed[(string)$target['subscription_id']]) || !empty($target['settings']['signup_disabled']) || empty($target['settings']['plan_active'])) throw new RuntimeException('This plan change is not available. Refresh the page and try again.');
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'start') {
            $cycle = (string)($_POST['billing_cycle'] ?? '');
            $oldOptions = $currentPlan && membership_is_paid($currentPlan) ? membership_billing_options($currentPlan) : [];
            $newOptions = membership_is_paid($target) ? membership_billing_options($target) : [];
            if ($newOptions && !isset($newOptions[$cycle])) throw new RuntimeException('Choose a valid billing period.');
            $newAmount = $newOptions ? (float)$newOptions[$cycle]['amount'] : 0;
            $oldAmount = $oldOptions ? (float)($oldOptions[$cycle]['amount'] ?? ($oldOptions['monthly']['amount'] ?? 0)) : 0;
            $due = max(0, round($newAmount - $oldAmount, 2));
            if ($due <= 0) {
                $change = $pdo->prepare('UPDATE users_data SET subscription_id=? WHERE user_id=? AND subscription_id=?');
                $change->execute([(int)$target['subscription_id'], $memberId, $currentId]);
                if ($change->rowCount() !== 1) throw new RuntimeException('Your membership changed during this request. Refresh and try again.');
                send_member_upgrade_template($pdo,$member,(int)$target['subscription_id'],(string)($currentPlan['name']??''),(string)$target['name']);
                echo json_encode(['ok'=>true,'redirect'=>site_url('member-change-plan.php?changed=1')]); exit;
            }
            ensure_membership_payment_table($pdo);
            $settings = razorpay_settings(); $currency = strtoupper((string)($settings['currency'] ?? 'INR')); $amount = (int)round($due * 100);
            $order = razorpay_api('POST','orders',['amount'=>$amount,'currency'=>$currency,'receipt'=>'chg_'.bin2hex(random_bytes(10)),'notes'=>['member_id'=>(string)$memberId,'membership_plan'=>$targetKey,'billing_cycle'=>$cycle]]);
            $payload = json_encode(['_kind'=>'plan_change','member_id'=>$memberId,'from_subscription_id'=>$currentId], JSON_UNESCAPED_SLASHES);
            $pdo->prepare("INSERT INTO membership_payment_orders (razorpay_order_id,user_id,subscription_id,billing_cycle,amount,currency,status,signup_payload) VALUES (?,?,?,?,?,?,?,?)")->execute([$order['id'],$memberId,(int)$target['subscription_id'],$cycle,$amount,$currency,'created',$payload]);
            echo json_encode(['ok'=>true,'payment'=>['key'=>$settings['key_id'],'order_id'=>$order['id'],'amount'=>$amount,'currency'=>$currency,'name'=>$site['name'],'description'=>'Additional amount for '.$target['name'],'prefill'=>['name'=>$member['display_name'],'email'=>$member['email'],'contact'=>$member['phone_number']??'']]]); exit;
        }
        if ($action === 'verify') {
            $orderId=trim((string)($_POST['razorpay_order_id']??'')); $paymentId=trim((string)($_POST['razorpay_payment_id']??'')); $signature=trim((string)($_POST['razorpay_signature']??''));
            $q=$pdo->prepare("SELECT * FROM membership_payment_orders WHERE razorpay_order_id=? AND user_id=? AND status='created' LIMIT 1");$q->execute([$orderId,$memberId]);$pending=$q->fetch(PDO::FETCH_ASSOC);
            if (!$pending || !$paymentId || !$signature) throw new RuntimeException('Payment confirmation is incomplete or expired.');
            $settings=razorpay_settings(); if (!hash_equals(hash_hmac('sha256',$orderId.'|'.$paymentId,(string)$settings['key_secret']),$signature)) throw new RuntimeException('Payment signature could not be verified.');
            $pay=razorpay_api('GET','payments/'.rawurlencode($paymentId));
            if (($pay['order_id']??'')!==$orderId || (int)($pay['amount']??0)!==(int)$pending['amount'] || strtoupper((string)($pay['currency']??''))!==strtoupper((string)$pending['currency']) || ($pay['status']??'')!=='captured') throw new RuntimeException('Razorpay payment details could not be confirmed.');
            $payload=json_decode((string)$pending['signup_payload'],true) ?: [];
            $pdo->beginTransaction();
            $claim=$pdo->prepare("UPDATE membership_payment_orders SET status='processing',razorpay_payment_id=? WHERE membership_payment_id=? AND status='created'");$claim->execute([$paymentId,(int)$pending['membership_payment_id']]);
            if ($claim->rowCount()!==1) throw new RuntimeException('This payment was already processed.');
            $u=$pdo->prepare('UPDATE users_data SET subscription_id=? WHERE user_id=? AND subscription_id=?');$u->execute([(int)$pending['subscription_id'],$memberId,(int)($payload['from_subscription_id']??0)]);
            if ($u->rowCount()!==1) throw new RuntimeException('Your membership changed during checkout. Contact support to reconcile this payment.');
            $pdo->prepare("UPDATE membership_payment_orders SET status='paid',paid_at=NOW() WHERE membership_payment_id=?")->execute([(int)$pending['membership_payment_id']]);$pdo->commit();
            $newPlan=null;foreach(($site['plans']??[]) as $candidate)if((int)$candidate['subscription_id']===(int)$pending['subscription_id']){$newPlan=$candidate;break;}
            send_member_upgrade_template($pdo,$member,(int)$pending['subscription_id'],(string)($currentPlan['name']??''),(string)($newPlan['name']??'Membership Plan'));
            echo json_encode(['ok'=>true,'redirect'=>site_url('member-change-plan.php?changed=1')]); exit;
        }
        throw new RuntimeException('Invalid plan change request.');
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); http_response_code(400); echo json_encode(['ok'=>false,'message'=>$e->getMessage()]); exit; }
}
$currentSubscriptionId = (int)$member['subscription_id'];
$availablePlans = [];
$upgradeSettings = (array)$member['plan_settings'];
$allowedPlanIds = (array)($upgradeSettings['upgrade_plan_ids'] ?? []);
$preferredPlanId = 0;

foreach ($allowedPlanIds as $planId => $option) {
    if (!empty($option['preselected'])) $preferredPlanId = (int)$planId;
}

foreach (($site['plans'] ?? []) as $key => $plan) {
    $planId = (int)($plan['subscription_id'] ?? 0);
    if ($planId === $currentSubscriptionId) {
        continue;
    }
    if ($planId < 1 || !isset($allowedPlanIds[(string)$planId]) || !is_array($allowedPlanIds[(string)$planId])) continue;
    if (!empty($plan['settings']['signup_disabled']) || empty($plan['settings']['plan_active'])) continue;
    $plan['_key'] = (string)$key;
    $plan['_display_order'] = (int)($allowedPlanIds[(string)$planId]['display_order'] ?? 0);
    $availablePlans[] = $plan;
}
usort($availablePlans, static fn(array $a, array $b): int => [$a['_display_order'], (int)$a['subscription_id']] <=> [$b['_display_order'], (int)$b['subscription_id']]);
$availablePlanIds = array_map(static fn(array $plan): int => (int)$plan['subscription_id'], $availablePlans);
if (!in_array($preferredPlanId, $availablePlanIds, true)) $preferredPlanId = 0;

$currency = (string)($site['currency'] ?? '₹');
if (str_contains($currency, 'â') || str_contains($currency, '?')) $currency = '₹';
$currency = '₹';
$formatAmount = static fn(float $amount): string => $currency . number_format($amount, 2);
$savingsFor = static function (array $plan, string $term, float $amount): int {
    $months = ['annually'=>12,'biennially'=>24,'triennially'=>36][$term] ?? 0;
    $regular = (float)($plan['monthly'] ?? 0) * $months;
    return $regular > 0 && $amount < $regular ? (int)floor((($regular - $amount) / $regular) * 100) : 0;
};

render_header(['title'=>'Change Membership Plan','member_portal'=>true,'member_section'=>'change-plan','extra_head'=>$availablePlans ? '<script src="https://checkout.razorpay.com/v1/checkout.js" defer></script>' : '']);
?>
<section class="member-change-plan-page">
  <header class="member-change-plan-heading">
    <h1>Change Your Membership Plan</h1>
    <span><?= e($member['plan_name']) ?></span>
  </header>
  <div class="member-change-plan-content">
    <?php if (!empty($upgradeSettings['upgrade_page_header'])): ?>
      <div class="member-change-plan-intro"><?= membership_plan_rich_html((string)$upgradeSettings['upgrade_page_header']) ?></div>
    <?php endif; ?>

    <?php if (empty($upgradeSettings['allow_upgrade'])): ?>
      <p class="member-change-plan-empty">Your current membership plan does not allow plan changes.</p>
    <?php elseif (!$availablePlans): ?>
      <p class="member-change-plan-empty">There are no available plans to change to right now.</p>
    <?php else: ?>
      <form class="member-change-plan-options" id="member-change-plan-form" action="<?= e(site_url('member-change-plan.php')) ?>" method="post" data-currency="<?=e($currency)?>">
        <input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>">
        <?php foreach ($availablePlans as $plan):
          $planId = (int)$plan['subscription_id'];
          $isFree = !membership_is_paid($plan);
          $billing = $isFree ? [] : membership_billing_options($plan);
          $checked = $planId === $preferredPlanId;
          $targetSettings = (array)($plan['settings'] ?? []);
          $trialDays = max(0, (int)($targetSettings['trial_change_days'] ?? 0));
          $hasChangeTrial = !empty($targetSettings['trial_change_enabled']) && $trialDays > 0;
        ?>
          <fieldset class="member-change-plan-option <?= $checked ? 'is-selected' : '' ?>">
            <?php $billingJson = json_encode(array_map(static fn($o)=>['label'=>$o['label'],'amount'=>(float)$o['amount']], $billing), JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP); ?>
            <legend>
              <label><input type="radio" name="plan" value="<?= e($plan['_key']) ?>" <?= $checked ? 'checked' : '' ?> required>
                <?= e($plan['name']) ?><?= $isFree ? ' (Free)' : '' ?>
                <?php if ($hasChangeTrial): ?><span class="member-plan-trial">Free trial: <?= $trialDays ?> days</span><?php endif; ?>
              </label>
            </legend>
            <input type="hidden" value="<?=e((string)$billingJson)?>" data-plan-key="<?=e($plan['_key'])?>">
            <?php if ($billing): ?><label class="member-change-cycle" <?= $checked ? '' : 'hidden' ?>>Payment option <select <?= $checked ? 'name="billing_cycle"' : '' ?>><?php foreach($billing as $term=>$option): ?><option value="<?=e($term)?>" <?= $term===membership_default_cycle($plan)?'selected':'' ?>><?=e($option['label'])?>: <?=e($formatAmount((float)$option['amount']))?></option><?php endforeach ?></select></label><?php endif ?>
            <?php if ($billing): ?>
              <ul class="member-change-plan-prices">
                <?php foreach ($billing as $term => $option): ?>
                  <?php $savings = $savingsFor($plan, (string)$term, (float)$option['amount']); ?>
                  <li><strong><?= e($option['label']) ?>:</strong> <?= e($formatAmount((float)$option['amount'])) ?> <span><?= e(match($term) {'monthly'=>'per Month','quarterly'=>'Four Times per Year','semiannually'=>'Twice per Year','annually'=>'per Year','biennially'=>'Every two years','triennially'=>'Every three years',default=>''}) ?></span><?php if ($savings > 0): ?> <b class="member-plan-savings">Save <?= $savings ?>% with this option</b><?php endif; ?></li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
            <?php if (!empty($targetSettings['upgrade_description'])): ?>
              <div class="member-change-plan-target-description"><?= membership_plan_rich_html((string)$targetSettings['upgrade_description']) ?></div>
            <?php endif; ?>
          </fieldset>
        <?php endforeach; ?>
        <div class="member-change-plan-due" id="member-change-plan-due" aria-live="polite"></div><p class="mjd-form-msg" id="member-change-plan-message" role="status"></p>
        <button class="member-change-plan-continue" type="submit">Click to Continue</button>
      </form>
      <script>
      (function(){var f=document.getElementById('member-change-plan-form');if(!f)return;var msg=document.getElementById('member-change-plan-message'),due=document.getElementById('member-change-plan-due'),cur=<?=json_encode($currency)?>,old=<?=json_encode($currentPlan && membership_is_paid($currentPlan) ? array_map(static fn($o)=>(float)$o['amount'],membership_billing_options($currentPlan)) : [])?>;function selected(){return f.querySelector('input[name="plan"]:checked')}function sync(){var r=selected(),card=r&&r.closest('fieldset'),data=card&&card.querySelector('[data-plan-key]'),options=data?JSON.parse(data.value||'{}'): {},sel=card&&card.querySelector('select');f.querySelectorAll('.member-change-cycle').forEach(function(x){x.hidden=x!== (card&&card.querySelector('.member-change-cycle'))});f.querySelectorAll('select[name="billing_cycle"]').forEach(function(x){x.removeAttribute('name')});if(sel)sel.name='billing_cycle';var cycle=sel?sel.value:'',newAmount=options[cycle]?Number(options[cycle].amount):0,oldAmount=Number(old[cycle]||old.monthly||0),net=Math.max(0,newAmount-oldAmount);due.textContent='Additional amount to pay: '+cur+net.toFixed(2)+(net===0?' (No payment required)':'');}
      f.addEventListener('change',sync);sync();f.addEventListener('submit',function(ev){ev.preventDefault();var r=selected();if(!r)return;msg.textContent='';var fd=new FormData(f);fd.set('action','start');fd.set('plan',r.value);fetch(f.action,{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}}).then(function(x){return x.json()}).then(function(out){if(!out.ok)throw new Error(out.message||'Could not change plan.');if(out.redirect){location.assign(out.redirect);return}if(typeof Razorpay!=='function')throw new Error('Razorpay Checkout could not load. Refresh and try again.');var checkout=new Razorpay(Object.assign({},out.payment,{handler:function(resp){var v=new FormData(f);v.set('action','verify');v.set('razorpay_order_id',resp.razorpay_order_id);v.set('razorpay_payment_id',resp.razorpay_payment_id);v.set('razorpay_signature',resp.razorpay_signature);fetch(f.action,{method:'POST',body:v,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}}).then(function(x){return x.json()}).then(function(done){if(done.ok&&done.redirect)location.assign(done.redirect);else throw new Error(done.message||'Payment could not be confirmed.')}).catch(function(e){msg.textContent=e.message})}}));checkout.open()}).catch(function(e){msg.textContent=e.message})});})();
      </script>
    <?php endif; ?>
  </div>
</section>
<?php render_footer(); ?>
