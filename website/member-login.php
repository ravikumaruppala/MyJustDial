<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_member()) { header('Location: ' . site_url('member-dashboard.php')); exit; }
render_header(['title'=>'Member Login']);
?>
<section class="container content-page narrow-page">
  <div class="card form-card">
    <h1>Member Login</h1>
    <?= do_shortcodes('[form=member_login]') ?>
    <div class="member-login-signup"><a href="<?= e(site_url('membership-plans.php')) ?>">Don't Have an Account? Get Listed Today</a></div>
  </div>
</section>
<?php render_footer(); ?>
