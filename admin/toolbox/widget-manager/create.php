<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../includes/auth.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('/admin/toolbox/widget-manager/index.php');
verifyCsrf();
$name = trim((string)($_POST['widget_name'] ?? ''));
if ($name === '') { flash('danger', 'Enter a widget name.'); redirect('/admin/toolbox/widget-manager/index.php?new=1'); }
$variable = widget_shortcode_token($name);
if ($variable === '') { flash('danger', 'Enter a valid widget name.'); redirect('/admin/toolbox/widget-manager/index.php?new=1'); }
$check = $pdo->prepare("SELECT widget_id FROM data_widgets w WHERE (w.short_code=? OR w.widget_name=?) AND COALESCE((SELECT `value` FROM users_meta WHERE `database`='data_widgets' AND database_id=w.widget_id AND `key`=? ORDER BY meta_id DESC LIMIT 1),'custom')<>'default' LIMIT 1");
$check->execute(['[widget=' . $variable . ']',$name,WIDGET_MANAGER_KIND_META]);
if ($check->fetchColumn()) { flash('danger', 'That widget name or shortcode is already in use.'); redirect('/admin/toolbox/widget-manager/index.php?new=1'); }
$type = trim((string)($_POST['widget_type'] ?? 'Widget (Default)'));
if (!in_array($type, ['Widget (Default)', 'Advertisement / Banner'], true)) {
    flash('danger', 'Choose a valid widget type.');
    redirect('/admin/toolbox/widget-manager/index.php?new=1');
}
$html = (string)($_POST['html_code'] ?? ("<div class=\"mjd-custom-widget\"><h2>" . htmlspecialchars($name) . "</h2><p>Start editing this widget.</p></div>"));
$css = (string)($_POST['css_code'] ?? '');
$javascript = (string)($_POST['js_code'] ?? '');
$id=insert_data_widget($pdo,$name,'[widget='.$variable.']',$type,$html,$css,$javascript,'custom');
save_widget_revision($pdo,$id,$html,$css,$javascript);
flash('success','Widget created successfully.');
redirect('/admin/toolbox/widget-manager/edit.php?id=' . $id);
