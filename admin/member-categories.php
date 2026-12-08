<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/auth.php';

if (!tableExists($pdo, 'list_professions') || !tableExists($pdo, 'list_services')) {
    http_response_code(500);
    exit('Member category tables are not available.');
}

function category_slug(string $value): string {
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '-', $value);
    return trim((string)$value, '-') ?: 'category';
}

function category_image_meta(PDO $pdo, int $serviceId): string {
    if (!tableExists($pdo, 'users_meta')) return '';
    $stmt = $pdo->prepare("SELECT `value` FROM users_meta WHERE `database`='list_services' AND database_id=? AND `key`='image' ORDER BY meta_id DESC LIMIT 1");
    $stmt->execute([$serviceId]);
    return (string)($stmt->fetchColumn() ?: '');
}

function category_image_url(string $path, array $config): string {
    if (preg_match('~^https://images\.unsplash\.com/photo-[A-Za-z0-9-]+(?:\?.*)?$~', $path)) return $path;
    if (str_starts_with($path, 'assets/')) return $config['base_url'] . '/' . $path;
    return $config['base_url'] . '/website/' . ltrim($path, '/');
}

function save_category_image_path(PDO $pdo, int $id, string $level, string $path): void {
    $path = trim($path);
    if ($path === '') return;
    $isStock = (bool)preg_match('~^https://images\.unsplash\.com/photo-[A-Za-z0-9-]+(?:\?.*)?$~', $path);
    if (!$isStock) {
        $relative = ltrim($path, '/');
        if (!preg_match('~^(?:uploads/[A-Za-z0-9_./-]+|assets/images/[A-Za-z0-9_.-]+)$~', $relative) || str_contains($relative, '..')) {
            throw new RuntimeException('Choose an image from the media library or the stock photo gallery.');
        }
        $absolute = realpath(__DIR__ . '/../' . ($relative[0] === 'a' ? '' : 'website/') . $relative);
        $root = realpath(__DIR__ . '/../' . ($relative[0] === 'a' ? 'assets/images' : 'website/uploads'));
        if (!$absolute || !$root || !is_file($absolute) || !str_starts_with($absolute, $root . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('The selected library image could not be found.');
        }
    }
    if ($level === 'top') {
        $pdo->prepare('UPDATE list_professions SET image=? WHERE profession_id=?')->execute([$path, $id]);
    } elseif (tableExists($pdo, 'users_meta')) {
        $pdo->prepare("DELETE FROM users_meta WHERE `database`='list_services' AND database_id=? AND `key`='image'")->execute([$id]);
        $pdo->prepare("INSERT INTO users_meta (`database`,database_id,`key`,`value`,date_added) VALUES ('list_services',?,'image',?,?)")->execute([$id, $path, date('YmdHis')]);
    }
}

function clear_category_image(PDO $pdo, int $id, string $level): void {
    if ($level === 'top') {
        $pdo->prepare("UPDATE list_professions SET image='' WHERE profession_id=?")->execute([$id]);
    } elseif (tableExists($pdo, 'users_meta')) {
        $pdo->prepare("DELETE FROM users_meta WHERE `database`='list_services' AND database_id=? AND `key`='image'")->execute([$id]);
    }
}

function save_category_image(PDO $pdo, int $id, string $level, array $file): void {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return;
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
        throw new RuntimeException('The category image could not be uploaded.');
    }
    $imageInfo = @getimagesize($file['tmp_name']);
    $mimeMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    $mime = is_array($imageInfo) ? (string)($imageInfo['mime'] ?? '') : '';
    if (!isset($mimeMap[$mime]) || (int)($file['size'] ?? 0) > 50 * 1024 * 1024) {
        throw new RuntimeException('Choose a JPG, PNG, GIF or WEBP image up to 50 MB.');
    }
    $directory = __DIR__ . '/../website/uploads/categories';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('The category image folder could not be created.');
    }
    $filename = 'category-' . $level . '-' . $id . '-' . bin2hex(random_bytes(5)) . '.' . $mimeMap[$mime];
    if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $filename)) {
        throw new RuntimeException('The category image could not be saved.');
    }
    $path = 'uploads/categories/' . $filename;
    if ($level === 'top') {
        $pdo->prepare('UPDATE list_professions SET image=? WHERE profession_id=?')->execute([$path, $id]);
    } elseif (tableExists($pdo, 'users_meta')) {
        $pdo->prepare("DELETE FROM users_meta WHERE `database`='list_services' AND database_id=? AND `key`='image'")->execute([$id]);
        $pdo->prepare("INSERT INTO users_meta (`database`,database_id,`key`,`value`,date_added) VALUES ('list_services',?,'image',?,?)")->execute([$id, $path, date('YmdHis')]);
    }
}

function create_member_category(PDO $pdo, string $level, string $name, int $parentId, string $keywords = '', int $sort = 0, float $leadPrice = 0, string $url = ''): int {
    $name = trim($name);
    if ($name === '') return 0;
    if (!in_array($level, ['top', 'sub', 'subsub'], true)) throw new RuntimeException('Choose a valid category level.');
    $slug = category_slug($url !== '' ? $url : $name);
    if ($level === 'top') {
        $stmt = $pdo->prepare('INSERT INTO list_professions (name,`desc`,filename,keywords,icon,sort_order,lead_price,image) VALUES (?,?,?,?,?,?,?,?)');
        $stmt->execute([$name, '', $slug, $keywords, '', $sort, $leadPrice ?: null, '']);
        return (int)$pdo->lastInsertId();
    }
    if ($level === 'sub') {
        if ($parentId <= 0) throw new RuntimeException('Choose a top-level parent category.');
        $check = $pdo->prepare('SELECT profession_id FROM list_professions WHERE profession_id=?');
        $check->execute([$parentId]);
        if (!$check->fetchColumn()) throw new RuntimeException('The selected top-level category no longer exists.');
        $topId = $parentId;
        $masterId = 0;
    } else {
        $parent = $pdo->prepare('SELECT service_id,profession_id,master_id FROM list_services WHERE service_id=?');
        $parent->execute([$parentId]);
        $row = $parent->fetch(PDO::FETCH_ASSOC);
        if (!$row || (int)$row['master_id'] !== 0) throw new RuntimeException('Choose a subcategory as the parent.');
        $topId = (int)$row['profession_id'];
        $masterId = (int)$row['service_id'];
    }
    $stmt = $pdo->prepare('INSERT INTO list_services (name,`desc`,profession_id,master_id,filename,keywords,sort_order,lead_price) VALUES (?,?,?,?,?,?,?,?)');
    $stmt->execute([$name, '', $topId, $masterId, $slug, $keywords, $sort, $leadPrice ?: null]);
    return (int)$pdo->lastInsertId();
}

function remove_member_category(PDO $pdo, string $level, int $id): void {
    if ($level === 'top') {
        $children = $pdo->prepare('SELECT service_id FROM list_services WHERE profession_id=?');
        $children->execute([$id]);
        $serviceIds = array_map('intval', $children->fetchAll(PDO::FETCH_COLUMN));
        if ($serviceIds) {
            $marks = implode(',', array_fill(0, count($serviceIds), '?'));
            $pdo->prepare("DELETE FROM rel_services WHERE service_id IN ($marks)")->execute($serviceIds);
            if (tableExists($pdo, 'users_meta')) $pdo->prepare("DELETE FROM users_meta WHERE `database`='list_services' AND `key`='image' AND database_id IN ($marks)")->execute($serviceIds);
            $pdo->prepare("DELETE FROM list_services WHERE service_id IN ($marks)")->execute($serviceIds);
        }
        $pdo->prepare('UPDATE users_data SET profession_id=0 WHERE profession_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM list_professions WHERE profession_id=?')->execute([$id]);
        return;
    }
    $children = $pdo->prepare('SELECT service_id FROM list_services WHERE master_id=?');
    $children->execute([$id]);
    $serviceIds = array_merge([$id], array_map('intval', $children->fetchAll(PDO::FETCH_COLUMN)));
    $marks = implode(',', array_fill(0, count($serviceIds), '?'));
    $pdo->prepare("DELETE FROM rel_services WHERE service_id IN ($marks)")->execute($serviceIds);
    if (tableExists($pdo, 'users_meta')) $pdo->prepare("DELETE FROM users_meta WHERE `database`='list_services' AND `key`='image' AND database_id IN ($marks)")->execute($serviceIds);
    $pdo->prepare("DELETE FROM list_services WHERE service_id IN ($marks)")->execute($serviceIds);
}

