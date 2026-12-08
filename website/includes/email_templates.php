<?php

/** Install editable core templates only when their stable names are not already present. */
function ensure_default_email_templates(PDO $pdo): void {
    if(!tableExists($pdo,'email_templates'))return;
    $defaults=[
        ['signup-confirmation','Customer Service','Your %%website_name%% account is ready','<h2>Welcome, %First_name%!</h2><p>Your account at %%website_name%% is ready.</p><p>You can sign in with <strong>%Email%</strong>.</p><p>Membership plan: %Plan_name%</p>',3],
        ['lead-submitted-admin','Lead Emails','A new lead was submitted','<h2>New lead submission</h2><p>%Full_name% submitted a new lead on %%website_name%%.</p><p>Contact email: %Email%</p><p>Lead ID: %Lead_id%</p>',2],
        ['payment-receipt','Billing','Payment received for %%website_name%%','<h2>Thank you for your payment</h2><p>Hello %First_name%,</p><p>We received your payment of %Amount% for %Plan_name%.</p><p>Transaction: %Transaction_id%</p>',1],
        ['review-notification','Customer Service','A new member review was submitted','<h2>New review submitted</h2><p>%Full_name% submitted a review for %Business_name%.</p><p>Rating: %Rating%</p><p>%Review_text%</p>',3],
        ['member-account-on-hold','System Email','Your account needs an update','<h2>Account update required</h2><p>Hello %First_name%,</p><p>Your %%website_name%% listing needs an update before it can be shown publicly.</p><p>%Reason%</p>',4],
        ['member-password-reset','System Email','Reset your %%website_name%% password','<h2>Password reset requested</h2><p>Hello %First_name%,</p><p>Use the link below to choose a new password:</p><p><a href="%%reset_url%%">Reset password</a></p><p>If you did not request this, you can ignore this email.</p>',4],
        ['admin-password-reset','System Email','Reset your %%website_name%% administrator password','<h2>Administrator password reset</h2><p>Hello %First_name%,</p><p>Use the link below within one hour to reset your administrator password:</p><p><a href="%%reset_url%%">Reset password</a></p><p>If you did not request this, you can ignore this email.</p>',4],
        ['contact-inquiry-confirmation','Customer Service','We received your message','<h2>Thank you for contacting %%website_name%%</h2><p>Hello %First_name%,</p><p>We received your message about %Form_name% and our team will get back to you.</p><p>Your message:</p><blockquote>%Message%</blockquote>',3],
        ['contact-inquiry-admin','System Email','New website inquiry from %Full_name%','<h2>New inquiry received</h2><p>%Full_name% submitted %Form_name%.</p><p>Email: %Email%<br>Phone: %Phone%</p><p>%Details%</p>',4],
        ['newsletter-subscription-confirmation','Customer Service','You are subscribed to %%website_name%% updates','<h2>Thanks for subscribing</h2><p>Hello %First_name%,</p><p>This email confirms that %Email% is subscribed to %%website_name%% updates.</p>',3],
        ['member-new-message','Customer Service','You received a new message on %%website_name%%','<h2>Hello %Member_name%,</h2><p>%Full_name% sent you a message about your listing.</p><p>Reply to %Email% or call %Phone%.</p><p>%Message%</p>',3],
        ['member-password-changed','System Email','Your %%website_name%% password was changed','<h2>Password changed</h2><p>Hello %First_name%,</p><p>The password for your %%website_name%% account was changed. If you did not make this change, contact support at %Support_email%.</p>',4],
        ['listing-verification-request','System Email','Listing verification request from %Full_name%','<h2>Listing verification requested</h2><p>%Full_name% requested verification for %Plan_name% (member #%Member_id%).</p><p>Email: %Email%</p><p>%Details%</p>',4],
    ];
    $check=$pdo->prepare('SELECT email_id FROM email_templates WHERE email_name=? LIMIT 1');
    $updateCategory=$pdo->prepare('UPDATE email_templates SET email_type=?,category_id=? WHERE email_id=?');
    $insert=$pdo->prepare('INSERT INTO email_templates (email_name,email_type,email_subject,email_body,date_created,triggers,website,email_from,priority,signature,category_id,notemplate,content_type,unsubscribe_link) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach($defaults as [$name,$type,$subject,$body,$category]){
        $check->execute([$name]);$existingId=$check->fetchColumn();if($existingId){$updateCategory->execute([$type,$category,$existingId]);continue;}
        $insert->execute([$name,$type,$subject,$body,date('YmdHis'),'system',1,'website',1,0,$category,0,'text/html',0]);
    }
}

