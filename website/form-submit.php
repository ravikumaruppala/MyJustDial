<?php
/**
 * Form endpoint for every [form=...] shortcode form.
 *
 *   GET  ?action=render&form=NAME[&member=ID]  -> HTML of the form (used by the pop-up window)
 *   POST (form fields)                          -> validate, save, answer with JSON (or redirect without JavaScript)
 */
require __DIR__ . '/includes/bootstrap.php';

/** The visitor's page to return to after a non-JavaScript submit (same site only). */
function safe_return_url(string $url): string {
    return (strpos($url, '/') === 0 && strpos($url, '//') !== 0) ? $url : site_url('index.php');
}

/** Send the answer: JSON for fetch(), otherwise remember it in the session and redirect back to the page. */
function answer(bool $ajax, string $formName, array $result, array $old, string $return): void {
    if ($ajax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!empty($result['redirect'])) {
        header('Location: ' . safe_return_url((string)$result['redirect']));
        exit;
    }
    $_SESSION['mjd_form_flash'][$formName] = [
        'ok' => !empty($result['ok']), 'message' => $result['message'] ?? '', 'errors' => $result['errors'] ?? [],
        'old' => !empty($result['ok']) ? [] : $old,
    ];
    header('Location: ' . safe_return_url($return));
    exit;
}

/* ---------------------------------------------------------------- GET: render a form */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (get_str('action') === 'render') {
        header('Content-Type: text/html; charset=utf-8');
        echo render_form(get_str('form'), ['member_id' => get_int('member'), 'plan' => get_str('plan')]);
    } else {
        http_response_code(404);
    }
    exit;
}

/* --------------------------------------------------------------- POST: submit a form */
$ajax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
$formName = (string)($_POST['mjd_form'] ?? '');
$return = (string)($_POST['mjd_return'] ?? '');

// 1. CSRF: the token printed inside the form must come back unchanged.
if (!hash_equals(csrfToken(), (string)($_POST['csrf_token'] ?? ''))) {
    answer($ajax, $formName, ['ok' => false, 'message' => 'Your session expired. Please refresh the page and try again.', 'errors' => []], $_POST, $return);
}

// 2. The form must exist (and be enabled) - its fields are the only source of truth.
$form = get_form($pdo, $formName);
if ($form === null) {
    answer($ajax, $formName, ['ok' => false, 'message' => 'This form is not available.', 'errors' => []], $_POST, $return);
}

// Category selections are a plan feature. Ignore forged fields for plans that
// do not enable Member Specialties so they cannot bypass the dashboard control.
if ($formName === 'listing_additional_details_form') {
    $serviceMemberId=max(0,(int)($_POST['mjd_ctx_member']??$_SESSION['member_id']??0));
    $servicePlan=$pdo->prepare('SELECT subscription_id FROM users_data WHERE user_id=? LIMIT 1');$servicePlan->execute([$serviceMemberId]);
    if (empty(membership_settings_for($pdo,(int)$servicePlan->fetchColumn())['member_specialties'])) { unset($_POST['mjd_service_selection_present'],$_POST['mjd_service_ids']); }
}

// Paid membership accounts are created only after Razorpay confirms a captured payment.
if ($formName === 'checkout_paid_form' && (string)($_POST['mjd_payment_action'] ?? '') === 'verify') {
    try { answer($ajax, $formName, verify_paid_signup($pdo, $_POST), $_POST, $return); }
    catch (Throwable $e) {
        error_log('Paid membership verification failed: ' . $e->getMessage());
        answer($ajax, $formName, ['ok'=>false,'message'=>$e->getMessage(),'errors'=>[]], $_POST, $return);
    }
}

// 3. Spam trap: preserve the quiet discard for general forms, but never silently
// discard a membership signup. Browser autofill can populate visually hidden inputs.
if (trim((string)($_POST['mjd_hp'] ?? '')) !== '' && !is_member_signup_form($form)
    && !in_array(strtolower((string)$form['name']), ['contact_form', 'contact_us', 'contact_us_form', 'member_message_form'], true)) {
    answer($ajax, $formName, ['ok' => true, 'message' => 'Thank you!', 'errors' => []], [], $return);
}

// 4. Validate every field.
$widgetControls = form_widget_controls($pdo, $form);
$validationForm = $form;
foreach ($widgetControls as $name => $control) {
    if ($control['type'] === 'file') $validationForm['fields'][] = virtual_field('file', $control['label'], $name);
}
$check = validate_submission($pdo, $validationForm, $_POST, $_FILES);
if ($check['errors']) {
    answer($ajax, $formName, ['ok' => false, 'message' => 'Please correct the highlighted fields.', 'errors' => $check['errors']], $_POST, $return);
}
$signupPlan = is_member_signup_form($form) ? plan_by_key((string)($_POST['mjd_ctx_plan'] ?? ($formName==='checkout_free_form'?'free':''))) : null;
if (is_member_signup_form($form) && (!$signupPlan || (membership_is_paid($signupPlan) && $formName !== 'checkout_paid_form') || (!membership_is_paid($signupPlan) && $formName === 'checkout_paid_form'))) answer($ajax,$formName,['ok'=>false,'message'=>'Select a valid membership plan and checkout form.'],[], $return);
if ($signupPlan && !empty($signupPlan['settings']['signup_disabled'])) answer($ajax,$formName,['ok'=>false,'message'=>'Signups for this membership plan are currently unavailable.'],$_POST,$return);

