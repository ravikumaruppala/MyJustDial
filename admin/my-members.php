<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/auth.php';
$pageTitle='Search Members';$activeMenu='members';$pageClass='my-members-page';
$search=trim((string)($_GET['q']??''));$planFilter=(int)($_GET['plan']??0);
$statusFilter=(string)($_GET['status']??'');$categoryFilter=(int)($_GET['category']??0);$subFilter=(int)($_GET['sub']??0);$subsubFilter=(int)($_GET['subsub']??0);
$cityFilter=trim((string)($_GET['location']??''));$from=trim((string)($_GET['from']??''));$to=trim((string)($_GET['to']??''));
$where=[];$params=[];
if($search!==''){$where[]="(u.user_id=? OR u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.company LIKE ?)";$like='%'.$search.'%';$params[]=ctype_digit($search)?(int)$search:0;array_push($params,$like,$like,$like,$like);}
if($planFilter>0){$where[]='u.subscription_id=?';$params[]=$planFilter;}
if($statusFilter==='active')$where[]='u.active=2';elseif($statusFilter==='inactive')$where[]='u.active<>2';
if($categoryFilter>0){$where[]='u.profession_id=?';$params[]=$categoryFilter;}
if($subFilter>0){$where[]='EXISTS (SELECT 1 FROM rel_services rs JOIN list_services svc ON svc.service_id=rs.service_id WHERE rs.user_id=u.user_id AND (rs.service_id=? OR svc.master_id=?))';$params[]=$subFilter;$params[]=$subFilter;}
if($subsubFilter>0){$where[]='EXISTS (SELECT 1 FROM rel_services rs2 WHERE rs2.user_id=u.user_id AND rs2.service_id=?)';$params[]=$subsubFilter;}
if($cityFilter!==''){$where[]='(u.city LIKE ? OR u.state_ln LIKE ? OR u.zip_code LIKE ?)';$like='%'.$cityFilter.'%';array_push($params,$like,$like,$like);}
if($from!==''){$where[]='u.signup_date>=?';$params[]=preg_replace('/[^0-9]/','',$from).'000000';}
if($to!==''){$where[]='u.signup_date<=?';$params[]=preg_replace('/[^0-9]/','',$to).'235959';}
$whereSql=$where?' WHERE '.implode(' AND ',$where):'';
$plans=tableExists($pdo,'subscription_types')?$pdo->query('SELECT subscription_id,subscription_name,monthly_amount FROM subscription_types ORDER BY subscription_id')->fetchAll():[];
$categories=tableExists($pdo,'list_professions')?$pdo->query('SELECT profession_id,name FROM list_professions ORDER BY sort_order,name')->fetchAll():[];
$serviceCategories=tableExists($pdo,'list_services')?$pdo->query('SELECT service_id,name,profession_id,master_id FROM list_services ORDER BY sort_order,name')->fetchAll():[];
$q=$pdo->prepare('SELECT COUNT(*) FROM users_data u'.$whereSql);$q->execute($params);$total=(int)$q->fetchColumn();
$page=max(1,(int)($_GET['page']??1));$perPage=20;$offset=($page-1)*$perPage;
$sort=(string)($_GET['sort']??'newest');$order=$sort==='oldest'?'ASC':($sort==='name'?'ASC':'DESC');$orderBy=$sort==='name'?'u.first_name ASC, u.last_name ASC':'u.user_id '.$order;
$q=$pdo->prepare("SELECT u.user_id,u.first_name,u.last_name,u.email,u.company,u.phone_number,u.city,u.state_ln,u.country_ln,u.active,u.subscription_id,u.signup_date,u.last_login,u.profession_id,u.filename,p.subscription_name,p.monthly_amount,p.yearly_amount,c.name AS category_name,up.file AS photo_file
 FROM users_data u LEFT JOIN subscription_types p ON p.subscription_id=u.subscription_id LEFT JOIN list_professions c ON c.profession_id=u.profession_id LEFT JOIN users_photo up ON up.user_id=u.user_id AND up.type='photo' AND up.photo_id=(SELECT MAX(up2.photo_id) FROM users_photo up2 WHERE up2.user_id=u.user_id AND up2.type='photo')
 $whereSql ORDER BY $orderBy LIMIT $perPage OFFSET $offset");
$q->execute($params);$members=$q->fetchAll();
$extraHead=<<<'HTML'
<style>
.my-members-page{background:#f7f8fa}.member-manager{background:#fff;border:1px solid #e2e6eb;border-radius:7px;padding:16px}.member-search-layout{display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:16px;align-items:start}.member-filter-form{min-width:0}.member-filter-grid{display:grid;grid-template-columns:repeat(4,minmax(140px,1fr));gap:7px;margin-bottom:9px}.member-filter-grid input,.member-filter-grid select{width:100%;height:37px;border:1px solid #d5dce4;border-radius:5px;background:#fff;padding:0 9px;color:#34485c;font:12px Arial}.member-filter-actions{display:flex;gap:8px}.member-filter-actions button,.member-filter-actions a{border:0;border-radius:5px;padding:10px 18px;background:#286bd6;color:#fff;text-decoration:none;font-weight:600;cursor:pointer}.member-filter-actions a{background:#e9edf2;color:#33495e}.member-side-actions{display:flex;flex-direction:column;gap:8px;width:300px;margin:0}.member-side-actions a{display:flex;align-items:center;justify-content:center;gap:7px;min-height:70px;text-align:center;padding:12px;border-radius:6px;background:#078c76;color:#fff;text-decoration:none;font-weight:700}.member-side-actions a:nth-child(2){min-height:44px;background:#244965}.member-side-actions a:nth-child(3){min-height:44px;background:#edf1f5;color:#33495e;border:1px solid #dce2e8}.member-manager-toolbar{display:flex;align-items:center;justify-content:space-between;gap:10px;margin:12px 0;color:#64748b;font-size:12px}.member-manager-toolbar select{padding:7px;border:1px solid #d5dce4;border-radius:5px}.member-table-wrap{overflow:auto;border:1px solid #e2e6eb;border-radius:5px}.member-manager table{width:100%;border-collapse:collapse;min-width:900px}.member-manager th{background:#e8edf2;color:#263b50;text-align:left;font-size:13px;padding:12px;border-right:1px solid #d7dee6}.member-manager td{padding:12px;border-bottom:1px solid #e1e5e9;border-right:1px solid #e1e5e9;vertical-align:top;font-size:12px;color:#42566b}.member-manager tr:nth-child(odd){background:#f8fafc}.member-manager td a{color:#1769c2;text-decoration:none}.member-state{display:inline-block;padding:5px 9px;border-radius:4px;background:#d6f4ed;color:#087a61;font-weight:600}.member-state.inactive{background:#fbe5e5;color:#a33}.member-avatar{width:72px;height:72px;border:4px solid #e0e5ea;border-radius:50%;background:#fff;display:grid;place-items:center;color:#d5dce3;font-size:45px;margin:0 auto 8px}.member-no-revenue{color:#d22;font-weight:700}.member-action-wrap{position:relative;display:inline-block;float:right}.member-action{display:inline-block;padding:7px 10px;border:1px solid #d7dfe7;border-radius:4px;background:#f8fafc;color:#263b50!important;font-weight:600;cursor:pointer}.member-action-menu{display:none;position:absolute;z-index:30;right:0;top:34px;width:285px;background:#fff;border:1px solid #d8dee6;box-shadow:0 5px 18px #0002;border-radius:5px;padding:6px;grid-template-columns:1fr 1fr;gap:2px}.member-action-menu.is-open{display:grid}.member-action-menu a{padding:8px 7px;color:#263b50!important;border-radius:3px;white-space:nowrap}.member-action-menu a:hover{background:#edf3f8}.member-action-menu a.danger{color:#c00!important}.member-contact-name{font-weight:600;font-size:13px}.member-small{font-size:10px;line-height:1.7;color:#41576d}.member-pager{display:flex;gap:8px;margin-top:15px}.member-pager a{padding:7px 12px;border-radius:4px;background:#edf2f7;color:#2c4b67;text-decoration:none}.member-pager a.current{background:#286bd6;color:#fff}@media(max-width:1200px){.member-search-layout{grid-template-columns:minmax(0,1fr) 260px}.member-side-actions{width:260px}.member-filter-grid{grid-template-columns:repeat(3,minmax(140px,1fr))}}@media(max-width:900px){.member-search-layout{grid-template-columns:1fr}.member-side-actions{width:100%;max-width:none}.member-filter-grid{grid-template-columns:repeat(2,minmax(140px,1fr))}}@media(max-width:520px){.member-filter-grid{grid-template-columns:1fr}.member-manager-toolbar{align-items:flex-start;flex-direction:column}}
</style>
HTML;
require __DIR__ . '/../includes/header.php';
?>
<section class="member-manager">
  <div class="member-search-layout">
  <div class="member-filter-form">
  <form method="get">
    <div class="member-filter-grid">
      <input name="q" value="<?=e($search)?>" placeholder="Search Name, ID, URL or Company">
      <select name="plan"><option value="0">Membership Plan</option><?php foreach($plans as $pl):?><option value="<?= (int)$pl['subscription_id'] ?>" <?=$planFilter===(int)$pl['subscription_id']?'selected':''?>><?=e($pl['subscription_name'])?></option><?php endforeach?></select>
      <select name="category" id="adminCategory"><option value="0">Select a Top-Level Category</option><?php foreach($categories as $cat):?><option value="<?= (int)$cat['profession_id'] ?>" <?=$categoryFilter===(int)$cat['profession_id']?'selected':''?>><?=e($cat['name'])?></option><?php endforeach?></select>
      <input type="date" name="from" value="<?=e($from)?>" aria-label="Joined Date Range">
      <input name="email" placeholder="Search email address" disabled>
      <select name="status"><option value="">Account Status</option><option value="active" <?=$statusFilter==='active'?'selected':''?>>Active</option><option value="inactive" <?=$statusFilter==='inactive'?'selected':''?>>Inactive</option></select>
      <select name="sub" id="adminSub"><option value="0">Select a Sub Category</option><?php foreach($serviceCategories as $cat):if((int)$cat['master_id']!==0)continue;?><option value="<?= (int)$cat['service_id']?>" data-profession="<?= (int)$cat['profession_id']?>" <?=$subFilter===(int)$cat['service_id']?'selected':''?>><?=e($cat['name'])?></option><?php endforeach?></select><input type="date" name="to" value="<?=e($to)?>" aria-label="Joined through">
      <select disabled><option>Verified Status</option></select><select disabled><option>Transaction Types</option></select><select name="subsub" id="adminSubSub"><option value="0">Select a Sub-Sub Category</option><?php foreach($serviceCategories as $cat):if((int)$cat['master_id']<=0)continue;?><option value="<?= (int)$cat['service_id']?>" data-parent="<?= (int)$cat['master_id']?>" <?=$subsubFilter===(int)$cat['service_id']?'selected':''?>><?=e($cat['name'])?></option><?php endforeach?></select><select disabled><option>Joined Via</option></select>
      <input name="location" value="<?=e($cityFilter)?>" placeholder="Search Location"><select disabled><option>Member Type</option></select><select disabled><option>Forms Submitted</option></select><select disabled><option>Forms Not Submitted</option></select>
      <select disabled><option>User IP Country</option></select><input disabled placeholder="User IP"><select disabled><option>Find Duplicates</option></select><select disabled><option>Member Tags</option></select>
      <select disabled><option>Profile Images</option></select><button type="submit" style="grid-column:span 3;border:0;border-radius:5px;background:#286bd6;color:#fff;font-weight:700">Search Members</button>
    </div>
  </form>
  </div>
  <div class="member-side-actions"><a href="<?=e($config['base_url'])?>/admin/member-action.php?action=new"> <i class="fa fa-user-plus"></i><br>ADD NEW MEMBER</a><a href="<?=e($config['base_url'])?>/admin/my-members.php"><i class="fa fa-refresh"></i> Sync Members with Google Maps</a><a href="<?=e($config['base_url'])?>/admin/my-members.php"><i class="fa fa-folder-open"></i> List Actions</a></div>
  </div>
  <div class="member-manager-toolbar"><span>Showing <?=count($members)?($offset+1).'–'.min($total,$offset+count($members)):0?> of <?=number_format($total)?> member results</span><span>Sort <select onchange="location.href='?<?=e(http_build_query(array_diff_key($_GET,['sort'=>1,'page'=>1])))?>&sort='+this.value"><option value="newest" <?=$sort==='newest'?'selected':''?>>ID Highest</option><option value="oldest" <?=$sort==='oldest'?'selected':''?>>ID Lowest</option><option value="name" <?=$sort==='name'?'selected':''?>>Name</option></select></span></div>
  <div class="member-table-wrap"><table><thead><tr><th style="width:42px"><input type="checkbox" aria-label="Select all"></th><th>Status</th><th>Contact Information</th><th>Membership</th><th>Revenue</th></tr></thead><tbody>
  <?php foreach($members as $m):$id=(int)$m['user_id'];$full=trim($m['first_name'].' '.$m['last_name']);$join=substr((string)$m['signup_date'],6,2).'/'.substr((string)$m['signup_date'],4,2).'/'.substr((string)$m['signup_date'],0,4);?>
    <tr>
      <td><input type="checkbox" aria-label="Select member #<?=$id?>"></td>
      <td><div class="member-avatar"><?php if(!empty($m['photo_file'])):?><img src="<?=e($config['base_url'])?>/website/<?=e(ltrim($m['photo_file'],'/'))?>" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:50%"><?php else:?><i class="fa fa-user"></i><?php endif?></div><div style="text-align:center"><span class="member-state <?=((int)$m['active']===2?'':'inactive')?>"><?=((int)$m['active']===2?'Active':'Inactive')?></span></div></td>
      <td><div class="member-action-wrap"><button type="button" class="member-action" aria-expanded="false">Actions <i class="fa fa-caret-down"></i></button><div class="member-action-menu">
        <a href="member-action.php?action=details&id=<?=$id?>">Account Details</a><a href="<?=e($config['base_url'])?>/website/search.php?listing=<?=$id?>" target="_blank">View Live Profile</a>
        <a href="member-action.php?action=quick-edit&id=<?=$id?>">Quick Edit</a><a href="member-action.php?action=categories&id=<?=$id?>">Manage Categories</a><a href="<?=e($config['base_url'])?>/admin/login-as-member.php?id=<?=$id?>&token=<?=e(csrfToken())?>" target="_blank" rel="noopener">Login as Member</a>
        <a href="mailto:<?=e($m['email'])?>">Compose Email</a><a href="member-action.php?action=payments&id=<?=$id?>">Payment History</a>
        <a href="member-action.php?action=billing&id=<?=$id?>">Update Credit Card</a><a href="member-action.php?action=password&id=<?=$id?>">Change Password</a>
        <a class="danger" href="member-action.php?action=delete&id=<?=$id?>">Delete Account</a><a href="member-action.php?action=clone&id=<?=$id?>">Clone Account</a>
      </div></div>
      <div class="member-contact-name"><i class="fa fa-file-text-o"></i> <a href="<?=e($config['base_url'])?>/website/search.php?listing=<?=$id?>" target="_blank"><?=e($full?:'Member')?></a> <span class="member-small">◉ <?=e($m['company']?'Company':'Individual')?></span></div>
      <div style="margin-top:7px"><i class="fa fa-file-text-o"></i> <a href="mailto:<?=e($m['email'])?>"><?=e($m['email'])?></a></div>
      <?php if($m['phone_number']):?><div style="margin-top:6px"><i class="fa fa-file-text-o"></i> <?=e($m['phone_number'])?></div><?php endif?>
      <?php if($m['city']||$m['state_ln']):?><div style="margin-top:6px"><i class="fa fa-globe"></i> <?=e(trim($m['city'].', '.$m['state_ln'].', '.$m['country_ln'],', '))?></div><?php endif?>
      <?php if($m['category_name']):?><div class="member-small"><?=e($m['category_name'])?></div><?php endif?></td>
      <td><div class="member-small">Member ID: #<?=$id?><br><a href="<?=e($config['base_url'])?>/admin/member-action.php?action=details&id=<?=$id?>"><?=e($m['subscription_name']??'Membership Plan')?> <i class="fa fa-external-link"></i></a><br>Joined Via Self Signup <?=e($join)?><br>Join IP - Not available<br>Last Login <?=e($m['last_login']??'Not available')?></div></td>
      <td><span class="member-no-revenue">No Revenue</span></td>
    </tr>
  <?php endforeach?>
  <?php if(!$members):?><tr><td colspan="5">No members match these filters.</td></tr><?php endif?>
  </tbody></table></div>
  <div class="member-pager"><?php if($page>1):?><a href="?<?=e(http_build_query(array_merge($_GET,['page'=>$page-1])))?>">Previous</a><?php endif?><?php if($offset+$perPage<$total):?><a href="?<?=e(http_build_query(array_merge($_GET,['page'=>$page+1])))?>">Next</a><?php endif?></div>
</section>
<script>document.querySelectorAll('.member-action').forEach(function(b){b.addEventListener('click',function(e){e.stopPropagation();var m=b.nextElementSibling;document.querySelectorAll('.member-action-menu').forEach(function(x){if(x!==m)x.classList.remove('is-open')});m.classList.toggle('is-open');b.setAttribute('aria-expanded',m.classList.contains('is-open')?'true':'false')})});document.addEventListener('click',function(){document.querySelectorAll('.member-action-menu').forEach(function(m){m.classList.remove('is-open')})});</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
