<?php
/**
 * Form saver - writes a validated submission to the right database table.
 *
 * Where a form saves (see resolve_form_target):
 *   member_login            -> no insert, logs the member in (users_data is only read)
 *   form_table = users_data -> new member account            (columns: first_name, email, password ...)
 *   form_table = leads      -> lead record                   (lead_name, lead_email, lead_message ...)
 *   contact_form            -> configured table, defaults to form_inquiries
 *   any other configured table -> matching columns, with unmatched fields preserved in users_meta
 * Each posted value goes into the column that matches its "Database Variable"; values with no matching
 * column are stored in users_meta.
 */

/** Tables a public form may ever write to. */
function form_allowed_tables(): array { return ['users_data', 'website_contacts', 'form_inquiries', 'leads', 'users_photo', 'users_reviews']; }

/** Decide where a submission goes. */
function resolve_form_target(array $form): string {
    if (strtolower($form['name']) === 'member_login' || strtolower($form['table']) === 'login') { return 'login'; }
    // An explicit Form Manager destination wins. The editor initializes it to the
    // legacy form's real destination, so only a changed selection changes storage.
    $table = trim((string)$form['table']);
    if ($table !== '' && preg_match('/^[A-Za-z0-9_]{1,64}$/', $table)) {
        return in_array(strtolower($table), form_allowed_tables(), true) ? strtolower($table) : $table;
    }
    if (strtolower($form['name']) === 'member_message_form') { return 'leads'; }
    if (strtolower($form['name']) === 'member_review_form') { return 'users_reviews'; }
    if (in_array(strtolower((string)$form['name']), ['contact_form', 'contact_us', 'contact_us_form'], true)) { return 'form_inquiries'; }
    // No table configured: a form with an email + password field is a sign-up form, everything else is a contact.
    $types = array_column($form['fields'], 'type');
    if (in_array('password', $types, true) && in_array('email', $types, true)) { return 'users_data'; }
    return 'website_contacts';
}

/** True for public forms that create member accounts rather than generic records. */
function is_member_signup_form(array $form): bool {
    $formName = strtolower((string)($form['name'] ?? ''));
    if ($formName === 'member_login') return false;
    if (in_array($formName, ['checkout_free_form', 'checkout_paid_form'], true)) { return true; }
    $types = array_column($form['fields'] ?? [], 'type');
    return in_array('email', $types, true) && in_array('password', $types, true);
}

