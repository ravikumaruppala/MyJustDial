<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../includes/auth.php';
$pageTitle='Widget Manager';$activeMenu='widgets';
$q=trim($_GET['q']??'');$status=$_GET['status']??'all';
$allowedPageSizes=[10,25,50,100];
$customPerPage=(int)($_GET['custom_per_page']??25);if(!in_array($customPerPage,$allowedPageSizes,true)){$customPerPage=25;}
$defaultPerPage=(int)($_GET['default_per_page']??25);if(!in_array($defaultPerPage,$allowedPageSizes,true)){$defaultPerPage=25;}
$dateField=$_GET['date_field']??'updated_at';
if(!in_array($dateField,['updated_at','created_at'],true)){$dateField='updated_at';}
$validDate=static function($value):?string{
    if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$value)){return null;}
    $date=DateTime::createFromFormat('!Y-m-d',$value);
    return $date&&$date->format('Y-m-d')===$value?$value:null;
};
$dateFrom=$validDate($_GET['date_from']??null);
$dateTo=$validDate($_GET['date_to']??null);
if($dateFrom&&$dateTo&&$dateFrom>$dateTo){[$dateFrom,$dateTo]=[$dateTo,$dateFrom];}
$sort=$_GET['sort']??'widget_id';$direction=strtolower($_GET['direction']??'asc');
$sortColumns=['widget_id'=>'w.widget_id','widget_name'=>'w.widget_name','widget_status'=>'widget_status','created_at'=>'created_at','updated_at'=>'updated_at'];
if(!isset($sortColumns[$sort])){$sort='widget_id';}
if(!in_array($direction,['asc','desc'],true)){$direction='desc';}
$kindExpr="COALESCE((SELECT `value` FROM users_meta WHERE `database`='data_widgets' AND database_id=w.widget_id AND `key`='mjd_widget_manager_kind' ORDER BY meta_id DESC LIMIT 1),'custom')";
$statusExpr="COALESCE((SELECT `value` FROM users_meta WHERE `database`='data_widgets' AND database_id=w.widget_id AND `key`='mjd_widget_manager_status' ORDER BY meta_id DESC LIMIT 1),'enabled')";
$createdExpr="COALESCE((SELECT `value` FROM users_meta WHERE `database`='data_widgets' AND database_id=w.widget_id AND `key`='mjd_widget_manager_created_at' ORDER BY meta_id DESC LIMIT 1),w.date_updated)";
$updatedExpr='w.date_updated';
$where="$kindExpr<>'default'";$params=[];
if($q!==''){$where.=" AND (widget_name LIKE ? OR short_code LIKE ?)";$like='%'.$q.'%';$params=[$like,$like];}
if(in_array($status,['enabled','disabled'],true)){$where.=" AND $statusExpr=?";$params[]=$status;}
$dateColumn=$dateField==='created_at'?$createdExpr:$updatedExpr;
if($dateFrom){$where.=" AND ".$dateColumn." >= ?";$params[]=$dateFrom.' 00:00:00';}
if($dateTo){$where.=" AND ".$dateColumn." <= ?";$params[]=$dateTo.' 23:59:59';}
$customCountStmt=$pdo->prepare("SELECT COUNT(*) FROM data_widgets w WHERE $where");$customCountStmt->execute($params);$customCount=(int)$customCountStmt->fetchColumn();
$customPages=max(1,(int)ceil($customCount/$customPerPage));$customPage=max(1,min((int)($_GET['custom_page']??1),$customPages));
$sql="SELECT w.*,$statusExpr AS widget_status,$createdExpr AS created_at,$updatedExpr AS updated_at FROM data_widgets w WHERE $where ORDER BY ".$sortColumns[$sort]." ".strtoupper($direction).", widget_id DESC LIMIT ".$customPerPage." OFFSET ".(($customPage-1)*$customPerPage);
$stmt=$pdo->prepare($sql);$stmt->execute($params);$custom=$stmt->fetchAll();
$defaultCount=(int)$pdo->query("SELECT COUNT(*) FROM (SELECT widget_id FROM data_widgets_rel WHERE widget_id IS NOT NULL AND widget_id<>'' GROUP BY widget_id) default_widgets")->fetchColumn();
$defaultPages=max(1,(int)ceil($defaultCount/$defaultPerPage));$defaultPage=max(1,min((int)($_GET['default_page']??1),$defaultPages));
$defaultsStmt=$pdo->prepare("SELECT widget_id AS widget_name,MIN(rel_id) AS relation_id FROM data_widgets_rel WHERE widget_id IS NOT NULL AND widget_id<>'' GROUP BY widget_id ORDER BY widget_id LIMIT ".$defaultPerPage." OFFSET ".(($defaultPage-1)*$defaultPerPage));$defaultsStmt->execute();$defaults=$defaultsStmt->fetchAll();
foreach($defaults as &$default){
    $variable=widget_shortcode_token((string)$default['widget_name']);
    $default['short_code']='[widget='.$variable.']';
}
unset($default);
$columnLink=static function(string $column,string $label)use($sort,$direction,$q,$status,$dateField,$dateFrom,$dateTo,$customPerPage,$defaultPerPage):string{
    $next=$sort===$column&&$direction==='asc'?'desc':'asc';
    $icon=$sort===$column?($direction==='asc'?'fa-sort-asc':'fa-sort-desc'):'fa-sort';
    $query=['sort'=>$column,'direction'=>$next,'q'=>$q,'status'=>$status,'date_field'=>$dateField,'date_from'=>$dateFrom??'','date_to'=>$dateTo??'','custom_per_page'=>$customPerPage,'default_per_page'=>$defaultPerPage];
    return '<a class="wm-sort-link" href="'.e('?'.http_build_query($query)).'">'.e($label).' <i class="fa '.$icon.'"></i></a>';
};
$widgetCssVersion=filemtime(__DIR__ . '/../../../assets/css/widget-manager.css');
$correctionsCssVersion=filemtime(__DIR__ . '/../../../assets/css/widget-manager-corrections.css');
$extraHead='<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/codemirror.min.css"><link rel="stylesheet" href="'.e($config['base_url']).'/assets/css/widget-manager.css?v='.$widgetCssVersion.'"><link rel="stylesheet" href="'.e($config['base_url']).'/assets/css/widget-manager-corrections.css?v='.$correctionsCssVersion.'">';
require __DIR__ . '/../../../includes/header.php';
?>
<div class="wm-page">
  <div class="wm-callout" role="note"><span class="wm-info-icon" aria-hidden="true">i</span><strong>Customizing widgets affects your website. Disable widgets to troubleshoot issues.</strong></div>
  <div class="wm-heading"><div><h1>Widget Manager</h1><p>Customize the default widgets for your website users, or create your own.</p></div><button type="button" class="wm-new" id="wmNewWidget">+ New Widget</button></div>
  <form class="wm-toolbar" id="wmFilterForm" method="get">
    <input type="hidden" name="sort" value="<?=e($sort)?>"><input type="hidden" name="direction" value="<?=e($direction)?>"><input type="hidden" name="custom_per_page" value="<?=$customPerPage?>"><input type="hidden" name="default_per_page" value="<?=$defaultPerPage?>">
    <div class="wm-filter-left">
      <select name="status" aria-label="Filter by status"><option value="all">Any status</option><option value="enabled" <?=$status==='enabled'?'selected':''?>>Enabled</option><option value="disabled" <?=$status==='disabled'?'selected':''?>>Disabled</option></select>
      <div class="wm-search"><i class="fa fa-search"></i><input name="q" value="<?=e($q)?>" placeholder="Search" aria-label="Search widgets"><button type="submit" class="wm-search-submit">Search</button></div>
    </div>
    <div class="wm-filter-right">
      <div class="wm-date-filter">
        <select name="date_field" aria-label="Date field"><option value="updated_at" <?=$dateField==='updated_at'?'selected':''?>>Updated</option><option value="created_at" <?=$dateField==='created_at'?'selected':''?>>Created</option></select>
        <button type="button" class="wm-date-trigger" id="wmDateTrigger" aria-expanded="false" aria-controls="wmDatePopover"><i class="fa fa-calendar"></i><span id="wmDateLabel">Date range</span></button>
        <input type="hidden" name="date_from" id="wmDateFrom" value="<?=e($dateFrom??'')?>">
        <input type="hidden" name="date_to" id="wmDateTo" value="<?=e($dateTo??'')?>">
        <div class="wm-date-popover" id="wmDatePopover" hidden>
          <div class="wm-date-presets">
            <button type="button" data-range-preset="today">Today</button>
            <button type="button" data-range-preset="yesterday">Yesterday</button>
            <button type="button" data-range-preset="last7">Last 7 Days</button>
            <button type="button" data-range-preset="last30">Last 30 Days</button>
            <button type="button" data-range-preset="thisMonth">This Month</button>
            <button type="button" data-range-preset="lastMonth">Last Month</button>
            <button type="button" data-range-preset="yearToDate">Year to Date</button>
          </div>
          <div class="wm-date-calendars">
            <div class="wm-calendar-nav"><button type="button" data-calendar-nav="-1" aria-label="Previous months">&laquo;</button><div class="wm-calendar-months" id="wmCalendarMonths"></div><button type="button" data-calendar-nav="1" aria-label="Next months">&raquo;</button></div>
            <div class="wm-calendars" id="wmCalendars"></div>
          </div>
          <div class="wm-date-footer"><button type="button" class="wm-date-clear" id="wmDateClear">Clear</button><div><button type="button" id="wmDateCancel">Cancel</button><button type="button" id="wmDateApply">Apply</button></div></div>
        </div>
      </div>
      <div class="wm-bulk" id="wmBulkControls" hidden><select id="wmBulkOp" aria-label="Bulk action"><option value="">Bulk actions</option><option value="enable">Enable Selected</option><option value="disable">Disable Selected</option><option value="delete">Delete Selected</option></select><button type="button" id="wmApplyBulk" data-url="<?=e($config['base_url'])?>/admin/toolbox/widget-manager/actions.php" data-token="<?=e(csrfToken())?>">Apply</button></div>
      <span class="wm-record-count"><?=number_format($customCount)?> records</span>
    </div>
  </form>
  <table class="wm-table"><colgroup><col class="wm-col-check"><col class="wm-col-id"><col class="wm-col-actions"><col class="wm-col-widget"><col class="wm-col-status"><col class="wm-col-created"><col class="wm-col-updated"></colgroup><thead><tr><th class="wm-check"><input type="checkbox" id="wmSelectAll"></th><th><?=$columnLink('widget_id','ID')?></th><th class="wm-actions-heading"></th><th><?=$columnLink('widget_name','CUSTOM WIDGETS')?></th><th><?=$columnLink('widget_status','STATUS')?></th><th><?=$columnLink('created_at','CREATED')?></th><th><?=$columnLink('updated_at','UPDATED')?></th></tr></thead><tbody>
  <?php if(!$custom):?><tr><td colspan="7" class="wm-empty">No custom widgets found.</td></tr><?php else:foreach($custom as $w):?>
    <tr>
      <td><input type="checkbox" class="wm-row-check" value="<?=(int)$w['widget_id']?>"></td>
      <td><?=(int)$w['widget_id']?></td>
      <td class="wm-actions-cell">
        <a class="wm-edit" href="<?=e($config['base_url'])?>/admin/toolbox/widget-manager/edit.php?id=<?=(int)$w['widget_id']?>">Edit</a>
        <div class="wm-action"><button type="button" class="wm-action-toggle" aria-expanded="false" data-menu-toggle="wm-<?= (int)$w['widget_id']?>">Actions <i class="fa fa-caret-down"></i></button>
          <div class="wm-action-menu" data-menu="wm-<?=(int)$w['widget_id']?>">
            <button type="button" class="wm-copy" data-code="<?=e($w['short_code'])?>"><i class="fa fa-files-o"></i> Copy Shortcode</button>
            <a href="<?=e($config['base_url'])?>/admin/toolbox/widget-manager/actions.php?action=clone&id=<?=(int)$w['widget_id']?>&token=<?=e(csrfToken())?>"><i class="fa fa-clone"></i> Clone Widget</a>
            <a href="<?=e($config['base_url'])?>/admin/toolbox/widget-manager/actions.php?action=export&id=<?=(int)$w['widget_id']?>&token=<?=e(csrfToken())?>"><i class="fa fa-download"></i> Export Widget</a>
            <a href="<?=e($config['base_url'])?>/admin/toolbox/widget-manager/actions.php?action=history&id=<?=(int)$w['widget_id']?>&token=<?=e(csrfToken())?>"><i class="fa fa-clock-o"></i> Save History</a>
            <a href="<?=e($config['base_url'])?>/admin/toolbox/widget-manager/actions.php?action=toggle&id=<?=(int)$w['widget_id']?>&token=<?=e(csrfToken())?>"><i class="fa fa-power-off"></i> <?=$w['widget_status']==='enabled'?'Disable':'Enable'?> Widget</a>
            <a class="wm-danger" href="<?=e($config['base_url'])?>/admin/toolbox/widget-manager/actions.php?action=delete&id=<?=(int)$w['widget_id']?>&token=<?=e(csrfToken())?>" onclick="return confirm('Delete this widget?')"><i class="fa fa-times"></i> Delete</a>
          </div>
        </div>
      </td>
      <td class="wm-widget-name">
        <span class="wm-widget-name-content">
          <strong><?=e($w['widget_name'])?></strong>
          <button type="button" class="wm-copy wm-widget-copy" data-code="<?=e($w['short_code'])?>" aria-label="Copy shortcode <?=e($w['short_code'])?>" title="Copy <?=e($w['short_code'])?>">
            <i class="fa fa-files-o" aria-hidden="true"></i>
          </button>
        </span>
      </td>
      <td><span class="wm-status <?=e($w['widget_status'])?>"><?=e(ucfirst($w['widget_status']))?></span></td>
      <td><?=e(date('M d, Y',strtotime($w['created_at'])))?><br><small><?=e(date('g:i a',strtotime($w['created_at'])))?></small></td>
      <td><?=e(date('M d, Y',strtotime($w['updated_at'])))?><br><small><?=e(date('g:i a',strtotime($w['updated_at'])))?></small></td>
    </tr>
  <?php endforeach;endif;?></tbody></table>
  <form class="wm-pagination" method="get" aria-label="Custom widget pagination">
    <input type="hidden" name="q" value="<?=e($q)?>"><input type="hidden" name="status" value="<?=e($status)?>"><input type="hidden" name="date_field" value="<?=e($dateField)?>"><input type="hidden" name="date_from" value="<?=e($dateFrom??'')?>"><input type="hidden" name="date_to" value="<?=e($dateTo??'')?>"><input type="hidden" name="sort" value="<?=e($sort)?>"><input type="hidden" name="direction" value="<?=e($direction)?>"><input type="hidden" name="default_page" value="<?=$defaultPage?>"><input type="hidden" name="default_per_page" value="<?=$defaultPerPage?>"><input type="hidden" name="custom_page" value="<?=$customPage?>" data-page-value>
    <span><?=number_format($customCount?($customPage-1)*$customPerPage+1:0)?>-<?=number_format(min($customPage*$customPerPage,$customCount))?> of <?=number_format($customCount)?></span><label>Rows per page <select name="custom_per_page" data-page-size><?php foreach($allowedPageSizes as $pageSize):?><option value="<?=$pageSize?>" <?=$pageSize===$customPerPage?'selected':''?>><?=$pageSize?></option><?php endforeach;?></select></label><div class="wm-page-buttons"><button type="button" data-page-step="-1" <?=$customPage<=1?'disabled':''?> aria-label="Previous custom widgets page">&lsaquo;</button><strong><?=$customPage?></strong><button type="button" data-page-step="1" <?=$customPage>=$customPages?'disabled':''?> aria-label="Next custom widgets page">&rsaquo;</button></div>
  </form>
  <section class="wm-default"><div class="wm-default-head"><h2>Default Widgets</h2><span><?=number_format($defaultCount)?> records</span></div>
    <table class="wm-table wm-default-table"><tbody>
    <?php foreach($defaults as $d):?><tr><td><button type="button" class="wm-customize" data-name="<?=e($d['widget_name'])?>" data-code="<?=e($d['short_code'])?>">Customize</button></td><td><div class="wm-action"><button type="button" class="wm-action-toggle" aria-expanded="false" data-menu-toggle="wd-<?= (int)$d['relation_id']?>">Actions <i class="fa fa-caret-down"></i></button><div class="wm-action-menu" data-menu="wd-<?=(int)$d['relation_id']?>"><button type="button" class="wm-default-preview" data-name="<?=e($d['widget_name'])?>" data-code="<?=e($d['short_code'])?>"><i class="fa fa-eye"></i> Preview Widget</button><button type="button" class="wm-copy" data-code="<?=e($d['short_code'])?>"><i class="fa fa-files-o"></i> Copy Shortcode</button></div></div></td><td><span><?=e($d['widget_name'])?></span></td></tr><?php endforeach;?>
    </tbody></table>
    <form class="wm-pagination" method="get" aria-label="Default widget pagination">
      <input type="hidden" name="q" value="<?=e($q)?>"><input type="hidden" name="status" value="<?=e($status)?>"><input type="hidden" name="date_field" value="<?=e($dateField)?>"><input type="hidden" name="date_from" value="<?=e($dateFrom??'')?>"><input type="hidden" name="date_to" value="<?=e($dateTo??'')?>"><input type="hidden" name="sort" value="<?=e($sort)?>"><input type="hidden" name="direction" value="<?=e($direction)?>"><input type="hidden" name="custom_page" value="<?=$customPage?>"><input type="hidden" name="custom_per_page" value="<?=$customPerPage?>"><input type="hidden" name="default_page" value="<?=$defaultPage?>" data-page-value>
      <span><?=number_format($defaultCount?($defaultPage-1)*$defaultPerPage+1:0)?>-<?=number_format(min($defaultPage*$defaultPerPage,$defaultCount))?> of <?=number_format($defaultCount)?></span><label>Rows per page <select name="default_per_page" data-page-size><?php foreach($allowedPageSizes as $pageSize):?><option value="<?=$pageSize?>" <?=$pageSize===$defaultPerPage?'selected':''?>><?=$pageSize?></option><?php endforeach;?></select></label><div class="wm-page-buttons"><button type="button" data-page-step="-1" <?=$defaultPage<=1?'disabled':''?> aria-label="Previous default widgets page">&lsaquo;</button><strong><?=$defaultPage?></strong><button type="button" data-page-step="1" <?=$defaultPage>=$defaultPages?'disabled':''?> aria-label="Next default widgets page">&rsaquo;</button></div>
    </form>
  </section>
