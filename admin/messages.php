<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-layout.php';
require_once __DIR__ . '/../includes/media.php';
$admin = requireAdmin();

$allowedStatuses = ['new', 'read', 'replied'];
$filter = inputString($_GET, 'status');
if (!in_array($filter, $allowedStatuses, true)) {
    $filter = '';
}
$pdo = database();
$subscriberRecipients = 'SELECT email, unsubscribe_token, subscribed_at AS activity_at FROM newsletter_subscribers';
$customerRecipients = 'SELECT DISTINCT n.email, n.unsubscribe_token, n.subscribed_at AS activity_at
                       FROM newsletter_subscribers n
                       INNER JOIN customers c ON LOWER(c.email) = LOWER(n.email)
                       WHERE c.is_active = 1';
$recipientQueries = [
    'customers' => 'SELECT email, unsubscribe_token FROM (' . $customerRecipients . ') AS customer_opt_ins ORDER BY activity_at DESC',
    'newsletter' => 'SELECT email, unsubscribe_token FROM newsletter_subscribers ORDER BY subscribed_at DESC',
    'both' => 'SELECT email, unsubscribe_token, activity_at
               FROM (' . $subscriberRecipients . ' UNION ALL ' . $customerRecipients . ') AS opted_in_contacts
               ORDER BY activity_at DESC',
];
$recipientCounts = [
    'customers' => (int) $pdo->query(
        'SELECT COUNT(DISTINCT LOWER(n.email))
         FROM newsletter_subscribers n
         INNER JOIN customers c ON LOWER(c.email) = LOWER(n.email)
         WHERE c.is_active = 1'
    )->fetchColumn(),
    'newsletter' => (int) $pdo->query('SELECT COUNT(DISTINCT LOWER(email)) FROM newsletter_subscribers')->fetchColumn(),
];
$recipientCounts['both'] = $recipientCounts['newsletter'];
$loadRecipients = static function (string $audience) use ($pdo, $recipientQueries): array {
    if (!isset($recipientQueries[$audience])) {
        return [];
    }
    $recipients = [];
    foreach ($pdo->query($recipientQueries[$audience])->fetchAll() as $recipient) {
        $key = strtolower((string) $recipient['email']);
        if (!isset($recipients[$key])) {
            $recipients[$key] = $recipient;
        }
    }
    return array_values($recipients);
};
$errors = [];
$campaignValues = [
    'audience' => 'newsletter',
    'subject' => '',
    'body' => '',
    'footer' => "Auraliya Luxe\n" . storeSetting('contact_address', 'Colombo, Sri Lanka')
        . "\n" . storeSetting('contact_email', 'hello@auraliya.example'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = inputString($_POST, 'action');
    if ($action === 'send_promotion') {
        $campaignValues = [
            'audience' => inputString($_POST, 'audience'),
            'subject' => trim(inputString($_POST, 'subject')),
            'body' => trim(inputString($_POST, 'body')),
            'footer' => trim(inputString($_POST, 'footer')),
        ];
        $audience = $campaignValues['audience'];
        $subject = $campaignValues['subject'];
        $body = $campaignValues['body'];
        $footer = $campaignValues['footer'];

        if (!isset($recipientQueries[$audience])) {
            $errors[] = 'Choose a valid promotional email audience.';
        }
        if ($subject === '' || strlen($subject) > 160 || preg_match('/[\r\n]/', $subject)) {
            $errors[] = 'Enter an email subject of up to 160 characters on one line.';
        }
        if ($body === '' || strlen($body) > 10000) {
            $errors[] = 'Enter a message body of up to 10,000 characters.';
        }
        if ($footer === '' || strlen($footer) > 3000) {
            $errors[] = 'Enter an email footer of up to 3,000 characters.';
        }
        if (inputString($_POST, 'confirm_campaign') !== '1') {
            $errors[] = 'Confirm that you reviewed the recipients before sending.';
        }

        $attachments = [];
        try {
            $attachments = uploadedImageFiles('images', true);
        } catch (RuntimeException $exception) {
            $errors[] = $exception->getMessage();
        }
        if (count($attachments) > 5) {
            $errors[] = 'Attach no more than five images to one promotion.';
        }
        $attachmentBytes = 0;
        foreach ($attachments as $attachment) {
            $size = filesize($attachment['tmp_name']);
            if (!is_int($size)) {
                $errors[] = 'An attached image could not be read. Please choose it again.';
                break;
            }
            $attachmentBytes += $size;
        }
        if ($attachmentBytes > 15 * 1024 * 1024) {
            $errors[] = 'The combined image attachments must be no larger than 15 MB.';
        }

        $recipients = isset($recipientQueries[$audience]) ? $loadRecipients($audience) : [];
        if ($recipients === []) {
            $errors[] = 'There are no eligible opted-in recipients in that audience.';
        }

        $mailHost = trim((string) (getenv('MAIL_HOST') ?: ''));
        $mailPort = filter_var(getenv('MAIL_PORT') ?: '587', FILTER_VALIDATE_INT);
        $mailUsername = (string) (getenv('MAIL_USERNAME') ?: '');
        $mailPassword = (string) (getenv('MAIL_PASSWORD') ?: '');
        $mailEncryption = strtolower(trim((string) (getenv('MAIL_ENCRYPTION') ?: 'tls')));
        $fromAddress = filter_var(getenv('MAIL_FROM_ADDRESS') ?: '', FILTER_VALIDATE_EMAIL);
        $fromName = trim((string) (getenv('MAIL_FROM_NAME') ?: 'Auraliya Luxe'));
        $baseUrl = rtrim(trim((string) (getenv('APP_BASE_URL') ?: '')), '/');
        $baseUrlParts = $baseUrl !== '' ? parse_url($baseUrl) : false;
        $baseScheme = is_array($baseUrlParts) && isset($baseUrlParts['scheme'])
            ? strtolower($baseUrlParts['scheme'])
            : '';
        if ($mailHost === '' || preg_match('/[\r\n]/', $mailHost) || $mailPort === false || $mailPort < 1 || $mailPort > 65535
            || $mailUsername === '' || $mailPassword === '' || $fromAddress === false || $fromName === ''
            || strlen($fromName) > 160 || preg_match('/[\r\n]/', $fromName)
            || !in_array($mailEncryption, ['tls', 'ssl'], true)) {
            $errors[] = 'Configure MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_ENCRYPTION, MAIL_FROM_ADDRESS, and MAIL_FROM_NAME before sending.';
        }
        $localHosts = ['localhost', '127.0.0.1', '::1'];
        if (!is_array($baseUrlParts) || !isset($baseUrlParts['scheme'], $baseUrlParts['host'])
            || !in_array($baseScheme, ['http', 'https'], true)
            || ($baseScheme !== 'https' && !in_array(strtolower($baseUrlParts['host']), $localHosts, true))
            || isset($baseUrlParts['query']) || isset($baseUrlParts['fragment']) || isset($baseUrlParts['user'])) {
            $errors[] = 'Set APP_BASE_URL to the public HTTPS site URL (HTTP is allowed only for localhost) so unsubscribe links work.';
        }
        $autoloadPath = __DIR__ . '/../vendor/autoload.php';
        if (!is_file($autoloadPath)) {
            $errors[] = 'Install the PHP dependencies with Composer before sending promotional email.';
        }

        if ($errors === []) {
            require_once $autoloadPath;
            $sentCount = 0;
            $failedCount = 0;
            $skippedCount = 0;
            $stillSubscribed = $pdo->prepare(
                'SELECT 1 FROM newsletter_subscribers WHERE email = :email AND unsubscribe_token = :token'
            );
            $unsubscribeBaseUrl = $baseUrl . '/newsletter-unsubscribe.php?token=';
            foreach ($recipients as $recipient) {
                $stillSubscribed->execute([
                    'email' => $recipient['email'],
                    'token' => $recipient['unsubscribe_token'],
                ]);
                if ($stillSubscribed->fetchColumn() === false) {
                    $skippedCount++;
                    continue;
                }

                $unsubscribeUrl = $unsubscribeBaseUrl . rawurlencode((string) $recipient['unsubscribe_token']);
                try {
                    $mailer = new PHPMailer\PHPMailer\PHPMailer(true);
                    $mailer->isSMTP();
                    $mailer->Host = $mailHost;
                    $mailer->SMTPAuth = true;
                    $mailer->Username = $mailUsername;
                    $mailer->Password = $mailPassword;
                    $mailer->Port = (int) $mailPort;
                    $mailer->SMTPSecure = $mailEncryption === 'ssl'
                        ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                        : PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                    $mailer->Timeout = 20;
                    $mailer->CharSet = PHPMailer\PHPMailer\PHPMailer::CHARSET_UTF8;
                    $mailer->setFrom((string) $fromAddress, $fromName);
                    $mailer->addAddress((string) $recipient['email']);
                    $mailer->addCustomHeader('List-Unsubscribe', '<' . $unsubscribeUrl . '>');
                    foreach ($attachments as $index => $attachment) {
                        $mimeType = [
                            'jpg' => 'image/jpeg',
                            'png' => 'image/png',
                            'webp' => 'image/webp',
                        ][$attachment['extension']];
                        $mailer->addAttachment(
                            $attachment['tmp_name'],
                            'promotion-image-' . ($index + 1) . '.' . $attachment['extension'],
                            'base64',
                            $mimeType
                        );
                    }
                    $mailer->isHTML(true);
                    $mailer->Subject = $subject;
                    $mailer->Body = '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#262b40;line-height:1.7">'
                        . '<div>' . nl2br(e($body), false) . '</div>'
                        . '<hr style="margin:28px 0;border:0;border-top:1px solid #e9decc">'
                        . '<div style="color:#6b7280;font-size:13px">' . nl2br(e($footer), false) . '</div>'
                        . '<p style="font-size:12px"><a href="' . e($unsubscribeUrl) . '">Unsubscribe from promotional emails</a></p>'
                        . '</body></html>';
                    $mailer->AltBody = $body . "\n\n" . $footer . "\n\nUnsubscribe: " . $unsubscribeUrl;
                    $mailer->send();
                    $sentCount++;
                } catch (PHPMailer\PHPMailer\Exception $exception) {
                    $failedCount++;
                    $safeError = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $exception->getMessage())
                        ?? 'Mailer error could not be sanitized.';
                    error_log('Auraliya promotion delivery failed for admin ' . $admin['id'] . ': ' . $safeError);
                }
            }

            if ($failedCount === 0 && $skippedCount === 0) {
                setFlash('success', $sentCount . ' promotional email' . ($sentCount === 1 ? ' was' : 's were') . ' sent.');
            } else {
                setFlash(
                    'error',
                    $sentCount . ' sent, ' . $failedCount . ' failed, ' . $skippedCount . ' skipped after unsubscribing. Check the server log for delivery failures.'
                );
            }
            redirect('messages.php' . ($filter !== '' ? '?status=' . rawurlencode($filter) : ''));
        }
    } elseif ($action === 'update_status') {
        $messageId = filter_var(inputString($_POST, 'message_id'), FILTER_VALIDATE_INT);
        $status = inputString($_POST, 'status');
        if ($messageId === false || $messageId === null || $messageId < 1 || !in_array($status, $allowedStatuses, true)) {
            setFlash('error', 'That message update was not valid.');
        } else {
            $statement = $pdo->prepare('UPDATE customer_messages SET status = :status WHERE id = :id');
            $statement->execute(['status' => $status, 'id' => $messageId]);
            setFlash('success', 'Message status updated.');
        }
        redirect('messages.php' . ($filter !== '' ? '?status=' . rawurlencode($filter) : ''));
    } else {
        setFlash('error', 'That message action was not recognized.');
        redirect('messages.php' . ($filter !== '' ? '?status=' . rawurlencode($filter) : ''));
    }
}

