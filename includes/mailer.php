<?php
// Minimal SMTP sender (SSL, AUTH LOGIN) using the info@ensoar.in mailbox, so mail passes SPF/DKIM.
// Settings come from secrets.php: SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS. Not configured = mail is skipped.
require_once __DIR__ . '/config.php';

$SMTP_ERROR = ''; // last failure reason, shown by the admin "Send test email" button (never contains the password)

// $pass lets the admin Settings box test a new mailbox password before saving it.
// $html (optional) sends a designed HTML version alongside the plain-text $body.
function send_mail(string $to, string $subject, string $body, string $replyTo = '', ?string $pass = null, string $html = ''): bool {
    global $SMTP_ERROR;
    $SMTP_ERROR = '';
    $pass ??= defined('SMTP_PASS') ? SMTP_PASS : '';
    if ($pass === '' || !defined('SMTP_USER')) { $SMTP_ERROR = 'email password is not set'; return false; }
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { $SMTP_ERROR = 'invalid recipient'; return false; }
    // Port 465 (SSL) first; if the host blocks it, fall back to 587 with STARTTLS.
    $startTls = false;
    $fp = @stream_socket_client('ssl://' . SMTP_HOST . ':' . SMTP_PORT, $errno, $errstr, 10);
    if (!$fp) {
        $first = "port " . SMTP_PORT . ": $errstr";
        $fp = @stream_socket_client('tcp://' . SMTP_HOST . ':587', $errno, $errstr, 10);
        if (!$fp) { $SMTP_ERROR = "cannot connect to " . SMTP_HOST . " ($first; port 587: $errstr)"; error_log("SMTP $SMTP_ERROR"); return false; }
        $startTls = true;
    }
    stream_set_timeout($fp, 10);
    $read = function () use ($fp) {
        $out = '';
        while (($line = fgets($fp, 515)) !== false) { $out .= $line; if (($line[3] ?? '') === ' ') break; }
        return $out;
    };
    $cmd = function (string $c, int $want) use ($fp, $read) {
        if ($c !== '') fwrite($fp, $c . "\r\n");
        $r = $read();
        if ((int)substr($r, 0, 3) !== $want) throw new RuntimeException(trim($r));
    };
    // Header values are built only from validated addresses and fixed text; strip newlines anyway.
    $clean = fn($s) => str_replace(["\r", "\n"], '', $s);
    $headers = [
        'From: ' . SITE_NAME . ' <' . SMTP_USER . '>',
        'To: <' . $clean($to) . '>',
        'Subject: =?UTF-8?B?' . base64_encode($clean($subject)) . '?=',
        'Date: ' . date('r'),
        'Message-ID: <' . bin2hex(random_bytes(8)) . '@' . explode('@', SMTP_USER)[1] . '>',
        'MIME-Version: 1.0',
    ];
    if ($html === '') {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: base64';
        $payload = chunk_split(base64_encode($body));
    } else {
        $b = 'b' . bin2hex(random_bytes(12));
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $b . '"';
        $payload = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($body))
                 . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
                 . "--$b--\r\n";
    }
    if (filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $headers[] = 'Reply-To: <' . $clean($replyTo) . '>';
    try {
        $cmd('', 220);
        $cmd('EHLO ' . parse_url(SITE_URL, PHP_URL_HOST), 250);
        if ($startTls) {
            $cmd('STARTTLS', 220);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('STARTTLS failed');
            $cmd('EHLO ' . parse_url(SITE_URL, PHP_URL_HOST), 250);
        }
        $cmd('AUTH LOGIN', 334);
        $cmd(base64_encode(SMTP_USER), 334);
        try { $cmd(base64_encode($pass), 235); }
        catch (RuntimeException $e) { throw new RuntimeException('login refused — check SMTP_PASS (mailbox password) for ' . SMTP_USER . ': ' . $e->getMessage()); }
        $cmd('MAIL FROM:<' . SMTP_USER . '>', 250);
        $cmd('RCPT TO:<' . $clean($to) . '>', 250);
        $cmd('DATA', 354);
        $cmd(implode("\r\n", $headers) . "\r\n\r\n" . $payload . "\r\n.", 250);
        $cmd('QUIT', 221);
        return true;
    } catch (Throwable $e) {
        $SMTP_ERROR = mb_substr($e->getMessage(), 0, 300);
        error_log('SMTP error: ' . $SMTP_ERROR);
        return false;
    } finally {
        fclose($fp);
    }
}

// After a lead is saved: confirm to the sender, and tell the office. Failures never block the form.
function notify_lead(array $d): bool { // true = confirmation email went out
    $partner = $d['kind'] === 'Partner';
    $what = $partner ? 'partner registration' : 'enquiry for ' . $d['loan'];
    $sent = send_mail($d['email'], ($partner ? 'Partner registration received' : 'Your loan enquiry is received') . ' — ' . SITE_NAME,
        "Dear {$d['name']},\n\nThank you for contacting " . SITE_NAME . ". We have received your $what.\n"
        . "Our advisor will call you on {$d['phone']} within one working day.\n\n"
        . "Please note: Ensoar never asks for any upfront fee to sanction a loan.\n\n"
        . "For anything urgent, call or WhatsApp us at " . PHONE . ".\n\nRegards,\nTeam " . SITE_NAME . "\n" . SITE_URL);
    $lines = ["New {$d['kind']} lead", '', "Name: {$d['name']}", "Email: {$d['email']}", "Mobile: {$d['phone']}",
        ($partner ? 'Type' : 'Loan') . ": {$d['loan']}", "City: {$d['city']}"];
    if ($d['amount'] !== '') $lines[] = "Amount: ₹{$d['amount']}";
    if (!$partner && $d['income'] !== '') $lines[] = "Income: {$d['income']}";
    if ($d['message'] !== '') $lines[] = "\n{$d['message']}";
    $lines[] = "\nAll leads: " . SITE_URL . '/admin.php';
    send_mail(EMAIL, "New lead: {$d['name']} ({$d['loan']})", implode("\n", $lines), $d['email']);
    return $sent;
}

