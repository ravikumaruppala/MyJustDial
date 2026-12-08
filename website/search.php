<?php
/**
 * Search Directory page.
 *   search.php                       -> member directory (filters: keyword, location, category, sub, sort, page)
 *   search.php?listing=ID            -> one member's full listing
 * Members come from users_data; the query lives in includes/data.php (search_members / get_member).
 */
require __DIR__ . '/includes/bootstrap.php';

$listingId = get_int('listing');
$filters = [
    'keyword'  => get_str('keyword'),
    'location' => get_str('location'),
    'category' => get_int('category'),
    'sub'      => get_int('sub'),
    'subsub'   => get_int('subsub'),
    'sort'     => get_str('sort'),
    'plan_id'  => 0,
];
$planSlug = trim(get_str('plan'));
$planFilter = null;
if ($planSlug !== '') {
    foreach (($site['plans'] ?? []) as $candidate) {
        $settings = (array)($candidate['settings'] ?? []);
        if ($planSlug === (string)($settings['search_slug'] ?? '') || $planSlug === (string)($candidate['key'] ?? '')) {
            $planFilter = $candidate; break;
        }
    }
    if (!$planFilter) foreach (($site['plans'] ?? []) as $key => $candidate) {
        if ($planSlug === (string)$key) { $candidate['key']=(string)$key; $planFilter=$candidate; break; }
    }
    if ($planFilter) $filters['plan_id'] = (int)$planFilter['subscription_id'];
}
$categories = get_categories($pdo);
$page    = max(1, get_int('page'));
$perPage = (int)$site['members_per_page'];

$listing = $listingId ? get_member($pdo, $listingId) : null;
$found   = $listingId ? ['rows' => [], 'total' => 0] : search_members($pdo, $filters, $page, $perPage);
$webSearchParts = array_filter([$filters['keyword'], $filters['location']], static fn($value) => trim((string)$value) !== '');
if ($filters['category']) {
    foreach ($categories['professions'] as $category) if ((int)$category['profession_id'] === $filters['category']) $webSearchParts[] = (string)$category['name'];
}
if ($filters['sub']) {
    foreach ($categories['services'] as $service) if ((int)$service['service_id'] === $filters['sub']) $webSearchParts[] = (string)$service['name'];
}
if ($filters['subsub']) {
    foreach ($categories['services'] as $service) if ((int)$service['service_id'] === $filters['subsub']) $webSearchParts[] = (string)$service['name'];
}
$webSearchQuery = trim(implode(' ', $webSearchParts));
$googleSearchEngineId = trim((string)($config['google_search_engine_id'] ?? ''));
$searchExtraHead = (!$listingId && !$found['rows'] && $webSearchQuery !== '' && $googleSearchEngineId !== '')
    ? '<script async src="https://cse.google.com/cse.js?cx=' . e($googleSearchEngineId) . '"></script>'
    : '';
if ($listing && !empty($listing['plan_settings']['search_noindex'])) $searchExtraHead .= '<meta name="robots" content="noindex,nofollow">';
$profileBodyClass='';
if($listing){
    $profileSettingsForChrome=(array)$listing['plan_settings'];
    if(!empty($profileSettingsForChrome['profile_hide_header'])){$profileBodyClass.=' member-profile-hide-header';$searchExtraHead.='<style>.member-profile-hide-header .site-header,.member-profile-hide-header .topnav{display:none!important}</style>';}
    if(!empty($profileSettingsForChrome['profile_hide_footer'])){$profileBodyClass.=' member-profile-hide-footer';$searchExtraHead.='<style>.member-profile-hide-footer .site-footer{display:none!important}</style>';}
}
$from    = $found['total'] ? ($page - 1) * $perPage + 1 : 0;
$to      = $found['total'] ? ($page - 1) * $perPage + count($found['rows']) : 0;
$managedSidebar = do_shortcodes('[sidebar=' . ($listing ? 'Member Profile Page' : 'Member Search Result') . ']');

