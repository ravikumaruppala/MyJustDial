<?php
require __DIR__ . '/includes/bootstrap.php';
$member=require_member_account();
if(empty($member['plan_settings']['dashboard_verify_listing'])){header('Location: '.site_url('member-dashboard.php?notice=plan-feature'));exit;}
$error='';$sent=get_str('sent')==='1';
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{if(!hash_equals(csrfToken(),(string)($_POST['csrf_token']??'')))throw new RuntimeException('Your session expired. Refresh and try again.');
        $details=trim((string)($_POST['details']??''));if($details==='')throw new RuntimeException('Add details about your verification request.');
        $mailFile=__DIR__.'/../config/mail.php';$mailConfig=is_file($mailFile)?require $mailFile:[];$recipient=trim((string)($mailConfig['notification_email']??$mailConfig['username']??''));if($recipient==='')throw new RuntimeException('The website contact email is not configured. Please contact the site administrator.');
        $body="Listing verification request\nMember: ".$member['display_name']."\nEmail: ".$member['email']."\nMember ID: ".$member['user_id']."\nPlan: ".$member['plan_name']."\n\n".$details;
        if(!send_email_template($pdo,'listing-verification-request',$recipient,['first_name'=>$member['first_name'],'last_name'=>$member['last_name'],'full_name'=>$member['display_name'],'email'=>$member['email'],'member_id'=>$member['user_id'],'plan_name'=>$member['plan_name'],'details'=>$details],'Listing verification request',$body))throw new RuntimeException('The request could not be sent. Please contact the website administrator.');
        header('Location: '.site_url('member-verify-listing.php?sent=1'));exit;
    }catch(Throwable $e){$error=$e->getMessage();}
}
render_header(['title'=>'Verify Listing','member_portal'=>true,'member_section'=>'verify']);
?>
<section class="member-form-page"><div class="member-form-kicker">Verify Listing</div><div class="card form-card"><h1>Request Listing Verification</h1><?php if($sent):?><div class="mjd-notice" role="status">Your verification request has been sent.</div><?php else:?><p>Send supporting details to the website team so they can review your business listing.</p><?php if($error!==''):?><div class="mjd-alert" role="alert"><?=e($error)?></div><?php endif?><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><label>Verification details<textarea name="details" rows="7" required><?=e((string)($_POST['details']??''))?></textarea></label><button class="btn btn-primary" type="submit">Send Request</button></form><?php endif?></div></section>
<?php render_footer(); ?>