$level = (string)($_GET['level'] ?? 'top');
if (!in_array($level, ['top', 'sub', 'subsub'], true)) $level = 'top';
$tab = ['top' => 'top-level', 'sub' => 'sub-categories', 'subsub' => 'sub-sub-categories'][$level];

if (isset($_GET['export'])) {
    $rows = [];
    if ($level === 'top') {
        $rows = $pdo->query('SELECT name,filename,keywords,sort_order,lead_price FROM list_professions ORDER BY sort_order,name')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) { $row['level'] = 'top'; $row['parent'] = ''; $row['top_level'] = ''; } unset($row);
    } else {
        $stmt = $pdo->prepare("SELECT s.name,s.filename,s.keywords,s.sort_order,s.lead_price,s.master_id,p.name AS top_level FROM list_services s LEFT JOIN list_professions p ON p.profession_id=s.profession_id WHERE " . ($level === 'sub' ? 's.master_id=0' : 's.master_id>0') . ' ORDER BY s.profession_id,s.master_id,s.sort_order,s.name');
        $stmt->execute(); $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['level'] = $level;
            $parent = $pdo->prepare('SELECT name FROM list_services WHERE service_id=?');
            $parent->execute([(int)$row['master_id']]); $row['parent'] = (string)($parent->fetchColumn() ?: $row['top_level']);
            unset($row['master_id']);
        } unset($row);
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="member-categories-' . $level . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['level','name','parent','top_level','keywords','sort_order','lead_price','url']);
    foreach ($rows as $row) fputcsv($out, [$row['level'],$row['name'],$row['parent'],$row['top_level'] ?? '',$row['keywords'],$row['sort_order'],$row['lead_price'],$row['filename']]);
    fclose($out); exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    try {
        $action = (string)($_POST['action'] ?? 'save');
        if ($action === 'save') {
            $pdo->beginTransaction();
            foreach ((array)($_POST['category'] ?? []) as $id => $row) {
                $id = (int)$id; if ($id <= 0 || !is_array($row)) continue;
                $name = trim((string)($row['name'] ?? ''));
                if ($name === '') throw new RuntimeException('Category names cannot be empty.');
                $url = category_slug((string)($row['url'] ?? $name));
                $sort = (int)($row['sort_order'] ?? 0);
                $price = trim((string)($row['lead_price'] ?? ''));
                if ($price !== '' && (!is_numeric($price) || (float)$price < 0)) throw new RuntimeException('Lead price must be a non-negative number.');
                if ($level === 'top') {
                    $pdo->prepare('UPDATE list_professions SET name=?,filename=?,keywords=?,sort_order=?,lead_price=? WHERE profession_id=?')->execute([$name,$url,(string)($row['keywords']??''),$sort,$price===''?null:(float)$price,$id]);
                } else {
                    $parentId = (int)($row['parent_id'] ?? 0);
                    if ($level === 'sub') {
                        $valid = $pdo->prepare('SELECT profession_id FROM list_professions WHERE profession_id=?'); $valid->execute([$parentId]);
                        if (!$valid->fetchColumn()) throw new RuntimeException('Select a valid top-level parent category.');
                        $pdo->prepare('UPDATE list_services SET name=?,filename=?,keywords=?,sort_order=?,lead_price=?,profession_id=?,master_id=0 WHERE service_id=?')->execute([$name,$url,(string)($row['keywords']??''),$sort,$price===''?null:(float)$price,$parentId,$id]);
                        $pdo->prepare('UPDATE list_services SET profession_id=? WHERE master_id=?')->execute([$parentId,$id]);
                    } else {
                        $parent = $pdo->prepare('SELECT profession_id FROM list_services WHERE service_id=? AND master_id=0'); $parent->execute([$parentId]); $topId=(int)$parent->fetchColumn();
                        if ($topId<=0) throw new RuntimeException('Select a valid subcategory parent.');
                        $pdo->prepare('UPDATE list_services SET name=?,filename=?,keywords=?,sort_order=?,lead_price=?,profession_id=?,master_id=? WHERE service_id=?')->execute([$name,$url,(string)($row['keywords']??''),$sort,$price===''?null:(float)$price,$topId,$parentId,$id]);
                    }
                }
                $uploadError = $_FILES['category_image']['error'][$id] ?? UPLOAD_ERR_NO_FILE;
                if ($uploadError !== UPLOAD_ERR_NO_FILE) {
                    $file = ['tmp_name'=>$_FILES['category_image']['tmp_name'][$id], 'error'=>$_FILES['category_image']['error'][$id], 'size'=>$_FILES['category_image']['size'][$id]];
                    save_category_image($pdo,$id,$level,$file);
                } elseif (isset($_POST['category_image_path'][$id]) && (string)$_POST['category_image_path'][$id] !== '') {
                    save_category_image_path($pdo,$id,$level,(string)$_POST['category_image_path'][$id]);
                } elseif (!empty($_POST['category_image_clear'][$id])) {
                    clear_category_image($pdo,$id,$level);
                }
            }
            $pdo->commit();
            $_SESSION['category_manager_notice'] = 'Category changes saved.';
        } elseif ($action === 'add') {
            $addLevel=(string)($_POST['level']??'top'); $parent=(int)($_POST['parent_id']??0);
            $names=preg_split('/\r\n|\r|\n/',(string)($_POST['names']??'')); $made=0;
            $pdo->beginTransaction();
            foreach($names as $name){$name=trim($name);if($name!==''){$made+=create_member_category($pdo,$addLevel,$name,$parent);}}
            $pdo->commit(); $_SESSION['category_manager_notice']=$made.' categor'.($made===1?'y':'ies').' added.';
            $level=$addLevel;
        } elseif ($action === 'delete' || $action === 'bulk_delete') {
            $ids=$action==='delete'?[(int)($_POST['id']??0)]:array_map('intval',(array)($_POST['ids']??[]));
            $pdo->beginTransaction(); foreach($ids as $deleteId){if($deleteId>0)remove_member_category($pdo,$level,$deleteId);} $pdo->commit();
            $_SESSION['category_manager_notice']='Selected categories and their member links were removed.';
        } elseif ($action === 'import') {
            $file=$_FILES['csv_file']??null;
            if(!$file || ($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || (int)$file['size']>10*1024*1024) throw new RuntimeException('Choose a CSV file up to 10 MB.');
            $handle=fopen($file['tmp_name'],'r'); if(!$handle) throw new RuntimeException('The CSV file could not be read.');
            $headers=array_map(static function($v){return strtolower(trim((string)$v));},fgetcsv($handle)?:[]);
            if(isset($headers[0]))$headers[0]=preg_replace('/^\xEF\xBB\xBF/','',$headers[0]);
            foreach(['level','name','parent','top_level','keywords','sort_order','lead_price','url'] as $required) if(!in_array($required,$headers,true)) throw new RuntimeException('CSV needs these columns: level,name,parent,top_level,keywords,sort_order,lead_price,url.');
            $pdo->beginTransaction();
            if(!empty($_POST['delete_existing'])){
                $ids=array_map('intval',$pdo->query('SELECT service_id FROM list_services')->fetchAll(PDO::FETCH_COLUMN));
                if($ids){$marks=implode(',',array_fill(0,count($ids),'?'));$pdo->prepare("DELETE FROM rel_services WHERE service_id IN ($marks)")->execute($ids);if(tableExists($pdo,'users_meta'))$pdo->prepare("DELETE FROM users_meta WHERE `database`='list_services' AND `key`='image' AND database_id IN ($marks)")->execute($ids);$pdo->exec('DELETE FROM list_services');}
                $pdo->exec('UPDATE users_data SET profession_id=0'); $pdo->exec('DELETE FROM list_professions');
            }
            $made=0;
            while(($values=fgetcsv($handle))!==false){$row=[];foreach($headers as $i=>$header)$row[$header]=$values[$i]??'';$rowLevel=(string)($row['level']??'');$parentId=0;
                if($rowLevel==='sub'){$q=$pdo->prepare('SELECT profession_id FROM list_professions WHERE name=? LIMIT 1');$q->execute([trim((string)$row['parent'])]);$parentId=(int)$q->fetchColumn();}
                elseif($rowLevel==='subsub'){$q=$pdo->prepare('SELECT service_id FROM list_services WHERE name=? AND master_id=0 AND profession_id=(SELECT profession_id FROM list_professions WHERE name=? LIMIT 1) LIMIT 1');$q->execute([trim((string)$row['parent']),trim((string)$row['top_level'])]);$parentId=(int)$q->fetchColumn();}
                create_member_category($pdo,$rowLevel,(string)$row['name'],$parentId,(string)$row['keywords'],(int)$row['sort_order'],is_numeric($row['lead_price'])?(float)$row['lead_price']:0,(string)$row['url']);$made++;
            }
            fclose($handle);$pdo->commit();$_SESSION['category_manager_notice']=$made.' categories imported.';
        } elseif ($action === 'specialties_code') {
            if(!tableExists($pdo,'users_meta')) throw new RuntimeException('Settings storage is unavailable.');
            $code=trim((string)($_POST['code']??''));
            $pdo->exec("DELETE FROM users_meta WHERE `database`='website' AND database_id=0 AND `key`='specialties_tab_code'");
            $pdo->prepare("INSERT INTO users_meta (`database`,database_id,`key`,`value`,date_added) VALUES ('website',0,'specialties_tab_code',?,?)")->execute([$code,date('YmdHis')]);
            $_SESSION['category_manager_notice']='Specialties tab code saved.';
        }
    } catch (Throwable $e) {
        if($pdo->inTransaction())$pdo->rollBack();
        $error=$e->getMessage();
    }
    if($error===''){header('Location: '.$config['base_url'].'/admin/member-categories.php?level='.rawurlencode($level));exit;}
}

