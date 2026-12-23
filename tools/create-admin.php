<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/database.php';

if ($argc !== 4) {
    fwrite(STDERR, "Usage: php tools/create-admin.php <email> <full-name> <password>\n");
    exit(1);
}

[, $emailInput, $nameInput, $password] = $argv;
$email = filter_var(trim($emailInput), FILTER_VALIDATE_EMAIL);
$name = trim($nameInput);

if ($email === false || strlen($email) > 254 || $name === '' || strlen($name) > 160) {
    fwrite(STDERR, "Enter a valid email address and a name of at most 160 characters.\n");
    exit(1);
}
$passwordCharacters = preg_match_all('/./us', $password);
if ($passwordCharacters === false || $passwordCharacters < 12 || strlen($password) > 72) {
    fwrite(STDERR, "The admin password needs at least 12 characters and can be no more than 72 bytes.\n");
    exit(1);
}

$statement = database()->prepare(
    'INSERT INTO admin_users (full_name, email, password_hash) VALUES (:name, :email, :password_hash)'
);
$statement->execute([
    'name' => $name,
    'email' => $email,
    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
]);

fwrite(STDOUT, "Admin account created for {$email}.\n");
