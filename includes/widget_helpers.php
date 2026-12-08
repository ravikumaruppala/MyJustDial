<?php

const WIDGET_MANAGER_KIND_META = 'mjd_widget_manager_kind';
const WIDGET_MANAGER_STATUS_META = 'mjd_widget_manager_status';
const WIDGET_MANAGER_REVISION_META = 'mjd_widget_manager_revision';
const WIDGET_MANAGER_CREATED_META = 'mjd_widget_manager_created_at';
const WIDGET_MANAGER_SHORTCODE_ALIAS_META = 'mjd_widget_manager_shortcode_alias';

function widget_shortcode_token(string $name): string
{
    $name = trim($name);
    return preg_match('/[\[\]\r\n]/', $name) ? '' : $name;
}

function add_widget_shortcode_alias(PDO $pdo, int $widgetId, string $shortCode): void
{
    if ($shortCode === '') {
        return;
    }

    $aliasExists = $pdo->prepare("SELECT COUNT(*) FROM users_meta WHERE `database`='data_widgets' AND database_id=? AND `key`=? AND `value`=?");
    $aliasExists->execute([$widgetId, WIDGET_MANAGER_SHORTCODE_ALIAS_META, $shortCode]);
    if ((int)$aliasExists->fetchColumn() === 0) {
        $pdo->prepare("INSERT INTO users_meta (`database`,database_id,`key`,`value`,date_added) VALUES ('data_widgets',?,?,?,?)")
            ->execute([$widgetId, WIDGET_MANAGER_SHORTCODE_ALIAS_META, $shortCode, date('Y-m-d H:i:s')]);
    }
}

function widget_manager_meta(PDO $pdo, int $widgetId, string $key): ?string
{
    $stmt = $pdo->prepare("SELECT `value` FROM users_meta WHERE `database`='data_widgets' AND database_id=? AND `key`=? ORDER BY meta_id DESC LIMIT 1");
    $stmt->execute([$widgetId, $key]);
    $value = $stmt->fetchColumn();
    return $value === false ? null : (string)$value;
}

function set_widget_manager_meta(PDO $pdo, int $widgetId, string $key, string $value): void
{
    $stmt = $pdo->prepare("SELECT meta_id FROM users_meta WHERE `database`='data_widgets' AND database_id=? AND `key`=? ORDER BY meta_id DESC LIMIT 1");
    $stmt->execute([$widgetId, $key]);
    $metaId = $stmt->fetchColumn();
    if ($metaId !== false) {
        $pdo->prepare('UPDATE users_meta SET `value`=?,date_added=? WHERE meta_id=?')
            ->execute([$value, date('Y-m-d H:i:s'), (int)$metaId]);
        return;
    }

    $pdo->prepare("INSERT INTO users_meta (`database`,database_id,`key`,`value`,date_added) VALUES ('data_widgets',?,?,?,?)")
        ->execute([$widgetId, $key, $value, date('Y-m-d H:i:s')]);
}

function insert_data_widget(PDO $pdo, string $name, string $shortCode, string $type, string $html, string $css, string $javascript, string $kind, string $status = 'enabled'): int
{
    $now = date('Y-m-d H:i:s');
    $javascript = ensure_widget_javascript_tags($javascript);
    $stmt = $pdo->prepare('INSERT INTO data_widgets (widget_name,widget_type,widget_data,widget_style,widget_class,widget_viewport,date_updated,updated_by,short_code,div_id,bootstrap_enabled,ssl_enabled,mobile_enabled,widget_html_element,widget_javascript,file_type,widget_settings,widget_values) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $stmt->execute([
        $name, $type, $html, $css, '', 'front', $now,
        (string)($_SESSION['admin_id'] ?? ''), $shortCode, '',
        1, 1, 1, 'div', $javascript, 'html', '', '',
    ]);

    $widgetId = (int)$pdo->lastInsertId();
    set_widget_manager_meta($pdo, $widgetId, WIDGET_MANAGER_KIND_META, $kind);
    set_widget_manager_meta($pdo, $widgetId, WIDGET_MANAGER_STATUS_META, $status);
    set_widget_manager_meta($pdo, $widgetId, WIDGET_MANAGER_CREATED_META, $now);
    return $widgetId;
}

