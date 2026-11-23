<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../includes/auth.php';
$id=(int)($_GET['id']??0);
$widget=null;
if($id>0){
    $widget=find_data_widget($pdo,$id);
    if($widget&&$widget['manager_kind']==='default')$widget=null;
    if($widget){$widget['html_code']=$widget['widget_data'];$widget['css_code']=$widget['widget_style'];$widget['js_code']=$widget['widget_javascript'];}
}
elseif(isset($_GET['default'])){
    $name=(string)$_GET['default'];
    $stmt=$pdo->prepare("SELECT w.widget_id FROM data_widgets w WHERE w.widget_name=? AND COALESCE((SELECT `value` FROM users_meta WHERE `database`='data_widgets' AND database_id=w.widget_id AND `key`=? ORDER BY meta_id DESC LIMIT 1),'custom')<>'default' LIMIT 1");
    $stmt->execute([$name,WIDGET_MANAGER_KIND_META]);$existingId=$stmt->fetchColumn();
    if($existingId!==false){$id=(int)$existingId;$widget=find_data_widget($pdo,$id);}
    else{
        $var=strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_',$name),'_'));
        $shortCode='[widget='.$var.']';
        $html='<div class="mjd-default-widget"><h2>'.e($name).'</h2></div>';
        $id=insert_data_widget($pdo,$name,$shortCode,'Widget (Default)',$html,'','','custom');
        $widget=find_data_widget($pdo,$id);
    }
    if($widget){$widget['html_code']=$widget['widget_data'];$widget['css_code']=$widget['widget_style'];$widget['js_code']=$widget['widget_javascript'];}
}
if(!$widget){flash('warning','Widget not found.');redirect('/admin/toolbox/widget-manager/index.php');}
$pageTitle='Edit Widget';$activeMenu='widgets';
$revisions=$pdo->prepare("SELECT meta_id AS revision_id,date_added AS created_at,`value` FROM users_meta WHERE `database`='data_widgets' AND database_id=? AND `key`=? ORDER BY meta_id DESC LIMIT 20");$revisions->execute([$id,WIDGET_MANAGER_REVISION_META]);$revisionRows=$revisions->fetchAll();
foreach($revisionRows as &$revisionRow){
    $revisionData=json_decode((string)$revisionRow['value'],true);
    $revisionRow['revision_email']=is_array($revisionData)?trim((string)($revisionData['updated_by_email']??'')):'';
}
unset($revisionRow);
$widgetCssVersion=filemtime(__DIR__ . '/../../../assets/css/widget-manager.css');
$correctionsCssVersion=filemtime(__DIR__ . '/../../../assets/css/widget-manager-corrections.css');
$extraHead='<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/codemirror.min.css"><link rel="stylesheet" href="'.e($config['base_url']).'/assets/css/widget-manager.css?v='.$widgetCssVersion.'"><link rel="stylesheet" href="'.e($config['base_url']).'/assets/css/widget-manager-corrections.css?v='.$correctionsCssVersion.'">';
require __DIR__ . '/../../../includes/header.php';
?>
<div class="wm-edit-page">
  <div class="wm-breadcrumb"><a href="<?=e($config['base_url'])?>/admin/toolbox/widget-manager/index.php">Widget Manager</a> / Edit Widget #<?=$id?></div>
  <div class="wm-edit-heading"><div><div class="wm-title-view" id="wmTitleView"><h1 id="wmTitleText"><?=e($widget['widget_name'])?></h1><button type="button" class="wm-title-pencil" id="wmRenameButton" aria-label="Edit widget name" title="Edit widget name"><i class="fa fa-pencil"></i></button></div><div class="wm-title-edit" id="wmTitleEdit" hidden><input id="wmTitleInput" aria-label="Widget name" value="<?=e($widget['widget_name'])?>"><button type="button" class="wm-top-btn" id="wmTitleSave">Save</button><button type="button" class="wm-top-btn" id="wmTitleCancel">Cancel</button></div></div><div><a class="wm-top-btn" href="<?=e($config['base_url'])?>/admin/toolbox/widget-manager/index.php?new=1">+ New Widget</a><input id="wmEditWidgetSearch" class="wm-widget-search" placeholder="Search widgets" aria-label="Search widgets"><button type="button" id="wmEditWidgetSearchButton" class="wm-top-btn wm-top-search">Search</button></div></div>
  <div class="wm-edit-tabs"><button type="button" class="active" data-edit-tab="html">HTML <span class="wm-dirty-dot"></span></button><button type="button" data-edit-tab="css">CSS <span class="wm-dirty-dot"></span></button><button type="button" data-edit-tab="javascript">Javascript <span class="wm-dirty-dot"></span></button><div class="wm-edit-actions"><select id="wmRevisionSelect"<?=count($revisionRows)?'':' disabled'?>><option value=""><?=count($revisionRows)?'Revisions':'No Revisions'?></option><?php foreach($revisionRows as $r):?><?php $revisionLabel=date('M d, Y g:i A',strtotime($r['created_at']));if($r['revision_email']!== '')$revisionLabel.=' - '.$r['revision_email'];?><option value="<?=(int)$r['revision_id']?>"><?=e($revisionLabel)?></option><?php endforeach;?></select><button type="button" id="wmBackToCurrent" hidden><i class="fa fa-undo"></i> Back to Current</button><button type="button" id="wmShortcode" data-code="<?=e($widget['short_code'])?>"><i class="fa fa-clipboard"></i> Shortcode</button><button type="button" id="wmExport"><i class="fa fa-download"></i> Export</button><button type="button" id="wmPreviewButton"><i class="fa fa-eye"></i> Preview</button></div></div>
  <p class="wm-edit-note" id="wmEditNote">The HTML box supports: HTML, CSS, Javascript and PHP. NOTE: you can not create php functions in the widget editor</p>
  <form id="wmEditorForm" method="post" action="<?=e($config['base_url'])?>/admin/toolbox/widget-manager/save.php">
    <input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="widget_id" value="<?=$id?>">
    <input type="hidden" name="widget_name" id="wmWidgetName" value="<?=e($widget['widget_name'])?>">
    <input type="hidden" name="widget_type" value="<?=e($widget['widget_type'])?>">
    <textarea name="html_code" id="wmHtmlCode" style="display:none"><?=e($widget['html_code'])?></textarea><textarea name="css_code" id="wmCssCode" style="display:none"><?=e($widget['css_code'])?></textarea><textarea name="js_code" id="wmJsCode" style="display:none"><?=e($widget['js_code'])?></textarea>
    <div class="wm-code-shell" id="wmCodeShell">
      <div class="wm-editor-toolbar" role="toolbar" aria-label="Code editor options">
        <button type="button" id="wmEditorTheme" aria-label="Switch to dark mode" title="Switch to dark mode"><i class="fa fa-moon-o" aria-hidden="true"></i></button>
        <button type="button" id="wmEditorCopy" aria-label="Copy current code" title="Copy current code"><i class="fa fa-clipboard" aria-hidden="true"></i></button>
        <button type="button" id="wmEditorFullscreen" aria-label="Enter fullscreen" title="Enter fullscreen"><i class="fa fa-expand" aria-hidden="true"></i></button>
      </div>
      <textarea id="wmCodeEditor" wrap="soft" spellcheck="false" aria-label="Widget code"></textarea>
    </div>
  </form>
  <div class="wm-unsaved-bar" id="wmUnsavedBar"><strong><i class="fa fa-circle"></i> Unsaved changes</strong><div><button type="button" id="wmDiscard">Discard</button><button type="button" id="wmSave">Save</button></div></div>
  <div class="wm-type-row"><label for="wmTypeSelect">Type of widget (optional)</label><select id="wmTypeSelect"><option value="Widget (Default)" <?=e($widget['widget_type'])==='Widget (Default)'?'selected':''?>>Widget (Default)</option><option value="Advertisement / Banner" <?=e($widget['widget_type'])==='Advertisement / Banner'?'selected':''?>>Advertisement / Banner</option><option value="Custom Widget" <?=e($widget['widget_type'])==='Custom Widget'?'selected':''?>>Custom Widget</option></select></div>
