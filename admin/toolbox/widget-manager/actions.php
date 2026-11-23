<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../includes/auth.php';

$token=(string)($_GET['token']??'');
$action=(string)($_GET['action']??'');
$id=(int)($_GET['id']??0);
if(!hash_equals(csrfToken(),$token)){http_response_code(419);exit('Invalid action token.');}

$deleteWidget=static function(PDO $pdo,int $widgetId):void{
    $pdo->prepare("DELETE FROM users_meta WHERE `database`='data_widgets' AND database_id=? AND `key` IN (?,?,?)")
        ->execute([$widgetId,WIDGET_MANAGER_KIND_META,WIDGET_MANAGER_STATUS_META,WIDGET_MANAGER_CREATED_META]);
    $pdo->prepare("DELETE FROM users_meta WHERE `database`='data_widgets' AND database_id=? AND `key`=?")
        ->execute([$widgetId,WIDGET_MANAGER_REVISION_META]);
    $pdo->prepare('DELETE FROM data_widgets WHERE widget_id=?')->execute([$widgetId]);
};

if($action==='bulk'){
    $ids=array_values(array_unique(array_filter(array_map('intval',explode(',',(string)($_GET['ids']??''))),static function(int $widgetId):bool{return $widgetId>0;})));
    $operation=(string)($_GET['op']??'');
    if(!$ids||!in_array($operation,['enable','disable','delete'],true)){flash('warning','Choose an action and tick at least one widget.');redirect('/admin/toolbox/widget-manager/index.php');}
    $updated=0;
    $pdo->beginTransaction();
    try{
        foreach($ids as $widgetId){
            $widget=find_data_widget($pdo,$widgetId);
            if(!$widget||$widget['manager_kind']==='default')continue;
            if($operation==='delete')$deleteWidget($pdo,$widgetId);
            else{
                set_widget_manager_meta($pdo,$widgetId,WIDGET_MANAGER_STATUS_META,$operation==='enable'?'enabled':'disabled');
                $pdo->prepare('UPDATE data_widgets SET date_updated=?,updated_by=? WHERE widget_id=?')
                    ->execute([date('Y-m-d H:i:s'),(string)($_SESSION['admin_id']??''),$widgetId]);
            }
            $updated++;
        }
        $pdo->commit();
    }catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        throw $e;
    }
    if(!$updated)flash('warning','No custom widgets were updated.');
    else flash('success','Selected widgets updated.');
    redirect('/admin/toolbox/widget-manager/index.php');
}

$widget=find_data_widget($pdo,$id);
if(!$widget||$widget['manager_kind']==='default'){flash('warning','Widget not found.');redirect('/admin/toolbox/widget-manager/index.php');}

if($action==='export'){
    $safeName=trim(preg_replace('/[^a-zA-Z0-9_-]+/','-',(string)$widget['widget_name']),'-');
    $content="Widget: ".$widget['widget_name']."\r\nShortcode: ".$widget['short_code']."\r\n\r\n";
    $content.="===== HTML =====\r\n".(string)$widget['widget_data']."\r\n\r\n";
    $content.="===== CSS =====\r\n".(string)$widget['widget_style']."\r\n\r\n";
    $content.="===== JavaScript =====\r\n".(string)$widget['widget_javascript'];
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="widget-'.($safeName!==''?$safeName:'export').'.txt"');
    echo $content;
    exit;
}

if($action==='history'){
    save_widget_revision($pdo,$id,(string)$widget['widget_data'],(string)$widget['widget_style'],(string)$widget['widget_javascript']);
    flash('success','Widget history saved.');
}elseif($action==='delete'){
    $pdo->beginTransaction();
    try{$deleteWidget($pdo,$id);$pdo->commit();}
    catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    flash('success','Widget deleted.');
}elseif($action==='toggle'){
    $next=$widget['widget_status']==='enabled'?'disabled':'enabled';
    set_widget_manager_meta($pdo,$id,WIDGET_MANAGER_STATUS_META,$next);
    $pdo->prepare('UPDATE data_widgets SET date_updated=?,updated_by=? WHERE widget_id=?')
        ->execute([date('Y-m-d H:i:s'),(string)($_SESSION['admin_id']??''),$id]);
    flash('success','Widget '.$next.'.');
}elseif($action==='clone'){
    $base=(string)$widget['widget_name'].' (Copy';$suffix=')';$name=$base.$suffix;$number=2;
    $check=$pdo->prepare('SELECT COUNT(*) FROM data_widgets WHERE widget_name=? OR short_code=?');
    do{
        $variable=strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/','_',$name),'_'));
        $check->execute([$name,'[widget='.$variable.']']);
        if(!(int)$check->fetchColumn())break;
        $name=$base.' '.$number++.')';
    }while(true);
    $variable=strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/','_',$name),'_'));
    insert_data_widget($pdo,$name,'[widget='.$variable.']',(string)$widget['widget_type'],(string)$widget['widget_data'],(string)$widget['widget_style'],(string)$widget['widget_javascript'],'custom');
    flash('success','Widget cloned successfully.');
}else{
    flash('warning','Unknown widget action.');
}
redirect('/admin/toolbox/widget-manager/index.php');