function update_data_widget(PDO $pdo, int $widgetId, string $name, string $shortCode, string $type, string $html, string $css, string $javascript): void
{
    $javascript = ensure_widget_javascript_tags($javascript);
    $stmt = $pdo->prepare('UPDATE data_widgets SET widget_name=?,short_code=?,widget_type=?,widget_data=?,widget_style=?,widget_javascript=?,date_updated=?,updated_by=? WHERE widget_id=?');
    $stmt->execute([
        $name, $shortCode, $type, $html, $css, $javascript,
        date('Y-m-d H:i:s'), (string)($_SESSION['admin_id'] ?? ''), $widgetId,
    ]);
}

function save_widget_revision(PDO $pdo, int $widgetId, string $html, string $css, string $javascript): int
{
    $snapshot = json_encode([
        'html'=>$html,
        'css'=>$css,
        'javascript'=>$javascript,
        'updated_by'=>(int)($_SESSION['admin_id'] ?? 0),
        'updated_by_email'=>(string)($_SESSION['admin_email'] ?? ''),
    ], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
    if ($snapshot === false) throw new RuntimeException('Unable to encode widget history.');
    $pdo->prepare("INSERT INTO users_meta (`database`,database_id,`key`,`value`,date_added) VALUES ('data_widgets',?,?,?,?)")
        ->execute([$widgetId, WIDGET_MANAGER_REVISION_META, $snapshot, date('Y-m-d H:i:s')]);
    return (int)$pdo->lastInsertId();
}

function ensure_widget_javascript_tags(string $javascript): string
{
    $javascript = trim($javascript);
    if ($javascript === '') return '';
    if (preg_match('/^\s*<script\b[^>]*>[\s\S]*<\/script\s*>\s*$/i', $javascript)) return $javascript;
    return "<script>\n" . $javascript . "\n</script>";
}

function find_data_widget(PDO $pdo, int $widgetId): ?array
{
    $stmt = $pdo->prepare("SELECT w.*,
        COALESCE((SELECT `value` FROM users_meta WHERE `database`='data_widgets' AND database_id=w.widget_id AND `key`=? ORDER BY meta_id DESC LIMIT 1),'enabled') AS widget_status,
        COALESCE((SELECT `value` FROM users_meta WHERE `database`='data_widgets' AND database_id=w.widget_id AND `key`=? ORDER BY meta_id DESC LIMIT 1),'custom') AS manager_kind
        FROM data_widgets w WHERE w.widget_id=? LIMIT 1");
    $stmt->execute([WIDGET_MANAGER_STATUS_META, WIDGET_MANAGER_KIND_META, $widgetId]);
    $widget = $stmt->fetch(PDO::FETCH_ASSOC);
    return $widget ?: null;
}

function ensure_widget_manager_record(PDO $pdo, string $name, string $shortCode, string $type, string $html, string $css, string $javascript, string $kind): void
{
    $stmt = $pdo->prepare('SELECT widget_id FROM data_widgets WHERE short_code=? OR widget_name=? ORDER BY CASE WHEN short_code=? THEN 0 ELSE 1 END,widget_id LIMIT 1');
    $stmt->execute([$shortCode, $name, $shortCode]);
    $widgetId = $stmt->fetchColumn();
    if ($widgetId === false) {
        insert_data_widget($pdo, $name, $shortCode, $type, $html, $css, $javascript, $kind);
        return;
    }

    $widgetId = (int)$widgetId;
    if (widget_manager_meta($pdo, $widgetId, WIDGET_MANAGER_KIND_META) === null) {
        set_widget_manager_meta($pdo, $widgetId, WIDGET_MANAGER_KIND_META, $kind);
    }
    if (widget_manager_meta($pdo, $widgetId, WIDGET_MANAGER_STATUS_META) === null) {
        set_widget_manager_meta($pdo, $widgetId, WIDGET_MANAGER_STATUS_META, 'enabled');
    }
    add_widget_shortcode_alias($pdo, $widgetId, $shortCode);
}

function ensure_widget_manager_records(PDO $pdo): void
{
    $todoHtml = '<div class="mjd-todo"><h2>To-Do List</h2><div class="mjd-todo-row"><input type="text" class="mjd-todo-input" placeholder="Add a task"><button type="button" class="mjd-todo-add">Add</button></div><ul class="mjd-todo-list"></ul></div>';
    $todoCss = '.mjd-todo{border:1px solid #dfe4e9;border-radius:8px;padding:16px;background:#fff}.mjd-todo-row{display:flex;gap:8px}.mjd-todo-input{flex:1;padding:8px;border:1px solid #ccd4dc;border-radius:4px}.mjd-todo-add{border:0;border-radius:4px;background:#008a71;color:#fff;padding:8px 14px}.mjd-todo-list{padding-left:20px}.mjd-todo-list li{margin:8px 0}';
    $todoJs = ensure_widget_javascript_tags('document.querySelectorAll(".mjd-todo").forEach(function(root){var input=root.querySelector(".mjd-todo-input"),button=root.querySelector(".mjd-todo-add"),list=root.querySelector(".mjd-todo-list");function add(){var text=input.value.trim();if(!text)return;var li=document.createElement("li");li.textContent=text;list.appendChild(li);input.value="";}button.addEventListener("click",add);input.addEventListener("keydown",function(e){if(e.key==="Enter")add();});});');
    $legacyDHtml = '<div class="mjd-formfields-d"><label>Contact preference</label><select class="mjd-condition"><option value="">Select</option><option value="email">Email</option><option value="phone">Phone</option></select><div class="mjd-condition-email" style="display:none"><label>Email Address</label><input type="email"></div><div class="mjd-condition-phone" style="display:none"><label>Phone Number</label><input type="tel"></div></div>';
    $previousDHtml = '<div class="mjd-formfields-d"><label>Contact preference</label><select class="mjd-condition"><option value="">Select</option><option value="email">Email</option><option value="phone">Phone</option><option value="other">Other</option></select><div class="mjd-condition-email" hidden><label>Email Address</label><input type="email"></div><div class="mjd-condition-phone" hidden><label>Phone Number</label><input type="tel"></div><div class="mjd-condition-additional" hidden><label>Field 4: Company</label><input type="text" name="company"><label>Field 5: Additional details</label><textarea name="additional_details"></textarea></div></div>';
    $previousDJs = ensure_widget_javascript_tags('document.querySelectorAll(".mjd-formfields-d").forEach(function(root){var select=root.querySelector(".mjd-condition"),email=root.querySelector(".mjd-condition-email"),phone=root.querySelector(".mjd-condition-phone"),additional=root.querySelector(".mjd-condition-additional");function update(){var value=select.value;email.hidden=value!=="email";phone.hidden=value!=="phone";additional.hidden=value!=="other";}select.addEventListener("change",update);update();});');
    $formFieldCss = '.mjd-form-field{margin:0 0 16px}.mjd-form-field label{display:block;margin-bottom:6px;font-weight:600}.mjd-form-field input,.mjd-form-field select,.mjd-form-field textarea{box-sizing:border-box;width:100%;padding:10px 12px;border:1px solid #ccd4dc;border-radius:4px;font:inherit}.mjd-form-field textarea{min-height:96px;resize:vertical}';
    $fieldAHtml = '<div class="mjd-formfields-a"><div class="mjd-form-field"><label>First Name<input type="text" name="first_name" autocomplete="given-name" required></label></div></div>';
    $fieldBHtml = '<div class="mjd-formfields-b"><div class="mjd-form-field"><label>Last Name<input type="text" name="last_name" autocomplete="family-name" required></label></div></div>';
    $fieldCHtml = '<div class="mjd-formfields-c"><div class="mjd-form-field"><label>Choose a service<select class="mjd-service-type" name="service_type" required><option value="">Select a service</option><option value="consultation">Consultation</option><option value="installation">Installation</option><option value="other">Other</option></select></label></div></div>';
    $fieldFHtml = '<div class="mjd-form-field"><label>Company<input type="text" name="company"></label></div>';
    $fieldGHtml = '<div class="mjd-form-field"><label>Additional Details<textarea name="additional_details"></textarea></label></div>';
    $fieldEHtml = '<div class="mjd-formfields-e">[widget=formfieldsa][widget=formfieldsb][widget=formfieldsc]<div class="mjd-formfields-e-field4" hidden>[widget=formfieldf]</div><div class="mjd-formfields-e-field5" hidden>[widget=formfieldsg]</div></div>';
    $fieldEJs = ensure_widget_javascript_tags('document.querySelectorAll(".mjd-formfields-e").forEach(function(root){var select=root.querySelector(".mjd-service-type"),field4=root.querySelector(".mjd-formfields-e-field4"),field5=root.querySelector(".mjd-formfields-e-field5");if(!select||!field4||!field5)return;function update(){var show=select.value==="other";field4.hidden=!show;field5.hidden=!show;var company=field4.querySelector("input"),details=field5.querySelector("textarea");if(company)company.required=show;if(details)details.required=show;}select.addEventListener("change",update);update();});');
    $sidebarWidgetCss = '.mjd-sidebar-widget{box-sizing:border-box;margin:0 0 18px;padding:20px;border:1px solid #e4e8ed;border-radius:12px;background:#fff;box-shadow:0 4px 12px rgba(16,24,40,.06)}.mjd-sidebar-widget h2,.mjd-sidebar-widget h3{margin:0 0 12px;font-size:20px}.mjd-sidebar-widget p{margin:0 0 12px}.mjd-sidebar-widget label{display:block;margin:0 0 6px;font-weight:600}.mjd-sidebar-widget input,.mjd-sidebar-widget select{box-sizing:border-box;width:100%;min-height:42px;margin:0 0 12px;padding:9px 11px;border:1px solid #ccd4dc;border-radius:7px;font:inherit}.mjd-sidebar-widget button,.mjd-sidebar-widget .mjd-sidebar-button{display:inline-block;width:100%;padding:11px 14px;border:0;border-radius:7px;background:#0874bd;color:#fff;text-align:center;text-decoration:none;font:600 15px Arial,sans-serif;cursor:pointer}.mjd-sidebar-widget .mjd-sidebar-muted{color:#667085;font-size:14px}.mjd-sidebar-widget ul{margin:0;padding-left:20px}.mjd-sidebar-widget li{margin:0 0 7px}.mjd-sidebar-share{display:flex;flex-wrap:wrap;gap:8px}.mjd-sidebar-share a{padding:7px 10px;border-radius:6px;background:#eef4f8;color:#135c8e;text-decoration:none}';
    $sidebarWidgets = [
        ['Search Module - Keyword_Location','<section class="mjd-sidebar-widget"><h3>Find Members</h3><form action="search.php" method="get"><label for="mjd-keyword">What do you need?</label><input id="mjd-keyword" name="keyword" placeholder="Name or keyword"><label for="mjd-location">Search by location</label><input id="mjd-location" name="location" placeholder="City or postal code"><button type="submit">Search Now</button></form></section>'],
        ['Module - Global Website Search','<section class="mjd-sidebar-widget"><h3>Search Website</h3><form action="search.php" method="get"><label class="sr-only" for="mjd-site-keyword">Search by keyword</label><input id="mjd-site-keyword" name="keyword" placeholder="Search by keyword"><button type="submit">Search Now</button></form></section>'],
        ['Banner - Responsive Size','<section class="mjd-sidebar-widget"><h3>Grow Your Business</h3><p>Get discovered by customers searching for local professionals.</p><a class="mjd-sidebar-button" href="membership-plans.php">Get Listed Today</a></section>'],
        ['Module - Posted by Author Snapshot','<section class="mjd-sidebar-widget"><h3>About the Author</h3><p class="mjd-sidebar-muted">Explore more community articles and member stories.</p><a href="blog.php">Browse all articles</a></section>'],
        ['Module - Post Location Map','<section class="mjd-sidebar-widget"><h3>Find Local Members</h3><p class="mjd-sidebar-muted">Search member listings by city or postal code.</p><a href="search.php">Open directory search</a></section>'],
        ['Module - Post Meta Details v2.0','<section class="mjd-sidebar-widget"><h3>Explore the Blog</h3><p>Read practical updates and stories from our community.</p><a href="blog.php">More articles</a></section>'],
        ['Display - Related Posts by Category','<section class="mjd-sidebar-widget"><h3>Related Articles</h3><p class="mjd-sidebar-muted">Browse the latest articles from our community.</p><a href="blog.php">View all articles</a></section>'],
        ['Module - Social Share','<section class="mjd-sidebar-widget"><h3>Share This Page</h3><div class="mjd-sidebar-share"><a target="_blank" rel="noopener" data-mjd-share="facebook" href="https://www.facebook.com/sharer/sharer.php">Facebook</a><a target="_blank" rel="noopener" data-mjd-share="linkedin" href="https://www.linkedin.com/sharing/share-offsite/">LinkedIn</a><a href="#" data-mjd-copy-page>Copy link</a></div></section>'],
        ['Module - Member Contact Form','<section class="mjd-sidebar-widget"><h3>Contact this Member</h3>[form=member_message_form]</section>'],
        ['Module - Member Related Searches','<section class="mjd-sidebar-widget"><h3>Related Searches</h3><ul><li><a href="search.php">Browse all members</a></li><li><a href="search.php?sort=name">Browse by name</a></li></ul></section>'],
        ['Search Module - Dynamic Sidebar Search','<section class="mjd-sidebar-widget"><h3>Find Members</h3><form action="search.php" method="get"><label for="mjd-dynamic-keyword">What do you need?</label><input id="mjd-dynamic-keyword" name="keyword" placeholder="Name or keyword"><label for="mjd-dynamic-location">Search by location</label><input id="mjd-dynamic-location" name="location" placeholder="City or postal code"><button type="submit">Search Now</button></form></section>'],
        ['Module - Newsletter Sign Up Form','<section class="mjd-sidebar-widget"><h3>Join Our Newsletter</h3><p class="mjd-sidebar-muted">Get updates and helpful information from our community.</p><a class="mjd-sidebar-button" href="form.php?name=newsletter_modal_signup">Sign Up</a></section>'],
        ['Module - Member Join Offer','<section class="mjd-sidebar-widget"><h3>Join Our Community</h3><ol><li>Register an account</li><li>Create a searchable listing</li><li>Connect with more clients</li></ol><a class="mjd-sidebar-button" href="membership-plans.php">Get Listed Today</a></section>'],
    ];
    $sidebarWidgetJs = 'document.querySelectorAll(".mjd-sidebar-widget").forEach(function(root){var current=encodeURIComponent(location.href);root.querySelectorAll("[data-mjd-share]").forEach(function(link){var network=link.getAttribute("data-mjd-share");link.href=network==="facebook"?"https://www.facebook.com/sharer/sharer.php?u="+current:"https://www.linkedin.com/sharing/share-offsite/?url="+current;});var copy=root.querySelector("[data-mjd-copy-page]");if(copy)copy.addEventListener("click",function(event){event.preventDefault();if(navigator.clipboard)navigator.clipboard.writeText(location.href).then(function(){copy.textContent="Link copied";},function(){window.prompt("Copy this link",location.href);});else window.prompt("Copy this link",location.href);});});';
    foreach ($sidebarWidgets as [$name, $html]) {
        $token = 'sidebar-' . strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));
        $ensureSidebarWidget = static function () use ($pdo, $name, $html, $sidebarWidgetCss, $sidebarWidgetJs, $token): void {
            ensure_widget_manager_record($pdo, $name, '[widget=' . $token . ']', 'Widget (Default)', $html, $sidebarWidgetCss, $name === 'Module - Social Share' ? $sidebarWidgetJs : '', 'default');
        };
        $ensureSidebarWidget();
    }
    $dHtml = '<div class="mjd-formfields-d">[widget=formfieldsa][widget=formfieldsb][widget=formfieldsc]<div class="mjd-form-field mjd-formfields-d-company" hidden><label>Company<input type="text" name="company"></label></div><div class="mjd-form-field mjd-formfields-d-details" hidden><label>Additional Details<textarea name="additional_details"></textarea></label></div></div>';
    $dJs = ensure_widget_javascript_tags('document.querySelectorAll(".mjd-formfields-d").forEach(function(root){var select=root.querySelector(".mjd-service-type"),company=root.querySelector(".mjd-formfields-d-company"),details=root.querySelector(".mjd-formfields-d-details");if(!select||!company||!details)return;function update(){var show=select.value==="other";company.hidden=!show;details.hidden=!show;company.querySelector("input").required=show;details.querySelector("textarea").required=show;}select.addEventListener("change",update);update();});');
    $customWidgets = [
        ['To-Do List', 'Widget (Default)', $todoHtml, $todoCss, $todoJs],
        ['Member Login Form', 'Widget (Default)', '<div class="mjd-member-login-form">[form=member_login]</div>', '', ''],
        ['Member Login Panel', 'Widget (Default)', '<div class="card form-card mjd-member-login-panel"><h1>Member Login</h1>[widget=member-login-form]</div>', '', ''],
        ['Public Site Header', 'Widget (Default)', '[public_site_header]', '', ''],
        ['Public Site Footer', 'Widget (Default)', '[public_site_footer]', '', ''],
        ['formfieldsA', 'Widget (Default)', $fieldAHtml, $formFieldCss, ''],
        ['formfieldsB', 'Widget (Default)', $fieldBHtml, $formFieldCss, ''],
        ['formfieldsC', 'Widget (Default)', $fieldCHtml, $formFieldCss, ''],
        ['formfieldsD', 'Widget (Default)', $dHtml, $formFieldCss, $dJs],
        ['formfieldE', 'Widget (Default)', $fieldEHtml, '', $fieldEJs],
        ['formfieldF', 'Widget (Default)', $fieldFHtml, $formFieldCss, ''],
        ['formfieldsG', 'Widget (Default)', $fieldGHtml, $formFieldCss, ''],
    ];
    foreach ($customWidgets as [$name, $type, $html, $css, $javascript]) {
        $token = ['Member Login Form'=>'member-login-form','Member Login Panel'=>'member-login-panel'][$name] ?? widget_shortcode_token($name);
        ensure_widget_manager_record($pdo, $name, '[widget=' . $token . ']', $type, $html, $css, $javascript, 'custom');
    }

    $legacyFields = [
        ['[widget=formfieldsa]', 'formfieldsA', '<label>First Name</label><input type="text" placeholder="Enter first name">', $fieldAHtml],
        ['[widget=formfieldsb]', 'formfieldsB', '<label>Last Name</label><input type="text" placeholder="Enter last name">', $fieldBHtml],
        ['[widget=formfieldsc]', 'formfieldsC', '<label>Choose a service</label><select><option>Option 1</option><option>Option 2</option><option>Option 3</option></select>', $fieldCHtml],
    ];
    foreach ($legacyFields as [$shortCode, $name, $legacyHtml, $currentHtml]) {
        $stmt = $pdo->prepare('SELECT widget_id,widget_data,widget_style,widget_javascript FROM data_widgets WHERE short_code=? LIMIT 1');
        $stmt->execute([$shortCode]);
        $legacyWidget = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($legacyWidget && (string)$legacyWidget['widget_data'] === $legacyHtml && (string)$legacyWidget['widget_style'] === '' && (string)$legacyWidget['widget_javascript'] === '') {
            update_data_widget($pdo, (int)$legacyWidget['widget_id'], $name, $shortCode, 'Widget (Default)', $currentHtml, $formFieldCss, '');
        }
    }

    $stmt = $pdo->prepare('SELECT widget_id,widget_data,widget_style,widget_javascript FROM data_widgets WHERE short_code=? LIMIT 1');
    $stmt->execute(['[widget=formfieldsd]']);
    $formfieldsD = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($formfieldsD && (
        ((string)$formfieldsD['widget_data'] === $legacyDHtml && (string)$formfieldsD['widget_style'] === '' && (string)$formfieldsD['widget_javascript'] === '') ||
        ((string)$formfieldsD['widget_data'] === $previousDHtml && (string)$formfieldsD['widget_style'] === '' && (string)$formfieldsD['widget_javascript'] === $previousDJs)
    )) {
        update_data_widget($pdo, (int)$formfieldsD['widget_id'], 'formfieldsD', '[widget=formfieldsd]', 'Widget (Default)', $dHtml, $formFieldCss, $dJs);
    }

    $legacyCompositionWidgets = [
        ['[widget=formfielde]', 'formfieldE', ['<div class="mjd-formfield-e"><h3>Additional Details</h3>[widget=formfieldsd]</div>', '<div class="mjd-formfield-e"><h3>Additional Details</h3>[widget=formfieldsD]</div>'], $fieldEHtml, '', $fieldEJs],
        ['[widget=formfieldf]', 'formfieldF', ['<label>Fourth field</label><input type="text">'], $fieldFHtml, $formFieldCss, ''],
        ['[widget=formfieldsg]', 'formfieldsG', ['<label>Fifth field</label><input type="text">'], $fieldGHtml, $formFieldCss, ''],
    ];
    foreach ($legacyCompositionWidgets as [$shortCode, $name, $legacyHtmls, $html, $css, $javascript]) {
        $stmt = $pdo->prepare('SELECT widget_id,widget_data,widget_style,widget_javascript FROM data_widgets WHERE short_code=? LIMIT 1');
        $stmt->execute([$shortCode]);
        $legacyWidget = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($legacyWidget && in_array((string)$legacyWidget['widget_data'], $legacyHtmls, true) && (string)$legacyWidget['widget_style'] === '' && (string)$legacyWidget['widget_javascript'] === '') {
            update_data_widget($pdo, (int)$legacyWidget['widget_id'], $name, $shortCode, 'Widget (Default)', $html, $css, $javascript);
        }
    }

    $javascriptRows = $pdo->query("SELECT widget_id,widget_javascript FROM data_widgets WHERE widget_javascript IS NOT NULL AND widget_javascript<>''")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($javascriptRows as $javascriptRow) {
        $javascript = (string)$javascriptRow['widget_javascript'];
        $wrapped = ensure_widget_javascript_tags($javascript);
        if ($wrapped !== $javascript) {
            $pdo->prepare('UPDATE data_widgets SET widget_javascript=? WHERE widget_id=?')
                ->execute([$wrapped,(int)$javascriptRow['widget_id']]);
        }
    }
}

