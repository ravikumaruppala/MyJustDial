<?php
require __DIR__ . '/includes/bootstrap.php';
$member=require_member_account();$settings=(array)$member['plan_settings'];
if(empty($settings['dashboard_toolkit'])&&empty($settings['dashboard_stock_libraries'])){header('Location: '.site_url('member-dashboard.php?notice=plan-feature'));exit;}
$libraries=['Pexel'=>['https://www.pexels.com/','Free photos and videos'],'Pixabay'=>['https://pixabay.com/','Free images and media'],'Giphy'=>['https://giphy.com/','GIF library'],'Unsplash'=>['https://unsplash.com/','Free photography']];
render_header(['title'=>'Business Toolkit','member_portal'=>true,'member_section'=>'toolkit']);
?>
<section class="member-form-page"><div class="member-form-kicker">Business Toolkit</div><div class="card form-card"><h1>Business Toolkit</h1><?php if(!empty($settings['dashboard_toolkit'])):?><p>Tools and resources for your business.</p><?php endif?><?php foreach((array)($settings['dashboard_stock_libraries']??[]) as $library):if(!isset($libraries[$library]))continue;?><p><a class="member-account-link" href="<?=e($libraries[$library][0])?>" target="_blank" rel="noopener noreferrer"><?=e($library)?> — <?=e($libraries[$library][1])?></a></p><?php endforeach?></div></section>
<?php render_footer(); ?>
