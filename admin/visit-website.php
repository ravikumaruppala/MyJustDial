<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/auth.php';
$_SESSION['admin_website_preview'] = true;
header('Location: ' . $config['base_url'] . '/website/index.php');
exit;
