<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$id=(int)($_GET['id']??0);
$name=trim((string)($_GET['name']??''));
$widget=null;
if($id>0){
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
$html=preg_replace_callback('/\[widget=([^\]\r\n]+)\]/',static function($match)use($pdo){return render_database_widget($pdo,$match[1]);},$html);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
$resizeScript = '<script>(function(){function reportHeight(){var body=document.body,doc=document.documentElement,height=Math.max(body?body.scrollHeight:0,doc?doc.scrollHeight:0,body?body.offsetHeight:0,doc?doc.offsetHeight:0);if(parent!==window)parent.postMessage({type:"mjd-widget-preview-height",height:height},"*");}reportHeight();if(window.ResizeObserver){var observer=new ResizeObserver(reportHeight);observer.observe(document.documentElement);observer.observe(document.body);}window.addEventListener("load",reportHeight);window.addEventListener("resize",reportHeight);if(window.requestAnimationFrame)requestAnimationFrame(reportHeight);})();</script>';
echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{font:14px Arial,sans-serif;margin:20px;color:#273542;background:#fff}</style>'.widget_code_block($css,'style').'</head><body>'.$html.widget_javascript_block($javascript).$resizeScript.'</body></html>';
