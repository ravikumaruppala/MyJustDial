<?php
/** Shared persistence for directory membership plans. */
function membership_plan_defaults(): array {
    return [
        'account_type'=>'paid','signup_form'=>'checkout_paid_form','lead_price'=>0,'conversion_widget'=>'','signup_disabled'=>false,'signup_email'=>'','signup_email_copy'=>true,'signup_status'=>'2','signup_sidebar'=>'No Sidebar','signup_sidebar_position'=>'Left Slim','signup_redirect'=>'/account/home','login_redirect'=>'/account/home','signup_category'=>'0','signup_listing_type'=>'0','checkout_id'=>'','display_credits'=>false,'reward_credits_signup'=>0,'reward_referral_only'=>false,'reward_plan_change'=>0,'referral_enabled'=>false,'referral_credit'=>0,'upgrade_email'=>'','upgrade_email_copy'=>true,'upgrade_status'=>'same','allow_upgrade'=>true,'upgrade_plan_ids'=>[],'upgrade_page_header'=>'','upgrade_description'=>'',
        'profile_order'=>['hide','hide','hide','hide','hide','hide'],'profile_website'=>true,'profile_social'=>true,'profile_phone'=>true,'profile_address'=>true,'profile_specialties'=>true,'profile_click_call'=>false,'profile_breadcrumbs'=>true,'profile_messages'=>true,'profile_reviews'=>true,'profile_review_approval'=>false,'profile_hide_review_stars'=>false,'profile_accept_reviews'=>true,'profile_reply_reviews'=>false,'profile_review_images'=>false,'profile_sidebar'=>'No Sidebar','profile_banner_position'=>'Below Profile Photo','profile_hide_header'=>false,'profile_hide_footer'=>false,'profile_private_chat_receive'=>false,'profile_private_chat_send'=>false,'profile_banner_ads'=>false,'profile_badge'=>'','search_badge'=>'','dashboard_badge_image'=>'',
        'dashboard_contact'=>true,'dashboard_contact_form'=>'','dashboard_additional'=>true,'dashboard_additional_form'=>'','dashboard_about'=>true,'dashboard_about_form'=>'','dashboard_photo'=>true,'dashboard_logo'=>true,'dashboard_cover'=>false,'dashboard_checklist'=>true,'dashboard_progress'=>true,'dashboard_publish'=>false,'dashboard_manage'=>true,'dashboard_account'=>true,'dashboard_badge'=>true,'dashboard_qr'=>true,'dashboard_transactions'=>false,'dashboard_billing'=>true,'dashboard_manage_leads'=>false,'dashboard_ads'=>false,'dashboard_statistics'=>'disabled','dashboard_social_login'=>false,'dashboard_post_feed'=>false,'dashboard_stock_libraries'=>['Pexel','Pixabay','Giphy','Unsplash'],'dashboard_toolkit'=>false,'dashboard_verify_listing'=>false,'dashboard_menu'=>'','dashboard_header_widget'=>'','dashboard_footer_widget'=>'',
        'searchable'=>true,'visitor_search'=>true,'members_only_access'=>'public','search_noindex'=>false,'search_nofollow'=>false,'search_priority'=>100,'category_limit'=>10,'search_slug'=>'','location_types'=>['Country','State','County','City','Zip'],'location_limit'=>1,'highlight_enabled'=>false,'highlight_border_color'=>'#88d2b6','highlight_text_color'=>'#547c9d','highlight_border_width'=>4,'highlight_border_radius'=>0,'highlight_text'=>'Featured','highlight_font_size'=>16,'highlight_position'=>'Across Photo','hidden_members'=>[],
        'post_all'=>false,'can_view_all'=>false,'bookmark_favorites'=>true,'member_specialties'=>false,'sub_accounts'=>false,'hide_parent_account'=>false,'show_subaccounts_tab'=>false,'sub_account_limit'=>0,'post_permissions'=>[],
        'benefit_rows'=>[],
    ];
}