// Enforce the member plan's configured service-category limit on server submissions too.
if ($formName === 'listing_additional_details_form' && isset($_POST['mjd_service_selection_present'])) {
    $memberId = max(0, (int)($_POST['mjd_ctx_member'] ?? 0));
    $memberPlan = $pdo->prepare('SELECT subscription_id FROM users_data WHERE user_id=? LIMIT 1');
    $memberPlan->execute([$memberId]);
    $subscriptionId = (int)$memberPlan->fetchColumn();
    $categoryLimit = membership_settings_for($pdo, $subscriptionId)['category_limit'];
    $selectedServices = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['mjd_service_ids'] ?? [])), static fn($value) => $value > 0)));
    if (is_numeric($categoryLimit) && (int)$categoryLimit > 0 && count($selectedServices) > (int)$categoryLimit) {
        answer($ajax, $formName, ['ok'=>false,'message'=>'Your membership plan allows up to '.(int)$categoryLimit.' service categories.','errors'=>[]], $_POST, $return);
    }
}
if ($formName === 'member_message_form') {
    $recipientId=max(0,(int)($_POST['mjd_ctx_member']??0));
    $recipientPlan=$pdo->prepare('SELECT subscription_id FROM users_data WHERE user_id=? LIMIT 1');$recipientPlan->execute([$recipientId]);
    $recipientSubscription=$recipientPlan->fetchColumn();
    if (!$recipientSubscription || empty(membership_settings_for($pdo,(int)$recipientSubscription)['profile_messages'])) {
        answer($ajax,$formName,['ok'=>false,'message'=>'This membership plan is not accepting messages.'],$_POST,$return);
    }
}

// A Form Manager CAPTCHA field becomes an actual reCAPTCHA v2 check when keys are set.
$captchaSettings = recaptcha_settings();
$hasCaptcha = false;
foreach ($form['fields'] as $field) if (($field['type'] ?? '') === 'captcha') $hasCaptcha = true;
if ($hasCaptcha && trim((string)($captchaSettings['site_key'] ?? '')) !== '') {
    $token = trim((string)($_POST['g-recaptcha-response'] ?? ''));
    if (!verify_recaptcha_token($token, (string)($_SERVER['REMOTE_ADDR'] ?? ''))) {
        answer($ajax, $formName, ['ok'=>false,'message'=>'Please complete the reCAPTCHA check.','errors'=>['g-recaptcha-response'=>'Please verify that you are not a robot.']], $_POST, $return);
    }
}

$values = collect_widget_submission_values($widgetControls, $check['values'], $_POST);
if ($formName === 'checkout_paid_form') {
    try {
        $planKey = (string)($_POST['mjd_ctx_plan'] ?? '');
        answer($ajax, $formName, start_paid_signup($pdo, $form, $values, ['plan_key'=>$planKey]), $_POST, $return);
    } catch (Throwable $e) {
        error_log('Paid membership order creation failed: ' . $e->getMessage());
        answer($ajax, $formName, ['ok'=>false,'message'=>$e->getMessage(),'errors'=>[]], $_POST, $return);
    }
}

// 5. Store uploads, then save to the database.
$storedUploads = store_uploads($check['uploads']);
if ($formName === 'profile_photo_handler_form') {
    foreach (['profile_photo', 'company_logo'] as $imageField) {
        if (isset($check['uploads'][$imageField]) && empty($storedUploads[$imageField])) {
            answer($ajax, $formName, ['ok'=>false,'message'=>'The image could not be saved on the server. Please try again or contact the site administrator.','errors'=>[$imageField=>'Upload failed while saving the image.']], $_POST, $return);
        }
    }
}
foreach ($storedUploads as $field => $path) { $values[$field] = $path; }
$plan = plan_by_key((string)($_POST['mjd_ctx_plan'] ?? ($formName === 'checkout_free_form' ? 'free' : '')));
$memberId = max(0, (int)($_POST['mjd_ctx_member'] ?? 0));
$listingRedirect = null;
if ($memberId > 0 && $memberId === (int)($_SESSION['member_id'] ?? 0)) {
    $memberPlan = $pdo->prepare('SELECT subscription_id FROM users_data WHERE user_id=?');
    $memberPlan->execute([$memberId]);
    $subscriptionId = $memberPlan->fetchColumn();
    if ($subscriptionId !== false) {
        $listingRedirect = member_listing_next_url($return, $formName, membership_settings_for($pdo, (int)$subscriptionId));
    }
}
$result = save_submission($pdo, $form, $values, [
    'return' => $return,
    'member_id' => $memberId,
    'plan_id' => (int)($plan['subscription_id'] ?? 0),
    'plan_name' => (string)($plan['name'] ?? ''),
    'signup_status' => (int)($plan['settings']['signup_status'] ?? $site['member_active']),
    'signup_redirect' => (string)($plan['settings']['signup_redirect'] ?? '/account/home'),
    'reset_token' => (string)($_POST['mjd_reset_token'] ?? ''),
    'service_selection_present' => $formName === 'listing_additional_details_form' && isset($_POST['mjd_service_selection_present']),
    'service_ids' => array_values(array_unique(array_filter(array_map('intval', (array)($_POST['mjd_service_ids'] ?? [])), static function ($id) { return $id > 0; }))),
]);
if (!empty($result['ok']) && $listingRedirect !== null) {
    $result['redirect'] = $listingRedirect;
    unset($result['message']);
}
answer($ajax, $formName, $result, $_POST, $return);