</div>

<div class="wm-modal" id="wmPreviewModal" aria-hidden="true"><section class="wm-preview-box" role="dialog" aria-modal="true"><div class="wm-preview-head"><div><h2>Preview Widget</h2><p id="wmPreviewTitle"></p></div><button type="button" id="wmPreviewClose">Close</button></div><div class="wm-preview-tabs"><button type="button" class="active" data-preview-tab="html">HTML</button><button type="button" data-preview-tab="css">CSS</button><button type="button" data-preview-tab="javascript">Javascript</button></div><div class="wm-preview-editor"><div class="wm-line-gutter" id="wmPreviewGutter">1</div><pre id="wmPreviewCode"></pre></div></section></div>
<div class="wm-modal" id="wmCustomizeModal" aria-hidden="true">
  <section class="wm-customize-box" role="dialog" aria-modal="true">
    <div class="wm-customize-head">
      <h2>Customize Widget</h2>
      <div><button type="button" id="wmCustomizeCancel">Cancel</button><button type="button" id="wmCustomizeSave">Save</button></div>
    </div>
    <div class="wm-customize-body">
      <h2><input id="wmCustomizeName" aria-label="Widget name"></h2>
      <p>Save your changes to create a custom copy of this Default widget for your website.</p>
      <div class="wm-preview-tabs">
        <button type="button" class="active" data-customize-tab="html">HTML</button>
        <button type="button" data-customize-tab="css">CSS</button>
        <button type="button" data-customize-tab="javascript">Javascript</button>
      </div>
      <p class="wm-edit-note" id="wmCustomizeNote">The HTML box supports: HTML, CSS, Javascript and PHP. NOTE: you can not create php functions in the widget editor</p>
      <div class="wm-code-shell wm-customize-code-shell" id="wmCustomizeCodeShell">
        <div class="wm-editor-toolbar" role="toolbar" aria-label="Code editor options">
          <button type="button" id="wmCustomizeUndo" aria-label="Undo" title="Undo"><i class="fa fa-undo" aria-hidden="true"></i></button>
          <button type="button" id="wmCustomizeRedo" aria-label="Redo" title="Redo"><i class="fa fa-repeat" aria-hidden="true"></i></button>
          <button type="button" id="wmCustomizeTheme" aria-label="Switch to dark mode" title="Switch to dark mode"><i class="fa fa-moon-o" aria-hidden="true"></i></button>
          <button type="button" id="wmCustomizeCopy" aria-label="Copy current code" title="Copy current code"><i class="fa fa-clipboard" aria-hidden="true"></i></button>
          <button type="button" id="wmCustomizeFullscreen" aria-label="Enter fullscreen" title="Enter fullscreen"><i class="fa fa-expand" aria-hidden="true"></i></button>
        </div>
        <div class="wm-code-gutter" id="wmCustomizeGutter">1</div>
        <textarea id="wmCustomizeEditor" wrap="soft" spellcheck="false" aria-label="Customized widget code"></textarea>
      </div>
      <div class="wm-type-row">
        <label for="wmCustomizeType">Type of widget (optional)</label>
        <select id="wmCustomizeType">
          <option value="Widget (Default)" selected>Widget (Default)</option>
          <option value="Advertisement / Banner">Advertisement / Banner</option>
        </select>
      </div>
    </div>
  </section>