/** Column metadata keyed by lower-case column name. */
function table_columns(PDO $pdo, string $table): array {
    static $cache = [];
    if (isset($cache[$table])) { return $cache[$table]; }
    $stmt = $pdo->prepare('SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, COLUMN_KEY FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $stmt->execute([$table]);
    $cols = [];
    foreach ($stmt->fetchAll() as $c) {
        $cols[strtolower($c['COLUMN_NAME'])] = [
            'name' => $c['COLUMN_NAME'], 'data_type' => strtolower($c['DATA_TYPE']), 'nullable' => $c['IS_NULLABLE'] === 'YES',
            'default' => $c['COLUMN_DEFAULT'], 'auto' => stripos((string)$c['EXTRA'], 'auto_increment') !== false,
            'primary' => $c['COLUMN_KEY'] === 'PRI',
        ];
    }
    return $cache[$table] = $cols;
}

/** Neutral value for a NOT NULL column that has no default (keeps inserts working in strict SQL mode). */
function column_fallback(string $dataType) {
    if (in_array($dataType, ['tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'decimal', 'float', 'double'], true)) { return 0; }
    if ($dataType === 'date') { return date('Y-m-d'); }
    if (in_array($dataType, ['datetime', 'timestamp'], true)) { return date('Y-m-d H:i:s'); }
    return '';
}

/** INSERT one row; unknown columns are skipped, required columns are filled. Returns the new id. */
function insert_row(PDO $pdo, string $table, array $data): int {
    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $table)) { throw new RuntimeException('Invalid table name.'); }
    $cols = table_columns($pdo, $table);
    if (!$cols) { throw new RuntimeException('The selected table does not exist or has no columns.'); }
    $row = [];
    foreach ($data as $col => $val) {
        $key = strtolower($col);
        if (isset($cols[$key])) { $row[$cols[$key]['name']] = $val; }
    }
    foreach ($cols as $c) {
        if (array_key_exists($c['name'], $row) || $c['auto'] || $c['nullable'] || $c['default'] !== null) { continue; }
        $row[$c['name']] = column_fallback($c['data_type']);
    }
    if (!$row) {
        // A configured destination can intentionally act as the parent record
        // while every submitted form value is stored in users_meta.
        $pdo->exec('INSERT INTO `' . $table . '` () VALUES ()');
        return (int)$pdo->lastInsertId();
    }
    $names = array_keys($row);
    $sql = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $names) . '`) VALUES (' . implode(',', array_fill(0, count($names), '?')) . ')';
    $pdo->prepare($sql)->execute(array_values($row));
    $id = (int)$pdo->lastInsertId();
    if ($id > 0) return $id;
    $primary = array_column(array_filter($cols, static fn(array $column): bool => $column['primary']), 'name');
    $key = count($primary) === 1 ? ($row[$primary[0]] ?? '') : '';
    return ctype_digit((string)$key) ? (int)$key : 0;
}

/** Alternative field names that map to a column, per target table. */
function field_aliases(string $target): array {
    if ($target === 'website_contacts') {
        return ['yourname' => 'NAME', 'name' => 'NAME', 'full_name' => 'NAME', 'first_name' => 'NAME', 'last_name' => 'NAME', 'fullname' => 'NAME', 'inquiry_email' => 'EMAIL', 'email' => 'EMAIL',
                'phone' => 'PHONE', 'phone_number' => 'PHONE', 'mobile' => 'PHONE', 'comments' => 'COMMENTS', 'message' => 'COMMENTS',
                'subject' => 'TITLE', 'company' => 'COMPANY', 'country' => 'COUNTRY', 'category' => 'CATEGORY'];
    }
    if ($target === 'leads') {
        return ['yourname' => 'lead_name', 'name' => 'lead_name', 'full_name' => 'lead_name', 'inquiry_email' => 'lead_email', 'email' => 'lead_email',
                'phone' => 'lead_phone', 'phone_number' => 'lead_phone', 'comments' => 'lead_message', 'message' => 'lead_message'];
    }
    return [];   // users_data: the field name must equal the column name (first_name, city, ...)
}

/** Columns a public form must never be able to set on users_data (permissions, status, identity). */
function protected_member_columns(): array {
    return ['user_id', 'active', 'featured', 'verified', 'subscription_id', 'token', 'ref_code', 'cookie', 'last_login', 'signup_date',
            'modtime', 'filename', 'password', 'parent_id', 'profession_id', 'google_id', 'facebook_id'];
}

/**
 * Match posted values to table columns.
 * Returns [columns => [col => value], 'extra' => ["Label: value", ...]] ("extra" = values with no matching column).
 */
function map_values_to_columns(PDO $pdo, string $table, array $form, array $values): array {
    $cols = table_columns($pdo, $table);
    $aliases = field_aliases($table);
    $labels = [];
    $passwordFields = [];
    foreach ($form['fields'] as $f) {
        $labels[$f['name']] = trim(strip_tags(form_label_text($f['label'])));
        if (($f['type'] ?? '') === 'password') $passwordFields[$f['name']] = true;
    }
    $columns = []; $extra = []; $unmapped = [];
    if ($table === 'website_contacts' && (isset($values['first_name']) || isset($values['last_name']))) {
        $fullName = trim((string)($values['first_name'] ?? '') . ' ' . (string)($values['last_name'] ?? ''));
        if ($fullName !== '') $columns['NAME'] = $fullName;
    }
    foreach ($values as $name => $value) {
        if ($table === 'website_contacts' && in_array($name, ['first_name','last_name'], true)) continue;
        $key = strtolower($name);
        $col = null;
        if (isset($cols[$key])) { $col = $cols[$key]['name']; }
        elseif (isset($aliases[$key], $cols[strtolower($aliases[$key])])) { $col = $cols[strtolower($aliases[$key])]['name']; }
        if ($table === 'users_data' && $col !== null && in_array(strtolower($col), protected_member_columns(), true)) { $col = null; }
        if ($col !== null && !isset($columns[$col])) { $columns[$col] = $value; continue; }
        // sign-up helper fields (email_confirm, password_confirm ...) are not data - skip them
        if (($table === 'users_data' && in_array($key, protected_member_columns(), true))
            || isset($passwordFields[$name]) || substr($key, -8) === '_confirm' || $value === '') { continue; }
        if ($table !== 'users_data') $extra[] = ($labels[$name] ?? $name) . ': ' . $value;
        $unmapped[(string)$name] = (string)$value;
    }
    return ['columns' => $columns, 'extra' => $extra, 'unmapped' => $unmapped];
}

/** Keep custom fields that have no matching destination column in users_meta. */
function save_submission_extra_fields(PDO $pdo, string $table, int $rowId, array $unmapped): void {
    if (!$unmapped) return;
    $insert = $pdo->prepare("INSERT INTO users_meta (`database`,database_id,`key`,`value`,date_added) VALUES (?,?,?,?,?)");
    $date = date('YmdHis');
    if ($rowId <= 0) {
        // A table without a numeric row ID still needs a separate metadata group per submission.
        $insert->execute([$table, 0, 'mjd_submission_record', $table, $date]);
        $rowId = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE users_meta SET database_id=? WHERE meta_id=?')->execute([$rowId, $rowId]);
    }
    foreach ($unmapped as $key => $value) {
        if ($key === '' || $value === '') continue;
        $insert->execute([$table, $rowId, $key, $value, $date]);
    }
}

/** Store the destination row and its overflow fields together. */
function insert_form_submission(PDO $pdo, string $table, array $row, array $unmapped): int {
    if (!$unmapped) return insert_row($pdo, $table, $row);
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $id = insert_row($pdo, $table, $row);
        save_submission_extra_fields($pdo, $table, $id, $unmapped);
        if ($ownsTransaction) $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** First submitted value whose field has the given type (e.g. the form's email or password field). */
function value_by_type(array $form, array $values, string $type): string {
    foreach ($form['fields'] as $f) {
        if ($f['type'] === $type && isset($values[$f['name']]) && $values[$f['name']] !== '') { return (string)$values[$f['name']]; }
    }
    return '';
}

/** Name of the first field with the given type (used to attach an error message to that field). */
function field_name_by_type(array $form, string $type): string {
    foreach ($form['fields'] as $f) { if ($f['type'] === $type && $f['name'] !== '') { return $f['name']; } }
    return '';
}

/** Save/update a key-value field in the existing users_meta table. */
function save_member_meta(PDO $pdo, int $userId, string $key, string $value): void {
    if ($userId <= 0 || !tableExists($pdo, 'users_meta')) return;
    $del = $pdo->prepare("DELETE FROM users_meta WHERE `database`='users_data' AND database_id=? AND `key`=?");
    $del->execute([$userId, $key]);
    $ins = $pdo->prepare("INSERT INTO users_meta (`database`,database_id,`key`,`value`,date_added) VALUES ('users_data',?,?,?,?)");
    $ins->execute([$userId, $key, $value, date('YmdHis')]);
}

/** Store non-column profile fields in users_meta while keeping native users_data columns normalized. */
function save_member_extra_meta(PDO $pdo, int $userId, array $form, array $values): void {
    if (!$values || !tableExists($pdo, 'users_meta')) return;
    $known = array_column(table_columns($pdo, 'users_data'), 'name');
    $known = array_map('strtolower', $known);
    $protected = array_map('strtolower', protected_member_columns());
    $passwordFields = array_column(array_filter($form['fields'], static fn(array $field): bool => ($field['type'] ?? '') === 'password'), 'name');
    $delete = $pdo->prepare("DELETE FROM users_meta WHERE `database`='users_data' AND database_id=? AND `key`=?");
    foreach ($values as $key => $value) {
        if (substr($key, -8) === '_confirm' || in_array($key, $passwordFields, true)) continue;
        if (in_array(strtolower($key), $known, true) || in_array(strtolower($key), $protected, true)) continue;
        $delete->execute([$userId, (string)$key]);
        if ($value === '' || is_array($value)) continue;
        save_member_meta($pdo, $userId, $key, (string)$value);
    }
}

/**
 * Contact form fields that belong in the native form_inquiries columns.
 * Any other user-created input field is stored as a users_meta key/value row.
 */
function form_inquiry_default_fields(): array {
    return [
        'yourname' => 'yourname', 'name' => 'yourname', 'full_name' => 'yourname',
        'first_name' => 'yourname', 'last_name' => 'yourname',
        'inquiry_email' => 'inquiry_email', 'email' => 'inquiry_email',
        'phone' => 'phone', 'phone_number' => 'phone', 'mobile' => 'phone',
        'comments' => 'comments', 'message' => 'comments',
    ];
}

/** Discover named controls from the markup the form's widget fields actually render. */
function form_widget_controls(PDO $pdo, array $form): array {
    $controls = [];
    if (!class_exists('DOMDocument')) return $controls;
    $declared = array_fill_keys(array_column(array_filter($form['fields'], 'form_field_accepts_input'), 'name'), true);
    foreach ($form['fields'] as $field) {
        $htmlContent = $field['description'] ?? '';
        if (form_field_widget_name($field) === null && (($field['type'] ?? '') !== 'html'
            || !preg_match('/^\s*\[widget=/i', $htmlContent !== '' ? $htmlContent : (string)$field['label']))) continue;
        $html = render_field($pdo, $form, $field, [], []);
        if ($html === '') continue;
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $labels = [];
        foreach ($xpath->query('//label[@for]') as $label) $labels[$label->getAttribute('for')] = trim($label->textContent);
        foreach ($xpath->query('//input[@name] | //textarea[@name] | //select[@name]') as $control) {
            $name = preg_replace('/\[\]$/', '', trim($control->getAttribute('name')));
            $type = strtolower($control->getAttribute('type'));
            if (!preg_match('/^[A-Za-z0-9_-]{1,255}$/D', $name) || isset($declared[$name]) || isset($controls[$name])
                || preg_match('/^(?:mjd_|csrf_token$|g-recaptcha-response$|password$)|_confirm$/i', $name)
                || in_array($type, ['hidden','password','submit','button','reset','image'], true)
                || $control->hasAttribute('disabled') || $xpath->query('ancestor::fieldset[@disabled]', $control)->length) continue;
            $label = $labels[$control->getAttribute('id')] ?? '';
            $parentLabel = $xpath->query('ancestor::label[1]', $control)->item(0);
            if ($label === '' && $parentLabel) $label = trim(str_replace($control->textContent, '', $parentLabel->textContent));
            $controls[$name] = ['label'=>$label ?: (trim($control->getAttribute('aria-label')) ?: $name), 'type'=>$type];
        }
    }
    return $controls;
}

function form_widget_field_labels(PDO $pdo, array $form): array {
    return array_map(static fn(array $control): string => $control['label'], form_widget_controls($pdo, $form));
}

/** Convert posted widget fields into safe scalar values using the widget field list as an allowlist. */
function collect_widget_submission_values(array $controls, array $values, array $post): array {
    foreach ($controls as $name=>$control) {
        if ($control['type'] === 'file' || array_key_exists($name,$values) || !array_key_exists($name,$post)) continue;
        $raw=$post[$name];if(is_array($raw))$raw=implode(', ',array_map(static fn($v)=>is_scalar($v)?trim((string)$v):'', $raw));
        if(!is_scalar($raw))continue;$value=trim((string)$raw);if($value===''||mb_strlen($value)>10000)continue;
        $values[$name]=$value;
    }
    return $values;
}

/** Build the HTML content snapshot stored in form_inquiries.inquiry_content. */
function build_inquiry_content_html(PDO $pdo, array $form, array $values): string {
    $labels=[];foreach($form['fields'] as $field){$name=(string)($field['name']??'');if($name==='')continue;$label=trim(strip_tags(form_label_text((string)$field['label'])));if($label!==''&&!isset($labels[$name]))$labels[$name]=$label;}
    $labels=array_replace($labels,form_widget_field_labels($pdo,$form));
    $rows='';foreach($values as $name=>$value){if(!is_scalar($value)||substr((string)$name,-8)==='_confirm')continue;$label=$labels[$name]??(string)$name;$rows.='<tr><th style="text-align:left;padding:8px;border:1px solid #ddd">'.e($label).'</th><td style="padding:8px;border:1px solid #ddd">'.nl2br(e((string)$value)).'</td></tr>';}
    return '<!doctype html><html><head><meta charset="utf-8"><title>'.e($form['title']?:$form['name']).' Submission</title></head><body><table style="width:100%;border-collapse:collapse" class="table table-striped"><thead><tr><th colspan="2" style="text-align:left;padding:10px;border:1px solid #ddd">'.e($form['title']?:$form['name']).'</th></tr></thead><tbody>'.$rows.'</tbody></table></body></html>';
}

/** Save all extra Contact Us fields against the newly-created inquiry ID. */
function save_inquiry_extra_meta(PDO $pdo, int $inquiryId, array $form, array $values, array $widgetLabels=[]): void {
    if ($inquiryId <= 0 || !tableExists($pdo, 'users_meta')) return;
    $defaults = form_inquiry_default_fields();
    $columns = table_columns($pdo, 'form_inquiries');
    $labels = [];
    $passwordFields = [];
    foreach ($form['fields'] as $field) {
        $labels[$field['name']] = trim(strip_tags(form_label_text($field['label'])));
        if (($field['type'] ?? '') === 'password') $passwordFields[$field['name']] = true;
    }
    $insert = $pdo->prepare("INSERT INTO users_meta (`database`, database_id, `key`, `value`, date_added) VALUES ('form_inquiries', ?, ?, ?, ?)");
    foreach ($values as $fieldName => $value) {
        $key = strtolower((string)$fieldName);
        if ($value === '' || !is_scalar($value) || isset($defaults[$key]) || isset($columns[$key])
            || isset($passwordFields[$fieldName]) || substr($key, -8) === '_confirm') continue;
        $metaKey = isset($widgetLabels[$fieldName]) ? $fieldName : (trim((string)($labels[$fieldName] ?? '')) ?: $fieldName);
        $insert->execute([$inquiryId, $metaKey, (string)$value, date('YmdHis')]);
    }
}

/**
 * Insert the inquiry first, then attach custom field metadata using the generated inquiry ID.
 * Both writes are atomic so a failed metadata insert cannot leave a partial inquiry.
 */
function save_contact_inquiry(PDO $pdo, array $form, array $values, string $now, string $ip, string $referrer, array $ctx): int {
    $name = '';
    foreach (['yourname', 'name', 'full_name'] as $field) {
        if (!empty($values[$field])) { $name = trim((string)$values[$field]); break; }
    }
    if ($name === '' && (!empty($values['first_name']) || !empty($values['last_name']))) {
        $name = trim((string)($values['first_name'] ?? '') . ' ' . (string)($values['last_name'] ?? ''));
    }
    $email = '';
    foreach (['inquiry_email', 'email'] as $field) {
        if (!empty($values[$field])) { $email = trim((string)$values[$field]); break; }
    }
    $phone = '';
    foreach (['phone', 'phone_number', 'mobile'] as $field) {
        if (!empty($values[$field])) { $phone = trim((string)$values[$field]); break; }
    }
    $message = '';
    foreach (['comments', 'message'] as $field) {
        if (!empty($values[$field])) { $message = (string)$values[$field]; break; }
    }
    $widgetLabels=form_widget_field_labels($pdo,$form);
    $row = [
        'inquiry_email' => $email, 'inquiry_ip' => $ip, 'yourname' => $name,
        'phone' => $phone, 'comments' => $message,
        'inquiry_user_id' => (int)($ctx['member_id'] ?? 0),
        'inquiry_form' => (string)$form['name'], 'inquiry_content' => build_inquiry_content_html($pdo,$form,$values),
        'inquiry_status' => 'New', 'inquiry_archived' => 0, 'inquiry_notes' => '',
        'url_origin' => mb_substr($referrer, 0, 255), 'date_submitted' => $now, 'user_consent' => '',
    ];
    $columns = table_columns($pdo, 'form_inquiries');
    foreach ($values as $name => $value) {
        $column = $columns[strtolower($name)] ?? null;
        if ($column && !$column['auto'] && !array_key_exists($column['name'], $row)) $row[$column['name']] = $value;
    }
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $inquiryId = insert_row($pdo, 'form_inquiries', $row);
        save_inquiry_extra_meta($pdo, $inquiryId, $form, $values, $widgetLabels);
        if ($ownsTransaction) $pdo->commit();
        return $inquiryId;
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Save a contact submission when Form Manager selects a table other than form_inquiries. */
function save_contact_configured_destination(PDO $pdo, string $target, array $form, array $values, string $now, string $ip, string $referrer, array $ctx, string $metadataSource = 'contact_submissions'): int {
    $safeValues = $values;
    foreach ($form['fields'] as $field) {
        if (($field['type'] ?? '') === 'password') unset($safeValues[$field['name']]);
    }
    foreach (array_keys($safeValues) as $key) {
        if (substr((string)$key, -8) === '_confirm') unset($safeValues[$key]);
    }

    if (strcasecmp($target, 'leads') === 0) {
        $mapped = map_values_to_columns($pdo, 'leads', $form, $safeValues);
        $row = $mapped['columns'];
        if (empty($row['lead_email'])) $row['lead_email'] = value_by_type($form, $safeValues, 'email');
        $row['formname'] = $form['name'];
        $row['date_added'] = $now; $row['DATE'] = $now;
        $row['status'] = 'New'; $row['origin_ip'] = $ip; $row['url_from'] = mb_substr($referrer, 0, 255);
        $row['token'] = bin2hex(random_bytes(20));
        $row['lead_notes'] = implode("\n", $mapped['extra']);
        return insert_form_submission($pdo, 'leads', $row, $mapped['unmapped']);
    }

    if (strcasecmp($target, 'website_contacts') === 0) {
        $mapped = map_values_to_columns($pdo, 'website_contacts', $form, $safeValues);
        $row = $mapped['columns'];
        if (empty($row['EMAIL'])) $row['EMAIL'] = value_by_type($form, $safeValues, 'email');
        $row['CONTACT_TYPE'] = $form['title'] !== '' ? $form['title'] : $form['name'];
        $row['HTTPR'] = mb_substr($referrer, 0, 1000); $row['PAGE'] = mb_substr($referrer, 0, 255);
        $row['DATE'] = $now; $row['IP'] = $ip; $row['WEBSITE'] = (string)($_SERVER['HTTP_HOST'] ?? '');
        $row['TOKEN'] = bin2hex(random_bytes(20)); $row['STATUS'] = 'New';
        $row['USER_ID'] = (int)($ctx['member_id'] ?? 0); $row['NOTES'] = implode("\n", $mapped['extra']);
        return insert_form_submission($pdo, 'website_contacts', $row, $mapped['unmapped']);
    }

    if (strcasecmp($target, 'users_meta') === 0) {
        $rowId = insert_row($pdo, 'users_meta', [
            'database' => $metadataSource, 'database_id' => 0,
            'key' => 'inquiry_form', 'value' => (string)$form['name'], 'date_added' => $now,
        ]);
        $pdo->prepare('UPDATE users_meta SET database_id=? WHERE meta_id=?')->execute([$rowId, $rowId]);
        save_submission_extra_fields($pdo, $metadataSource, $rowId, $safeValues);
        return $rowId;
    }

    $mapped = map_values_to_columns($pdo, $target, $form, $safeValues);
    $row = $mapped['columns'];
    if ($mapped['extra']) {
        $columns = table_columns($pdo, $target);
        if (isset($columns['notes']) && !array_key_exists($columns['notes']['name'], $row)) {
            $row[$columns['notes']['name']] = implode("\n", $mapped['extra']);
        }
    }
    return insert_form_submission($pdo, $target, $row, $mapped['unmapped']);
}

/** Save the submission to the configured table, using the native inquiry format for the default. */
function save_contact_inquiry_submission(PDO $pdo, string $target, array $form, array $values, string $now, string $ip, string $referrer, array $ctx, string $metadataSource = 'contact_submissions'): void {
    if (strcasecmp($target, 'form_inquiries') === 0) {
        save_contact_inquiry($pdo, $form, $values, $now, $ip, $referrer, $ctx);
        return;
    }
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        save_contact_configured_destination($pdo, $target, $form, $values, $now, $ip, $referrer, $ctx, $metadataSource);
        if ($ownsTransaction) $pdo->commit();
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Mirror uploaded member photos into the destination selected in Form Manager. */
function save_profile_photo_destination(PDO $pdo, string $target, int $userId, string $fieldName, string $photoType, string $path, string $original): void {
    $target=strtolower(trim($target));
    if($target===''||!preg_match('/^[A-Za-z0-9_]{1,64}$/',$target)||$target==='users_photo'||$target==='users_meta'||!tableExists($pdo,$target))return;
    $columns=table_columns($pdo,$target);if(!$columns)return;
    if($target==='users_data'){
        $photoColumn=strtolower($fieldName);if(isset($columns[$photoColumn]))$pdo->prepare('UPDATE users_data SET `'.$columns[$photoColumn]['name'].'`=? WHERE user_id=?')->execute([$path,$userId]);
        return;
    }
    $data=[];$pathColumn=null;
    foreach(['file','file_path','path','image','image_path','photo','photo_path','filename','photo_url','image_url','picture','upload','url','value','content',$fieldName] as $candidate){if(isset($columns[strtolower($candidate)])){$pathColumn=$columns[strtolower($candidate)]['name'];break;}}
    if($pathColumn===null)return;
    $data[$pathColumn]=$path;
    foreach(['user_id','member_id','owner_id'] as $candidate)if(isset($columns[$candidate])){$data[$columns[$candidate]['name']]=$userId;break;}
    foreach(['type','photo_type','image_type','key','field_name'] as $candidate)if(isset($columns[$candidate])){$data[$columns[$candidate]['name']]=in_array($candidate,['key','field_name'],true)?$fieldName:$photoType;break;}
    foreach(['original','original_name','original_file','title','name'] as $candidate)if(isset($columns[$candidate])&&!isset($data[$columns[$candidate]['name']])){$data[$columns[$candidate]['name']]=$original;break;}
    foreach(['date_added','created_at','date_created'] as $candidate)if(isset($columns[$candidate])){$data[$columns[$candidate]['name']]=date('YmdHis');break;}
    insert_row($pdo,$target,$data);
}

/** Remove prior mirror rows when a member replaces or deletes a profile image. */
function delete_profile_photo_destination(PDO $pdo, string $target, int $userId, string $photoType): void {
    $target=strtolower(trim($target));if($target===''||!preg_match('/^[A-Za-z0-9_]{1,64}$/',$target)||in_array($target,['users_photo','users_meta','users_data'],true)||!tableExists($pdo,$target))return;
    $columns=table_columns($pdo,$target);if(!isset($columns['user_id'])||!isset($columns['type']))return;
    $pdo->prepare('DELETE FROM `'.$target.'` WHERE `'.$columns['user_id']['name'].'`=? AND `'.$columns['type']['name'].'`=?')->execute([$userId,$photoType]);
}

/**
 * Save a validated submission. Returns:
 *   ['ok' => bool, 'message' => string, 'errors' => [field => message], 'reload' => bool]
 * 'reload' tells the browser to refresh the page (used after login so the header shows the member).
 */
function save_submission(PDO $pdo, array $form, array $values, array $ctx = []): array {
    global $site;
    $target = resolve_form_target($form);
    $now = date('YmdHis');
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $referrer = (string)($ctx['return'] ?? '');

    try {
        /* ---------- member login ---------- */
        if ($target === 'login') { return login_member($pdo, $form, $values, $ctx); }

        /* ---------- member password reset request ---------- */
        if ($form['name'] === 'member_password_reset_request_form') {
            $email = value_by_type($form,$values,'email');
            $q=$pdo->prepare('SELECT user_id,first_name,last_name FROM users_data WHERE email=? LIMIT 1');
            $q->execute([$email]); $resetMember=$q->fetch(PDO::FETCH_ASSOC);$uid=(int)($resetMember['user_id']??0);
            if ($uid>0) {
                $raw=bin2hex(random_bytes(32));
                save_member_meta($pdo,$uid,'member_reset_token',hash('sha256',$raw));
                save_member_meta($pdo,$uid,'member_reset_expires',(string)(time()+3600));
                $url=site_url('member-forgot-password.php?token='.$raw);
                $sent = send_email_template($pdo,'member-password-reset',$email,[
                    'first_name'=>(string)$resetMember['first_name'],'last_name'=>(string)$resetMember['last_name'],
                    'full_name'=>trim((string)$resetMember['first_name'].' '.(string)$resetMember['last_name']),
                    'email'=>$email,'member_id'=>$uid,'reset_url'=>$url,
                ],'Reset your member password',"Use this link within one hour:\n".$url."\n\nIf you did not request this, ignore this email.");
                if (!$sent) { error_log('Password reset email could not be sent; configure config/mail.php with a Gmail address and App Password.'); }
            }
            return ['ok'=>true,'message'=>'If an account exists for that address, recovery instructions will be sent by email. If you do not receive them, contact the site administrator.','errors'=>[]];
        }

        /* ---------- member password reset ---------- */
        if ($form['name'] === 'member_password_reset_form') {
            $raw=(string)($ctx['reset_token']??'');
            if ($raw==='') return ['ok'=>false,'message'=>'This reset link is invalid. Request a new link.','errors'=>[]];
            $q=$pdo->prepare("SELECT database_id FROM users_meta WHERE `database`='users_data' AND `key`='member_reset_token' AND `value`=? LIMIT 1");
            $q->execute([hash('sha256',$raw)]); $uid=(int)$q->fetchColumn();
            $exp=$pdo->prepare("SELECT `value` FROM users_meta WHERE `database`='users_data' AND database_id=? AND `key`='member_reset_expires' LIMIT 1");
            $exp->execute([$uid]); $expires=(int)$exp->fetchColumn();
            if ($uid<=0 || $expires<time()) return ['ok'=>false,'message'=>'This reset link is invalid or expired. Request a new link.','errors'=>[]];
            $password=value_by_type($form,$values,'password');
            $memberQuery=$pdo->prepare('SELECT user_id,first_name,last_name,email FROM users_data WHERE user_id=? LIMIT 1');
            $memberQuery->execute([$uid]);$resetMember=$memberQuery->fetch(PDO::FETCH_ASSOC)?:[];
            $pdo->prepare('UPDATE users_data SET password=? WHERE user_id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$uid]);
            $pdo->prepare("DELETE FROM users_meta WHERE `database`='users_data' AND database_id=? AND `key` IN ('member_reset_token','member_reset_expires')")->execute([$uid]);
            if(!empty($resetMember['email']))send_email_template($pdo,'member-password-changed',(string)$resetMember['email'],[
                'first_name'=>(string)($resetMember['first_name']??''),'last_name'=>(string)($resetMember['last_name']??''),
                'full_name'=>trim((string)($resetMember['first_name']??'').' '.(string)($resetMember['last_name']??'')),'member_id'=>$uid,
            ]);
            return ['ok'=>true,'message'=>'Your password has been updated. You can now log in.','errors'=>[]];
        }

        /* ---------- member review ---------- */
        if ($form['name'] === 'member_review_form' && $target === 'users_reviews') {
            $memberId = (int)($ctx['member_id'] ?? 0);
            if ($memberId <= 0 || !tableExists($pdo, 'users_data')) {
                return ['ok'=>false,'message'=>'The member listing could not be identified. Please reopen the review page.','errors'=>[]];
            }
            $exists = $pdo->prepare('SELECT user_id FROM users_data WHERE user_id=?');
            $exists->execute([$memberId]);
            if (!$exists->fetchColumn()) return ['ok'=>false,'message'=>'This member listing no longer exists.','errors'=>[]];
            $planQuery=$pdo->prepare('SELECT subscription_id FROM users_data WHERE user_id=?');$planQuery->execute([$memberId]);
            if (empty(membership_settings_for($pdo,(int)$planQuery->fetchColumn())['profile_reviews'])) return ['ok'=>false,'message'=>'This membership plan does not accept reviews.','errors'=>[]];
            foreach (['rating_overall','rating_service','rating_response','rating_expertise','rating_results','rating_communication'] as $rating) {
                $v=(int)($values[$rating] ?? 0);
                if ($v<1 || $v>5) return ['ok'=>false,'message'=>'Please enter ratings between 1 and 5.','errors'=>[$rating=>'Choose a rating from 1 to 5.']];
            }
            $reviewValues = $values;
            $reviewValues['rating_language'] = (int)$values['rating_communication'];
            unset($reviewValues['rating_communication']);
            $mapped = map_values_to_columns($pdo, $target, $form, $reviewValues);
            $defaults = [
                'review_worked'=>'', 'service_id'=>0, 'review_zip'=>'', 'review_approved'=>'',
                'cookie'=>'', 'review_updated'=>'', 'spoken_language'=>'', 'gender'=>'',
                'recommend'=>0, 'review_company'=>'', 'user_consent'=>'',
            ];
            $workflow = [
                'user_id'=>$memberId, 'member_id'=>$memberId, 'review_status'=>0, 'review_added'=>$now,
                'ip'=>$ip, 'httpr'=>mb_substr($referrer, 0, 255), 'review_token'=>bin2hex(random_bytes(20)),
                'formname'=>$form['name'],
            ];
            insert_form_submission($pdo, $target, $workflow + $mapped['columns'] + $defaults, $mapped['unmapped']);
            notify_form_email_templates($pdo,$form,$values,['member_id'=>$memberId,'workflow'=>'review']);
            return ['ok'=>true,'message'=>'Thank you. Your review has been submitted and is awaiting moderation.','errors'=>[]];
        }

        /* ---------- authenticated member profile forms ---------- */
        // This is a fixed member-account action. Form Manager destination edits
        // must never route profile image changes into a generic form table.
        if ($form['name'] === 'profile_photo_handler_form' || (in_array($form['name'], ['member_contact_details_form','listing_additional_details_form','about_member_form'], true) && $target === 'users_data')) {
            $userId = (int)($_SESSION['member_id'] ?? 0);
            if ($userId <= 0) return ['ok'=>false,'message'=>'Please log in to update your member profile.','errors'=>[]];
            if ($form['name'] === 'profile_photo_handler_form') {
                $saved = 0;
                $planQuery = $pdo->prepare('SELECT subscription_id FROM users_data WHERE user_id=? LIMIT 1'); $planQuery->execute([$userId]);
                $photoSettings = membership_settings_for($pdo, (int)$planQuery->fetchColumn());
                foreach (['profile_photo'=>['photo','dashboard_photo'],'company_logo'=>['logo','dashboard_logo'],'cover_photo'=>['cover_photo','dashboard_cover']] as $fieldName=>$photoConfig) {
                    [$photoType,$settingKey] = $photoConfig;
                    if (empty($photoSettings[$settingKey])) continue;
                    $deleteFlag = 'mjd_delete_' . $fieldName;
                    if ((string)($_POST[$deleteFlag] ?? '0') === '1') {
                        $oldStmt = $pdo->prepare('SELECT file FROM users_photo WHERE user_id=? AND type=?');
                        $oldStmt->execute([$userId, $photoType]);
                        foreach ($oldStmt->fetchAll(PDO::FETCH_COLUMN) as $oldFile) {
                            $oldPath = realpath(__DIR__ . '/../../' . ltrim((string)$oldFile, '/'));
                            $uploadRoot = realpath(__DIR__ . '/../../uploads/forms');
                            if ($oldPath && $uploadRoot && strpos($oldPath, $uploadRoot . DIRECTORY_SEPARATOR) === 0 && is_file($oldPath)) @unlink($oldPath);
                        }
                        $pdo->prepare('DELETE FROM users_photo WHERE user_id=? AND type=?')->execute([$userId, $photoType]);
                        $pdo->prepare("DELETE FROM users_meta WHERE `database`='users_data' AND database_id=? AND `key`=?")->execute([$userId, $fieldName]);
                        delete_profile_photo_destination($pdo,$target,$userId,$photoType);
                    }
                    $path = trim((string)($values[$fieldName] ?? ''));
                    if ($path === '') continue;
                    $absolute = __DIR__ . '/../../' . ltrim($path, '/');
                    $ext = strtolower(pathinfo($absolute, PATHINFO_EXTENSION));
                    $mime = function_exists('mime_content_type') ? (string)mime_content_type($absolute) : '';
                    if (!in_array($ext, ['jpg','jpeg','png','gif','webp'], true) || ($mime !== '' && !in_array($mime, ['image/jpeg','image/png','image/gif','image/webp'], true))) {
                        return ['ok'=>false,'message'=>'Please upload a valid JPG, GIF, PNG or WEBP image.','errors'=>[]];
                    }
                    // A newly uploaded image replaces the previous image of the same type.
                    $oldStmt = $pdo->prepare('SELECT file FROM users_photo WHERE user_id=? AND type=?');
                    $oldStmt->execute([$userId, $photoType]);
                    foreach ($oldStmt->fetchAll(PDO::FETCH_COLUMN) as $oldFile) {
                        $oldPath = realpath(__DIR__ . '/../../' . ltrim((string)$oldFile, '/'));
                        $uploadRoot = realpath(__DIR__ . '/../../uploads/forms');
                        if ($oldPath && $uploadRoot && strpos($oldPath, $uploadRoot . DIRECTORY_SEPARATOR) === 0 && is_file($oldPath)) @unlink($oldPath);
                    }
                    $pdo->prepare('DELETE FROM users_photo WHERE user_id=? AND type=?')->execute([$userId, $photoType]);
                    $pdo->prepare("INSERT INTO users_photo (user_id,file,original,type,date_added,resized,error,compliant) VALUES (?,?,?,?,?,?,?,?)")
                        ->execute([$userId,$path,basename($absolute),$photoType,date('YmdHis'),'','','1']);
                    save_member_meta($pdo,$userId,$fieldName,$path);
                    delete_profile_photo_destination($pdo,$target,$userId,$photoType);
                    save_profile_photo_destination($pdo,$target,$userId,$fieldName,$photoType,$path,basename($absolute));
                    $saved++;
                }
                save_member_extra_meta($pdo, $userId, $form, array_diff_key($values, array_flip(['profile_photo','company_logo','cover_photo'])));
                return ['ok'=>true,'message'=>$saved > 0 ? 'Your profile images have been saved.' : 'Your profile photo settings have been updated.','errors'=>[],'redirect'=>site_url('profile-photo.php?updated=1')];
            }
            if ($form['name'] === 'member_contact_details_form') {
                $email = trim((string)($values['email'] ?? ''));
                if ($email !== '') {
                    $dupe = $pdo->prepare('SELECT user_id FROM users_data WHERE email=? AND user_id<>? LIMIT 1');
                    $dupe->execute([$email,$userId]);
                    if ($dupe->fetchColumn()) return ['ok'=>false,'message'=>'That email address is already used by another account.','errors'=>['email'=>'Please use a different email address.']];
                }
                // Save every form-manager field that maps to a safe users_data column.
                // Fields without a matching column are stored in users_meta below.
                $mapped = map_values_to_columns($pdo, 'users_data', $form, $values);
                $updates = $mapped['columns'];
                if (isset($values['profession_id']) && tableExists($pdo,'list_professions')) {
                    $category = trim((string)$values['profession_id']);
                    $catQuery = $pdo->prepare('SELECT profession_id FROM list_professions WHERE name=? OR profession_id=? LIMIT 1');
                    $catQuery->execute([$category, ctype_digit($category) ? (int)$category : 0]);
                    $categoryId = $catQuery->fetchColumn();
                    if ($categoryId) $updates['profession_id'] = (int)$categoryId;
                    else save_member_meta($pdo,$userId,'best_describes',$category);
                }
                if ($updates) {
                    $sets=[]; foreach(array_keys($updates) as $column) $sets[]='`'.$column.'`=?';
                    $pdo->prepare('UPDATE users_data SET '.implode(',',$sets).' WHERE user_id=?')->execute(array_merge(array_values($updates),[$userId]));
                }
                save_member_extra_meta($pdo,$userId,$form,$values);
                return ['ok'=>true,'message'=>'Your contact details have been updated.','errors'=>[]];
            }
            $mapped = map_values_to_columns($pdo, 'users_data', $form, $values);
            $updates = $mapped['columns'];
            if ($form['name'] === 'listing_additional_details_form' && array_key_exists('hours_of_operation',$values)) {
                $updates['rep_matters'] = (string)$values['hours_of_operation'];
            }
            if ($updates) {
                $sets = [];
                foreach (array_keys($updates) as $column) $sets[] = '`'.$column.'`=?';
                $pdo->prepare('UPDATE users_data SET '.implode(',', $sets).' WHERE user_id=?')->execute(array_merge(array_values($updates),[$userId]));
            }
            if ($form['name'] === 'listing_additional_details_form' && !empty($ctx['service_selection_present']) && tableExists($pdo, 'rel_services') && tableExists($pdo, 'list_services')) {
                $professionQuery = $pdo->prepare('SELECT profession_id FROM users_data WHERE user_id=?');
                $professionQuery->execute([$userId]); $professionId = (int)$professionQuery->fetchColumn();
                $ids = array_values(array_unique(array_filter(array_map('intval', (array)($ctx['service_ids'] ?? [])), static function ($id) { return $id > 0; })));
                if ($ids && $professionId > 0) {
                    $marks = implode(',', array_fill(0, count($ids), '?'));
                    $validQuery = $pdo->prepare("SELECT service_id FROM list_services WHERE profession_id=? AND service_id IN ($marks)");
                    $validQuery->execute(array_merge([$professionId], $ids)); $ids = array_map('intval', $validQuery->fetchAll(PDO::FETCH_COLUMN));
                } else { $ids = []; }
                $ownsServicesTransaction = !$pdo->inTransaction();
                if ($ownsServicesTransaction) $pdo->beginTransaction();
                try {
                    $pdo->prepare('DELETE FROM rel_services WHERE user_id=?')->execute([$userId]);
                    $insertService = $pdo->prepare('INSERT INTO rel_services (user_id,service_id,date,avg_price,num_completed,specialty) VALUES (?,?,?,?,?,?)');
                    foreach ($ids as $serviceId) $insertService->execute([$userId,$serviceId,date('YmdHis'),'0','0',0]);
                    if ($ownsServicesTransaction) $pdo->commit();
                } catch (Throwable $e) { if ($ownsServicesTransaction && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
            }
            save_member_extra_meta($pdo,$userId,$form,$values);
            return ['ok'=>true,'message'=>'Your member profile has been updated.','errors'=>[]];
        }

        /* ---------- new member account ---------- */
        if (is_member_signup_form($form)) {
            $emailField = field_name_by_type($form, 'email');
            $email = value_by_type($form, $values, 'email');
            $password = value_by_type($form, $values, 'password');
            $dup = $pdo->prepare('SELECT user_id FROM users_data WHERE email = ? LIMIT 1');
            $dup->execute([$email]);
            if ($dup->fetchColumn()) {
                return ['ok' => false, 'message' => '', 'errors' => [$emailField ?: 'email' => 'An account with this email address already exists. Please log in.']];
            }
            $ownsTransaction = !$pdo->inTransaction();
            if ($ownsTransaction) $pdo->beginTransaction();
            try {
                // Every signup creates the canonical account used by member login.
                $mapped = map_values_to_columns($pdo, 'users_data', $form, $values);
                $row = $mapped['columns'];
                $row['email'] = $email;
                if (empty($row['first_name'])) { $row['first_name'] = ucfirst((string)strstr($email, '@', true)) ?: 'Member'; }
                if (!isset($row['last_name'])) { $row['last_name'] = ''; }
                $row['password']        = !empty($ctx['password_hash']) ? (string)$ctx['password_hash'] : password_hash($password, PASSWORD_BCRYPT);
                $row['active']          = (int)($ctx['signup_status'] ?? $site['member_active']);
                // Plan chosen on membership-plans.php (falls back to the free plan). Payment is not connected.
                $row['subscription_id'] = (int)($ctx['plan_id'] ?? 0) > 0 ? (int)$ctx['plan_id'] : (int)$site['free_plan_id'];
                $row['token']           = md5(uniqid('', true));
                $row['signup_date']     = $now;
                $row['last_login']      = '';
                $id = insert_row($pdo, 'users_data', $row);
                save_member_extra_meta($pdo, $id, $form, $values);
                $pdo->prepare('UPDATE users_data SET filename = ? WHERE user_id = ?')->execute([slugify($row['first_name'] . ' ' . $row['last_name']) . '-' . $id, $id]);

                // A signup destination may be changed in Form Manager. Keep the
                // canonical member row above, and also store the safe submitted
                // fields in the selected destination when it differs from users_data.
                if (strcasecmp($target, 'users_data') !== 0) {
                    $safeValues = $values;
                    foreach ($form['fields'] as $field) {
                        if (($field['type'] ?? '') === 'password') unset($safeValues[$field['name']]);
                    }
                    foreach (array_keys($safeValues) as $key) {
                        if (substr((string)$key, -8) === '_confirm') unset($safeValues[$key]);
                    }
                    if (strcasecmp($target, 'users_meta') === 0) {
                        foreach ($safeValues as $key => $value) {
                            if ($key !== '' && $value !== '') save_member_meta($pdo, $id, (string)$key, (string)$value);
                        }
                    } else {
                        $secondary = map_values_to_columns($pdo, $target, $form, $safeValues);
                        $secondaryRow = $secondary['columns'];
                        if ($secondary['extra']) {
                            $targetColumns = table_columns($pdo, $target);
                            if (isset($targetColumns['notes'])) $secondaryRow[$targetColumns['notes']['name']] = implode("\n", $secondary['extra']);
                        }
                        insert_form_submission($pdo, $target, $secondaryRow, $secondary['unmapped']);
                    }
                }
                if ($ownsTransaction) $pdo->commit();
            } catch (Throwable $e) {
                if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
            session_regenerate_id(true);
            $_SESSION['member_id'] = $id;
            $_SESSION['member_name'] = member_name($row);
            $planText = !empty($ctx['plan_name']) ? ' on the ' . $ctx['plan_name'] . ' plan' : '';
            if(!$pdo->inTransaction())send_member_signup_templates($pdo,$form,$values,$ctx,$id,(string)($ctx['plan_name']??''));
            return ['ok' => true, 'message' => 'Your account has been created' . $planText . '.', 'errors' => [], 'redirect' => membership_redirect_url((string)($ctx['signup_redirect'] ?? '/account/home'))];
        }

        $isContactForm = in_array(strtolower((string)$form['name']), ['contact_form','contact_us','contact_us_form'], true);
        if ($isContactForm) {
            save_contact_inquiry_submission($pdo, $target, $form, $values, $now, $ip, $referrer, $ctx);
            notify_form_email_templates($pdo,$form,$values,$ctx+['workflow'=>'contact']);
            return ['ok' => true, 'message' => 'Thank you! Your message has been sent. We will get back to you soon.', 'errors' => []];
        }

        /* ---------- leads ---------- */
        if ($target === 'leads') {
            $mapped = map_values_to_columns($pdo, 'leads', $form, $values);
            $row = $mapped['columns'];
            if (empty($row['lead_email'])) { $row['lead_email'] = value_by_type($form, $values, 'email'); }
            $row['formname'] = $form['name'];
            $row['date_added'] = $now; $row['DATE'] = $now;
            $row['status'] = 'New'; $row['origin_ip'] = $ip; $row['url_from'] = mb_substr($referrer, 0, 255);
            $row['token'] = md5(uniqid('', true));
            $row['lead_notes'] = implode("\n", $mapped['extra']);
            if (strtolower((string)$form['name']) === 'member_message_form') {
                $row['lead_location'] = (string)($values['city_postcode'] ?? '');
                $row['lead_notes'] = implode("\n", $mapped['extra']);
                unset($mapped['unmapped']['city_postcode']);
                $memberId = (int)($ctx['member_id'] ?? 0);
                $ownsTransaction = !$pdo->inTransaction();
                if ($ownsTransaction) $pdo->beginTransaction();
                try {
                    $leadId = insert_form_submission($pdo, 'leads', $row, $mapped['unmapped']);
                    if ($memberId > 0 && tableExists($pdo, 'lead_matches')) {
                        insert_row($pdo, 'lead_matches', ['lead_id' => $leadId, 'user_id' => $memberId]);
                    }
                    if ($ownsTransaction) $pdo->commit();
                } catch (Throwable $e) {
                    if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                    throw $e;
                }
                notify_form_email_templates($pdo,$form,$values,$ctx+['workflow'=>'contact','lead_id'=>$leadId]);
                return ['ok' => true, 'message' => 'Thank you! Your message has been sent. We will get back to you soon.', 'errors' => []];
            }
            $leadId = insert_form_submission($pdo, 'leads', $row, $mapped['unmapped']);
            notify_form_email_templates($pdo,$form,$values,$ctx+['workflow'=>'lead','lead_id'=>$leadId]);
            return ['ok' => true, 'message' => 'Thank you! Your request has been received.', 'errors' => []];
        }

        /* ---------- Contact Us inquiry + custom metadata ---------- */
        if ($target === 'form_inquiries') {
            save_contact_inquiry($pdo, $form, $values, $now, $ip, $referrer, $ctx);
            notify_form_email_templates($pdo,$form,$values,$ctx+['workflow'=>'contact']);
            return ['ok' => true, 'message' => 'Thank you! Your message has been sent. We will get back to you soon.', 'errors' => []];
        }

        /* ---------- configured destinations for other general forms ---------- */
        if (strcasecmp($target, 'users_meta') === 0) {
            save_contact_inquiry_submission($pdo, $target, $form, $values, $now, $ip, $referrer, $ctx, 'form_submissions');
            notify_form_email_templates($pdo,$form,$values,$ctx);
            return ['ok' => true, 'message' => 'Thank you! Your submission has been received.', 'errors' => []];
        }
        if ($target !== 'website_contacts') {
            $mapped = map_values_to_columns($pdo, $target, $form, $values);
            $row = $mapped['columns'];
            if ($mapped['extra']) {
                $targetColumns = table_columns($pdo, $target);
                if (isset($targetColumns['notes']) && !array_key_exists($targetColumns['notes']['name'], $row)) {
                    $row[$targetColumns['notes']['name']] = implode("\n", $mapped['extra']);
                }
            }
            insert_form_submission($pdo, $target, $row, $mapped['unmapped']);
            notify_form_email_templates($pdo,$form,$values,$ctx);
            return ['ok' => true, 'message' => 'Thank you! Your submission has been received.', 'errors' => []];
        }

        /* ---------- website_contacts (other general forms) ---------- */
        $mapped = map_values_to_columns($pdo, 'website_contacts', $form, $values);
        $row = $mapped['columns'];
        if (empty($row['EMAIL'])) { $row['EMAIL'] = value_by_type($form, $values, 'email'); }
        $row['CONTACT_TYPE'] = $form['title'] !== '' ? $form['title'] : $form['name'];
        $row['HTTPR']   = mb_substr($referrer, 0, 1000);
        $row['PAGE']    = mb_substr($referrer, 0, 255);
        $row['DATE']    = $now;
        $row['IP']      = $ip;
        $row['WEBSITE'] = (string)($_SERVER['HTTP_HOST'] ?? '');
        $row['TOKEN']   = md5(uniqid('', true));
        $row['STATUS']  = 'New';
        $row['USER_ID'] = (int)($ctx['member_id'] ?? 0);   // set when the visitor used "Send Message" on a member
        $row['NOTES']   = implode("\n", $mapped['extra']);
        insert_form_submission($pdo, 'website_contacts', $row, $mapped['unmapped']);
        $isNewsletter = stripos($form['name'], 'newsletter') !== false;
        notify_form_email_templates($pdo,$form,$values,$ctx+['workflow'=>$isNewsletter?'newsletter':'contact']);
        return ['ok' => true, 'message' => $isNewsletter ? 'Thank you for subscribing!' : 'Thank you! Your message has been sent. We will get back to you soon.', 'errors' => []];
    } catch (Throwable $exception) {
        // The real error stays on the server; the visitor sees a neutral message.
        error_log('Form save failed (' . $form['name'] . '): ' . $exception->getMessage());
        return ['ok' => false, 'message' => 'Sorry, we could not save your submission. Please try again later.', 'errors' => []];
    }
}

/** Verify email + password against users_data and start the member session. */
function login_member(PDO $pdo, array $form, array $values, array $ctx = []): array {
    global $site;
    $email = value_by_type($form, $values, 'email');
    $password = value_by_type($form, $values, 'password');

    // Simple brute-force guard: 5 wrong attempts lock the form for 10 minutes (per browser session).
    $fails = $_SESSION['login_fails'] ?? ['count' => 0, 'since' => time()];
    if (time() - $fails['since'] > 600) { $fails = ['count' => 0, 'since' => time()]; }
    if ($fails['count'] >= 5) {
        return ['ok' => false, 'message' => 'Too many failed attempts. Please try again in a few minutes.', 'errors' => []];
    }

    $stmt = $pdo->prepare('SELECT user_id, first_name, last_name, password, active, subscription_id FROM users_data WHERE email = ?');
    $stmt->execute([$email]);
    foreach ($stmt->fetchAll() as $user) {
        $stored = (string)$user['password'];
        // bcrypt hashes are the norm; a 32-character hex string is an old md5 hash.
        $match = password_verify($password, $stored) || (preg_match('/^[a-f0-9]{32}$/i', $stored) && hash_equals(strtolower($stored), md5($password)));
        if (!$match) { continue; }
        if ((int)$user['active'] !== (int)$site['member_active']) {
            return ['ok' => false, 'message' => 'This account is not active yet.', 'errors' => []];
        }
        session_regenerate_id(true);
        unset($_SESSION['login_fails']);
        $_SESSION['member_id'] = (int)$user['user_id'];
        $_SESSION['member_name'] = member_name($user);
        $pdo->prepare('UPDATE users_data SET last_login = ? WHERE user_id = ?')->execute([date('YmdHis'), $user['user_id']]);
        $planSettings=membership_settings_for($pdo,(int)$user['subscription_id']);
        return ['ok' => true, 'message' => 'Welcome back, ' . $_SESSION['member_name'] . '!', 'errors' => [], 'redirect' => membership_redirect_url((string)($planSettings['login_redirect'] ?? '/account/home'))];
    }
    $fails['count']++;
    $_SESSION['login_fails'] = $fails;
    return ['ok' => false, 'message' => 'Incorrect email address or password.', 'errors' => []];
}
