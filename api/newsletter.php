<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    jsonResponse(405, ['message' => 'This request method is not supported.']);
}

verifyRequest();
$data = requestData();
$emailValue = $data['email'] ?? null;
$email = is_string($emailValue) ? filter_var(trim($emailValue), FILTER_VALIDATE_EMAIL) : false;
if ($email === false || strlen($email) > 254) {
    jsonResponse(422, ['message' => 'Please enter a valid email address.']);
}

try {
    $driver = database()->getAttribute(PDO::ATTR_DRIVER_NAME);
    $unsubscribeToken = bin2hex(random_bytes(32));
    $sql = $driver === 'sqlite'
        ? 'INSERT INTO newsletter_subscribers (email, unsubscribe_token) VALUES (:email, :unsubscribe_token)
           ON CONFLICT(email) DO UPDATE SET subscribed_at = CURRENT_TIMESTAMP'
        : 'INSERT INTO newsletter_subscribers (email, unsubscribe_token) VALUES (:email, :unsubscribe_token)
           ON DUPLICATE KEY UPDATE subscribed_at = CURRENT_TIMESTAMP';
    $statement = database()->prepare($sql);
    $statement->execute(['email' => $email, 'unsubscribe_token' => $unsubscribeToken]);
    jsonResponse(200, ['message' => 'You’re on the list. Keep an eye on your inbox!']);
} catch (PDOException $exception) {
    error_log('Auraliya newsletter subscription failed: ' . $exception->getMessage());
    jsonResponse(503, ['message' => 'We couldn’t save your subscription just now. Please try again soon.']);
}