/**
 * Welcome email with an employee's portal login: [plain text, HTML]. Used by admin → Employees → Create login.
 * Inline styles and tables only, so it looks right in Gmail, Outlook and phone mail apps.
 */
function employee_login_mail(string $name, string $user, string $pass, string $url): array {
    $first = explode(' ', trim($name))[0] ?: $name;
    $text = "Dear $first,\n\nWelcome to " . SITE_NAME . "! Your employee portal login is ready.\n\n"
          . "Portal: $url\nUsername: $user\nPassword: $pass\n\n"
          . "Please sign in, fill your Personnel Information Form and upload your documents. "
          . "Keep this password private.\n\nFor help, call " . PHONE . " or reply to this email.\n\nRegards,\nHR Team, " . SITE_NAME;
    $e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $row = fn($label, $value, $mono = false) => '<tr><td style="padding:12px 16px;color:#5b6782;font-size:14px;border-bottom:1px solid #e4e9f2;width:120px">' . $label
        . '</td><td style="padding:12px 16px;font-size:15px;font-weight:700;color:#061a3d;border-bottom:1px solid #e4e9f2;' . ($mono ? 'font-family:Consolas,Menlo,monospace;letter-spacing:.5px' : '') . '">' . $e($value) . '</td></tr>';
    $html = '<!DOCTYPE html><html><body style="margin:0;background:#f5f7fb;font-family:Segoe UI,Arial,sans-serif">'
      . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f7fb;padding:28px 12px"><tr><td align="center">'
      . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 8px 30px rgba(11,46,102,.10)">'
      . '<tr><td style="background:#ffffff;padding:24px 28px;border-bottom:4px solid #f5a524"><img src="' . SITE_URL . '/img/logo.png" alt="' . $e(SITE_NAME) . '" height="40" style="display:block;height:40px"></td></tr>'
      . '<tr><td style="background:#0b2e66;padding:26px 28px;color:#fff"><div style="font-size:13px;letter-spacing:2px;text-transform:uppercase;color:#f5a524;font-weight:700">Employee Portal</div>'
      . '<div style="font-size:24px;font-weight:800;margin-top:6px">Welcome aboard, ' . $e($first) . '!</div>'
      . '<div style="font-size:15px;color:#d6e0f3;margin-top:6px">Your login is ready. Use it to fill your personnel form and upload documents.</div></td></tr>'
      . '<tr><td style="padding:26px 28px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e4e9f2;border-radius:12px;border-collapse:separate;overflow:hidden">'
      . $row('Portal', $url) . $row('Username', $user, true) . $row('Password', $pass, true) . '</table>'
      . '<div style="text-align:center;margin:26px 0 8px"><a href="' . $e($url) . '" style="display:inline-block;background:#f5a524;color:#061a3d;text-decoration:none;font-weight:800;font-size:15px;padding:14px 30px;border-radius:999px">Open Employee Portal &rarr;</a></div>'
      . '<p style="font-size:14px;color:#5b6782;line-height:1.6;margin:18px 0 0"><b style="color:#061a3d">Next steps:</b> sign in &rarr; fill the Personnel Information Form &rarr; upload Aadhaar, PAN, photo and other documents &rarr; submit for HR verification.</p>'
      . '<p style="font-size:13px;color:#9a5b00;background:#fff6e5;border-left:3px solid #f5a524;padding:10px 12px;border-radius:6px;margin:18px 0 0">Keep this password private. Your details and documents are encrypted and visible only to Ensoar HR.</p></td></tr>'
      . '<tr><td style="background:#f5f7fb;padding:18px 28px;font-size:12px;color:#8191b3;text-align:center">' . $e(SITE_NAME) . ' &middot; ' . $e(OFFICE_ADDR) . '<br>' . $e(PHONE) . ' &middot; ' . $e(EMAIL) . '</td></tr>'
      . '</table></td></tr></table></body></html>';
    return [$text, $html];
}

/** WhatsApp message with the same login details (for the admin's "Send on WhatsApp" button). */
function employee_login_whatsapp(string $name, string $user, string $pass, string $url): string {
    $first = explode(' ', trim($name))[0] ?: $name;
    return "*Welcome to " . SITE_NAME . "* \u{1F389}\nHi $first, your employee portal login is ready.\n\n"
         . "\u{1F517} Portal: $url\n\u{1F464} Username: $user\n\u{1F511} Password: $pass\n\n"
         . "Please sign in, fill your personnel form and upload your documents. Keep this password private.\n\n- HR Team, " . SITE_NAME;
}

/** wa.me link: to the employee's number when given (10-digit Indian numbers get +91), otherwise WhatsApp asks whom to send to. */
function whatsapp_link(string $mobile, string $text): string {
    $d = preg_replace('/\D/', '', $mobile);
    if (strlen($d) === 10) $d = '91' . $d;
    if (strlen($d) === 11 && $d[0] === '0') $d = '91' . substr($d, 1);
    return 'https://wa.me/' . (strlen($d) >= 11 ? $d : '') . '?text=' . rawurlencode($text);
}
