<?php
function recaptcha_settings(): array {
    $path = __DIR__ . '/../../config/recaptcha.php';
    $settings = is_file($path) ? require $path : [];
    if (!is_array($settings)) $settings = [];
    // The key visible in the user's Google console is a v3 key. Keep v3 as the
    // default for existing config files that predate the explicit version value.
    $settings['version'] = strtolower((string)($settings['version'] ?? 'v3')) === 'v2' ? 'v2' : 'v3';
    $settings['minimum_score'] = max(0.0, min(1.0, (float)($settings['minimum_score'] ?? 0.5)));
    return $settings;
}

function verify_recaptcha_token(string $token, string $remoteIp = ''): bool {
    $settings = recaptcha_settings();
    $secret = trim((string)($settings['secret_key'] ?? ''));
    if ($secret === '' || $token === '' || !function_exists('curl_init')) return false;
    $post = ['secret' => $secret, 'response' => $token];
    if ($remoteIp !== '') $post['remoteip'] = $remoteIp;
    $curl = curl_init('https://www.google.com/recaptcha/api/siteverify');
    curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post), CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2]);
    $response = curl_exec($curl); $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE); curl_close($curl);
    if ($response === false || $status !== 200) return false;
    $decoded = json_decode((string)$response, true);
    if (!is_array($decoded) || empty($decoded['success'])) return false;
    if (($settings['version'] ?? 'v3') === 'v3') {
        $requestHost = strtolower((string)parse_url('http://' . (string)($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
        $tokenHost = strtolower((string)($decoded['hostname'] ?? ''));
        return $requestHost !== '' && hash_equals($requestHost, $tokenHost)
            && ($decoded['action'] ?? '') === 'public_form_submit'
            && (float)($decoded['score'] ?? 0) >= (float)$settings['minimum_score'];
    }
    return true;
}
