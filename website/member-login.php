<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_member()) { header('Location: ' . site_url('member-dashboard.php')); exit; }
render_header(['title'=>'Member Login', 'builder_page'=>'login']);
?>
<section class="container content-page narrow-page">
  <?= do_shortcodes('[widget=member-login-panel]') ?>
  <?php $signupMenu=isset($pdo)&&$pdo instanceof PDO?render_database_menu($pdo,'login_form_buttons'):''; ?>
  <div class="member-login-signup"><?= $signupMenu!==''?$signupMenu:'<a href="'.e(site_url('membership-plans.php')).'">Don\'t Have an Account? Get Listed Today</a>' ?></div>
</section>
<?php render_footer(); ?>
