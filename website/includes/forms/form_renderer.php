<?php
/**
 * Form renderer - turns a form definition into the HTML a visitor fills in.
 * Entry point: render_form('form_name') (this is what the [form=form_name] shortcode calls).
 */

/** Country dialling codes offered by the "Phone Number + Country Code" field. */
function form_dial_codes(): array {
    return ['+91' => 'India (+91)', '+1' => 'USA/Canada (+1)', '+44' => 'UK (+44)', '+61' => 'Australia (+61)', '+971' => 'UAE (+971)',
            '+65' => 'Singapore (+65)', '+49' => 'Germany (+49)', '+33' => 'France (+33)', '+81' => 'Japan (+81)'];
}

/** Option list for select / radio / checkbox / list fields (own options first, then the stored lists). */
function form_field_options(PDO $pdo, array $f): array {
    static $lists = null;
    $own = split_lines($f['options']);
    if ($own) { return $own; }
    if ($lists === null) { $lists = loadBuilderLists($pdo); }   // countries, states, categories from the DB
    switch ($f['type']) {
        case 'country':      return $lists['countries'];
        case 'state':        return $lists['states'];
        case 'top_category':
            if (tableExists($pdo, 'list_professions')) {
                return $pdo->query('SELECT name FROM list_professions ORDER BY sort_order, name')->fetchAll(PDO::FETCH_COLUMN);
            }
            return $lists['categories'];
        case 'years':
            $year = (int)date('Y');
            return array_map('strval', range($year, $year - 80));
        case 'yes_no':       return ['Yes', 'No'];
    }
    return [];
}

/** Resolve an administrator-selected PHP template safely. Only a basename in the
 * website/includes/forms/templates directory can be executed; arbitrary paths/code are rejected. */
function form_php_template_name(string $content): string {
    $content = trim($content);
    if (preg_match('/^<\?php\s*(?:include|require)(?:_once)?\s*\(?\s*[\'\"]([A-Za-z0-9_-]+\.php)[\'\"]\s*\)?\s*;?\s*\?>$/i', $content, $m)) return $m[1];
    if (preg_match('/^[A-Za-z0-9_-]+\.php$/i', $content)) return $content;
    return '';
}

function render_form_php_template(string $filename, array $context = []): string {
    $base = realpath(__DIR__ . '/templates');
    $path = realpath(__DIR__ . '/templates/' . basename($filename));
    if (!$base || !$path || dirname($path) !== $base || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'php') return '<div class="mjd-notice">The selected form template was not found.</div>';
    extract($context, EXTR_SKIP);
    ob_start();
    include $path;
    return (string)ob_get_clean();
}

