<?php
function razorpay_settings(): array {
    $path = __DIR__ . '/../../config/razorpay.php';
    $settings = is_file($path) ? require $path : [];
    return is_array($settings) ? $settings : [];
}

function membership_plan_name(int $subscriptionId): string {
    global $site;
    foreach (($site['plans'] ?? []) as $plan) if ((int)($plan['subscription_id'] ?? 0) === $subscriptionId) return (string)($plan['name'] ?? 'Membership');
    return 'Membership';
}

function membership_billing_options(array $plan): array {
    $monthly = (float)($plan['monthly'] ?? 0);
    $yearly = (float)($plan['yearly'] ?? 0);
    $settings = (array)($plan['settings'] ?? []);
    $all = [
        'monthly' => ['label'=>'Monthly', 'amount'=>$monthly],
        'quarterly' => ['label'=>'Quarterly', 'amount'=>((float)($settings['quarterly_amount'] ?? 0) > 0 ? (float)$settings['quarterly_amount'] : $monthly * 3)],
        'semiannually' => ['label'=>'Semi-Annually', 'amount'=>((float)($settings['semiannually_amount'] ?? 0) > 0 ? (float)$settings['semiannually_amount'] : $monthly * 6)],
        'annually' => ['label'=>'Annually', 'amount'=>$yearly],
        'biennially' => ['label'=>'Every two years', 'amount'=>((float)($settings['biennially_amount'] ?? 0) > 0 ? (float)$settings['biennially_amount'] : $yearly * 2)],
        'triennially' => ['label'=>'Every three years', 'amount'=>((float)($settings['triennially_amount'] ?? 0) > 0 ? (float)$settings['triennially_amount'] : $yearly * 3)],
    ];
    $terms = (array)($settings['billing_terms'] ?? array_keys($all));
    $terms = array_values(array_intersect(array_keys($all), array_map('strval', $terms)));
    if (!$terms) $terms = array_keys($all);
    return array_intersect_key($all, array_flip($terms));
}

function membership_is_paid(array $plan): bool {
    return ($plan['settings']['account_type'] ?? (((float)($plan['monthly']??0)>0 || (float)($plan['yearly']??0)>0)?'paid':'free')) === 'paid';
}
function membership_default_cycle(array $plan): string {
    $options=membership_billing_options($plan); $preferred=$plan['settings']['preferred_payment_term']??'annually';
    return isset($options[$preferred]) ? $preferred : (isset($options['annually'])?'annually':(string)array_key_first($options));
}
function membership_signup_setup_fee(array $plan): float {
    return max(0, (float)($plan['settings']['signup_setup_fee'] ?? 20));
}

function ensure_membership_payment_table(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS membership_payment_orders (
      membership_payment_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      razorpay_order_id VARCHAR(64) NOT NULL,
      razorpay_payment_id VARCHAR(64) NULL,
      user_id INT UNSIGNED NULL,
      subscription_id INT UNSIGNED NOT NULL,
      billing_cycle VARCHAR(12) NOT NULL,
      amount INT UNSIGNED NOT NULL,
      currency CHAR(3) NOT NULL,
      status VARCHAR(20) NOT NULL DEFAULT 'created',
      signup_payload LONGTEXT NOT NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      paid_at DATETIME NULL,
      UNIQUE KEY uq_membership_order (razorpay_order_id),
      UNIQUE KEY uq_membership_payment (razorpay_payment_id),
      KEY ix_membership_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function razorpay_api(string $method, string $path, ?array $payload = null): array {
    $settings = razorpay_settings();
    $key = trim((string)($settings['key_id'] ?? ''));
    $secret = trim((string)($settings['key_secret'] ?? ''));
    if ($key === '' || $secret === '') throw new RuntimeException('Razorpay keys are not configured. Add the Test Key ID and Test Key Secret to config/razorpay.php.');
    if (!preg_match('/^rzp_(test|live)_[A-Za-z0-9]+$/', $key)) {
        throw new RuntimeException('The Razorpay Key ID is invalid. Paste the Key ID beginning with rzp_test_ or rzp_live_ into config/razorpay.php.');
    }
    if (preg_match('/\s/', $secret)) throw new RuntimeException('The Razorpay Key Secret contains whitespace. Paste the matching secret exactly as shown by Razorpay.');
    if (!function_exists('curl_init')) throw new RuntimeException('PHP cURL is required for Razorpay. Enable the curl extension in XAMPP PHP.');
    $ch = curl_init('https://api.razorpay.com/v1/' . ltrim($path, '/'));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_USERPWD => $key . ':' . $secret, CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => $payload === null ? null : json_encode($payload, JSON_UNESCAPED_SLASHES),
    ]);
    $response = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $error = curl_error($ch); curl_close($ch);
    if ($response === false) throw new RuntimeException('Could not connect to Razorpay: ' . $error);
    $decoded = json_decode((string)$response, true);
    if (!is_array($decoded)) throw new RuntimeException('Razorpay returned an invalid response.');
    if ($status < 200 || $status >= 300) {
        $description = (string)($decoded['error']['description'] ?? 'Razorpay rejected the request.');
        if ($status === 401 || stripos($description, 'authentication failed') !== false) {
            throw new RuntimeException('Razorpay authentication failed. Copy the Key ID and Key Secret from the same Test or Live mode into config/razorpay.php.');
        }
        throw new RuntimeException($description);
    }
    return $decoded;
}

