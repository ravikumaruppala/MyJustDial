<?php
require __DIR__ . '/includes/bootstrap.php';
$member = require_member_account();
$planSettings=$member['plan_settings'];
$showDashboardManage = !empty($planSettings['dashboard_manage']) && (
    !empty($planSettings['dashboard_contact']) ||
    !empty($planSettings['dashboard_photo']) || !empty($planSettings['dashboard_logo']) || !empty($planSettings['dashboard_cover']) ||
    !empty($planSettings['dashboard_additional']) || !empty($planSettings['dashboard_about'])
);
$required = ['first_name','last_name','email','phone_number','company','city','about_me'];
$completed = 0;
foreach ($required as $field) if (trim(strip_tags((string)($member[$field] ?? ''))) !== '') $completed++;
$completion = (int)round(($completed / count($required)) * 100);
$joinedDate = DateTime::createFromFormat('YmdHis', (string)$member['signup_date']);
$joinDateLabel = $joinedDate ? $joinedDate->format('d/m/Y') : '';
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
$publicListingUrl = $scheme . ($_SERVER['HTTP_HOST'] ?? 'localhost') . site_url('search.php?listing='.(int)$member['user_id']);
$qrImageUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=190x190&data=' . rawurlencode($publicListingUrl);
$dashboardBadge = trim((string)($planSettings['dashboard_badge_image'] ?? ''));
$badgeImageUrl = $dashboardBadge === ''
    ? asset_url('images/member-badge.svg')
    : (preg_match('#^https?://#i', $dashboardBadge)
        ? $dashboardBadge
        : site_url(ltrim($dashboardBadge, '/')));
