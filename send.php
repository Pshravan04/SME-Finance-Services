<?php
/**
 * Lead form handler for the SME Finance Services NSIC SPRS landing page.
 *
 * Receives POST data from the three on-page consultation forms, validates it,
 * optionally forwards it to a webhook, and emails the lead to the team.
 *
 * SMTP credentials and recipients live in lead-config.php, which is ignored by
 * Git. Copy lead-config.example.php to lead-config.php on the server and fill
 * it in, or set the SMTP_* / LEAD_* environment variables.
 */

ob_start();
ini_set('display_errors', '0');
error_reporting(0);
date_default_timezone_set('Asia/Kolkata');

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$isJson = (stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false)
    || (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest');

/**
 * Send a response in the format the caller expects.
 */
function respond($ok, $message = '', $code = 200)
{
    global $isJson;

    if ($ok) {
        if ($isJson) {
            http_response_code($code);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true]);
        } else {
            header('Location: thankyou.html', true, 303);
        }
        exit;
    }

    http_response_code($code);
    if ($isJson) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $message]);
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo $message;
    }
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    if ($isJson) {
        respond(false, 'Method not allowed.', 405);
    }
    header('Location: index.html', true, 303);
    exit;
}

/**
 * Read, trim and strip a posted string field.
 */
function post_field($key)
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }
    $value = strip_tags($value);
    $value = preg_replace('/\s+/', ' ', $value);
    return trim($value);
}

/**
 * Truncate a string safely, with or without mbstring.
 */
function limit_text($value, $max)
{
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max, 'UTF-8');
    }
    return substr($value, 0, $max);
}

/**
 * Escape a value for the HTML email body.
 */
function esc_html($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$name         = limit_text(post_field('name'), 100);
$email        = limit_text(post_field('email'), 100);
$phone        = limit_text(post_field('phone') ?: post_field('mobile'), 25);
$countryCode  = limit_text(post_field('country_code'), 8) ?: '+91';
$businessType = limit_text(post_field('businessType') ?: post_field('business_type'), 80);
$state        = limit_text(post_field('state'), 80);
$formSource   = limit_text(post_field('form_source'), 80);
$timeToCall   = limit_text(post_field('time_to_call'), 80);
$message      = limit_text(post_field('message'), 2000);

if (!preg_match('/^\+\d{1,4}$/', $countryCode)) {
    $countryCode = '+91';
}

$businessType = $businessType !== '' ? $businessType : 'Not specified';
$state        = $state !== '' ? $state : 'Not specified';
$formSource   = $formSource !== '' ? $formSource : 'Website form';
$timeToCall   = $timeToCall !== '' ? $timeToCall : 'Not specified';
$message      = $message !== '' ? $message : 'None';

if (!preg_match('/^[\p{L}\s.\-\']{2,100}$/u', $name)) {
    respond(false, 'Please enter a valid full name.', 400);
}

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(false, 'Please enter a valid email address.', 400);
}

$phoneDigits = preg_replace('/\D/', '', $phone);
if (strlen($phoneDigits) < 7 || strlen($phoneDigits) > 15) {
    respond(false, 'Please enter a valid phone number.', 400);
}
$fullPhone = $countryCode . ' ' . $phoneDigits;

// Quietly discard obvious spam without telling the bot.
$spamPatterns = [
    '/https?:\/\//i',
    '/yandex\./i',
    '/t\.me\//i',
    '/bit\.ly\//i',
    '/wa\.me\//i',
    '/poll\//i',
    '/sex/i',
    '/dating/i',
    '/casino/i',
    '/loan.*whatsapp/i',
];
foreach ($spamPatterns as $pattern) {
    if (preg_match($pattern, $name) || preg_match($pattern, $email)) {
        respond(true);
    }
}

// ---------------------------------------------------------------- configuration
$config = [];
$configPath = __DIR__ . '/lead-config.php';
if (is_file($configPath)) {
    $loaded = require $configPath;
    if (is_array($loaded)) {
        $config = $loaded;
    }
}