function start_paid_signup(PDO $pdo, array $form, array $values, array $ctx): array {
    global $site;
    ensure_membership_payment_table($pdo);
    $planKey = (string)($ctx['plan_key'] ?? '');
    $plan = plan_by_key($planKey);
    if (!$plan || !membership_is_paid($plan) || !empty($plan['settings']['signup_disabled'])) throw new RuntimeException('Choose a paid membership plan before checkout.');
    $cycle = (string)($values['billing_cycle'] ?? '');
    $billingOptions = membership_billing_options($plan);
    if (!isset($billingOptions[$cycle])) throw new RuntimeException('Choose a valid billing period.');
    $rupees = (float)$billingOptions[$cycle]['amount'] + membership_signup_setup_fee($plan);
    $amount = (int)round($rupees * 100);
    if ($amount < 100) throw new RuntimeException('The selected plan price is not configured.');
    $email = value_by_type($form, $values, 'email');
    $duplicate = $pdo->prepare('SELECT user_id FROM users_data WHERE email=? LIMIT 1');
    $duplicate->execute([$email]);
    if ($duplicate->fetchColumn()) throw new RuntimeException('An account with this email already exists. Please log in.');

    $settings = razorpay_settings();
    $currency = strtoupper((string)($settings['currency'] ?? 'INR'));
    $receipt = 'mem_' . bin2hex(random_bytes(12));
    $order = razorpay_api('POST', 'orders', [
        'amount' => $amount, 'currency' => $currency, 'receipt' => $receipt,
        'notes' => ['membership_plan' => $planKey, 'billing_cycle' => $cycle],
    ]);
    $password = value_by_type($form, $values, 'password');
    $payload = $values;
    unset($payload['password'], $payload['password_confirm'], $payload['email_confirm']);
    $payload['_password_hash'] = password_hash($password, PASSWORD_BCRYPT);
    $stmt = $pdo->prepare('INSERT INTO membership_payment_orders (razorpay_order_id,subscription_id,billing_cycle,amount,currency,status,signup_payload) VALUES (?,?,?,?,?,?,?)');
    $stmt->execute([$order['id'], (int)$plan['subscription_id'], $cycle, $amount, $currency, 'created', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    return [
        'ok' => true,
        'payment' => [
            'key' => (string)($settings['key_id'] ?? ''), 'order_id' => (string)$order['id'],
            'amount' => $amount, 'currency' => $currency, 'name' => (string)$site['name'],
            'description' => $plan['name'] . ' membership (' . $cycle . ')',
            'prefill' => ['name' => trim((string)($values['first_name'] ?? '') . ' ' . (string)($values['last_name'] ?? '')), 'email' => $email, 'contact' => (string)($values['phone_number'] ?? '')],
        ],
    ];
}

function verify_paid_signup(PDO $pdo, array $post): array {
    global $site;
    ensure_membership_payment_table($pdo);
    $orderId = trim((string)($post['razorpay_order_id'] ?? ''));
    $paymentId = trim((string)($post['razorpay_payment_id'] ?? ''));
    $signature = trim((string)($post['razorpay_signature'] ?? ''));
    if ($orderId === '' || $paymentId === '' || $signature === '') throw new RuntimeException('Razorpay did not return a complete payment confirmation.');
    $q = $pdo->prepare("SELECT * FROM membership_payment_orders WHERE razorpay_order_id=? AND status='created' LIMIT 1");
    $q->execute([$orderId]); $pending = $q->fetch(PDO::FETCH_ASSOC);
    if (!$pending) throw new RuntimeException('This payment order is expired or has already been used.');
    $settings = razorpay_settings();
    $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, (string)($settings['key_secret'] ?? ''));
    if (!hash_equals($expected, $signature)) throw new RuntimeException('Razorpay payment signature could not be verified.');

    // Confirm the payment belongs to this order and the amount is the one the server charged.
    $payment = razorpay_api('GET', 'payments/' . rawurlencode($paymentId));
    if (($payment['order_id'] ?? '') !== $orderId || (int)($payment['amount'] ?? 0) !== (int)$pending['amount']
        || strtoupper((string)($payment['currency'] ?? '')) !== strtoupper((string)$pending['currency'])) {
        throw new RuntimeException('Razorpay payment details do not match this membership order.');
    }
    if (($payment['status'] ?? '') !== 'captured') throw new RuntimeException('Payment is not captured yet. Enable automatic capture in your Razorpay Dashboard, then retry.');

    $payload = json_decode((string)$pending['signup_payload'], true);
    if (!is_array($payload) || empty($payload['_password_hash'])) throw new RuntimeException('The pending signup data is invalid. Contact the site administrator.');
    $passwordHash = (string)$payload['_password_hash']; unset($payload['_password_hash']);
    $form = get_form($pdo, 'checkout_paid_form');
    if (!$form) throw new RuntimeException('The paid membership form is unavailable.');
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare("UPDATE membership_payment_orders SET status='processing',razorpay_payment_id=? WHERE membership_payment_id=? AND status='created'");
        $q->execute([$paymentId, (int)$pending['membership_payment_id']]);
        if ($q->rowCount() !== 1) throw new RuntimeException('This payment was already processed.');
        $result = save_submission($pdo, $form, $payload, [
            'plan_id' => (int)$pending['subscription_id'], 'plan_name' => membership_plan_name((int)$pending['subscription_id']),
            'signup_status'=>(int)(membership_settings_for($pdo,(int)$pending['subscription_id'])['signup_status']??2),
            'signup_redirect'=>(string)(membership_settings_for($pdo,(int)$pending['subscription_id'])['signup_redirect']??'/account/home'),
            'password_hash' => $passwordHash, 'billing_cycle' => (string)$pending['billing_cycle'],
        ]);
        if (empty($result['ok'])) throw new RuntimeException((string)($result['message'] ?: 'Could not create the member account after payment.'));
        $userId = (int)($_SESSION['member_id'] ?? 0);
        $pdo->prepare("UPDATE membership_payment_orders SET status='paid',user_id=?,paid_at=NOW() WHERE membership_payment_id=?")
            ->execute([$userId, (int)$pending['membership_payment_id']]);
        $pdo->commit();
        if($userId>0){
            $planName=membership_plan_name((int)$pending['subscription_id']);
            send_member_signup_templates($pdo,$form,$payload,['plan_id'=>(int)$pending['subscription_id']],$userId,$planName);
            $receiptEmail=trim((string)($payload['email']??''));
            if(filter_var($receiptEmail,FILTER_VALIDATE_EMAIL))send_email_template($pdo,'payment-receipt',$receiptEmail,[
                'first_name'=>(string)($payload['first_name']??''),'last_name'=>(string)($payload['last_name']??''),
                'full_name'=>trim((string)($payload['first_name']??'').' '.(string)($payload['last_name']??'')),
                'email'=>$receiptEmail,'member_id'=>$userId,'plan_name'=>$planName,
                'amount'=>number_format(((int)$pending['amount'])/100,2,'.','').' '.(string)$pending['currency'],
                'transaction_id'=>$paymentId,'billing_cycle'=>(string)$pending['billing_cycle'],
            ]);
        }
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