$dashboardWidget = static function(string $setting) use ($pdo, $planSettings): string {
    $id=(int)($planSettings[$setting]??0); if($id<1||!tableExists($pdo,'data_widgets'))return '';
    $q=$pdo->prepare('SELECT widget_name FROM data_widgets WHERE widget_id=? LIMIT 1');$q->execute([$id]);$name=(string)$q->fetchColumn();
    return $name!==''?render_database_widget($pdo,$name):'';
};
$headerWidget=$dashboardWidget('dashboard_header_widget');
$footerWidget=$dashboardWidget('dashboard_footer_widget');
$recentTransactions=[];
if(!empty($planSettings['dashboard_transactions'])&&tableExists($pdo,'membership_payment_orders')){$q=$pdo->prepare("SELECT amount,currency,status,paid_at,created_at FROM membership_payment_orders WHERE user_id=? ORDER BY membership_payment_id DESC LIMIT 5");$q->execute([(int)$member['user_id']]);$recentTransactions=$q->fetchAll(PDO::FETCH_ASSOC);}
$favoriteFeed=[];
if(!empty($planSettings['dashboard_post_feed'])&&tableExists($pdo,'users_favorite')&&tableExists($pdo,'data_posts')){$q=$pdo->prepare("SELECT p.post_id,p.post_title,p.post_caption FROM users_favorite f JOIN data_posts p ON p.post_id=f.postId WHERE f.userId=? AND f.checked=1 AND p.post_status=1 ORDER BY p.post_id DESC LIMIT 8");$q->execute([(int)$member['user_id']]);$favoriteFeed=$q->fetchAll(PDO::FETCH_ASSOC);}
$dashboardStats=[];
if(($planSettings['dashboard_statistics']??'disabled')!=='disabled'){
    $dashboardStats['published_posts']=0;$dashboardStats['reviews']=0;
    if(tableExists($pdo,'data_posts')){$q=$pdo->prepare('SELECT COUNT(*) FROM data_posts WHERE user_id=? AND post_status=1');$q->execute([(int)$member['user_id']]);$dashboardStats['published_posts']=(int)$q->fetchColumn();}
    if(tableExists($pdo,'users_reviews')){$q=$pdo->prepare('SELECT COUNT(*) FROM users_reviews WHERE user_id=? AND review_status=1');$q->execute([(int)$member['user_id']]);$dashboardStats['reviews']=(int)$q->fetchColumn();}
}
$dashboardAds='';
if(!empty($planSettings['dashboard_ads'])&&tableExists($pdo,'data_widgets')){foreach($pdo->query("SELECT widget_name FROM data_widgets WHERE LOWER(widget_name) LIKE '%banner%' ORDER BY widget_id DESC")->fetchAll(PDO::FETCH_COLUMN) as $adWidget)$dashboardAds.=render_database_widget($pdo,(string)$adWidget);}
render_header(['title'=>'My Dashboard','member_portal'=>true,'member_section'=>'dashboard']);
?>
<section class="member-dashboard-page">
  <div class="member-dashboard-title"><h1><i class="fa fa-home"></i> My Dashboard</h1></div>
  <?php if($headerWidget!==''): ?><div class="member-dashboard-custom-header"><?=$headerWidget?></div><?php endif; ?>
  <?php if($dashboardAds!==''): ?><aside class="member-dashboard-ads" aria-label="Sponsored content"><?=$dashboardAds?></aside><?php endif; ?>
  <?php if(!empty($planSettings['dashboard_checklist'])||!empty($planSettings['dashboard_progress'])):?><div class="member-completion"><?php if(!empty($planSettings['dashboard_checklist'])):?><p>Your listing is <?= $completion ?>% Complete</p><?php endif?><?php if(!empty($planSettings['dashboard_progress'])):?><div class="member-progress"><span style="width:<?= $completion ?>%"></span></div><?php endif?></div><?php endif?>
  <div class="member-dashboard-grid">
    <?php if ($showDashboardManage): ?><section class="member-dash-card">
      <h2><i class="fa fa-user"></i> Manage Listing</h2>
      <?php if(!empty($planSettings['dashboard_contact'])):?><a href="<?= e(site_url('contact-details.php')) ?>">Contact Details</a><?php endif?>
      <?php if(!empty($planSettings['dashboard_photo'])||!empty($planSettings['dashboard_logo'])||!empty($planSettings['dashboard_cover'])):?><a href="<?= e(site_url('profile-photo.php')) ?>">Profile Photos</a><?php endif?>
      <?php if(!empty($planSettings['dashboard_additional'])):?><a href="<?= e(site_url('listing-details.php')) ?>">Additional Details</a><?php endif?>
      <?php if(!empty($planSettings['dashboard_about'])):?><a href="<?= e(site_url('about-member.php')) ?>">About Me</a><?php endif?>
      <?php if(!empty($planSettings['dashboard_publish'])):?><a href="<?=e(site_url('member-posts.php'))?>">Publish Content</a><?php endif?>
    </section><?php endif; ?>
    <?php if(!empty($planSettings['dashboard_account'])): ?><section class="member-dash-card" id="account-details">
      <h2><i class="fa fa-cog"></i> Account Details</h2>
      <p class="member-plan"><?= e($member['plan_name']) ?></p>
      <p><i class="fa fa-check-circle"></i> Status: <?= (int)$member['active'] === (int)$site['member_active'] ? 'Active' : 'Inactive' ?></p>
      <p><i class="fa fa-calendar"></i> Join Date: <?= e($joinDateLabel) ?></p>
      <?php if(!empty($planSettings['dashboard_billing'])):?><a class="member-account-link" href="<?= e(site_url('member-billing.php')) ?>">Billing Information</a><?php endif?>
      <a class="member-account-link" href="<?= e(site_url('member-change-password.php')) ?>">Change Password</a>
      <a class="member-account-link" href="<?= e(site_url('logout.php')) ?>">Logout</a>
    </section><?php endif; ?>
    <?php if(!empty($planSettings['dashboard_qr'])):?><section class="member-dash-card member-qr-card">
      <h2><i class="fa fa-qrcode"></i> Free QR Code Image</h2>
      <p>Links To Your listing</p>
      <a class="member-qr-link" href="<?= e($publicListingUrl) ?>" target="_blank" rel="noopener"><img src="<?= e($qrImageUrl) ?>" alt="QR code linking to your public listing"></a>
      <small>Use the QR code image to attract people directly to your listing.</small>
    </section><?php endif?>
    <?php if(!empty($planSettings['dashboard_badge'])):?><section class="member-dash-card member-badge-card">
      <h2>Attract More Clients<br>Add This To Your Website</h2>
      <p>Increases Trust &amp; Credibility</p>
      <img class="member-badge-image" src="<?= e($badgeImageUrl) ?>" alt="Member badge">
    </section><?php endif?>
    <?php if(!empty($planSettings['dashboard_transactions'])):?><section class="member-dash-card"><h2><i class="fa fa-credit-card"></i> Recent Transactions</h2><?php if($recentTransactions): ?><ul><?php foreach($recentTransactions as $transaction): ?><li><?=e(strtoupper((string)$transaction['status']))?> · <?=e((string)$transaction['currency'])?> <?=number_format((int)$transaction['amount']/100,2)?><?php if($transaction['paid_at']): ?> · <?=e((string)$transaction['paid_at'])?><?php endif; ?></li><?php endforeach; ?></ul><?php else: ?><p>No transactions yet.</p><?php endif; ?></section><?php endif; ?>
    <?php if(!empty($planSettings['dashboard_post_feed'])):?><section class="member-dash-card"><h2><i class="fa fa-bookmark"></i> Your Saved Post Feed</h2><?php if($favoriteFeed): ?><ul><?php foreach($favoriteFeed as $post): ?><li><a href="<?=e(site_url('blog.php?post='.(int)$post['post_id']))?>"><?=e((string)$post['post_title'])?></a></li><?php endforeach; ?></ul><?php else: ?><p>Posts you save will appear here.</p><?php endif; ?></section><?php endif; ?>
    <?php if($dashboardStats): ?><section class="member-dash-card"><h2><i class="fa fa-bar-chart"></i> Profile Statistics</h2><p>Published posts: <strong><?= (int)$dashboardStats['published_posts']?></strong></p><p>Approved reviews: <strong><?= (int)$dashboardStats['reviews']?></strong></p></section><?php endif; ?>
    <?php if(!empty($planSettings['dashboard_verify_listing'])):?><section class="member-dash-card"><h2><i class="fa fa-check-circle"></i> Verify Your Listing</h2><p>Request a review of your business listing.</p><a class="member-account-link" href="<?=e(site_url('member-verify-listing.php'))?>">Request Verification</a></section><?php endif; ?>
    <?php if(!empty($planSettings['dashboard_stock_libraries'])):?><section class="member-dash-card"><h2><i class="fa fa-picture-o"></i> Stock Image Libraries</h2><?php foreach((array)$planSettings['dashboard_stock_libraries'] as $library): $urls=['Pexel'=>'https://www.pexels.com/','Pixabay'=>'https://pixabay.com/','Giphy'=>'https://giphy.com/','Unsplash'=>'https://unsplash.com/']; if(isset($urls[$library])): ?><a class="member-account-link" href="<?=e($urls[$library])?>" target="_blank" rel="noopener noreferrer"><?=e((string)$library)?></a><?php endif; endforeach; ?></section><?php endif; ?>
  </div>
  <?php if($footerWidget!==''): ?><div class="member-dashboard-custom-footer"><?=$footerWidget?></div><?php endif; ?>
</section>
<?php render_footer(); ?>