$env = static function ($key) {
    $value = getenv($key);
    return is_string($value) ? trim($value) : '';
};

$configValue = static function ($key, $default = '') use ($config) {
    if (isset($config[$key]) && (is_string($config[$key]) || is_int($config[$key]) || is_float($config[$key]))) {
        $value = trim((string) $config[$key]);
        if ($value !== '') {
            return $value;
        }
    }
    return $default;
};

$smtpHost   = $env('SMTP_HOST') ?: $configValue('smtp_host', 'smtp.gmail.com');
$smtpPort   = (int) ($env('SMTP_PORT') ?: $configValue('smtp_port', '587'));
$smtpUser   = $env('SMTP_USER') ?: $configValue('smtp_user');
$smtpPass   = $env('SMTP_PASS') ?: $configValue('smtp_pass');
$smtpSecure = strtolower($env('SMTP_SECURE') ?: $configValue('smtp_secure', $smtpPort === 465 ? 'smtps' : 'starttls'));

$fromEmail = $env('LEAD_FROM_EMAIL') ?: $configValue('from_email', $smtpUser);
$fromName  = $env('LEAD_FROM_NAME') ?: $configValue('from_name', 'SME Finance Services Website');

$recipients = $config['recipients'] ?? [];
$envRecipients = $env('LEAD_RECIPIENTS');
if ($envRecipients !== '') {
    $recipients = explode(',', $envRecipients);
}
if (is_string($recipients)) {
    $recipients = explode(',', $recipients);
}
if (!is_array($recipients)) {
    $recipients = [];
}
$recipients = array_values(array_filter(array_map('trim', $recipients), static function ($address) {
    return filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
}));
if (!$recipients) {
    $recipients = [
        'smefinance.manish@gmail.com',
        'tgmshravan@gmail.com',
        'thegrowthmonks@gmail.com',
    ];
}

if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $host = preg_replace('/^www\./i', '', $host);
    $host = preg_replace('/:\d+$/', '', $host);
    $fromEmail = 'no-reply@' . ($host !== '' ? $host : 'localhost');
}

$webhookUrl = $env('LEAD_WEBHOOK_URL') ?: $configValue('webhook_url');

