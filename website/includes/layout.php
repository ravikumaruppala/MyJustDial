<?php
/**
 * Page chrome shared by every public page: <head>, navigation bar, header, footer and the pop-up window.
 * Pages call render_header([...]) first and render_footer() last.
 */

/** Items of the main navigation: key => [label, file]. */
function site_nav(): array {
    return [
        'home'   => ['Home', 'index.php'],
        'search' => ['Search Directory', 'search.php'],
        'how'    => ['How It Works', 'how-it-works.php'],
        'blog'   => ['Website Blog', 'blog.php'],
    ];
}

/** Configured member-only navigation menu, falling back to the website menu if empty. */
function member_dashboard_menu_items(PDO $pdo, string $menuName): array {
    if ($menuName === '' || !tableExists($pdo, 'menus') || !tableExists($pdo, 'menu_items')) return [];
    $q=$pdo->prepare('SELECT menu_id FROM menus WHERE menu_name=? AND menu_active=1 LIMIT 1');$q->execute([$menuName]);$menuId=(int)$q->fetchColumn();
    if ($menuId<1) return [];
    $q=$pdo->prepare("SELECT menu_name,menu_link,menu_target,menu_rel FROM menu_items WHERE menu_id=? AND menu_display='1' ORDER BY menu_order,menu_item_id");$q->execute([$menuId]);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}

function member_menu_href(string $url): string {
    $url=trim($url);
    if (preg_match('#^(https?://|mailto:|tel:|sms:|\#)#i',$url)) return $url;
    if (function_exists('menu_manager_public_url')) return menu_manager_public_url($url);
    return site_url(ltrim($url, '/'));
}

/** Attributes that make a link open one of the shortcode forms in the pop-up (falls back to form.php without JavaScript). */
function modal_attrs(string $formName, string $title, int $memberId = 0): string {
    $href = site_url('form.php?name=' . urlencode($formName) . ($memberId ? '&member=' . $memberId : ''));
    return 'href="' . e($href) . '" data-modal-form="' . e($formName) . '" data-modal-title="' . e($title) . '"'
         . ($memberId ? ' data-member-id="' . $memberId . '"' : '');
}

/**
 * Attributes for every "Members - Join Today" / "Get Listed Today" button on the website:
 * they open the membership plans page, where the visitor picks a plan and then signs up.
 */
function join_attrs(): string {
    return 'href="' . e(site_url('membership-plans.php')) . '"';
}

/** "SELECT PLAN" button: opens the full sign-up page with the chosen plan attached. */
function plan_attrs(string $planKey, string $planName): string {
    global $site;
    $plan=plan_by_key($planKey);
    if (!$plan || !empty($plan['settings']['signup_disabled'])) return 'href="#" aria-disabled="true" tabindex="-1"';
    return 'href="' . e(site_url('create-account.php?plan=' . urlencode($planKey))) . '"';
}

/**
 * Print everything above the page content.
 * $page keys: title (string), active (nav key), description (string), body_class (string).
 */
