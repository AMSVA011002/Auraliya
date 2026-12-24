<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-layout.php';
require_once __DIR__ . '/../includes/email.php';
$admin = requireAdmin();

$profiles = [
    'notifications' => [
        'title' => 'Customer and admin notifications',
        'description' => 'Order confirmations, order and payment updates, new-order alerts, and contact-form alerts.',
        'defaults' => [
            'host' => 'mail.susithavirajaravindatest.xyz',
            'port' => '465',
            'encryption' => 'ssl',
            'username' => 'info@susithavirajaravindatest.xyz',
            'from_address' => 'info@susithavirajaravindatest.xyz',
            'from_name' => 'Auraliya Luxe',
            'admin_recipient' => 'info@susithavirajaravindatest.xyz',
        ],
    ],
    'promotions' => [
        'title' => 'Promotional campaigns',
        'description' => 'Promotional emails sent from Admin → Messages use this separate SMTP profile.',
        'defaults' => [
            'host' => '',
            'port' => '465',
            'encryption' => 'ssl',
            'username' => '',
            'from_address' => '',
            'from_name' => 'Auraliya Luxe',
        ],
    ],
];
$values = [];
$passwordSaved = [];
foreach ($profiles as $profile => $definition) {
    $prefix = 'email_' . $profile;
    foreach ($definition['defaults'] as $field => $default) {
        $values[$profile][$field] = storeSetting($prefix . '_' . $field, $default);
    }
    $passwordSaved[$profile] = storeSetting($prefix . '_password_encrypted') !== '';
}
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $passwordInputs = [];
    $clearPasswords = [];
    foreach ($profiles as $profile => $definition) {
        $values[$profile] = [];
        foreach ($definition['defaults'] as $field => $default) {
            $values[$profile][$field] = trim(inputString($_POST, $profile . '_' . $field));
        }
        $passwordInputs[$profile] = inputString($_POST, $profile . '_password');
        $clearPasswords[$profile] = inputString($_POST, $profile . '_remove_password') === '1';

        $host = $values[$profile]['host'];
        $port = $values[$profile]['port'];
        $username = $values[$profile]['username'];
        $fromAddress = $values[$profile]['from_address'];
        $fromName = $values[$profile]['from_name'];
        if (strlen($host) > 255 || preg_match('/[\r\n\s]/', $host)
            || strlen($username) > 255 || preg_match('/[\r\n]/', $username)
            || strlen($fromName) > 160 || preg_match('/[\r\n]/', $fromName)
            || strlen($passwordInputs[$profile]) > 500) {
            $errors[] = $definition['title'] . ' contains a value that is too long or invalid.';
        }
        if ($port !== '' && (filter_var($port, FILTER_VALIDATE_INT) === false
            || (int) $port < 1 || (int) $port > 65535)) {
            $errors[] = $definition['title'] . ' SMTP port must be between 1 and 65,535.';
        }
        if ($values[$profile]['encryption'] !== ''
            && !in_array($values[$profile]['encryption'], ['ssl', 'tls'], true)) {
            $errors[] = 'Choose SSL or STARTTLS for ' . strtolower($definition['title']) . '.';
        }
        if ($fromAddress !== '' && filter_var($fromAddress, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'Enter a valid sender address for ' . strtolower($definition['title']) . '.';
        }
        if ($clearPasswords[$profile] && $passwordInputs[$profile] !== '') {
            $errors[] = 'Choose either a new SMTP password or remove the saved password for ' . strtolower($definition['title']) . '.';
        }
        if ($profile === 'notifications' && $values[$profile]['admin_recipient'] !== ''
            && filter_var($values[$profile]['admin_recipient'], FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'Enter a valid admin notification recipient email address.';
        }
    }

    $encryptedPasswords = [];
    if ($errors === []) {
        foreach ($profiles as $profile => $_) {
            if ($passwordInputs[$profile] !== '') {
                try {
                    $encryptedPasswords[$profile] = encryptSecret($passwordInputs[$profile]);
                } catch (RuntimeException $exception) {
                    $errors[] = $exception->getMessage();
                }
            }
        }
    }

    if ($errors === []) {
        $pdo = database();
        try {
            $pdo->beginTransaction();
            $exists = $pdo->prepare('SELECT 1 FROM store_settings WHERE setting_key = :setting_key');
            $update = $pdo->prepare('UPDATE store_settings SET setting_value = :setting_value WHERE setting_key = :setting_key');
            $insert = $pdo->prepare('INSERT INTO store_settings (setting_key, setting_value) VALUES (:setting_key, :setting_value)');
            foreach ($profiles as $profile => $_) {
                $prefix = 'email_' . $profile;
                foreach ($values[$profile] as $field => $value) {
                    $settingKey = $prefix . '_' . $field;
                    $exists->execute(['setting_key' => $settingKey]);
                    $statement = $exists->fetchColumn() === false ? $insert : $update;
                    $statement->execute(['setting_key' => $settingKey, 'setting_value' => $value]);
                }

                $passwordKey = $prefix . '_password_encrypted';
                $passwordValue = $clearPasswords[$profile]
                    ? ''
                    : ($encryptedPasswords[$profile] ?? storeSetting($passwordKey));
                $exists->execute(['setting_key' => $passwordKey]);
                $statement = $exists->fetchColumn() === false ? $insert : $update;
                $statement->execute(['setting_key' => $passwordKey, 'setting_value' => $passwordValue]);
            }
            $pdo->commit();
            setFlash('success', 'Email settings have been saved. A profile sends mail only when its required SMTP settings are complete.');
            redirect('email-settings.php');
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Auraliya email settings update failed for admin ' . $admin['id'] . ': ' . $exception->getMessage());
            $errors[] = 'We could not save email settings just now.';
        }
    }
}

$profileReady = [
    'notifications' => emailProfileSettings('notifications') !== null,
    'promotions' => emailProfileSettings('promotions') !== null,
];
renderAdminStart('Email settings', 'email');
?>
<section class="admin-page-heading"><div><span class="eyebrow">EMAIL DELIVERY</span><h1>Email settings</h1><p>Manage separate SMTP accounts for customer/admin notifications and promotional campaigns.</p></div></section>
<section class="admin-panel admin-form-panel">
    <?php if ($errors !== []): ?><div class="admin-alert error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post" action="email-settings.php">
        <?= csrfField() ?>
        <?php foreach ($profiles as $profile => $definition): ?>
            <section class="admin-panel">
                <div class="admin-panel-heading"><div><h2><?= e($definition['title']) ?></h2><p><?= e($definition['description']) ?></p></div><span class="status-pill <?= $profileReady[$profile] ? 'status-confirmed' : 'status-cancelled' ?>"><?= $profileReady[$profile] ? 'Configured' : 'Not sending' ?></span></div>
                <div class="admin-form-grid">
                    <div class="admin-form-field"><label for="<?= e($profile) ?>_host">SMTP server</label><input id="<?= e($profile) ?>_host" name="<?= e($profile) ?>_host" value="<?= e($values[$profile]['host']) ?>" maxlength="255" autocomplete="off"></div>
                    <div class="admin-form-field"><label for="<?= e($profile) ?>_port">SMTP port</label><input id="<?= e($profile) ?>_port" name="<?= e($profile) ?>_port" type="number" min="1" max="65535" value="<?= e($values[$profile]['port']) ?>"></div>
                    <div class="admin-form-field"><label for="<?= e($profile) ?>_encryption">Encryption</label><select id="<?= e($profile) ?>_encryption" name="<?= e($profile) ?>_encryption"><option value="">Choose encryption</option><option value="ssl" <?= $values[$profile]['encryption'] === 'ssl' ? 'selected' : '' ?>>SSL/TLS (usually port 465)</option><option value="tls" <?= $values[$profile]['encryption'] === 'tls' ? 'selected' : '' ?>>STARTTLS (usually port 587)</option></select></div>
                    <div class="admin-form-field"><label for="<?= e($profile) ?>_username">SMTP username</label><input id="<?= e($profile) ?>_username" name="<?= e($profile) ?>_username" value="<?= e($values[$profile]['username']) ?>" maxlength="255" autocomplete="username"></div>
                    <div class="admin-form-field"><label for="<?= e($profile) ?>_password">SMTP password <?= $passwordSaved[$profile] ? '<span>Saved — leave empty to keep it</span>' : '' ?></label><input id="<?= e($profile) ?>_password" name="<?= e($profile) ?>_password" type="password" maxlength="500" autocomplete="new-password"></div>
                    <div class="admin-form-field"><label for="<?= e($profile) ?>_from_address">Sender email</label><input id="<?= e($profile) ?>_from_address" name="<?= e($profile) ?>_from_address" type="email" value="<?= e($values[$profile]['from_address']) ?>" maxlength="254"></div>
                    <div class="admin-form-field"><label for="<?= e($profile) ?>_from_name">Sender name</label><input id="<?= e($profile) ?>_from_name" name="<?= e($profile) ?>_from_name" value="<?= e($values[$profile]['from_name']) ?>" maxlength="160"></div>
                    <?php if ($profile === 'notifications'): ?><div class="admin-form-field"><label for="notifications_admin_recipient">Admin notification recipient</label><input id="notifications_admin_recipient" name="notifications_admin_recipient" type="email" value="<?= e($values['notifications']['admin_recipient']) ?>" maxlength="254"><span class="admin-muted">Defaults to the SMTP username when it is an email address.</span></div><?php endif; ?>
                    <?php if ($passwordSaved[$profile]): ?><label class="admin-check-option"><input type="checkbox" name="<?= e($profile) ?>_remove_password" value="1"> Remove saved password; this profile will stop sending until reconfigured</label><?php endif; ?>
                </div>
            </section>
        <?php endforeach; ?>
        <p class="admin-muted">SMTP settings are stored in the database; passwords are encrypted with APP_ENCRYPTION_KEY and never displayed. Leave a profile incomplete to disable sending. Configure APP_BASE_URL separately for campaign unsubscribe links.</p>
        <div class="admin-form-actions"><button class="admin-primary-button" type="submit"><i class="bi bi-check2" aria-hidden="true"></i> Save email settings</button></div>
    </form>
</section>
<?php renderAdminEnd(); ?>
