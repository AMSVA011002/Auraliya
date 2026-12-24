<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

if (customerRecord() !== null) {
    redirect('account.php');
}
$pending = $_SESSION['pending_social_profile'] ?? null;
if (!is_array($pending) || !in_array($pending['provider'] ?? null, ['google', 'facebook', 'x'], true)
    || !is_string($pending['subject'] ?? null) || !is_int($pending['created_at'] ?? null)
    || time() - $pending['created_at'] > 1800) {
    unset($_SESSION['pending_social_profile']);
    setFlash('error', 'Your social sign-up expired. Please start again.');
    redirect('login.php');
}

$nameParts = preg_split('/\s+/u', trim((string) ($pending['name'] ?? '')), 2) ?: [];
$values = [
    'first_name' => is_string($pending['given_name'] ?? null) && $pending['given_name'] !== '' ? $pending['given_name'] : ($nameParts[0] ?? ''),
    'last_name' => is_string($pending['family_name'] ?? null) && $pending['family_name'] !== '' ? $pending['family_name'] : ($nameParts[1] ?? ''),
    'email' => '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (inputString($_POST, 'action') === 'cancel') {
        unset($_SESSION['pending_social_profile']);
        redirect('login.php');
    }

    $values['first_name'] = trim(inputString($_POST, 'first_name'));
    $values['last_name'] = trim(inputString($_POST, 'last_name'));
    $values['email'] = strtolower(trim(inputString($_POST, 'email')));
    if ($values['first_name'] === '' || strlen($values['first_name']) > 80) {
        $errors[] = 'Enter a first name of up to 80 characters.';
    }
    if ($values['last_name'] === '' || strlen($values['last_name']) > 80) {
        $errors[] = 'Enter a last name of up to 80 characters.';
    }
    $email = filter_var($values['email'], FILTER_VALIDATE_EMAIL);
    if ($email === false || strlen($values['email']) > 254) {
        $errors[] = 'Enter a valid contact email address.';
    }

    if ($errors === []) {
        $pdo = database();
        $existing = $pdo->prepare('SELECT id FROM customers WHERE LOWER(email) = :email');
        $existing->execute(['email' => $email]);
        if ($existing->fetchColumn() !== false) {
            $errors[] = 'That email already belongs to an account. Sign in to it and connect this provider from your account settings instead.';
        } else {
            try {
                $pdo->beginTransaction();
                $pdo->prepare(
                    'INSERT INTO customers (first_name, last_name, email, password_hash)
                     VALUES (:first_name, :last_name, :email, :password_hash)'
                )->execute([
                    'first_name' => $values['first_name'],
                    'last_name' => $values['last_name'],
                    'email' => $email,
                    'password_hash' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
                ]);
                $customerId = (int) $pdo->lastInsertId();
                $pdo->prepare(
                    'INSERT INTO customer_social_accounts (customer_id, provider, provider_subject)
                     VALUES (:customer_id, :provider, :provider_subject)'
                )->execute([
                    'customer_id' => $customerId,
                    'provider' => $pending['provider'],
                    'provider_subject' => $pending['subject'],
                ]);
                $pdo->commit();
                rotateSession();
                unset($_SESSION['admin_id'], $_SESSION['pending_social_profile']);
                $_SESSION['customer_id'] = $customerId;
                redirect('account.php');
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Auraliya social onboarding failed: ' . $exception->getMessage());
                $errors[] = 'We could not finish creating your account. Please try again.';
            }
        }
    }
}

renderSiteStart('Complete your account');
?>
<main class="auth-page container section-space">
    <section class="auth-card">
        <span class="eyebrow">ONE LITTLE LAST STEP</span>
        <h1>Make yourself <em>at home.</em></h1>
        <p class="auth-intro">This provider did not share an email address. Add a contact email for order updates. We never use it to automatically connect another account.</p>
        <?php if ($errors !== []): ?><div class="form-alert" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <form method="post" action="complete-social-signup.php">
            <?= csrfField() ?>
            <div class="auth-field-row">
                <div class="auth-field"><label for="firstName">First name</label><input id="firstName" name="first_name" maxlength="80" value="<?= e($values['first_name']) ?>" required></div>
                <div class="auth-field"><label for="lastName">Last name</label><input id="lastName" name="last_name" maxlength="80" value="<?= e($values['last_name']) ?>" required></div>
            </div>
            <div class="auth-field"><label for="email">Contact email</label><input id="email" name="email" type="email" autocomplete="email" maxlength="254" value="<?= e($values['email']) ?>" required></div>
            <button class="button button-dark w-100" type="submit">Finish creating my account <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
        </form>
        <form class="auth-switch" method="post" action="complete-social-signup.php">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="cancel">
            <button class="text-link" type="submit">Cancel and return to sign in</button>
        </form>
    </section>
</main>
<?php renderSiteFooter(); ?>
