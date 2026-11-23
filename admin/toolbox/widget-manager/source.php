<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');

$id=(int)($_GET['id']??0);
$name=trim((string)($_GET['name']??''));
$revisionId=(int)($_GET['revision']??0);
$widget=null;

if($revisionId>0){
    $stmt=$pdo->prepare("SELECT `value` FROM users_meta WHERE meta_id=? AND `database`='data_widgets' AND database_id=? AND `key`=?");
    $stmt->execute([$revisionId,$id>0?$id:-1,WIDGET_MANAGER_REVISION_META]);
    $snapshot=$stmt->fetchColumn();
    if($snapshot!==false){
        $revision=json_decode((string)$snapshot,true);
        if(is_array($revision)){
            $widget=['html_code'=>$revision['html']??'','css_code'=>$revision['css']??'','js_code'=>$revision['javascript']??'','widget_type'=>''];
        }
    }
}elseif($id>0){
    $row=find_data_widget($pdo,$id);
    if($row&&$row['manager_kind']!=='default'){
        $widget=['html_code'=>$row['widget_data'],'css_code'=>$row['widget_style'],'js_code'=>$row['widget_javascript'],'widget_type'=>$row['widget_type']];
    }
}elseif($name!==''){
    $shortCode='[widget='.$name.']';
    $stmt=$pdo->prepare("SELECT w.widget_data AS html_code,w.widget_style AS css_code,w.widget_javascript AS js_code,w.widget_type
        FROM data_widgets w
        WHERE (w.widget_name=? OR w.short_code=?)
        AND COALESCE((SELECT `value` FROM users_meta WHERE `database`='data_widgets' AND database_id=w.widget_id AND `key`=? ORDER BY meta_id DESC LIMIT 1),'custom')<>'default'
        ORDER BY CASE WHEN w.widget_name=? THEN 0 ELSE 1 END,w.widget_id DESC LIMIT 1");
    $stmt->execute([$name,$shortCode,WIDGET_MANAGER_KIND_META,$name]);
    $widget=$stmt->fetch(PDO::FETCH_ASSOC)?:null;

    if(!$widget){
        $stmt=$pdo->prepare("SELECT w.widget_data AS html_code,w.widget_style AS css_code,w.widget_javascript AS js_code,w.widget_type
            FROM data_widgets w
            WHERE w.widget_name=? AND (SELECT `value` FROM users_meta WHERE `database`='data_widgets' AND database_id=w.widget_id AND `key`=? ORDER BY meta_id DESC LIMIT 1)='default'
            ORDER BY w.widget_id DESC LIMIT 1");
        $stmt->execute([$name,WIDGET_MANAGER_KIND_META]);
        $widget=$stmt->fetch(PDO::FETCH_ASSOC)?:null;
    }

    if(!$widget){
        $widget=['html_code'=>'<div class="mjd-default-widget"><h2>'.htmlspecialchars($name,ENT_QUOTES,'UTF-8').'</h2></div>','css_code'=>'','js_code'=>'','widget_type'=>'Widget (Default)'];
    }
}

if(!$widget){http_response_code(404);echo json_encode(['ok'=>false,'message'=>'Widget source not found.']);exit;}
echo json_encode([
    'ok'=>true,
    'html'=>(string)($widget['html_code']??''),
    'css'=>(string)($widget['css_code']??''),
    'javascript'=>(string)($widget['js_code']??''),
    'widget_type'=>(string)($widget['widget_type']??''),
]);
