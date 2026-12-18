<?php
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);

$name    = trim($input['name']    ?? '');
$email   = trim($input['email']   ?? '');
$message = trim($input['message'] ?? '');
$ref     = preg_replace('/[^A-Za-z0-9_-]/', '', $input['ref'] ?? '');

if (!$name || !$email || !$message) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing required fields']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid email address']);
    exit;
}

// The Resend API key is never stored in this file. It is read from, in order:
//   1. The RESEND_API_KEY environment variable (e.g. set in the hosting control panel)
//   2. A config file one level ABOVE the web root (not publicly reachable), which
//      must contain:  <?php return 're_xxxxxxxx';
$RESEND_API_KEY = getenv('RESEND_API_KEY') ?: '';
if ($RESEND_API_KEY === '') {
    $config_path = dirname(__DIR__) . '/resend-config.php';
    if (is_readable($config_path)) {
        $RESEND_API_KEY = trim((string) (include $config_path));
    }
}

if ($RESEND_API_KEY === '') {
    error_log('send.php: Resend API key not configured (set RESEND_API_KEY or create ' . dirname(__DIR__) . '/resend-config.php)');
    http_response_code(500);
    echo json_encode(['error' => 'Failed to send email']);
    exit;
}

$subject = 'Jade Vault Contact Form';
if ($ref !== '') {
    $subject .= ' [Ref: ' . strtoupper($ref) . ']';
}

$html_body =
    '<p><strong>Name:</strong> '    . htmlspecialchars($name,    ENT_QUOTES, 'UTF-8') . '</p>' .
    '<p><strong>Email:</strong> '   . htmlspecialchars($email,   ENT_QUOTES, 'UTF-8') . '</p>' .
    '<p><strong>Message:</strong><br>' . nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8')) . '</p>';

$payload = json_encode([
    'from'     => 'Jade Vault Website <noreply@jadevault.com>',
    'to'       => ['info@jadevault.com'],
    'reply_to' => $email,
    'subject'  => $subject,
    'html'     => $html_body,
]);

$ch = curl_init('https://api.resend.com/emails');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $RESEND_API_KEY,
    'Content-Type: application/json',
]);

$response   = curl_exec($ch);
$http_code  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($http_code >= 200 && $http_code < 300) {
    echo json_encode(['success' => true]);
} else {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to send email']);
}
