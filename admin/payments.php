<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-layout.php';
requireAdmin();

$gateway = payHereSettings();
$methodRows = database()->query('SELECT code, label, is_enabled FROM payment_methods ORDER BY sort_order')->fetchAll();
$methodFlags = [];
foreach ($methodRows as $method) {
    $methodFlags[(string) $method['code']] = (int) $method['is_enabled'] === 1;
}
$instructions = storeSetting('bank_instructions', '');
$errors = [];
$merchantId = (string) $gateway['merchant_id'];
$mode = (string) $gateway['mode'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $merchantId = trim(inputString($_POST, 'merchant_id'));
    $mode = inputString($_POST, 'mode');
    $newSecret = inputString($_POST, 'merchant_secret');
    $removeSecret = inputString($_POST, 'remove_secret') === '1';
    $instructions = trim(inputString($_POST, 'bank_instructions'));
    foreach ($methodFlags as $code => $_) {
        $methodFlags[$code] = inputString($_POST, 'enabled_' . $code) === '1';
    }

    if (strlen($merchantId) > 100) {
        $errors[] = 'PayHere merchant ID must be 100 characters or fewer.';
    }
    if (!in_array($mode, ['sandbox', 'live'], true)) {
        $errors[] = 'Choose either sandbox or live mode.';
    }
    if (strlen($newSecret) > 500) {
        $errors[] = 'PayHere merchant secret must be 500 characters or fewer.';
    }
    if (strlen($instructions) > 2000) {
        $errors[] = 'Bank transfer instructions must be 2,000 characters or fewer.';
    }

    $encryptedSecret = $removeSecret ? null : $gateway['merchant_secret_encrypted'];
    if ($newSecret !== '') {
        try {
            $encryptedSecret = encryptSecret($newSecret);
        } catch (RuntimeException $exception) {
            $errors[] = $exception->getMessage();
        }
    }
    if (($methodFlags['payhere'] ?? false) && !$removeSecret) {
        if ($merchantId === '' || !is_string($encryptedSecret) || $encryptedSecret === '') {
            $errors[] = 'Enter a PayHere merchant ID and secret before enabling PayHere.';
        } elseif ($errors === []) {
            try {
                decryptSecret($encryptedSecret);
            } catch (RuntimeException $exception) {
                $errors[] = $exception->getMessage();
            }
        }
    }
    if ($removeSecret) {
        $methodFlags['payhere'] = false;
    }

    if ($errors === []) {
        $pdo = database();
        try {
            $pdo->beginTransaction();
            $exists = $pdo->prepare('SELECT 1 FROM payment_gateway_settings WHERE id = 1');
            $exists->execute();
            $gatewayData = [
                'merchant_id' => $merchantId,
                'merchant_secret_encrypted' => $encryptedSecret,
                'mode' => $mode,
                'is_enabled' => ($methodFlags['payhere'] ?? false) ? 1 : 0,
            ];
            if ($exists->fetchColumn() === false) {
                $pdo->prepare(
                    'INSERT INTO payment_gateway_settings (id, merchant_id, merchant_secret_encrypted, mode, is_enabled)
                     VALUES (1, :merchant_id, :merchant_secret_encrypted, :mode, :is_enabled)'
                )->execute($gatewayData);
            } else {
                $pdo->prepare(
                    'UPDATE payment_gateway_settings SET merchant_id = :merchant_id,
                     merchant_secret_encrypted = :merchant_secret_encrypted, mode = :mode, is_enabled = :is_enabled,
                     updated_at = CURRENT_TIMESTAMP WHERE id = 1'
                )->execute($gatewayData);
            }

            $methodExists = $pdo->prepare('SELECT 1 FROM payment_methods WHERE code = :code');
            $methodUpdate = $pdo->prepare('UPDATE payment_methods SET is_enabled = :is_enabled WHERE code = :code');
            $methodInsert = $pdo->prepare(
                'INSERT INTO payment_methods (code, label, instructions, is_enabled, sort_order)
                 VALUES (:code, :label, :instructions, :is_enabled, :sort_order)'
            );
            $methodDefaults = [
                'cash_on_delivery' => ['Cash on delivery', 'Pay when your order arrives.', 1],
                'bank_transfer' => ['Bank transfer', $instructions, 2],
                'payhere' => ['PayHere', 'Secure card and wallet payment through PayHere.', 3],
            ];
            foreach ($methodDefaults as $code => [$label, $methodInstructions, $sortOrder]) {
                $methodExists->execute(['code' => $code]);
                if ($methodExists->fetchColumn() === false) {
                    $methodInsert->execute([
                        'code' => $code,
                        'label' => $label,
                        'instructions' => $methodInstructions,
                        'is_enabled' => ($methodFlags[$code] ?? false) ? 1 : 0,
                        'sort_order' => $sortOrder,
                    ]);
                } else {
                    $methodUpdate->execute([
                        'code' => $code,
                        'is_enabled' => ($methodFlags[$code] ?? false) ? 1 : 0,
                    ]);
                }
            }
            $settingExists = $pdo->prepare('SELECT 1 FROM store_settings WHERE setting_key = :setting_key');
            $settingExists->execute(['setting_key' => 'bank_instructions']);
            if ($settingExists->fetchColumn() === false) {
                $pdo->prepare('INSERT INTO store_settings (setting_key, setting_value) VALUES (:setting_key, :setting_value)')
                    ->execute(['setting_key' => 'bank_instructions', 'setting_value' => $instructions]);
            } else {
                $pdo->prepare('UPDATE store_settings SET setting_value = :setting_value WHERE setting_key = :setting_key')
                    ->execute(['setting_key' => 'bank_instructions', 'setting_value' => $instructions]);
            }
            $pdo->commit();
            setFlash('success', 'Payment options have been saved.');
            redirect('payments.php');
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Auraliya payment settings update failed: ' . $exception->getMessage());
            $errors[] = 'We could not save these payment settings just now.';
        }
    }
}

