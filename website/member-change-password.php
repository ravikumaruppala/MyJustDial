<?php
require __DIR__ . '/includes/bootstrap.php';
$member = require_member_account();$error='';$success='';
if($_SERVER['REQUEST_METHOD']==='POST'){
  verifyCsrf();
  $current=(string)($_POST['current_password']??'');$new=(string)($_POST['new_password']??'');$confirm=(string)($_POST['confirm_password']??'');
  $q=$pdo->prepare('SELECT password FROM users_data WHERE user_id=?');$q->execute([(int)$member['user_id']]);$stored=(string)$q->fetchColumn();
  if(!password_verify($current,$stored))$error='Current password is incorrect.';
  elseif(strlen($new)<8||!preg_match('/[A-Za-z]/',$new)||!preg_match('/[0-9]/',$new))$error='New password must be at least 8 characters and contain letters and numbers.';
  elseif($new!==$confirm)$error='New passwords do not match.';
  else{
    $pdo->prepare('UPDATE users_data SET password=? WHERE user_id=?')->execute([password_hash($new,PASSWORD_BCRYPT),(int)$member['user_id']]);
    $sent=send_email_template($pdo,'member-password-changed',(string)($member['email']??''),[
      'first_name'=>(string)($member['first_name']??''),'last_name'=>(string)($member['last_name']??''),
      'full_name'=>trim((string)($member['first_name']??'').' '.(string)($member['last_name']??'')),
      'email'=>(string)($member['email']??''),'member_id'=>(int)$member['user_id'],
    ]);
    if(!$sent)error_log('Member password changed, but the notification email could not be sent for user ID '.(int)$member['user_id'].'.');
    $success='Your password has been updated.';
  }
}
render_header(['title'=>'Change Password','member_portal'=>true,'member_section'=>'change-password']);
?>
<section class="member-password-page">
<nav class="member-password-tabs" aria-label="Account pages"><a href="<?=e(site_url('member-dashboard.php#account-details'))?>">Manage Account</a><a class="is-active" href="<?=e(site_url('member-change-password.php'))?>" aria-current="page">Change Password</a></nav>
<div class="member-password-card"><h1>Change Your Password Below</h1>
<?php if($error):?><div class="mjd-form-msg is-error"><?=e($error)?></div><?php endif?>
<?php if($success):?><div class="mjd-form-msg is-success"><?=e($success)?></div><?php endif?>
<form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>">
<div class="password-field"><label for="current_password"><span><span class="required">*</span>Current Password</span><i class="fa fa-lock" aria-hidden="true"></i></label><input id="current_password" type="password" name="current_password" autocomplete="current-password" required></div>
<div class="password-field"><label for="new_password"><span><span class="required">*</span>New Password</span><i class="fa fa-lock" aria-hidden="true"></i></label><input id="new_password" type="password" name="new_password" minlength="8" autocomplete="new-password" required></div>
<div class="password-field"><label for="confirm_password"><span><span class="required">*</span>Confirm Password</span><i class="fa fa-lock" aria-hidden="true"></i></label><input id="confirm_password" type="password" name="confirm_password" minlength="8" autocomplete="new-password" required></div>
<button class="member-password-save" type="submit">Save Changes</button></form></div></section>
<?php render_footer(); ?>