/** Public entry point: HTML for the form (or a friendly notice when it is unavailable). */
function render_form(string $name, array $opts = []): string {
    global $pdo;
    $form = get_form($pdo, $name);
    if ($form === null) {
        return '<div class="mjd-notice">This form is not available right now.</div>';
    }
    if (!$form['fields']) {
        return '<div class="mjd-notice">This form has no fields yet.</div>';
    }
    if ($name === 'checkout_paid_form' && !empty($opts['plan'])) {
        $selectedPlan = plan_by_key((string)$opts['plan']);
        if ($selectedPlan) {
            $billingOptions = membership_billing_options($selectedPlan);
            foreach ($form['fields'] as &$billingField) if (($billingField['name'] ?? '') === 'billing_cycle') {
                $billingField['options'] = implode("\n", array_keys($billingOptions));
                $billingField['defaultValue'] = membership_default_cycle($selectedPlan);
            }
            unset($billingField);
        }
    }

    // One-time result of a non-JavaScript submit (messages, errors and what the visitor typed).
    $flash = $_SESSION['mjd_form_flash'][$form['name']] ?? null;
    unset($_SESSION['mjd_form_flash'][$form['name']]);
    $old    = $flash['old'] ?? [];
    $errors = $flash['errors'] ?? [];
    if (!empty($opts['member_id'])) {
        $memberQuery = $pdo->prepare('SELECT * FROM users_data WHERE user_id=? LIMIT 1');
        $memberQuery->execute([(int)$opts['member_id']]);
        $memberRow = $memberQuery->fetch() ?: [];
        $memberValues = $memberRow;
        if (!empty($memberRow['profession_id']) && tableExists($pdo,'list_professions')) {
            $professionQuery=$pdo->prepare('SELECT name FROM list_professions WHERE profession_id=? LIMIT 1');
            $professionQuery->execute([(int)$memberRow['profession_id']]);
            $memberValues['profession_id']=(string)($professionQuery->fetchColumn() ?: $memberRow['profession_id']);
        }
        if (tableExists($pdo, 'users_meta')) {
            $metaQuery = $pdo->prepare("SELECT `key`,`value` FROM users_meta WHERE `database`='users_data' AND database_id=?");
            $metaQuery->execute([(int)$opts['member_id']]);
            foreach ($metaQuery->fetchAll() as $metaRow) $memberValues[$metaRow['key']] = $metaRow['value'];
        }
        if (tableExists($pdo, 'users_photo')) {
            $photoQuery = $pdo->prepare('SELECT type,file FROM users_photo WHERE user_id=? ORDER BY photo_id DESC');
            $photoQuery->execute([(int)$opts['member_id']]);
            foreach ($photoQuery->fetchAll() as $photoRow) {
                $key = $photoRow['type'] === 'logo' ? 'company_logo' : ($photoRow['type'] === 'photo' ? 'profile_photo' : '');
                if ($key !== '' && !isset($memberValues[$key])) $memberValues[$key] = $photoRow['file'];
            }
        }
        // The form's current values are the defaults; validation errors take precedence.
        $old = array_merge($memberValues, $old);
    }

    $phpTemplate = '';
    foreach ($form['fields'] as $candidate) {
        if ($candidate['type'] === 'html') {
            $phpTemplate = form_php_template_name((string)$candidate['label']);
            if ($phpTemplate === '') {
                $phpTemplate = form_php_template_name((string)$candidate['description']);
            }
            if ($phpTemplate !== '') break;
        }
    }
    $memberPhotos = ['photo' => '', 'logo' => '', 'cover' => ''];
    if (!empty($opts['member_id']) && tableExists($pdo, 'users_photo')) {
        $photoQuery = $pdo->prepare('SELECT type,file FROM users_photo WHERE user_id=? ORDER BY photo_id DESC');
        $photoQuery->execute([(int)$opts['member_id']]);
        foreach ($photoQuery->fetchAll() as $photoRow) {
                $photoKey = $photoRow['type'] === 'cover_photo' ? 'cover' : (string)$photoRow['type'];
                if (isset($memberPhotos[$photoKey]) && $memberPhotos[$photoKey] === '') $memberPhotos[$photoKey] = (string)$photoRow['file'];
        }
    }
    if (!empty($opts['member_id'])) {
        if ($memberPhotos['photo'] === '') $memberPhotos['photo'] = (string)($memberValues['profile_photo'] ?? '');
        if ($memberPhotos['logo'] === '') $memberPhotos['logo'] = (string)($memberValues['company_logo'] ?? '');
        if ($memberPhotos['cover'] === '') $memberPhotos['cover'] = (string)($memberValues['cover_photo'] ?? '');
    }
    $hasSubmit = false;
    $body = '';
    $captchaRendered = false;
    if ($form['name'] === 'listing_additional_details_form' && !empty($opts['member_id']) && !empty(membership_settings_for($pdo, (int)($memberRow['subscription_id'] ?? 0))['member_specialties']) && tableExists($pdo, 'list_services')) {
        $memberId = (int)$opts['member_id'];
        $professionId = (int)($memberRow['profession_id'] ?? 0);
        $services = [];
        if ($professionId > 0) {
            $serviceQuery = $pdo->prepare('SELECT service_id,name,master_id FROM list_services WHERE profession_id=? ORDER BY sort_order,name');
            $serviceQuery->execute([$professionId]); $services = $serviceQuery->fetchAll(PDO::FETCH_ASSOC);
        }
        $selected = [];
        $serviceNames = [];
        if ($services && tableExists($pdo, 'rel_services')) {
            $selectedQuery = $pdo->prepare('SELECT service_id FROM rel_services WHERE user_id=?');
            $selectedQuery->execute([$memberId]); $selected = array_map('intval', $selectedQuery->fetchAll(PDO::FETCH_COLUMN));
        }
        foreach ($services as $service) {
            $serviceId = (int)$service['service_id'];
            $serviceNames[$serviceId] = (string)$service['name'];
        }
        $selected = array_values(array_filter($selected, static function ($serviceId) use ($serviceNames) { return isset($serviceNames[$serviceId]); }));
        $selectedCount = count($selected);
        $children = [];
        foreach ($services as $service) if ((int)$service['master_id'] > 0) $children[(int)$service['master_id']][] = $service;
        $body .= '<div class="member-service-picker"><div class="member-service-title"><strong>Select <span class="member-service-title-count">' . $selectedCount . '</span> Select Category You Specialize In</strong><input type="search" class="member-service-search" placeholder="Search By Keyword" aria-label="Search categories"></div><div class="member-service-options">';
        foreach ($services as $service) {
            if ((int)$service['master_id'] !== 0) continue;
            $sid = (int)$service['service_id'];
            $body .= '<div class="member-service-group"><label class="member-service-parent"><span>' . e((string)$service['name']) . '</span>' . (!empty($children[$sid]) ? '<button type="button" class="member-service-expand" aria-expanded="false" aria-label="Show subcategories">&#9662;</button>' : '') . '</label>';
            if (!empty($children[$sid])) {
                $body .= '<div class="member-service-children" hidden>';
                foreach ($children[$sid] as $child) $body .= '<label><input type="checkbox" name="mjd_service_ids[]" value="' . (int)$child['service_id'] . '"' . (in_array((int)$child['service_id'], $selected, true) ? ' checked' : '') . '> ' . e((string)$child['name']) . '</label>';
                $body .= '</div>';
            } else {
                $body .= '<label class="member-service-leaf"><input type="checkbox" name="mjd_service_ids[]" value="' . $sid . '"' . (in_array($sid, $selected, true) ? ' checked' : '') . '> ' . e((string)$service['name']) . '</label>';
            }
            $body .= '</div>';
        }
        $body .= '</div><div class="member-service-summary"><div class="member-service-count">You Are Listed In <strong>' . $selectedCount . '</strong> Select Category</div><div class="member-service-selected">';
        foreach ($selected as $serviceId) {
            $body .= '<span class="member-service-chip" data-service-id="' . $serviceId . '">' . e($serviceNames[$serviceId]) . '<button type="button" aria-label="Remove ' . e($serviceNames[$serviceId]) . '">&times;</button></span>';
        }
        $body .= '</div></div></div>';
        $body .= '<h2 class="member-listing-subtitle">Share More Details</h2>';
    }
    $reviewRatingsHeader = false;
    foreach ($form['fields'] as $field) {
        if ($field['type'] === 'submit') { $hasSubmit = true; }
        // A form may contain legacy duplicate CAPTCHA entries. Render only one.
        if ($field['type'] === 'captcha') {
            if ($captchaRendered) continue;
            $captchaRendered = true;
        }
        if ($phpTemplate !== '' && (($field['type'] === 'file' && in_array($field['name'], ['profile_photo','company_logo','cover_photo'], true)) || $field['name'] === 'photo_upload_section' || $field['name'] === 'photo_format_notice')) continue;
        if ($form['name'] === 'member_login' && $field['type'] === 'submit') {
            $body .= '<p class="mjd-login-forgot"><a href="' . e(site_url('member-forgot-password.php')) . '">Forgot Password? Click to Reset Password</a></p>';
        }
        if ($form['name'] === 'member_review_form' && strpos((string)$field['name'], 'rating_') === 0 && !$reviewRatingsHeader) {
            $body .= '<div class="mjd-review-rating-heading"><strong>Rate Your Experience (5 is Best)</strong><span>1</span><span>2</span><span>3</span><span>4</span><span>5</span></div>';
            $reviewRatingsHeader = true;
        }
        $body .= render_field($pdo, $form, $field, $old, $errors);
    }
    if (!$hasSubmit) {
        if ($form['name'] === 'member_login') {
            $body .= '<p class="mjd-login-forgot"><a href="' . e(site_url('member-forgot-password.php')) . '">Forgot Password? Click to Reset Password</a></p>';
        }
        $body .= '<div class="mjd-field mjd-submit"><button type="submit" class="mjd-submit-btn">Submit</button></div>';
    }

    $id = 'mjd-' . $form['name'];
    $html  = '<form class="mjd-form' . (in_array($form['name'], ['checkout_paid_form','checkout_free_form'], true) ? ' row g-3' : '') . '" id="' . e($id) . '" method="post" action="' . e(site_url('form-submit.php')) . '"'
           . ' enctype="multipart/form-data" data-form="' . e($form['name']) . '" novalidate>';
    $html .= '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
    $html .= '<input type="hidden" name="mjd_form" value="' . e($form['name']) . '">';
    $html .= '<input type="hidden" name="mjd_return" value="' . e(current_url()) . '">';
    if (!empty($opts['member_id'])) {
        $html .= '<input type="hidden" name="mjd_ctx_member" value="' . (int)$opts['member_id'] . '">';
    }
    if ($form['name'] === 'listing_additional_details_form' && !empty($opts['member_id']) && !empty(membership_settings_for($pdo, (int)($memberRow['subscription_id'] ?? 0))['member_specialties'])) $html .= '<input type="hidden" name="mjd_service_selection_present" value="1">';
    if (!empty($opts['reset_token'])) {
        $html .= '<input type="hidden" name="mjd_reset_token" value="' . e((string)$opts['reset_token']) . '">';
    }
    if (!empty($opts['plan']) && plan_by_key((string)$opts['plan']) !== null) {
        $html .= '<input type="hidden" name="mjd_ctx_plan" value="' . e((string)$opts['plan']) . '">';   // plan chosen on membership-plans.php
    }
    // Contact forms may trigger browser autofill in this off-screen field, which
    // used to silently discard real messages. Their CAPTCHA field is managed by
    // the administrator, so only other forms receive the hidden spam trap.
    if (!in_array(strtolower((string)$form['name']), ['contact_form', 'contact_us', 'contact_us_form', 'member_message_form'], true)) {
        $html .= '<div class="mjd-hp" aria-hidden="true"><label>Leave this field empty<input type="text" name="mjd_hp" tabindex="-1" autocomplete="off"></label></div>';
    }

    $cls = !empty($flash['ok']) ? 'mjd-form-msg is-success' : (!empty($flash['message']) ? 'mjd-form-msg is-error' : 'mjd-form-msg');
    $html .= '<div class="' . $cls . '" role="alert">' . e((string)($flash['message'] ?? '')) . '</div>';
    if ($captchaRendered && strpos($body, 'mjd-recaptcha') !== false) {
        $captcha = recaptcha_settings();
        $src = ($captcha['version'] === 'v3')
            ? 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode((string)$captcha['site_key'])
            : 'https://www.google.com/recaptcha/api.js';
        $html = '<script src="' . e($src) . '" async defer></script>' . $html;
    }
    return $html . $body . '</form>';
}

