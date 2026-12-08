<?php
require __DIR__ . '/includes/bootstrap.php';
$member=require_member_account();
if(empty($member['plan_settings']['dashboard_manage_leads'])){header('Location: '.site_url('member-dashboard.php?notice=plan-feature'));exit;}
$leads=[];
if(tableExists($pdo,'lead_matches')&&tableExists($pdo,'leads')){$q=$pdo->prepare('SELECT l.lead_id,l.lead_name,l.lead_message,l.lead_location,l.date_added,l.status,m.lead_viewed,m.lead_status FROM lead_matches m JOIN leads l ON l.lead_id=m.lead_id WHERE m.user_id=? ORDER BY m.match_id DESC LIMIT 100');$q->execute([(int)$member['user_id']]);$leads=$q->fetchAll(PDO::FETCH_ASSOC);}
render_header(['title'=>'Manage Leads','member_portal'=>true,'member_section'=>'leads']);
?>
<section class="member-form-page"><div class="member-form-kicker">Manage Leads</div><div class="card form-card"><h1>Manage Leads</h1><?php if(!$leads):?><p>There are no leads available for your listing yet.</p><?php else:?><div class="member-lead-list"><?php foreach($leads as $lead):?><article><h2><?=e((string)$lead['lead_name'])?></h2><p><?=e((string)$lead['lead_message'])?></p><?php if(trim((string)$lead['lead_location'])!==''):?><p><?=e((string)$lead['lead_location'])?></p><?php endif?><small><?=e((string)$lead['date_added'])?> · <?=e((string)$lead['status'])?></small></article><?php endforeach?></div><?php endif?></div></section>
<?php render_footer(); ?>
