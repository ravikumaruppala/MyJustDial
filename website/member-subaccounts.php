<?php
require __DIR__ . '/includes/bootstrap.php';
$member=require_member_account();$settings=(array)$member['plan_settings'];
if(empty($settings['sub_accounts'])){header('Location: '.site_url('member-dashboard.php?notice=plan-feature'));exit;}
$limit=max(0,(int)($settings['sub_account_limit']??0));$q=$pdo->prepare('SELECT user_id,first_name,last_name,email,company,active FROM users_data WHERE parent_id=? ORDER BY user_id DESC');$q->execute([(int)$member['user_id']]);$children=$q->fetchAll(PDO::FETCH_ASSOC);
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        verifyCsrf();$first=trim((string)($_POST['first_name']??''));$last=trim((string)($_POST['last_name']??''));$email=strtolower(trim((string)($_POST['email']??'')));$company=trim((string)($_POST['company']??''));
        if($first===''||$last===''||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Enter a first name, last name, and valid email address.');
        if($limit>0&&count($children)>=$limit)throw new RuntimeException('Your plan allows up to '.$limit.' sub-accounts.');
        $check=$pdo->prepare('SELECT user_id FROM users_data WHERE email=? LIMIT 1');$check->execute([$email]);if($check->fetchColumn())throw new RuntimeException('That email address already has an account.');
        $temporaryPassword=substr(strtr(base64_encode(random_bytes(12)),'+/','az'),0,14);
        $id=insert_row($pdo,'users_data',['first_name'=>$first,'last_name'=>$last,'email'=>$email,'company'=>$company,'subscription_id'=>(int)$member['subscription_id'],'parent_id'=>(int)$member['user_id'],'active'=>(int)$site['member_active'],'password'=>password_hash($temporaryPassword,PASSWORD_DEFAULT),'token'=>bin2hex(random_bytes(16)),'signup_date'=>date('YmdHis'),'last_login'=>'','filename'=>slugify($first.' '.$last)]);
        $_SESSION['new_subaccount_credentials']=['email'=>$email,'password'=>$temporaryPassword];
        header('Location: '.site_url('member-subaccounts.php?created=1'));exit;
    }catch(Throwable $e){$error=$e->getMessage();}
}
$credentials=get_str('created')==='1'?($_SESSION['new_subaccount_credentials']??null):null;unset($_SESSION['new_subaccount_credentials']);
render_header(['title'=>'Sub Accounts','member_portal'=>true,'member_section'=>'subaccounts']);
?>
<section class="member-form-page"><div class="member-form-kicker">Sub Accounts</div><div class="card form-card"><h1>Sub Accounts</h1><?php if($credentials):?><div class="mjd-notice" role="status"><strong>Sub-account created.</strong><br>Email: <?=e($credentials['email'])?><br>Temporary password: <?=e($credentials['password'])?><br>Save these credentials now; they will not be shown again.</div><?php endif?><?php if($error!==''):?><div class="mjd-alert" role="alert"><?=e($error)?></div><?php endif?><?php if($limit>0):?><p><?=count($children)?> of <?=$limit?> sub-accounts used.</p><?php endif?><h2>Your Sub-Accounts</h2><?php if($children):?><ul><?php foreach($children as $child):?><li><?=e(trim($child['first_name'].' '.$child['last_name']))?> · <?=e((string)$child['email'])?></li><?php endforeach?></ul><?php else:?><p>No sub-accounts have been created.</p><?php endif?><?php if($limit===0||count($children)<$limit):?><h2>Create a Sub-Account</h2><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><label>First name<input name="first_name" required></label><label>Last name<input name="last_name" required></label><label>Email<input type="email" name="email" required></label><label>Business name<input name="company"></label><button class="btn btn-primary" type="submit">Create Sub-Account</button></form><?php endif?></div></section>
<?php render_footer(); ?>
