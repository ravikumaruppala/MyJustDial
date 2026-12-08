<?php
/**
 * Data layer - every database read the public pages need lives here.
 * Pages never contain SQL; they call these functions and print the result.
 * All queries use prepared statements. LIMIT/OFFSET values are cast to int first.
 */

/* ------------------------------------------------------------------ members */

/** WHERE fragment that limits users_data to public directory listings. */
function member_listing_condition(): string {
    // Active accounts that have a category or a business name (plain "general user" accounts are not listed).
    global $pdo;
    $condition = "u.active = :active AND (u.profession_id > 0 OR u.company <> '')";
    if (isset($pdo) && tableExists($pdo, 'membership_plan_settings')) {
        $anonymous = empty($_SESSION['member_id']);
        $condition .= " AND NOT EXISTS (SELECT 1 FROM membership_plan_settings mps WHERE mps.subscription_id=u.subscription_id AND mps.is_active=1 AND (JSON_UNQUOTE(JSON_EXTRACT(mps.settings_json, '$.searchable'))='false' OR JSON_UNQUOTE(JSON_EXTRACT(mps.settings_json, '$.members_only_access'))='hidden'";
        if ($anonymous) $condition .= " OR JSON_UNQUOTE(JSON_EXTRACT(mps.settings_json, '$.visitor_search'))='false' OR JSON_UNQUOTE(JSON_EXTRACT(mps.settings_json, '$.members_only_access'))='members'";
        $condition .= '))';
    }
    return $condition;
}

/** Full display name of a member row. */
function member_name(array $m): string {
    $name = trim($m['first_name'] . ' ' . $m['last_name']);
    return $name !== '' ? $name : 'Member';
}

/** "Los Angeles, CA" - short location used on cards. */
function member_location_short(array $m): string {
    return implode(', ', array_filter([trim((string)$m['city']), trim((string)$m['state_code'])], 'strlen'));
}

/** "Los Angeles, California, 90012, United States Of America" - long location used in results. */
function member_location_long(array $m): string {
    return implode(', ', array_filter([
        trim((string)$m['city']), trim((string)$m['state_ln']), trim((string)$m['zip_code']), trim((string)$m['country_ln']),
    ], 'strlen'));
}

/**
 * Search the member directory.
 * $f keys: keyword, location, category (profession_id), sub (service_id), sort.
 * Returns ['rows' => [...], 'total' => int].
 */