/** Load one saved email template by its stable template name. */
function get_email_template(PDO $pdo, string $name): ?array {
    $name=trim($name);
    if($name===''||!tableExists($pdo,'email_templates'))return null;
    ensure_default_email_templates($pdo);
    $q=$pdo->prepare('SELECT * FROM email_templates WHERE email_name=? ORDER BY priority DESC,email_id DESC LIMIT 1');
    $q->execute([$name]);$row=$q->fetch(PDO::FETCH_ASSOC);
    return $row?:null;
}

/** Replace BD percent variables and common double-brace variables in subject/body. */
function render_email_template_text(string $text, array $variables, bool $html = false): string {
    $values=[];
    foreach($variables as $key=>$value){
        if(is_scalar($value)||$value===null)$values[strtolower((string)$key)]=(string)$value;
    }
    $render=static function(string $key)use($values,$html):?string{
        $key=strtolower($key);if(!array_key_exists($key,$values))return null;
        return $html?e($values[$key]):$values[$key];
    };
    $text=preg_replace_callback('/%{1,3}([a-z][a-z0-9_]*)%{1,3}/i',static function($match)use($render){$value=$render($match[1]);return $value===null?$match[0]:$value;},$text);
    return preg_replace_callback('/\{\{\s*([a-z][a-z0-9_]*)\s*\}\}/i',static function($match)use($render){$value=$render($match[1]);return $value===null?$match[0]:$value;},$text);
}

/** Build consistent site variables without overwriting values supplied by a workflow. */
function email_template_variables(array $variables = []): array {
    global $site,$config;
    if(!isset($site)||!is_array($site))$site=require __DIR__.'/../config/site.php';
    $defaults=[
        'website_name'=>(string)($site['name']??'Directory'),
        'website_url'=>rtrim((string)($config['base_url']??''),'/').'/website',
        'current_year'=>date('Y'),
        'current_date'=>date('F j, Y'),
        'support_email'=>(string)($site['email']??''),
    ];
    return array_change_key_case(array_merge($defaults,$variables),CASE_LOWER);
}

