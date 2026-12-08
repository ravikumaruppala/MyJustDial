<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../includes/auth.php';
if($_SERVER['REQUEST_METHOD']!=='POST'||!hash_equals(csrfToken(),(string)($_POST['csrf_token']??''))){http_response_code(419);exit;}
$widgets=array_values(array_filter(array_map('strval',(array)($_POST['widgets']??[])),static function($value){return trim($value)!=='';}));
$html='';foreach($widgets as $widget)$html.=render_database_widget($pdo,trim($widget),[],true,true);
header('Content-Type: application/json; charset=utf-8');echo json_encode(['html'=>$html],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
