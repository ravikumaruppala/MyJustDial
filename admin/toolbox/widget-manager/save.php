<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../includes/auth.php';

if($_SERVER['REQUEST_METHOD']!=='POST')redirect('/admin/toolbox/widget-manager/index.php');
$wantsJson=(($_SERVER['HTTP_X_REQUESTED_WITH']??'')==='XMLHttpRequest');
if($wantsJson){
    if(!hash_equals(csrfToken(),(string)($_POST['csrf_token']??''))){http_response_code(419);header('Content-Type: application/json');echo json_encode(['ok'=>false,'message'=>'Session expired.']);exit;}
}else verifyCsrf();

$id=(int)($_POST['widget_id']??0);
$name=trim((string)($_POST['widget_name']??''));
$type=trim((string)($_POST['widget_type']??'Custom Widget'));
$html=(string)($_POST['html_code']??'');
$css=(string)($_POST['css_code']??'');
$javascript=(string)($_POST['js_code']??'');

if(($_POST['customize_default']??'')==='1'){
    $defaultName=trim((string)($_POST['default_name']??''));
    if($defaultName===''||$name===''){
        if($wantsJson){header('Content-Type: application/json');echo json_encode(['ok'=>false,'message'=>'Widget name is required.']);exit;}
        flash('danger','Widget name is required.');redirect('/admin/toolbox/widget-manager/index.php');
    }
    $type=trim((string)($_POST['widget_type']??'Widget (Default)'));
    if(!in_array($type,['Widget (Default)','Advertisement / Banner'],true)){
        $message='Choose a valid widget type.';
        if($wantsJson){http_response_code(422);header('Content-Type: application/json');echo json_encode(['ok'=>false,'message'=>$message]);exit;}
        flash('danger',$message);redirect('/admin/toolbox/widget-manager/index.php');
    }

    $base=widget_shortcode_token($name);
    if($base===''){
        $message='Enter a widget name that can be used in a shortcode.';
        if($wantsJson){http_response_code(422);header('Content-Type: application/json');echo json_encode(['ok'=>false,'message'=>$message]);exit;}
        flash('danger',$message);redirect('/admin/toolbox/widget-manager/index.php');
    }
    $baseName=$name;$suffix=1;
    $check=$pdo->prepare("SELECT COUNT(*) FROM data_widgets w WHERE (w.widget_name=? OR w.short_code=?) AND COALESCE((SELECT `value` FROM users_meta WHERE `database`='data_widgets' AND database_id=w.widget_id AND `key`=? ORDER BY meta_id DESC LIMIT 1),'custom')<>'default'");
    do{
        $name=$suffix===1?$baseName:$baseName.' ('.$suffix.')';
        $variable=widget_shortcode_token($name);
        $shortCode='[widget='.$variable.']';
        $check->execute([$name,$shortCode]);
        if(!(int)$check->fetchColumn())break;
        $suffix++;
    }while(true);

    try{
        $pdo->beginTransaction();
        $newId=insert_data_widget($pdo,$name,$shortCode,$type,$html,$css,$javascript,'custom');
        save_widget_revision($pdo,$newId,$html,$css,$javascript);
        $pdo->commit();
    }catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        if($wantsJson){http_response_code(500);header('Content-Type: application/json');echo json_encode(['ok'=>false,'message'=>'Unable to create custom widget: '.$e->getMessage()]);exit;}
        flash('danger','Unable to create custom widget: '.$e->getMessage());redirect('/admin/toolbox/widget-manager/index.php');
    }
    if($wantsJson){header('Content-Type: application/json');echo json_encode(['ok'=>true,'message'=>'Customized widget saved.','widget_id'=>$newId,'shortcode'=>$shortCode]);exit;}
    flash('success','Customized widget saved.');redirect('/admin/toolbox/widget-manager/index.php');
}

if($id<=0||$name===''){
    if($wantsJson){header('Content-Type: application/json');echo json_encode(['ok'=>false,'message'=>'Invalid widget.']);exit;}
    flash('danger','Invalid widget.');redirect('/admin/toolbox/widget-manager/index.php');
}
$widget=find_data_widget($pdo,$id);
if(!$widget||$widget['manager_kind']==='default'){
    if($wantsJson){header('Content-Type: application/json');echo json_encode(['ok'=>false,'message'=>'Widget not found.']);exit;}
    flash('danger','Widget not found.');redirect('/admin/toolbox/widget-manager/index.php');
}

$variable=widget_shortcode_token($name);
if($variable===''){
    $message='Enter a widget name that can be used in a shortcode.';
    if($wantsJson){http_response_code(422);header('Content-Type: application/json');echo json_encode(['ok'=>false,'message'=>$message]);exit;}
    flash('danger',$message);redirect('/admin/toolbox/widget-manager/edit.php?id='.$id);
}
$shortCode='[widget='.$variable.']';
$collision=$pdo->prepare("SELECT w.widget_id FROM data_widgets w WHERE (w.widget_name=? OR w.short_code=?) AND w.widget_id<>? AND COALESCE((SELECT `value` FROM users_meta WHERE `database`='data_widgets' AND database_id=w.widget_id AND `key`=? ORDER BY meta_id DESC LIMIT 1),'custom')<>'default' LIMIT 1");
$collision->execute([$name,$shortCode,$id,WIDGET_MANAGER_KIND_META]);
if($collision->fetchColumn()){
    $message='That widget name or shortcode is already in use.';
    if($wantsJson){http_response_code(409);header('Content-Type: application/json');echo json_encode(['ok'=>false,'message'=>$message]);exit;}
    flash('danger',$message);redirect('/admin/toolbox/widget-manager/edit.php?id='.$id);
}

try{
    $pdo->beginTransaction();
    if((string)$widget['short_code']!==$shortCode)add_widget_shortcode_alias($pdo,$id,(string)$widget['short_code']);
    update_data_widget($pdo,$id,$name,$shortCode,$type,$html,$css,$javascript);
    save_widget_revision($pdo,$id,$html,$css,$javascript);
    $pdo->commit();
}catch(Throwable $e){
    if($pdo->inTransaction())$pdo->rollBack();
    if($wantsJson){http_response_code(500);header('Content-Type: application/json');echo json_encode(['ok'=>false,'message'=>'Unable to save: '.$e->getMessage()]);exit;}
    flash('danger','Unable to save widget: '.$e->getMessage());redirect('/admin/toolbox/widget-manager/edit.php?id='.$id);
}
if($wantsJson){header('Content-Type: application/json');echo json_encode(['ok'=>true,'message'=>'Widget saved successfully.','shortcode'=>$shortCode]);exit;}
flash('success','Widget saved successfully.');redirect('/admin/toolbox/widget-manager/edit.php?id='.$id);
