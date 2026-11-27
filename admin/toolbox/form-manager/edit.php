<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../includes/auth.php';
require_once __DIR__ . '/../../../includes/form_fields.php';
$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM forms WHERE form_id=?"); $stmt->execute([$id]); $form = $stmt->fetch();
if (!$form) { flash('warning','Custom form not found or this is a protected default form.'); redirect('/admin/toolbox/form-manager/index.php'); }
$fields = loadBuilderFields($pdo, $form['form_name']);
if (tableExists($pdo,'users_meta')) {
    $nickStmt=$pdo->prepare("SELECT value FROM users_meta WHERE `database`='forms' AND database_id=? AND `key`='form_nickname' ORDER BY meta_id DESC LIMIT 1");
    $nickStmt->execute([$id]);
    $savedNickname=$nickStmt->fetchColumn();
    $form['form_nickname']=$savedNickname!==false?$savedNickname:($form['form_title']?:$form['form_name']);
    $settingsStmt=$pdo->prepare("SELECT value FROM users_meta WHERE `database`='forms' AND database_id=? AND `key`='form_settings' ORDER BY meta_id DESC LIMIT 1");
    $settingsStmt->execute([$id]);
    $savedSettings=json_decode((string)($settingsStmt->fetchColumn() ?: '{}'),true);
} else {
    $form['form_nickname']=$form['form_title']?:$form['form_name'];
    $savedSettings=[];
}
$formSettings=is_array($savedSettings ?? null)?$savedSettings:[];
$existingTable=trim((string)($form['form_table'] ?? ''));
$formKey=strtolower((string)$form['form_name']);
$fieldTypes=array_column($fields,'type');
$profileFormNames=['member_contact_details_form','profile_photo_handler_form','listing_additional_details_form','about_member_form'];
if (in_array($formKey,['contact_form','contact_us','contact_us_form'],true)) {
    $defaultSubmissionTable='form_inquiries';
} elseif (in_array($formKey,['checkout_free_form','checkout_paid_form'],true) || in_array($formKey,$profileFormNames,true) || $formKey==='member_login' || strtolower($existingTable)==='login') {
    $defaultSubmissionTable='users_data';
} elseif ($formKey==='member_review_form') {
    $defaultSubmissionTable='users_reviews';
} elseif ($existingTable!=='' && tableExists($pdo,$existingTable)) {
    $defaultSubmissionTable=$existingTable;
} elseif (in_array('password',$fieldTypes,true) && in_array('email',$fieldTypes,true)) {
    $defaultSubmissionTable='users_data';
} else {
    $defaultSubmissionTable='website_contacts';
}
$savedTarget=trim((string)($formSettings['databaseTable'] ?? ''));
if ($savedTarget!=='' && tableExists($pdo,$savedTarget)) { $defaultSubmissionTable=$savedTarget; }
$primaryKeyQuery=$pdo->prepare("SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_key='PRI' ORDER BY ordinal_position LIMIT 1");
$primaryKeyQuery->execute([$defaultSubmissionTable]);
$tablePrimaryKey=(string)($primaryKeyQuery->fetchColumn() ?: '');
$defaultPrimaryKey=($savedTarget!=='' && strcasecmp($savedTarget,$defaultSubmissionTable)===0 && !empty($formSettings['primaryKey']))
    ? (string)$formSettings['primaryKey']
    : ($tablePrimaryKey!=='' ? $tablePrimaryKey : (string)$form['table_index']);
$formSettings=array_merge([
    'afterSubmit'=>'success_popup',
    'successMessage'=>'',
    'userNotification'=>(bool)$form['form_email_on'],
    'userEmailTemplate'=>(string)$form['email_template'],
    'adminNotification'=>(bool)$form['email_admin'],
    'adminEmailTemplate'=>(string)$form['email_template_admin'],
    'adminEmails'=>(string)$form['form_email_recipient'],
    'labelPosition'=>'above',
    'labelAsPlaceholder'=>false,
    'inputCssClasses'=>(string)$form['form_class'],
    'formElementId'=>(string)$form['form_element_id'],
    'formCssClasses'=>(string)$form['form_class'],
    'formInlineStyles'=>(string)$form['form_style'],
    'saveActionUrl'=>(string)$form['form_url'],
    'replaceAfterSubmit'=>(string)$form['form_action_div'],
    'databaseTable'=>$defaultSubmissionTable,
    'primaryKey'=>$defaultPrimaryKey,
],$formSettings);
$formSettings['databaseTable']=$defaultSubmissionTable;
$formSettings['primaryKey']=$defaultPrimaryKey;
$emailTemplates=[];
if (tableExists($pdo,'email_templates')) {
    $emailTemplates=$pdo->query("SELECT DISTINCT email_name FROM email_templates WHERE email_name<>'' ORDER BY email_name")->fetchAll(PDO::FETCH_COLUMN);
}
foreach (['userEmailTemplate','adminEmailTemplate'] as $templateKey) {
    if ($formSettings[$templateKey] !== '' && !in_array($formSettings[$templateKey],$emailTemplates,true)) {
        $emailTemplates[]=$formSettings[$templateKey];
    }
}
sort($emailTemplates,SORT_NATURAL|SORT_FLAG_CASE);
$databaseTableRows=$pdo->query("SELECT t.table_name, (SELECT c.column_name FROM information_schema.columns c WHERE c.table_schema=t.table_schema AND c.table_name=t.table_name AND c.column_key='PRI' ORDER BY c.ordinal_position LIMIT 1) AS primary_key FROM information_schema.tables t WHERE t.table_schema=DATABASE() ORDER BY t.table_name")->fetchAll(PDO::FETCH_ASSOC);
$databaseTables=array_column($databaseTableRows,'table_name');
$databasePrimaryKeys=[];
foreach ($databaseTableRows as $tableRow) { $databasePrimaryKeys[$tableRow['table_name']] = (string)($tableRow['primary_key'] ?? ''); }
$isNewForm = count($fields) === 0;
$fieldData = loadBuilderLists($pdo);
$pageTitle = 'Edit Form'; $activeMenu = 'forms';
$extraHead = '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap"><link rel="stylesheet" href="' . e($config['base_url']) . '/assets/css/form-builder.css?v=' . (int)filemtime(__DIR__ . '/../../../assets/css/form-builder.css') . '">';
require __DIR__ . '/../../../includes/header.php';
require __DIR__ . '/editor.php';
require __DIR__ . '/../../../includes/footer.php';
