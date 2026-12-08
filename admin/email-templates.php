<?php
require __DIR__.'/../includes/bootstrap.php';
require __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../website/includes/mailer.php';
require_once __DIR__.'/../website/includes/email_templates.php';
$site=require __DIR__.'/../website/config/site.php';
$mailSettings=is_file(__DIR__.'/../config/mail.php')?(require __DIR__.'/../config/mail.php'):[];
$mailSenderEmail=trim((string)($mailSettings['username']??''));$mailSenderName=trim((string)($mailSettings['from_name']??$site['name']??'Team'));
ensure_default_email_templates($pdo);
$pageTitle='Email Templates';$activeMenu='email-templates';$pageClass='email-templates-page';
$base=$config['base_url'];
$returnTo='email-templates.php';

if($_SERVER['REQUEST_METHOD']==='POST'){
    verifyCsrf();
    $action=(string)($_POST['action']??'');
    if($action==='upload-asset'){
        header('Content-Type: application/json; charset=utf-8');
        $upload=$_FILES['asset']??null;
        if(!$upload||$upload['error']!==UPLOAD_ERR_OK||$upload['size']>5*1024*1024){http_response_code(400);echo json_encode(['error'=>'Choose a file smaller than 5 MB.']);exit;}
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
        $extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp','application/pdf'=>'pdf','text/plain'=>'txt'];
        if(!isset($extensions[$mime])){http_response_code(400);echo json_encode(['error'=>'Supported files: JPG, PNG, GIF, WEBP, PDF, or TXT.']);exit;}
        $folder=__DIR__.'/../uploads/email-templates';if(!is_dir($folder)&&!mkdir($folder,0755,true)){http_response_code(500);echo json_encode(['error'=>'Could not prepare the template uploads folder.']);exit;}
        $filename=bin2hex(random_bytes(16)).'.'.$extensions[$mime];
        if(!move_uploaded_file($upload['tmp_name'],$folder.'/'.$filename)){http_response_code(500);echo json_encode(['error'=>'Could not save the uploaded file.']);exit;}
        echo json_encode(['url'=>rtrim($base,'/').'/uploads/email-templates/'.$filename,'mime'=>$mime]);exit;
    }
    $id=max(0,(int)($_POST['email_id']??0));
    if($action==='save'){
        $name=trim((string)($_POST['email_name']??''));
        $subject=trim((string)($_POST['email_subject']??''));
        $body=trim((string)($_POST['email_body']??''));
        $categoryId=max(0,(int)($_POST['category_id']??0));
        $categories=[0=>'My Saved Templates',1=>'Billing',2=>'Lead Emails',3=>'Customer Service',4=>'System Email'];
        $categoryLabel=$categories[$categoryId]??'My Saved Templates';
        if($categoryId>4){$q=$pdo->prepare('SELECT email_type FROM email_templates WHERE category_id=? ORDER BY email_id LIMIT 1');$q->execute([$categoryId]);$categoryLabel=(string)($q->fetchColumn()?:'System Email');}
        $triggers=trim((string)($_POST['triggers']??''));
        $signature=(int)($_POST['signature']??0)===1?1:0;
        $notemplate=max(0,min(4,(int)($_POST['include_wrapper']??0)));
        $unsubscribe=(int)($_POST['unsubscribe_link']??0)===1?1:0;
        $contentType=(string)($_POST['content_type']??'text/html');
        if(!in_array($contentType,['text/html','text/plain'],true))$contentType='text/html';
        if(!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/',$name)){
            flash('danger','Template name must use lowercase letters, numbers, and single dashes only.');
        }elseif($subject===''||$body===''){
            flash('danger','Enter an email subject and template body.');
        }else{
            $check=$pdo->prepare('SELECT email_id FROM email_templates WHERE email_name=? AND email_id<>? LIMIT 1');$check->execute([$name,$id]);
            if($check->fetchColumn())flash('danger','That template name is already in use.');
            else{
                if($id>0){
                    $q=$pdo->prepare('UPDATE email_templates SET email_name=?,email_type=?,email_subject=?,email_body=?,triggers=?,signature=?,category_id=?,notemplate=?,content_type=?,unsubscribe_link=? WHERE email_id=?');
                    $q->execute([$name,$categoryLabel,$subject,$body,$triggers, $signature,0,$notemplate,$contentType,$unsubscribe,$id]);
                    flash('success','Email template updated.');
                }else{
                    $q=$pdo->prepare('INSERT INTO email_templates (email_name,email_type,email_subject,email_body,date_created,triggers,website,email_from,priority,signature,category_id,notemplate,content_type,unsubscribe_link) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                    $q->execute([$name,$categoryLabel,$subject,$body,date('YmdHis'),$triggers,1,'website',0,$signature,0,$notemplate,$contentType,$unsubscribe]);
                    $id=(int)$pdo->lastInsertId();flash('success','Email template created.');
                }
                redirect('/admin/email-templates.php?tab=saved');
            }
        }
    }elseif($action==='delete'&&$id>0){
        $q=$pdo->prepare('SELECT email_name,category_id FROM email_templates WHERE email_id=?');$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if(!$row)flash('danger','Email template not found.');
        else{
            $used=false;$templateName=(string)$row['email_name'];
            if(tableExists($pdo,'forms')){$q=$pdo->prepare('SELECT COUNT(*) FROM forms WHERE email_template=? OR email_template_admin=?');$q->execute([$templateName,$templateName]);$used=(int)$q->fetchColumn()>0;}
            if(!$used&&tableExists($pdo,'membership_plan_settings'))foreach($pdo->query('SELECT settings_json FROM membership_plan_settings')->fetchAll(PDO::FETCH_COLUMN) as $settingsJson){$settings=json_decode((string)$settingsJson,true)?:[];if(in_array($templateName,[(string)($settings['signup_email']??''),(string)($settings['upgrade_email']??'')],true)){$used=true;break;}}
            if($used)flash('danger','This template is assigned to a form or membership plan. Unassign it before deleting.');
            else{$pdo->prepare('DELETE FROM email_templates WHERE email_id=?')->execute([$id]);flash('success','Email template deleted.');}
        }
    }elseif($action==='send-test'&&$id>0){
        $recipient=trim((string)($_POST['test_email']??''));
        $templateId=max(0,(int)($_POST['test_template_id']??$id));
        $q=$pdo->prepare('SELECT email_name FROM email_templates WHERE email_id=?');$q->execute([$templateId]);$name=(string)$q->fetchColumn();
        $senderName=trim((string)($_POST['sender_name']??''));$senderEmail=trim((string)($_POST['sender_email']??$mailSenderEmail));$replyTo=trim((string)($_POST['reply_to']??''));
        $configuredDomain=strtolower((string)(strrchr($mailSenderEmail,'@')?:''));$requestedDomain=strtolower((string)(strrchr($senderEmail,'@')?:''));
        $parseRecipients=static fn($input)=>preg_split('/[,;\s]+/',trim((string)$input),-1,PREG_SPLIT_NO_EMPTY)?:[];
        $cc=$parseRecipients($_POST['test_cc']??'');$bcc=$parseRecipients($_POST['test_bcc']??'');
        $extraRecipients=array_merge($cc,$bcc);
        if($name===''||!filter_var($recipient,FILTER_VALIDATE_EMAIL)||$senderName===''||!filter_var($senderEmail,FILTER_VALIDATE_EMAIL)||$requestedDomain!==$configuredDomain||($replyTo!==''&&!filter_var($replyTo,FILTER_VALIDATE_EMAIL))||count($extraRecipients)>10||array_filter($extraRecipients,static fn($email)=>!filter_var($email,FILTER_VALIDATE_EMAIL)))flash('danger','Enter valid email addresses for the recipient, sender, and optional CC/BCC fields.');
        else{
            $sent=send_email_template($pdo,$name,$recipient,['first_name'=>'Sample','last_name'=>'Member','full_name'=>'Sample Member','email'=>$recipient,'member_id'=>'123','plan_name'=>'Membership Plan','reset_url'=>$base.'/website/member-forgot-password.php'], '', '', ['sender_name'=>$senderName,'sender_email'=>$senderEmail,'reply_to'=>$replyTo,'cc'=>$cc,'bcc'=>$bcc,'include_signature'=>((int)($_POST['include_signature']??0)===1),'subject'=>(string)($_POST['test_subject']??''),'body'=>(string)($_POST['test_body']??'')]);
            flash($sent?'success':'danger',$sent?'Test email sent to '.$recipient.'.':'The test email could not be sent. Check config/mail.php and the server mail log.');
        }
    }
    redirect('/admin/email-templates.php');
}

$flashMessage=getFlash();
$faction=(string)($_GET['faction']??'');$id=max(0,(int)($_GET['email_id']??0));
$template=null;
if(in_array($faction,['edit','customize'],true)&&$id>0){
    $q=$pdo->prepare('SELECT * FROM email_templates WHERE email_id=?');$q->execute([$id]);$template=$q->fetch(PDO::FETCH_ASSOC)?:null;
    if(!$template){flash('danger','Email template not found.');redirect('/admin/email-templates.php');}
    if((int)$template['category_id']!==0){
        $cloneName=substr((string)$template['email_name'],0,220).'-custom-'.$id;
        $q=$pdo->prepare('SELECT email_id FROM email_templates WHERE email_name=? AND category_id=0 LIMIT 1');$q->execute([$cloneName]);$cloneId=(int)$q->fetchColumn();
        if($cloneId===0){
            $q=$pdo->prepare('INSERT INTO email_templates (email_name,email_type,email_subject,email_body,date_created,triggers,website,email_from,priority,signature,category_id,notemplate,content_type,unsubscribe_link) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $q->execute([$cloneName,$template['email_type'],$template['email_subject'],$template['email_body'],date('YmdHis'),$template['triggers'],$template['website'],$template['email_from'],0,$template['signature'],0,$template['notemplate'],$template['content_type'],$template['unsubscribe_link']]);
            $cloneId=(int)$pdo->lastInsertId();
        }
        redirect('/admin/email-templates.php?faction=edit&email_id='.$cloneId);
    }
    $faction='edit';
}
$editing=($faction==='add'||$faction==='edit');
$categoryMap=[0=>'My Saved Templates',1=>'Billing',2=>'Lead Emails',3=>'Customer Service',4=>'System Email'];
$testTemplates=$pdo->query('SELECT email_id,email_name,email_subject,email_body,email_type,category_id,notemplate,signature,content_type FROM email_templates ORDER BY priority DESC,email_id DESC')->fetchAll(PDO::FETCH_ASSOC);
foreach($pdo->query('SELECT category_id,MIN(email_type) AS email_type FROM email_templates GROUP BY category_id ORDER BY category_id')->fetchAll(PDO::FETCH_ASSOC) as $category){$catId=(int)$category['category_id'];if($catId>0)$categoryMap[$catId]=(string)$category['email_type'];}
$keyword=trim((string)($_GET['q']??''));$filterCategory=(string)($_GET['category']??'');$tab=(string)($_GET['tab']??'premade');if(!in_array($tab,['premade','saved'],true))$tab='premade';if($filterCategory==='0')$tab='saved';
$where=[];$params=[];
$where[]=$tab==='saved'?'category_id=0':'category_id<>0';
if($keyword!==''){$where[]='(email_name LIKE ? OR email_subject LIKE ? OR email_body LIKE ? OR email_type LIKE ?)';$like='%'.$keyword.'%';array_push($params,$like,$like,$like,$like);}
if($filterCategory!==''&&ctype_digit($filterCategory)){
    $selectedCategory=(int)$filterCategory;
    if($selectedCategory===0)$where[]='category_id=0';
    elseif($tab==='saved'){$where[]='email_type=?';$params[]=$categoryMap[$selectedCategory]??'';}
    else{$where[]='category_id=?';$params[]=$selectedCategory;}
}
$whereSql=' WHERE '.implode(' AND ',$where);
$q=$pdo->prepare('SELECT COUNT(*) FROM email_templates'.$whereSql);$q->execute($params);$total=(int)$q->fetchColumn();
$perPage=18;$page=max(1,(int)($_GET['page']??1));$pages=max(1,(int)ceil($total/$perPage));if($page>$pages)$page=$pages;$offset=($page-1)*$perPage;
$q=$pdo->prepare('SELECT * FROM email_templates'.$whereSql.' ORDER BY priority DESC,email_id DESC LIMIT '.$perPage.' OFFSET '.$offset);$q->execute($params);$templates=$q->fetchAll(PDO::FETCH_ASSOC);
$preMadeCount=(int)$pdo->query('SELECT COUNT(*) FROM email_templates WHERE category_id<>0')->fetchColumn();$savedCount=(int)$pdo->query('SELECT COUNT(*) FROM email_templates WHERE category_id=0')->fetchColumn();
$editor=$template?:['email_id'=>0,'email_name'=>'','email_type'=>'My Saved Templates','email_subject'=>'','email_body'=>'','triggers'=>'','signature'=>0,'category_id'=>0,'notemplate'=>0,'content_type'=>'text/html','unsubscribe_link'=>1];
$editorCategoryId=(int)$editor['category_id'];if($editorCategoryId===0&&isset($editor['email_type'])){$typeId=array_search((string)$editor['email_type'],[0=>'My Saved Templates',1=>'Billing',2=>'Lead Emails',3=>'Customer Service',4=>'System Email'],true);if($typeId!==false)$editorCategoryId=(int)$typeId;}
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='save'&&$flashMessage&&$flashMessage['type']==='danger'){
    $editor=array_merge($editor,['email_id'=>(int)($_POST['email_id']??0),'email_name'=>(string)($_POST['email_name']??''),'email_subject'=>(string)($_POST['email_subject']??''),'email_body'=>(string)($_POST['email_body']??''),'triggers'=>(string)($_POST['triggers']??''),'signature'=>(int)($_POST['signature']??0),'category_id'=>(int)($_POST['category_id']??0),'notemplate'=>max(0,min(4,(int)($_POST['include_wrapper']??0))),'content_type'=>(string)($_POST['content_type']??'text/html'),'unsubscribe_link'=>(int)($_POST['unsubscribe_link']??0)]);
    $editorCategoryId=(int)($_POST['category_id']??0);
    $faction=((int)$editor['email_id']>0?'edit':'add');
}
$extraHead='<link rel="stylesheet" href="'.e($base).'/assets/css/email-templates.css?v='.(is_file(__DIR__.'/../assets/css/email-templates.css')?filemtime(__DIR__.'/../assets/css/email-templates.css'):'1').'">';
require __DIR__.'/../includes/header.php';
?>
<section class="email-manager">
<?php if($flashMessage):?><div class="email-flash <?=e($flashMessage['type'])?>"><?=e($flashMessage['message'])?></div><?php endif;?>
<?php if($editing): ?>
  <form class="email-editor-form" method="post" action="email-templates.php?faction=<?=e($faction)?>&amp;email_id=<?=(int)$editor['email_id']?>">
    <input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="save"><input type="hidden" name="email_id" value="<?= (int)$editor['email_id'] ?>">
    <div class="email-editor-back"><a href="email-templates.php"><i class="fa fa-reply"></i> Back</a></div>
    <div class="email-editor-grid">
      <div class="email-editor-main">
        <div class="email-subject-row"><input id="emailSubject" name="email_subject" value="<?=e($editor['email_subject'])?>" placeholder="Enter Email Subject Line" required><button type="button" class="emoji-toggle" aria-label="Add emoji">☺</button><div class="emoji-picker" hidden><button type="button">😊</button><button type="button">🎉</button><button type="button">✅</button><button type="button">❤️</button><button type="button">📩</button></div></div>
        <div class="email-editor-shell">
          <div class="email-toolbar" role="toolbar" aria-label="Email formatting">
            <button type="button" data-command="undo" title="Undo">↶</button><button type="button" data-command="redo" title="Redo">↷</button><select data-font-family aria-label="Font family"><option value="Arial">Font Family</option><option>Arial</option><option>Georgia</option><option>Tahoma</option><option>Verdana</option></select><button type="button" data-command="bold" title="Bold"><b>B</b></button><button type="button" data-command="italic" title="Italic"><i>I</i></button><button type="button" data-command="underline" title="Underline"><u>U</u></button><button type="button" data-command="strikeThrough" title="Strikethrough"><s>S</s></button><select data-font-size aria-label="Font size"><option value="3">Aa</option><option value="2">Small</option><option value="4">Large</option><option value="5">Extra large</option></select><input type="color" data-fore-color value="#1678d3" aria-label="Font color"><button type="button" data-command="insertUnorderedList" title="Bulleted list">☷</button><button type="button" data-command="insertOrderedList" title="Numbered list">☰</button><button type="button" data-command="justifyLeft" title="Align left">≡</button><button type="button" data-command="justifyCenter" title="Center">☰</button><button type="button" data-insert-table title="Insert table">▦</button><button type="button" data-command="insertHorizontalRule" title="Insert divider">—</button><button type="button" data-command="removeFormat" title="Clear formatting">Tx</button><button type="button" data-source-toggle title="Edit HTML source">&lt;&gt;</button><button type="button" data-link title="Insert link">🔗</button><button type="button" data-image title="Insert image URL">▧</button><button type="button" data-upload-image title="Upload image">📷</button><button type="button" data-upload-file title="Upload file">📎</button><input type="file" data-image-file accept="image/png,image/jpeg,image/gif,image/webp" hidden><input type="file" data-any-file accept="image/png,image/jpeg,image/gif,image/webp,application/pdf,text/plain" hidden><button type="button" data-emoji-editor title="Insert emoji">☻</button><button type="button" data-variable-toggle>{} Variables</button>
            <select class="email-variable-select" data-variable-select aria-label="Insert a variable" hidden><option value="">Choose variable</option><?php foreach(['First_name'=>'First name','Last_name'=>'Last name','full_name'=>'Full name','email'=>'Email','member_id'=>'Member ID','plan_name'=>'Plan name','website_name'=>'Website name','website_url'=>'Website URL','reset_url'=>'Password reset URL','current_year'=>'Current year'] as $key=>$label):?><option value="%<?=$key?>%"><?=e($label)?></option><?php endforeach;?></select>
          </div>
          <div class="email-editor-canvas" id="emailEditor" contenteditable="true" data-placeholder="Type something"><?= (string)$editor['email_body'] ?></div>
          <div class="email-editor-status"><span>Use the Variables menu to insert values from the selected workflow.</span><span>Characters: <b id="emailCharacterCount">0</b></span></div>
        </div>
      </div>
      <aside class="email-editor-side">
        <section class="email-editor-settings"><button class="email-save-template" type="submit">Save Template</button>
          <label>Template # Name<input name="email_name" id="emailName" value="<?=e($editor['email_name'])?>" placeholder="lowercase-and-dashes" pattern="[a-z0-9]+(-[a-z0-9]+)*" required><small>No spaces. Only lowercase letters, numbers and dashes.</small></label>
          <label>Template Category<select name="category_id"><?php foreach([1=>'Billing',3=>'Customer Service',2=>'Lead Emails',0=>'My Saved Templates',4=>'System Email'] as $catId=>$catLabel):?><option value="<?=$catId?>" <?=$editorCategoryId===$catId?'selected':''?>><?=e($catLabel)?></option><?php endforeach;?></select></label>
          <label>Include Signature<select name="signature"><option value="0" <?=empty($editor['signature'])?'selected':''?>>No</option><option value="1" <?=!empty($editor['signature'])?'selected':''?>>Yes</option></select><small>Adds the configured email signature after the message.</small></label>
          <label>Include Default Template w/Logo<select name="include_wrapper"><?php foreach([0=>'Yes, Template + Logo Left',2=>'Yes, Template + Logo Center',3=>'Yes, Template + Logo Right',4=>'Yes, Template + No Logo',1=>'No, Do Not Use Template or Logo'] as $value=>$label):?><option value="<?=$value?>" <?=(int)$editor['notemplate']===$value?'selected':''?>><?=e($label)?></option><?php endforeach;?></select><small>Controls whether the branded email layout and logo appear when sent.</small></label>
          <label>Include Unsubscribe Link<select name="unsubscribe_link"><option value="1" <?=!empty($editor['unsubscribe_link'])?'selected':''?>>Yes</option><option value="0" <?=empty($editor['unsubscribe_link'])?'selected':''?>>No</option></select><small>Provides an unsubscribe variable for email content.</small></label>
          <label>Content Type<select name="content_type"><option value="text/html" <?=($editor['content_type']==='text/html'?'selected':'')?>>HTML Email</option><option value="text/plain" <?=($editor['content_type']==='text/plain'?'selected':'')?>>Plain Text</option></select></label>
          <label>Template Description<textarea name="triggers" rows="3" placeholder="What this email is used for"><?=e($editor['triggers'])?></textarea></label>
        </section>
<section class="email-content-blocks"><h2>Draggable Content Blocks</h2>
          <?php foreach(['Text with Image Right','Text with Image Left','2 Column Feature List','3 Column Feature List'] as $block):$isColumns=str_contains($block,'Column');$columnCount=str_starts_with($block,'3')?3:2; ?>
            <button type="button" draggable="true" class="email-content-block" data-content-block="<?=e($block)?>"><b><?=e($block)?></b>
              <span class="block-visual <?=$isColumns?'block-columns':''?> <?=$block==='Text with Image Left'?'image-left':''?>">
                <?php if($isColumns):for($column=0;$column<$columnCount;$column++):?><i class="block-copy"><?php for($bar=0;$bar<6;$bar++):?><em></em><?php endfor;?></i><?php endfor;?>
                <?php else:?><i class="block-copy"><?php for($bar=0;$bar<6;$bar++):?><em></em><?php endfor;?></i><svg class="block-image" viewBox="0 0 120 75" aria-hidden="true"><rect x="2" y="2" width="116" height="71" fill="#fff" stroke="#85898c" stroke-width="3"/><circle cx="86" cy="22" r="8" fill="#85898c"/><path d="M6 64 36 34l20 20 14-14 42 24" fill="#d5d9dc" stroke="#85898c" stroke-width="3"/></svg><?php endif;?>
              </span>
            </button>
          <?php endforeach;?>
        </section>
      </aside>
    </div>
    <textarea name="email_body" id="emailBody" hidden><?=e($editor['email_body'])?></textarea>
    <button type="submit" class="email-save-bottom">Save Template</button>
  </form>
<?php else: ?>
  <div class="email-manager-toolbar"><form class="email-filters" method="get"><input name="q" value="<?=e($keyword)?>" placeholder="Filter By Keyword"><select name="category" onchange="this.form.requestSubmit()"><option value="">Filter By Category</option><?php foreach($categoryMap as $catId=>$catLabel):?><option value="<?=$catId?>" <?=(string)$catId===$filterCategory?'selected':''?>><?=e($catLabel)?></option><?php endforeach;?></select><input type="hidden" name="tab" value="<?=e($tab)?>"><button class="email-filter-submit" type="submit">Filter</button></form><a class="email-new-template" href="email-templates.php?faction=add">New Email Template <i class="fa fa-plus"></i></a></div>
  <nav class="email-template-tabs"><a class="<?=$tab==='premade'?'active':''?>" href="email-templates.php?tab=premade">Pre-Made Templates (<?=number_format($preMadeCount)?>)</a><a class="<?=$tab==='saved'?'active':''?>" href="email-templates.php?tab=saved">Custom Templates (<?=number_format($savedCount)?>)</a></nav>
  <?php if(!$templates):?><div class="email-empty-state"><i class="fa fa-envelope-o"></i><h2>No email templates found</h2><p>Create a template or adjust the keyword and category filters.</p><a href="email-templates.php?faction=add">Create Email Template</a></div><?php else: ?>
  <div class="email-template-grid"><?php foreach($templates as $row):?><article class="email-template-card">
    <header><div><small><?=e($row['email_type']?:'Email Template')?></small><strong>ID: #<?= (int)$row['email_id']?> - <?=e($row['email_name'])?></strong></div><div class="email-card-actions"><button type="button" class="email-actions-toggle" aria-expanded="false">Actions <i class="fa fa-caret-down"></i></button><div class="email-actions-menu"><button type="button" data-preview-subject="<?=e($row['email_subject'])?>" data-preview-body="<?=e($row['email_body'])?>" data-notemplate="<?=(int)$row['notemplate']?>">Preview</button><button type="button" data-send-test="<?= (int)$row['email_id']?>">Send Test</button><a href="email-templates.php?faction=customize&amp;email_id=<?=(int)$row['email_id']?>">Customize</a><form method="post" onsubmit="return confirm('Delete this email template?')"><input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="email_id" value="<?=(int)$row['email_id']?>"><button type="submit" class="danger">Delete</button></form></div></div></header>
    <div class="email-card-subject"><i class="fa fa-envelope"></i> <?=e($row['email_subject'])?></div><iframe class="email-card-preview" title="Preview of <?=e($row['email_name'])?>" sandbox="" srcdoc="<?=e($row['email_body'])?>"></iframe><p class="email-card-description"><?=e($row['triggers']?:'Email template for '.$row['email_type'])?></p>
  </article><?php endforeach;?></div>
  <?php if($pages>1):?><nav class="email-pagination" aria-label="Template pages"><?php for($p=1;$p<=$pages;$p++):$query=$_GET;$query['page']=$p;?><a class="<?=$page===$p?'active':''?>" href="email-templates.php?<?=e(http_build_query($query))?>"><?=$p?></a><?php endfor;?></nav><?php endif;?>
  <?php endif;?>
<?php endif;?>
</section>
<div class="email-modal" id="emailPreviewModal" hidden><button type="button" class="email-modal-close" data-close-email-modal>× Close</button><section class="email-modal-dialog email-preview-dialog"><header id="emailPreviewSubject"></header><iframe id="emailPreviewFrame" title="Email preview" sandbox=""></iframe></section></div>
<div class="email-modal" id="emailTestModal" data-site-name="<?=e($site['name']??'Directory')?>" data-base-url="<?=e($base)?>" data-logo-url="<?=e(rtrim($base,'/').'/website/assets/images/logo.svg')?>" data-signature="<?=e($mailSettings['signature']??'')?>" hidden><button type="button" class="email-modal-close" data-close-email-modal>× Close</button><form class="email-modal-dialog email-test-form" id="emailTestForm" method="post"><input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="send-test"><input type="hidden" name="email_id" id="emailTestId"><input type="hidden" name="test_body" id="emailTestBody"><header class="email-compose-header"><strong>✉　|　Compose Email</strong><span><button type="button" data-test-preview>Send Test Email⌄</button><button type="submit">Send ➜</button></span></header><div class="email-compose-scroll"><div class="email-compose-grid"><label>From Name<input type="text" name="sender_name" value="<?=e($mailSenderName)?>" required></label><label>Template<select name="test_template_id" id="emailTestTemplate" required><?php foreach($testTemplates as $testTemplate):?><option value="<?=(int)$testTemplate['email_id']?>" data-subject="<?=e($testTemplate['email_subject'])?>" data-body="<?=e($testTemplate['email_body'])?>" data-notemplate="<?=(int)$testTemplate['notemplate']?>" data-content-type="<?=e($testTemplate['content_type'])?>"><?=e($testTemplate['email_name'].' - '.$testTemplate['email_subject'])?></option><?php endforeach;?></select><small>Choose the template to send.</small></label><label>From Email<input type="email" name="sender_email" value="<?=e($mailSenderEmail)?>" required><small>Must use the configured sender domain.</small></label><label>Include Default Website Signature?<select name="include_signature"><option value="0">None</option><option value="1">Website Signature</option></select></label></div><label class="email-reply-toggle"><input type="checkbox" id="replyToToggle"> Use Different Reply-To Address</label><label class="email-reply-field" id="replyToField" hidden>Reply-To Address<input type="email" name="reply_to" placeholder="reply@example.com"></label><label class="email-recipient-label">Primary Recipients<div class="email-recipient-row"><span>All One Email</span><input type="email" name="test_email" placeholder="you@example.com" required><button type="button" id="emailCcToggle">+ CC/BCC⌄</button></div><small>Enter the address where you want to receive this test email.</small></label><div class="email-cc-bcc" id="emailCcFields" hidden><label>CC<input type="text" name="test_cc" placeholder="comma separated email addresses"></label><label>BCC<input type="text" name="test_bcc" placeholder="comma separated email addresses"></label></div><label class="email-test-subject-label">Subject<input id="emailTestSubject" type="text" name="test_subject" required></label><nav class="email-compose-tabs"><button type="button" class="active" data-test-tab="content">Email Content</button><button type="button" data-test-tab="preview">Preview Email</button></nav><section class="email-compose-content" data-test-content><div id="emailTestEditor" class="email-test-editor" contenteditable="true" aria-label="Editable test email content"></div></section><section class="email-compose-content" data-test-preview-panel hidden><iframe id="emailTestPreviewFrame" title="Rendered test email preview" sandbox=""></iframe></section></div><footer><button type="button" data-close-email-modal>Cancel</button><button type="submit">Send ➜</button></footer></form></div>
<script>
(function(){
var actionButtons=document.querySelectorAll('.email-actions-toggle');
actionButtons.forEach(function(button){button.addEventListener('click',function(event){event.stopPropagation();var menu=button.nextElementSibling;document.querySelectorAll('.email-actions-menu.is-open').forEach(function(openMenu){if(openMenu!==menu)openMenu.classList.remove('is-open')});menu.classList.toggle('is-open');button.setAttribute('aria-expanded',menu.classList.contains('is-open')?'true':'false')})});
document.addEventListener('click',function(event){if(!event.target.closest('.email-card-actions'))document.querySelectorAll('.email-actions-menu.is-open').forEach(function(menu){menu.classList.remove('is-open')})});
var preview=document.getElementById('emailPreviewModal'),test=document.getElementById('emailTestModal'),testForm=document.getElementById('emailTestForm'),testTemplate=document.getElementById('emailTestTemplate'),testEditor=document.getElementById('emailTestEditor'),testBody=document.getElementById('emailTestBody');
function sampleVariables(){return{website_name:test.dataset.siteName,first_name:'Sample',last_name:'Member',full_name:'Sample Member',email:'sample@example.com',member_id:'123',plan_name:'Membership Plan',reset_url:location.origin+test.dataset.baseUrl+'/website/member-forgot-password.php',current_year:String(new Date().getFullYear()),lead_id:'123',amount:'100.00',transaction_id:'TEST-123',business_name:'Sample Business',rating:'5',review_text:'Sample review',reason:'Please update your listing.'}}
function escapeHtml(value){return String(value).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;')}
function replaceVariables(value){var vars=sampleVariables();return String(value).replace(/%{1,3}([a-z][a-z0-9_]*)%{1,3}/gi,function(match,key){return Object.prototype.hasOwnProperty.call(vars,key.toLowerCase())?vars[key.toLowerCase()]:match}).replace(/\{\{\s*([a-z][a-z0-9_]*)\s*\}\}/gi,function(match,key){return Object.prototype.hasOwnProperty.call(vars,key.toLowerCase())?vars[key.toLowerCase()]:match})}
function renderPreview(subject,body,mode,includeSignature,contentType){var rendered=replaceVariables(body);if(contentType==='text/plain')rendered='<div style="white-space:pre-wrap">'+escapeHtml(rendered)+'</div>';if(includeSignature&&test.dataset.signature)rendered+='<p>'+escapeHtml(test.dataset.signature).replace(/\n/g,'<br>')+'</p>';if(mode!=='1'){var logo=mode==='4'?'':'<div style="padding:18px 24px;text-align:'+(mode==='2'?'center':mode==='3'?'right':'left')+';border-bottom:1px solid #e2e7ec"><img src="'+test.dataset.logoUrl+'" alt="'+escapeHtml(test.dataset.siteName)+'" style="max-width:190px;max-height:48px"></div>';rendered='<div style="max-width:800px;margin:20px auto;background:#fff;padding:0 20px 24px">'+logo+'<div style="padding:24px">'+rendered+'</div></div>'}return'<!doctype html><html><head><meta charset="utf-8"><style>body{margin:0;padding:20px;background:#f3f6fa;color:#4b4b4b;font:15px Arial,sans-serif;line-height:1.5}a{color:#1678d3}img{max-width:100%}table{max-width:100%}</style></head><body>'+rendered+'</body></html>'}
function currentTestOption(){return testTemplate.options[testTemplate.selectedIndex]}
function updateTestPreview(){var option=currentTestOption();if(!option)return;var body=testEditor.innerHTML;testBody.value=body;var subject=document.getElementById('emailTestSubject').value,mode=option.dataset.notemplate||'1',type=option.dataset.contentType||'text/html';document.getElementById('emailTestPreviewFrame').srcdoc=renderPreview(subject,body,mode,test.querySelector('[name="include_signature"]').value==='1',type)}
function selectTestTemplate(id){var option=Array.from(testTemplate.options).find(function(item){return item.value===String(id)});if(option)testTemplate.value=option.value;var selected=currentTestOption();if(!selected)return;document.getElementById('emailTestId').value=selected.value;document.getElementById('emailTestSubject').value=selected.dataset.subject||'';testEditor.innerHTML=selected.dataset.body||'';testBody.value=testEditor.innerHTML;updateTestPreview()}
function openPreview(subject,body,mode){preview.hidden=true;document.getElementById('emailPreviewSubject').textContent='Subject: '+replaceVariables(subject);var frame=document.getElementById('emailPreviewFrame');frame.srcdoc='';requestAnimationFrame(function(){frame.srcdoc=renderPreview(subject,body,mode||'1',false,'text/html');preview.hidden=false})}
document.addEventListener('click',function(event){var previewButton=event.target.closest('[data-preview-subject]');if(previewButton){event.preventDefault();document.querySelectorAll('.email-actions-menu.is-open').forEach(function(menu){menu.classList.remove('is-open')});openPreview(previewButton.dataset.previewSubject,previewButton.dataset.previewBody,previewButton.dataset.notemplate);return}var testButton=event.target.closest('[data-send-test]');if(testButton){event.preventDefault();selectTestTemplate(testButton.dataset.sendTest);test.hidden=false}});
document.querySelectorAll('[data-close-email-modal]').forEach(function(button){button.addEventListener('click',function(){var modal=button.closest('.email-modal');if(modal){modal.hidden=true;if(modal===preview)document.getElementById('emailPreviewFrame').srcdoc=''}})});
[preview,test].forEach(function(modal){modal.addEventListener('click',function(event){if(event.target===modal){modal.hidden=true;if(modal===preview)document.getElementById('emailPreviewFrame').srcdoc=''}})});document.addEventListener('keydown',function(event){if(event.key==='Escape'){preview.hidden=true;test.hidden=true}});
testTemplate.addEventListener('change',function(){selectTestTemplate(this.value)});testEditor.addEventListener('input',updateTestPreview);document.getElementById('emailTestSubject').addEventListener('input',updateTestPreview);test.querySelector('[name="include_signature"]').addEventListener('change',updateTestPreview);
document.querySelectorAll('[data-test-tab]').forEach(function(button){button.addEventListener('click',function(){document.querySelectorAll('[data-test-tab]').forEach(function(tab){tab.classList.toggle('active',tab===button)});document.querySelector('[data-test-content]').hidden=button.dataset.testTab!=='content';document.querySelector('[data-test-preview-panel]').hidden=button.dataset.testTab!=='preview'})});document.querySelector('[data-test-preview]').addEventListener('click',function(){test.querySelector('[name="test_email"]').focus()});document.getElementById('replyToToggle').addEventListener('change',function(){var field=document.getElementById('replyToField');field.hidden=!this.checked;field.querySelector('input').required=this.checked});document.getElementById('emailCcToggle').addEventListener('click',function(){var fields=document.getElementById('emailCcFields');fields.hidden=!fields.hidden});
testForm.addEventListener('submit',function(event){testBody.value=testEditor.innerHTML;if(!testBody.value.trim()){event.preventDefault();alert('Enter email content before sending the test.')}});
var editor=document.getElementById('emailEditor'),bodyField=document.getElementById('emailBody'),count=document.getElementById('emailCharacterCount'),editorForm=document.querySelector('.email-editor-form');if(editor&&editorForm){function syncEditor(){bodyField.value=editor.innerHTML;count.textContent=editor.innerText.length}editor.addEventListener('input',syncEditor);editorForm.addEventListener('submit',syncEditor);document.querySelectorAll('[data-command]').forEach(function(button){button.addEventListener('click',function(){editor.focus();document.execCommand(button.dataset.command,false,null);syncEditor()})});var family=document.querySelector('[data-font-family]'),size=document.querySelector('[data-font-size]'),color=document.querySelector('[data-fore-color]');family.addEventListener('change',function(){editor.focus();document.execCommand('fontName',false,family.value);syncEditor()});size.addEventListener('change',function(){editor.focus();document.execCommand('fontSize',false,size.value);syncEditor()});color.addEventListener('input',function(){editor.focus();document.execCommand('foreColor',false,color.value);syncEditor()});document.querySelector('[data-link]').addEventListener('click',function(){var url=prompt('Enter link URL');if(url){editor.focus();document.execCommand('createLink',false,url);syncEditor()}});document.querySelector('[data-image]').addEventListener('click',function(){var url=prompt('Enter image URL');if(url){editor.focus();document.execCommand('insertImage',false,url);syncEditor()}});document.querySelector('[data-variable-toggle]').addEventListener('click',function(){document.querySelector('[data-variable-select]').hidden=false});document.querySelector('[data-variable-select]').addEventListener('change',function(){if(this.value){editor.focus();document.execCommand('insertText',false,this.value);this.value='';this.hidden=true;syncEditor()}});document.querySelector('[data-emoji-editor]').addEventListener('click',function(){editor.focus();document.execCommand('insertText',false,'😊');syncEditor()});editor.addEventListener('dragover',function(event){event.preventDefault()});editor.addEventListener('drop',function(event){event.preventDefault();editor.focus();document.execCommand('insertHTML',false,event.dataTransfer.getData('text/html'));syncEditor()});var subject=document.getElementById('emailSubject'),name=document.getElementById('emailName'),subjectEdited=!!subject.value;subject.addEventListener('input',function(){if(!subjectEdited){name.value=subject.value.toLowerCase().replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,'')}});name.addEventListener('input',function(){subjectEdited=true});var emojiToggle=document.querySelector('.emoji-toggle'),picker=document.querySelector('.emoji-picker');emojiToggle.addEventListener('click',function(){picker.hidden=!picker.hidden});picker.querySelectorAll('button').forEach(function(button){button.addEventListener('click',function(){subject.focus();var start=subject.selectionStart,end=subject.selectionEnd;subject.value=subject.value.slice(0,start)+button.textContent+subject.value.slice(end);subject.setSelectionRange(start+button.textContent.length,start+button.textContent.length);picker.hidden=true})});syncEditor()}

})();
</script>
<script>
(function(){var editor=document.getElementById('emailEditor');if(!editor)return;var csrf=document.querySelector('[name="csrf_token"]').value;function upload(file,image){var data=new FormData();data.append('csrf_token',csrf);data.append('action','upload-asset');data.append('asset',file);fetch('email-templates.php?faction=add',{method:'POST',body:data,credentials:'same-origin'}).then(function(response){return response.json().then(function(result){if(!response.ok)throw new Error(result.error||'Upload failed');return result})}).then(function(result){editor.focus();if(image&&result.mime.indexOf('image/')===0)document.execCommand('insertImage',false,result.url);else document.execCommand('insertHTML',false,'<a href="'+result.url+'" target="_blank" rel="noopener">Download '+file.name.replace(/[&<>"']/g,'')+'</a>');editor.dispatchEvent(new Event('input',{bubbles:true}))}).catch(function(error){alert(error.message)})}var imageInput=document.querySelector('[data-image-file]'),fileInput=document.querySelector('[data-any-file]');document.querySelector('[data-upload-image]').addEventListener('click',function(){imageInput.click()});document.querySelector('[data-upload-file]').addEventListener('click',function(){fileInput.click()});imageInput.addEventListener('change',function(){if(this.files[0])upload(this.files[0],true);this.value='' });fileInput.addEventListener('change',function(){if(this.files[0])upload(this.files[0],false);this.value=''})})();
(function(){var editor=document.getElementById('emailEditor');if(!editor)return;function blockMarkup(name){var placeholder=location.origin+document.getElementById("emailTestModal").dataset.baseUrl+"/assets/images/email-template-placeholder.svg";if(name==='2 Column Feature List')return '<table style="width:100%"><tr><td><h3>Feature one</h3><p>Describe this benefit.</p></td><td><h3>Feature two</h3><p>Describe this benefit.</p></td></tr></table>';if(name==='3 Column Feature List')return '<table style="width:100%"><tr><td><h3>Feature one</h3><p>Describe this benefit.</p></td><td><h3>Feature two</h3><p>Describe this benefit.</p></td><td><h3>Feature three</h3><p>Describe this benefit.</p></td></tr></table>';if(name==='Text with Image Left')return '<table style="width:100%"><tr><td width="35%"><img src="'+placeholder+'" alt="Replace image" width="200"></td><td><h3>Heading</h3><p>Write your message here.</p></td></tr></table>';return '<table style="width:100%"><tr><td><h3>Heading</h3><p>Write your message here.</p></td><td width="35%"><img src="'+placeholder+'" alt="Replace image" width="200"></td></tr></table>'}document.querySelectorAll('[data-content-block]').forEach(function(block){block.addEventListener('click',function(event){event.stopImmediatePropagation();editor.focus();document.execCommand('insertHTML',false,blockMarkup(block.dataset.contentBlock));editor.dispatchEvent(new Event('input',{bubbles:true}))},true);block.addEventListener('dragstart',function(event){event.stopImmediatePropagation();event.dataTransfer.setData('text/html',blockMarkup(block.dataset.contentBlock))},true)})})();
(function(){var editor=document.getElementById('emailEditor');if(!editor)return;document.querySelector('[data-insert-table]').addEventListener('click',function(){var columns=Math.min(5,Math.max(1,parseInt(prompt('Number of table columns', '2'),10)||2)),cells='';for(var i=0;i<columns;i++)cells+='<td>Cell '+(i+1)+'</td>';editor.focus();document.execCommand('insertHTML',false,'<table style="width:100%;border-collapse:collapse" border="1"><tr>'+cells+'</tr></table><p><br></p>');editor.dispatchEvent(new Event('input',{bubbles:true}))});document.querySelector('[data-source-toggle]').addEventListener('click',function(){var edited=prompt('Edit email HTML source',editor.innerHTML);if(edited!==null){editor.innerHTML=edited;editor.dispatchEvent(new Event('input',{bubbles:true}))}})})();
(function(){var editor=document.getElementById('emailEditor'),main=document.querySelector('.email-editor-main'),side=document.querySelector('.email-editor-side'),dragging=false;if(!editor)return;document.addEventListener('dragstart',function(event){if(event.target.closest&&event.target.closest('.email-content-block')){dragging=true;main.classList.add('is-dragging');side.classList.add('is-dragging')}},true);document.addEventListener('dragover',function(event){if(!dragging)return;var edge=75;if(event.clientY<edge)window.scrollBy(0,-18);else if(event.clientY>window.innerHeight-edge)window.scrollBy(0,18);[[main,event.clientY],[side,event.clientY]].forEach(function(pair){var panel=pair[0],rect=panel.getBoundingClientRect();if(event.clientX>=rect.left&&event.clientX<=rect.right){if(event.clientY<rect.top+edge)panel.scrollTop-=14;else if(event.clientY>rect.bottom-edge)panel.scrollTop+=14}})},true);function stopDragging(){dragging=false;main.classList.remove('is-dragging');side.classList.remove('is-dragging')}document.addEventListener('drop',stopDragging,true);document.addEventListener('dragend',stopDragging,true)})();
</script>
<?php require __DIR__.'/../includes/footer.php'; ?>
