<?php
/** Database backed menu manager and public menu renderer. */
function render_menu_shortcodes(PDO $pdo, string $content): string {
    return preg_replace_callback('/\[menu=([A-Za-z0-9_]+)\]/', static function (array $match) use ($pdo): string {
        return render_database_menu($pdo, $match[1]);
    }, $content);
}

function menu_manager_defaults(): array { return ['footer_menu'=>'Footer Menu','login_form_buttons'=>'Login Page Signup Buttons','main_menu'=>'Main Menu','pricing_menu'=>'Side by Side Pricing Menu','header_mini_nav'=>'Top Header Menu']; }
function ensure_menu_manager_defaults(PDO $pdo): void {
    $find=$pdo->prepare('SELECT menu_id FROM menus WHERE menu_name=? LIMIT 1');$insert=$pdo->prepare('INSERT INTO menus (menu_name,menu_title,menu_location,menu_div_class,menu_active) VALUES (?,?,?,?,1)');
    $mark=$pdo->prepare("UPDATE menus SET menu_location='default_layout' WHERE menu_name=?");
    foreach(menu_manager_defaults() as $system=>$title){$find->execute([$system]);if(!$find->fetchColumn())$insert->execute([$system,$title,'default_layout',$system==='main_menu'?'site-main-menu':'']);else $mark->execute([$system]);}
    if(!tableExists($pdo,'menu_items'))return;
    $menuLookup=$pdo->prepare('SELECT menu_id FROM menus WHERE menu_name=? LIMIT 1');
    $countItems=$pdo->prepare('SELECT COUNT(*) FROM menu_items WHERE menu_id=?');
    $add=$pdo->prepare('INSERT INTO menu_items (menu_name,menu_link,master_id,menu_target,menu_class,menu_li_class,menu_style,menu_order,menu_id,menu_display,menu_name_2,menu_title,menu_rel,json_meta) VALUES (?,?,?,\'_self\',\'\',\'\',\'\',?,?,1,?,\'\',\'\',?)');
    $seed=[
        'main_menu'=>[
            ['Home','index.php',null],['Search Directory','search.php',null],['How It Works','how-it-works.php',null],['Website Blog','blog.php',null],
        ],
        'header_mini_nav'=>[
            ['Contact','contact.php',null],['Login','member-login.php',null],['Members - Join Today','membership-plans.php',null],
        ],
        'login_form_buttons'=>[
            ['Don\'t Have an Account? Get Listed Today','membership-plans.php',null],
        ],
        'footer_menu'=>[
            ['About','#',null],['About Us','how-it-works.php',0],
            ['Website','#',null],['How It Works','how-it-works.php',2],['Contact Us','contact.php',2],
            ['Search','#',null],['Browse Directory','search.php',5],['Search by Category','search.php?category=',5],
            ['Support','#',null],['Member Login','member-login.php',8],['Reset Password','member-forgot-password.php',8],
        ],
    ];
    $pricing=[];
    if(tableExists($pdo,'subscription_types')){
        $plans=$pdo->query('SELECT p.subscription_id,p.subscription_name,p.monthly_amount,p.yearly_amount,s.plan_key,s.features_json FROM subscription_types p LEFT JOIN membership_plan_settings s ON s.subscription_id=p.subscription_id WHERE p.sub_active=1 ORDER BY p.subscription_id')->fetchAll(PDO::FETCH_ASSOC);
        foreach($plans as $plan){
            $parent=count($pricing);$key=trim((string)($plan['plan_key']??''));if($key==='')$key='plan-'.(int)$plan['subscription_id'];
            $pricing[]=[(string)$plan['subscription_name'],'membership-plans.php',null];
            if((float)$plan['monthly_amount']>0)$pricing[]=['INR '.number_format((float)$plan['monthly_amount'],2).'/month','membership-plans.php',$parent];
            if((float)$plan['yearly_amount']>0)$pricing[]=['INR '.number_format((float)$plan['yearly_amount'],2).'/year','membership-plans.php',$parent];
            $features=json_decode((string)($plan['features_json']??''),true);if(is_array($features))foreach($features as $feature){$label=is_array($feature)?trim((string)($feature['label']??$feature['name']??'')):trim((string)$feature);if($label!=='')$pricing[]=[$label,'',$parent];}
            $pricing[]=['Select Plan','create-account.php?plan='.rawurlencode($key),$parent];
        }
    }
    if(!$pricing)$pricing=[['Membership Plans','membership-plans.php',null],['View Plans','membership-plans.php',0],['Get Listed Today','membership-plans.php',0]];
    $seed['pricing_menu']=$pricing;
    foreach($seed as $system=>$items){
        $menuLookup->execute([$system]);$menuId=(int)$menuLookup->fetchColumn();if(!$menuId)continue;
        $countItems->execute([$menuId]);if((int)$countItems->fetchColumn()>0)continue;
        $ids=[];
        foreach($items as $order=>$item){$parentIndex=$item[2];$parentId=$parentIndex===null?0:(int)($ids[$parentIndex]??0);$label=(string)$item[0];$add->execute([$label,(string)$item[1],$parentId,$order,$menuId,$label,json_encode([],JSON_UNESCAPED_UNICODE)]);$ids[$order]=(int)$pdo->lastInsertId();}
    }
}
function menu_manager_rows(PDO $pdo,int $menuId): array { $q=$pdo->prepare('SELECT * FROM menu_items WHERE menu_id=? ORDER BY menu_order,menu_item_id');$q->execute([$menuId]);return $q->fetchAll(PDO::FETCH_ASSOC); }
function menu_manager_paths(): array {
    static $paths = null;
    if ($paths === null) {
        $paths = [
            '' => 'index.php', 'search_results' => 'search.php', 'about' => 'how-it-works.php',
            'about/contact' => 'contact.php', 'login' => 'member-login.php',
            'login/retrieval' => 'member-forgot-password.php', 'join' => 'membership-plans.php',
            'search-results' => 'search.php',
        ];
        foreach (glob(__DIR__ . '/../website/*.php') as $file) {
            $paths[basename($file, '.php')] ??= basename($file);
        }
    }
    return $paths;
}

