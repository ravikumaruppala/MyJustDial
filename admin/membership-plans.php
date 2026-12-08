<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/membership_plans.php';
$site = require __DIR__ . '/../website/config/site.php';
membership_plan_seed_from_config($pdo, $site['plans']);
$activeMenu = 'membership-plans';
$pageTitle = 'Membership Plans';
$id = max(0, (int)($_GET['id'] ?? 0));
$tab = (string)($_GET['tab'] ?? 'signups');
$tabs = ['signups' => 'Sign Ups & Upgrades', 'profile' => 'Profile Page', 'dashboard' => "Member's Dashboard", 'search' => 'Search Visibility', 'posts' => 'Post Publishing'];
if (!isset($tabs[$tab])) $tab = 'signups';
$signupForms = ['checkout_free_form' => 'Member - Sign Up - Free (checkout_free_form)', 'checkout_paid_form' => 'Member - Sign Up - Paid (checkout_paid_form)'];
if (tableExists($pdo, 'forms')) {
    $q = $pdo->query("SELECT form_name,form_title FROM forms WHERE form_title LIKE 'Member - Sign Up%' ORDER BY form_title");
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $f) $signupForms[$f['form_name']] = $f['form_title'] . ' (' . $f['form_name'] . ')';
}
$memberFormOptions = ['' => 'Use default form'];
if (tableExists($pdo, 'forms')) foreach ($pdo->query('SELECT form_name,form_title FROM forms ORDER BY form_title')->fetchAll(PDO::FETCH_ASSOC) as $formOption) $memberFormOptions[$formOption['form_name']] = $formOption['form_title'] . ' (' . $formOption['form_name'] . ')';
$emailOptions = ['' => 'Do Not Send An Email'];
if (tableExists($pdo, 'email_templates')) foreach ($pdo->query('SELECT email_name,email_subject FROM email_templates ORDER BY email_name')->fetchAll(PDO::FETCH_ASSOC) as $email) $emailOptions[$email['email_name']] = $email['email_name'] . ($email['email_subject'] ? ' - ' . $email['email_subject'] : '');
$sidebarOptions = ['No Sidebar' => 'No Sidebar', 'Default Profile Sidebar' => 'Default Profile Sidebar', 'Paid Signup Sidebar' => 'Paid Signup Sidebar'];
$categoryOptions = ['0' => 'No Top Category Selected'];
if (tableExists($pdo, 'list_professions')) foreach ($pdo->query('SELECT profession_id,name FROM list_professions ORDER BY name')->fetchAll(PDO::FETCH_ASSOC) as $cat) $categoryOptions[(string)$cat['profession_id']] = $cat['name'];
$listingTypeOptions = ['0' => 'No Listing Type Selected'];
if (tableExists($pdo, 'data_types')) foreach ($pdo->query('SELECT data_id,category_name FROM data_types WHERE category_active=1 ORDER BY category_name')->fetchAll(PDO::FETCH_ASSOC) as $type) $listingTypeOptions[(string)$type['data_id']] = $type['category_name'];
$widgetOptions = ['' => 'None Selected'];
if (tableExists($pdo, 'data_widgets')) foreach ($pdo->query('SELECT widget_id,widget_name FROM data_widgets ORDER BY widget_name')->fetchAll(PDO::FETCH_ASSOC) as $widget) $widgetOptions[(string)$widget['widget_id']] = $widget['widget_name'];
$menuOptions = ['' => 'Select an Option'];
if (tableExists($pdo, 'menus')) foreach ($pdo->query('SELECT menu_name,menu_title FROM menus WHERE menu_active=1 ORDER BY menu_title')->fetchAll(PDO::FETCH_ASSOC) as $menu) $menuOptions[$menu['menu_name']] = $menu['menu_title'] . ' (' . $menu['menu_name'] . ')';
$planOptions = [];
foreach (membership_plan_rows($pdo) as $otherPlan) {
    $otherPlanId = (int)$otherPlan['subscription_id'];
    if ($otherPlanId === $id || empty($otherPlan['active']) || empty($otherPlan['settings']['plan_active']) || !empty($otherPlan['settings']['signup_disabled'])) continue;
    $planOptions[(string)$otherPlanId] = $otherPlan['subscription_name'] . ' - #' . $otherPlanId;
}
$yesNo = [1 => 'Yes', 0 => 'No'];
$settingHelp = [
    'profile_website' => "If set to YES, the member's company website link will display on their profile.",
    'profile_social' => "If set to YES, the member's social media links will display on their profile.",
    'profile_phone' => "If set to YES, the member's phone number will display on their profile.",
    'profile_address' => "If set to YES, the member's address will display on their profile.",
    'profile_specialties' => 'Select NO to hide the "Specialties" (Sub-Categories) tab that appears on member profile pages by default.',
    'profile_click_call' => 'If set to YES, the "Click-to-Call" button will display for the member\'s phone number.',
    'profile_breadcrumbs' => "If set to YES, breadcrumbs will display on the member's public profile.",
    'profile_messages' => 'If set to NO, all links and contact forms to send these members a direct message will be hidden.',
    'profile_banner_ads' => "If set to YES, valid banner ad widgets will display on the member's profile page on their post details pages.",
    'profile_hide_header' => 'If set to YES, this will hide the website header for this Membership Plan on their profile page.',
    'profile_hide_footer' => 'If set to YES, this will hide the website footer for this Membership Plan on their profile page.',
    'profile_reviews' => 'If set to YES, the members in this Membership Plan can receive reviews on their profile pages.',
    'profile_review_approval' => 'If YES, admins will be required to manually approve reviews before they are published.',
    'profile_reply_reviews' => 'If YES, these members can write public replies to the individual reviews they receive.',
    'profile_review_images' => "If set to YES, for the website's protection only logged in users will be allowed to add images.",
    'dashboard_contact' => 'Required because it saves the minimum information required for a member record.',
    'dashboard_contact_form' => 'Form used in Contact Details tab of Member Dashboard. If empty, the default form "Listing - Contact Details - Member" will be used.',
    'dashboard_additional' => 'Shows/Hides the Additional Listing Details tab in the Member Profile.',
    'dashboard_additional_form' => 'Form used in Additional Details tab of Member Dashboard. If empty, the default form "Listing - Additional Details - Member" will be used.',
    'dashboard_about' => 'Shows/Hides the About tab in the Member Profile.',
    'dashboard_about_form' => 'Form used in About Me tab of Member Dashboard. If empty, the default form "Listing - About - Member" will be used.',
    'dashboard_photo' => "Shows/Hides the Profile Photo Upload option in the Profile Photo Tab in the Member's dashboard. If both Profile Photo and Company Logo are disabled, the Profile Photo tab will be hidden.",
    'dashboard_logo' => "Shows/Hides the Company Logo Upload option in the Profile Photo Tab in the member's dashboard. If both Profile Photo and Company Logo are disabled, the Profile Photo tab will be hidden.",
    'dashboard_checklist' => "If set to YES, will display Profile Steps module in member's dashboard.",
    'dashboard_progress' => "If set to YES, will display Progress Bar module in member's dashboard.",
    'dashboard_publish' => "If set to YES, will display ADD CONTENT module in member's dashboard.",
    'dashboard_manage' => "If set to YES, will display Manage Listing module in member's dashboard.",
    'dashboard_account' => "If set to YES, will display Account Details module in member's dashboard.",
    'dashboard_badge' => "If set to YES, will display Member Badge module in member's dashboard.",
    'dashboard_qr' => "If set to YES, will display QR Code module in member's dashboard.",
    'dashboard_transactions' => "If set to YES, will display mini recent transaction module in member's dashboard.",
    'dashboard_menu' => 'Select a Main Menu to display when a member in this plan is logged in. Only menus that include "Main Menu" in their name appear as options here.',
    'dashboard_header_widget' => 'Select a CUSTOM WIDGET to display in the dashboard header.',
    'dashboard_footer_widget' => 'Select a CUSTOM WIDGET to display in the dashboard footer.',
    'dashboard_billing' => 'If set to NO, links to the Billing Details page in the member dashboard will be hidden.',
    'dashboard_manage_leads' => 'If set to NO, the "Manage Leads" link in the member account sidemenu will be hidden.',
    'dashboard_ads' => "If set to YES, any valid banner ad widgets will display in the member's dashboard area.",
    'dashboard_statistics' => 'Select who can view Profile Statistics for Members in this Plan. Select "Disabled" to disable tracking and display for these Members.',
    'dashboard_post_feed' => 'If set to YES, the member can access a personal post feed based on members they bookmarked.',
    'dashboard_stock_libraries' => 'Select photo libraries users can access. At least 1 needs to be selected to access any stock photo libraries.',
    'dashboard_toolkit' => 'If set to YES, a sidemenu link for "Business Toolkit" will display in the member dashboard.',
    'dashboard_verify_listing' => 'If set to YES, members can verify their listing / business with you.',
    'searchable' => 'If YES, these members will display in search results with other members. If set to "No," these members will not appear in search results and their profile pages will be hidden.',
    'visitor_search' => 'If YES, these members will display in search results for users that are not logged in.',
    'search_noindex' => "If YES, adds noindex, nofollow to member's profile page.",
    'members_only_access' => 'Select if Member Profile Pages are public or only visible to logged-in members.',
    'search_nofollow' => "If YES, web links and social media links on a member's profile page include the NOFOLLOW attribute.",
    'search_priority' => 'Order in which members with this Membership Plan will appear in search results. 0 is the highest priority.',
    'category_limit' => "Maximum sub-level categories a member can list. Enter 'all' to auto-list members in all available sub-categories. Enter 'unlimited' to allow members to select any sub-level categories.",
    'search_slug' => 'Enter the URL slug for a search results page containing all members in this Membership Plan.',
    'location_types' => 'Check the types of locations (service areas) members can list.',
    'location_limit' => "Maximum geographical locations (service areas) these members can list in. Enter 'all' to auto-list members in all locations.",
    'hidden_members' => 'Select which other members these members can search for. Selecting all or none allows search for all valid listings.'
];
$settingHelp += ['trial_new_enabled' => 'Turn on the configured free-trial display for new paid signups. Trial days and the card authorization option are set below.', 'trial_new_days' => 'Length of the new-signup trial in days. A value of 0 disables the trial message.', 'trial_new_authorization' => 'Choose how card details should be handled during a new-signup trial. The current checkout does not yet defer or authorize payments.', 'trial_change_enabled' => 'Configure a trial period for members changing to this plan. The current plan-change flow does not yet apply trial billing.', 'trial_change_days' => 'Length of the plan-change trial in days.', 'trial_change_authorization' => 'Choose how card details should be handled during a plan-change trial. The current checkout does not yet defer or authorize payments.', 'allow_upgrade' => 'Allow members on this plan to change their membership plan. When enabled, choose the plans they can move to below.', 'upgrade_plan_ids' => 'Select the plans members may upgrade or downgrade to. Set a display order and optionally choose the plan selected by default. Plans with the Account Type ?claim? cannot be upgraded until the listing is claimed.', 'signup_setup_fee' => 'Charged once with the first membership payment. Set to 0 to waive it.', 'billing_terms' => 'Choose which billing intervals visitors can select.', 'quarterly_amount' => 'Enter a custom three-month price, or leave 0 to calculate monthly price &times; 3.', 'semiannually_amount' => 'Enter a custom six-month price, or leave 0 to calculate monthly price &times; 6.', 'biennially_amount' => 'Enter a custom two-year price, or leave 0 to calculate annual price &times; 2.', 'triennially_amount' => 'Enter a custom three-year price, or leave 0 to calculate annual price &times; 3.'];
$settingHelp['upgrade_plan_ids'] = 'Only active plans other than this plan are available. Select destinations here; disabled plans must be re-enabled before members can change to them.';
$schema = [
    'signups' => ['Set Pricing Options for This Plan' => [
        'account_type' => ['Account Type', 'select', ['free' => 'Free', 'paid' => 'Paid', 'claim' => 'Claim']],
        'signup_form' => ['Sign Up Form', 'select', $signupForms],
        'preferred_payment_term' => ['Preferred Payment Term', 'select', ['monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'semiannually' => 'Semi-Annually', 'annually' => 'Annually', 'biennially' => 'Every two years', 'triennially' => 'Every three years']],
        'signup_setup_fee' => ['One-time Setup Fee', 'money'],
        'billing_terms' => ['Available Billing Terms', 'multi', ['monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'semiannually' => 'Semi-Annually', 'annually' => 'Annually', 'biennially' => 'Every two years', 'triennially' => 'Every three years']],
        'monthly_amount' => ['Monthly Membership Price', 'planmoney'],
        'quarterly_amount' => ['Quarterly Membership Price', 'money'],
        'semiannually_amount' => ['Semi-Annual Membership Price', 'money'],
        'yearly_amount' => ['Annual Membership Price', 'planmoney'],
        'biennially_amount' => ['Two-Year Membership Price', 'money'],
        'triennially_amount' => ['Three-Year Membership Price', 'money'],
        'plan_description' => ['Plan Description', 'richtext'],
        'lead_price' => ['Price to Purchase Leads', 'money'],
        'conversion_widget' => ['Successful Sign Up / Upgrade Conversion Tracking Code Widget', 'select', $widgetOptions],
        'trial_new_enabled' => ['Enable Free Trial Period (New Signups)', 'yesno'],
        'trial_new_days' => ['Number of Free Trial Days (New Signups)', 'number'],
        'trial_new_authorization' => ['Free Trial Additional Options (New Signups)', 'select', ['add_without_authorization' => 'Just add card on file without authorization', 'authorize_card' => 'Authorize the card']],
        'trial_change_enabled' => ['Enable Free Trial Period (Plan Changes)', 'yesno'],
        'trial_change_days' => ['Number of Free Trial Days (Plan Changes)', 'number'],
        'trial_change_authorization' => ['Free Trial Additional Options (Plan Changes)', 'select', ['add_without_authorization' => 'Just add card on file without authorization', 'authorize_card' => 'Authorize the card']],
    ], 'Sign Up Settings' => [
        'plan_active' => ['Membership Plan Enabled?', 'yesno'],
        'signup_disabled' => ['Disable Public Sign Ups Pages For This Membership Plan?', 'yesno'],
        'signup_email' => ['Sign Up Email Sent', 'select', $emailOptions],
        'signup_email_copy' => ['Send Copy of Email to Default Website Email Address', 'yesno'],
        'signup_status' => ['After Sign Up, Set Account Status As:', 'select', ['2' => 'Active Account', '1' => 'Pending Approval', '0' => 'Inactive Account']],
        'signup_sidebar' => ['Sign Up Page Sidebar', 'select', $sidebarOptions],
        'signup_sidebar_position' => ['Sign Up Page Sidebar Position', 'select', ['Left Slim' => 'Left Slim', 'Left Wide' => 'Left Wide', 'Right Slim' => 'Right Slim', 'Right Wide' => 'Right Wide']],
        'signup_category' => ['Pre-Select Top Category', 'select', $categoryOptions],
        'signup_listing_type' => ['Pre-select Listing Type', 'select', $listingTypeOptions],
        'signup_redirect' => ['Redirect Page After Sign Up', 'text'],
        'login_redirect' => ['Redirect Page After Login', 'text'],
        'checkout_id' => ['Member Signup Page URL ID', 'text'],
        'display_credits' => ["Display Available Credits Inside Member's Dashboard?", 'yesno'],
        'reward_credits_signup' => ['Reward Credits to Assign After Sign Up', 'money'],
        'reward_referral_only' => ['Only assign credits when referred by another member', 'yesno'],
        'reward_plan_change' => ['Reward Credits After Successful Membership Plan Change', 'money'],
        'referral_enabled' => ['Assign Referral Credits to Members Who Refer New Sign Ups', 'yesno'],
        'referral_credit' => ['Credits Assigned to Referring Member', 'money'],
    ], 'Change Plan - Upgrade/Downgrade Settings' => [
        'upgrade_email' => ['Upgrade Email Sent', 'select', $emailOptions],
        'upgrade_email_copy' => ['Send Copy of Email to Default Website Email Address', 'yesno'],
        'upgrade_status' => ['After Upgrading To This Plan, Set Account Status As:', 'select', ['same' => 'Same Status Before Upgrading', '2' => 'Active Account', '1' => 'Pending Approval', '0' => 'Inactive Account']],
        'allow_upgrade' => ['Allow members to change plans', 'yesno'],
        'upgrade_plan_ids' => ['Select Upgrade/Downgrade Options', 'planorder', $planOptions],
        'upgrade_page_header' => ['Upgrade Page Header Content', 'richtext'],
        'upgrade_description' => ['Description Why Members Should Upgrade to This Plan', 'richtext'],
    ], 'Membership Benefits' => ['benefit_rows' => ['Plan benefits (one per line)', 'lines']]],
    'profile' => ['Select What Displays in the "Overview" Tab' => ['profile_order' => ['Overview section positions (1-6)', 'positions']], 'Select Member Information to Display on Profiles' => [
        'profile_website' => ['Show Website Link', 'yesno'],
        'profile_social' => ['Show Social Media Links', 'yesno'],
        'profile_phone' => ['Show Phone Number', 'yesno'],
        'profile_address' => ['Show Street Address', 'yesno'],
        'profile_specialties' => ['Show "Specialties" Tab', 'yesno'],
        'profile_click_call' => ['Show "Click-to-Call" Button', 'yesno'],
    ], 'Page Display Settings' => [
        'profile_sidebar' => ['Profile Page Sidebar', 'select', $sidebarOptions],
        'profile_banner_position' => ['"Make a Connection" / "Claim Listing" Banner Position', 'select', ['Below Profile Photo' => 'Below Profile Photo', 'Above Profile Photo' => 'Above Profile Photo', 'Below Profile Details' => 'Below Profile Details']],
        'profile_breadcrumbs' => ['Show Breadcrumbs', 'yesno'],
        'profile_messages' => ['Show "Send Message" Buttons & Forms', 'yesno'],
        'profile_private_chat_receive' => ['Enable Private Chat Messages', 'yesno'],
        'profile_banner_ads' => ['Show Banner Ads On Profile', 'yesno'],
        'profile_private_chat_send' => ['Enable Sending Chat Messages', 'yesno'],
        'profile_hide_header' => ['Hide Website Header', 'yesno'],
        'profile_hide_footer' => ['Hide Website Footer', 'yesno'],
    ], 'Member Review Settings' => [
        'profile_reviews' => ['Enable Receiving Reviews', 'yesno'],
        'profile_review_approval' => ['Require All Reviews To be Approved by Admin First', 'yesno'],
        'profile_accept_reviews' => ['Ability to Accept and Delete Reviews', 'yesno'],
        'profile_hide_review_stars' => ['Hide Reviews Star Rating Options', 'yesno'],
        'profile_review_images' => ['Allow Image Uploads With Reviews', 'yesno'],
        'profile_reply_reviews' => ['Member Can Reply Reviews', 'yesno'],
    ], 'Membership Plan Badges' => ['profile_badge' => ['Profile Page Badge', 'upload'], 'search_badge' => ['Search Results Badge', 'upload'], 'dashboard_badge_image' => ['Member Dashboard Badge', 'upload']]],
    'dashboard' => ['Select Information You Want to Collect' => [
        'dashboard_contact' => ['Enable Contact Details Section', 'yesno'],
        'dashboard_contact_form' => ['Contact Details Form', 'select', $memberFormOptions],
        'dashboard_additional' => ['Enable Additional Listing Details Section', 'yesno'],
        'dashboard_additional_form' => ['Additional Details Form', 'select', $memberFormOptions],
        'dashboard_about' => ['Enable About Me Section', 'yesno'],
        'dashboard_about_form' => ['About Me Form', 'select', $memberFormOptions],
    ], 'Profile Photo Uploads' => [
        'dashboard_photo' => ['Enable Profile Photo Upload', 'yesno'],
        'dashboard_logo' => ['Enable Logo Upload', 'yesno'],
        'dashboard_cover' => ['Enable Profile Cover Photo', 'yesno'],
    ], 'Dashboard Display Settings' => [
        'dashboard_checklist' => ['Profile completeness checklist', 'yesno'],
        'dashboard_progress' => ['Profile completeness progress bar', 'yesno'],
        'dashboard_publish' => ['Publish content quick links', 'yesno'],
        'dashboard_manage' => ['Manage listing quick links', 'yesno'],
        'dashboard_account' => ['Account details snapshot', 'yesno'],
        'dashboard_badge' => ['Member badge module', 'yesno'],
        'dashboard_qr' => ['QR code module', 'yesno'],
        'dashboard_transactions' => ['Recent transactions module', 'yesno'],
    ], 'Custom Dashboard Content' => [
        'dashboard_menu' => ['Logged In Member Main Menu', 'select', $menuOptions],
        'dashboard_header_widget' => ['Dashboard Header Content', 'select', $widgetOptions],
        'dashboard_footer_widget' => ['Dashboard Footer Content', 'select', $widgetOptions],
    ], 'Additional Settings' => [
        'dashboard_billing' => ['Show Links to Manage Billing Information', 'yesno'],
        'dashboard_manage_leads' => ['Show "Manage Leads" Link in Account Sidemenu', 'yesno'],
        'dashboard_ads' => ['Show Banner Ads in Dashboard', 'yesno'],
        'dashboard_statistics' => ['Enable Profile Statistics', 'select', ['disabled' => 'Disabled', 'member' => 'Member Only', 'all' => 'All Visitors']],
        'dashboard_social_login' => ['Sign In with Social Login', 'yesno'],
        'dashboard_post_feed' => ['Enable Personal Post Feed', 'yesno'],
        'dashboard_stock_libraries' => ['Stock Images Libraries', 'checks', ['Pexel', 'Pixabay', 'Giphy', 'Unsplash']],
        'dashboard_toolkit' => ['Show "Business Toolkit" Offers', 'yesno'],
        'dashboard_verify_listing' => ['Verify Listing', 'yesno'],
    ]],
    'search' => ['Set Visibility Rules' => [
        'searchable' => ['Are These Members Searchable on the Website?', 'yesno'],
        'visitor_search' => ['Can Unregistered Visitors View These Members in Search Results?', 'yesno'],
        'members_only_access' => ['Members-Only Access', 'select', ['' => 'Select Members Only Restrictions', 'public' => 'Public profile', 'members' => 'Logged-in members only', 'hidden' => 'Hidden from everyone']],
        'search_noindex' => ['Hide Member Profile from Search Engines?', 'yesno'],
        'search_nofollow' => ['Add "NOFOLLOW" to Member Web Links?', 'yesno'],
        'search_priority' => ['Search Results Priority', 'number'],
        'category_limit' => ['Max. Sub-Level Categories Member Can Select', 'limit'],
        'search_slug' => ['Membership Plan Search Results URL', 'text'],
    ], 'Multi-Location / Service Area Settings' => [
        'location_types' => ['Location Types Member Can Select', 'checks', ['Country', 'State', 'County', 'City', 'Zip']],
        'location_limit' => ['Maximum Number of Locations', 'limit'],
    ], 'Highlight Member Profiles' => [
        'highlight_enabled' => ['Enable Search Results Highlight?', 'yesno'],
        'highlight_border_color' => ['Border Color', 'color'],
        'highlight_text_color' => ['Text Color', 'color'],
        'highlight_border_width' => ['Border Width', 'number'],
        'highlight_border_radius' => ['Border Radius', 'number'],
        'highlight_text' => ['Text Message', 'text'],
        'highlight_font_size' => ['Font Size', 'number'],
        'highlight_position' => ['Text Position', 'select', ['Across Photo' => 'Across Photo', 'Above Listing' => 'Above Listing', 'Below Listing' => 'Below Listing']],
    ], 'Hidden Member Profile Settings' => ['hidden_members' => ['Select which other members these members can search for', 'multi', $planOptions]]],
    'posts' => ['Post Publishing Permissions' => [
        'bookmark_favorites' => ['Bookmark Favorites', 'yesno'],
        'member_specialties' => ['Member Specialties', 'yesno'],
        'sub_accounts' => ['Sub Accounts', 'yesno'],
        'hide_parent_account' => ['Hide Parent Account from search results', 'yesno'],
        'show_subaccounts_tab' => ["Show Sub-Account tab on parent's profile page", 'yesno'],
        'sub_account_limit' => ['Maximum Sub-Account Limit', 'number'],
    ], 'Post Type Limits' => ['post_permissions' => ['Configure post types, permissions and limits', 'posttypes']]],
];
function render_membership_post_features(array $settings): void
{
    $features = [
        ['bookmark_favorites', 'Bookmark Favorites', 'fa-bookmark', 'so these members can save and bookmark their favorite posts'],
        ['member_specialties', 'Member Specialties', 'fa-list-ul', 'so these members can select sub-level categories in their member dashboard area'],
    ];
    echo '<div class="mp-post-feature-list">';
    foreach ($features as [$key, $label, $icon, $description]) {
        $checked = !empty($settings[$key]) ? ' checked' : '';
        echo '<article class="mp-post-feature"><strong class="mp-post-feature-name"><i class="fa ' . $icon . '" aria-hidden="true"></i>' . e($label) . '</strong><div class="mp-post-feature-control"><label><input type="checkbox" name="settings[' . e($key) . ']" value="1"' . $checked . '> <b>ACTIVATE</b> ' . e($description) . '</label></div></article>';
    }
    $sub = !empty($settings['sub_accounts']) ? ' checked' : '';
    $hide = !empty($settings['hide_parent_account']) ? ' checked' : '';
    $tab = !empty($settings['show_subaccounts_tab']) ? ' checked' : '';
    $limit = e($settings['sub_account_limit'] ?? 0);
    echo '<article class="mp-post-feature mp-post-subaccounts"><strong class="mp-post-feature-name"><i class="fa fa-users" aria-hidden="true"></i>Sub Accounts</strong><div class="mp-post-feature-control">'
        . '<label><input type="checkbox" name="settings[sub_accounts]" value="1"' . $sub . '> <b>ACTIVATE</b> so these members can create and manage additional sub-account profiles</label>'
        . '<label><input type="checkbox" name="settings[hide_parent_account]" value="1"' . $hide . '> <b>HIDE PARENT ACCOUNT</b> from search results so only sub-accounts are searchable</label>'
        . '<label><input type="checkbox" name="settings[show_subaccounts_tab]" value="1"' . $tab . '> <b>SHOW SUB-ACCOUNT TAB</b> on parent&#39;s profile page</label>'
        . '<label class="mp-subaccount-limit">Max. Sub-Account Limit <input type="number" min="0" name="settings[sub_account_limit]" value="' . $limit . '"><small>Set to 0 for unlimited</small></label></div></article>';
    echo '</div>';
}

function render_membership_post_row(array $post, array $perm): void
{
    $id = (string)$post['data_id'];
    $category = (string)$post['category_name'];
    $visibility = (string)($perm['visibility'] ?? 'public');
    $mode = (string)($perm['post_mode'] ?? 'free_paid');
    $rule = (string)($perm['rule'] ?? '');
?>
    <article class="mp-post-row">
        <div class="mp-post-category">
            <?php if (stripos($category, 'website') !== false): ?><span class="mp-post-alert">ALERT: Only assign to website admin.</span><?php endif; ?>
            <strong><i class="fa fa-tag" aria-hidden="true"></i><?= e($category) ?></strong>
        </div>
        <div class="mp-post-access"><label><input type="checkbox" name="settings[post_permissions][<?= e($id) ?>][can_post]" value="1" <?= !empty($perm['can_post']) ? 'checked' : '' ?>> Can Post</label><select aria-label="Who can view <?= e($category) ?>" name="settings[post_permissions][<?= e($id) ?>][visibility]">
                <option value="public" <?= $visibility === 'public' ? 'selected' : '' ?>>Public for All to View</option>
                <option value="members" <?= $visibility === 'members' ? 'selected' : '' ?>>Members Only</option>
            </select></div>
        <div class="mp-post-mode"><label>Post Type<select aria-label="Post type for <?= e($category) ?>" name="settings[post_permissions][<?= e($id) ?>][post_mode]">
                    <option value="free_paid" <?= $mode === 'free_paid' ? 'selected' : '' ?>>Free and Paid Posts</option>
                    <option value="paid" <?= $mode === 'paid' ? 'selected' : '' ?>>Only Paid Posts. No Free Posts.</option>
                    <option value="free" <?= $mode === 'free' ? 'selected' : '' ?>>Only Free Posts. No Paid Posts.</option>
                </select></label><label>Post Rule<select aria-label="Post rule for <?= e($category) ?>" name="settings[post_permissions][<?= e($id) ?>][rule]">
                    <option value="" <?= $rule === '' ? 'selected' : '' ?>>Use Rule from Post Settings</option>
                    <option value="member" <?= $rule === 'member' ? 'selected' : '' ?>>Member Controls Publish Status</option>
                    <option value="approval" <?= $rule === 'approval' ? 'selected' : '' ?>>Admin Moderates All Posts</option>
                    <option value="auto" <?= $rule === 'auto' ? 'selected' : '' ?>>Auto-Publish All Posts</option>
                </select></label></div>
        <label class="mp-post-limit">Max. Free Posts<input type="number" min="0" name="settings[post_permissions][<?= e($id) ?>][limit]" value="<?= e($perm['limit'] ?? 0) ?>"><small>0 = unlimited free posts</small></label>
        <label class="mp-post-price">Price/Extra Post<div class="mp-post-money"><span>?</span><input type="number" min="1" step="0.01" name="settings[post_permissions][<?= e($id) ?>][price]" value="<?= e($perm['price'] ?? 1) ?>"></div><small>Minimum value must be ?1</small></label>
        <label class="mp-post-photo-limit">Max. Photos/Album<input type="number" min="0" name="settings[post_permissions][<?= e($id) ?>][photo_limit]" value="<?= e($perm['photo_limit'] ?? 0) ?>"><small>0 = unlimited photos</small></label>
        <label class="mp-post-photo-price">Price/Extra Photo<div class="mp-post-money"><span>?</span><input type="number" min="0" step="0.01" name="settings[post_permissions][<?= e($id) ?>][photo_price]" value="<?= e($perm['photo_price'] ?? 0) ?>"></div></label>
    </article>
<?php
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $action = (string)($_POST['action'] ?? 'save');
        if ($action === 'create') {
            $pdo->beginTransaction();
            $name = trim((string)($_POST['plan_name'] ?? ''));
            if ($name === '') throw new RuntimeException('Enter a plan name.');
            $monthly = max(0, (float)($_POST['monthly_amount'] ?? 0));
            $yearly = max(0, (float)($_POST['yearly_amount'] ?? 0));
            $newId = insert_legacy_subscription($pdo, $name, $monthly, $yearly);
            $key = preg_replace('/[^a-z0-9-]+/', '-', strtolower(trim($name)));
            $key = trim($key, '-') ?: 'plan';
            $key .= '-' . $newId;
            $initial = membership_plan_defaults();
            $description = membership_plan_rich_html((string)($_POST['plan_description'] ?? ''));
            $monthly = max(0, (float)($_POST['monthly_amount'] ?? 0));
            $yearly = max(0, (float)($_POST['yearly_amount'] ?? 0));
            $leadPrice = 0.0;
            foreach ($schema['signups'] as $controls) foreach ($controls as $field => $def) {
                if (in_array($field, ['monthly_amount', 'yearly_amount', 'plan_description', 'benefit_rows'], true)) continue;
                $raw = $_POST['settings'][$field] ?? null;
                $type = $def[1];
                if ($field === 'billing_terms') {
                    $initial[$field] = array_values(array_intersect(array_map('strval', array_keys($def[2])), array_map('strval', (array)$raw)));
                    if (!$initial[$field]) $initial[$field] = array_keys($def[2]);
                    continue;
                }
                if ($field === 'upgrade_plan_ids') {
                    $incoming = (array)$raw;
                    $preferred = (string)($incoming['preselected'] ?? '');
                    foreach ($incoming as $planId => $option) if (isset($def[2][(string)$planId]) && isset($option['enabled'])) $initial[$field][(string)$planId] = ['display_order' => max(0, (int)($option['display_order'] ?? 0)), 'preselected' => (string)$planId === $preferred];
                    continue;
                }
                $initial[$field] = match ($type) {
                    'yesno' => (string)$raw === '1',
                    'money' => max(0, (float)$raw),
                    'select' => array_key_exists((string)$raw, $def[2]) ? (string)$raw : (string)array_key_first($def[2]),
                    default => trim((string)$raw)
                };
                if ($field === 'lead_price') $leadPrice = (float)$initial[$field];
            }
            foreach (['upgrade_page_header', 'upgrade_description'] as $richField) $initial[$richField] = membership_plan_rich_html((string)($initial[$richField] ?? ''));
            foreach (['profile', 'dashboard', 'search', 'posts'] as $createTab) foreach ($schema[$createTab] as $createControls) foreach ($createControls as $field => $def) {
                $raw = $_POST['settings'][$field] ?? null;
                $type = $def[1];
                if ($field === 'post_permissions') {
                    $incoming = (array)$raw;
                    $initial[$field] = [];
                    foreach ($incoming as $typeId => $fields) if (preg_match('/^\d+$/', (string)$typeId)) {
                        $fields = (array)$fields;
                        $initial[$field][(string)$typeId] = ['can_post' => isset($fields['can_post']) ? '1' : '0', 'visibility' => in_array(($fields['visibility'] ?? 'public'), ['public', 'members'], true) ? $fields['visibility'] : 'public', 'post_mode' => in_array(($fields['post_mode'] ?? 'free_paid'), ['free_paid', 'paid', 'free'], true) ? $fields['post_mode'] : 'free_paid', 'rule' => trim((string)($fields['rule'] ?? '')), 'limit' => max(0, (int)($fields['limit'] ?? 0)), 'price' => max(1, (float)($fields['price'] ?? 1)), 'photo_limit' => max(0, (int)($fields['photo_limit'] ?? 0)), 'photo_price' => max(0, (float)($fields['photo_price'] ?? 0))];
                    }
                    continue;
                }
                if (in_array($field, ['post_all', 'can_view_all'], true)) {
                    $initial[$field] = isset($_POST['settings'][$field]);
                    continue;
                }
                if (in_array($field, ['location_types', 'dashboard_stock_libraries'], true)) {
                    $initial[$field] = array_values(array_intersect($def[2], array_map('strval', (array)$raw)));
                    continue;
                }
                if ($field === 'hidden_members') {
                    $initial[$field] = array_values(array_intersect(array_map('strval', array_keys($def[2])), array_map('strval', (array)$raw)));
                    continue;
                }
                if ($field === 'profile_order') {
                    $allowed = ['hide', 'about', 'contact', 'listing', 'reviews', 'posts', 'map', 'quote', 'service_areas'];
                    $order = array_map('strval', (array)$raw);
                    $initial[$field] = array_slice(array_map(static fn($v) => in_array($v, $allowed, true) ? $v : 'hide', $order), 0, 6);
                    while (count($initial[$field]) < 6) $initial[$field][] = 'hide';
                    continue;
                }
                if ($type === 'upload') {
                    $uploadError = $_FILES['badge_uploads']['error'][$field] ?? UPLOAD_ERR_NO_FILE;
                    if ($uploadError === UPLOAD_ERR_OK) {
                        $tmp = $_FILES['badge_uploads']['tmp_name'][$field] ?? '';
                        $size = (int)($_FILES['badge_uploads']['size'][$field] ?? 0);
                        $mime = $tmp !== '' ? (new finfo(FILEINFO_MIME_TYPE))->file($tmp) : false;
                        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
                        if ($size < 1 || $size > 3 * 1024 * 1024 || !isset($extensions[$mime])) throw new RuntimeException('Badge images must be JPG, PNG, GIF or WEBP and no larger than 3 MB.');
                        $dir = __DIR__ . '/../website/uploads/membership-plan-badges';
                        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) throw new RuntimeException('The badge image folder could not be created.');
                        $filename = $field . '-' . bin2hex(random_bytes(8)) . '.' . $extensions[$mime];
                        if (!move_uploaded_file($tmp, $dir . '/' . $filename)) throw new RuntimeException('The badge image could not be saved.');
                        $initial[$field] = 'uploads/membership-plan-badges/' . $filename;
                    }
                    continue;
                }
                $initial[$field] = match ($type) {
                    'yesno' => (string)$raw === '1',
                    'number' => max(0, (int)$raw),
                    'money' => max(0, (float)$raw),
                    'limit' => in_array(strtolower(trim((string)$raw)), ['all', 'unlimited'], true) ? strtolower(trim((string)$raw)) : max(0, (int)$raw),
                    'multi' => array_values(array_intersect(array_map('strval', array_keys($def[2])), array_map('strval', (array)$raw))),
                    'select' => array_key_exists((string)$raw, $def[2]) ? (string)$raw : (string)array_key_first($def[2]),
                    'color' => preg_match('/^#[0-9a-f]{6}$/i', (string)$raw) ? (string)$raw : '#ffffff',
                    default => trim((string)$raw)
                };
            }
            $initial['post_all'] = isset($_POST['settings']['post_all']);
            $initial['can_view_all'] = isset($_POST['settings']['can_view_all']);
            $pdo->prepare('UPDATE subscription_types SET monthly_amount=?,yearly_amount=?,lead_price=?,searchable=?,search_priority=?,sub_active=? WHERE subscription_id=?')->execute([$monthly, $yearly, $leadPrice, (int)($initial['searchable'] ?? 0), (int)($initial['search_priority'] ?? 100), !empty($initial['plan_active']) ? 1 : 0, $newId]);
            $features = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)($_POST['benefit_rows'] ?? '')))));
            $q = $pdo->prepare('INSERT INTO membership_plan_settings(subscription_id,plan_key,description,features_json,settings_json,is_active) VALUES(?,?,?,?,?,?)');
            $q->execute([$newId, $key, $description, json_encode($features, JSON_UNESCAPED_UNICODE), json_encode($initial, JSON_UNESCAPED_UNICODE), !empty($initial['plan_active']) ? 1 : 0]);
            membership_plan_sync_legacy_columns($pdo, $newId, $initial);
            $pdo->commit();
            flash('success', 'Membership plan created. Configure its permissions below.');
            header('Location: ' . $config['base_url'] . '/admin/membership-plans.php?id=' . $newId);
            exit;
        }
        if ($action === 'clone') {
            $pdo->beginTransaction();
            $sourceId = (int)($_POST['subscription_id'] ?? 0);
            $sourceQ = $pdo->prepare('SELECT p.*,s.plan_key,s.description,s.features_json,s.settings_json FROM subscription_types p JOIN membership_plan_settings s ON s.subscription_id=p.subscription_id AND s.is_active=1 WHERE p.subscription_id=?');
            $sourceQ->execute([$sourceId]);
            $source = $sourceQ->fetch(PDO::FETCH_ASSOC);
            if (!$source) throw new RuntimeException('Choose an active plan to clone.');
            $cloneName = substr((string)$source['subscription_name'] . ' Copy', 0, 255);
            $cloneId = insert_legacy_subscription($pdo, $cloneName, (float)$source['monthly_amount'], (float)$source['yearly_amount']);
            $cloneKey = trim(preg_replace('/[^a-z0-9-]+/', '-', strtolower($cloneName)), '-') . '-' . $cloneId;
            $pdo->prepare('UPDATE subscription_types SET lead_price=? WHERE subscription_id=?')->execute([(float)($source['lead_price'] ?? 0), $cloneId]);
            $pdo->prepare('INSERT INTO membership_plan_settings(subscription_id,plan_key,description,features_json,settings_json,is_active) VALUES(?,?,?,?,?,1)')->execute([$cloneId, $cloneKey, (string)$source['description'], (string)$source['features_json'], (string)$source['settings_json']]);
            $pdo->commit();
            flash('success', 'Plan cloned. Review its settings and save the new name.');
            header('Location: ' . $config['base_url'] . '/admin/membership-plans.php?id=' . $cloneId);
            exit;
        }
        if ($action === 'delete') {
            $deleteId = (int)($_POST['subscription_id'] ?? 0);
            if ($deleteId < 1 || in_array($deleteId, [1, 2, 3], true)) throw new RuntimeException('The Free, Silver, and Gold plans cannot be deleted.');
            $pdo->beginTransaction();
            try {
                $lock = $pdo->prepare('SELECT subscription_id FROM subscription_types WHERE subscription_id=? FOR UPDATE');
                $lock->execute([$deleteId]);
                if (!$lock->fetchColumn()) throw new RuntimeException('This membership plan was already deleted.');
                $memberCount = $pdo->prepare('SELECT COUNT(*) FROM users_data WHERE subscription_id=?');
                $memberCount->execute([$deleteId]);
                if ((int)$memberCount->fetchColumn() > 0) throw new RuntimeException('Move all members to another plan before deleting this plan.');
                $pdo->prepare('DELETE FROM membership_plan_settings WHERE subscription_id=?')->execute([$deleteId]);
                $remove = $pdo->prepare('DELETE FROM subscription_types WHERE subscription_id=?');
                $remove->execute([$deleteId]);
                if ($remove->rowCount() !== 1) throw new RuntimeException('The membership plan could not be deleted.');
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
            flash('success', 'Membership plan deleted successfully.');
            header('Location: ' . $config['base_url'] . '/admin/membership-plans.php');
            exit;
        }
        if ($action === 'move_members') {
            $sourceId = (int)($_POST['subscription_id'] ?? 0);
            $destinationId = (int)($_POST['destination_subscription_id'] ?? 0);
            if ($sourceId < 1 || $destinationId < 1 || $sourceId === $destinationId) throw new RuntimeException('Choose a different destination membership plan.');
            $activeQ = $pdo->prepare('SELECT COUNT(*) FROM membership_plan_settings WHERE subscription_id=? AND is_active=1');
            $activeQ->execute([$destinationId]);
            if (!(int)$activeQ->fetchColumn()) throw new RuntimeException('Choose an active destination membership plan.');
            $pdo->beginTransaction();
            try {
                $move = $pdo->prepare('UPDATE users_data SET subscription_id=? WHERE subscription_id=?');
                $move->execute([$destinationId, $sourceId]);
                $moved = $move->rowCount();
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
            flash('success', $moved . ' member(s) moved to the selected plan.');
            header('Location: ' . $config['base_url'] . '/admin/membership-plans.php');
            exit;
        }
        $id = (int)($_POST['subscription_id'] ?? 0);
        if ($id < 1) throw new RuntimeException('Choose a membership plan.');
        $q = $pdo->prepare('SELECT subscription_id FROM subscription_types WHERE subscription_id=?');
        $q->execute([$id]);
        if (!$q->fetchColumn()) throw new RuntimeException('That plan no longer exists.');
        $name = trim((string)($_POST['plan_name'] ?? ''));
        if ($name === '') throw new RuntimeException('Enter a plan name.');
        $baseQ = $pdo->prepare('SELECT monthly_amount,yearly_amount,lead_price FROM subscription_types WHERE subscription_id=?');
        $baseQ->execute([$id]);
        $basePlan = $baseQ->fetch(PDO::FETCH_ASSOC) ?: [];
        $existingQ = $pdo->prepare('SELECT settings_json,features_json,description FROM membership_plan_settings WHERE subscription_id=?');
        $existingQ->execute([$id]);
        $existingSettings = $existingQ->fetch(PDO::FETCH_ASSOC) ?: [];
        $monthly = max(0, (float)($_POST['monthly_amount'] ?? $basePlan['monthly_amount'] ?? 0));
        $yearly = max(0, (float)($_POST['yearly_amount'] ?? $basePlan['yearly_amount'] ?? 0));
        $description = membership_plan_rich_html((string)($_POST['plan_description'] ?? $existingSettings['description'] ?? ''));
        $settings = array_replace(membership_plan_defaults(), json_decode((string)($existingSettings['settings_json'] ?? ''), true) ?: []);
        $persistedSettings = json_decode((string)($existingSettings['settings_json'] ?? ''), true) ?: [];
        if (!array_key_exists('lead_price', $persistedSettings)) $settings['lead_price'] = (float)($basePlan['lead_price'] ?? 0);
        if (!array_key_exists('account_type', $persistedSettings)) $settings['account_type'] = $id === 1 ? 'free' : 'paid';
        $features = json_decode((string)($existingSettings['features_json'] ?? ''), true) ?: [];
        if ($tab === 'posts') {
            $settings['post_all'] = isset($_POST['settings']['post_all']);
            $settings['can_view_all'] = isset($_POST['settings']['can_view_all']);
        }
        if ($tab === 'signups') $features = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)($_POST['benefit_rows'] ?? '')))));
        foreach ($schema[$tab] as $controls) foreach ($controls as $key => $def) {
            if (in_array($key, ['benefit_rows', 'monthly_amount', 'yearly_amount', 'plan_description'], true)) continue;
            if ($key === 'location_types' || $key === 'dashboard_stock_libraries') {
                $settings[$key] = array_values(array_intersect($def[2], array_map('strval', (array)($_POST['settings'][$key] ?? []))));
                continue;
            }
            if ($key === 'hidden_members') {
                $settings[$key] = array_values(array_intersect(array_map('strval', array_keys($def[2])), array_map('strval', (array)($_POST['settings'][$key] ?? []))));
                continue;
            }
            if ($key === 'upgrade_plan_ids') {
                $incoming = (array)($_POST['settings'][$key] ?? []);
                $preferred = (string)($incoming['preselected'] ?? '');
                $settings[$key] = [];
                foreach ($incoming as $planId => $option) if (isset($def[2][(string)$planId]) && isset($option['enabled'])) $settings[$key][(string)$planId] = ['display_order' => max(0, (int)($option['display_order'] ?? 0)), 'preselected' => (string)$planId === $preferred];
                continue;
            }
            if ($key === 'profile_order') {
                $allowed = ['hide', 'about', 'contact', 'listing', 'reviews', 'posts', 'map', 'quote', 'service_areas'];
                $order = array_map('strval', (array)($_POST['settings'][$key] ?? []));
                $settings[$key] = array_slice(array_map(static fn($v) => in_array($v, $allowed, true) ? $v : 'hide', $order), 0, 6);
                while (count($settings[$key]) < 6) $settings[$key][] = 'hide';
                continue;
            }
            if ($key === 'post_permissions') {
                $incoming = (array)($_POST['settings'][$key] ?? []);
                $settings[$key] = [];
                foreach ($incoming as $type => $fields) if (preg_match('/^\d+$/', (string)$type)) {
                    $fields = (array)$fields;
                    $settings[$key][(string)$type] = ['can_post' => isset($fields['can_post']) ? '1' : '0', 'visibility' => in_array(($fields['visibility'] ?? 'public'), ['public', 'members'], true) ? $fields['visibility'] : 'public', 'post_mode' => in_array(($fields['post_mode'] ?? 'free_paid'), ['free_paid', 'paid', 'free'], true) ? $fields['post_mode'] : 'free_paid', 'rule' => trim((string)($fields['rule'] ?? '')), 'limit' => max(0, (int)($fields['limit'] ?? 0)), 'price' => max(1, (float)($fields['price'] ?? 1)), 'photo_limit' => max(0, (int)($fields['photo_limit'] ?? 0)), 'photo_price' => max(0, (float)($fields['photo_price'] ?? 0))];
                }
                continue;
            }
            $raw = $_POST['settings'][$key] ?? null;
            $type = $def[1];
            if ($type === 'upload') {
                $badgePath = trim((string)($_POST['settings'][$key] ?? ($settings[$key] ?? '')));
                $uploadError = $_FILES['badge_uploads']['error'][$key] ?? UPLOAD_ERR_NO_FILE;
                if ($uploadError !== UPLOAD_ERR_NO_FILE) {
                    if ($uploadError !== UPLOAD_ERR_OK) throw new RuntimeException('The badge image could not be uploaded.');
                    $tmp = $_FILES['badge_uploads']['tmp_name'][$key] ?? '';
                    $size = (int)($_FILES['badge_uploads']['size'][$key] ?? 0);
                    $mime = $tmp !== '' ? (new finfo(FILEINFO_MIME_TYPE))->file($tmp) : false;
                    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
                    if ($size < 1 || $size > 3 * 1024 * 1024 || !isset($extensions[$mime])) throw new RuntimeException('Badge images must be JPG, PNG, GIF or WEBP and no larger than 3 MB.');
                    $badgeDir = __DIR__ . '/../website/uploads/membership-plan-badges';
                    if (!is_dir($badgeDir) && !mkdir($badgeDir, 0755, true) && !is_dir($badgeDir)) throw new RuntimeException('The badge image folder could not be created.');
                    $filename = $key . '-' . bin2hex(random_bytes(8)) . '.' . $extensions[$mime];
                    if (!move_uploaded_file($tmp, $badgeDir . '/' . $filename)) throw new RuntimeException('The badge image could not be saved.');
                    $badgePath = 'uploads/membership-plan-badges/' . $filename;
                }
                $settings[$key] = $badgePath;
                continue;
            }
            $settings[$key] = match ($type) {
                'yesno' => (string)$raw === '1',
                'number' => max(0, (int)$raw),
                'money' => max(0, (float)$raw),
                'limit' => in_array(strtolower(trim((string)$raw)), ['all', 'unlimited'], true) ? strtolower(trim((string)$raw)) : max(0, (int)$raw),
                'multi' => array_values(array_intersect(array_map('strval', array_keys($def[2])), array_map('strval', (array)$raw))),
                'positions' => [],
                'select' => array_key_exists((string)$raw, $def[2]) ? (string)$raw : (string)array_key_first($def[2]),
                default => trim((string)$raw)
            };
        }
        foreach (['upgrade_page_header', 'upgrade_description'] as $richField) $settings[$richField] = membership_plan_rich_html((string)($settings[$richField] ?? ''));
        $currentKey = $pdo->prepare('SELECT plan_key FROM membership_plan_settings WHERE subscription_id=?');
        $currentKey->execute([$id]);
        $key = (string)($currentKey->fetchColumn() ?: ([1 => 'free', 2 => 'silver', 3 => 'gold'][$id] ?? 'plan-' . $id));
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE subscription_types SET subscription_name=?,monthly_amount=?,yearly_amount=?,lead_price=?,sub_active=?,searchable=?,search_priority=? WHERE subscription_id=?')->execute([$name, $monthly, $yearly, (float)$settings['lead_price'], !empty($settings['plan_active']) ? 1 : 0, (int)$settings['searchable'], (int)$settings['search_priority'], $id]);
        $save = $pdo->prepare('INSERT INTO membership_plan_settings(subscription_id,plan_key,description,features_json,settings_json,is_active) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE description=VALUES(description),features_json=VALUES(features_json),settings_json=VALUES(settings_json),is_active=VALUES(is_active)');
        $save->execute([$id, $key, $description, json_encode($features, JSON_UNESCAPED_UNICODE), json_encode($settings, JSON_UNESCAPED_UNICODE), !empty($settings['plan_active']) ? 1 : 0]);
        membership_plan_sync_legacy_columns($pdo, $id, $settings);
        $pdo->commit();
        flash('success', 'Membership plan saved.');
        header('Location: ' . $config['base_url'] . '/admin/membership-plans.php?id=' . $id . '&tab=' . rawurlencode($tab));
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $e->getMessage();
    }
}
$plans = membership_plan_rows($pdo);
$plan = null;
if ($id > 0) {
    foreach ($plans as $row) if ($row['subscription_id'] === $id) {
        $plan = $row;
        break;
    }
    if (!$plan) {
        http_response_code(404);
        exit('Membership plan not found.');
    }
}
$extraHead = '<link rel="stylesheet" href="' . e($config['base_url']) . '/assets/css/membership-plans.css?v=' . filemtime(__DIR__ . '/../assets/css/membership-plans.css') . '">';
if ($tab === 'signups') $extraHead .= '<script src="https://cdn.ckeditor.com/ckeditor5/41.4.2/classic/ckeditor.js"></script>';
require __DIR__ . '/../includes/header.php';
?>
<section class="mp-page">
    <?php if ($error !== ''): ?><div class="notice notice-error"><?= e($error) ?></div><?php endif; ?>
    <?php if (!$plan): ?>
        <div class="mp-intro">
            <div><strong>Membership Plans</strong><span>Create free and paid plans that visitors can sign up for. Set prices, apply restrictions and more.</span></div><button class="mp-button" type="button" data-open-plan-modal>New Membership Plan <b>+</b></button>
        </div>
        <section class="mp-list">
            <header>
                <h1>Membership Plans (<?= count($plans) ?>)</h1><label class="mp-search"><i class="fa fa-search"></i><input type="search" placeholder="Search by Keyword" data-plan-search></label>
            </header>
            <div class="mp-table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>Actions</th>
                            <th>Plan Details</th>
                            <th>Members</th>
                            <th>Post Publishing</th>
                            <th>Pricing</th>
                            <th>Search Rules</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $postTypeCount = tableExists($pdo, 'data_types') ? (int)$pdo->query('SELECT COUNT(*) FROM data_types WHERE category_active=1')->fetchColumn() : 0;
                        foreach ($plans as $p): $countQ = $pdo->prepare('SELECT COUNT(*) FROM users_data WHERE subscription_id=?');
                            $countQ->execute([$p['subscription_id']]);
                            $members = (int)$countQ->fetchColumn();
                            $postPerms = (array)($p['settings']['post_permissions'] ?? []);
                            $canPost = count(array_filter($postPerms, static fn($rule) => !empty($rule['can_post'])));
                            $canView = !empty($p['settings']['can_view_all']) ? $postTypeCount : count(array_filter($postPerms, static fn($rule) => ($rule['visibility'] ?? 'public') === 'public'));
                            $isActive = $p['active']; ?>
                            <tr data-plan-row>
                                <td>
                                    <div class="mp-action-stack"><?php if ($isActive && empty($p['settings']['signup_disabled'])): ?><a class="mp-button signup small" href="<?= $config['base_url'] ?>/website/create-account.php?plan=<?= rawurlencode($p['plan_key']) ?>" target="_blank"><i class="fa fa-external-link"></i> View Sign Up Page</a><?php else: ?><span class="mp-button disabled small"><i class="fa fa-ban"></i> Sign Ups Disabled</span><?php endif ?><div class="mp-action-row"><a class="mp-button edit small" href="<?= $config['base_url'] ?>/admin/membership-plans.php?id=<?= $p['subscription_id'] ?>">Edit</a>
                                            <details class="mp-row-actions">
                                                <summary>Actions <i class="fa fa-caret-down"></i></summary>
                                                <div class="mp-action-menu">
                                                    <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="clone"><input type="hidden" name="subscription_id" value="<?= $p['subscription_id'] ?>"><button type="submit"><i class="fa fa-clone"></i> Clone</button></form><button type="button" data-copy-signup-link="<?= e($config['base_url'] . '/website/create-account.php?plan=' . rawurlencode($p['plan_key'])) ?>"><i class="fa fa-copy"></i> Copy Sign-Up Link</button><button type="button" data-email-signup-link="<?= e($config['base_url'] . '/website/create-account.php?plan=' . rawurlencode($p['plan_key'])) ?>" data-plan-name="<?= e($p['subscription_name']) ?>"><i class="fa fa-envelope-o"></i> Email Sign Up Link</button><?php if ($members > 0): ?><button type="button" data-plan-action="move_members" data-plan-id="<?= $p['subscription_id'] ?>" data-plan-name="<?= e($p['subscription_name']) ?>" data-member-count="<?= $members ?>"><i class="fa fa-arrows"></i> Move Members</button><?php endif ?><?php if ($p['subscription_id'] > 3): ?><button type="button" class="danger" data-plan-action="delete" data-plan-id="<?= $p['subscription_id'] ?>" data-plan-name="<?= e($p['subscription_name']) ?>" data-member-count="<?= $members ?>"><i class="fa fa-trash"></i> Delete</button><?php elseif ($p['subscription_id'] <= 3): ?><button type="button" disabled title="Default plans are protected"><i class="fa fa-trash"></i> Delete</button><?php endif ?>
                                                </div>
                                            </details>
                                        </div>
                                    </div>
                                </td>
                                <td class="mp-plan-detail"><strong><?= e($p['subscription_name']) ?></strong><small>Membership Plan ID: <?= $p['subscription_id'] ?></small><span><?= e(ucfirst($p['settings']['account_type'] ?? 'free')) ?> Account</span><small class="mp-updated">Updated: <?= e(date('m/d/Y', strtotime((string)($p['updated_at'] ?? 'now')))) ?></small></td>
                                <td><b class="mp-count"><?= $members ?></b></td>
                                <td><span class="mp-stat-pill"><i class="fa fa-pencil-square-o"></i> Can Post (<?= $canPost ?>)</span><span class="mp-stat-pill"><i class="fa fa-search"></i> Can View (<?= $canView ?>)</span></td>
                                <td><?php if ($p['monthly_amount'] > 0): ?><div>Monthly <b class="mp-price">&#8377;<?= number_format($p['monthly_amount'], 2) ?></b></div>
                                        <div>Annually <b class="mp-price">&#8377;<?= number_format($p['yearly_amount'], 2) ?></b></div><?php endif ?><?php if (!empty($p['settings']['lead_price'])): ?><div>Lead Price <b class="mp-price">&#8377;<?= number_format((float)$p['settings']['lead_price'], 2) ?></b></div><?php endif ?>
                                </td>
                                <td><?php if (empty($p['settings']['searchable'])): ?><span class="mp-badge-off"><i class="fa fa-ban"></i> Non-Searchable</span><?php else: ?><div>Search Priority <b class="mp-limit"><?= (int)$p['settings']['search_priority'] ?></b></div><?php endif ?><div>Category Limit <b class="mp-limit"><?= e($p['settings']['category_limit']) ?></b></div>
                                </td>
                            </tr>
                        <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        </section>
        <div class="mp-modal" data-plan-modal hidden>
            <div class="mp-modal-shade" data-close-plan-modal></div>
            <section class="mp-modal-panel" role="dialog" aria-modal="true" aria-labelledby="mp-create-title">
                <header>
                    <h2 id="mp-create-title">Add Membership Plan</h2>
                    <div class="mp-modal-header-actions"><label class="mp-modal-keyword"><i class="fa fa-search"></i><input type="search" placeholder="Search by Keyword" data-modal-search></label><button class="mp-button save" type="submit" form="mp-create-form">Save Changes</button><button type="button" data-close-plan-modal aria-label="Close">&times; Close</button></div>
                </header>
                <form id="mp-create-form" method="post" enctype="multipart/form-data" class="mp-create-form"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="create">
                    <div class="mp-create-name"><label>* Membership Plan Name<input name="plan_name" required maxlength="255" autofocus></label></div>
                    <nav class="mp-tabs mp-create-tabs" role="tablist"><?php foreach ($tabs as $key => $label): ?><button type="button" class="<?= ($key === 'signups' ? 'active' : '') ?>" data-create-tab="<?= $key ?>" role="tab" aria-selected="<?= $key === 'signups' ? 'true' : 'false' ?>"><?= e($label) ?></button><?php endforeach ?></nav>
                    <div class="mp-create-content">
                        <div data-create-pane="signups">
                            <section class="mp-settings-group mp-signup-group">
                                <h2>Set Pricing Options for This Plan</h2><?php $createSettings = membership_plan_defaults();
                                                                            foreach ($schema['signups']['Set Pricing Options for This Plan'] as $key => $def): $value = $createSettings[$key] ?? ''; ?><div class="mp-setting mp-field-<?= e($key) ?>"><label for="create-<?= e($key) ?>"><?= e($def[0]) ?></label>
                                        <div class="mp-control"><?php if ($def[1] === 'select'): ?><select id="create-<?= e($key) ?>" name="settings[<?= e($key) ?>]"><?php foreach ($def[2] as $v => $label): ?><option value="<?= e($v) ?>" <?= ($key === 'account_type' && $v === 'paid') || ($key === 'signup_form' && $v === 'checkout_paid_form') || ($key === 'preferred_payment_term' && $v === 'monthly') ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select><?php elseif ($def[1] === 'yesno'): ?><div class="mp-radio"><label><input type="radio" name="settings[<?= e($key) ?>]" value="1" <?= !empty($value) ? 'checked' : '' ?>> Yes</label><label><input type="radio" name="settings[<?= e($key) ?>]" value="0" <?= empty($value) ? 'checked' : '' ?>> No</label></div><?php elseif ($def[1] === 'number'): ?><input id="create-<?= e($key) ?>" type="number" min="0" name="settings[<?= e($key) ?>]" value="<?= e($value) ?>"><?php elseif ($def[1] === 'planmoney'): ?><div class="mp-money"><span>&#8377;</span><input id="create-<?= e($key) ?>" type="number" min="0" step="0.01" name="<?= e($key) ?>" value="0.00"></div><?php elseif ($def[1] === 'money'): ?><div class="mp-money"><span>&#8377;</span><input id="create-<?= e($key) ?>" type="number" min="0" step="0.01" name="settings[<?= e($key) ?>]" value="0.00"></div><?php elseif ($def[1] === 'multi'): ?><div class="mp-multi-checks mp-billing-term-checks"><?php foreach ($def[2] as $v => $label): ?><label><input type="checkbox" name="settings[<?= e($key) ?>][]" value="<?= e($v) ?>" <?= in_array((string)$v, array_map('strval', (array)$value), true) ? 'checked' : '' ?>><?= e($label) ?></label><?php endforeach ?></div><?php elseif ($def[1] === 'richtext'): ?><textarea class="mp-richtext" id="create-<?= e($key) ?>" name="plan_description" rows="4"></textarea><?php endif ?></div>
                                    </div><?php endforeach ?><p class="mp-field-help">Enter the price and select the signup form used for this plan.</p>
                            </section><?php foreach (['Sign Up Settings', 'Change Plan - Upgrade/Downgrade Settings', 'Membership Benefits'] as $group): ?><section class="mp-settings-group mp-signup-group">
                                    <h2><?= e($group) ?></h2><?php foreach ($schema['signups'][$group] as $key => $def): $value = $createSettings[$key] ?? ''; ?><div class="mp-setting mp-field-<?= e($key) ?>"><label for="create-<?= e($key) ?>"><?= e($def[0]) ?></label>
                                            <div class="mp-control"><?php if ($def[1] === 'yesno'): ?><div class="mp-radio"><label><input id="create-<?= e($key) ?>-yes" type="radio" name="settings[<?= e($key) ?>]" value="1" <?= $value ? 'checked' : '' ?>> Yes</label><label><input id="create-<?= e($key) ?>-no" type="radio" name="settings[<?= e($key) ?>]" value="0" <?= !$value ? 'checked' : '' ?>> No</label></div><?php elseif ($def[1] === 'select'): ?><select id="create-<?= e($key) ?>" name="settings[<?= e($key) ?>]"><?php foreach ($def[2] as $v => $label): ?><option value="<?= e($v) ?>" <?= ($value !== '' && (string)$value === (string)$v) ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select><?php elseif ($def[1] === 'money'): ?><div class="mp-money"><span>&#8377;</span><input id="create-<?= e($key) ?>" type="number" min="0" step="0.01" name="settings[<?= e($key) ?>]" value="0.00"></div><?php elseif ($def[1] === 'planorder'): ?><div class="mp-planorder-tools"><button type="button" class="mp-button small" data-select-all="planorder">Select All</button><button type="button" class="mp-button outline small" data-clear-all="planorder">Deselect All</button></div>
                                                    <div class="mp-planorder-grid"><?php foreach ($def[2] as $v => $label): ?><article><label><input type="checkbox" data-planorder-enabled name="settings[upgrade_plan_ids][<?= e($v) ?>][enabled]" value="1"><?= e($label) ?></label><label>Display Order<input type="number" min="0" name="settings[upgrade_plan_ids][<?= e($v) ?>][display_order]"></label><label><input type="radio" name="settings[upgrade_plan_ids][preselected]" value="<?= e($v) ?>"> Pre-Selected Plan</label></article><?php endforeach ?></div>
                                                    <div class="mp-upgrade-claim-note">Membership plans with the Account Type ?claim? cannot be upgraded. The listing must first be claimed by a member before they can upgrade.</div><?php elseif (in_array($def[1], ['textarea', 'richtext'], true)): ?><textarea class="<?= $def[1] === 'richtext' ? 'mp-richtext' : '' ?>" id="create-<?= e($key) ?>" name="settings[<?= e($key) ?>]" rows="12"></textarea><?php elseif ($def[1] === 'lines'): ?><textarea id="create-<?= e($key) ?>" name="benefit_rows" rows="4"></textarea><?php else: ?><input id="create-<?= e($key) ?>" type="text" name="settings[<?= e($key) ?>]" value="<?= e($value) ?>"><?php endif ?>
                                            </div>
                                        </div><?php endforeach ?>
                                </section><?php endforeach ?>
                        </div><?php foreach ($tabs as $createTab => $createLabel): if ($createTab === 'signups') continue; ?><div class="mp-create-pane" data-create-pane="<?= $createTab ?>" hidden><?php foreach ($schema[$createTab] as $createGroup => $createControls): ?><section class="mp-settings-group mp-create-category <?= $createTab === 'profile' ? 'mp-profile-group' : '' ?> <?= $createTab === 'dashboard' ? 'mp-dashboard-group' : '' ?> <?= $createTab === 'search' ? 'mp-search-group' : '' ?> <?= $createTab === 'posts' ? 'mp-publishing-group' : '' ?>">
                                        <h2><?= e($createGroup) ?></h2><?php foreach ($createControls as $createKey => $createDef): if ($createTab === 'profile' && $createKey === 'profile_private_chat_send') continue;
                                                                                                                                                                                                                $createType = $createDef[1];
                                                                                                                                                                                                                $createValue = $createSettings[$createKey] ?? '';
                                                                                                                                                                                                                if ($createTab === 'posts' && $createKey === 'bookmark_favorites'): render_membership_post_features($createSettings);
                                                                                                                                                                                                                elseif ($createTab === 'posts' && in_array($createKey, ['member_specialties', 'sub_accounts', 'hide_parent_account', 'show_subaccounts_tab', 'sub_account_limit'], true)): ?><?php elseif ($createKey === 'post_permissions'): $createPermissions = (array)($createSettings['post_permissions'] ?? []);
                                                                                                                                                                                                                                                                                                                                                                                    $createTypes = [];
                                                                                                                                                                                                                                                                                                                                                                                    if (tableExists($pdo, 'data_types')) $createTypes = $pdo->query('SELECT data_id,category_name FROM data_types WHERE category_active=1 ORDER BY category_name')->fetchAll(PDO::FETCH_ASSOC); ?><div class="mp-post-head"><label><input type="checkbox" name="settings[post_all]" value="1" data-check-all-posts <?= !empty($createSettings['post_all']) ? 'checked' : '' ?> Activate/Post All</label><label><input type="checkbox" name="settings[can_view_all]" value="1" data-check-all-view <?= !empty($createSettings['can_view_all']) ? 'checked' : '' ?> Can View All</label></div>
                                        <div class="mp-post-list"><?php foreach ($createTypes as $createPost): $createPid = (string)$createPost['data_id']; ?><?php render_membership_post_row($createPost, (array)($createPermissions[$createPid] ?? [])); ?><?php endforeach ?></div><?php else: ?><div class="mp-setting mp-field-<?= e($createKey) ?>"><label for="create-<?= e($createKey) ?>"><?= e($createDef[0]) ?></label>
                                            <div class="mp-control"><?php if ($createTab === 'profile' && $createKey === 'profile_private_chat_receive'): ?><div class="mp-checks mp-chat-checks"><label><input type="checkbox" name="settings[profile_private_chat_receive]" value="1"> Enable Receiving Chat Messages</label><label><input type="checkbox" name="settings[profile_private_chat_send]" value="1"> Enable Sending Chat Messages</label></div><?php elseif ($createType === 'yesno' && $createTab === 'search' && in_array($createKey, ['search_noindex', 'search_nofollow'], true)): ?><label class="mp-switch"><input type="checkbox" name="settings[<?= e($createKey) ?>]" value="1" <?= !empty($createValue) ? 'checked' : '' ?>><span><?= !empty($createValue) ? 'ON' : 'OFF' ?></span></label><?php elseif ($createType === 'yesno'): ?><div class="mp-radio"><label><input type="radio" id="create-<?= e($createKey) ?>-yes" name="settings[<?= e($createKey) ?>]" value="1" <?= !empty($createValue) ? 'checked' : '' ?>> Yes</label><label><input type="radio" id="create-<?= e($createKey) ?>-no" name="settings[<?= e($createKey) ?>]" value="0" <?= empty($createValue) ? 'checked' : '' ?>> No</label></div><?php elseif ($createType === 'select'): ?><select id="create-<?= e($createKey) ?>" name="settings[<?= e($createKey) ?>]"><?php foreach ($createDef[2] as $createOption => $createOptionLabel): ?><option value="<?= e($createOption) ?>" <?= ((string)$createValue === (string)$createOption || ($createValue === '' && $createOption === (string)array_key_first($createDef[2]))) ? 'selected' : '' ?>><?= e($createOptionLabel) ?></option><?php endforeach ?></select><?php elseif ($createType === 'checks' || $createType === 'multi'): ?><div class="mp-<?= e($createType === 'multi' ? 'multi-checks' : 'checks') ?>"><?php foreach ($createDef[2] as $createOption => $createOptionLabel): $createOptionValue = $createType === 'multi' ? $createOption : $createOptionLabel; ?><label><input type="checkbox" name="settings[<?= e($createKey) ?>][]" value="<?= e($createOptionValue) ?>"><?= e($createOptionLabel) ?></label><?php endforeach ?></div><?php elseif ($createType === 'positions'): ?><div class="mp-position-grid"><?php $createPositions = ['map' => 'Location Map', 'quote' => 'User Quote', 'contact' => 'Contact Details', 'listing' => 'Listing Details', 'service_areas' => 'List Service Areas', 'about' => 'About', 'reviews' => 'Reviews', 'posts' => 'Posts', 'hide' => 'Hide Section'];
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        for ($createPos = 0; $createPos < 6; $createPos++): ?><label>Position <?= $createPos + 1 ?><select name="settings[profile_order][]"><?php foreach ($createPositions as $createPosValue => $createPosLabel): ?><option value="<?= $createPosValue ?>" <?= $createPosValue === 'hide' ? 'selected' : '' ?>><?= e($createPosLabel) ?></option><?php endforeach ?></select></label><?php endfor ?></div><?php elseif ($createType === 'planorder'): ?><div class="mp-planorder-tools"><button type="button" class="mp-button small" data-select-all="planorder">Select All</button><button type="button" class="mp-button outline small" data-clear-all="planorder">Deselect All</button></div>
                                                    <div class="mp-planorder-grid"><?php foreach ($createDef[2] as $createOption => $createOptionLabel): ?><article><label><input type="checkbox" data-planorder-enabled name="settings[upgrade_plan_ids][<?= e($createOption) ?>][enabled]" value="1"><?= e($createOptionLabel) ?></label><label>Display Order<input type="number" min="0" name="settings[upgrade_plan_ids][<?= e($createOption) ?>][display_order]"></label><label><input type="radio" name="settings[upgrade_plan_ids][preselected]" value="<?= e($createOption) ?>"> Pre-Selected Plan</label></article><?php endforeach ?></div><?php elseif ($createType === 'upload'): ?><label class="mp-button blue small">Upload Image<input type="file" name="badge_uploads[<?= e($createKey) ?>]" accept="image/jpeg,image/png,image/gif,image/webp"></label><?php elseif ($createType === 'color'): ?><input type="color" id="create-<?= e($createKey) ?>" name="settings[<?= e($createKey) ?>]" value="#8bd0b4"><?php elseif ($createType === 'money' || $createType === 'planmoney'): ?><div class="mp-money"><span>&#8377;</span><input type="number" min="0" step="0.01" name="<?= e($createType === 'planmoney' ? $createKey : 'settings[' . $createKey . ']') ?>" value="0.00"></div><?php elseif ($createType === 'number'): ?><input type="number" min="0" id="create-<?= e($createKey) ?>" name="settings[<?= e($createKey) ?>]" value="<?= e($createValue ?: 0) ?>"><?php elseif ($createType === 'limit'): ?><input type="text" inputmode="numeric" id="create-<?= e($createKey) ?>" name="settings[<?= e($createKey) ?>]" value="<?= e($createValue) ?>"><?php elseif ($createType === 'textarea' || $createType === 'lines'): ?><textarea id="create-<?= e($createKey) ?>" name="<?= e($createType === 'lines' ? 'benefit_rows' : 'settings[' . $createKey . ']') ?>" rows="5"></textarea><?php else: ?><input type="text" id="create-<?= e($createKey) ?>" name="settings[<?= e($createKey) ?>]" value="<?= e($createValue) ?>"><?php endif ?>
                                            </div><?php if (isset($settingHelp[$createKey])): ?><small class="mp-setting-help"><?= e($settingHelp[$createKey]) ?></small><?php endif ?>
                                        </div><?php endif ?><?php endforeach ?>
                                    </section><?php endforeach ?></div><?php endforeach ?>
                    </div>
                    <footer><button class="mp-button save" type="submit">Save Changes</button><button class="mp-button outline" type="button" data-close-plan-modal>Cancel</button></footer>
                </form>
            </section>
        </div>
    <?php else: $settings = $plan['settings'];
        $features = implode("\n", $plan['features']); ?>
        <a class="mp-back" href="<?= $config['base_url'] ?>/admin/membership-plans.php"><i class="fa fa-reply" aria-hidden="true"></i> Back</a>
        <form method="post" enctype="multipart/form-data" class="mp-editor mp-editor-v2"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="subscription_id" value="<?= $plan['subscription_id'] ?>"><input type="hidden" name="tab" value="<?= e($tab) ?>">
            <header class="mp-editor-head">
                <h1>Edit Membership Plan</h1><a class="mp-button blue" href="<?= $config['base_url'] ?>/website/create-account.php?plan=<?= rawurlencode($plan['plan_key']) ?>" target="_blank">Sign Up Page <i class="fa fa-external-link" aria-hidden="true"></i></a><input class="mp-editor-search" type="search" placeholder="Search by Keyword" data-settings-search><button class="mp-button save" type="submit">Save Changes</button>
            </header>
            <section class="mp-name"><label>* Membership Plan Name<input name="plan_name" value="<?= e($plan['subscription_name']) ?>" required></label></section>
            <nav class="mp-tabs"><?php foreach ($tabs as $key => $label): ?><a class="<?= $tab === $key ? 'active' : '' ?>" href="?id=<?= $plan['subscription_id'] ?>&tab=<?= $key ?>"><?= e($label) ?></a><?php endforeach ?></nav>
            <div class="mp-tab-content">
                <?php foreach ($schema[$tab] as $group => $controls): ?><section class="mp-settings-group <?= $tab === 'signups' ? 'mp-signup-group' : '' ?> <?= $tab === 'profile' ? 'mp-profile-group' : '' ?> <?= $tab === 'dashboard' ? 'mp-dashboard-group' : '' ?> <?= $tab === 'posts' ? 'mp-publishing-group' : '' ?> <?= $tab === 'profile' && $group === 'Select What Displays in the "Overview" Tab' ? 'mp-profile-overview' : '' ?> <?= $tab === 'profile' && $group === 'Membership Plan Badges' ? 'mp-profile-badges' : '' ?> <?= $tab === 'dashboard' && $group === 'Custom Dashboard Content' ? 'mp-dashboard-custom-content' : '' ?>">
                        <h2><?= e($group) ?></h2><?php if ($tab === 'profile' && $group === 'Select What Displays in the "Overview" Tab'): ?><div class="mp-profile-order-note"><i class="fa fa-info-circle"></i> Select the order of items that display in the main "Overview" tab on member profile pages</div><?php endif ?><?php foreach ($controls as $key => $def): $type = $def[1];
                                                                                                                                                                                                                                                                                                                                    $value = $settings[$key] ?? '';
                                                                                                                                                                                                                                                                                                                                    if ($key === 'benefit_rows') $value = $features; ?>
                            <?php if ($tab === 'posts' && $key === 'bookmark_favorites'): render_membership_post_features($settings);
                                                                                                                                                                                                                                                                                                                                    elseif ($tab === 'posts' && in_array($key, ['member_specialties', 'sub_accounts', 'hide_parent_account', 'show_subaccounts_tab', 'sub_account_limit'], true)): ?><?php elseif ($type === 'posttypes'): ?><div class="mp-post-head"><label><input type="checkbox" name="settings[post_all]" value="1" data-check-all-posts <?= $settings['post_all'] ? 'checked' : '' ?>> Activate/Post All</label><label><input type="checkbox" name="settings[can_view_all]" value="1" data-check-all-view <?= $settings['can_view_all'] ? 'checked' : '' ?>> Can View All</label></div>
                            <div class="mp-post-list">
                                <?php $types = [];
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            if (tableExists($pdo, 'data_types')) $types = $pdo->query('SELECT data_id,category_name FROM data_types WHERE category_active=1 ORDER BY category_name')->fetchAll(PDO::FETCH_ASSOC);
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            $permissions = $settings['post_permissions'] ?? [];
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            foreach ($types as $post): $pid = (string)$post['data_id'];
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                $perm = (array)($permissions[$pid] ?? []); ?>
                                    <?php render_membership_post_row($post, $perm); ?><?php endforeach ?></div>
                        <?php else: ?><div class="mp-setting mp-field-<?= e($key) ?>"><label for="setting-<?= e($key) ?>"><?= e($def[0]) ?></label>
                                <div class="mp-control">
                                    <?php if ($type === 'yesno'): ?><?php if (($tab === 'profile' && in_array($key, ['profile_hide_review_stars', 'profile_accept_reviews'], true)) || ($tab === 'search' && in_array($key, ['search_noindex', 'search_nofollow'], true))): ?><label class="mp-switch"><input type="checkbox" name="settings[<?= e($key) ?>]" value="1" <?= $value ? 'checked' : '' ?>><span><?= $value ? 'ON' : 'OFF' ?></span></label><?php elseif ($tab === 'profile' && $key === 'profile_private_chat_receive'): ?><div class="mp-checks mp-chat-checks"><label><input type="checkbox" name="settings[profile_private_chat_receive]" value="1" <?= !empty($settings['profile_private_chat_receive']) ? 'checked' : '' ?>> Enable Receiving Chat Messages</label><label><input type="checkbox" name="settings[profile_private_chat_send]" value="1" <?= !empty($settings['profile_private_chat_send']) ? 'checked' : '' ?>> Enable Sending Chat Messages</label></div><?php else: ?><div class="mp-radio"><label><input id="setting-<?= e($key) ?>-yes" type="radio" name="settings[<?= e($key) ?>]" value="1" <?= $value ? 'checked' : '' ?>> Yes</label><label><input id="setting-<?= e($key) ?>-no" type="radio" name="settings[<?= e($key) ?>]" value="0" <?= !$value ? 'checked' : '' ?>> No</label></div><?php if ($tab === 'dashboard' && $key === 'dashboard_social_login'): ?><div class="mp-social-login-warning">Social sign-in requires an OAuth provider configured on a live HTTPS domain.</div><?php endif ?><?php endif ?>
                                    <?php elseif ($type === 'select'): ?><div class="mp-select-wrap"><select id="setting-<?= e($key) ?>" name="settings[<?= e($key) ?>]"><?php foreach ($def[2] as $v => $label): ?><option value="<?= e($v) ?>" <?= (string)$value === (string)$v ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select><?php if (str_ends_with($key, '_form')): ?><a class="mp-edit-form" href="<?= $config['base_url'] ?>/admin/toolbox/form-manager/index.php" target="_blank">Edit Form <i class="fa fa-external-link" aria-hidden="true"></i></a><?php endif ?></div>
                                    <?php elseif ($type === 'checks'): ?><div class="mp-checks"><?php foreach ($def[2] as $v): ?><label><input type="checkbox" name="settings[<?= e($key) ?>][]" value="<?= e($v) ?>" <?= in_array($v, (array)$value, true) ? 'checked' : '' ?>><?= e($v) ?></label><?php endforeach ?></div>
                                        <?php elseif ($type === 'multi'): ?><?php if ($key === 'hidden_members'): ?><div class="mp-planorder-tools"><button type="button" class="mp-button small" data-select-all="hidden_members">Select All</button><button type="button" class="mp-button outline small" data-clear-all="hidden_members">Deselect All</button></div><?php endif ?><div class="mp-multi-checks"><?php foreach ($def[2] as $v => $label): ?><label><input type="checkbox" name="settings[<?= e($key) ?>][]" value="<?= e($v) ?>" <?= in_array((string)$v, array_map('strval', (array)$value), true) ? 'checked' : '' ?>><?= e($label) ?></label><?php endforeach ?></div>
                                <?php elseif ($type === 'planorder'): ?><div class="mp-planorder-tools"><button type="button" class="mp-button small" data-select-all="planorder">Select All</button><button type="button" class="mp-button outline small" data-clear-all="planorder">Deselect All</button></div>
                                    <div class="mp-planorder-grid"><?php foreach ($def[2] as $v => $label): $planOption = $value[(string)$v] ?? []; ?><article><label><input type="checkbox" data-planorder-enabled name="settings[<?= e($key) ?>][<?= e($v) ?>][enabled]" value="1" <?= isset($planOption['display_order']) ? 'checked' : '' ?>><?= e($label) ?></label><label>Display Order<input type="number" min="0" name="settings[<?= e($key) ?>][<?= e($v) ?>][display_order]" value="<?= e($planOption['display_order'] ?? '') ?>"></label><label><input type="radio" name="settings[<?= e($key) ?>][preselected]" value="<?= e($v) ?>" <?= !empty($planOption['preselected']) ? 'checked' : '' ?>> Pre-Selected Plan</label></article><?php endforeach ?></div>
                                    <div class="mp-info-note">Select membership plans members can upgrade or downgrade their accounts to.</div>
                                <?php elseif ($type === 'positions'): ?><div class="mp-position-grid"><?php $positions = ['map' => 'Location Map', 'quote' => 'User Quote', 'contact' => 'Contact Details', 'listing' => 'Listing Details', 'service_areas' => 'List Service Areas', 'about' => 'About', 'reviews' => 'Reviews', 'posts' => 'Posts', 'hide' => 'Hide Section'];
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                for ($pos = 0; $pos < 6; $pos++): ?><label>Position <?= $pos + 1 ?><select name="settings[profile_order][]"><?php foreach ($positions as $v => $label): ?><option value="<?= $v ?>" <?= ($value[$pos] ?? 'hide') === $v ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label><?php endfor ?></div>
                                <?php elseif ($type === 'lines'): ?><textarea id="setting-<?= e($key) ?>" name="benefit_rows" rows="10"><?= e($value) ?></textarea>
                                <?php elseif ($type === 'number'): ?><input id="setting-<?= e($key) ?>" type="number" min="0" name="settings[<?= e($key) ?>]" value="<?= e($value) ?>">
                                <?php elseif ($type === 'limit'): ?><input id="setting-<?= e($key) ?>" type="text" inputmode="numeric" name="settings[<?= e($key) ?>]" value="<?= e($value) ?>">
                                <?php elseif ($type === 'planmoney'): ?><div class="mp-money"><span>&#8377;</span><input id="setting-<?= e($key) ?>" type="number" min="0" step="0.01" name="<?= e($key) ?>" value="<?= e($key === 'monthly_amount' ? $plan['monthly_amount'] : $plan['yearly_amount']) ?>"></div>
                                <?php elseif ($type === 'money'): ?><div class="mp-money"><span>&#8377;</span><input id="setting-<?= e($key) ?>" type="number" min="0" step="0.01" name="settings[<?= e($key) ?>]" value="<?= e($value) ?>"></div>
                                <?php elseif ($type === 'color'): ?><input id="setting-<?= e($key) ?>" type="color" name="settings[<?= e($key) ?>]" value="<?= e($value ?: '#ffffff') ?>">
                                <?php elseif (in_array($type, ['textarea', 'richtext'], true)): ?><textarea class="<?= $type === 'richtext' ? 'mp-richtext' : '' ?>" id="setting-<?= e($key) ?>" name="<?= $key === 'plan_description' ? 'plan_description' : 'settings[' . e($key) . ']' ?>" rows="5"><?= e($key === 'plan_description' ? $plan['description'] : $value) ?></textarea>
                                <?php elseif ($type === 'upload'): $badgePreview = $value ? (preg_match('#^https?://#i', (string)$value) ? (string)$value : $config['base_url'] . '/website/' . ltrim((string)$value, '/')) : '';
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                $badgeSize = $key === 'dashboard_badge_image' ? '250px x 250px' : '50px x 50px'; ?><div class="mp-upload mp-badge-upload">
                                        <div class="mp-upload-preview"><?php if ($badgePreview): ?><img src="<?= e($badgePreview) ?>" alt="<?= e($def[0]) ?>"><?php else: ?><span>Upload Image<br><i class="fa fa-cloud-upload fa-2x"></i></span><?php endif ?></div><input type="hidden" name="settings[<?= e($key) ?>]" value="<?= e($value) ?>"><label class="mp-button blue small">Upload Image<input type="file" name="badge_uploads[<?= e($key) ?>]" accept="image/jpeg,image/png,image/gif,image/webp" data-badge-preview></label><small>Recommended size <?= $badgeSize ?></small>
                                    </div>
                                    <?php else: ?><?php if ($key === 'search_slug'): ?><div class="mp-slug"><span>https://<?= e($_SERVER['HTTP_HOST'] ?? 'localhost') ?>/</span><input id="setting-<?= e($key) ?>" type="text" name="settings[<?= e($key) ?>]" value="<?= e($value) ?>" placeholder="Example: pro-members"></div><?php elseif ($key === 'checkout_id'): ?><div class="mp-checkout-url"><span><?= e($config['base_url']) ?>/website/create-account.php?plan=<?= e($plan['plan_key']) ?></span><input id="setting-<?= e($key) ?>" type="text" name="settings[<?= e($key) ?>]" value="<?= e($value ?: $plan['subscription_id']) ?>"><a href="<?= $config['base_url'] ?>/website/create-account.php?plan=<?= rawurlencode($plan['plan_key']) ?>" target="_blank">View Page <i class="fa fa-external-link" aria-hidden="true"></i></a></div><small class="mp-field-help">The unique URL ID for this membership plan. Its ID is assigned automatically.</small><?php else: ?><input id="setting-<?= e($key) ?>" type="text" name="settings[<?= e($key) ?>]" value="<?= e($value) ?>"><?php endif ?><?php endif ?><?php if (isset($settingHelp[$key])): ?><small class="mp-setting-help"><?= e($settingHelp[$key]) ?></small><?php endif ?>
                                </div>
                            </div><?php endif ?><?php endforeach ?><?php if ($group === 'Highlight Member Profiles'): ?><div class="mp-highlight-preview">
                                <div class="mp-preview-avatar"></div>
                                <div><strong>Sample Member Listing</strong><span>Sample Company Name</span>
                                    <p><span class="mp-preview-stars" aria-label="5 out of 5 stars">&#9733;&#9733;&#9733;&#9733;&#9733;</span> Rated 5/5 &middot; verified</p><small>Lorem ipsum dolor sit amet, consectetur adipiscing elit. View Listing &middot; Contact Now</small>
                                </div>
                            </div><?php endif ?>
                    </section><?php endforeach ?>
            </div>
            <footer class="mp-editor-foot"><button class="mp-button save" type="submit">Save Changes</button></footer>
        </form>
    <?php endif ?>
