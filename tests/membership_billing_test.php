<?php
require __DIR__.'/../website/includes/payments.php';
$p=['monthly'=>50,'yearly'=>500,'settings'=>['account_type'=>'paid','signup_setup_fee'=>20,'preferred_payment_term'=>'annually']];
$o=membership_billing_options($p);
foreach(['monthly'=>50,'quarterly'=>150,'semiannually'=>300,'annually'=>500,'biennially'=>1000,'triennially'=>1500] as $k=>$v) if ($o[$k]['amount']!=$v) throw new Exception($k);
if(membership_default_cycle($p)!=='annually'||$o['annually']['amount']+membership_signup_setup_fee($p)!==520.0) throw new Exception('annual total');
$p['settings']['billing_terms']=['quarterly'];$p['settings']['quarterly_amount']=125;
if(membership_default_cycle($p)!=='quarterly'||membership_billing_options($p)['quarterly']['amount']!==125.0)throw new Exception('custom term');
if(membership_is_paid(['settings'=>['account_type'=>'free']]))throw new Exception('free');
echo "Billing tests passed\n";