/** Render and send a database template; optional fallbacks preserve critical system messages. */
function send_email_template(PDO $pdo, string $name, string $recipient, array $variables = [], string $fallbackSubject = '', string $fallbackBody = '', array $options = []): bool {
    global $config;
    $template=get_email_template($pdo,$name);
    if(!$template&&$fallbackSubject==='')return false;
    $settingsFile=__DIR__.'/../../config/mail.php';$mailSettings=is_file($settingsFile)?(require $settingsFile):[];
    $variables=email_template_variables($variables);
    $html=$template?stripos((string)$template['content_type'],'html')!==false:(bool)preg_match('/<\w[\s>]/',$fallbackBody);
    $subject=$template?(string)$template['email_subject']:$fallbackSubject;
    $body=$template?(string)$template['email_body']:$fallbackBody;
    if(array_key_exists('body',$options))$body=(string)$options['body'];
    $unsubscribeUrl='';
    if($template&&(int)($template['unsubscribe_link']??0)===1&&filter_var($recipient,FILTER_VALIDATE_EMAIL)&&tableExists($pdo,'unsubscribe_list')){
        $token=bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO unsubscribe_list (email,code,type,date,definitive,website_id) VALUES (?,?,?,?,?,?)')->execute([$recipient,$token,'email-template',date('YmdHis'),0,1]);
        $unsubscribeUrl=rtrim((string)($config['base_url']??''),'/').'/website/email-unsubscribe.php?email='.rawurlencode($recipient).'&token='.$token;
        $variables['unsubscribe_link']=$unsubscribeUrl;
    }
    if(!$html){$body=preg_replace('/<\s*br\s*\/?>|<\s*\/p\s*>/i',"\n",$body);$body=html_entity_decode(strip_tags($body),ENT_QUOTES|ENT_HTML5,'UTF-8');}
    $subject=render_email_template_text($subject,$variables,false);
    if(array_key_exists('subject',$options))$subject=render_email_template_text(trim((string)$options['subject']),$variables,false);
    $body=render_email_template_text($body,$variables,$html);
    $includeSignature=array_key_exists('include_signature',$options)?(bool)$options['include_signature']:($template&&(int)($template['signature']??0)===1);
    if($includeSignature&&trim((string)($mailSettings['signature']??''))!==''){
        $signature=(string)$mailSettings['signature'];$body.=$html?'<br><br>'.nl2br(e($signature)):"\n\n".$signature;
    }
    if($unsubscribeUrl!==''&&strpos($body,$unsubscribeUrl)===false){
        $unsubscribe=$html?'<p style="margin-top:28px;border-top:1px solid #e4e8ec;padding-top:12px;font-size:12px;color:#718090">If you no longer want these emails, <a href="'.e($unsubscribeUrl).'">unsubscribe here</a>.</p>':"\n\nTo unsubscribe: ".$unsubscribeUrl;
        $body.=$unsubscribe;
    }
    $wrapperMode=(int)($template['notemplate']??1);
    if($template&&$wrapperMode!==1&&$html&&!preg_match('/<html\b/i',$body)){
        $siteName=e((string)($variables['website_name']??''));
        $logo=function_exists('asset_url')?asset_url('images/logo.svg'):rtrim((string)($config['base_url']??''),'/').'/website/assets/images/logo.svg';
        $alignment=[0=>'left',2=>'center',3=>'right'];$logoMarkup=$wrapperMode===4?'':'<div style="padding:18px 24px;border-bottom:1px solid #e2e7ec;text-align:'.($alignment[$wrapperMode]??'left').'"><img src="'.e($logo).'" alt="'.$siteName.'" style="max-width:190px;max-height:48px"></div>';
        $body='<div style="max-width:680px;margin:20px auto;background:#fff;border:1px solid #e2e7ec;border-radius:8px;overflow:hidden;font-family:Arial,sans-serif;color:#34485c">'.$logoMarkup.'<div style="padding:24px">'.$body.'</div></div>';
    }
    return send_site_email($recipient,$subject,$body,$html,isset($options['sender_name'])?(string)$options['sender_name']:null,isset($options['reply_to'])?(string)$options['reply_to']:null,isset($options['sender_email'])?(string)$options['sender_email']:null,(array)($options['cc']??[]),(array)($options['bcc']??[]));
}