</section>
<div class="mp-delete-modal" data-membership-action-modal hidden>
    <div class="mp-delete-shade" data-close-membership-action></div>
    <section class="mp-delete-panel" role="dialog" aria-modal="true" aria-labelledby="mp-delete-title">
        <h2 id="mp-delete-title">Membership Plan Delete Options</h2><label class="mp-delete-selected">Selected Membership Plan:<select data-action-plan>
                <option value="">Select a membership plan</option><?php $actionCountQ = $pdo->prepare('SELECT COUNT(*) FROM users_data WHERE subscription_id=?');
                                                                    foreach ($plans as $optionPlan): $actionCountQ->execute([$optionPlan['subscription_id']]);
                                                                        $actionMemberCount = (int)$actionCountQ->fetchColumn(); ?><option value="<?= $optionPlan['subscription_id'] ?>"><?= e($optionPlan['subscription_name']) ?> - <?= $actionMemberCount ?> members</option><?php endforeach ?>
            </select></label><label class="mp-delete-action-label">What would you like to do?<select data-action-choice>
                <option value="">(select from the list)</option>
                <option value="move_members">Move Members</option>
                <option value="delete">Delete Membership Plan</option>
            </select></label>
        <div class="mp-delete-destination" data-destination-wrap hidden><label>Move members to:<select data-destination-plan><?php foreach ($plans as $optionPlan): ?><option value="<?= $optionPlan['subscription_id'] ?>" <?= empty($optionPlan['active']) ? 'disabled' : '' ?>><?= e($optionPlan['subscription_name']) ?></option><?php endforeach ?></select></label></div>
        <form method="post" data-membership-action-form><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="subscription_id" data-action-id><input type="hidden" name="action" data-action-name><input type="hidden" name="destination_subscription_id" data-destination-id><button class="mp-delete-continue" type="submit">Continue</button></form><button class="mp-delete-close" type="button" data-close-membership-action>Cancel</button>
    </section>