$notice=(string)($_SESSION['category_manager_notice']??'');unset($_SESSION['category_manager_notice']);
$query=trim((string)($_GET['q']??''));$sort=(string)($_GET['sort']??'id_asc');$parentFilter=(int)($_GET['parent']??0);
$validSorts=['id_asc','id_desc','name_asc','name_desc','sort_asc','sort_desc','members_asc','members_desc'];if(!in_array($sort,$validSorts,true))$sort='id_asc';
$topOrder=['id_asc'=>'p.profession_id ASC','id_desc'=>'p.profession_id DESC','name_asc'=>'p.name ASC,p.profession_id ASC','name_desc'=>'p.name DESC,p.profession_id DESC','sort_asc'=>'p.sort_order ASC,p.profession_id ASC','sort_desc'=>'p.sort_order DESC,p.profession_id DESC','members_asc'=>'members ASC,p.profession_id ASC','members_desc'=>'members DESC,p.profession_id DESC'][$sort];
$serviceOrder=['id_asc'=>'s.service_id ASC','id_desc'=>'s.service_id DESC','name_asc'=>'s.name ASC,s.service_id ASC','name_desc'=>'s.name DESC,s.service_id DESC','sort_asc'=>'s.sort_order ASC,s.service_id ASC','sort_desc'=>'s.sort_order DESC,s.service_id DESC','members_asc'=>'members ASC,s.service_id ASC','members_desc'=>'members DESC,s.service_id DESC'][$sort];
$topRows=$pdo->query('SELECT profession_id,name FROM list_professions ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
$subRows=$pdo->query('SELECT service_id,name,profession_id,master_id FROM list_services ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
$parentNames=[];foreach($topRows as $row)$parentNames[(int)$row['profession_id']]=$row['name'];
$serviceNames=[];foreach($subRows as $row)$serviceNames[(int)$row['service_id']]=$row['name'];
$where=[];$params=[];
if($level==='top'){
    $sql='SELECT p.profession_id AS id,p.name,p.filename AS url,p.keywords,p.sort_order,p.lead_price,p.image,p.profession_id AS parent_id,COUNT(DISTINCT u.user_id) AS members FROM list_professions p LEFT JOIN users_data u ON u.profession_id=p.profession_id';
    if($query!==''){$where[]='(p.name LIKE ? OR p.keywords LIKE ?)';$params[]='%'.$query.'%';$params[]='%'.$query.'%';}
    $sql.= $where?' WHERE '.implode(' AND ',$where):''; $sql.=' GROUP BY p.profession_id ORDER BY '.$topOrder;
} else {
    $sql="SELECT s.service_id AS id,s.name,s.filename AS url,s.keywords,s.sort_order,s.lead_price,'' AS image,s.profession_id,s.master_id,COUNT(DISTINCT r.user_id) AS members FROM list_services s LEFT JOIN rel_services r ON r.service_id=s.service_id";
    $where[]=$level==='sub'?'s.master_id=0':'s.master_id>0';
    if($parentFilter>0){$where[]=$level==='sub'?'s.profession_id=?':'s.master_id=?';$params[]=$parentFilter;}
    if($query!==''){$where[]='(s.name LIKE ? OR s.keywords LIKE ?)';$params[]='%'.$query.'%';$params[]='%'.$query.'%';}
    $sql.=' WHERE '.implode(' AND ',$where).' GROUP BY s.service_id ORDER BY '.$serviceOrder;
}
$stmt=$pdo->prepare($sql);$stmt->execute($params);$categories=$stmt->fetchAll(PDO::FETCH_ASSOC);$categoryTotal=count($categories);$page=max(1,(int)($_GET['page']??1));$perPage=25;$pageCount=max(1,(int)ceil($categoryTotal/$perPage));$page=min($page,$pageCount);$categories=array_slice($categories,($page-1)*$perPage,$perPage);
if($level!=='top')foreach($categories as &$row){$row['image']=category_image_meta($pdo,(int)$row['id']);}unset($row);
$libraryImages=[];
foreach ([['root'=>__DIR__.'/../website/uploads','prefix'=>'uploads/'],['root'=>__DIR__.'/../assets/images','prefix'=>'assets/images/']] as $libraryRoot) {
    $realRoot=realpath($libraryRoot['root']); if(!$realRoot) continue;
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($realRoot,FilesystemIterator::SKIP_DOTS));
    foreach($iterator as $fileInfo){
        if(!$fileInfo->isFile()||!preg_match('/\.(jpe?g|png|gif|svg|webp|ico|jfif)$/i',$fileInfo->getFilename())) continue;
        $relative=$libraryRoot['prefix'].str_replace('\\','/',substr($fileInfo->getPathname(),strlen($realRoot)+1));
        $libraryImages[$relative]=$relative;
        if(count($libraryImages)>=120) break 2;
    }
}
$stockImages=[
 ['photo-1486406146926-c627a92ad1ab','Modern city buildings','city architecture business'],['photo-1497366754035-f200968a6e72','Bright modern office','office business workspace'],
 ['photo-1497366216548-37526070297c','Creative workspace','office workspace interior'],['photo-1600585154340-be6161a56a0c','Contemporary home','home property architecture'],
 ['photo-1600607687939-ce8a6c25118c','Modern interior','home interior design'],['photo-1517248135467-4c7edcad34c4','Restaurant dining room','restaurant food hospitality'],
 ['photo-1629909613654-28e377c37b09','Dental clinic','healthcare dentist clinic'],['photo-1556761175-b413da4baf72','Business meeting','business people meeting'],
 ['photo-1507003211169-0a1dd7228f2d','Professional portrait','people professional portrait'],['photo-1534528741775-53994a69daeb','Portrait','people portrait'],
 ['photo-1559839734-2b71ea197ec2','Healthcare professional','healthcare doctor professional'],['photo-1497366811353-6870744d04b2','Office team','office business team']
];
$subCount=count(array_filter($subRows,static function($r){return (int)$r['master_id']===0;}));
$subsubCount=count($subRows)-$subCount;
$codeValue='';if(tableExists($pdo,'users_meta')){$codeStmt=$pdo->query("SELECT `value` FROM users_meta WHERE `database`='website' AND database_id=0 AND `key`='specialties_tab_code' ORDER BY meta_id DESC LIMIT 1");$codeValue=(string)($codeStmt->fetchColumn()?:'');}
$pageTitle='Member Categories';$activeMenu='categories';$pageClass='member-categories-page';
$extraHead=<<<'HTML'
<style>
.member-categories-page{background:#f7f8fa}
.mc-wrap{background:#fff;border:1px solid #e2e6eb;border-radius:6px;padding:16px}
.mc-note{display:flex;align-items:center;gap:8px;margin:0 0 14px;padding:10px 13px;background:#fff;border:1px solid #d9e1e9;border-left:4px solid #286bd6;border-radius:5px;color:#53677b;font-size:14px}
.mc-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin:0 0 14px;border-bottom:1px solid #e4e8ed;padding:0 0 12px}
.mc-head-actions{display:flex;align-items:center;gap:10px}
.mc-tabs{display:flex;gap:7px}
.mc-tabs a{padding:10px 18px;background:#e8edf2;color:#506981;text-decoration:none;border:1px solid #d6dee7;border-bottom:0;border-top:3px solid transparent;border-radius:4px 4px 0 0}
.mc-tabs a.active{background:#fff;color:#263b50;border-top-color:#286bd6;font-weight:700}
.mc-actions{position:relative}
.mc-actions summary,.mc-button{display:inline-flex;align-items:center;gap:7px;border:1px solid #d7dce2;border-radius:5px;padding:10px 15px;background:#f8f9fa;color:#24374a;text-decoration:none;font-weight:700;cursor:pointer;list-style:none}
.mc-actions summary::-webkit-details-marker{display:none}
.mc-actions details{position:relative}
.mc-actions nav{position:absolute;right:0;top:calc(100% + 3px);z-index:20;min-width:210px;background:#fff;border:1px solid #dbe1e7;border-radius:5px;box-shadow:0 4px 14px #0002;overflow:hidden}
.mc-actions nav a,.mc-actions nav button{display:block;width:100%;padding:10px 12px;text-align:left;border:0;background:#fff;color:#32485c;text-decoration:none;cursor:pointer}
.mc-actions nav a:hover,.mc-actions nav button:hover{background:#eef3f8}
.mc-head-save{border:0;border-radius:5px;padding:11px 18px;background:#078c76;color:#fff;font-weight:700;cursor:pointer}
.mc-toolbar{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:0;padding:10px;background:#263748;color:#fff;border-radius:5px 5px 0 0}
.mc-bulk-controls{display:flex;align-items:center;gap:5px}
.mc-bulk-controls select{min-width:145px}
.mc-toolbar select,.mc-toolbar input{height:35px;padding:0 10px;border:1px solid #cfd7df;border-radius:4px;background:#fff;color:#263b50}
.mc-toolbar input[type=search]{width:190px}
.mc-toolbar .spacer{flex:1}
.mc-toolbar button{height:35px;padding:0 14px;border:0;border-radius:4px;background:#286bd6;color:#fff;font-weight:700;cursor:pointer}
.mc-filter-controls{display:flex;align-items:center;gap:8px;margin:0}
.mc-filter-controls select{max-width:200px}
.mc-search-box{display:flex;align-items:center;background:#fff;border:1px solid #cfd7df;border-radius:4px;overflow:hidden}
.mc-search-box input[type=search]{border:0;width:175px}
.mc-search-box button{border-radius:0;height:35px;background:transparent;color:#74879a}
.mc-table-wrap{overflow:auto}
.mc-table{width:100%;min-width:1080px;border-collapse:collapse;table-layout:fixed}
.mc-table th{padding:11px;background:#e8edf2;text-align:left;color:#263b50;border-right:1px solid #d7dee6}
.mc-table td{padding:12px 10px;border-bottom:1px solid #dfe5eb;border-right:1px solid #e2e7ec;vertical-align:middle;background:#f4f6f9}
.mc-table th:nth-child(1){width:50px}.mc-table th:nth-child(2){width:112px}.mc-table th:nth-child(3){width:46%}.mc-table th:nth-child(4){width:20%}.mc-table th:nth-child(5){width:18%}
.mc-table input,.mc-table textarea,.mc-table select{box-sizing:border-box;width:100%;padding:8px;border:1px solid #d5dce4;border-radius:6px;background:#fff;font:13px Arial;color:#34485c}
.mc-category-id{display:block;text-align:right;font-size:11px;color:#52677c;margin-bottom:3px}
.mc-fields-two{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.mc-fields-two label,.mc-parent-field{display:block;margin:4px 0 8px;font-size:11px;color:#52677c}
.mc-fields-two input{height:40px;margin-top:3px}
.mc-small-fields{display:flex;gap:14px;margin-top:9px}
.mc-small-fields label{width:74px;margin:0;font-size:11px;color:#52677c}
.mc-small-fields input{height:40px;margin-top:3px}
.mc-price-input{display:flex;align-items:center;gap:5px;margin-top:3px}
.mc-price-input>span{font-size:13px;color:#52677c}
.mc-small-fields .mc-price-input input{margin:0}
.mc-table .mc-keywords{min-height:112px;resize:vertical}
.mc-parent{min-width:180px}.mc-parent-field select{margin-top:4px}
.mc-image{width:155px;text-align:center}
.mc-image img,.mc-image-placeholder{display:grid;place-items:center;width:100%;height:78px;object-fit:contain;background:#f2f4f8;margin-bottom:8px;color:#9aabba}
.mc-upload-button{position:relative;display:inline-flex;align-items:center;justify-content:center;gap:7px;min-width:110px;padding:9px 12px;border-radius:5px;background:#286bd6;color:#fff;font-size:12px;font-weight:700;cursor:pointer}
.mc-upload-button input{position:absolute;width:1px!important;height:1px!important;opacity:0;overflow:hidden}
.mc-upload-name{display:block;max-width:170px;margin:4px auto;color:#63778a;font-size:10px;overflow:hidden;text-overflow:ellipsis}
.mc-image small{display:block;color:#52677c;font-size:10px;margin-top:5px}
.mc-members{display:block;min-width:70px;padding:12px 8px;margin-bottom:8px;background:#f9fafb;text-align:center;color:#286bd6;text-decoration:none;border:1px solid #d7dfe6;border-radius:5px}
.mc-members strong{font-size:22px;font-weight:400}.mc-members br+*{font-size:11px}
.mc-row-menu{position:relative}
.mc-row-menu summary{display:block;padding:9px 10px;border:1px solid #d5dce4;border-radius:4px;background:#f8fafc;color:#34485c;text-align:center;font-size:12px;cursor:pointer;list-style:none}
.mc-row-menu summary::-webkit-details-marker{display:none}
.mc-row-menu nav{position:absolute;top:100%;left:0;z-index:15;min-width:145px;background:#fff;border:1px solid #d8dee6;border-radius:4px;box-shadow:0 4px 12px #0002;overflow:hidden}
.mc-row-menu nav a,.mc-row-menu nav button{display:block;width:100%;padding:9px 11px;border:0;background:#fff;text-align:left;color:#34485c;text-decoration:none;font-size:12px;cursor:pointer}
.mc-row-menu nav a:hover,.mc-row-menu nav button:hover{background:#f0f3f7}.mc-row-menu nav .danger{color:#b42318}
.mc-empty{text-align:center;padding:32px;color:#788da1}
.mc-save{width:100%;margin-top:14px;padding:17px;border:0;border-radius:5px;background:#078c76;color:#fff;font-size:20px;font-weight:700;cursor:pointer}
.mc-msg{padding:10px 14px;margin:12px 0;background:#e7f7f1;color:#08775e;border-radius:5px}
.mc-error{background:#fff0ef;color:#a22}
.mc-modal{position:fixed;inset:0;z-index:80;display:none;align-items:center;justify-content:center;padding:24px;background:#000b}
.mc-modal.open{display:flex}.mc-modal-box{width:min(1000px,96vw);max-height:88vh;overflow:auto;background:#f3f6fa;border-radius:10px;padding:16px}
.mc-media-overlay{display:none;position:fixed;inset:0;z-index:1000;background:#0009}.mc-media-overlay.open{display:block}.mc-media-panel{position:absolute;right:0;top:0;bottom:0;width:min(870px,67vw);min-width:600px;background:#fff;display:flex;flex-direction:column;box-shadow:-5px 0 22px #0002}.mc-media-title{height:48px;flex:none;display:flex;align-items:center;justify-content:space-between;padding:0 20px;border-bottom:1px solid #d6d6d6;font-size:16px;font-weight:700}.mc-media-title button{border:0;background:none;font-size:20px;color:#77818c;cursor:pointer}.mc-media-tabs{height:46px;flex:none;display:flex;gap:8px;padding:0 18px;border-bottom:1px solid #ddd}.mc-media-tabs button{padding:0 10px;border:0;border-bottom:3px solid transparent;background:#fff;color:#485360;font-size:14px;cursor:pointer}.mc-media-tabs button.active{border-bottom-color:#078c76;color:#263748;font-weight:700}.mc-media-upload{margin-left:auto;align-self:center;background:#075f59!important;color:#fff!important;border:0!important;border-radius:5px;padding:9px 13px!important}.mc-media-tools{min-height:50px;display:flex;align-items:center;gap:8px;padding:8px 14px;background:#f4f3f1;border-bottom:1px solid #ddd}.mc-media-tools input,.mc-media-tools select{height:34px;border:1px solid #cbd1d7;border-radius:7px;background:#fff;padding:0 10px;color:#34495e}.mc-media-search{flex:1;min-width:100px}.mc-media-info{margin:14px 16px 0;padding:12px 15px;border:1px solid #bdd8f5;border-radius:10px;background:#eaf3ff;color:#215a9b;font-size:13px}.mc-media-content{flex:1;overflow:auto;padding:14px 16px}.mc-library-folder{display:inline-block;padding:12px 14px;margin-bottom:16px;border:1px solid #ded9d1;border-radius:12px;background:#f5f4f2;color:#34495e;font-size:13px}.mc-library-folder strong{display:block;margin-top:5px}.mc-library-grid,.mc-stock-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.mc-library-item,.mc-stock-item{position:relative;overflow:hidden;border:1px solid #d9dce0;border-radius:10px;background:#f4f3f1;cursor:pointer;aspect-ratio:1}.mc-library-item img,.mc-stock-item img{width:100%;height:100%;object-fit:cover}.mc-library-item:hover,.mc-stock-item:hover{outline:3px solid #72cabe}.mc-stock-caption{position:absolute;inset:auto 0 0;padding:16px 7px 7px;background:linear-gradient(transparent,#0009);color:#fff;font-size:11px}.mc-stock-item button{display:none;position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);border:0;border-radius:6px;padding:8px 11px;background:#087b70;color:#fff;font-weight:700;cursor:pointer;white-space:nowrap}.mc-stock-item:hover button{display:block}.mc-media-empty{padding:36px;text-align:center;color:#718092}.mc-image .mc-open-picker{display:inline-flex;align-items:center;gap:6px;margin:0 0 6px;padding:8px 12px;border:0;border-radius:5px;background:#286bd6;color:#fff;font-size:12px;font-weight:700;cursor:pointer}.mc-image .mc-upload-button{display:none}
.mc-modal-box h2{margin:-16px -16px 18px;padding:15px 20px;background:linear-gradient(100deg,#0797b2,#304a60);color:#fff;font-size:19px}
.mc-modal-box label{display:block;margin:10px 0 6px;font-weight:600;color:#40586d}
.mc-modal-box input,.mc-modal-box select,.mc-modal-box textarea{box-sizing:border-box;width:100%;padding:10px;border:1px solid #ccd5df;border-radius:5px}
.mc-modal-box textarea{min-height:220px}.mc-modal-box .mc-button{margin-top:12px;background:#078c76}
.mc-import-help{padding:10px 12px;background:#fff;border-left:4px solid #286bd6;margin-bottom:14px}
.mc-pagination{padding-top:12px;color:#697d90;font-size:13px}
@media(max-width:900px){.mc-filter-controls{width:100%;flex-wrap:wrap}.mc-filter-controls select{flex:1;max-width:none}.mc-toolbar>.spacer{display:none}}
@media(max-width:700px){.mc-tabs{width:100%;overflow:auto}.mc-tabs a{white-space:nowrap;padding:9px}.mc-head-actions{width:100%;justify-content:flex-end}.mc-fields-two{grid-template-columns:1fr}.mc-small-fields{gap:9px}.mc-search-box{flex:1}.mc-search-box input[type=search]{width:100%}}
</style>
HTML;
require __DIR__ . '/../includes/header.php';
$topForSub=$topRows;$subParents=array_values(array_filter($subRows,static function($r){return (int)$r['master_id']===0;}));
?>
<section class="mc-wrap">
  <?php if($notice):?><div class="mc-msg"><?=e($notice)?></div><?php endif?><?php if($error):?><div class="mc-msg mc-error"><?=e($error)?></div><?php endif?>
  <div class="mc-note"><i class="fa fa-info-circle" aria-hidden="true"></i><span><strong>Member Categories</strong> &ndash; Create, edit and manage categories that members can be listed in</span></div>
  <div class="mc-head"><nav class="mc-tabs"><a class="<?=$level==='top'?'active':''?>" href="?level=top">Top Level (<?=count($topRows)?>)</a><a class="<?=$level==='sub'?'active':''?>" href="?level=sub">Sub Level (<?=$subCount?>)</a><a class="<?=$level==='subsub'?'active':''?>" href="?level=subsub">Sub-Sub Level (<?=$subsubCount?>)</a></nav>
    <div class="mc-head-actions"><div class="mc-actions"><details><summary><i class="fa fa-caret-down"></i> Member Category Actions</summary><nav><button type="button" data-open="import-modal"><i class="fa fa-upload"></i> Import Categories</button><a href="?level=<?=e($level)?>&export=1"><i class="fa fa-download"></i> Export Categories</a><button type="button" data-open="code-modal"><i class="fa fa-code"></i> Edit Specialties Tab Code</button></nav></details></div><button class="mc-button" type="button" data-open="add-modal">Add <?= $level==='top'?'Top Level':($level==='sub'?'Sub Level':'Sub-Sub Level') ?> Categories <i class="fa fa-plus"></i></button><button class="mc-head-save" type="submit" form="category-save-form">Save Changes</button></div>
  </div>
  <div class="mc-toolbar"><div class="mc-bulk-controls"><select id="bulk-action"><option value="">(select bulk action)</option><option value="delete">Delete Selected</option></select><button type="button" id="bulk-apply">Apply</button></div><span class="spacer"></span><form method="get" class="mc-filter-controls"><input type="hidden" name="level" value="<?=e($level)?>"><?php if($level!=='top'):?><label class="sr-only" for="category-parent-filter">Parent Category</label><select id="category-parent-filter" name="parent"><option value="0">Parent Category</option><?php if($level==='sub'):foreach($topForSub as $p):?><option value="<?= (int)$p['profession_id']?>" <?=$parentFilter===(int)$p['profession_id']?'selected':''?>><?=e($p['name'])?></option><?php endforeach;elseif($level==='subsub'):foreach($subParents as $p):?><option value="<?= (int)$p['service_id']?>" <?=$parentFilter===(int)$p['service_id']?'selected':''?>><?=e(($parentNames[(int)$p['profession_id']]??'').' / '.$p['name'])?></option><?php endforeach;endif?></select><?php endif?><label class="sr-only" for="category-sort">Category order</label><select id="category-sort" name="sort"><option value="id_asc" <?=$sort==='id_asc'?'selected':''?>>Order by ID Ascending</option><option value="id_desc" <?=$sort==='id_desc'?'selected':''?>>Order by ID Descending</option><option value="name_asc" <?=$sort==='name_asc'?'selected':''?>>Order by Name A-Z</option><option value="name_desc" <?=$sort==='name_desc'?'selected':''?>>Order by Name Z-A</option><option value="sort_asc" <?=$sort==='sort_asc'?'selected':''?>>Sort Order Ascending</option><option value="sort_desc" <?=$sort==='sort_desc'?'selected':''?>>Sort Order Descending</option><option value="members_asc" <?=$sort==='members_asc'?'selected':''?>>Member Count Ascending</option><option value="members_desc" <?=$sort==='members_desc'?'selected':''?>>Member Count Descending</option></select><div class="mc-search-box"><label class="sr-only" for="category-keyword">Search by Keyword</label><input id="category-keyword" type="search" name="q" value="<?=e($query)?>" placeholder="Search by Keyword"><button type="submit" aria-label="Search"><i class="fa fa-search"></i></button></div></form></div>
  <form id="category-save-form" method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="save">
  <div class="mc-table-wrap"><table class="mc-table"><thead><tr><th><input type="checkbox" id="select-all" aria-label="Select all categories"></th><th>Actions</th><th>Category Info</th><th>Homepage Image</th><th>Related Keywords</th></tr></thead><tbody>
  <?php foreach($categories as $cat):$id=(int)$cat['id'];$memberFilters=['category'=>$level==='top'?$id:(int)$cat['profession_id']];if($level==='sub')$memberFilters['sub']=$id;if($level==='subsub'){$memberFilters['sub']=$cat['master_id'];$memberFilters['subsub']=$id;}$liveUrl=$config['base_url'].'/website/search.php?'.http_build_query($memberFilters);?><tr><td><input class="category-check" type="checkbox" value="<?=$id?>" aria-label="Select <?=e($cat['name'])?>"></td><td><a class="mc-members" href="<?=e($config['base_url'])?>/admin/my-members.php?<?=e(http_build_query($memberFilters))?>"><strong><?=(int)$cat['members']?></strong><br>members</a><details class="mc-row-menu"><summary>Actions <i class="fa fa-caret-down"></i></summary><nav><a href="<?=e($liveUrl)?>" target="_blank" rel="noopener">Live Page</a><button class="danger mc-delete" type="submit" form="delete-<?=$id?>">Delete</button></nav></details></td><td><span class="mc-category-id">ID: <?=$id?></span><div class="mc-fields-two"><label>Name<input class="mc-name" name="category[<?=$id?>][name]" value="<?=e($cat['name'])?>" required></label><label>Link URL<input class="mc-url" name="category[<?=$id?>][url]" value="<?=e($cat['url'])?>"></label></div><div class="mc-small-fields"><label>Sort Order<input type="number" name="category[<?=$id?>][sort_order]" value="<?= (int)$cat['sort_order']?>"></label><label>Lead Price<span class="mc-price-input"><span>₹</span><input type="number" min="0" step="0.01" name="category[<?=$id?>][lead_price]" value="<?=e((string)($cat['lead_price']??''))?>"></span></label></div>
      <?php if($level==='sub'):?><label class="mc-parent-field">Top-Level Category<select class="mc-parent" name="category[<?=$id?>][parent_id]"><?php foreach($topForSub as $p):?><option value="<?= (int)$p['profession_id']?>" <?=(int)$cat['profession_id']===(int)$p['profession_id']?'selected':''?>><?=e($p['name'])?></option><?php endforeach?></select></label><?php elseif($level==='subsub'):?><label class="mc-parent-field">Subcategory<select class="mc-parent" name="category[<?=$id?>][parent_id]"><?php foreach($subParents as $p):?><option value="<?= (int)$p['service_id']?>" <?=(int)$cat['master_id']===(int)$p['service_id']?'selected':''?>><?=e(($parentNames[(int)$p['profession_id']]??'').' / '.$p['name'])?></option><?php endforeach?></select></label><?php endif?></td><td class="mc-image"><?php if($cat['image']):?><img src="<?=e($config['base_url'])?>/website/<?=e(ltrim($cat['image'],'/'))?>" alt="<?=e($cat['name'])?>"><?php else:?><div class="mc-image-placeholder"><i class="fa fa-cloud-upload fa-2x"></i></div><?php endif?><label class="mc-upload-button"><i class="fa fa-upload"></i> Upload Image<input type="file" name="category_image[<?=$id?>]" accept="image/jpeg,image/png,image/gif,image/webp" data-upload-name></label><span class="mc-upload-name">No file chosen</span><small>Recommended: 400px × 200px</small></td><td><textarea class="mc-keywords" name="category[<?=$id?>][keywords]" placeholder="Separate keywords with comma"><?=e($cat['keywords'])?></textarea></td></tr><?php endforeach?>
  <?php if(!$categories):?><tr><td colspan="5" class="mc-empty">There is currently no data to display.</td></tr><?php endif?></tbody></table></div><button class="mc-save">Save Changes</button></form>
  <?php foreach($categories as $cat):?><form id="delete-<?= (int)$cat['id']?>" method="post" style="display:none"><input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$cat['id']?>"></form><?php endforeach?>
  <p class="mc-pagination">Showing <?= $categoryTotal?((($page-1)*$perPage)+1).' to '.min($categoryTotal,$page*$perPage):'0 to 0'?> of <?=$categoryTotal?> entries <?php if($page>1):?><a href="?<?=e(http_build_query(array_merge($_GET,['page'=>$page-1])))?>">Previous</a><?php endif?> <?php if($page<$pageCount):?><a href="?<?=e(http_build_query(array_merge($_GET,['page'=>$page+1])))?>">Next</a><?php endif?></p>
</section>
<div class="mc-modal" id="add-modal"><div class="mc-modal-box"><h2>Add <?= $level==='top'?'Top-Level':($level==='sub'?'Sub-Level':'Sub-Sub-Level') ?> Categories</h2><p class="mc-import-help">Enter <?=strtolower($level==='top'?'top-level':($level==='sub'?'sub-level':'sub-sub-level'))?> member categories below. ALERT: Only enter one new category per line.</p><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="add"><input type="hidden" name="level" value="<?=e($level)?>"><?php if($level!=='top'):?><label><?= $level==='sub'?'Top-Level Category':'Parent Subcategory' ?><select name="parent_id" required><option value="">Select a parent category</option><?php if($level==='sub'):foreach($topRows as $p):?><option value="<?= (int)$p['profession_id']?>"><?=e($p['name'])?></option><?php endforeach;else:foreach($subParents as $p):?><option value="<?= (int)$p['service_id']?>"><?=e(($parentNames[(int)$p['profession_id']]??'').' / '.$p['name'])?></option><?php endforeach;endif?></select></label><?php endif?><textarea name="names" required placeholder="ALERT: ONLY ENTER ONE NEW CATEGORY PER LINE"></textarea><button class="mc-save">Save <?= $level==='top'?'Top-Level':($level==='sub'?'Sub-Level':'Sub-Sub-Level') ?> Categories</button><button type="button" class="mc-button" data-close>Close</button></form></div></div>
<div class="mc-modal" id="import-modal"><div class="mc-modal-box"><h2>Import Member Categories via CSV File Upload</h2><p class="mc-import-help">Use a CSV file with columns: <code>level,name,parent,top_level,keywords,sort_order,lead_price,url</code>. Levels are <code>top</code>, <code>sub</code>, or <code>subsub</code>.</p><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="import"><label><input type="checkbox" name="delete_existing" value="1" style="width:auto"> Delete existing member top and sub level categories before importing</label><label>Upload CSV File<input type="file" name="csv_file" accept=".csv,text/csv" required></label><button class="mc-button">Begin File Import <i class="fa fa-upload"></i></button><button type="button" class="mc-button" data-close>Close</button></form></div></div>
<div class="mc-modal" id="code-modal"><div class="mc-modal-box"><h2>Edit Specialties Tab Code</h2><p class="mc-import-help">Store custom markup for a future specialties profile tab. This setting does not alter the current public profile layout.</p><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="specialties_code"><textarea name="code" placeholder="Specialties tab code"><?=e($codeValue)?></textarea><button class="mc-button">Save Code</button><button type="button" class="mc-button" data-close>Close</button></form></div></div>
<div class="mc-media-overlay" id="mc-media-picker" aria-hidden="true"><section class="mc-media-panel" role="dialog" aria-modal="true" aria-label="Choose an Image">
  <header class="mc-media-title"><span>Choose an Image</span><button type="button" data-media-close aria-label="Close image picker">&times;</button></header>
  <nav class="mc-media-tabs"><button type="button" class="active" data-media-tab="library"><i class="fa fa-picture-o"></i> My Library</button><button type="button" data-media-tab="stock"><i class="fa fa-camera"></i> Free Stock Photos</button><button type="button" class="mc-media-upload" id="mc-media-upload"><i class="fa fa-upload"></i> Upload</button><input type="file" id="mc-media-file" accept="image/jpeg,image/png,image/gif,image/webp" hidden></nav>
  <div class="mc-media-tools" data-media-tools="library"><select aria-label="File type"><option>All Types</option><option>Images</option></select><input class="mc-media-search" id="mc-library-search" type="search" placeholder="Search all folders"><select aria-label="Sort library"><option>Newest First</option><option>Name</option></select><button type="button" title="Grid view">▦</button><button type="button" title="List view">☷</button></div>
  <div class="mc-media-tools" data-media-tools="stock" hidden><select aria-label="Stock photo provider"><option>Unsplash (Internet)</option></select><input class="mc-media-search" id="mc-stock-search" type="search" placeholder="Search free stock photos"><select aria-label="Image size"><option>Medium Image (650 Pixels)</option><option>Large Image (1200 Pixels)</option></select><select aria-label="Image shape"><option>Square</option><option>Landscape</option><option>Portrait</option></select><button type="button" id="mc-stock-search-button">Search</button></div>
  <div class="mc-media-info" data-media-tools="library"><i class="fa fa-info-circle"></i> Supported: .jpg, .jpeg, .png, .gif, .svg, .webp, .ico, .jfif, up to 50 MB each</div>
  <div class="mc-media-content" data-media-content="library"><div class="mc-library-folder"><i class="fa fa-folder" style="color:#08776d"></i> <span>website uploads &amp; site images</span><strong><?=count($libraryImages)?> items</strong></div><div class="mc-library-grid" id="mc-library-grid">
  <?php foreach($libraryImages as $imagePath):?><button type="button" class="mc-library-item" data-media-image data-path="<?=e($imagePath)?>" data-name="<?=e(basename($imagePath))?>"><img loading="lazy" src="<?=e(category_image_url($imagePath,$config))?>" alt="<?=e(basename($imagePath))?>" title="<?=e($imagePath)?>"></button><?php endforeach?>
  <?php if(!$libraryImages):?><p class="mc-media-empty">No images in your library yet. Use Upload to add one.</p><?php endif?></div></div>
  <div class="mc-media-content" data-media-content="stock" hidden><div class="mc-stock-grid" id="mc-stock-grid">
  <?php foreach($stockImages as [$photoId,$photoTitle,$photoTags]):$photoUrl='https://images.unsplash.com/'.$photoId.'?auto=format&fit=crop&w=650&q=80';?><div role="button" tabindex="0" class="mc-stock-item" data-media-image data-path="<?=e($photoUrl)?>" data-name="<?=e($photoTitle)?>" data-tags="<?=e($photoTags)?>"><img loading="lazy" src="<?=e($photoUrl)?>" alt="<?=e($photoTitle)?>"><span class="mc-stock-caption"><?=e($photoTitle)?></span><span class="mc-stock-caption" style="inset:auto 0 38%">650 &times; 650</span><span class="mc-stock-caption" style="inset:38% 0 auto">Unsplash</span><span class="mc-use-image">Use This Image</span></div><?php endforeach?></div><p class="mc-media-empty">Free stock previews load from Unsplash over the internet. Selecting one saves its image URL in the category record.</p></div>
</section></div>
<style>.mc-media-overlay [hidden]{display:none!important}.mc-media-tools button{height:34px;padding:0 11px;border:1px solid #cbd1d7;border-radius:6px;background:#fff;cursor:pointer}.mc-use-image{display:none;position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);padding:8px 11px;border-radius:6px;background:#087b70;color:#fff;font-size:12px;font-weight:700;white-space:nowrap}.mc-stock-item:hover .mc-use-image{display:block}@media(max-width:700px){.mc-media-panel{width:100vw;min-width:0}.mc-library-grid,.mc-stock-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}</style>
<script>
(function(){
var overlay=document.getElementById('mc-media-picker'),activeCell=null,libraryTab=document.querySelector('[data-media-tab="library"]'),stockTab=document.querySelector('[data-media-tab="stock"]');
function mediaUrl(path){if(/^https:\/\/images\.unsplash\.com\//i.test(path))return path;if(path.indexOf('assets/')===0)return <?=json_encode($config['base_url'].'/',JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>+path;return <?=json_encode($config['base_url'].'/website/',JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>+path.replace(/^\//,'')}
function switchTab(name){var stock=name==='stock';libraryTab.classList.toggle('active',!stock);stockTab.classList.toggle('active',stock);document.querySelectorAll('[data-media-tools]').forEach(function(x){x.hidden=x.getAttribute('data-media-tools')!==name});document.querySelectorAll('[data-media-content]').forEach(function(x){x.hidden=x.getAttribute('data-media-content')!==name})}
document.querySelectorAll('.mc-image').forEach(function(cell){var file=cell.querySelector('input[type=file]'),rawImg=cell.querySelector('img'),placeholder=cell.querySelector('.mc-image-placeholder'),rawPath='';if(rawImg){var src=rawImg.getAttribute('src')||'',mark='/website/';rawPath=src.indexOf(mark)>=0?src.substring(src.indexOf(mark)+mark.length):src;if(rawPath.indexOf('https:/')===0)rawPath=rawPath.replace(/^https:\/([^/])/,'https://$1');rawImg.classList.add('mc-image-preview');rawImg.src=mediaUrl(rawPath)}var match=file.name.match(/\[(\d+)\]/),hidden=document.createElement('input');hidden.type='hidden';hidden.name='category_image_path['+(match?match[1]:'')+']';hidden.value=rawPath;cell.appendChild(hidden);if(placeholder&&!rawImg)placeholder.style.display='grid';var label=cell.querySelector('.mc-upload-button');if(label)label.style.display='none';var open=document.createElement('button');open.type='button';open.className='mc-open-picker';open.innerHTML='<i class="fa fa-upload"></i> '+(rawPath?'Change Image':'Upload Image');cell.insertBefore(open,label||cell.firstChild);open.addEventListener('click',function(){activeCell=cell;switchTab('library');overlay.classList.add('open');overlay.setAttribute('aria-hidden','false')})});
function close(){overlay.classList.remove('open');overlay.setAttribute('aria-hidden','true');activeCell=null}document.querySelectorAll('[data-media-close]').forEach(function(b){b.addEventListener('click',close)});overlay.addEventListener('click',function(e){if(e.target===overlay)close()});libraryTab.addEventListener('click',function(){switchTab('library')});stockTab.addEventListener('click',function(){switchTab('stock')});
document.querySelectorAll('[data-media-image]').forEach(function(card){var use=card.querySelector('button');if(use)card.removeChild(use);function select(){if(!activeCell)return;var path=card.getAttribute('data-path')||'',img=activeCell.querySelector('.mc-image-preview'),placeholder=activeCell.querySelector('.mc-image-placeholder'),file=activeCell.querySelector('input[type=file]'),hidden=activeCell.querySelector('input[type=hidden][name^="category_image_path"]'),open=activeCell.querySelector('.mc-open-picker');if(file)file.value='';hidden.value=path;if(img)img.src=mediaUrl(path);else{img=document.createElement('img');img.className='mc-image-preview';img.alt=card.getAttribute('data-name')||'Category image';activeCell.insertBefore(img,activeCell.firstChild);img.src=mediaUrl(path)}if(placeholder)placeholder.style.display='none';if(open)open.innerHTML='<i class="fa fa-refresh"></i> Change Image';close()}card.addEventListener('click',select);card.addEventListener('keydown',function(e){if(e.key==='Enter'||e.key===' '){e.preventDefault();select()}})});
var uploadButton=document.getElementById('mc-media-upload'),uploadInput=document.getElementById('mc-media-file');uploadButton.addEventListener('click',function(){uploadInput.click()});uploadInput.addEventListener('change',function(){if(!activeCell||!uploadInput.files.length)return;var target=activeCell.querySelector('input[type=file]'),hidden=activeCell.querySelector('input[type=hidden][name^="category_image_path"]'),preview=activeCell.querySelector('.mc-image-preview'),placeholder=activeCell.querySelector('.mc-image-placeholder'),open=activeCell.querySelector('.mc-open-picker');if(target){var transfer=new DataTransfer();transfer.items.add(uploadInput.files[0]);target.files=transfer.files}hidden.value='';if(preview)preview.src=URL.createObjectURL(uploadInput.files[0]);else{preview=document.createElement('img');preview.className='mc-image-preview';preview.src=URL.createObjectURL(uploadInput.files[0]);preview.alt='Selected category image';activeCell.insertBefore(preview,activeCell.firstChild)}if(placeholder)placeholder.style.display='none';if(open)open.innerHTML='<i class="fa fa-refresh"></i> Change Image';uploadInput.value='';close()});
function filterStock(){var q=(document.getElementById('mc-stock-search').value||'').toLowerCase();document.querySelectorAll('.mc-stock-item').forEach(function(card){card.hidden=!!q&&!(card.getAttribute('data-tags')+' '+card.getAttribute('data-name')).toLowerCase().includes(q)})}document.getElementById('mc-stock-search-button').addEventListener('click',filterStock);document.getElementById('mc-stock-search').addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();filterStock()}});document.getElementById('mc-library-search').addEventListener('input',function(){var q=this.value.toLowerCase();document.querySelectorAll('.mc-library-item').forEach(function(card){card.hidden=!!q&&!(card.getAttribute('data-name')+' '+card.getAttribute('data-path')).toLowerCase().includes(q)})});
}());
document.querySelectorAll('.mc-image small').forEach(function(n){n.textContent='Recommended: 400px × 200px'});document.querySelectorAll('.mc-price-input>span').forEach(function(n){n.textContent='₹'});
</script>
<script>
(function(){var level='<?=e($level)?>';document.querySelectorAll('[data-open]').forEach(function(b){b.addEventListener('click',function(){var m=document.getElementById(b.dataset.open);if(m)m.classList.add('open')})});document.querySelectorAll('[data-close]').forEach(function(b){b.addEventListener('click',function(){var m=b.closest('.mc-modal');if(m)m.classList.remove('open')})});document.querySelectorAll('.mc-modal').forEach(function(m){m.addEventListener('click',function(e){if(e.target===m)m.classList.remove('open')})});document.querySelectorAll('.mc-delete').forEach(function(b){b.addEventListener('click',function(e){if(!confirm('Delete this category and remove its member assignments?'))e.preventDefault()})});var all=document.getElementById('select-all');if(all)all.addEventListener('change',function(){document.querySelectorAll('.category-check').forEach(function(c){c.checked=all.checked})});var apply=document.getElementById('bulk-apply');if(apply)apply.addEventListener('click',function(){var action=document.getElementById('bulk-action').value;var ids=Array.from(document.querySelectorAll('.category-check:checked')).map(function(c){return c.value});if(action!=='delete'||!ids.length)return;if(!confirm('Delete the selected categories and remove their member assignments?'))return;var form=document.createElement('form');form.method='post';form.innerHTML='<input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="bulk_delete"><input type="hidden" name="level" value="'+level+'">';ids.forEach(function(id){var i=document.createElement('input');i.type='hidden';i.name='ids[]';i.value=id;form.appendChild(i)});document.body.appendChild(form);form.submit()})})();
</script>
<script>document.querySelectorAll('[data-upload-name]').forEach(function(input){input.addEventListener('change',function(){var output=input.closest('.mc-image').querySelector('.mc-upload-name');if(output)output.textContent=input.files&&input.files[0]?input.files[0].name:'No file chosen'})});document.querySelectorAll('.mc-image small').forEach(function(n){n.textContent='Recommended: 400px '+String.fromCharCode(215)+' 200px'});document.querySelectorAll('.mc-price-input>span').forEach(function(n){n.textContent=String.fromCharCode(8377)});</script>
<script>
(function(){var base=window.location.origin+<?=json_encode($config['base_url'].'/website/search.php',JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;document.querySelectorAll('.mc-table tbody tr').forEach(function(row){var labels=row.querySelectorAll('.mc-fields-two label'),name=row.querySelector('.mc-name');if(!labels[1]||!name)return;var input=labels[1].querySelector('input'),link=document.createElement('a');link.className='mc-url-public-link';link.target='_blank';link.rel='noopener';link.title='Search this category on the public website';link.setAttribute('aria-label','Search this category on the public website');link.innerHTML='<i class="fa fa-external-link"></i>';labels[1].insertBefore(link,input);function update(){var query=(name.value||'').trim()||(input.value||'').replace(/-/g,' ').trim(),params=new URLSearchParams();params.set('keyword',query);params.set('google',query);link.href=base+'?'+params.toString()}name.addEventListener('input',update);input.addEventListener('input',update);update()})})();
</script>
<style>.mc-image-actions{display:flex;align-items:center;justify-content:center;gap:6px}.mc-image .mc-delete-image{width:34px;height:34px;display:inline-grid;place-items:center;border:1px solid #e3b8b8;border-radius:5px;background:#fff;color:#c9302c;cursor:pointer}.mc-image .mc-delete-image:hover{background:#fff0f0}.mc-image .mc-delete-image[hidden]{display:none!important}.mc-url-public-link{display:inline-block;margin-left:5px;color:#286bd6;text-decoration:none;font-size:11px}.mc-url-public-link:hover{color:#174eac}</style>
<script>
(function(){document.querySelectorAll('.mc-image').forEach(function(cell){var path=cell.querySelector('input[type="hidden"][name^="category_image_path"]'),file=cell.querySelector('input[type=file]'),open=cell.querySelector('.mc-open-picker');if(!path||!open)return;var clear=document.createElement('input');clear.type='hidden';clear.name=path.name.replace('category_image_path','category_image_clear');clear.value='0';cell.appendChild(clear);var actions=document.createElement('span');actions.className='mc-image-actions';var remove=document.createElement('button');remove.type='button';remove.className='mc-delete-image';remove.title='Delete image';remove.setAttribute('aria-label','Delete image');remove.innerHTML='<i class="fa fa-trash"></i>';remove.hidden=!(path.value||(file&&file.files.length));open.parentNode.insertBefore(actions,open);actions.appendChild(open);actions.appendChild(remove);function sync(){remove.hidden=!(path.value||(file&&file.files.length))}var observer=new MutationObserver(sync);observer.observe(cell,{subtree:true,childList:true,attributes:true,attributeFilter:['src']});if(file)file.addEventListener('change',sync);remove.addEventListener('click',function(){path.value='';clear.value='1';if(file)file.value='';var preview=cell.querySelector('.mc-image-preview'),placeholder=cell.querySelector('.mc-image-placeholder');if(preview)preview.remove();if(placeholder)placeholder.style.display='grid';open.innerHTML='<i class="fa fa-upload"></i> Upload Image';remove.hidden=true;var filename=cell.querySelector('.mc-upload-name');if(filename)filename.textContent='No file chosen'})})})();
</script>
<script>document.querySelectorAll('#category-sort,#category-parent-filter').forEach(function(select){select.addEventListener('change',function(){select.form.requestSubmit()})});</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