/** Deliver the user/admin template notifications configured on an existing Form Manager form. */
function notify_form_email_templates(PDO $pdo, array $form, array $submittedValues, array $context = []): void {
    $variables=$submittedValues;
    foreach($form['fields']??[] as $field){
        if(($field['type']??'')==='password')unset($variables[$field['name']]);
    }
    foreach(array_keys($variables) as $key)if(substr((string)$key,-8)==='_confirm')unset($variables[$key]);
    $variables['form_name']=(string)($form['title']?:$form['name']);
    $variables['member_id']=(string)($context['member_id']??'');
    $variables['lead_id']=(string)($context['lead_id']??'');
    $userEmail=trim((string)value_by_type($form,$submittedValues,'email'));
    $variables['email']=$userEmail;
    $variables['first_name']=(string)($variables['first_name']??$variables['yourname']??$variables['name']??$variables['review_name']??'');
    if(strpos($variables['first_name'],' ')!==false)$variables['first_name']=strtok($variables['first_name'],' ');
    $variables['full_name']=(string)($variables['full_name']??$submittedValues['yourname']??$submittedValues['name']??$submittedValues['review_name']??trim((string)($submittedValues['first_name']??'').' '.(string)($submittedValues['last_name']??'')));
    $variables['phone']=(string)($variables['phone']??$variables['phone_number']??$variables['mobile']??'');
    $variables['message']=(string)($variables['message']??$variables['comments']??$variables['review_description']??'');
    $variables['review_text']=(string)($variables['review_text']??$variables['review_description']??'');
    $variables['rating']=(string)($variables['rating']??$variables['rating_overall']??'');
    if(strtolower((string)($context['workflow']??''))==='review'){
        $memberQuery=$pdo->prepare('SELECT first_name,last_name FROM users_data WHERE user_id=? LIMIT 1');
        $memberQuery->execute([(int)($context['member_id']??0)]);$member=$memberQuery->fetch(PDO::FETCH_ASSOC)?:[];
        $variables['business_name']=trim((string)($member['first_name']??'').' '.(string)($member['last_name']??''));
    }
    $safeDetails=[];
    foreach($variables as $key=>$value)if(is_scalar($value)&&trim((string)$value)!=='')$safeDetails[]=ucwords(str_replace('_',' ',(string)$key)).': '.(string)$value;
    $variables['details']=implode("\n",$safeDetails);

    $workflow=strtolower((string)($context['workflow']??''));
    $formName=strtolower((string)($form['name']??''));
    if($workflow===''&&stripos($formName,'newsletter')!==false)$workflow='newsletter';
    if($workflow===''&&in_array($formName,['contact_form','contact_us','contact_us_form','member_message_form'],true))$workflow='contact';
    if($workflow===''&&strtolower((string)($form['table']??''))==='leads')$workflow='lead';
    if($workflow===''&&$formName==='member_review_form')$workflow='review';
    if($formName==='member_message_form'){
        $memberQuery=$pdo->prepare('SELECT user_id,first_name,last_name,email FROM users_data WHERE user_id=? LIMIT 1');
        $memberQuery->execute([(int)($context['member_id']??0)]);$messageMember=$memberQuery->fetch(PDO::FETCH_ASSOC)?:[];
        $memberEmail=trim((string)($messageMember['email']??''));
        if(filter_var($memberEmail,FILTER_VALIDATE_EMAIL))send_email_template($pdo,'member-new-message',$memberEmail,array_merge($variables,[
            'member_name'=>trim((string)($messageMember['first_name']??'').' '.(string)($messageMember['last_name']??'')),
        ]));
    }
    $configuredUser=!empty($form['form_email_on'])?trim((string)($form['email_template']??'')):'';
    if($userEmail!==''&&filter_var($userEmail,FILTER_VALIDATE_EMAIL)){
        $customerTemplate=$configuredUser;
        if($customerTemplate===''){
            if($workflow==='newsletter')$customerTemplate='newsletter-subscription-confirmation';
            elseif(in_array($workflow,['contact','lead'],true))$customerTemplate='contact-inquiry-confirmation';
        }
        if($customerTemplate!=='')send_email_template($pdo,$customerTemplate,$userEmail,$variables);
    }

    $adminTemplate=!empty($form['email_admin'])?trim((string)($form['email_template_admin']??'')):'';
    $recipients=preg_split('/[,;\\s]+/',(string)($form['form_email_recipient']??''),-1,PREG_SPLIT_NO_EMPTY)?:[];
    if($adminTemplate===''&&in_array($workflow,['contact','lead','review'],true)){
        $adminTemplate=$workflow==='lead'?'lead-submitted-admin':($workflow==='review'?'review-notification':'contact-inquiry-admin');
        if(!$recipients){
            $mailFile=__DIR__.'/../../config/mail.php';$mailSettings=is_file($mailFile)?(require $mailFile):[];
            $recipients=[(string)($mailSettings['notification_email']??'')];
            if(!filter_var($recipients[0]??'',FILTER_VALIDATE_EMAIL))$recipients=[(string)($GLOBALS['site']['email']??'')];
        }
    }
    if($adminTemplate!=='')foreach(array_unique($recipients) as $recipient)if(filter_var($recipient,FILTER_VALIDATE_EMAIL))send_email_template($pdo,$adminTemplate,$recipient,$variables);
}