</div>
<script>
    (() => {
        let active = null;

        function close() {
            if (!active) return;
            active.menu.removeAttribute('style');
            active.menu.classList.remove('mp-action-menu-portal');
            active.details.appendChild(active.menu);
            active.details.open = false;
            active = null
        }
        document.querySelectorAll('.mp-row-actions').forEach(details => {
            const summary = details.querySelector('summary'),
                menu = details.querySelector('.mp-action-menu');
            summary.addEventListener('click', e => {
                e.preventDefault();
                if (active?.details === details) {
                    close();
                    return
                }
                close();
                details.open = true;
                document.body.appendChild(menu);
                menu.classList.add('mp-action-menu-portal');
                menu.style.display = 'block';
                const r = summary.getBoundingClientRect();
                menu.style.left = Math.max(8, Math.min(r.left, innerWidth - menu.offsetWidth - 8)) + 'px';
                menu.style.top = Math.max(8, r.bottom + menu.offsetHeight > innerHeight ? r.top - menu.offsetHeight : r.bottom + 4) + 'px';
                active = {
                    details,
                    menu
                }
            })
        });
        document.addEventListener('click', e => {
            if (active && !active.menu.contains(e.target) && !active.details.contains(e.target)) close()
        });
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape') close()
        });
        window.addEventListener('resize', close)
    })();
    (() => {
        function copyText(value) {
            if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(value);
            const field = document.createElement('textarea');
            field.value = value;
            field.style.position = 'fixed';
            field.style.opacity = '0';
            document.body.appendChild(field);
            field.select();
            const copied = document.execCommand('copy');
            field.remove();
            return copied ? Promise.resolve() : Promise.reject()
        }
        document.addEventListener('click', event => {
            const copy = event.target.closest('[data-copy-signup-link]'),
                email = event.target.closest('[data-email-signup-link]');
            if (copy) {
                copyText(copy.dataset.copySignupLink).then(() => window.alert('Sign-up link copied.')).catch(() => window.prompt('Copy this sign-up link:', copy.dataset.copySignupLink))
            }
            if (email) {
                const subject = 'Sign up for ' + email.dataset.planName;
                const body = 'You can sign up for ' + email.dataset.planName + ' using this link: ' + email.dataset.emailSignupLink;
                window.location.href = 'mailto:?subject=' + encodeURIComponent(subject) + '&body=' + encodeURIComponent(body)
            }
        })
    })();
    (() => {
        const modal = document.querySelector('[data-membership-action-modal]');
        if (!modal) return;
        const planSelect = modal.querySelector('[data-action-plan]'),
            choice = modal.querySelector('[data-action-choice]'),
            destination = modal.querySelector('[data-destination-plan]'),
            destinationWrap = modal.querySelector('[data-destination-wrap]'),
            form = modal.querySelector('[data-membership-action-form]'),
            continueButton = modal.querySelector('.mp-delete-continue');
        let memberCount = 0;
        const refresh = () => {
            const action = choice.value;
            destinationWrap.hidden = action !== 'move_members';
            form.querySelector('[data-action-name]').value = action;
            form.querySelector('[data-destination-id]').value = destination.value;
            continueButton.disabled = !action || (action === 'move_members' && !destination.value) || (action === 'delete' && memberCount > 0);
            Array.from(destination.options).forEach(option => option.disabled = option.value === planSelect.value)
        };
        const setOptions = () => {
            const option = planSelect.options[planSelect.selectedIndex],
                match = option.textContent.match(/- (\d+) members$/);
            memberCount = match ? Number(match[1]) : 0;
            choice.innerHTML = '<option value="">(select from the list)</option>' + (memberCount ? '<option value="move_members">Move Members (' + memberCount + ')</option>' : '') + (!memberCount ? '<option value="delete">Delete Membership Plan</option>' : '');
            modal.querySelector('[data-action-id]').value = planSelect.value;
            Array.from(destination.options).forEach(item => item.hidden = item.value === planSelect.value);
            destination.value = Array.from(destination.options).find(item => item.value !== planSelect.value && !item.disabled)?.value || '';
            refresh()
        };
        document.querySelectorAll('[data-plan-action]').forEach(button => button.addEventListener('click', () => {
            planSelect.value = button.dataset.planId;
            planSelect.options[planSelect.selectedIndex].text = button.dataset.planName + ' - ' + button.dataset.memberCount + ' members';
            setOptions();
            modal.hidden = false;
            document.body.classList.add('mp-modal-open')
        }));
        planSelect.addEventListener('change', setOptions);
        choice.addEventListener('change', refresh);
        destination.addEventListener('change', refresh);
        modal.querySelectorAll('[data-close-membership-action]').forEach(button => button.addEventListener('click', () => {
            modal.hidden = true;
            document.body.classList.remove('mp-modal-open')
        }));
    })();
    (() => {
        const modal = document.querySelector('[data-plan-modal]');
        modal?.querySelectorAll('[data-create-tab]').forEach(tab => tab.addEventListener('click', () => {
            const selected = tab.dataset.createTab;
            modal.querySelectorAll('[data-create-tab]').forEach(item => {
                const active = item === tab;
                item.classList.toggle('active', active);
                item.setAttribute('aria-selected', active ? 'true' : 'false')
            });
            modal.querySelectorAll('[data-create-pane]').forEach(pane => {
                pane.hidden = pane.dataset.createPane !== selected
            });
            const body = modal.querySelector('.mp-modal-body-scroll');
            if (body) body.scrollTop = 0
        }));
        document.querySelector('[data-open-plan-modal]')?.addEventListener('click', () => {
            modal.hidden = false;
            document.body.classList.add('mp-modal-open');
            modal.querySelector('input[name="plan_name"]')?.focus()
        });
        document.querySelectorAll('[data-close-plan-modal]').forEach(b => b.addEventListener('click', () => {
            modal.hidden = true;
            document.body.classList.remove('mp-modal-open')
        }));
        document.querySelector('[data-plan-search]')?.addEventListener('input', e => {
            const q = e.target.value.toLowerCase();
            document.querySelectorAll('[data-plan-row]').forEach(row => row.hidden = !row.textContent.toLowerCase().includes(q))
        });
        const filterSettings = (input) => {
            const q = input.value.toLowerCase();
            input.closest('.mp-modal-panel')?.querySelectorAll('.mp-setting').forEach(row => row.hidden = q !== '' && !row.textContent.toLowerCase().includes(q));
            document.querySelector('.mp-editor')?.querySelectorAll('.mp-setting').forEach(row => row.hidden = q !== '' && !row.textContent.toLowerCase().includes(q))
        };
        document.querySelector('[data-modal-search]')?.addEventListener('input', e => filterSettings(e.target));
        document.querySelector('[data-settings-search]')?.addEventListener('input', e => filterSettings(e.target));
        document.querySelectorAll('[data-select-all],[data-clear-all]').forEach(button => button.addEventListener('click', () => {
            const key = button.dataset.selectAll || button.dataset.clearAll,
                checked = button.hasAttribute('data-select-all');
            if (key === 'planorder') document.querySelectorAll('[data-planorder-enabled]').forEach(input => input.checked = checked);
            else document.querySelectorAll(`input[name="settings[${key}][]"]`).forEach(input => input.checked = checked)
        }));
        document.querySelectorAll('[data-check-all-posts],[data-check-all-view]').forEach(control => control.addEventListener('change', () => document.querySelectorAll(control.hasAttribute('data-check-all-posts') ? '[name$="[can_post]"]' : '[name$="[visibility]"]').forEach(input => {
            if (input.type === 'checkbox') input.checked = control.checked;
            else if (control.checked) input.value = 'public'
        })));
    })();
