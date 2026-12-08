<?php
require __DIR__ . '/includes/bootstrap.php';
$member=require_member_account();
$settings=(array)$member['plan_settings'];
if(empty($settings['dashboard_publish'])){header('Location: '.site_url('member-dashboard.php?notice=plan-feature'));exit;}
$permissions=(array)($settings['post_permissions']??[]);
$postTypes=[];
if(tableExists($pdo,'data_types')){
    foreach($pdo->query('SELECT data_id,category_name,limit_available FROM data_types WHERE category_active=1 ORDER BY category_name')->fetchAll(PDO::FETCH_ASSOC) as $type){
        $id=(string)$type['data_id'];$permission=(array)($permissions[$id]??[]);
        if(!empty($permission['can_post'])){$type['permission']=$permission;$postTypes[]=$type;}
    }
}
$message='';$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        verifyCsrf();
        $typeId=(int)($_POST['data_id']??0);$type=null;
        foreach($postTypes as $candidate)if((int)$candidate['data_id']===$typeId)$type=$candidate;
        if(!$type)throw new RuntimeException('This post category is not enabled for your membership plan.');
        $permission=(array)$type['permission'];$mode=(string)($permission['post_mode']??'free_paid');
        $title=trim((string)($_POST['post_title']??''));$caption=trim((string)($_POST['post_caption']??''));$content=trim((string)($_POST['post_content']??''));
        if($title==='')throw new RuntimeException('Enter a post title.');
        if($content==='')throw new RuntimeException('Enter your post content.');
        $price=max(0,(float)($_POST['post_price']??0));
        if($mode==='free')$price=0;
        if($mode==='paid'&&$price<=0)$price=max(1,(float)($permission['price']??1));
        $limit=max(0,(int)($permission['limit']??0));
        if($limit>0&&$price<=0){$count=$pdo->prepare('SELECT COUNT(*) FROM data_posts WHERE user_id=? AND data_id=? AND post_price<=0');$count->execute([(int)$member['user_id'],$typeId]);if((int)$count->fetchColumn()>=$limit)throw new RuntimeException('You have reached the free post limit for this category. Choose a paid post or contact the administrator.');}
        $rule=(string)($permission['rule']??'');$status=$rule==='auto'?1:($rule==='member'&&!empty($_POST['publish_now'])?1:0);
        $now=date('YmdHis');
        insert_row($pdo,'data_posts',['post_title'=>$title,'post_caption'=>$caption,'post_content'=>nl2br(e($content)),'post_category'=>(string)$type['category_name'],'post_type'=>(string)$type['category_name'],'data_type'=>(string)$type['category_name'],'data_id'=>$typeId,'post_price'=>$price,'post_status'=>$status,'post_live_date'=>$status?$now:'','post_date'=>$now,'post_author'=>(string)$member['display_name'],'post_token'=>bin2hex(random_bytes(16)),'user_id'=>(int)$member['user_id']]);
        header('Location: '.site_url('member-posts.php?submitted=1'));exit;
    }catch(Throwable $e){$error=$e->getMessage();}
}
$ownPosts=[];
if(tableExists($pdo,'data_posts')){$q=$pdo->prepare('SELECT post_id,post_title,post_status,post_date,data_id FROM data_posts WHERE user_id=? ORDER BY post_id DESC LIMIT 50');$q->execute([(int)$member['user_id']]);$ownPosts=$q->fetchAll(PDO::FETCH_ASSOC);}
render_header(['title'=>'Publish Content','member_portal'=>true,'member_section'=>'posts']);
?>
<section class="member-form-page member-posts-page">
  <div class="member-form-kicker">Publish Content</div>
  <?php if(get_str('submitted')==='1'): ?><div class="mjd-notice" role="status">Your post was submitted. Posts requiring approval will appear after review.</div><?php endif; ?>
  <?php if($error!==''): ?><div class="mjd-alert" role="alert"><?=e($error)?></div><?php endif; ?>
  <?php if(!$postTypes): ?><div class="mjd-alert">Your membership plan does not currently allow publishing in any post category.</div><?php else: ?>
  <div class="card form-card"><form method="post" class="member-post-form"><input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>">
    <label>Post category<select name="data_id" required><?php foreach($postTypes as $type): ?><option value="<?=(int)$type['data_id']?>"><?=e((string)$type['category_name'])?></option><?php endforeach; ?></select></label>
    <label>Title<input name="post_title" maxlength="255" required value="<?=e((string)($_POST['post_title']??''))?>"></label>
    <label>Summary<textarea name="post_caption" rows="3"><?=e((string)($_POST['post_caption']??''))?></textarea></label>
    <label>Content<textarea name="post_content" rows="8" required><?=e((string)($_POST['post_content']??''))?></textarea></label>
    <label>Price<input type="number" min="0" step="0.01" name="post_price" value="<?=e((string)($_POST['post_price']??'0'))?>"><small>Set the price for a paid post. Your plan may require a price or limit free posts.</small></label>
    <?php $hasMemberRule=false;foreach($postTypes as $type)if(($type['permission']['rule']??'')==='member')$hasMemberRule=true;if($hasMemberRule): ?><label><input type="checkbox" name="publish_now" value="1"> Publish immediately where my plan allows</label><?php endif; ?>
    <button class="btn btn-primary" type="submit">Submit Post</button>
  </form></div><?php endif; ?>
  <?php if($ownPosts): ?><section class="member-post-history"><h2>Your Posts</h2><ul><?php foreach($ownPosts as $post): ?><li><strong><?=e((string)$post['post_title'])?></strong><span><?=((int)$post['post_status']===1)?'Published':'Pending approval'?></span></li><?php endforeach; ?></ul></section><?php endif; ?>
</section>
<?php render_footer(); ?>
