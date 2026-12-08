<?php
require __DIR__ . '/includes/bootstrap.php';
$member = require_member_account();
render_header(['title'=>'Billing Information','member_portal'=>true,'member_section'=>'billing']);
?>
<section class="member-billing-page">
  <nav class="member-billing-account-tabs" aria-label="Account pages">
    <a class="is-active" href="<?=e(site_url('member-billing.php'))?>" aria-current="page">Billing Information</a>
    <a href="<?=e(site_url('member-dashboard.php#account-details'))?>">Manage Account</a>
    <a href="<?=e(site_url('member-change-password.php'))?>">Change Password</a>
  </nav>

  <section class="member-billing-manage" aria-labelledby="billing-manage-title">
    <h1 id="billing-manage-title">Manage Billing Information</h1>
    <div class="member-billing-actions">
      <button type="button" class="member-billing-add-card" data-billing-action="card">Add Credit Card</button>
      <button type="button" class="member-billing-address" data-billing-action="address">Billing Address</button>
    </div>
    <p class="member-billing-notice" role="status" hidden>Payment processing and billing address management are not configured in this project.</p>
  </section>

  <section class="member-billing-history" aria-label="Billing history">
    <div class="member-billing-history-tabs" role="tablist" aria-label="Billing history sections">
      <button type="button" role="tab" id="billing-tab-payments" aria-controls="billing-history-content" aria-selected="true" class="is-active">Payment History</button>
      <button type="button" role="tab" id="billing-tab-subscriptions" aria-controls="billing-history-content" aria-selected="false">Subscriptions</button>
      <button type="button" role="tab" id="billing-tab-credits" aria-controls="billing-history-content" aria-selected="false">Credits History</button>
    </div>
    <div class="member-billing-history-content" id="billing-history-content" role="tabpanel" aria-labelledby="billing-tab-payments">
      <p>There Is No Data To Display</p>
    </div>
  </section>
</section>
<script>
document.addEventListener('DOMContentLoaded',function(){
  var tabs=document.querySelectorAll('.member-billing-history-tabs [role="tab"]');
  var panel=document.getElementById('billing-history-content');
  tabs.forEach(function(tab){tab.addEventListener('click',function(){
    tabs.forEach(function(item){item.classList.remove('is-active');item.setAttribute('aria-selected','false');});
    tab.classList.add('is-active');tab.setAttribute('aria-selected','true');panel.setAttribute('aria-labelledby',tab.id);
  });});
  document.querySelectorAll('[data-billing-action]').forEach(function(button){button.addEventListener('click',function(){
    var notice=document.querySelector('.member-billing-notice');if(notice)notice.hidden=false;
  });});
});
</script>
<?php render_footer(); ?>
