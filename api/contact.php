<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/app.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    jsonResponse(405, ['message' => 'This request method is not supported.']);
}

verifyRequest();
$data = requestData();
$name = trim(is_string($data['name'] ?? null) ? $data['name'] : '');
$email = filter_var(trim(is_string($data['email'] ?? null) ? $data['email'] : ''), FILTER_VALIDATE_EMAIL);
$subject = trim(is_string($data['subject'] ?? null) ? $data['subject'] : '');
$message = trim(is_string($data['message'] ?? null) ? $data['message'] : '');
$customer = customerRecord();

if ($name === '' || strlen($name) > 160 || $email === false || strlen($email) > 254
    || $subject === '' || strlen($subject) > 160 || $message === '' || strlen($message) > 5000) {
    jsonResponse(422, ['message' => 'Please complete each field with valid details.']);
}

try {
    $statement = database()->prepare(
        'INSERT INTO customer_messages (customer_id, name, email, subject, message)
         VALUES (:customer_id, :name, :email, :subject, :message)'
    );
    $statement->execute([
        'customer_id' => $customer['id'] ?? null,
        'name' => $name,
        'email' => $email,
        'subject' => $subject,
        'message' => $message,
    ]);
    jsonResponse(201, ['message' => 'Thank you for your note. Our team will be in touch soon.']);
} catch (PDOException $exception) {
    error_log('Auraliya contact form submission failed: ' . $exception->getMessage());
    jsonResponse(503, ['message' => 'We could not send your note just now. Please try again soon.']);
}
