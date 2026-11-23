<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/auth.php';
$id=max(0,(int)($_GET['id']??$_POST['id']??0));
$action=(string)($_GET['action']??'details');
if($action==='new'){header('Location: '.$config['base_url'].'/website/create-account.php?plan=free');exit;}
$q=$pdo->prepare('SELECT * FROM users_data WHERE user_id=? LIMIT 1');$q->execute([$id]);$member=$q->fetch(PDO::FETCH_ASSOC);
if(!$member){http_response_code(404);exit('Member not found.');}
$errors=[];$message='';
if($_SERVER['REQUEST_METHOD']==='POST'){
  verifyCsrf();
  if($action==='quick-edit'){
    $allowed=['first_name','last_name','email','company','phone_number','city','state_ln','zip_code'];$sets=[];$values=[];
    foreach($allowed as $field){$value=trim((string)($_POST[$field]??''));if($field==='email'&&!filter_var($value,FILTER_VALIDATE_EMAIL)){$errors[$field]='Enter a valid email address.';continue;}$sets[]="`$field`=?";$values[]=$value;}
    if(!$errors&&$sets){$values[]=$id;$pdo->prepare('UPDATE users_data SET '.implode(',',$sets).' WHERE user_id=?')->execute($values);$message='Member details updated.';$q->execute([$id]);$member=$q->fetch(PDO::FETCH_ASSOC);}
  }elseif($action==='password'){
    $pw=(string)($_POST['password']??'');if(strlen($pw)<8)$errors['password']='Password must contain at least 8 characters.';else{$pdo->prepare('UPDATE users_data SET password=? WHERE user_id=?')->execute([password_hash($pw,PASSWORD_DEFAULT),$id]);$message='Member password updated.';}
  }elseif($action==='delete'){
    if(($_POST['confirm_delete']??'')!=='DELETE')$errors['confirm_delete']='Type DELETE to confirm.';else{$pdo->beginTransaction();try{$pdo->prepare("DELETE FROM users_meta WHERE `database`='users_data' AND database_id=?")->execute([$id]);if(tableExists($pdo,'users_photo'))$pdo->prepare('DELETE FROM users_photo WHERE user_id=?')->execute([$id]);$pdo->prepare('DELETE FROM users_data WHERE user_id=?')->execute([$id]);$pdo->commit();flash('success','Member account deleted.');header('Location: '.$config['base_url'].'/admin/my-members.php');exit;}catch(Throwable $e){$pdo->rollBack();$errors['general']='Unable to delete this member account.';}}
  }elseif($action==='clone'){
    $email=trim((string)($_POST['email']??''));if(!filter_var($email,FILTER_VALIDATE_EMAIL))$errors['email']='Enter a valid new email address.';else{$check=$pdo->prepare('SELECT user_id FROM users_data WHERE email=?');$check->execute([$email]);if($check->fetchColumn())$errors['email']='That email address is already in use.';else{$columns=$pdo->query('SHOW COLUMNS FROM users_data')->fetchAll(PDO::FETCH_ASSOC);$copy=[];foreach($columns as $col){$f=$col['Field'];if($f==='user_id')continue;$copy[$f]=$member[$f]??null;} $copy['email']=$email;$copy['password']=password_hash(bin2hex(random_bytes(8)),PASSWORD_DEFAULT);$copy['token']=bin2hex(random_bytes(16));$copy['signup_date']=date('YmdHis');$copy['last_login']='';$safeSlug=strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/','-',($member['first_name']??'Member').' '.($member['last_name']??'')),'-'));$copy['filename']=($safeSlug?:'member').'-'.bin2hex(random_bytes(3));$names=array_keys($copy);$sql='INSERT INTO users_data (`'.implode('`,`',$names).'`) VALUES ('.implode(',',array_fill(0,count($names),'?')).')';$pdo->prepare($sql)->execute(array_values($copy));$newId=(int)$pdo->lastInsertId();flash('success','Member cloned as account #'.$newId.'. A password reset should be completed before sharing access.');header('Location: '.$config['base_url'].'/admin/my-members.php');exit;}}
  }
}
$pageTitle=ucwords(str_replace('-',' ',$action));$activeMenu='members';$pageClass='member-action-page';
$extraHead='<style>.member-action-card{max-width:850px;background:#fff;border:1px solid #e1e6ec;border-radius:7px;padding:22px}.member-action-card h1{font-size:22px;margin:0 0 16px}.member-action-card label{display:block;font-weight:600;margin:12px 0 5px}.member-action-card input{width:100%;max-width:520px;padding:10px;border:1px solid #ccd5df;border-radius:5px}.member-action-card button,.member-action-card .back{display:inline-block;margin-top:16px;padding:10px 16px;border:0;border-radius:5px;background:#286bd6;color:#fff;text-decoration:none;cursor:pointer}.member-action-card .error{color:#c00}.member-action-card table{border-collapse:collapse;width:100%}.member-action-card td{padding:9px;border-bottom:1px solid #e8edf2}</style>';
require __DIR__ . '/../includes/header.php';
?>
<section class="member-action-card">
<h1><?=e($pageTitle)?> — <?=e(trim($member['first_name'].' '.$member['last_name']))?> (#<?=$id?>)</h1>
<?php if($message):?><p class="notice notice-success"><?=e($message)?></p><?php endif?>
<?php foreach($errors as $err):?><p class="error"><?=e($err)?></p><?php endforeach?>
<?php if($action==='details'):?><table><?php foreach(['email'=>'Email','phone_number'=>'Phone','company'=>'Company','city'=>'City','state_ln'=>'State','subscription_id'=>'Membership Plan ID','active'=>'Status','signup_date'=>'Joined'] as $f=>$label):?><tr><td><b><?=e($label)?></b></td><td><?=e($member[$f]??'')?></td></tr><?php endforeach?></table>
<?php elseif($action==='quick-edit'):?><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="id" value="<?=$id?>"><?php foreach(['first_name'=>'First Name','last_name'=>'Last Name','email'=>'Email','company'=>'Company','phone_number'=>'Phone','city'=>'City','state_ln'=>'State','zip_code'=>'Postal Code'] as $f=>$label):?><label><?=e($label)?></label><input name="<?=e($f)?>" value="<?=e($member[$f]??'')?>"><?php endforeach?><button>Save Changes</button></form>
<?php elseif($action==='password'):?><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="id" value="<?=$id?>"><label>New Password</label><input type="password" name="password" minlength="8" required><button>Update Password</button></form>
<?php elseif($action==='delete'):?><p>This permanently deletes this member's account and associated member metadata and photos.</p><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="id" value="<?=$id?>"><label>Type DELETE to confirm</label><input name="confirm_delete" required><button style="background:#c00">Delete Account</button></form>
<?php elseif($action==='clone'):?><p>Create a copy of the member's listing information with a new email address. Password is reset separately.</p><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="id" value="<?=$id?>"><label>New account email address</label><input type="email" name="email" required><button>Clone Account</button></form>
<?php elseif($action==='payments'):?><h3>Payment History</h3><?php if(tableExists($pdo,'post_transactions')):$pay=$pdo->prepare('SELECT * FROM post_transactions WHERE bought_by=? ORDER BY created DESC');$pay->execute([$id]);$rows=$pay->fetchAll(PDO::FETCH_ASSOC);?><table><tr><th>Transaction ID</th><th>Invoice</th><th>Action</th><th>Date</th></tr><?php foreach($rows as $r):?><tr><td><?=e($r['post_transaction_id'])?></td><td><?=e($r['invoice_id'])?></td><td><?=e($r['payment_action'])?></td><td><?=e($r['created'])?></td></tr><?php endforeach?></table><?php if(!$rows):?><p>No payment records found.</p><?php endif?><?php else:?><p>Payment history table is unavailable.</p><?php endif?>
<?php elseif($action==='billing'):?><p>Credit-card updates require a configured payment gateway/customer token. No card data is stored or collected by this project page.</p><p>Configure a payment provider before enabling card updates.</p>
<?php else:?><p>Requested member action is not available.</p><?php endif?>
<a class="back" href="my-members.php">Back to Search Members</a>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
