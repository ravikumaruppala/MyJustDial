<?php
/** Public comparison and plan selection page. Plan values and benefits come from the admin manager. */
require __DIR__ . '/includes/bootstrap.php';
$plans=$site['plans'];
uasort($plans,static fn($a,$b)=>(int)$a['subscription_id']<=>(int)$b['subscription_id']);
$benefitRows=[
 ['Profile listing',fn($p)=>'Included'],
 ['Search visibility',fn($p)=>!empty($p['settings']['searchable'])?'Searchable':'Not listed'],
 ['Website link',fn($p)=>!empty($p['settings']['profile_website'])?'Included':'—'],
 ['Social media links',fn($p)=>!empty($p['settings']['profile_social'])?'Included':'—'],
 ['Profile photo',fn($p)=>!empty($p['settings']['dashboard_photo'])?'Included':'—'],
 ['Post publishing',fn($p)=>!empty($p['settings']['post_all'])?'All post types':(count(array_filter($p['settings']['post_permissions']??[],static fn($v)=>!empty($v['can_post'])))?'Selected post types':'Not included')],
];
render_header(['title'=>'Join MyJustDial','active'=>'','builder_page'=>'pricing']);
?>
<section class="container membership-join">
 <header class="membership-join-intro"><p class="eyebrow">Membership</p><h1>Choose the plan that fits your business</h1><p>Build your presence on MyJustDial with a profile that helps customers find and contact you.</p><p>Compare membership benefits, choose a plan, and create your account in a few steps.</p><p>Upgrade later as your business grows.</p></header>
 <div class="membership-plan-grid">
  <?php foreach($plans as $key=>$plan):$settings=$plan['settings']??[];$free=!membership_is_paid($plan);$features=array_slice($plan['features']??[],0,6); ?>
   <article class="membership-plan-card <?=e($key)?>"><div class="membership-plan-top"><span class="membership-plan-label"><?=e($plan['name'])?></span><h2><?=e($plan['name'])?></h2><p class="membership-plan-price"><?=$free?'Free':e($site['currency']).number_format((float)$plan['monthly'],0)?><small><?=$free?'':' / month'?></small></p><p class="membership-plan-year"><?=$free?'No payment required':e($site['currency']).number_format((float)$plan['yearly'],0).' billed yearly'?></p><div class="membership-plan-description"><?=membership_plan_rich_html(str_replace('{site}',$site['name'],(string)$plan['description']))?></div></div>
    <ul><?php foreach($features as $feature):?><li><i class="fa fa-check" aria-hidden="true"></i><?=e($feature)?></li><?php endforeach?></ul>
    <?php if(!empty($settings['signup_disabled'])):?><button class="membership-plan-join" disabled>Signups unavailable</button><?php else:?><a class="membership-plan-join" <?=plan_attrs($key,$plan['name'])?>>Join Now</a><?php endif?>
   </article>
  <?php endforeach?>
 </div>
 <section class="membership-comparison"><h2>Compare membership benefits</h2><div class="membership-compare-scroll"><table><thead><tr><th>Benefit</th><?php foreach($plans as $plan):?><th><?=e($plan['name'])?></th><?php endforeach?></tr></thead><tbody>
 <?php foreach($benefitRows as [$label,$value]):?><tr><th><?=e($label)?></th><?php foreach($plans as $plan):?><td><?=e($value($plan))?></td><?php endforeach?></tr><?php endforeach?>
 <tr class="membership-compare-price"><th>Monthly price</th><?php foreach($plans as $plan):?><td><?=((float)$plan['monthly']<=0?'Free':e($site['currency']).number_format((float)$plan['monthly'],0))?></td><?php endforeach?></tr>
 <tr class="membership-compare-price"><th>Yearly price</th><?php foreach($plans as $plan):?><td><?=((float)$plan['yearly']<=0?'Free':e($site['currency']).number_format((float)$plan['yearly'],0))?></td><?php endforeach?></tr>
 </tbody></table></div></section>
</section>
<?php render_footer(); ?>