render_header(['title' => $listing ? member_name($listing) : ($planFilter ? (string)$planFilter['name'] : 'Search Directory'), 'active' => 'search', 'extra_head' => $searchExtraHead,'body_class'=>$profileBodyClass]);
?>
<div class="container two-col">

    <!-- LEFT: search form + side cards -->
    <aside>
        <?php if ($managedSidebar !== ''): ?><?= $managedSidebar ?><?php else: ?>
        <?php if ($listing): ?>
        <div class="side-card listing-contact"><h3>Contact<br><?= e(member_name($listing)) ?></h3><?= render_form('member_message_form',['member_id'=>(int)$listing['user_id']]) ?></div>
        <div class="side-card"><h3>Share This Page</h3><p>Share this listing with your network.</p></div>
        <div class="side-card"><h3>Related Searches</h3><a href="<?= e(site_url('search.php?category='.(int)$listing['profession_id'])) ?>">Browse this category</a></div>
        <?php else: ?>
        <form class="side-card directory-search-form" action="<?= e(site_url('search.php')) ?>" method="get">
            <input type="hidden" name="google" value="<?=e($webSearchQuery)?>">
            <?php if ($planFilter): ?><input type="hidden" name="plan" value="<?=e($planSlug)?>"><?php endif; ?>
            <h3>Find Members</h3>
            <label for="kw">What do you need:</label>
            <div class="search-suggest-wrap"><input class="control" id="kw" type="text" name="keyword" value="<?= e($filters['keyword']) ?>" placeholder="Name or Keyword" autocomplete="off" aria-controls="directorySuggestions" aria-expanded="false"><div id="directorySuggestions" class="directory-suggestions" role="listbox" hidden></div></div>
            <label for="loc">Search by location:</label>
            <input class="control" id="loc" type="text" name="location" value="<?= e($filters['location']) ?>" placeholder="City or Post Code">
            <label for="searchCat">Category:</label>
            <select class="control" id="searchCat" name="category"><option value="">All Categories</option><?php foreach ($categories['professions'] as $category): ?><option value="<?= (int)$category['profession_id'] ?>" <?= $filters['category']===(int)$category['profession_id']?'selected':'' ?>><?= e($category['name']) ?></option><?php endforeach; ?></select>
            <label for="searchSub">Subcategory:</label>
            <select class="control" id="searchSub" name="sub"><option value="">All Subcategories</option><?php foreach ($categories['services'] as $service): if((int)$service['master_id']!==0)continue; ?><option value="<?= (int)$service['service_id'] ?>" data-profession="<?= (int)$service['profession_id'] ?>" <?= $filters['sub']===(int)$service['service_id']?'selected':'' ?>><?= e($service['name']) ?></option><?php endforeach; ?></select>
            <label for="searchSubSub">Sub-Subcategory:</label>
            <select class="control" id="searchSubSub" name="subsub"><option value="">All Sub-Subcategories</option><?php foreach ($categories['services'] as $service): if((int)$service['master_id']<=0)continue; ?><option value="<?= (int)$service['service_id'] ?>" data-parent="<?= (int)$service['master_id'] ?>" <?= $filters['subsub']===(int)$service['service_id']?'selected':'' ?>><?= e($service['name']) ?></option><?php endforeach; ?></select>
            <button class="btn btn-primary" type="submit">Search Now</button>
        </form>
        <?= render_side_cards() ?>
        <?php endif; ?>
        <?php endif; ?>
    </aside>

    <!-- RIGHT: results or one listing -->
    <section>
    <?php if ($listingId): ?>
        <?php if (!$listing): ?>
            <a class="back-link" href="<?= e(site_url('search.php')) ?>">&laquo; Back to results</a>
            <div class="no-results"><i class="fa fa-exclamation-circle"></i>Sorry, that listing could not be found.</div>
        <?php else:
            $m = $listing;
            $categoryName = '';
            if (!empty($m['profession_id']) && tableExists($pdo, 'list_professions')) { $categoryQuery=$pdo->prepare('SELECT name FROM list_professions WHERE profession_id=? LIMIT 1'); $categoryQuery->execute([(int)$m['profession_id']]); $categoryName=(string)($categoryQuery->fetchColumn() ?: ''); }
            $links = [];
            $profileSettings=$m['plan_settings']??membership_plan_defaults();
            $linkRel=!empty($profileSettings['search_nofollow'])?'nofollow noopener noreferrer':'noopener noreferrer';
            foreach (['website' => 'Website', 'facebook' => 'Facebook', 'twitter' => 'Twitter', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube'] as $col => $label) {
                if (($col==='website' && empty($profileSettings['profile_website'])) || ($col!=='website' && empty($profileSettings['profile_social']))) continue;
                $url = clean_url($m[$col] ?? '');
                if ($url !== '') { $links[$label] = $url; }
            }
            $payments = split_lines($m['affiliation'] ?? '');
            $awards   = split_lines($m['awards'] ?? '');
            $phone    = !empty($profileSettings['profile_phone']) ? trim((string)$m['phone_number']) : '';
            $viewerSettings=!empty($_SESSION['member_id'])?(array)(member_account_data()['plan_settings']??[]):[];
            $showSave=empty($_SESSION['member_id'])||!empty($viewerSettings['bookmark_favorites']);
            $publicProfileStats=[];
            if(($profileSettings['dashboard_statistics']??'disabled')==='all'){
                $publicProfileStats=['published_posts'=>0,'reviews'=>0];
                if(tableExists($pdo,'data_posts')){$statsQ=$pdo->prepare('SELECT COUNT(*) FROM data_posts WHERE user_id=? AND post_status=1');$statsQ->execute([(int)$m['user_id']]);$publicProfileStats['published_posts']=(int)$statsQ->fetchColumn();}
                if(tableExists($pdo,'users_reviews')){$statsQ=$pdo->prepare('SELECT COUNT(*) FROM users_reviews WHERE user_id=? AND review_status=1');$statsQ->execute([(int)$m['user_id']]);$publicProfileStats['reviews']=(int)$statsQ->fetchColumn();}
            }
            $subAccounts=[];
            if(!empty($profileSettings['show_subaccounts_tab'])){$subQ=$pdo->prepare('SELECT user_id FROM users_data WHERE parent_id=? AND active=? ORDER BY user_id');$subQ->execute([(int)$m['user_id'],(int)$site['member_active']]);foreach($subQ->fetchAll(PDO::FETCH_COLUMN) as $subId){$sub=get_member($pdo,(int)$subId);if($sub)$subAccounts[]=$sub;}}
            ?>
            <a class="back-link" href="<?= e(site_url('search.php')) ?>">&laquo; Back to results</a>
            <article class="card listing">
                <?php if(!empty($profileSettings['dashboard_cover'])&&!empty($m['cover_photo'])): ?><div class="listing-cover-photo"><img src="<?=e(preg_match('#^https?://#i',(string)$m['cover_photo'])?(string)$m['cover_photo']:site_url((string)$m['cover_photo']))?>" alt="<?=e(member_name($m))?> cover"></div><?php endif; ?>
                <div class="listing-head">
                    <img src="<?= e(!empty($m['profile_photo']) ? site_url($m['profile_photo']) : asset_url('images/avatar.svg')) ?>" alt="<?= e(member_name($m)) ?>" width="150" height="150">
                    <div>
                        <h1><?= e(member_name($m)) ?></h1>
                        <?php $profileBadge=trim((string)($profileSettings['profile_badge']??'')); if($profileBadge!==''): $profileBadgeUrl=preg_match('#^https?://#i',$profileBadge)?$profileBadge:site_url(ltrim($profileBadge,'/')); ?><img class="membership-profile-badge" src="<?=e($profileBadgeUrl)?>" alt="Membership badge"><?php endif; ?>
                        <?php if ($categoryName !== '' && !empty($profileSettings['profile_specialties'])): ?><div class="listing-category"><?= e($categoryName) ?></div><?php endif; ?>
                        <?php if (trim((string)$m['company']) !== ''): ?><div class="result-company listing-company"><?php if (!empty($m['company_logo'])): ?><img class="result-company-logo" src="<?= e(preg_match('#^https?://#i', $m['company_logo']) ? $m['company_logo'] : site_url($m['company_logo'])) ?>" alt="<?= e($m['company']) ?> logo"><?php endif; ?><?= e($m['company']) ?></div><?php endif; ?>
                        <?php if(!empty($profileSettings['profile_address'])):?><div class="result-loc"><i class="fa fa-map-marker"></i><?= e(member_location_long($m)) ?></div><?php endif?>
                    </div>
                </div>
                <div class="listing-actions">
                    <?php if(!empty($profileSettings['profile_messages'])):?><a class="btn btn-dark" href="<?= e(site_url('member-message.php?member=' . (int)$m['user_id'])) ?>">Send Message</a><?php endif?>
                    <?php if(!empty($profileSettings['profile_reviews'])):?><a class="btn btn-outline" href="<?= e(site_url('write-review.php?member=' . (int)$m['user_id'])) ?>"><i class="fa fa-star"></i> Write a Review</a><?php endif?>
                    <?php if ($phone !== ''): ?><?php if(!empty($profileSettings['profile_click_call'])):?><a class="btn btn-outline" href="tel:<?=e(preg_replace('/[^0-9+]/','',$phone))?>"><i class="fa fa-phone"></i> Click to Call</a><?php else:?><button class="btn btn-outline" type="button" data-reveal-phone="<?= e($phone) ?>">See Phone Number</button><?php endif?><?php endif; ?>
                    <?php if($showSave): ?><button class="btn btn-outline save-btn" type="button" data-save-member="<?= (int)$m['user_id'] ?>"><i class="fa fa-bookmark"></i> SAVE</button><?php endif; ?>
                </div>
                <?php if (trim((string)$m['quote']) !== ''): ?><p class="listing-quote"><?= e($m['quote']) ?></p><?php endif; ?>
                <?php if (trim((string)$m['about_me']) !== ''): ?><div class="post-body"><?= safe_html($m['about_me']) ?></div><?php endif; ?>
                <?php if($publicProfileStats): ?><section class="member-profile-statistics"><h2>Profile Statistics</h2><p>Published posts: <strong><?= (int)$publicProfileStats['published_posts']?></strong></p><p>Approved reviews: <strong><?= (int)$publicProfileStats['reviews']?></strong></p></section><?php endif; ?>
                <div class="listing-meta">
                    <?php if ((int)$m['experience'] > 1900): ?><div><h4>In business since</h4><?= (int)$m['experience'] ?></div><?php endif; ?>
                    <?php if ($payments): ?><div><h4>Payment methods</h4><ul class="chips"><?php foreach ($payments as $p) { echo '<li>' . e($p) . '</li>'; } ?></ul></div><?php endif; ?>
                    <?php if ($awards): ?><div><h4>Awards</h4><ul class="chips"><?php foreach ($awards as $a) { echo '<li>' . e($a) . '</li>'; } ?></ul></div><?php endif; ?>
                    <?php if ($links): ?><div><h4>Links</h4><ul class="chips"><?php foreach ($links as $label => $url) { echo '<li><a href="' . e($url) . '" target="_blank" rel="' . e($linkRel) . '">' . e($label) . '</a></li>'; } ?></ul></div><?php endif; ?>
                </div>
            </article>
            <?php if($subAccounts): ?><section class="card member-subaccounts"><h2>Sub-Accounts</h2><div class="results"><?php foreach($subAccounts as $subAccount): ?><article class="result"><h3><a href="<?=e(site_url('search.php?listing='.(int)$subAccount['user_id']))?>"><?=e(member_name($subAccount))?></a></h3><?php if(trim((string)$subAccount['company'])!==''): ?><p><?=e((string)$subAccount['company'])?></p><?php endif; ?><a class="btn btn-primary" href="<?=e(site_url('search.php?listing='.(int)$subAccount['user_id']))?>">View Listing</a></article><?php endforeach; ?></div></section><?php endif; ?>
        <?php endif; ?>

    <?php else: ?>
        <div class="results-head <?=(!$found['rows'] && $webSearchQuery!=='')?'web-fallback-active':''?>">
            <div class="results-count">Showing <?= $from ?> - <?= $to ?> of <?= (int)$found['total'] ?> Results</div>
            <div class="results-tools">
                <!-- Changing the sort order reloads the page and keeps the current search -->
                <form action="<?= e(site_url('search.php')) ?>" method="get">
                    <?php foreach (['keyword', 'location', 'category', 'sub', 'subsub'] as $keep): if ($filters[$keep]): ?>
                        <input type="hidden" name="<?= $keep ?>" value="<?= e((string)$filters[$keep]) ?>">
                    <?php endif; endforeach; ?>
                    <?php if ($webSearchQuery !== ''): ?><input type="hidden" name="google" value="<?=e($webSearchQuery)?>"><?php endif; ?>
                    <select class="control" name="sort" data-autosubmit aria-label="Sort results">
                        <option value="">Sort Results</option>
                        <?php foreach (['name' => 'Name A - Z', 'name_desc' => 'Name Z - A', 'newest' => 'Newest First', 'oldest' => 'Oldest First'] as $val => $label): ?>
                            <option value="<?= $val ?>" <?= $filters['sort'] === $val ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
                <button class="view-btn" type="button" data-view="list" aria-label="List view"><i class="fa fa-list-ul"></i></button>
                <button class="view-btn" type="button" data-view="grid" aria-label="Grid view"><i class="fa fa-th-large"></i></button>
            </div>
        </div>
        <h1 class="directory-title"><?= $planFilter ? e((string)$planFilter['name']) : 'Member Directory' ?></h1>

        <?php if ($found['rows']): ?>
            <div class="results">
                <?php foreach ($found['rows'] as $m) { echo render_member_result($m); } ?>
            </div>
            <?= render_pagination((int)$found['total'], $perPage, $page) ?>
        <?php else: ?>
            <?php if ($webSearchQuery !== ''): ?>
                <div class="web-search-fallback">
                    <?php if ($googleSearchEngineId !== ''): ?>
                        <div class="gcse-searchresults-only" data-queryParameterName="google"></div>
                    <?php else: ?>
                        <h2>Search the web for “<?=e($webSearchQuery)?>”</h2>
                        <p>No directory members matched. Here are web search links for your query:</p>
                        <a class="web-search-link" href="https://www.google.com/search?q=<?=rawurlencode($webSearchQuery)?>" target="_blank" rel="noopener noreferrer"><strong><?=e(ucfirst($webSearchQuery))?> - Google Search</strong><span>https://www.google.com/search?q=<?=e(rawurlencode($webSearchQuery))?></span><small>Open Google results for “<?=e($webSearchQuery)?>”</small></a>
                        <a class="web-search-link" href="https://www.google.com/maps/search/<?=rawurlencode($webSearchQuery)?>" target="_blank" rel="noopener noreferrer"><strong><?=e(ucfirst($webSearchQuery))?> near you - Google Maps</strong><span>https://www.google.com/maps/search/<?=e(rawurlencode($webSearchQuery))?></span><small>Find nearby places and businesses matching your search.</small></a>
                        <p class="web-search-setup">To show live web results directly here, set <code>google_search_engine_id</code> in <code>config/config.php</code>.</p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="no-results"><i class="fa fa-exclamation-circle"></i>Sorry, we did not find any members for your search.</div>
            <?php endif; ?>
        <?php endif; ?>
        <?= render_promo() ?>
    <?php endif; ?>
    </section>
</div>
<script>
(function(){var form=document.querySelector('.directory-search-form');if(!form)return;form.addEventListener('submit',function(){var terms=[];['keyword','location'].forEach(function(name){var input=form.querySelector('[name="'+name+'"]');if(input&&input.value.trim())terms.push(input.value.trim())});['category','sub','subsub'].forEach(function(name){var select=form.querySelector('[name="'+name+'"]');if(select&&select.value){var option=select.options[select.selectedIndex];if(option&&option.text&&option.text.indexOf('All ')!==0)terms.push(option.text.trim())}});form.querySelector('[name="google"]').value=terms.join(' ')});})();
</script>
<?php render_footer();