$hasSecret = is_string($gateway['merchant_secret_encrypted']) && $gateway['merchant_secret_encrypted'] !== '';
$payHereAvailable = payHereReady();
renderAdminStart('Payment methods', 'payments');
?>
<section class="admin-page-heading"><div><span class="eyebrow">HOW YOUR CUSTOMERS CAN PAY</span><h1>Payment methods</h1><p>Manage cash on delivery, bank transfer, and hosted PayHere checkout.</p></div></section>
<section class="admin-panel admin-form-panel">
    <?php if ($errors !== []): ?><div class="admin-alert error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post" action="payments.php">
        <?= csrfField() ?>
        <div class="admin-payment-method">
            <label><input type="checkbox" name="enabled_cash_on_delivery" value="1" <?= ($methodFlags['cash_on_delivery'] ?? false) ? 'checked' : '' ?>> <strong>Cash on delivery</strong></label>
            <p>Customers pay when their order arrives.</p>
        </div>
        <div class="admin-payment-method">
            <label><input type="checkbox" name="enabled_bank_transfer" value="1" <?= ($methodFlags['bank_transfer'] ?? false) ? 'checked' : '' ?>> <strong>Bank transfer</strong></label>
            <p>Instructions are shown after an order is placed.</p>
            <div class="admin-form-field"><label for="bankInstructions">Customer instructions</label><textarea id="bankInstructions" name="bank_instructions" rows="3" maxlength="2000"><?= e($instructions) ?></textarea></div>
        </div>
        <div class="admin-payment-method">
            <label><input type="checkbox" name="enabled_payhere" value="1" <?= ($methodFlags['payhere'] ?? false) ? 'checked' : '' ?>> <strong>PayHere hosted checkout</strong></label>
            <p>Customers complete payment on PayHere; this store does not collect card details.</p>
            <?php if ($hasSecret && !$payHereAvailable): ?><div class="admin-alert error" role="status">PayHere is not ready. Check that PHP OpenSSL is enabled and APP_ENCRYPTION_KEY matches the key used to save the secret.</div><?php endif; ?>
            <div class="admin-form-grid">
                <div class="admin-form-field"><label for="merchantId">Merchant ID</label><input id="merchantId" name="merchant_id" value="<?= e($merchantId) ?>" maxlength="100"></div>
                <div class="admin-form-field"><label for="payhereMode">Environment</label><select id="payhereMode" name="mode"><option value="sandbox" <?= $mode === 'sandbox' ? 'selected' : '' ?>>Sandbox</option><option value="live" <?= $mode === 'live' ? 'selected' : '' ?>>Live</option></select></div>
                <div class="admin-form-field full-width"><label for="merchantSecret">Merchant secret <?= $hasSecret ? '<span>Saved — leave blank to keep it</span>' : '' ?></label><input id="merchantSecret" name="merchant_secret" type="password" maxlength="500" autocomplete="new-password" placeholder="<?= $hasSecret ? 'Enter a new secret to replace the saved one' : 'Enter merchant secret' ?>"></div>
                <?php if ($hasSecret): ?><label class="admin-check-option"><input type="checkbox" name="remove_secret" value="1"> Remove saved merchant secret and disable PayHere</label><?php endif; ?>
            </div>
            <p class="admin-muted">Merchant secrets are encrypted before storage and are never shown again. Set APP_ENCRYPTION_KEY to a base64-encoded 32-byte key and enable PHP OpenSSL before saving credentials. Use the sandbox until payment notifications are verified.</p>
        </div>
        <div class="admin-form-actions"><button class="admin-primary-button" type="submit"><i class="bi bi-check2" aria-hidden="true"></i> Save payment settings</button></div>
    </form>
</section>
<?php renderAdminEnd(); ?>