function normalize_data_widget_source(string $html, string $css, string $javascript): array
{
    $embeddedStyles = [];
    $html = preg_replace_callback('/<style\b[^>]*>(.*?)<\/style\s*>/is', static function (array $match) use (&$embeddedStyles): string {
        $embeddedStyles[] = $match[1];
        return '';
    }, $html);
    if ($embeddedStyles) {
        $css = implode("\n", $embeddedStyles) . "\n" . $css;
    }

    $hasDocumentBody = preg_match('/<body\b[^>]*>(.*?)<\/body\s*>/is', $html, $bodyMatch) === 1;
    if ($hasDocumentBody) {
        $html = $bodyMatch[1];
    } else {
        $html = preg_replace('/<head\b[^>]*>.*?<\/head\s*>/is', '', $html);
        $html = preg_replace('/<!doctype\b[^>]*>/i', '', $html);
        $html = preg_replace('/<\/?(?:html|head|body)\b[^>]*>/i', '', $html);
    }

    if ($hasDocumentBody && trim($javascript) !== '') {
        $html = preg_replace('/<script\b(?=[^>]*\bsrc\s*=)[^>]*>.*?<\/script\s*>/is', '', $html);
    }
    $css = preg_replace('/<\/?style\b[^>]*>/i', '', $css);

    return ['html' => $html, 'css' => $css, 'javascript' => $javascript];
}