function render_header(array $page = []): void {
    global $site, $pdo;
    $builderPage = null;
    if (!empty($page['builder_page'])) {
        require_once __DIR__ . '/../../includes/web_pages.php';
        $builderPage = web_page_builtin_record($pdo, $page['builder_page']);
        if (!empty($builderPage['seo_title'])) $page['title'] = $builderPage['seo_title'];
        if (!empty($builderPage['seo_description'])) $page['description'] = $builderPage['seo_description'];
    }
    $title  = ($page['title'] ?? '') !== '' ? $page['title'] . ' | ' . $site['name'] : $site['name'] . ' - ' . $site['tagline'];
    $active = $page['active'] ?? '';
    $member = current_member();
    $memberAccount = $member ? member_account_data() : null;
    $memberPortal = !empty($page['member_portal']) && $memberAccount !== null;
    $memberSection = $page['member_section'] ?? '';
    $memberPlanSettings = (array)($memberAccount['plan_settings'] ?? []);
    $customMemberMenu = $memberAccount ? member_dashboard_menu_items($GLOBALS['pdo'], (string)($memberPlanSettings['dashboard_menu'] ?? '')) : [];
    $showContactDetails = !empty($memberPlanSettings['dashboard_manage']) && !empty($memberPlanSettings['dashboard_contact']);
    $showProfilePhoto = !empty($memberPlanSettings['dashboard_manage']) && (!empty($memberPlanSettings['dashboard_photo']) || !empty($memberPlanSettings['dashboard_logo']) || !empty($memberPlanSettings['dashboard_cover']));
    $showListingDetails = !empty($memberPlanSettings['dashboard_manage']) && !empty($memberPlanSettings['dashboard_additional']);
    $showAboutMember = !empty($memberPlanSettings['dashboard_manage']) && !empty($memberPlanSettings['dashboard_about']);
    $showManageListing = $showContactDetails || $showProfilePhoto || $showListingDetails || $showAboutMember;
    $GLOBALS['member_portal_page'] = $memberPortal;
    $forms  = $site['forms'];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <meta name="description" content="<?= e($page['description'] ?? ($site['name'] . ' - ' . $site['tagline'])) ?>">
    <link rel="icon" type="image/svg+xml" href="<?= e(asset_url('images/logo.svg')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?= e(asset_url('css/website.css') . '?v=' . filemtime(__DIR__ . '/../assets/css/website.css')) ?>">
    <?php if ($memberAccount): ?><link rel="stylesheet" href="<?= e(asset_url('css/member-account.css') . '?v=' . filemtime(__DIR__ . '/../assets/css/member-account.css')) ?>"><?php endif; ?>
    <?= $page['extra_head'] ?? '' ?>
</head>
<body class="<?= e(trim(($page['body_class'] ?? '') . ($memberPortal ? ' member-portal' : ''))) ?>">
<?php if (!$memberPortal && !empty($_SESSION['admin_id']) && !empty($_SESSION['admin_website_preview'])): ?>
<style>
.admin-preview-rail{position:fixed;z-index:9998;left:0;top:0;bottom:0;width:56px;background:#202a39;color:#fff;display:flex;flex-direction:column;align-items:center;gap:10px;padding:14px 5px;box-shadow:2px 0 8px #0002}.admin-preview-rail a{width:42px;height:42px;border-radius:4px;background:#2d394b;color:#8ea6c5;display:grid;place-items:center;text-decoration:none;font-size:17px;transition:background .15s,color .15s}.admin-preview-rail a:hover,.admin-preview-rail a.is-active{background:#08c7b5;color:#fff}.admin-preview-rail .rail-spacer{flex:1}.admin-preview-rail~.site-header,.admin-preview-rail~.topnav,.admin-preview-rail~main,.admin-preview-rail~footer{margin-left:56px}.admin-preview-rail~main .member-portal-shell{margin-left:0}@media(max-width:650px){.admin-preview-rail{width:42px;gap:7px;padding-inline:4px}.admin-preview-rail a{width:34px;height:34px}.admin-preview-rail~.site-header,.admin-preview-rail~.topnav,.admin-preview-rail~main,.admin-preview-rail~footer{margin-left:42px}}
</style>
<aside class="admin-preview-rail" aria-label="Administrator preview toolbar">
    <a href="<?= e($config['base_url']) ?>/admin/dashboard.php" title="Admin Dashboard" aria-label="Admin dashboard"><i class="fa fa-bars"></i></a>
    <a href="<?= e(site_url('index.php')) ?>" title="Public Website Home" aria-label="Public website home"><i class="fa fa-home"></i></a>
    <a href="<?= e($config['base_url']) ?>/admin/member-categories.php" title="Member Categories" aria-label="Member categories"><i class="fa fa-folder-open-o"></i></a>
    <a href="<?= e($config['base_url']) ?>/admin/toolbox/form-manager/index.php" title="Form Manager" aria-label="Form manager"><i class="fa fa-pencil"></i></a>
    <a href="<?= e(site_url('search.php')) ?>" title="Search Directory" aria-label="Search directory"><i class="fa fa-search-plus"></i></a>
    <a href="<?= e(site_url('contact.php')) ?>" title="Contact Us" aria-label="Contact us"><i class="fa fa-comments"></i></a>
    <a href="<?= e($config['base_url']) ?>/admin/toolbox/widget-manager/index.php" title="Widget Manager" aria-label="Widget manager"><i class="fa fa-paint-brush"></i></a>
    <span class="rail-spacer"></span>
    <a href="" title="Refresh Website" aria-label="Refresh website"><i class="fa fa-refresh"></i></a>
    <a href="<?= e($config['base_url']) ?>/admin/preview-exit.php" title="Close Admin Preview" aria-label="Close admin preview"><i class="fa fa-times"></i></a>
</aside>
<?php endif; ?>
<a class="skip-link" href="#main">Skip to content</a>

<?php
if ($page['show_header'] ?? true) {
    $GLOBALS['public_site_header_context'] = [$member, $memberAccount, false, [], $active];
    $headerWidget = $memberPortal ? '' : render_database_widget($pdo, 'Public Site Header');
    if ($headerWidget !== '') echo $headerWidget;
    else render_public_header($member, $memberAccount, $memberPortal, $customMemberMenu, $active);
}
?>
<main id="main">
<?php if ($builderPage && ($builderPage['content'] !== '' || $builderPage['heading'] !== '' || $builderPage['subtitle'] !== '' || $builderPage['hero_title'] !== '' || $builderPage['hero_text'] !== '' || $builderPage['hero_image'] !== '')): ?>
    <section class="container content-page wp-public<?= $builderPage['page_type'] === 'landing' ? ' wp-public-landing' : '' ?>">
        <?php if ($builderPage['hero_title'] !== '' || $builderPage['hero_text'] !== '' || $builderPage['hero_image'] !== ''): ?>
            <div class="wp-public-hero">
                <?php if (web_page_safe_url($builderPage['hero_image'])): ?><img src="<?=e($builderPage['hero_image'])?>" alt=""><?php endif; ?>
                <?php if ($builderPage['hero_title'] !== ''): ?><p class="wp-public-hero-title"><?=e($builderPage['hero_title'])?></p><?php endif; ?>
                <?php if ($builderPage['hero_text'] !== ''): ?><p><?=e($builderPage['hero_text'])?></p><?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($builderPage['heading'] !== ''): ?><h2><?=e($builderPage['heading'])?></h2><?php endif; ?>
        <?php if ($builderPage['subtitle'] !== ''): ?><p class="wp-public-subtitle"><?=e($builderPage['subtitle'])?></p><?php endif; ?>
        <?php if ($builderPage['content'] !== ''): ?><div class="wp-public-body"><?=web_page_render_body($builderPage['content'])?></div><?php endif; ?>
    </section>
<?php endif; ?>
<?php if ($memberPortal): ?>
<div class="member-portal-shell">
    <nav class="member-portal-rail" aria-label="Member quick navigation">
        <a href="<?= e(site_url('member-dashboard.php')) ?>" title="Member dashboard" aria-label="Member dashboard"><i class="fa fa-bars" aria-hidden="true"></i></a>
        <a href="<?= e(site_url('member-dashboard.php')) ?>" title="Home" aria-label="Home"><i class="fa fa-home" aria-hidden="true"></i></a>
        <?php if ($memberSection !== 'change-plan' && $showManageListing): ?><a href="<?= e(site_url($showContactDetails ? 'contact-details.php' : ($showProfilePhoto ? 'profile-photo.php' : ($showListingDetails ? 'listing-details.php' : 'about-member.php')))) ?>" title="Manage listing" aria-label="Manage listing"><i class="fa fa-folder-open-o" aria-hidden="true"></i></a><?php endif; ?>
        <?php if ($memberSection !== 'change-plan' && $showListingDetails): ?><a href="<?= e(site_url('listing-details.php')) ?>" title="Listing details" aria-label="Listing details"><i class="fa fa-code" aria-hidden="true"></i></a><?php endif; ?>
        <a href="<?= e(site_url('search.php')) ?>" title="Search directory" aria-label="Search directory"><i class="fa fa-search" aria-hidden="true"></i></a>
        <a href="<?= e(site_url('blog.php')) ?>" title="Community articles" aria-label="Community articles"><i class="fa fa-comments" aria-hidden="true"></i></a>
        <a href="<?= e(site_url('blog.php')) ?>" title="Write articles" aria-label="Write articles"><i class="fa fa-pencil" aria-hidden="true"></i></a>
        <a href="<?= e(site_url('member-billing.php')) ?>" title="Account" aria-label="Account"><i class="fa fa-user" aria-hidden="true"></i></a>
        <span class="rail-spacer"></span>
        <a href="<?= e(site_url('member-dashboard.php')) ?>" title="Refresh dashboard" aria-label="Refresh dashboard"><i class="fa fa-refresh" aria-hidden="true"></i></a>
        <a href="<?= e(site_url('logout.php')) ?>" title="Log out" aria-label="Log out"><i class="fa fa-times" aria-hidden="true"></i></a>
    </nav>
    <aside class="member-portal-sidebar" aria-label="Member account navigation">
        <div class="member-profile-card">
            <strong class="member-sidebar-name"><?= e($memberAccount['display_name'] ?: 'Member') ?></strong>
            <?php if ($memberAccount['profile_photo'] !== ''): ?>
                <img class="member-sidebar-avatar" src="<?= e(site_url($memberAccount['profile_photo'])) ?>" alt="Profile photo">
            <?php else: ?>
                <span class="member-sidebar-avatar member-avatar-placeholder"><i class="fa fa-user"></i></span>
            <?php endif; ?>
            <a class="member-public-link" href="<?= e(site_url('search.php?listing=' . (int)$memberAccount['user_id'])) ?>" target="_blank" rel="noopener">View Public Listing <i class="fa fa-external-link"></i></a>
            <span>Member ID #<?= (int)$memberAccount['user_id'] ?></span>
            <span>Plan: <?= e($memberAccount['plan_name']) ?></span>
            <a class="member-change-plan" href="<?= e(site_url('member-change-plan.php')) ?>">Change Membership Plan</a>
        </div>
        <nav class="member-sidebar-links" aria-label="Account sections">
            <a class="<?= $memberSection === 'dashboard' ? 'is-active' : '' ?>" href="<?= e(site_url('member-dashboard.php')) ?>"><i class="fa fa-home"></i> My Dashboard</a>
            <?php if ($memberSection !== 'change-plan' && $showManageListing): $listingOpen=in_array($memberSection, ['contact','profile','listing','about'], true); ?><button class="member-sidebar-group-toggle <?= $listingOpen ? 'is-active' : '' ?>" type="button" aria-expanded="<?= $listingOpen ? 'true' : 'false' ?>" aria-controls="memberListingLinks"><i class="fa fa-list-alt"></i> Manage Listing <i class="fa fa-angle-down"></i></button>
            <div id="memberListingLinks" class="member-sidebar-submenu" <?= $listingOpen ? '' : 'hidden' ?>>
            <?php if ($showContactDetails): ?><a class="member-sidebar-subitem" href="<?= e(site_url('contact-details.php')) ?>">- Basic Information</a><?php endif; ?>
            <?php if ($showProfilePhoto): ?><a class="member-sidebar-subitem" href="<?= e(site_url('profile-photo.php')) ?>">- Profile Photo</a><?php endif; ?>
            <?php if ($showListingDetails): ?><a class="member-sidebar-subitem" href="<?= e(site_url('listing-details.php')) ?>">- Additional Details</a><?php endif; ?>
            <?php if ($showAboutMember): ?><a class="member-sidebar-subitem" href="<?= e(site_url('about-member.php')) ?>">- About Me</a><?php endif; ?></div><?php endif; ?>
            <?php if(!empty($memberPlanSettings['dashboard_manage_leads'])): ?><a href="<?=e(site_url('member-leads.php'))?>"><i class="fa fa-check-square-o"></i> Manage Leads</a><?php endif; ?>
            <?php if(!empty($memberPlanSettings['sub_accounts'])): ?><a href="<?=e(site_url('member-subaccounts.php'))?>"><i class="fa fa-users"></i> Sub Accounts</a><?php endif; ?>
            <span><i class="fa fa-star-o"></i> Manage Reviews</span>
            <?php if(!empty($memberPlanSettings['bookmark_favorites'])): ?><a href="<?=e(site_url('member-favorites.php'))?>"><i class="fa fa-bookmark"></i> My Favorites</a><?php endif; ?>
            <?php if(!empty($memberPlanSettings['dashboard_publish'])): ?><a href="<?= e(site_url('member-posts.php')) ?>"><i class="fa fa-pencil"></i> Publish Content</a><?php endif; ?>
            <?php if(!empty($memberPlanSettings['dashboard_toolkit'])): ?><a href="<?=e(site_url('member-toolkit.php'))?>"><i class="fa fa-briefcase"></i> Business Toolkit</a><?php endif; ?>
            <?php if(!empty($memberPlanSettings['dashboard_account'])): $accountOpen=in_array($memberSection, ['billing','change-password'], true); ?><button class="member-sidebar-group-toggle <?= $accountOpen ? 'is-active' : '' ?>" type="button" aria-expanded="<?= $accountOpen ? 'true' : 'false' ?>" aria-controls="memberAccountLinks"><i class="fa fa-cog"></i> Account <i class="fa fa-angle-down"></i></button>
            <div id="memberAccountLinks" class="member-sidebar-submenu" <?= $accountOpen ? '' : 'hidden' ?>>
            <?php if(!empty($memberPlanSettings['dashboard_billing'])): ?><a class="member-sidebar-subitem" href="<?= e(site_url('member-billing.php')) ?>">- Billing Information</a><?php endif; ?>
            <a class="member-sidebar-subitem" href="<?= e(site_url('member-dashboard.php#account-details')) ?>">- Manage Account</a>
            <a class="member-sidebar-subitem" href="<?= e(site_url('member-change-password.php')) ?>">- Change Password</a>
            <a class="member-sidebar-subitem" href="<?= e(site_url('contact.php')) ?>">- Contact Us</a>
            <a class="member-sidebar-subitem" href="<?= e(site_url('logout.php')) ?>">- Logout</a></div><?php endif; ?>
        </nav>
    </aside>
    <div class="member-portal-main">
        <?php if (!in_array($memberSection, ['change-plan','change-password'], true) && $showManageListing): ?><nav class="member-section-tabs" aria-label="Member profile sections">
            <?php if ($showContactDetails): ?><a class="<?= $memberSection === 'contact' ? 'is-active' : '' ?>" href="<?= e(site_url('contact-details.php')) ?>"><i class="fa fa-info-circle"></i> Contact Details</a><?php endif; ?>
            <?php if ($showProfilePhoto): ?><a class="<?= $memberSection === 'profile' ? 'is-active' : '' ?>" href="<?= e(site_url('profile-photo.php')) ?>"><i class="fa fa-info-circle"></i> Profile Photo</a><?php endif; ?>
            <?php if ($showListingDetails): ?><a class="<?= $memberSection === 'listing' ? 'is-active' : '' ?>" href="<?= e(site_url('listing-details.php')) ?>"><i class="fa fa-check-circle-o"></i> Listing Details</a><?php endif; ?>
            <?php if ($showAboutMember): ?><a class="<?= $memberSection === 'about' ? 'is-active' : '' ?>" href="<?= e(site_url('about-member.php')) ?>"><i class="fa fa-info-circle"></i> About Me</a><?php endif; ?>
        </nav><?php endif; ?>
<?php endif; ?>
<?php
}

function render_public_header(?array $member, ?array $memberAccount, bool $memberPortal = false, array $customMemberMenu = [], string $active = ''): void {
    global $site, $pdo;
    ?>
<!-- Logo + contact actions -->
<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="<?= e(site_url('index.php')) ?>">
            <img src="<?= e(asset_url('images/logo.svg')) ?>" alt="" width="52" height="52">
            <span class="brand-text"><strong><?= e($site['name']) ?></strong><small><?= e($site['tagline']) ?></small></span>
        </a>
        <div class="header-actions">
            <?php if ($memberPortal): ?>
                <div class="member-account-menu">
                    <button class="member-account-toggle" type="button" aria-expanded="false" aria-controls="memberAccountDropdown">
                        <i class="fa fa-user-circle-o"></i> Welcome, <?= e($memberAccount['first_name'] ?: 'Member') ?> <i class="fa fa-angle-down"></i>
                    </button>
                    <div class="member-account-dropdown" id="memberAccountDropdown">
                        <?php if ($memberAccount['profile_photo'] !== ''): ?><img class="member-dropdown-photo" src="<?= e(site_url($memberAccount['profile_photo'])) ?>" alt="Profile photo"><?php else: ?><i class="fa fa-user-circle-o member-dropdown-placeholder"></i><?php endif; ?>
                        <strong><?= e($memberAccount['display_name']) ?></strong>
                        <small><?= e($memberAccount['email']) ?></small>
                        <p>Status: <?= (int)$memberAccount['active'] === (int)$site['member_active'] ? 'Active' : 'Inactive' ?></p>
                        <p>Plan: <?= e($memberAccount['plan_name']) ?></p>
                        <a href="<?= e(site_url('search.php?listing=' . (int)$memberAccount['user_id'])) ?>">View Listing</a>
                        <a href="<?= e(site_url('member-dashboard.php')) ?>">Dashboard</a>
                        <a href="<?= e(site_url('logout.php')) ?>">Logout</a>
                    </div>
                </div>
            <?php else: ?>
            <a class="hdr-link hdr-phone" href="tel:<?= e(preg_replace('/[^0-9+]/', '', $site['phone'])) ?>"><?= e($site['phone']) ?></a>
            <?php
            $headerMiniMenu='';
            if(isset($pdo)&&$pdo instanceof PDO){require_once __DIR__.'/../../includes/menu_manager.php';ensure_menu_manager_defaults($pdo);$headerMiniMenu=render_database_menu($pdo,'header_mini_nav');}
            if(!$member && $headerMiniMenu!==''):
            ?><div class="header-mini-nav"><?=$headerMiniMenu?></div><?php else: ?>
            <a class="hdr-link" href="<?= e(site_url('contact.php')) ?>"><i class="fa fa-envelope-o"></i> Contact</a>
            <?php if ($member && $memberAccount): ?>
                <div class="member-account-menu">
                    <button class="member-account-toggle" type="button" aria-expanded="false" aria-controls="memberAccountDropdown">
                        <?php if ($memberAccount['profile_photo'] !== ''): ?><img src="<?= e(site_url($memberAccount['profile_photo'])) ?>" alt=""><?php else: ?><i class="fa fa-user-circle-o"></i><?php endif; ?>
                        Welcome, <?= e($memberAccount['first_name']) ?> <i class="fa fa-angle-down"></i>
                    </button>
                    <div class="member-account-dropdown" id="memberAccountDropdown">
                        <?php if ($memberAccount['profile_photo'] !== ''): ?><img class="member-dropdown-photo" src="<?= e(site_url($memberAccount['profile_photo'])) ?>" alt="Profile photo"><?php else: ?><i class="fa fa-user-circle-o member-dropdown-placeholder"></i><?php endif; ?>
                        <strong><?= e($memberAccount['display_name']) ?></strong>
                        <small><?= e($memberAccount['email']) ?></small>
                        <p>Status: <?= (int)$memberAccount['active'] === (int)$site['member_active'] ? 'Active' : 'Inactive' ?></p>
                        <p>Plan: <?= e($memberAccount['plan_name']) ?></p>
                        <a href="<?= e(site_url('search.php?listing=' . (int)$memberAccount['user_id'])) ?>">View Listing</a>
                        <a href="<?= e(site_url('member-dashboard.php')) ?>">Dashboard</a>
                        <a href="<?= e(site_url('logout.php')) ?>">Logout</a>
                    </div>
                </div>
            <?php else: ?>
                <a class="hdr-link" href="<?= e(site_url('member-login.php')) ?>"><i class="fa fa-sign-in"></i> Login</a>
            <?php endif; ?>
            <a class="btn btn-join" <?= join_attrs() ?>><i class="fa fa-plus-circle"></i> Members &ndash; Join Today</a>
            <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</header>

<!-- Dark navigation bar: full-width links on desktop, hamburger on small screens -->
<nav class="topnav" aria-label="Main navigation">
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="navList" aria-label="Open menu"><i class="fa fa-bars"></i></button>
    <?php
    if ($customMemberMenu) {
        echo '<ul class="nav-list" id="navList">';
        foreach ($customMemberMenu as $menuItem) { $href=member_menu_href((string)$menuItem['menu_link']); $target=(string)$menuItem['menu_target']==='_blank'?'_blank':'_self'; echo '<li><a href="'.e($href).'" target="'.e($target).'" rel="'.e((string)($menuItem['menu_rel'] ?: ($target==='_blank'?'noopener noreferrer':''))).'">'.e((string)$menuItem['menu_name']).'</a></li>'; }
        echo '</ul>';
    } else {
        $mainMenuHtml=''; if(isset($pdo)&&$pdo instanceof PDO){require_once __DIR__.'/../../includes/menu_manager.php';$mainMenuHtml=render_database_menu($pdo,'main_menu');}
        if($mainMenuHtml!=='') { $mainMenuInner=preg_replace('#^.*?<ul[^>]*>(.*)</ul></nav>$#s','$1',$mainMenuHtml); echo '<ul class="nav-list" id="navList">'.$mainMenuInner.'</ul>'; }
        else { echo '<ul class="nav-list" id="navList">'; foreach (site_nav() as $key => $item) echo '<li><a href="'.e(site_url($item[1])).'" class="'.($active === $key ? 'is-active' : '').'">'.e($item[0]).'</a></li>'; echo '</ul>'; }
    }
    ?>
</nav>
<?php
}

function render_public_footer(): void {
    global $site, $pdo;
    $forms = $site['forms'];
    $footerMenuGroups=[];
    if(isset($pdo)&&$pdo instanceof PDO){require_once __DIR__.'/../../includes/menu_manager.php';ensure_menu_manager_defaults($pdo);$footerMenuGroups=menu_manager_footer_groups($pdo);}
    $hasAboutGroup = false;
    foreach ($footerMenuGroups as $group) {
        if (strtolower(trim((string)$group['menu_name'])) === 'about') $hasAboutGroup = true;
    }
    ?>
<footer class="site-footer">
    <div class="container">
        <div class="footer-grid">
            <?php if (!$hasAboutGroup): ?><div class="footer-about">
                <h4>About</h4>
                <p>Finding members is easy with <?= e($site['name']) ?>. Easily connect with members in your area. For members, our website is a powerful tool for attracting more customers.</p>
            </div><?php endif; ?>
            <?php if ($footerMenuGroups): foreach ($footerMenuGroups as $footerGroup):
                $isAbout = strtolower(trim((string)$footerGroup['menu_name'])) === 'about';
                $hasLink = !in_array(trim((string)$footerGroup['menu_link']), ['', '#'], true);
            ?>
            <div class="footer-menu-column<?= $isAbout ? ' footer-about' : '' ?>">
                <h4><?php if ($hasLink): render_footer_menu_link($footerGroup); else: ?><?= e((string)$footerGroup['menu_name']) ?><?php endif; ?></h4>
                <?php if ($isAbout): ?>
                    <p>Finding members is easy with <?= e($site['name']) ?>. Easily connect with members in your area. For members, our website is a powerful tool for attracting more customers.</p>
                <?php endif; ?>
                <?php render_footer_menu_links($footerGroup['children']); ?>
            </div>
            <?php endforeach; else: ?>
            <div><h4>Website</h4><ul><li><a href="<?=e(site_url('how-it-works.php'))?>">How It Works</a></li><li><a href="<?=e(site_url('contact.php'))?>">Contact Us</a></li></ul></div>
            <div><h4>Search</h4><ul><li><a href="<?=e(site_url('search.php'))?>">Browse Directory</a></li><li><a href="<?=e(site_url('index.php#search'))?>">Search by Category</a></li></ul></div>
            <div><h4>Support</h4><ul><li><a href="<?=e(site_url('member-login.php'))?>">Member Login</a></li><li><a href="<?=e(site_url('member-forgot-password.php'))?>">Reset Password</a></li></ul></div>
            <?php endif; ?>
        </div>
        <div class="footer-cta">
            <a class="footer-mail" <?= modal_attrs($forms['newsletter'], 'Join Our Newsletter') ?> aria-label="Join our newsletter"><i class="fa fa-envelope-o"></i></a>
            <a class="btn btn-footer-join" <?= join_attrs() ?>><i class="fa fa-plus-circle"></i> Members &ndash; Join Today</a>
        </div>
        <p class="copyright">&copy; <?= date('Y') ?> <?= e($site['name']) ?> <span>All Rights Reserved</span>
            <a href="#" data-modal-static="terms">Terms of Use</a> <a href="#" data-modal-static="privacy">Privacy Policy</a></p>
    </div>
</footer>

<?php
}

function render_public_layout_shortcodes(string $content): string {
    return preg_replace_callback('/\[public_site_(header|footer)\]/', static function (array $match): string {
        ob_start();
        if ($match[1] === 'header') {
            if (isset($GLOBALS['public_site_header_context'])) {
                render_public_header(...$GLOBALS['public_site_header_context']);
            } else {
                $member = current_member();
                render_public_header($member, $member ? member_account_data() : null);
            }
        } else {
            render_public_footer();
        }
        return ob_get_clean();
    }, $content);
}

function render_footer_menu_links(array $items): void {
    if (!$items) return;
    ?>
    <ul>
        <?php foreach ($items as $item): ?>
            <li><?php render_footer_menu_link($item); ?><?php render_footer_menu_links($item['children']); ?></li>
        <?php endforeach; ?>
    </ul>
    <?php
}

function render_footer_menu_link(array $item): void {
    $url = trim((string)$item['menu_link']);
    $target = $item['menu_target'] === '_blank' ? '_blank' : '_self';
    $rel = trim((string)$item['menu_rel'] . ($target === '_blank' ? ' noopener noreferrer' : ''));
    ?><a href="<?= e($url !== '' ? member_menu_href($url) : '#') ?>" target="<?= $target ?>"<?= $rel !== '' ? ' rel="' . e($rel) . '"' : '' ?>><?= e((string)$item['menu_name']) ?></a><?php
}

/** Print the footer, the pop-up window and the scripts. */
function render_footer(bool $showFooter = true): void {
    global $site, $pdo;
    $websiteJsPath = __DIR__ . '/../assets/js/website.js';
    $websiteJsVersion = is_file($websiteJsPath) ? (string)filemtime($websiteJsPath) : '1';
    ?>
<?php if (!empty($GLOBALS['member_portal_page'])): ?></div></div><?php endif; ?>
</main>

<?php
if ($showFooter) {
    $footerWidget = render_database_widget($pdo, 'Public Site Footer');
    if ($footerWidget !== '') echo $footerWidget;
    else render_public_footer();
}
?>

<!-- Pop-up window used by every shortcode form and the small info notices -->
<div class="mjd-modal" id="mjdModal" hidden>
    <div class="mjd-modal-backdrop" data-close></div>
    <div class="mjd-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="mjdModalTitle">
        <button class="mjd-modal-close" type="button" data-close aria-label="Close">&times;</button>
        <h2 id="mjdModalTitle"></h2>
        <div class="mjd-modal-body"></div>
    </div>
</div>

<!-- Static notices (text only) -->
<template id="tpl-terms"><p>By using <?= e($site['name']) ?> you agree to use the directory lawfully and to provide accurate information when you register or contact a member. Listings are provided by members; please verify details before you rely on them.</p></template>
<template id="tpl-privacy"><p>We only collect the details you type into our forms (for example name, email and message) so that members and our team can reply to you. We do not sell your information.</p></template>


<script>window.MJD = { formEndpoint: <?= json_encode(site_url('form-submit.php')) ?>, suggestionsUrl: <?= json_encode(site_url('suggestions.php')) ?>, websiteBase: <?= json_encode(rtrim(site_url(), '/')) ?> };</script>
<script src="<?= e(asset_url('js/website.js') . '?v=' . $websiteJsVersion) ?>"></script>
<?php if (current_member()): ?><script>
document.addEventListener('DOMContentLoaded',function(){
 const toggle=document.querySelector('.member-account-toggle');
 const menu=document.querySelector('.member-account-dropdown');
 if(toggle&&menu){toggle.addEventListener('click',function(){const open=menu.classList.toggle('is-open');toggle.setAttribute('aria-expanded',open?'true':'false');});document.addEventListener('click',function(e){if(!e.target.closest('.member-account-menu')){menu.classList.remove('is-open');toggle.setAttribute('aria-expanded','false');}});}
});
</script><?php endif; ?>
<?php if (!empty($GLOBALS['member_portal_page'])): ?><script>
document.addEventListener('DOMContentLoaded',function(){
 document.querySelectorAll('.member-sidebar-group-toggle').forEach(function(toggle){
  toggle.addEventListener('click',function(){
   var submenu=document.getElementById(toggle.getAttribute('aria-controls'));
   if(!submenu)return;
   var expanded=toggle.getAttribute('aria-expanded')==='true';
   toggle.setAttribute('aria-expanded',expanded?'false':'true');
   submenu.hidden=expanded;
  });
 });
});
</script><?php endif; ?>
</body>
</html>
<?php
}
