<?php
declare(strict_types=1);

require_once __DIR__ . '/app.php';

function emailProfileSettings(string $profile): ?array
{
    $prefix = match ($profile) {
        'notifications' => 'email_notifications',
        'promotions' => 'email_promotions',
        default => throw new InvalidArgumentException('Unknown email profile.'),
    };

    $host = trim(storeSetting($prefix . '_host'));
    $port = filter_var(storeSetting($prefix . '_port'), FILTER_VALIDATE_INT);
    $encryption = strtolower(trim(storeSetting($prefix . '_encryption')));
    $username = trim(storeSetting($prefix . '_username'));
    $encryptedPassword = storeSetting($prefix . '_password_encrypted');
    $fromAddress = filter_var(storeSetting($prefix . '_from_address'), FILTER_VALIDATE_EMAIL);
    $fromName = trim(storeSetting($prefix . '_from_name'));
    if ($host === '' || strlen($host) > 255 || preg_match('/[\r\n\s]/', $host)
        || $port === false || $port < 1 || $port > 65535
        || !in_array($encryption, ['ssl', 'tls'], true)
        || $username === '' || strlen($username) > 255 || preg_match('/[\r\n]/', $username)
        || $encryptedPassword === '' || $fromAddress === false || $fromName === ''
        || strlen($fromName) > 160 || preg_match('/[\r\n]/', $fromName)) {
        return null;
    }

    try {
        $password = decryptSecret($encryptedPassword);
    } catch (RuntimeException $exception) {
        error_log('Auraliya ' . $profile . ' email configuration could not be decrypted: ' . $exception->getMessage());
        return null;
    }

    $adminRecipient = trim(storeSetting('email_notifications_admin_recipient'));
    if ($adminRecipient === '' && filter_var($username, FILTER_VALIDATE_EMAIL) !== false) {
        $adminRecipient = $username;
    }

    return [
        'host' => $host,
        'port' => (int) $port,
        'encryption' => $encryption,
        'username' => $username,
        'password' => $password,
        'from_address' => (string) $fromAddress,
        'from_name' => $fromName,
        'admin_recipient' => $adminRecipient,
    ];
}

function createConfiguredMailer(string $profile, ?array $settings = null): ?PHPMailer\PHPMailer\PHPMailer
{
    $settings ??= emailProfileSettings($profile);
    if ($settings === null) {
        return null;
    }

    $autoloadPath = __DIR__ . '/../vendor/autoload.php';
    if (!is_file($autoloadPath)) {
        error_log('Auraliya email delivery is unavailable because Composer dependencies are not installed.');
        return null;
    }
    require_once $autoloadPath;

    $mailer = new PHPMailer\PHPMailer\PHPMailer(true);
    $mailer->isSMTP();
    $mailer->Host = $settings['host'];
    $mailer->SMTPAuth = true;
    $mailer->Username = $settings['username'];
    $mailer->Password = $settings['password'];
    $mailer->Port = $settings['port'];
    $mailer->SMTPSecure = $settings['encryption'] === 'ssl'
        ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
        : PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mailer->Timeout = 20;
    $mailer->CharSet = PHPMailer\PHPMailer\PHPMailer::CHARSET_UTF8;
    $mailer->setFrom($settings['from_address'], $settings['from_name']);

    return $mailer;
}

function sendConfiguredEmail(
    string $profile,
    string $recipient,
    string $recipientName,
    string $subject,
    string $htmlBody,
    string $textBody,
    ?array $settings = null
): bool {
    try {
        $mailer = createConfiguredMailer($profile, $settings);
        if ($mailer === null) {
            return false;
        }
        $mailer->addAddress($recipient, $recipientName);
        $mailer->isHTML(true);
        $mailer->Subject = $subject;
        $mailer->Body = $htmlBody;
        $mailer->AltBody = $textBody;
        $mailer->send();
        return true;
    } catch (PHPMailer\PHPMailer\Exception $exception) {
        $safeError = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $exception->getMessage())
            ?? 'Mailer error could not be sanitized.';
        error_log('Auraliya ' . $profile . ' email delivery failed: ' . $safeError);
        return false;
    }
}

function sendAdminNotificationEmail(string $subject, string $htmlBody, string $textBody): bool
{
    $settings = emailProfileSettings('notifications');
    if ($settings === null || filter_var($settings['admin_recipient'], FILTER_VALIDATE_EMAIL) === false) {
        return false;
    }

    return sendConfiguredEmail(
        'notifications',
        $settings['admin_recipient'],
        'Auraliya Luxe',
        $subject,
        $htmlBody,
        $textBody,
        $settings
    );
}
