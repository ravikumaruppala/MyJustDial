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

/** "SELECT PLAN" button: opens the sign-up form in the pop-up with the chosen plan attached. */
function plan_attrs(string $planKey, string $planName): string {
    global $site;
    $plan=plan_by_key($planKey);
    if (!$plan || !empty($plan['settings']['signup_disabled'])) return 'href="#" aria-disabled="true" tabindex="-1"';
    $checkout = (($plan['settings']['signup_form']??'')==='checkout_free_form' || ((float)$plan['monthly']<=0 && (float)$plan['yearly']<=0)) ? 'checkout_free_form' : 'checkout_paid_form';
    return 'href="' . e(site_url('create-account.php?plan=' . urlencode($planKey) . '&form=' . urlencode($checkout))) . '"';
}

/**
 * Print everything above the page content.
 * $page keys: title (string), active (nav key), description (string), body_class (string).
 */
function render_header(array $page = []): void {
    global $site;
    $title  = ($page['title'] ?? '') !== '' ? $page['title'] . ' | ' . $site['name'] : $site['name'] . ' - ' . $site['tagline'];
    $active = $page['active'] ?? '';
    $member = current_member();
    $memberAccount = $member ? member_account_data() : null;
    $memberPortal = !empty($page['member_portal']) && $memberAccount !== null;
    $memberSection = $page['member_section'] ?? '';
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
    <link rel="stylesheet" href="<?= e(asset_url('css/website.css')) ?>">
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
        </div>
    </div>
</header>

<!-- Dark navigation bar: full-width links on desktop, hamburger on small screens -->
<nav class="topnav" aria-label="Main navigation">
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="navList" aria-label="Open menu"><i class="fa fa-bars"></i></button>
    <ul class="nav-list" id="navList">
        <?php foreach (site_nav() as $key => $item): ?>
            <li><a href="<?= e(site_url($item[1])) ?>" class="<?= $active === $key ? 'is-active' : '' ?>"><?= e($item[0]) ?></a></li>
        <?php endforeach; ?>
    </ul>
</nav>
<main id="main">
<?php if ($memberPortal): ?>
<div class="member-portal-shell">
    <nav class="member-portal-rail" aria-label="Member quick navigation">
        <a href="<?= e(site_url('member-dashboard.php')) ?>" title="Member dashboard" aria-label="Member dashboard"><i class="fa fa-bars" aria-hidden="true"></i></a>
        <a href="<?= e(site_url('member-dashboard.php')) ?>" title="Home" aria-label="Home"><i class="fa fa-home" aria-hidden="true"></i></a>
        <a href="<?= e(site_url('contact-details.php')) ?>" title="Manage listing" aria-label="Manage listing"><i class="fa fa-folder-open-o" aria-hidden="true"></i></a>
        <a href="<?= e(site_url('listing-details.php')) ?>" title="Listing details" aria-label="Listing details"><i class="fa fa-code" aria-hidden="true"></i></a>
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
            <?php if ($memberAccount['profile_photo'] !== ''): ?>
                <img class="member-sidebar-avatar" src="<?= e(site_url($memberAccount['profile_photo'])) ?>" alt="Profile photo">
            <?php else: ?>
                <span class="member-sidebar-avatar member-avatar-placeholder"><i class="fa fa-user"></i></span>
            <?php endif; ?>
            <a class="member-public-link" href="<?= e(site_url('search.php?listing=' . (int)$memberAccount['user_id'])) ?>" target="_blank" rel="noopener">View Public Listing <i class="fa fa-external-link"></i></a>
            <span>Member ID #<?= (int)$memberAccount['user_id'] ?></span>
            <span>Plan: <?= e($memberAccount['plan_name']) ?></span>
            <a class="member-change-plan" href="<?= e(site_url('member-billing.php')) ?>">Change Membership Plan</a>
        </div>
        <nav class="member-sidebar-links" aria-label="Account sections">
            <a class="<?= $memberSection === 'dashboard' ? 'is-active' : '' ?>" href="<?= e(site_url('member-dashboard.php')) ?>"><i class="fa fa-home"></i> My Dashboard</a>
            <a class="<?= in_array($memberSection, ['contact','profile','listing','about'], true) ? 'is-active' : '' ?>" href="<?= e(site_url('contact-details.php')) ?>"><i class="fa fa-list-alt"></i> Manage Listing <i class="fa fa-angle-down"></i></a>
            <a class="member-sidebar-subitem" href="<?= e(site_url('contact-details.php')) ?>">- Basic Information</a>
            <span><i class="fa fa-check-square-o"></i> Manage Leads</span>
            <span><i class="fa fa-star-o"></i> Manage Reviews</span>
            <span><i class="fa fa-bookmark"></i> My Favorites</span>
            <a href="<?= e(site_url('blog.php')) ?>"><i class="fa fa-pencil"></i> Community Articles</a>
            <a href="<?= e(site_url('member-billing.php')) ?>"><i class="fa fa-cog"></i> Account</a>
        </nav>
    </aside>
    <div class="member-portal-main">
        <nav class="member-section-tabs" aria-label="Member profile sections">
            <a class="<?= $memberSection === 'contact' ? 'is-active' : '' ?>" href="<?= e(site_url('contact-details.php')) ?>"><i class="fa fa-info-circle"></i> Contact Details</a>
            <a class="<?= $memberSection === 'profile' ? 'is-active' : '' ?>" href="<?= e(site_url('profile-photo.php')) ?>"><i class="fa fa-info-circle"></i> Profile Photo</a>
            <a class="<?= $memberSection === 'listing' ? 'is-active' : '' ?>" href="<?= e(site_url('listing-details.php')) ?>"><i class="fa fa-check-circle-o"></i> Listing Details</a>
            <a class="<?= $memberSection === 'about' ? 'is-active' : '' ?>" href="<?= e(site_url('about-member.php')) ?>"><i class="fa fa-info-circle"></i> About Me</a>
        </nav>
<?php endif; ?>
<?php
}

