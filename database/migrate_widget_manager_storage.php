<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}

require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/widget_helpers.php';

$tableExists=static function(PDO $pdo,string $table):bool{
    $stmt=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
    $stmt->execute([$table]);
    return (int)$stmt->fetchColumn()>0;
};
$availableColumns=$pdo->query("SHOW COLUMNS FROM data_widgets LIKE 'widget_id'")->fetch(PDO::FETCH_ASSOC);
if(!$availableColumns)throw new RuntimeException('The existing data_widgets table is unavailable.');
if(stripos((string)$availableColumns['Extra'],'auto_increment')===false){
    $pdo->exec('ALTER TABLE data_widgets MODIFY widget_id INT(5) NOT NULL AUTO_INCREMENT');
}
if(!$tableExists($pdo,'users_meta'))throw new RuntimeException('The existing users_meta table is unavailable.');

$customRows=$tableExists($pdo,'custom_widgets')?$pdo->query('SELECT * FROM custom_widgets ORDER BY widget_id')->fetchAll(PDO::FETCH_ASSOC):[];
$revisionRows=$tableExists($pdo,'widget_revisions')?$pdo->query('SELECT * FROM widget_revisions ORDER BY revision_id')->fetchAll(PDO::FETCH_ASSOC):[];
$idMap=[];

$pdo->beginTransaction();
try{
    $find=$pdo->prepare('SELECT widget_id FROM data_widgets WHERE short_code=? OR widget_name=? ORDER BY (short_code=?) DESC,widget_id LIMIT 1');
    foreach($customRows as $row){
        $oldShortCode=(string)$row['short_code'];
        $shortCode='[widget='.widget_shortcode_token((string)$row['widget_name']).']';
        $find->execute([$oldShortCode,$row['widget_name'],$oldShortCode]);
        $widgetId=$find->fetchColumn();
        if($widgetId===false){
            $widgetId=insert_data_widget(
                $pdo,(string)$row['widget_name'],$shortCode,(string)$row['widget_type'],
                (string)$row['html_code'],(string)$row['css_code'],(string)$row['js_code'],'custom',
                $row['widget_status']==='disabled'?'disabled':'enabled'
            );
        }else{
            $widgetId=(int)$widgetId;
            if($oldShortCode!==$shortCode)add_widget_shortcode_alias($pdo,$widgetId,$oldShortCode);
            update_data_widget(
                $pdo,$widgetId,(string)$row['widget_name'],$shortCode,(string)$row['widget_type'],
                (string)$row['html_code'],(string)$row['css_code'],(string)$row['js_code']
            );
            set_widget_manager_meta($pdo,$widgetId,WIDGET_MANAGER_KIND_META,'custom');
            set_widget_manager_meta($pdo,$widgetId,WIDGET_MANAGER_STATUS_META,$row['widget_status']==='disabled'?'disabled':'enabled');
            set_widget_manager_meta($pdo,$widgetId,WIDGET_MANAGER_CREATED_META,(string)$row['created_at']);
        }
        $pdo->prepare('UPDATE data_widgets SET date_updated=? WHERE widget_id=?')->execute([(string)$row['updated_at'],(int)$widgetId]);
        $idMap[(int)$row['widget_id']]=(int)$widgetId;
    }

    foreach($revisionRows as $revision){
        $oldWidgetId=(int)$revision['widget_id'];
        if(!isset($idMap[$oldWidgetId]))throw new RuntimeException('A widget revision references a widget that could not be migrated.');
        save_widget_revision(
            $pdo,$idMap[$oldWidgetId],(string)$revision['html_code'],(string)$revision['css_code'],(string)$revision['js_code']
        );
    }
    $pdo->commit();
}catch(Throwable $e){
    if($pdo->inTransaction())$pdo->rollBack();
    throw $e;
}

$migratedCustom=$pdo->query("SELECT COUNT(DISTINCT database_id) FROM users_meta WHERE `database`='data_widgets' AND `key`='".WIDGET_MANAGER_KIND_META."' AND `value`='custom'")->fetchColumn();
if((int)$migratedCustom<count($customRows)){
    throw new RuntimeException('Widget migration verification failed; legacy tables were retained.');
}

foreach(['custom_widgets','default_widgets_catalog','widget_revisions'] as $table){
    if($tableExists($pdo,$table))$pdo->exec('DROP TABLE `'.$table.'`');
}

echo 'Migrated '.$migratedCustom.' custom widgets and '.count($revisionRows).' revisions. Default widgets remain sourced from data_widgets_rel. Removed widget-manager auxiliary tables.' . PHP_EOL;
