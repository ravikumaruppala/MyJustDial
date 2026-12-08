<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../includes/auth.php';
require_once __DIR__ . '/../../../includes/sidebar_manager.php';
if($_SERVER['REQUEST_METHOD']!=='POST')redirect('/admin/toolbox/sidebar-manager/index.php');
verifyCsrf();ensure_sidebar_manager_defaults($pdo);
$action=(string)($_POST['action']??'save');$id=(int)($_POST['sidebar_id']??0);
$find=$pdo->prepare('SELECT * FROM sidebars WHERE sidebar_id=? LIMIT 1');$find->execute([$id]);$sidebar=$find->fetch(PDO::FETCH_ASSOC);
if($action==='create'){
    $name=trim((string)($_POST['name']??''));
    if($name===''){flash('danger','Enter a name for the sidebar.');redirect('/admin/toolbox/sidebar-manager/index.php?new=1');}
    $slug=sidebar_shortcode_token($name);if($slug===''){flash('danger','Enter a valid sidebar name.');redirect('/admin/toolbox/sidebar-manager/index.php?new=1');}
    $check=$pdo->prepare('SELECT sidebar_id FROM sidebars WHERE name=? AND type="custom" LIMIT 1');$check->execute([$name]);
    if($check->fetchColumn()){flash('danger','A custom sidebar with that name already exists.');redirect('/admin/toolbox/sidebar-manager/index.php?new=1');}
    $now=date('YmdHis');$pdo->prepare('INSERT INTO sidebars (`name`,`desc`,`active`,`separator`,`css`,`script`,`date_updated`,`created_at`,`updated_by`,`short_code`,`type`,`div_id`,`div_class`) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$name,'',1,'','','',$now,$now,(string)($_SESSION['admin_id']??''),'[sidebar='.$name.']','custom','','']);
    flash('success','Sidebar created. Add widgets and save your changes.');redirect('/admin/toolbox/sidebar-manager/index.php?sidebar_id='.(int)$pdo->lastInsertId().'&customize=1');
}
if($action==='delete'){
    if(!$sidebar||$sidebar['type']!=='custom'){flash('danger','Only custom sidebars can be deleted.');redirect('/admin/toolbox/sidebar-manager/index.php');}
    $pdo->beginTransaction();try{$pdo->prepare('DELETE FROM data_widgets_rel WHERE sidebar_id=?')->execute([$id]);$pdo->prepare('DELETE FROM sidebars WHERE sidebar_id=?')->execute([$id]);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    flash('success','Custom sidebar deleted.');redirect('/admin/toolbox/sidebar-manager/index.php');
}
if($action==='toggle'){
    if(!$sidebar||$sidebar['type']!=='custom'){flash('danger','Default sidebars cannot be disabled.');redirect('/admin/toolbox/sidebar-manager/index.php');}
    $pdo->prepare('UPDATE sidebars SET active=?,date_updated=?,updated_by=? WHERE sidebar_id=?')->execute([!(int)$sidebar['active'],date('YmdHis'),(string)($_SESSION['admin_id']??''),$id]);
    flash('success','Custom sidebar status updated.');redirect('/admin/toolbox/sidebar-manager/index.php');
}
if($action==='clone'){
    if(!$sidebar||$sidebar['type']!=='custom'){flash('danger','Only custom sidebars can be cloned.');redirect('/admin/toolbox/sidebar-manager/index.php');}
    $base=(string)$sidebar['name'].' (Copy';$suffix=1;$check=$pdo->prepare('SELECT COUNT(*) FROM sidebars WHERE name=? AND type="custom"');
    do{$name=$base.($suffix===1?'':' '.$suffix).')';$check->execute([$name]);$exists=(int)$check->fetchColumn();$suffix++;}while($exists);
    $now=date('YmdHis');$pdo->beginTransaction();try{
        $pdo->prepare('INSERT INTO sidebars (`name`,`desc`,`active`,`separator`,`css`,`script`,`date_updated`,`created_at`,`updated_by`,`short_code`,`type`,`div_id`,`div_class`) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$name,(string)$sidebar['desc'],1,(string)$sidebar['separator'],(string)$sidebar['css'],(string)$sidebar['script'],$now,$now,(string)($_SESSION['admin_id']??''),'[sidebar='.$name.']','custom',(string)$sidebar['div_id'],(string)$sidebar['div_class']]);$copyId=(int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO data_widgets_rel (widget_id,data_id,page_type,active,display_order,date_updated,updated_by,sidebar_id,website_id) SELECT widget_id,data_id,page_type,active,display_order,?,?,?,website_id FROM data_widgets_rel WHERE sidebar_id=?')->execute([$now,(string)($_SESSION['admin_id']??''),$copyId,$id]);$pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    flash('success','Sidebar cloned.');redirect('/admin/toolbox/sidebar-manager/index.php?sidebar_id='.$copyId.'&customize=1');
}
if($action==='history'){
    if(!$sidebar||$sidebar['type']!=='custom'){flash('danger','Only custom sidebars have history.');redirect('/admin/toolbox/sidebar-manager/index.php');}
    $snapshot=['sidebar'=>$sidebar,'widgets'=>sidebar_manager_rows($pdo,$id)];$pdo->prepare('INSERT INTO sidebar_manager_history (sidebar_id,snapshot,created_at,created_by) VALUES (?,?,?,?)')->execute([$id,json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),date('YmdHis'),(string)($_SESSION['admin_id']??'')]);
    flash('success','Sidebar history saved.');redirect('/admin/toolbox/sidebar-manager/index.php');
}
if(!$sidebar){flash('danger','Sidebar not found.');redirect('/admin/toolbox/sidebar-manager/index.php');}
$name=trim((string)($_POST['name']??$sidebar['name']));$slug=sidebar_shortcode_token($name);
if($name===''||$slug===''){flash('danger','Enter a valid sidebar name.');redirect('/admin/toolbox/sidebar-manager/index.php?sidebar_id='.$id.'&customize=1');}
$items=array_values((array)($_POST['widgets']??[]));$validWidgets=[];
$known=$pdo->query('SELECT widget_name FROM data_widgets UNION SELECT widget_id AS widget_name FROM data_widgets_rel')->fetchAll(PDO::FETCH_COLUMN);
$known=array_fill_keys(array_map('strval',$known),true);
foreach(sidebar_manager_default_widgets() as $defaultWidgets)foreach($defaultWidgets as $defaultWidget)$known[$defaultWidget]=true;
foreach($items as $widget){$widget=trim((string)$widget);if($widget!==''&&isset($known[$widget]))$validWidgets[]=$widget;}
if($sidebar['type']==='default'){
    $check=$pdo->prepare('SELECT sidebar_id FROM sidebars WHERE name=? AND type="custom" LIMIT 1');$check->execute([$name]);$customId=(int)$check->fetchColumn();
    if($customId){$id=$customId;}else{
        $now=date('YmdHis');$pdo->prepare('INSERT INTO sidebars (`name`,`desc`,`active`,`separator`,`css`,`script`,`date_updated`,`created_at`,`updated_by`,`short_code`,`type`,`div_id`,`div_class`) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$name,(string)$sidebar['desc'],1,(string)$sidebar['separator'],(string)$sidebar['css'],(string)$sidebar['script'],$now,$now,(string)($_SESSION['admin_id']??''),'[sidebar='.$name.']','custom',(string)$sidebar['div_id'],(string)$sidebar['div_class']]);$id=(int)$pdo->lastInsertId();
    }
}else{
    $dupe=$pdo->prepare('SELECT sidebar_id FROM sidebars WHERE name=? AND type="custom" AND sidebar_id<>? LIMIT 1');$dupe->execute([$name,$id]);
    if($dupe->fetchColumn()){flash('danger','Another custom sidebar already uses that name.');redirect('/admin/toolbox/sidebar-manager/index.php?sidebar_id='.$id.'&customize=1');}
}
$pdo->beginTransaction();try{
    $pdo->prepare('UPDATE sidebars SET name=?,short_code=?,date_updated=?,updated_by=? WHERE sidebar_id=?')->execute([$name,'[sidebar='.$name.']',date('YmdHis'),(string)($_SESSION['admin_id']??''),$id]);
    $pdo->prepare('DELETE FROM data_widgets_rel WHERE sidebar_id=?')->execute([$id]);
    $insert=$pdo->prepare('INSERT INTO data_widgets_rel (widget_id,data_id,page_type,active,display_order,date_updated,updated_by,sidebar_id,website_id) VALUES (?,?,?,?,?,?,?,?,?)');
    foreach($validWidgets as $order=>$widget)$insert->execute([$widget,'1','',1,$order+1,date('YmdHis'),(string)($_SESSION['admin_id']??''),$id,0]);
    $pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
flash('success','Sidebar saved. Its website shortcode is [sidebar='.$name.'].');redirect('/admin/toolbox/sidebar-manager/index.php?sidebar_id='.$id.'&customize=1');