function search_members(PDO $pdo, array $f, int $page, int $perPage): array {
    global $site;
    $where  = [member_listing_condition()];
    $params = [':active' => (int)$site['member_active']];

    if (($f['keyword'] ?? '') !== '') {
        $where[] = "(u.first_name LIKE :k1 OR u.last_name LIKE :k2 OR u.company LIKE :k3 OR u.about_me LIKE :k4 OR CONCAT(u.first_name, ' ', u.last_name) LIKE :k5 OR EXISTS (SELECT 1 FROM list_professions cp WHERE cp.profession_id=u.profession_id AND (cp.name LIKE :k6 OR cp.keywords LIKE :k7 OR cp.filename LIKE :k8)) OR EXISTS (SELECT 1 FROM rel_services cr JOIN list_services cs ON cs.service_id=cr.service_id WHERE cr.user_id=u.user_id AND (cs.name LIKE :k9 OR cs.keywords LIKE :k10 OR cs.filename LIKE :k11)))";
        foreach (['k1', 'k2', 'k3', 'k4', 'k5', 'k6', 'k7', 'k8', 'k9', 'k10', 'k11'] as $key) { $params[':' . $key] = '%' . $f['keyword'] . '%'; }
    }
    if (($f['location'] ?? '') !== '') {
        $where[] = '(u.city LIKE :l1 OR u.zip_code LIKE :l2 OR u.state_ln LIKE :l3 OR u.state_code LIKE :l4 OR u.country_ln LIKE :l5)';
        foreach (['l1', 'l2', 'l3', 'l4', 'l5'] as $key) { $params[':' . $key] = '%' . $f['location'] . '%'; }
    }
    if ((int)($f['category'] ?? 0) > 0) {
        $where[] = 'u.profession_id = :cat';
        $params[':cat'] = (int)$f['category'];
    }
    if ((int)($f['plan_id'] ?? 0) > 0) {
        $where[] = 'u.subscription_id = :plan_id';
        $params[':plan_id'] = (int)$f['plan_id'];
    }
    if (!empty($_SESSION['member_id'])) {
        $viewer=member_account_data();$selectedPlans=array_values(array_filter(array_map('intval',(array)($viewer['plan_settings']['hidden_members']??[])),static fn($id)=>$id>0));
        if($selectedPlans){
            $availablePlans=membership_plan_rows($pdo,true);$enabledPlans=[];foreach($availablePlans as $planRow)if((int)$planRow['subscription_id']!==(int)$viewer['subscription_id'])$enabledPlans[]=(int)$planRow['subscription_id'];
            if(count(array_intersect($selectedPlans,$enabledPlans))<count($enabledPlans)){$marks=[];foreach($selectedPlans as $idx=>$planId){$marker=':hidden_plan_'.$idx;$marks[]=$marker;$params[$marker]=$planId;}$where[]='u.subscription_id IN ('.implode(',',$marks).')';}
        }
    }
    $where[] = "NOT EXISTS (SELECT 1 FROM membership_plan_settings hide_parent_plan WHERE hide_parent_plan.subscription_id=u.subscription_id AND hide_parent_plan.is_active=1 AND JSON_UNQUOTE(JSON_EXTRACT(hide_parent_plan.settings_json,'$.hide_parent_account'))='true' AND EXISTS (SELECT 1 FROM users_data sub_member WHERE sub_member.parent_id=u.user_id AND sub_member.active=:child_active))";
    $params[':child_active']=(int)$site['member_active'];
    if ((int)($f['sub'] ?? 0) > 0 && tableExists($pdo, 'rel_services')) {
        $where[] = 'EXISTS (SELECT 1 FROM rel_services r JOIN list_services s ON s.service_id=r.service_id WHERE r.user_id = u.user_id AND (r.service_id = :sub OR s.master_id = :sub_child))';
        $params[':sub'] = (int)$f['sub'];
        $params[':sub_child'] = (int)$f['sub'];
    }
    if ((int)($f['subsub'] ?? 0) > 0 && tableExists($pdo, 'rel_services')) {
        $where[] = 'EXISTS (SELECT 1 FROM rel_services r WHERE r.user_id = u.user_id AND r.service_id = :subsub)';
        $params[':subsub'] = (int)$f['subsub'];
    }

    // Sort options are whitelisted - the value from the URL is never placed in SQL directly.
    $orders = [
        'name'    => 'u.first_name ASC, u.last_name ASC',
        'name_desc' => 'u.first_name DESC, u.last_name DESC',
        'newest'  => 'u.signup_date DESC, u.user_id DESC',
        'oldest'  => 'u.signup_date ASC, u.user_id ASC',
    ];
    $orderBy = $orders[$f['sort'] ?? ''] ?? 'u.featured DESC, u.user_id ASC';
    if (tableExists($pdo, 'membership_plan_settings')) {
        $planPriority = "(SELECT COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(mps.settings_json, '$.search_priority')) AS SIGNED),0) FROM membership_plan_settings mps WHERE mps.subscription_id=u.subscription_id AND mps.is_active=1 LIMIT 1)";
        // A lower configured priority number is ranked first (0 is highest).
        $orderBy = $planPriority . ' ASC, ' . $orderBy;
    }
    $whereSql = implode(' AND ', $where);

    $count = $pdo->prepare("SELECT COUNT(*) FROM users_data u WHERE $whereSql");
    $count->execute($params);
    $total = (int)$count->fetchColumn();

    $limit  = max(1, $perPage);
    $offset = max(0, ($page - 1) * $limit);
    $photoSelect = tableExists($pdo, 'users_photo') ? ", (SELECT up.file FROM users_photo up WHERE up.user_id=u.user_id AND up.type='photo' ORDER BY up.photo_id DESC LIMIT 1) AS profile_photo, (SELECT ul.file FROM users_photo ul WHERE ul.user_id=u.user_id AND ul.type='logo' ORDER BY ul.photo_id DESC LIMIT 1) AS company_logo" : ", '' AS profile_photo, '' AS company_logo";
    if (tableExists($pdo, 'users_meta')) {
        $photoSelect = str_replace("(SELECT up.file FROM users_photo up WHERE up.user_id=u.user_id AND up.type='photo' ORDER BY up.photo_id DESC LIMIT 1)", "COALESCE((SELECT up.file FROM users_photo up WHERE up.user_id=u.user_id AND up.type='photo' ORDER BY up.photo_id DESC LIMIT 1), (SELECT pm.value FROM users_meta pm WHERE pm.`database`='users_data' AND pm.database_id=u.user_id AND pm.`key`='profile_photo' ORDER BY pm.meta_id DESC LIMIT 1))", $photoSelect);
        $photoSelect = str_replace("(SELECT ul.file FROM users_photo ul WHERE ul.user_id=u.user_id AND ul.type='logo' ORDER BY ul.photo_id DESC LIMIT 1)", "COALESCE((SELECT ul.file FROM users_photo ul WHERE ul.user_id=u.user_id AND ul.type='logo' ORDER BY ul.photo_id DESC LIMIT 1), (SELECT lm.value FROM users_meta lm WHERE lm.`database`='users_data' AND lm.database_id=u.user_id AND lm.`key`='company_logo' ORDER BY lm.meta_id DESC LIMIT 1))", $photoSelect);
    }
    $stmt = $pdo->prepare("SELECT u.*, cp.name AS category_name, (SELECT GROUP_CONCAT(DISTINCT cs2.name ORDER BY cs2.sort_order SEPARATOR ', ') FROM rel_services cr2 JOIN list_services cs2 ON cs2.service_id=cr2.service_id WHERE cr2.user_id=u.user_id) AS service_names $photoSelect FROM users_data u LEFT JOIN list_professions cp ON cp.profession_id=u.profession_id WHERE $whereSql ORDER BY $orderBy LIMIT $limit OFFSET $offset");
    $stmt->execute($params);
    return ['rows' => $stmt->fetchAll(), 'total' => $total];
}