function widget_code_block(string $code, string $tag): string
{
    if (trim($code) === '') {
        return '';
    }
    if (preg_match('/^\s*<' . $tag . '\b[^>]*>.*<\/' . $tag . '\s*>\s*$/is', $code)) {
        return $code;
    }
    return '<' . $tag . '>' . $code . '</' . $tag . '>';
}

function widget_javascript_block(string $javascript): string
{
    if (!preg_match('/^\s*<script\b[^>]*>[\s\S]*<\/script\s*>\s*$/i', $javascript)) {
        return '';
    }
    return trim($javascript);
}

function render_database_widget(PDO $pdo, string $name, array $widgetStack = [], bool $allowDefault = false, bool $preview = false): string
{
    $stmt = $pdo->prepare("SELECT w.*,
        COALESCE((SELECT `value` FROM users_meta WHERE `database`='data_widgets' AND database_id=w.widget_id AND `key`=? ORDER BY meta_id DESC LIMIT 1),'enabled') AS widget_status,
        COALESCE((SELECT `value` FROM users_meta WHERE `database`='data_widgets' AND database_id=w.widget_id AND `key`=? ORDER BY meta_id DESC LIMIT 1),'custom') AS manager_kind
        FROM data_widgets w
        WHERE (w.short_code=? OR w.widget_name=? OR EXISTS (
            SELECT 1 FROM users_meta alias WHERE alias.`database`='data_widgets' AND alias.database_id=w.widget_id AND alias.`key`=? AND alias.`value`=?
        ))
        ORDER BY CASE WHEN w.short_code=? THEN 0
            WHEN EXISTS (SELECT 1 FROM users_meta alias WHERE alias.`database`='data_widgets' AND alias.database_id=w.widget_id AND alias.`key`=? AND alias.`value`=?) THEN 1
            ELSE 2 END,w.widget_id DESC LIMIT 1");
    $shortCode = '[widget=' . $name . ']';
    $stmt->execute([WIDGET_MANAGER_STATUS_META, WIDGET_MANAGER_KIND_META, $shortCode, $name, WIDGET_MANAGER_SHORTCODE_ALIAS_META, $shortCode, $shortCode, WIDGET_MANAGER_SHORTCODE_ALIAS_META, $shortCode]);
    $widget = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$widget) {
        if (!$preview) return '';
        return '<div class="mjd-widget-preview-unavailable"><strong>' . htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</strong><p>This widget is not configured in the current widget library.</p></div>';
    }
    if ((!$preview && $widget['widget_status'] !== 'enabled') || ($widget['manager_kind'] === 'default' && !$allowDefault)) return '';
    $widgetId = (int)$widget['widget_id'];
    if (count($widgetStack) >= 12 || in_array($widgetId, $widgetStack, true)) return '';
    $widgetStack[] = $widgetId;

    $source = normalize_data_widget_source(
        (string)$widget['widget_data'],
        (string)$widget['widget_style'],
        (string)$widget['widget_javascript']
    );
    $html = $source['html'];
    $css = $source['css'];
    $javascript = $source['javascript'];
    if (function_exists('render_public_layout_shortcodes')) {
        $html = render_public_layout_shortcodes($html);
    }
    $html = preg_replace_callback('/\[form=([A-Za-z0-9_\-]+)\]/', static function (array $match) use ($pdo): string {
        if (!function_exists('render_form')) {
            if ($match[1] !== 'member_message_form') return '';
            return '<form class="mjd-preview-contact-form" aria-label="Preview member contact form"><label>Name<input type="text" placeholder="Enter name"></label><label>Email<input type="email" placeholder="Enter email"></label><label>Phone<input type="tel" placeholder="Enter phone"></label><label>Message<textarea placeholder="Write a message"></textarea></label><button type="button">Send Message</button></form>';
        }
        $options = [];
        if ($match[1] === 'member_message_form' && !empty($_GET['listing'])) $options['member_id'] = (int)$_GET['listing'];
        return render_form($match[1], $options);
    }, $html);
    if (str_contains($html, '[menu=')) {
        require_once __DIR__ . '/menu_manager.php';
        $html = render_menu_shortcodes($pdo, $html);
    }
    $html = preg_replace_callback('/\[widget=([^\]\r\n]+)\]/', static function (array $match) use ($pdo, $widgetStack, $allowDefault, $preview): string {
        return render_database_widget($pdo, trim($match[1]), $widgetStack, $allowDefault, $preview);
    }, $html);

    static $renderInstance = 0;
    $renderInstance++;
    $id = 'mjd-widget-' . $widgetId . '-' . $renderInstance;
    return '<div id="' . $id . '" class="mjd-database-widget">' .
        widget_code_block($css, 'style') . $html .
        widget_javascript_block($javascript) . '</div>';
}
