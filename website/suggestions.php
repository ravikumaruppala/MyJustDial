<?php
require __DIR__ . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
$term = get_str('q');
if (mb_strlen($term) < 2) { echo json_encode(['members'=>[], 'categories'=>[]]); exit; }
$matches = search_members($pdo, ['keyword'=>$term], 1, 6);
$members = array_map(static function(array $m): array {
    return ['id'=>(int)$m['user_id'], 'name'=>member_name($m), 'company'=>trim((string)$m['company']), 'location'=>member_location_short($m), 'photo'=>(string)($m['profile_photo'] ?: $m['company_logo'])];
}, $matches['rows']);
$categories = [];
$categoryData = get_categories($pdo);
foreach ($categoryData['professions'] as $profession) {
    if (stripos((string)$profession['name'], $term) !== false) {
        $categories[] = ['id'=>(int)$profession['profession_id'], 'type'=>'profession', 'name'=>(string)$profession['name']];
        if (count($categories) >= 6) break;
    }
}
foreach ($categoryData['services'] as $service) {
    if (stripos((string)$service['name'], $term) !== false || stripos((string)$service['keywords'], $term) !== false) {
        $categories[] = ['id'=>(int)$service['service_id'], 'parent'=>(int)$service['master_id'], 'type'=>'service', 'name'=>(string)$service['name']];
        if (count($categories) >= 6) break;
    }
}
echo json_encode(['members'=>$members, 'categories'=>$categories], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
