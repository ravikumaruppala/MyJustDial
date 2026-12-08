<?php
require __DIR__.'/includes/bootstrap.php';
$email=filter_var(trim((string)($_GET['email']??'')),FILTER_VALIDATE_EMAIL);
$token=(string)($_GET['token']??'');
$valid=false;
if($email&&preg_match('/^[a-f0-9]{64}$/',$token)&&tableExists($pdo,'unsubscribe_list')){
    $q=$pdo->prepare("SELECT id FROM unsubscribe_list WHERE email=? AND code=? AND type='email-template' AND definitive=0 LIMIT 1");
    $q->execute([$email,$token]);$unsubscribeId=(int)$q->fetchColumn();
    if($unsubscribeId>0){
        $pdo->beginTransaction();
        try{
            $pdo->prepare('UPDATE unsubscribe_list SET definitive=1,date=? WHERE id=?')->execute([date('YmdHis'),$unsubscribeId]);
            if(tableExists($pdo,'email_list')){
                $q=$pdo->prepare('SELECT id FROM email_list WHERE email=? ORDER BY id LIMIT 1');$q->execute([$email]);$listId=(int)$q->fetchColumn();
                if($listId>0)$pdo->prepare('UPDATE email_list SET status=0 WHERE email=?')->execute([$email]);
                else $pdo->prepare('INSERT INTO email_list (email,type,date_added,status,token,cookie,httpr,page) VALUES (?,?,?,?,?,?,?,?)')->execute([$email,'unsubscribe',date('YmdHis'),0,$token,'','','']);
            }
            $pdo->commit();$valid=true;
        }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();error_log('Email unsubscribe failed: '.$error->getMessage());}
    }
}
http_response_code($valid?200:400);
render_header(['title'=>'Email Preferences']);
?>
<section class="container content-page"><div class="card form-card"><h1><?=$valid?'You have been unsubscribed':'Unsubscribe link is invalid'?></h1><p><?=$valid?'This email address will no longer receive emails that include an unsubscribe option.':'This unsubscribe link is invalid or has already been used.'?></p></div></section>
<?php render_footer(); ?>
