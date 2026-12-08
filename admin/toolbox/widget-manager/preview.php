<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../includes/auth.php';
require_once __DIR__ . '/../../../website/includes/bootstrap.php';
require_once __DIR__ . '/../../../includes/menu_manager.php';
$isDraftPreview = $_SERVER['REQUEST_METHOD'] === 'POST';
$id=(int)($isDraftPreview ? ($_POST['widget_id']??0) : ($_GET['id']??0));
$name=trim((string)($_GET['name']??''));
$widget=null;
if($isDraftPreview){
    verifyCsrf();
    if($id<1){http_response_code(400);exit('Widget ID is required.');}
    $widget=find_data_widget($pdo,$id);
    if(!$widget||$widget['manager_kind']==='default'){http_response_code(404);exit('Widget not found.');}
    $widget['html_code']=(string)($_POST['html_code']??'');
    $widget['css_code']=(string)($_POST['css_code']??'');
    $widget['js_code']=(string)($_POST['javascript_code']??'');
}elseif($id>0){
    $widget=find_data_widget($pdo,$id);
    if($widget&&$widget['manager_kind']!=='default'){
        $widget['html_code']=$widget['widget_data'];
        $widget['css_code']=$widget['widget_style'];
        $widget['js_code']=$widget['widget_javascript'];
    }else $widget=null;
}elseif($name!==''){
    $stmt=$pdo->prepare("SELECT w.*,COALESCE((SELECT `value` FROM users_meta WHERE `database`='data_widgets' AND database_id=w.widget_id AND `key`=? ORDER BY meta_id DESC LIMIT 1),'custom') AS manager_kind
        FROM data_widgets w WHERE (w.widget_name=? OR w.short_code=?) ORDER BY w.widget_id DESC LIMIT 1");
    $stmt->execute([WIDGET_MANAGER_KIND_META,$name,'[widget='.$name.']']);
    $widget=$stmt->fetch(PDO::FETCH_ASSOC)?:null;
    if($widget&&$widget['manager_kind']!=='default'){
        $widget['html_code']=$widget['widget_data'];
        $widget['css_code']=$widget['widget_style'];
        $widget['js_code']=$widget['widget_javascript'];
    }else $widget=null;
}
if(!$widget){http_response_code(404);exit('Widget not found');}
$source=normalize_data_widget_source((string)$widget['html_code'],(string)$widget['css_code'],(string)$widget['js_code']);
$html=$source['html'];$css=$source['css'];$javascript=$source['javascript'];
$html=render_public_layout_shortcodes($html);
$html=preg_replace_callback('/\[form=([A-Za-z0-9_\-]+)\]/',static function(array $match){return function_exists('render_form')?render_form($match[1]):'';},$html);
$html=render_menu_shortcodes($pdo,$html);
$widgetStack=$id>0?[$id]:[];
$html=preg_replace_callback('/\[widget=([^\]\r\n]+)\]/',static function(array $match)use($pdo,$widgetStack){return render_database_widget($pdo,trim($match[1]),$widgetStack);},$html);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
$resizeScript = '<script>(function(){function reportHeight(){var body=document.body,doc=document.documentElement,height=Math.max(body?body.scrollHeight:0,doc?doc.scrollHeight:0,body?body.offsetHeight:0,doc?doc.offsetHeight:0);if(parent!==window)parent.postMessage({type:"mjd-widget-preview-height",height:height},"*");}reportHeight();if(window.ResizeObserver){var observer=new ResizeObserver(reportHeight);observer.observe(document.documentElement);observer.observe(document.body);}window.addEventListener("load",reportHeight);window.addEventListener("resize",reportHeight);if(window.requestAnimationFrame)requestAnimationFrame(reportHeight);})();</script>';
$styleUrl = e(asset_url('css/website.css'));
echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"><link rel="stylesheet" href="'.$styleUrl.'"><style>body{font:14px Arial,sans-serif;margin:20px;color:#273542;background:#fff}img,video,iframe{max-width:100%}</style>'.widget_code_block($css,'style').'</head><body>'.$html.widget_javascript_block($javascript).$resizeScript.'</body></html>';