$sql = 'SELECT id, customer_id, name, email, subject, message, status, created_at FROM customer_messages';
$parameters = [];
if ($filter !== '') {
    $sql .= ' WHERE status = :status';
    $parameters['status'] = $filter;
}
$sql .= ' ORDER BY created_at DESC LIMIT 100';
$statement = database()->prepare($sql);
$statement->execute($parameters);
$messages = $statement->fetchAll();

renderAdminStart('Contact messages', 'messages');
?>
<section class="admin-page-heading"><div><span class="eyebrow">NOTES FROM YOUR CUSTOMERS</span><h1>Contact messages</h1><p>Review customer questions and keep track of replies.</p></div></section>
<section class="admin-panel admin-form-panel">
    <div class="admin-panel-heading">
        <div><span class="eyebrow">SHARE A LITTLE NEWS</span><h2>Send a promotion</h2></div>
    </div>
    <p class="admin-muted">Only newsletter opt-ins can receive promotions. Customer-only accounts are excluded. Each recipient gets an individual email with an unsubscribe link.</p>
    <?php if ($errors !== []): ?><div class="admin-alert error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post" enctype="multipart/form-data" action="messages.php<?= $filter !== '' ? '?status=' . rawurlencode($filter) : '' ?>">
        <?= csrfField() ?><input type="hidden" name="action" value="send_promotion">
        <div class="admin-form-field">
            <label for="promotionAudience">Recipients</label>
            <select id="promotionAudience" name="audience" required>
                <option value="customers" <?= $campaignValues['audience'] === 'customers' ? 'selected' : '' ?>>Customer accounts subscribed to newsletters (<?= $recipientCounts['customers'] ?>)</option>
                <option value="newsletter" <?= $campaignValues['audience'] === 'newsletter' ? 'selected' : '' ?>>Newsletter subscribers (<?= $recipientCounts['newsletter'] ?>)</option>
                <option value="both" <?= $campaignValues['audience'] === 'both' ? 'selected' : '' ?>>Both audiences, without duplicates (<?= $recipientCounts['both'] ?>)</option>
            </select>
            <span class="admin-muted">Registered customers are included only when their address is also subscribed to the newsletter.</span>
        </div>
        <div class="admin-form-grid admin-promotion-fields">
            <div class="admin-form-field full-width">
                <label for="promotionSubject">Email subject</label>
                <input id="promotionSubject" name="subject" maxlength="160" value="<?= e($campaignValues['subject']) ?>" required>
            </div>
            <div class="admin-form-field full-width">
                <label for="promotionBody">Message body</label>
                <textarea id="promotionBody" name="body" rows="8" maxlength="10000" required><?= e($campaignValues['body']) ?></textarea>
            </div>
            <div class="admin-form-field full-width">
                <label for="promotionImages">Attach images <span>Optional · up to 5</span></label>
                <input id="promotionImages" name="images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple>
                <span class="admin-muted">JPEG, PNG, or WebP; each image must be smaller than 4 MB and all attachments together no larger than 15 MB.</span>
            </div>
            <div class="admin-form-field full-width">
                <label for="promotionFooter">Email footer</label>
                <textarea id="promotionFooter" name="footer" rows="4" maxlength="3000" required><?= e($campaignValues['footer']) ?></textarea>
                <span class="admin-muted">An unsubscribe link is appended automatically after this footer.</span>
            </div>
        </div>
        <label class="admin-promotion-confirm"><input type="checkbox" name="confirm_campaign" value="1" required> I reviewed the audience and confirm these recipients opted in to promotional email.</label>
        <div class="admin-form-actions"><button class="admin-primary-button" type="submit"><i class="bi bi-send" aria-hidden="true"></i> Send promotional email</button></div>
    </form>
