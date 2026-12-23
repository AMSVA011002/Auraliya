<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/media.php';

$customer = requireCustomer();
$errors = [];
$profileValues = [
    'first_name' => (string) $customer['first_name'],
    'last_name' => (string) $customer['last_name'],
    'email' => (string) $customer['email'],
    'phone' => (string) $customer['phone'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && inputString($_POST, 'action') === 'profile') {
    verifyCsrf();
    foreach ($profileValues as $field => $_) {
        $profileValues[$field] = trim(inputString($_POST, $field));
    }
    $removePhoto = inputString($_POST, 'remove_photo') === '1';
    if ($profileValues['first_name'] === '' || strlen($profileValues['first_name']) > 80) {
        $errors[] = 'Enter a first name of up to 80 characters.';
    }
    if ($profileValues['last_name'] === '' || strlen($profileValues['last_name']) > 80) {
        $errors[] = 'Enter a last name of up to 80 characters.';
    }
    $email = filter_var($profileValues['email'], FILTER_VALIDATE_EMAIL);
    if ($email === false || strlen($profileValues['email']) > 254) {
        $errors[] = 'Enter a valid email address.';
    }
    if (strlen($profileValues['phone']) > 30) {
        $errors[] = 'Phone number must be 30 characters or fewer.';
    }

    $uploaded = [];
    try {
        $uploaded = uploadedImageFiles('profile_image');
        if (count($uploaded) > 1 || ($removePhoto && $uploaded !== [])) {
            $errors[] = 'Choose one photo, or remove your current photo, but not both.';
        }
    } catch (RuntimeException $exception) {
        $errors[] = $exception->getMessage();
    }

    if ($errors === []) {
        $newPhotoPath = null;
        try {
            if ($uploaded !== []) {
                $newPhotoPath = storeUploadedImage($uploaded[0], 'profiles');
            }
            $statement = database()->prepare(
                'UPDATE customers SET first_name = :first_name, last_name = :last_name,
                 email = :email, phone = :phone, profile_image_path = :profile_image_path WHERE id = :id'
            );
            $nextPhoto = $removePhoto ? null : ($newPhotoPath ?? $customer['profile_image_path']);
            $statement->execute([
                'first_name' => $profileValues['first_name'],
                'last_name' => $profileValues['last_name'],
                'email' => $email,
                'phone' => $profileValues['phone'],
                'profile_image_path' => $nextPhoto,
                'id' => $customer['id'],
            ]);
            if ($removePhoto || $newPhotoPath !== null) {
                removeUploadedImage((string) $customer['profile_image_path']);
            }
            setFlash('success', 'Your account details have been updated.');
            redirect('account.php');
        } catch (PDOException $exception) {
            if ($newPhotoPath !== null) {
                removeUploadedImage($newPhotoPath);
            }
            if ($exception->getCode() === '23000' || (string) $exception->getCode() === '19') {
                $errors[] = 'That email address is already associated with another account.';
            } else {
                error_log('Auraliya customer profile update failed for customer ' . $customer['id'] . ': ' . $exception->getMessage());
                $errors[] = 'We could not update your profile just now.';
            }
        } catch (RuntimeException $exception) {
            if ($newPhotoPath !== null) {
                removeUploadedImage($newPhotoPath);
            }
            $errors[] = $exception->getMessage();
        }
    }
}

$orderStatement = database()->prepare(
    'SELECT id, total_lkr, status, payment_method, payment_status, payment_reference,
            tracking_number, tracking_url, created_at
     FROM orders WHERE customer_id = :customer_id ORDER BY created_at DESC LIMIT 50'
);
$orderStatement->execute(['customer_id' => $customer['id']]);
$orders = $orderStatement->fetchAll();
$socialStatement = database()->prepare(
    'SELECT provider FROM customer_social_accounts WHERE customer_id = :customer_id ORDER BY provider'
);
$socialStatement->execute(['customer_id' => $customer['id']]);
$connectedProviders = array_column($socialStatement->fetchAll(), 'provider');
$availableProviders = [
    'google' => 'Google',
    'facebook' => 'Facebook',
    'x' => 'X',
];

renderSiteStart('My Account');
?>
<main class="account-page container section-space">
    <div class="account-heading">
        <div><span class="eyebrow">YOUR LITTLE CORNER</span><h1>Hello, <?= e($customer['first_name']) ?>.</h1><p>Here’s where your Auraliya orders find their way home.</p></div>
        <form method="post" action="logout.php"><?= csrfField() ?><button class="button button-outline" type="submit">Sign out <i class="bi bi-box-arrow-right" aria-hidden="true"></i></button></form>
    </div>
    <?php $flash = takeFlash(); ?>
    <?php if ($flash !== null): ?><div class="form-alert" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
    <section class="account-panel">
        <div class="account-panel-heading"><div><span class="eyebrow">MADE JUST FOR YOU</span><h2>Your orders</h2></div><a class="text-link" href="shop.php">Explore the collection <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
        <?php if ($orders === []): ?>
            <div class="account-empty"><span aria-hidden="true">✳</span><p>Your next favourite is waiting to be found.</p><a class="button button-dark" href="shop.php">Find your first little treasure</a></div>
        <?php else: ?>
            <div class="order-list">
                <?php foreach ($orders as $order): ?>
                    <?php
                    $itemStatement = database()->prepare('SELECT product_name, quantity, unit_price_lkr FROM order_items WHERE order_id = :order_id');
                    $itemStatement->execute(['order_id' => $order['id']]);
                    $historyStatement = database()->prepare('SELECT status, note, created_at FROM order_status_history WHERE order_id = :order_id ORDER BY created_at, id');
                    $historyStatement->execute(['order_id' => $order['id']]);
                    $history = $historyStatement->fetchAll();
                    $trackingUrl = is_string($order['tracking_url']) ? safeHttpsUrl($order['tracking_url']) : null;
                    ?>
                    <article class="order-card">
                        <div class="order-card-heading"><div><span>ORDER #<?= (int) $order['id'] ?></span><time><?= e(date('M j, Y', strtotime((string) $order['created_at']))) ?></time></div><span class="status-pill status-<?= e($order['status']) ?>"><?= e(ucfirst($order['status'])) ?></span></div>
                        <div class="order-card-lines">
                            <?php foreach ($itemStatement->fetchAll() as $orderItem): ?>
                                <span><?= e($orderItem['product_name']) ?> <small>× <?= (int) $orderItem['quantity'] ?></small></span>
                            <?php endforeach; ?>
                        </div>
                        <div class="order-card-total"><span>Total · <?= e(ucwords(str_replace('_', ' ', (string) $order['payment_method']))) ?> · <span class="order-payment-status">Payment <?= e($order['payment_status']) ?></span></span><strong><?= e(moneyLkr((int) $order['total_lkr'])) ?></strong></div>
                        <?php if ($order['tracking_number'] !== null || $trackingUrl !== null || $history !== []): ?>
                            <div class="account-tracking">
                                <?php if ($order['tracking_number'] !== null && $order['tracking_number'] !== ''): ?>Tracking number: <strong><?= e($order['tracking_number']) ?></strong><?php endif; ?>
                                <?php if ($trackingUrl !== null): ?> <a href="<?= e($trackingUrl) ?>" target="_blank" rel="noopener noreferrer">Track delivery</a><?php endif; ?>
                                <?php if ($history !== []): ?><ol><?php foreach ($history as $event): ?><li><strong><?= e(ucfirst($event['status'])) ?></strong><?= $event['note'] !== '' ? ' · ' . e($event['note']) : '' ?> <time><?= e(date('M j, Y', strtotime((string) $event['created_at']))) ?></time></li><?php endforeach; ?></ol><?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <section class="account-panel">
        <div class="account-panel-heading"><div><span class="eyebrow">YOUR DETAILS</span><h2>Account information</h2></div></div>
        <?php if ($errors !== []): ?><div class="form-alert" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <form method="post" action="account.php" enctype="multipart/form-data">
            <?= csrfField() ?><input type="hidden" name="action" value="profile">
            <div class="account-profile-layout">
                <div>
                    <div class="profile-photo">
                        <?php if ($customer['profile_image_path']): ?><img src="<?= e($customer['profile_image_path']) ?>" alt="Your profile photo"><?php else: ?><span class="profile-photo-placeholder" aria-hidden="true"><?= e(strtoupper(substr($customer['first_name'], 0, 1))) ?></span><?php endif; ?>
                    </div>
                    <div class="profile-photo-actions">
                        <label class="profile-upload-label" for="profileImage">Upload a photo</label>
                        <input id="profileImage" name="profile_image" type="file" accept="image/jpeg,image/png,image/webp">
                        <?php if ($customer['profile_image_path']): ?><label><input type="checkbox" name="remove_photo" value="1"> Remove current photo</label><?php endif; ?>
                        <small class="profile-image-hint">JPEG, PNG, or WebP under 4 MB</small>
                    </div>
                </div>
                <div>
                    <div class="auth-field-row">
                        <div class="auth-field"><label for="profileFirstName">First name</label><input id="profileFirstName" name="first_name" maxlength="80" value="<?= e($profileValues['first_name']) ?>" required></div>
                        <div class="auth-field"><label for="profileLastName">Last name</label><input id="profileLastName" name="last_name" maxlength="80" value="<?= e($profileValues['last_name']) ?>" required></div>
                    </div>
                    <div class="auth-field"><label for="profileEmail">Email address</label><input id="profileEmail" name="email" type="email" maxlength="254" value="<?= e($profileValues['email']) ?>" required></div>
                    <div class="auth-field"><label for="profilePhone">Phone number</label><input id="profilePhone" name="phone" type="tel" maxlength="30" value="<?= e($profileValues['phone']) ?>"></div>
                    <button class="button button-dark" type="submit">Save my details <i class="bi bi-check2" aria-hidden="true"></i></button>
                </div>
            </div>
        </form>
    </section>
    <section class="account-panel account-details">
        <div class="account-panel-heading"><div><span class="eyebrow">CONNECTED SIGN-IN</span><h2>Social accounts</h2></div></div>
        <p>Signing in with a provider is optional. Accounts are only linked when you are already signed in.</p>
        <div class="social-account-links">
            <?php foreach ($availableProviders as $provider => $label): ?>
                <?php if (appBaseUrl() === null || socialProviderConfig($provider) === null): ?>
                    <span class="social-provider-disabled"><?= e($label) ?> · not configured</span>
                <?php elseif (in_array($provider, $connectedProviders, true)): ?>
                    <span class="social-provider-connected"><i class="bi bi-check-circle" aria-hidden="true"></i> <?= e($label) ?> connected</span>
                <?php else: ?>
                    <a class="button button-outline social-connect-button" href="auth/social.php?provider=<?= e($provider) ?>&amp;intent=link">Connect <?= e($label) ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </section>
</main>
<?php renderSiteFooter(); ?>