/** Newest listed members for the home page cards. */
function newest_members(PDO $pdo, int $limit): array {
    global $site;
    $limit = max(1, $limit);
    $stmt = $pdo->prepare('SELECT u.* FROM users_data u WHERE ' . member_listing_condition() . " ORDER BY u.signup_date DESC, u.user_id ASC LIMIT $limit");
    $stmt->execute([':active' => (int)$site['member_active']]);
    return $stmt->fetchAll();
}

/** Featured members (falls back to the newest ones when none is marked featured). */
function featured_members(PDO $pdo, int $limit): array {
    global $site;
    $limit = max(1, $limit);
    $stmt = $pdo->prepare('SELECT u.* FROM users_data u WHERE ' . member_listing_condition() . " ORDER BY u.featured DESC, u.user_id ASC LIMIT $limit");
    $stmt->execute([':active' => (int)$site['member_active']]);
    return $stmt->fetchAll();
}

/** One public listing by id, or null. */
function get_member(PDO $pdo, int $id): ?array {
    global $site;
    $stmt = $pdo->prepare('SELECT u.* FROM users_data u WHERE ' . member_listing_condition() . ' AND u.user_id = :id LIMIT 1');
    $stmt->execute([':active' => (int)$site['member_active'], ':id' => $id]);
    $row = $stmt->fetch();
    if (!$row) return null;
    $planSettings=membership_settings_for($pdo,(int)$row['subscription_id']);
    $access = (string)($planSettings['members_only_access'] ?? 'public');
    if (empty($planSettings['searchable']) || $access === 'hidden' || (empty($_SESSION['member_id']) && (empty($planSettings['visitor_search']) || $access === 'members'))) return null;
    $row['plan_settings']=$planSettings;
    $row['profile_photo'] = '';
    $row['company_logo'] = '';
    $row['cover_photo'] = '';
    if (tableExists($pdo, 'users_photo')) {
        $photo = $pdo->prepare("SELECT type,file FROM users_photo WHERE user_id=? AND type IN ('photo','logo','cover_photo') ORDER BY photo_id DESC");
        $photo->execute([$id]);
        foreach ($photo->fetchAll(PDO::FETCH_ASSOC) as $image) { $key=$image['type']==='logo'?'company_logo':($image['type']==='cover_photo'?'cover_photo':'profile_photo'); if ($row[$key]==='') $row[$key]=(string)$image['file']; }
    }
    if (tableExists($pdo, 'users_meta')) {
        $meta = $pdo->prepare("SELECT `key`,`value` FROM users_meta WHERE `database`='users_data' AND database_id=? AND `key` IN ('profile_photo','company_logo','cover_photo') ORDER BY meta_id DESC");
        $meta->execute([$id]);
        foreach ($meta->fetchAll(PDO::FETCH_ASSOC) as $image) { $key = $image['key'] === 'company_logo' ? 'company_logo' : ($image['key']==='cover_photo'?'cover_photo':'profile_photo'); if ($row[$key] === '') $row[$key] = (string)$image['value']; }
    }
    if ($row['profile_photo'] === '' && tableExists($pdo, 'users_meta')) {
        $meta = $pdo->prepare("SELECT `value` FROM users_meta WHERE `database`='users_data' AND database_id=? AND `key`='profile_photo' ORDER BY meta_id DESC LIMIT 1");
        $meta->execute([$id]);
        $row['profile_photo'] = (string)($meta->fetchColumn() ?: '');
    }
    return $row;
}

