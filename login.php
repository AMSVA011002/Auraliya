<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/social-ui.php';

if (customerRecord() !== null) {
    redirect('account.php');
}

$error = '';
$notice = takeFlash();
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $email = trim(inputString($_POST, 'email'));
    $password = inputString($_POST, 'password');
    $throttleKey = loginThrottleKey('customer', $email);
    if (!loginIsThrottled($throttleKey)) {
        $customer = false;
        if (filter_var($email, FILTER_VALIDATE_EMAIL) !== false && strlen($email) <= 254 && strlen($password) <= 72) {
            $statement = database()->prepare(
                'SELECT id, password_hash FROM customers WHERE email = :email AND is_active = 1'
            );
            $statement->execute(['email' => $email]);
            $customer = $statement->fetch();
        }
        if ($customer !== false && password_verify($password, $customer['password_hash'])) {
            clearLoginFailures($throttleKey);
            rotateSession();
            unset($_SESSION['admin_id'], $_SESSION['pending_social_profile'], $_SESSION['social_oauth']);
            $_SESSION['customer_id'] = (int) $customer['id'];
            redirect('account.php');
        }
        recordLoginFailure($throttleKey);
    }
    $error = 'We couldn’t sign you in with those details. Please check and try again.';
}

renderSiteStart('Sign In');
?>
<main class="auth-page container section-space">
    <section class="auth-card">
        <span class="eyebrow">WELCOME BACK</span>
        <h1>Lovely to see <em>you again.</em></h1>
        <p class="auth-intro">Sign in to find your orders and continue your little island story.</p>
        <?php if ($error !== ''): ?><div class="form-alert" role="alert"><?= e($error) ?></div><?php endif; ?>
        <?php if ($notice !== null): ?><div class="form-alert" role="status"><?= e($notice['message']) ?></div><?php endif; ?>
        <form method="post" action="login.php">
            <?= csrfField() ?>
            <div class="auth-field"><label for="email">Email address</label><input id="email" name="email" type="email" autocomplete="email" maxlength="254" value="<?= e($email) ?>" required></div>
            <div class="auth-field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" maxlength="72" required></div>
            <button class="button button-dark w-100" type="submit">Sign in <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
        </form>
        <?php renderSocialLoginOptions(); ?>
        <p class="auth-switch">New to Auraliya? <a href="register.php">Create an account</a></p>
    </section>
</main>
<?php renderSiteFooter(); ?>
