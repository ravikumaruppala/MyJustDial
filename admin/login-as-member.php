<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/auth.php';
if (!hash_equals(csrfToken(), (string)($_GET['token'] ?? ''))) { http_response_code(419); exit('Invalid session token. Refresh Search Members and try again.'); }
$id = max(0, (int)($_GET['id'] ?? 0));
$q = $pdo->prepare('SELECT user_id, first_name, last_name, email FROM users_data WHERE user_id=? LIMIT 1');
$q->execute([$id]);
$member = $q->fetch(PDO::FETCH_ASSOC);
if (!$member) { http_response_code(404); exit('Member not found.'); }
$_SESSION['admin_website_preview'] = true;
$_SESSION['admin_impersonating'] = true;
$_SESSION['member_id'] = (int)$member['user_id'];
$_SESSION['member_name'] = trim($member['first_name'].' '.$member['last_name']) ?: $member['email'];
header('Location: ' . $config['base_url'] . '/website/member-dashboard.php');
exit;