function ensure_membership_plan_tables(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS membership_plan_settings (
      subscription_id INT NOT NULL PRIMARY KEY,
      plan_key VARCHAR(80) NOT NULL,
      description TEXT NOT NULL,
      features_json LONGTEXT NOT NULL,
      settings_json LONGTEXT NOT NULL,
      is_active TINYINT(1) NOT NULL DEFAULT 1,
      updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      UNIQUE KEY uq_membership_plan_key (plan_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function membership_plan_rows(PDO $pdo, bool $activeOnly = false): array {
    ensure_membership_plan_tables($pdo);
    $sql = 'SELECT p.subscription_id,p.subscription_name,p.monthly_amount,p.yearly_amount,p.lead_price,p.subscription_type,p.searchable,p.search_priority,p.sub_active,s.plan_key,s.description,s.features_json,s.settings_json,s.is_active,s.updated_at FROM subscription_types p LEFT JOIN membership_plan_settings s ON s.subscription_id=p.subscription_id';
    if ($activeOnly) $sql .= ' WHERE COALESCE(s.is_active,p.sub_active,1)=1';
    $sql .= ' ORDER BY COALESCE(JSON_UNQUOTE(JSON_EXTRACT(s.settings_json, "$.sort_order")), p.subscription_id), p.subscription_id';
    $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
        $row['subscription_id']=(int)$row['subscription_id'];
        $row['monthly_amount']=(float)($row['monthly_amount']??0); $row['yearly_amount']=(float)($row['yearly_amount']??0);
        $row['plan_key'] = (string)($row['plan_key'] ?: [1=>'free',2=>'silver',3=>'gold'][$row['subscription_id']] ?? ('plan-'.$row['subscription_id']));
        $row['features'] = json_decode((string)($row['features_json']??'[]'), true) ?: [];
        $row['settings'] = array_replace(membership_plan_defaults(), json_decode((string)($row['settings_json']??'{}'), true) ?: []);
        if (empty($row['settings_json']) || !array_key_exists('account_type',json_decode((string)$row['settings_json'],true)?:[])) $row['settings']['account_type']=$row['subscription_id']===1?'free':'paid';
        $row['description'] = (string)($row['description']??'');
        $row['active'] = (int)($row['is_active'] ?? $row['sub_active'] ?? 1) === 1;
    }
    unset($row);
    return $rows;
}

function membership_settings_for(PDO $pdo, int $subscriptionId): array {
    $defaults=membership_plan_defaults();
    if ($subscriptionId<1 || !tableExists($pdo,'membership_plan_settings')) return $defaults;
    $q=$pdo->prepare('SELECT settings_json FROM membership_plan_settings WHERE subscription_id=? AND is_active=1 LIMIT 1'); $q->execute([$subscriptionId]);
    return array_replace($defaults,json_decode((string)($q->fetchColumn()?:''),true)?:[]);
}

function membership_redirect_url(string $path): string {
    $path=trim($path);
    if ($path==='' || $path==='/account/home' || !preg_match('#^/?[a-zA-Z0-9/_-]+(?:\?[a-zA-Z0-9_=&%-]*)?$#',$path)) return site_url('member-dashboard.php');
    return site_url(ltrim($path,'/'));
}

function membership_plan_seed_from_config(PDO $pdo, array $plans): void {
    ensure_membership_plan_tables($pdo);
    $find=$pdo->prepare('SELECT 1 FROM membership_plan_settings WHERE subscription_id=?');
    $save=$pdo->prepare('INSERT INTO membership_plan_settings(subscription_id,plan_key,description,features_json,settings_json,is_active) VALUES(?,?,?,?,?,1)');
    foreach ($plans as $key=>$plan) {
        $id=(int)($plan['subscription_id']??0); if ($id<1) continue;
        $find->execute([$id]); if ($find->fetchColumn()) continue;
        $pdo->prepare('UPDATE subscription_types SET subscription_name=?,monthly_amount=?,yearly_amount=? WHERE subscription_id=?')->execute([(string)$plan['name'],(float)$plan['monthly'],(float)$plan['yearly'],$id]);
        $settings=membership_plan_defaults();
        if ($key==='free') { $settings['signup_form']='checkout_free_form'; $settings['search_priority']=1; $settings['category_limit']=10; }
        $features=array_values($plan['features']??[]);
        $save->execute([$id,$key,(string)($plan['description']??''),json_encode($features,JSON_UNESCAPED_UNICODE),json_encode($settings,JSON_UNESCAPED_UNICODE)]);
    }
}

/** Insert into the legacy directory schema, filling required fields that the old schema has no defaults for. */
function insert_legacy_subscription(PDO $pdo, string $name, float $monthly, float $yearly): int {
    $columns=$pdo->query('SHOW COLUMNS FROM subscription_types')->fetchAll(PDO::FETCH_ASSOC);
    $values=[]; $nextId=(int)$pdo->query('SELECT COALESCE(MAX(subscription_id),0)+1 FROM subscription_types')->fetchColumn();
    foreach ($columns as $column) {
        $field=$column['Field']; if ($column['Extra']==='auto_increment') continue;
        if ($field==='subscription_id') { $values[$field]=$nextId; continue; }
        if ($column['Default']!==null || $column['Null']==='YES') continue;
        $type=strtolower((string)$column['Type']);
        $values[$field]=str_contains($type,'int')||str_contains($type,'decimal')||str_contains($type,'float')?0:'';
    }
    $values=array_replace($values,['subscription_name'=>$name,'subscription_type'=>'member','profile_type'=>'member','monthly_amount'=>$monthly,'yearly_amount'=>$yearly,'sub_active'=>1,'searchable'=>1,'profile_photo'=>1,'show_phone'=>1,'search_priority'=>50,'payment_default'=>'monthly','service_limit'=>'0','location_limit'=>'1','menu_name'=>$name,'profile_layout'=>'default','data_settings'=>'','data_settings_read'=>'','about_form'=>'','listing_details_form'=>'','contact_details_form'=>'','category_badge'=>'','profile_badge'=>'','subscription_filename'=>'','signup_promotion_widget'=>'','upgradable_membership'=>'','location_settings'=>'City']);
    $names=array_keys($values); $sql='INSERT INTO subscription_types (`'.implode('`,`',$names).'`) VALUES ('.implode(',',array_fill(0,count($names),'?')).')';
    $q=$pdo->prepare($sql); $q->execute(array_values($values)); return $nextId;
}
