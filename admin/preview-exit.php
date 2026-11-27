<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/auth.php';
unset($_SESSION['admin_website_preview']);
redirect('/website/index.php');