/** Print the footer, the pop-up window and the scripts. */
function render_footer(): void {
    global $site;
    $forms = $site['forms'];
    $websiteJsPath = __DIR__ . '/../assets/js/website.js';
    $websiteJsVersion = is_file($websiteJsPath) ? (string)filemtime($websiteJsPath) : '1';
    ?>
<?php if (!empty($GLOBALS['member_portal_page'])): ?></div></div><?php endif; ?>
</main>

<footer class="site-footer">
    <div class="container">
        <div class="footer-grid">
            <div class="footer-about">
                <h4>About</h4>
                <p>Finding members is easy with <?= e($site['name']) ?>. Easily connect with members in your area. For members, our website is a powerful tool for attracting more customers.</p>
            </div>
            <div>
                <h4>Website</h4>
                <ul>
                    <li><a href="<?= e(site_url('how-it-works.php')) ?>">How It Works</a></li>
                    <li><a href="<?= e(site_url('contact.php')) ?>">Contact Us</a></li>
                </ul>
            </div>
            <div>
                <h4>Search</h4>
                <ul>
                    <li><a href="<?= e(site_url('search.php')) ?>">Browse Directory</a></li>
                    <li><a href="<?= e(site_url('index.php#search')) ?>">Search by Category</a></li>
                </ul>
            </div>
            <div>
                <h4>Support</h4>
                <ul>
                    <li><a href="<?= e(site_url('member-login.php')) ?>">Member Login</a></li>
                    <li><a href="<?= e(site_url('member-forgot-password.php')) ?>">Reset Password</a></li>
                </ul>
            </div>
        </div>
        <div class="footer-cta">
            <a class="footer-mail" <?= modal_attrs($forms['newsletter'], 'Join Our Newsletter') ?> aria-label="Join our newsletter"><i class="fa fa-envelope-o"></i></a>
            <a class="btn btn-footer-join" <?= join_attrs() ?>><i class="fa fa-plus-circle"></i> Members &ndash; Join Today</a>
        </div>
        <p class="copyright">&copy; <?= date('Y') ?> <?= e($site['name']) ?> <span>All Rights Reserved</span>
            <a href="#" data-modal-static="terms">Terms of Use</a> <a href="#" data-modal-static="privacy">Privacy Policy</a></p>
    </div>
</footer>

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
</body>
</html>
<?php
}
