<?php
/** Send a plain-text email through Gmail SMTP using STARTTLS and an App Password. */
function mjd_smtp_read($socket, array $expected): string {
    $response = '';
    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        if (strlen($line) < 4 || $line[3] !== '-') break;
    }
    if ($response === '' || !in_array((int)substr($response, 0, 3), $expected, true)) {
        throw new RuntimeException('Gmail SMTP returned an unexpected response: ' . trim($response));
    }
    return $response;
}

function mjd_smtp_command($socket, string $command, array $expected): string {
    if (fwrite($socket, $command . "\r\n") === false) throw new RuntimeException('Could not write to Gmail SMTP.');
    return mjd_smtp_read($socket, $expected);
}

function send_site_email(string $recipient, string $subject, string $body): bool {
    $settingsFile = __DIR__ . '/../../config/mail.php';
    if (!is_file($settingsFile)) return false;
    $settings = require $settingsFile;
    if (!is_array($settings)) return false;
    $host = trim((string)($settings['host'] ?? 'smtp.gmail.com'));
    $port = (int)($settings['port'] ?? 587);
    $username = trim((string)($settings['username'] ?? ''));
    $password = preg_replace('/\s+/', '', (string)($settings['app_password'] ?? ''));
    $fromName = trim((string)($settings['from_name'] ?? 'MyJustDial'));
    if (!filter_var($recipient, FILTER_VALIDATE_EMAIL) || !filter_var($username, FILTER_VALIDATE_EMAIL)
        || $password === '' || $host === '' || $port < 1 || $port > 65535) return false;

    $context = stream_context_create(['ssl' => [
        'verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host,
        'SNI_enabled' => true, 'allow_self_signed' => false,
    ]]);
    $socket = @stream_socket_client('tcp://' . $host . ':' . $port, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) {
        error_log('Gmail SMTP connection failed: ' . $errstr . ' (' . $errno . ').');
        return false;
    }
    stream_set_timeout($socket, 20);
    try {
        mjd_smtp_read($socket, [220]);
        mjd_smtp_command($socket, 'EHLO localhost', [250]);
        mjd_smtp_command($socket, 'STARTTLS', [220]);
        if (stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
            throw new RuntimeException('Could not establish verified TLS with Gmail.');
        }
        mjd_smtp_command($socket, 'EHLO localhost', [250]);
        mjd_smtp_command($socket, 'AUTH LOGIN', [334]);
        mjd_smtp_command($socket, base64_encode($username), [334]);
        mjd_smtp_command($socket, base64_encode($password), [235]);
        mjd_smtp_command($socket, 'MAIL FROM:<' . $username . '>', [250]);
        mjd_smtp_command($socket, 'RCPT TO:<' . $recipient . '>', [250, 251]);
        mjd_smtp_command($socket, 'DATA', [354]);

        $domain = substr(strrchr($username, '@'), 1) ?: 'gmail.com';
        $encodedName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $headers = [
            'From: ' . $encodedName . ' <' . $username . '>',
            'To: <' . $recipient . '>',
            'Subject: ' . $encodedSubject,
            'Date: ' . date(DATE_RFC2822),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        $message = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n");
        if (fwrite($socket, $message . ".\r\n") === false) throw new RuntimeException('Could not send the email body.');
        mjd_smtp_read($socket, [250]);
        mjd_smtp_command($socket, 'QUIT', [221]);
        fclose($socket);
        return true;
    } catch (Throwable $error) {
        error_log('Gmail SMTP delivery failed: ' . $error->getMessage());
        fclose($socket);
        return false;
    }
}
