<?php
require __DIR__ . '/includes/bootstrap.php';
$member = require_member_account();
if (empty($member['plan_settings']['dashboard_photo']) && empty($member['plan_settings']['dashboard_logo']) && empty($member['plan_settings']['dashboard_cover'])) {
    header('Location: ' . site_url('member-dashboard.php?notice=plan-feature')); exit;
}
render_header(['title'=>'Profile Photo','member_portal'=>true,'member_section'=>'profile']);
?>
<section class="member-form-page member-profile-photo-page">
  <div class="member-form-kicker">Basic Information</div>
  <?php if (get_str('updated') === '1'): ?><div class="mjd-notice" role="status">Your profile images have been updated.</div><?php endif; ?>
  <div class="card form-card"><?= render_form('profile_photo_handler_form', ['member_id'=>$member['user_id']]) ?></div>
</section>
<?php render_footer(); ?>