// --------------------------------------------------------------------- webhook
$webhookOk = false;
if ($webhookUrl !== '' && function_exists('curl_init')) {
    $payload = json_encode([
        'name'         => $name,
        'email'        => $email,
        'phone'        => "'" . $fullPhone,
        'business_type' => $businessType,
        'state'        => $state,
        'source'       => 'SME Finance Services - NSIC SPRS Website',
        'form'         => $formSource,
        'time_to_call' => $timeToCall,
        'message'      => $message,
        'project'      => 'SME Finance Services - NSIC SPRS',
        'submitted_at' => date('Y-m-d H:i:s'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $ch = curl_init($webhookUrl);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
    curl_setopt($ch, CURLOPT_TIMEOUT, 12);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    $webhookResponse = curl_exec($ch);
    $webhookStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $webhookError = curl_error($ch);
    curl_close($ch);

    $webhookOk = $webhookResponse !== false && $webhookStatus >= 200 && $webhookStatus < 300;

    // Apps Script and similar endpoints still return HTTP 200 when the script
    // itself fails, so look for an explicit {"ok":false} in the response body.
    if ($webhookOk && is_string($webhookResponse) && $webhookResponse !== '') {
        $decoded = json_decode($webhookResponse, true);
        if (is_array($decoded) && array_key_exists('ok', $decoded) && $decoded['ok'] === false) {
            $webhookOk = false;
            $webhookError = 'Webhook rejected the lead: ' . ($decoded['error'] ?? 'unknown error');
        }
    }

    if (!$webhookOk) {
        error_log('Lead webhook failed: ' . ($webhookError !== '' ? $webhookError : 'HTTP ' . $webhookStatus));
    }
}

// ----------------------------------------------------------------------- email
$submittedAt = date('Y-m-d H:i:s');
$subject = 'New NSIC Lead - ' . $name . ' (' . $state . ')';

$rows = [
    'Name'             => $name,
    'Email'            => $email,
    'Phone'            => $fullPhone,
    'Business Type'    => $businessType,
    'State'            => $state,
    'Best Time To Call' => $timeToCall,
    'Message'          => $message,
    'Form'             => $formSource,
    'Source'           => 'SME Finance Services - NSIC SPRS Landing Page',
    'Submitted At'     => $submittedAt,
];

$body = '<h2 style="font-family:Arial,sans-serif;color:#132229">New NSIC SPRS Enquiry</h2>';
$body .= '<table cellpadding="6" cellspacing="0" border="0" style="border-collapse:collapse;font-family:Arial,sans-serif;font-size:14px;color:#132229">';
foreach ($rows as $label => $value) {
    $body .= '<tr>'
        . '<td style="vertical-align:top;font-weight:bold;border-bottom:1px solid #e5e7eb;padding:6px 12px 6px 0">' . esc_html($label) . '</td>'
        . '<td style="border-bottom:1px solid #e5e7eb">' . nl2br(esc_html($value)) . '</td>'
        . '</tr>';
}
$body .= '</table>';
$body .= '<p style="font-family:Arial,sans-serif;font-size:12px;color:#64748b">'
    . 'This enquiry was submitted through the SME Finance Services website. '
    . 'SME Finance Services is an independent private consultancy, not NSIC or a government body. '
    . 'NSIC approval and timelines are decided solely by NSIC.'
    . '</p>';

$altBody = "New NSIC SPRS Enquiry\n\n";
foreach ($rows as $label => $value) {
    $altBody .= $label . ': ' . $value . "\n";
}

$hasPhpMailer = is_file(__DIR__ . '/PHPMailer/src/Exception.php')
    && is_file(__DIR__ . '/PHPMailer/src/PHPMailer.php')
    && is_file(__DIR__ . '/PHPMailer/src/SMTP.php');

if ($hasPhpMailer) {
    require_once __DIR__ . '/PHPMailer/src/Exception.php';
    require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
    require_once __DIR__ . '/PHPMailer/src/SMTP.php';
}

$emailSent = false;
$mailError = '';

if ($hasPhpMailer && $smtpUser !== '' && $smtpPass !== '') {
    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $smtpHost;
        $mail->SMTPAuth = true;
        $mail->Username = $smtpUser;
        $mail->Password = $smtpPass;
        $mail->SMTPSecure = $smtpSecure === 'smtps' || $smtpSecure === 'ssl'
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = $smtpPort > 0 ? $smtpPort : 587;
        $mail->Timeout = 15;
        $mail->CharSet = 'UTF-8';

        $mail->setFrom($fromEmail, $fromName);
        foreach ($recipients as $recipient) {
            $mail->addAddress($recipient);
        }
        $mail->addReplyTo($email, $name);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $body;
        $mail->AltBody = $altBody;
        $mail->send();
        $emailSent = true;
    } catch (Exception $e) {
        $mailError = $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage();
        error_log('Lead form PHPMailer error: ' . $mailError);
    }
}

if (!$emailSent) {
    $to = implode(', ', $recipients);
    $headers = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= 'From: ' . $fromName . ' <' . $fromEmail . ">\r\n";
    $headers .= 'Reply-To: ' . $email . "\r\n";

    $emailSent = @mail($to, $subject, $body, $headers);
    if (!$emailSent) {
        error_log('Lead form mail() fallback failed' . ($mailError !== '' ? ': ' . $mailError : ''));
    }
}

if ($emailSent || $webhookOk) {
    respond(true);
}

respond(false, 'We could not send your request right now. Please call or WhatsApp us.', 502);