</div>
<div class="wm-modal" id="wmPreviewModal" aria-hidden="true"><section class="wm-preview-box wm-output-preview" role="dialog" aria-modal="true" aria-label="Widget output preview"><div class="wm-preview-head"><div><h2>Preview Widget</h2><p><?=e($widget['widget_name'])?></p></div><button type="button" id="wmPreviewClose">Close</button></div><div class="wm-preview-tabs"><button type="button" class="active" data-preview-tab="html">HTML</button><button type="button" data-preview-tab="css">CSS</button><button type="button" data-preview-tab="javascript">Javascript</button></div><div class="wm-preview-editor"><div class="wm-line-gutter">1</div><pre id="wmPreviewCode"></pre></div><iframe id="wmPreviewFrame" title="Widget output preview" sandbox="allow-scripts"></iframe></section></div>
<div class="wm-modal wm-revision-modal" id="wmRevisionModal" aria-hidden="true">
  <section class="wm-revision-dialog" role="dialog" aria-modal="true" aria-labelledby="wmRevisionTitle">
    <div class="wm-revision-icon">?</div>
    <h2 id="wmRevisionTitle">Load Revision</h2>
    <p class="wm-revision-label" id="wmRevisionLabel"></p>
    <p class="wm-revision-copy">The editor shows the code saved in this revision.<br>Save to keep it, or choose Back to Current.</p>
    <div class="wm-revision-actions"><button type="button" id="wmRevisionCancel">Cancel</button><button type="button" id="wmRevisionLoad">Load Revision</button></div>
  </section>
</div>
<script>
window.MJD_WIDGET_ID=<?=$id?>;window.MJD_WIDGET_SAVE_URL=<?=json_encode($config['base_url'].'/admin/toolbox/widget-manager/save.php')?>;window.MJD_WIDGET_PREVIEW_URL=<?=json_encode($config['base_url'].'/admin/toolbox/widget-manager/preview.php')?>;window.MJD_WIDGET_SOURCE_URL=<?=json_encode($config['base_url'].'/admin/toolbox/widget-manager/source.php')?>;window.MJD_WIDGET_MANAGER_URL=<?=json_encode($config['base_url'].'/admin/toolbox/widget-manager/index.php')?>;window.MJD_WIDGET_CSRF=<?=json_encode(csrfToken())?>;
window.MJD_WIDGET_INITIAL={html:<?=json_encode((string)$widget['html_code'])?>,css:<?=json_encode((string)$widget['css_code'])?>,javascript:<?=json_encode((string)$widget['js_code'])?>};
</script>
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
