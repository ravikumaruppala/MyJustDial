<?php
/**
 * Website bootstrap - loaded first by every public page.
 *
 * It re-uses the project's shared bootstrap (database connection, e(), session, csrfToken())
 * and the form-field helpers written for the admin Form Builder. It deliberately does NOT load
 * includes/auth.php, so the public site never asks for an administrator login.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';   // $config, $pdo, e(), tableExists(), csrfToken() ...
require_once __DIR__ . '/../../includes/form_fields.php'; // loadBuilderFields(), loadBuilderLists() ...

$site = require __DIR__ . '/../config/site.php';          // website settings (see config/site.php)
require_once __DIR__ . '/../../includes/membership_plans.php';
// Use admin-configured plan data when the manager has been initialized; otherwise keep the bundled defaults.
if (tableExists($pdo, 'membership_plan_settings') && tableExists($pdo, 'subscription_types')) {
    $configured = $pdo->query('SELECT p.subscription_id,p.subscription_name,p.monthly_amount,p.yearly_amount,p.sub_active,s.plan_key,s.description,s.features_json,s.settings_json,s.is_active FROM subscription_types p LEFT JOIN membership_plan_settings s ON s.subscription_id=p.subscription_id ORDER BY p.subscription_id')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($configured as $row) {
        $key = (string)($row['plan_key'] ?: ([1=>'free',2=>'silver',3=>'gold'][(int)$row['subscription_id']] ?? ('plan-' . (int)$row['subscription_id'])));
        if ((int)($row['is_active'] ?? $row['sub_active'] ?? 1) !== 1) { unset($site['plans'][$key]); continue; }
        $existing = $site['plans'][$key] ?? [];
        $site['plans'][$key] = array_replace($existing, [
            'name'=>(string)$row['subscription_name'], 'monthly'=>(float)($row['monthly_amount']??0), 'yearly'=>(float)($row['yearly_amount']??0),
            'subscription_id'=>(int)$row['subscription_id'], 'description'=>(string)($row['description'] ?? $existing['description'] ?? ''),
            'features'=>json_decode((string)($row['features_json']??''), true) ?: ($existing['features']??[]),
            'settings'=>array_replace(membership_plan_defaults(), json_decode((string)($row['settings_json']??''), true) ?: [], $key==='free' && (float)$row['monthly_amount']===0.0 && (float)$row['yearly_amount']===0.0 ? ['account_type'=>'free'] : []),
        ]);
    }
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/email_templates.php';
require_once __DIR__ . '/data.php';
require_once __DIR__ . '/forms/form_definitions.php';
require_once __DIR__ . '/forms/form_renderer.php';
require_once __DIR__ . '/forms/form_validator.php';
require_once __DIR__ . '/forms/form_saver.php';
require_once __DIR__ . '/payments.php';
require_once __DIR__ . '/recaptcha.php';
require_once __DIR__ . '/shortcodes.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/partials.php';