/** Send configured signup notifications after the new member record is committed. */
function send_member_signup_templates(PDO $pdo, array $form, array $values, array $context, int $userId, string $planName = ''): void {
    notify_form_email_templates($pdo,$form,$values,['member_id'=>$userId]);
    $settings=membership_settings_for($pdo,(int)($context['plan_id']??0));
    $formTemplate=!empty($form['form_email_on'])?trim((string)($form['email_template']??'')):'';
    $configuredSignup=trim((string)($settings['signup_email']??''));
    $name=$formTemplate!==''?$formTemplate:($configuredSignup!==''?$configuredSignup:'signup-confirmation');
    if($name==='')return;
    $recipient=trim((string)value_by_type($form,$values,'email'));
    if($recipient==='')return;
    $firstName=trim((string)($values['first_name']??''));
    $lastName=trim((string)($values['last_name']??''));
    if($firstName===''&&$lastName==='')$firstName=ucfirst((string)strstr($recipient,'@',true));
    $variables=[
        'first_name'=>$firstName,'last_name'=>$lastName,'full_name'=>trim($firstName.' '.$lastName),
        'email'=>$recipient,'member_id'=>$userId,'plan_name'=>$planName,
    ];
    if($formTemplate===''||$formTemplate!==''&&empty($form['form_email_on']))send_email_template($pdo,$name,$recipient,$variables);
    if(!empty($settings['signup_email_copy'])){
        $mailFile=__DIR__.'/../../config/mail.php';$mailSettings=is_file($mailFile)?(require $mailFile):[];
        $copyTo=trim((string)($mailSettings['notification_email']??$mailSettings['username']??''));
        if($copyTo!==''&&filter_var($copyTo,FILTER_VALIDATE_EMAIL))send_email_template($pdo,$name,$copyTo,array_merge($variables,['email'=>$recipient,'notification_copy'=>'Registration email copy']));
    }
}

/** Send the destination plan's configured upgrade email after a membership change. */
function send_member_upgrade_template(PDO $pdo, array $member, int $newPlanId, string $oldPlanName, string $newPlanName): void {
    $settings=membership_settings_for($pdo,$newPlanId);
    $name=trim((string)($settings['upgrade_email']??''));
    $email=trim((string)($member['email']??''));
    if($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL))return;
    $variables=[
        'first_name'=>(string)($member['first_name']??''),'last_name'=>(string)($member['last_name']??''),
        'full_name'=>trim((string)($member['first_name']??'').' '.(string)($member['last_name']??'')),
        'email'=>$email,'member_id'=>(int)($member['user_id']??0),
        'plan_name'=>$newPlanName,'previous_plan_name'=>$oldPlanName,
    ];
    try{
        if(!send_email_template($pdo,$name,$email,$variables))error_log('Membership changed, but the configured upgrade email could not be sent for user ID '.(int)($member['user_id']??0).'.');
        if(!empty($settings['upgrade_email_copy'])){
            $mailFile=__DIR__.'/../../config/mail.php';$mailSettings=is_file($mailFile)?(require $mailFile):[];
            $copyTo=trim((string)($mailSettings['notification_email']??$mailSettings['username']??''));
            if($copyTo!==''&&filter_var($copyTo,FILTER_VALIDATE_EMAIL))send_email_template($pdo,$name,$copyTo,array_merge($variables,['notification_copy'=>'Membership upgrade email copy']));
        }
    }catch(Throwable $e){error_log('Membership changed, but its notification email failed: '.$e->getMessage());}
}