</script>
<script>
    (() => {
        if (!window.ClassicEditor) return;
        const initialized = new WeakSet();
        const toolbar = ['heading', '|', 'bold', 'italic', 'link', 'bulletedList', 'numberedList', 'blockQuote', 'undo', 'redo'];

        function mount(root) {
            (root || document).querySelectorAll('.mp-richtext').forEach(textarea => {
                if (initialized.has(textarea)) return;
                initialized.add(textarea);
                ClassicEditor.create(textarea, {
                    toolbar
                }).catch(error => {
                    initialized.delete(textarea);
                    console.error('Membership plan editor could not start', error)
                })
            })
        }
        const editor = document.querySelector('.mp-editor');
        if (editor) mount(editor);
        document.querySelector('[data-open-plan-modal]')?.addEventListener('click', () => window.setTimeout(() => mount(document.querySelector('[data-plan-modal]')), 80));
    })();
</script>
<script>
    document.querySelectorAll('[data-badge-preview]').forEach(function(input) {
        input.addEventListener('change', function() {
            var file = input.files && input.files[0],
                preview = input.closest('.mp-badge-upload').querySelector('.mp-upload-preview');
            if (!file || !preview) return;
            var url = URL.createObjectURL(file);
            preview.innerHTML = '';
            var image = document.createElement('img');
            image.src = url;
            image.alt = 'Selected badge preview';
            preview.appendChild(image)
        })
    });
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>