</section>
<section class="admin-panel">
    <div class="admin-page-tabs" aria-label="Filter messages">
        <a class="<?= $filter === '' ? 'active' : '' ?>" href="messages.php">All</a>
        <?php foreach ($allowedStatuses as $status): ?><a class="<?= $filter === $status ? 'active' : '' ?>" href="messages.php?status=<?= e($status) ?>"><?= e(ucfirst($status)) ?></a><?php endforeach; ?>
    </div>
    <?php if ($messages === []): ?><div class="admin-empty"><i class="bi bi-chat-dots" aria-hidden="true"></i><p>No messages here.</p></div><?php else: ?>
        <div class="admin-message-list">
            <?php foreach ($messages as $message): ?>
                <article class="admin-message-card">
                    <div class="admin-message-heading"><div><span class="status-pill status-<?= e($message['status'] === 'new' ? 'pending' : 'confirmed') ?>"><?= e(ucfirst($message['status'])) ?></span><h2><?= e($message['subject']) ?></h2><p><?= e($message['name']) ?> · <a href="mailto:<?= e($message['email']) ?>"><?= e($message['email']) ?></a> · <?= e(date('M j, Y · g:i a', strtotime((string) $message['created_at']))) ?></p></div><?php if ($message['customer_id'] !== null): ?><a class="table-action" href="customer.php?id=<?= (int) $message['customer_id'] ?>">Customer profile</a><?php endif; ?></div>
                    <p class="admin-message-body"><?= nl2br(e($message['message'])) ?></p>
                    <form method="post" action="messages.php<?= $filter !== '' ? '?status=' . rawurlencode($filter) : '' ?>">
                        <?= csrfField() ?><input type="hidden" name="action" value="update_status"><input type="hidden" name="message_id" value="<?= (int) $message['id'] ?>">
                        <label class="visually-hidden" for="messageStatus-<?= (int) $message['id'] ?>">Message status</label>
                        <select id="messageStatus-<?= (int) $message['id'] ?>" name="status"><?php foreach ($allowedStatuses as $status): ?><option value="<?= e($status) ?>" <?= $message['status'] === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option><?php endforeach; ?></select>
                        <button class="admin-secondary-button" type="submit">Update status</button>
                    </form>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php renderAdminEnd(); ?>
