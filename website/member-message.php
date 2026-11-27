<?php
require __DIR__ . '/includes/bootstrap.php';
$memberId = get_int('member');
$member = $memberId ? get_member($pdo,$memberId) : null;
render_header(['title'=>'Send a Message']);
?>
<section class="container member-contact-page">
<?php if (!$member): ?>
  <div class="no-results">The member listing could not be found.</div>
<?php else: ?>
  <nav class="member-form-breadcrumb"><a href="<?= e(site_url('index.php')) ?>">Home</a> / <a href="<?= e(site_url('search.php')) ?>">Search Directory</a> / <a href="<?= e(site_url('search.php?listing='.$memberId)) ?>"><?= e(member_name($member)) ?></a> / Send a Message</nav>
  <div class="member-form-columns"><aside class="member-form-sidebar"><div class="card member-form-profile"><img src="<?= e(!empty($member['profile_photo']) ? site_url($member['profile_photo']) : asset_url('images/avatar.svg')) ?>" alt=""><a class="btn btn-dark" href="<?= e(site_url('search.php?listing='.$memberId)) ?>">Back to Listing</a></div><div class="card member-share-card"><h2>Share This Page</h2><div>Share this member listing with your network.</div></div></aside>
  <div class="card member-public-form"><h1>Contact <?= e(member_name($member)) ?></h1><?= render_form('member_message_form',['member_id'=>$memberId]) ?></div></div>
<?php endif; ?>
</section>
<?php render_footer(); ?>
