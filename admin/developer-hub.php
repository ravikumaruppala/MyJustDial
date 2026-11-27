<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/auth.php';
$pageTitle = 'Developer Hub';
$activeMenu = 'developer-hub';
$pageClass = 'developer-hub-page';
$extraHead = <<<'HTML'
<style>
.developer-hub-page{background:#faf9f7;padding:28px 5.2% 44px}.dh-title{margin:0;color:#101820;font-size:24px}.dh-subtitle{margin:7px 0 20px;color:#596574;font-size:14px}.dh-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px}.dh-card{min-height:155px;position:relative;padding:19px 20px;background:#fff;border:1px solid #ded9d1;border-radius:12px;box-shadow:0 2px 4px #1723330a}.dh-card h2{margin:0 52px 6px 0;font-size:16px;color:#15191d}.dh-card p{max-width:270px;min-height:38px;margin:0 0 15px;color:#4d5865;font-size:13px;line-height:1.5}.dh-icon{position:absolute;right:17px;top:16px;width:44px;height:44px;display:grid;place-items:center;border:1px solid #c8e0d0;border-radius:13px;background:#edf7f0;color:#257044;font-size:18px}.dh-card:nth-child(3n+2) .dh-icon{background:#fff4df;border-color:#f3d6a1;color:#a86c00}.dh-card:nth-child(3n) .dh-icon{background:#edf4ff;border-color:#c8dcfb;color:#286bd6}.dh-action{display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border:1px solid #d1ccc4;border-radius:8px;background:#fff;color:#1c2733;font-size:13px;font-weight:600;text-decoration:none;cursor:pointer}.dh-action:hover{background:#f5f7fa}.dh-action-disabled{color:#838b94;cursor:not-allowed}.dh-notice{margin-top:16px;color:#718091;font-size:12px}@media(max-width:900px){.dh-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:600px){.developer-hub-page{padding:20px 14px}.dh-grid{grid-template-columns:1fr}}
</style>
HTML;
require __DIR__ . '/../includes/header.php';
$cards = [
    ['Manage API Keys','Activate API credentials so other apps can connect to your website.','fa-key','Manage API Keys',false],
    ['Manage Webhooks','Activate and edit webhook links that send website events to other apps.','fa-link','Manage Webhooks',false],
    ['301 Redirect Rules','Create and manage 301 redirect rules for web pages.','fa-random','Manage Redirects',false],
    ['Image Settings','Set the maximum dimensions for member image uploads.','fa-picture-o','Edit Image Sizes',false],
    ['Autosuggest Settings','Manage predictive keyword settings as visitors type in the search bar.','fa-search','Manage Autosuggest',false],
    ['Robots.txt File',"Customize or reset the website's Robots.txt file.",'fa-file-text-o','Edit Robots.txt',false],
    ['HTACCESS File',"Customize or reset the website's HTACCESS file.",'fa-terminal','Edit HTACCESS',false],
    ['MySQL Database',"Access and manage the website's MySQL database.",'fa-database','Open Database',true],
    ['cPanel Dashboard',"Access the website's cPanel dashboard and tools.",'fa-server','Open cPanel',false],
];
?>
<section class="dh-content">
    <h1 class="dh-title">Developer Hub</h1>
    <p class="dh-subtitle">Advanced tools for your website and integrations.</p>
    <div class="dh-grid">
        <?php foreach ($cards as [$title,$description,$icon,$action,$available]): ?>
        <article class="dh-card"><span class="dh-icon"><i class="fa <?=e($icon)?>" aria-hidden="true"></i></span><h2><?=e($title)?></h2><p><?=e($description)?></p>
            <?php if ($available): ?><a class="dh-action" href="http://localhost/phpmyadmin/" target="_blank" rel="noopener"><i class="fa fa-external-link"></i><?=e($action)?></a>
            <?php else: ?><button class="dh-action dh-action-disabled" type="button" disabled title="This tool is not available in the local project yet."><?=e($action)?></button><?php endif; ?>
        </article>
        <?php endforeach; ?>
    </div>
    <p class="dh-notice">Tools that are not connected to a local implementation are shown as unavailable.</p>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
