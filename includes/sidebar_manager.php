<?php

function sidebar_manager_defaults(): array {
    return ['Personal Post Feed','Global Website Search','Post Single Page','Member Profile Page','Post Search Result','Member Search Result'];
}

function sidebar_manager_default_widgets(): array {
    return [
        'Personal Post Feed' => ['Search Module - Keyword_Location'],
        'Global Website Search' => ['Module - Global Website Search', 'Banner - Responsive Size'],
        'Post Single Page' => ['Module - Posted by Author Snapshot', 'Module - Post Location Map', 'Module - Post Meta Details v2.0', 'Banner - Responsive Size', 'Display - Related Posts by Category', 'Module - Social Share'],
        'Member Profile Page' => ['Module - Member Contact Form', 'Banner - Responsive Size', 'Module - Social Share', 'Module - Member Related Searches'],
        'Post Search Result' => ['Search Module - Dynamic Sidebar Search', 'Banner - Responsive Size', 'Module - Newsletter Sign Up Form', 'Module - Member Join Offer'],
        'Member Search Result' => ['Search Module - Dynamic Sidebar Search', 'Banner - Responsive Size', 'Module - Newsletter Sign Up Form', 'Module - Member Join Offer'],
    ];
}

function ensure_sidebar_manager_defaults(PDO $pdo): void {
    if(!tableExists($pdo,'sidebars')||!tableExists($pdo,'data_widgets_rel'))return;
    static $ready=false;if($ready)return;$ready=true;
    $createdColumn=$pdo->query("SHOW COLUMNS FROM sidebars LIKE 'created_at'")->fetch(PDO::FETCH_ASSOC);
    if(!$createdColumn){$pdo->exec("ALTER TABLE sidebars ADD COLUMN created_at VARCHAR(14) NOT NULL DEFAULT '' AFTER date_updated");}
    $pdo->exec("UPDATE sidebars SET created_at=date_updated WHERE created_at='' AND date_updated<>''");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sidebar_manager_history (history_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, sidebar_id INT NOT NULL, snapshot LONGTEXT NOT NULL, created_at VARCHAR(14) NOT NULL, created_by VARCHAR(255) NOT NULL, KEY sidebar_history_idx (sidebar_id,history_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $check=$pdo->prepare('SELECT sidebar_id FROM sidebars WHERE name=? AND type=? LIMIT 1');
    $insert=$pdo->prepare('INSERT INTO sidebars (`name`,`desc`,`active`,`separator`,`css`,`script`,`date_updated`,`created_at`,`updated_by`,`short_code`,`type`,`div_id`,`div_class`) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $update=$pdo->prepare('UPDATE sidebars SET short_code=? WHERE sidebar_id=?');
    foreach(sidebar_manager_defaults() as $name){
        $check->execute([$name,'default']);
        $existingId=(int)$check->fetchColumn();
        if($existingId){$update->execute(['[sidebar='.$name.']',$existingId]);$sidebarId=$existingId;}
        else{$now=date('YmdHis');$insert->execute([$name,'',1,'','','',$now,$now,'System','[sidebar='.$name.']','default','', '']);$sidebarId=(int)$pdo->lastInsertId();}
        $hasItems=$pdo->prepare('SELECT COUNT(*) FROM data_widgets_rel WHERE sidebar_id=?');$hasItems->execute([$sidebarId]);
        if((int)$hasItems->fetchColumn()===0){
            $add=$pdo->prepare('INSERT INTO data_widgets_rel (widget_id,data_id,page_type,active,display_order,date_updated,updated_by,sidebar_id,website_id) VALUES (?,?,?,?,?,?,?,?,?)');
            foreach(sidebar_manager_default_widgets()[$name]??[] as $order=>$widgetName)$add->execute([$widgetName,'1','',1,$order+1,date('YmdHis'),(string)($_SESSION['admin_id']??'System'),$sidebarId,0]);
        }
    }
    $pdo->exec("UPDATE sidebars SET short_code=CONCAT('[sidebar=',name,']') WHERE type='custom'");
}

function sidebar_manager_rows(PDO $pdo, int $sidebarId): array {
    $q=$pdo->prepare('SELECT rel_id,widget_id,active,display_order FROM data_widgets_rel WHERE sidebar_id=? ORDER BY display_order,rel_id');
    $q->execute([$sidebarId]);return $q->fetchAll(PDO::FETCH_ASSOC);
}

function sidebar_shortcode_token(string $name): string {
    return trim($name);
}

function render_database_sidebar(PDO $pdo, string $name): string {
    if(!tableExists($pdo,'sidebars')||!tableExists($pdo,'data_widgets_rel'))return '';
    ensure_sidebar_manager_defaults($pdo);
    $name=trim($name);$oldSlug=strtolower(trim(preg_replace('/[^a-z0-9]+/i','-',$name),'-'));
    $q=$pdo->prepare('SELECT * FROM sidebars WHERE active=1 AND (name=? OR short_code=? OR short_code=?) ORDER BY CASE WHEN type="custom" THEN 0 ELSE 1 END,sidebar_id DESC LIMIT 1');
    $q->execute([$name,'[sidebar='.$name.']','[sidebar='.$oldSlug.']']);$sidebar=$q->fetch(PDO::FETCH_ASSOC);
    if(!$sidebar)return '';
    $items=sidebar_manager_rows($pdo,(int)$sidebar['sidebar_id']);$html='';
    foreach($items as $item){if(!(int)$item['active'])continue;$html.=render_database_widget($pdo,(string)$item['widget_id'],[],true);}
    if($html==='')return '';
    $id=trim((string)$sidebar['div_id']);$class=trim((string)$sidebar['div_class']);
    return '<aside'.($id!==''?' id="'.e($id).'"':'').' class="mjd-sidebar'.($class!==''?' '.e($class):'').'">'.$html.'</aside>';
}