</div>

<div class="wm-create-backdrop<?=isset($_GET['new'])?' is-open':''?>" id="wmCreateModal" aria-hidden="<?=isset($_GET['new'])?'false':'true'?>">
  <section class="wm-create-modal" role="dialog" aria-modal="true" aria-labelledby="wmCreateTitle">
    <div class="wm-create-head"><h2 id="wmCreateTitle">New Widget</h2><div><button type="button" id="wmCreateCancel">Cancel</button><button type="submit" form="wmCreateForm" id="wmCreateSave">Save</button></div></div>
    <form id="wmCreateForm" method="post" action="<?=e($config['base_url'])?>/admin/toolbox/widget-manager/create.php">
      <input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>">
      <label for="wmCreateName">Widget Name <span>*</span></label><input id="wmCreateName" name="widget_name" required placeholder="Enter widget name">
      <div class="wm-preview-tabs wm-create-tabs"><button type="button" class="active" data-create-tab="html">HTML</button><button type="button" data-create-tab="css">CSS</button><button type="button" data-create-tab="javascript">Javascript</button></div>
      <p class="wm-edit-note" id="wmCreateNote">The HTML box supports: HTML, CSS, Javascript and PHP. NOTE: you can not create php functions in the widget editor</p>
      <input type="hidden" name="html_code" id="wmCreateHtml"><input type="hidden" name="css_code" id="wmCreateCss"><input type="hidden" name="js_code" id="wmCreateJavascript">
      <div class="wm-code-shell wm-create-code-shell" id="wmCreateCodeShell"><div class="wm-editor-toolbar" role="toolbar" aria-label="Code editor options"><button type="button" id="wmCreateFind" aria-label="Find in code" title="Find in code"><i class="fa fa-search" aria-hidden="true"></i></button><button type="button" id="wmCreateUndo" aria-label="Undo" title="Undo"><i class="fa fa-undo" aria-hidden="true"></i></button><button type="button" id="wmCreateRedo" aria-label="Redo" title="Redo"><i class="fa fa-repeat" aria-hidden="true"></i></button><button type="button" id="wmCreateTheme" aria-label="Switch to dark mode" title="Switch to dark mode"><i class="fa fa-moon-o" aria-hidden="true"></i></button><button type="button" id="wmCreateCopy" aria-label="Copy current code" title="Copy current code"><i class="fa fa-clipboard" aria-hidden="true"></i></button></div><textarea id="wmCreateEditor" wrap="soft" spellcheck="false" aria-label="New widget code"></textarea></div>
      <div class="wm-type-row wm-create-type-row"><label for="wmCreateType">Type of widget (optional)</label><select id="wmCreateType" name="widget_type"><option value="Widget (Default)" selected>Widget (Default)</option><option value="Advertisement / Banner">Advertisement / Banner</option></select></div>
    </form>
  </section>
</div>
<script>window.MJD_WIDGET_PREVIEW_URL=<?=json_encode($config['base_url'].'/admin/toolbox/widget-manager/preview.php')?>;window.MJD_WIDGET_SOURCE_URL=<?=json_encode($config['base_url'].'/admin/toolbox/widget-manager/source.php')?>;window.MJD_WIDGET_SAVE_URL=<?=json_encode($config['base_url'].'/admin/toolbox/widget-manager/save.php')?>;window.MJD_WIDGET_CSRF=<?=json_encode(csrfToken())?>;</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/codemirror.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/mode/xml/xml.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/mode/javascript/javascript.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/mode/css/css.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/mode/htmlmixed/htmlmixed.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/js-beautify/1.15.1/beautify.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/js-beautify/1.15.1/beautify-css.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/js-beautify/1.15.1/beautify-html.min.js"></script>
<script src="<?=e($config['base_url'])?>/assets/js/widget-manager.js?v=<?=time()?>"></script>
<?php require __DIR__.'/../../../includes/footer.php';?>