/** HTML for one field (label + control + help + error placeholder). */
function render_field(PDO $pdo, array $form, array $f, array $old, array $errors): string {
    $type = $f['type'];
    $s = $f['settings'];
    if (empty($s['inputView']) || !empty($s['adminOnly'])) { return ''; }      // hidden from the public form

    $label = form_label_text($f['label']);
    $widgetName = form_field_widget_name($f);
    if ($widgetName !== null) {
        return render_database_widget($pdo, $widgetName);
    }

    // ----- display-only items -----
    switch ($type) {
        case 'honeypot':
        case 'hidden':
            return $type === 'hidden'
                ? '<input type="hidden" name="' . e($f['name']) . '" value="' . e($f['defaultValue']) . '">'
                : '';                                                               // honeypot is added once, at form level
        case 'section':
            return '<div class="mjd-section"><h3>' . e(strip_tags($label)) . '</h3></div>';
        case 'help_alert':
            return '<div class="mjd-alert">' . e($f['description'] !== '' ? $f['description'] : strip_tags($label)) . '</div>';
        case 'captcha':
            $captcha = recaptcha_settings();
            if (trim((string)($captcha['site_key'] ?? '')) === '' || trim((string)($captcha['secret_key'] ?? '')) === '') return '';
            if ($captcha['version'] === 'v3') {
                return '<div class="mjd-field mjd-recaptcha-v3" data-sitekey="' . e((string)$captcha['site_key']) . '"><input type="hidden" name="g-recaptcha-response" value=""><div class="mjd-error" data-for="g-recaptcha-response"></div></div>';
            }
            return '<div class="mjd-field mjd-recaptcha"><div class="g-recaptcha" data-sitekey="' . e((string)$captcha['site_key']) . '"></div><div class="mjd-error" data-for="g-recaptcha-response"></div></div>';
        case 'html':
            $templateName = form_php_template_name((string)$label);
            $content = $templateName !== '' ? $label : ($f['description'] !== '' ? $f['description'] : $label);
            if ($templateName === '') {
                $templateName = form_php_template_name((string)$content);
            }
            if ($templateName !== '') {
                $memberId = (int)($_POST['mjd_ctx_member'] ?? $_SESSION['member_id'] ?? 0);
                $photos = ['photo' => '', 'logo' => '', 'cover' => ''];
                if ($memberId > 0 && tableExists($pdo, 'users_meta')) {
                    $meta = $pdo->prepare("SELECT `key`,`value` FROM users_meta WHERE `database`='users_data' AND database_id=? AND `key` IN ('profile_photo','company_logo','cover_photo') ORDER BY meta_id DESC");
                    $meta->execute([$memberId]);
                    foreach ($meta->fetchAll(PDO::FETCH_ASSOC) as $image) {
                        $key = $image['key'] === 'company_logo' ? 'logo' : ($image['key'] === 'cover_photo' ? 'cover' : 'photo');
                        if ($photos[$key] === '') $photos[$key] = (string)$image['value'];
                    }
                }
                if ($memberId > 0 && tableExists($pdo, 'users_photo')) {
                    $q = $pdo->prepare('SELECT type,file FROM users_photo WHERE user_id=? ORDER BY photo_id DESC'); $q->execute([$memberId]);
                    foreach ($q->fetchAll() as $r) { $key = $r['type'] === 'cover_photo' ? 'cover' : (string)$r['type']; if (isset($photos[$key]) && $photos[$key] === '') $photos[$key] = (string)$r['file']; }
                }
                $memberPlanSettings = [];
                if ($memberId > 0) { $planQ=$pdo->prepare('SELECT subscription_id FROM users_data WHERE user_id=? LIMIT 1');$planQ->execute([$memberId]);$memberPlanSettings=membership_settings_for($pdo,(int)$planQ->fetchColumn()); }
                return render_form_php_template($templateName, ['mjd_member_photos' => $photos, 'mjd_member_id' => $memberId, 'mjd_form_errors' => $errors, 'mjd_member_plan_settings' => $memberPlanSettings]);
            }
            if (preg_match('/^\s*\[widget=([^\]\r\n]+)\]/i', $content, $widgetMatch)) {
                return render_database_widget($pdo, $widgetMatch[1]);
            }
            // The default "Form Title" placeholder (field name "title") becomes the form's heading.
            if ($f['name'] === 'title' && strpos($content, '<') === false) {
                return '<div class="mjd-section"><h3>' . e($form['title'] !== '' ? $form['title'] : strip_tags($label)) . '</h3></div>';
            }
            // Admin-authored markup (e.g. the grid <div>s of the default sign-up form) is trusted and printed as is.
            return strpos($content, '<') !== false ? $content : '<p class="mjd-text">' . e($content) . '</p>';
        case 'submit':
            return '<div class="mjd-field mjd-submit"><button type="submit" class="mjd-submit-btn">' . e($label !== '' ? strip_tags($label) : 'Submit') . '</button></div>';
    }

    $name  = $f['name'];
    if ($name === '') { return ''; }
    $id    = 'mjd-' . $form['name'] . '-' . $name;
    $value = $old[$name] ?? $f['defaultValue'];
    $req   = !empty($f['required']);
    $attrs = ' id="' . e($id) . '" name="' . e($name) . '"' . ($f['placeholder'] !== '' ? ' placeholder="' . e($f['placeholder']) . '"' : '');
    $class = 'mjd-control ' . trim($f['inputClass']) . (strpos($type, 'richtext') === 0 ? ' mjd-ckeditor' : '');

    $control = '';
    switch ($type) {
        case 'textarea':
        case 'richtext': case 'richtext_image': case 'richtext_elements': case 'richtext_media':
            $control = '<textarea class="' . e($class) . '" rows="' . ($form['name'] === 'member_review_form' && $name === 'review_description' ? '8' : '4') . '"' . $attrs . '>' . e((string)$value) . '</textarea>';
            break;
        case 'select': case 'country': case 'state': case 'top_category': case 'years':
            $control = '<select class="' . e($class) . '"' . $attrs . '><option value="">' . e($f['placeholder'] !== '' ? $f['placeholder'] : 'Select') . '</option>';
            foreach (form_field_options($pdo, $f) as $opt) {
                $control .= '<option value="' . e($opt) . '"' . ((string)$value === $opt ? ' selected' : '') . '>' . e($opt) . '</option>';
            }
            $control .= '</select>';
            break;
        case 'radio': case 'yes_no':
            $isRating = strpos($name, 'rating_') === 0;
            $control = '<div class="mjd-choices' . ($isRating ? ' mjd-rating-choices' : '') . '">';
            foreach (form_field_options($pdo, $f) as $i => $opt) {
                if ($isRating) {
                    $control .= '<label class="mjd-rating-choice" title="' . e($opt) . ' out of 5"><input type="radio" name="' . e($name) . '" value="' . e($opt) . '"' . ((string)$value === $opt ? ' checked' : '') . '><span aria-hidden="true">★</span><span class="sr-only">' . e($opt) . ' out of 5</span></label>';
                } else {
                    $isDefaultBilling = $name === 'billing_cycle' && (string)$value === '' && $opt === 'annually';
                    $control .= '<label class="mjd-check"><input type="radio" name="' . e($name) . '" value="' . e($opt) . '"' . (((string)$value === $opt || $isDefaultBilling) ? ' checked' : '') . '> <span class="mjd-choice-label">' . e($opt) . '</span></label>';
                }
            }
            $control .= '</div>';
            break;
        case 'checkbox_group':
            $picked = is_array($value) ? $value : array_map('trim', explode(',', (string)$value));
            $control = '<div class="mjd-choices">';
            foreach (form_field_options($pdo, $f) as $opt) {
                $control .= '<label class="mjd-check"><input type="checkbox" name="' . e($name) . '[]" value="' . e($opt) . '"' . (in_array($opt, $picked, true) ? ' checked' : '') . '> ' . e($opt) . '</label>';
            }
            $control .= '</div>';
            break;
        case 'phone_country':
            $control = '<div class="mjd-phone"><select class="mjd-control" name="' . e($name) . '__cc" aria-label="Country code">';
            foreach (form_dial_codes() as $code => $text) { $control .= '<option value="' . e($code) . '">' . e($text) . '</option>'; }
            $control .= '</select><input class="' . e($class) . '" type="tel"' . $attrs . ' value="' . e((string)$value) . '"></div>';
            break;
        case 'price':
            global $site;
            $control = '<div class="mjd-price"><span>' . e($site['currency'] ?? '₹') . '</span><input class="' . e($class) . '" type="number" step="0.01" min="0"' . $attrs . ' value="' . e((string)$value) . '"></div>';
            break;
        case 'file':
            $control = '<input class="' . e($class) . '" type="file"' . $attrs . '>';
            if ($value !== '' && $form['name'] === 'listing_additional_details_form') {
                $control .= '<small class="mjd-help">Current file: <a href="' . e(site_url((string)$value)) . '" target="_blank" rel="noopener">View uploaded file</a></small>';
            }
            break;
        default:
            // text, email, tel, url, number, password, date, datetime-local ...
            $inputTypes = ['email' => 'email', 'tel' => 'tel', 'url' => 'url', 'number' => 'number', 'password' => 'password', 'date' => 'date', 'datetime-local' => 'datetime-local'];
            $inputType = $inputTypes[$type] ?? 'text';
            $control = '<input class="' . e($class) . '" type="' . $inputType . '"' . $attrs . ($inputType === 'password' ? '' : ' value="' . e((string)$value) . '"') . ($inputType === 'password' ? ' autocomplete="' . ($form['name'] === 'member_login' ? 'current-password' : 'new-password') . '"' : '') . '>';
            if ($form['name'] === 'member_login' && $inputType === 'password') {
                $control = '<div class="mjd-password-wrap">' . $control . '<button type="button" class="mjd-password-toggle" aria-label="Show password" aria-pressed="false"><i class="fa fa-eye" aria-hidden="true"></i></button></div>';
            }
    }

    $gridClass = in_array($form['name'], ['checkout_paid_form','checkout_free_form'], true)
        ? (in_array($name, ['billing_cycle','promo_code','savebutton'], true) || $type === 'section' || $type === 'submit' ? 'col-12' : 'col-md-6')
        : '';
    $html  = '<div class="mjd-field ' . $gridClass . ' mjd-type-' . e($type) . ' ' . e($f['displayClass']) . '"' . ($f['outerId'] !== '' ? ' id="' . e($f['outerId']) . '"' : '') . ' data-field="' . e($name) . '">';
    $html .= '<label class="mjd-label" for="' . e($id) . '">' . ($req ? '<span class="mjd-star">*</span> ' : '') . e(strip_tags($label)) . '</label>';
    if ($form['name'] === 'member_review_form' && $name === 'review_description') {
        $control = '<div class="mjd-review-text-wrap">' . $control . '<div class="mjd-review-text-counter">Words : <span data-word-count>0</span>　 Characters : <span data-char-count>0</span></div></div>';
    }
    $html .= $control;
    if ($f['help'] !== '') { $html .= '<small class="mjd-help">' . e($f['help']) . '</small>'; }
    $html .= '<div class="mjd-error" data-for="' . e($name) . '">' . e((string)($errors[$name] ?? '')) . '</div>';
    return $html . '</div>';
}