/** Top categories with their sub categories: ['professions' => [...], 'services' => [...]]. */
function get_categories(PDO $pdo): array {
    $out = ['professions' => [], 'services' => []];
    if (tableExists($pdo, 'list_professions')) {
        $out['professions'] = $pdo->query('SELECT profession_id, name FROM list_professions ORDER BY sort_order, name')->fetchAll();
    }
    if (tableExists($pdo, 'list_services')) {
        $out['services'] = $pdo->query('SELECT service_id, name, profession_id, master_id, keywords, filename FROM list_services ORDER BY sort_order, name')->fetchAll();
    }
    return $out;
}

/* --------------------------------------------------------------------- blog */

/** Published blog articles. $f keys: keyword, category. Returns ['rows' => [...], 'total' => int]. */
function search_posts(PDO $pdo, array $f, int $page, int $perPage): array {
    if (!tableExists($pdo, 'data_posts')) { return ['rows' => [], 'total' => 0]; }
    $where  = ["p.post_status = 1", "p.post_title <> ''"];
    $params = [];
    if (empty($_SESSION['member_id']) && tableExists($pdo, 'membership_plan_settings')) {
        $where[] = "NOT EXISTS (SELECT 1 FROM users_data post_owner JOIN membership_plan_settings post_plan ON post_plan.subscription_id=post_owner.subscription_id AND post_plan.is_active=1 WHERE post_owner.user_id=p.user_id AND JSON_UNQUOTE(JSON_EXTRACT(post_plan.settings_json,CONCAT('$.post_permissions.',p.data_id,'.visibility')))='members')";
    }
    if (($f['keyword'] ?? '') !== '') {
        $where[] = '(p.post_title LIKE :k1 OR p.post_caption LIKE :k2 OR p.post_content LIKE :k3 OR p.post_tags LIKE :k4)';
        foreach (['k1', 'k2', 'k3', 'k4'] as $key) { $params[':' . $key] = '%' . $f['keyword'] . '%'; }
    }
    if (($f['category'] ?? '') !== '') {
        $where[] = 'p.post_category = :cat';
        $params[':cat'] = $f['category'];
    }
    $whereSql = implode(' AND ', $where);
    $count = $pdo->prepare("SELECT COUNT(*) FROM data_posts p WHERE $whereSql");
    $count->execute($params);
    $total = (int)$count->fetchColumn();

    $limit  = max(1, $perPage);
    $offset = max(0, ($page - 1) * $limit);
    $stmt = $pdo->prepare("SELECT p.* FROM data_posts p WHERE $whereSql ORDER BY p.post_id DESC LIMIT $limit OFFSET $offset");
    $stmt->execute($params);
    return ['rows' => $stmt->fetchAll(), 'total' => $total];
}

/** One published article by id, or null. */
function get_post(PDO $pdo, int $id): ?array {
    if (!tableExists($pdo, 'data_posts')) { return null; }
    $visibility = '';
    if (empty($_SESSION['member_id']) && tableExists($pdo, 'membership_plan_settings')) {
        $visibility = " AND NOT EXISTS (SELECT 1 FROM users_data post_owner JOIN membership_plan_settings post_plan ON post_plan.subscription_id=post_owner.subscription_id AND post_plan.is_active=1 WHERE post_owner.user_id=p.user_id AND JSON_UNQUOTE(JSON_EXTRACT(post_plan.settings_json,CONCAT('$.post_permissions.',p.data_id,'.visibility')))='members')";
    }
    $stmt = $pdo->prepare("SELECT p.* FROM data_posts p WHERE p.post_status = 1 AND p.post_id = :id" . $visibility . " LIMIT 1");
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Distinct categories used by published articles (for the blog category drop-down). */
function blog_categories(PDO $pdo): array {
    if (!tableExists($pdo, 'data_posts')) { return []; }
    return $pdo->query("SELECT DISTINCT post_category FROM data_posts WHERE post_status = 1 AND post_title <> '' AND post_category <> '' ORDER BY post_category")->fetchAll(PDO::FETCH_COLUMN);
}

/** Human date for an article: uses post_date, falls back to post_live_date (YYYYMMDDHHMMSS). */
function post_date_label(array $p): string {
    $time = strtotime((string)$p['post_date']);
    if (!$time && preg_match('/^\d{8}/', (string)$p['post_live_date'])) {
        $time = strtotime(substr($p['post_live_date'], 0, 8));
    }
    return $time ? date('M j, Y', $time) : '';
}