function menu_manager_editor_path(string $url): string {
    $path = parse_url($url, PHP_URL_PATH) ?? '';
    $page = ltrim($path, '/');
    if (!preg_match('#^[a-z0-9-]+\.php$#i', $page) || str_starts_with($url, '//')) return $url;
    if (parse_url($url, PHP_URL_SCHEME) !== null || parse_url($url, PHP_URL_HOST) !== null) return $url;
    $alias = array_search($page, menu_manager_paths(), true);
    return $alias === false ? $url : '/' . $alias . substr($url, strlen($path));
}

function menu_manager_public_url(string $url): string {
    $url=trim($url);if($url===''||preg_match('#^(https?://|//|mailto:|tel:|sms:|javascript:|\#)#i',$url))return $url;
    $base=rtrim((string)($GLOBALS['config']['base_url']??''),'/');
    if($base!==''&&str_starts_with($url,$base.'/website/'))$url=substr($url,strlen($base.'/website/'));
    elseif(str_starts_with($url,'/website/'))$url=substr($url,9);
    elseif($base!==''&&($url===$base.'/website'||$url===$base.'/website/'))$url='';
    elseif($base!==''&&str_starts_with($url,$base.'/'))$url=substr($url,strlen($base)+1);
    $url=ltrim($url,'/');
    if(preg_match('#^checkout/(\d+)(?:/(.*))?$#i',$url,$match))return site_url('create-account.php?plan='.rawurlencode($match[1]));
    $path=parse_url($url,PHP_URL_PATH)?:'';$suffix=substr($url,strlen($path));
    $paths = menu_manager_paths();
    if(isset($paths[strtolower(trim($path,'/'))]))$url=$paths[strtolower(trim($path,'/'))].$suffix;
    return site_url($url);
}
function menu_manager_footer_groups(PDO $pdo,string $systemName='footer_menu'): array {
    $q=$pdo->prepare('SELECT menu_id FROM menus WHERE menu_name=? AND menu_active=1 LIMIT 1');$q->execute([$systemName]);$menuId=(int)$q->fetchColumn();if(!$menuId)return [];
    $rows=menu_manager_rows($pdo,$menuId);$children=[];foreach($rows as $row)if((string)$row['menu_display']!=='0')$children[(int)$row['master_id']][]=$row;
    $buildTree = function (int $parentId) use (&$buildTree, $children): array {
        $items = $children[$parentId] ?? [];
        foreach ($items as &$item) {
            $item['children'] = $buildTree((int)$item['menu_item_id']);
        }
        return $items;
    };
    return $buildTree(0);
}
function render_database_menu(PDO $pdo,string $systemName): string {
    $q=$pdo->prepare('SELECT * FROM menus WHERE menu_name=? AND menu_active=1 LIMIT 1');$q->execute([$systemName]);$menu=$q->fetch(PDO::FETCH_ASSOC);if(!$menu)return '';$rows=menu_manager_rows($pdo,(int)$menu['menu_id']);if(!$rows)return '';
    $groups=[];foreach($rows as $row)$groups[(int)$row['master_id']][]=$row;
    if ($menu['menu_name'] === 'login_form_buttons') {
        // Signup links are displayed together in the order shown in Menu Manager.
        $visibleIds = [];
        $collectVisible = function (int $parentId) use (&$collectVisible, &$visibleIds, $groups): void {
            foreach ($groups[$parentId] ?? [] as $row) {
                if ((string)$row['menu_display'] === '0') continue;
                $id = (int)$row['menu_item_id'];
                $visibleIds[$id] = true;
                $collectVisible($id);
            }
        };
        $collectVisible(0);
        $groups = [0 => array_filter($rows, static fn(array $row): bool => isset($visibleIds[(int)$row['menu_item_id']]))];
    }
    $safeAttr=static function(string $raw):string{$out='';if(preg_match_all('/([a-zA-Z_:][a-zA-Z0-9_:.-]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s]+)))?/',$raw,$matches,PREG_SET_ORDER)){foreach($matches as $m){$name=strtolower($m[1]);if(!in_array($name,['class','id','style','title'],true)&&!str_starts_with($name,'aria-')&&!str_starts_with($name,'data-'))continue;$value=(string)($m[2]??'');if($value===''&&isset($m[3]))$value=(string)$m[3];if($value===''&&isset($m[4]))$value=(string)$m[4];if(preg_match('/expression\s*\(|url\s*\(\s*["\']?\s*javascript:/i',$value))continue;$out.=' '.$name.'="'.htmlspecialchars($value,ENT_QUOTES,'UTF-8').'"';}}return $out;};
    $draw=function(int $parent)use(&$draw,$groups,$safeAttr):string{$out='';foreach($groups[$parent]??[] as $row){if((string)$row['menu_display']==='0')continue;$label=(string)$row['menu_name'];$url=menu_manager_public_url((string)$row['menu_link']);$target=(string)$row['menu_target']==='_blank'?'_blank':'_self';$rel=trim((string)$row['menu_rel']);if($target==='_blank'&&!preg_match('/\bnoopener\b/',$rel))$rel=trim($rel.' noopener');$meta=json_decode((string)($row['json_meta']??''),true);if(!is_array($meta))$meta=[];$liClass=trim((string)($row['menu_li_class']??''));$linkClass=trim((string)($row['menu_class']??''));$title=trim((string)($row['menu_title']??''));$linkAttr=$safeAttr((string)($meta['link_attr']??''));$liAttr=$safeAttr((string)($meta['li_attr']??''));$children=$draw((int)$row['menu_item_id']);$out.='<li'.($liClass!==''?' class="'.htmlspecialchars($liClass,ENT_QUOTES,'UTF-8').'"':'').($liAttr!==''?' '.$liAttr:'').'><a href="'.htmlspecialchars($url!==''?$url:'#',ENT_QUOTES,'UTF-8').'" target="'.$target.'"'.($rel!==''?' rel="'.htmlspecialchars($rel,ENT_QUOTES,'UTF-8').'"':'').($title!==''?' title="'.htmlspecialchars($title,ENT_QUOTES,'UTF-8').'"':'').($linkClass!==''?' class="'.htmlspecialchars($linkClass,ENT_QUOTES,'UTF-8').'"':'').($linkAttr!==''?' '.$linkAttr:'').'>'.htmlspecialchars($label,ENT_QUOTES,'UTF-8').'</a>'.($children!==''?'<ul>'.$children.'</ul>':'').'</li>'; }return $out;};
    $class=preg_replace('/[^A-Za-z0-9_ -]/','',trim((string)$menu['menu_div_class']));return '<nav class="database-menu" aria-label="'.htmlspecialchars((string)$menu['menu_title'],ENT_QUOTES,'UTF-8').'"><ul'.($class!==''?' class="'.htmlspecialchars($class,ENT_QUOTES,'UTF-8').'"':'').'>'.$draw(0).'</ul></nav>';
}
