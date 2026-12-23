<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/social-ui.php';

if (customerRecord() !== null) {
    redirect('account.php');
}

$errors = [];
$values = ['first_name' => '', 'last_name' => '', 'email' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    foreach ($values as $field => $_) {
        $values[$field] = trim(inputString($_POST, $field));
    }
    $password = inputString($_POST, 'password');
    $confirmation = inputString($_POST, 'password_confirmation');

    if ($values['first_name'] === '' || strlen($values['first_name']) > 80) {
        $errors[] = 'Please enter a first name of up to 80 characters.';
    }
    if ($values['last_name'] === '' || strlen($values['last_name']) > 80) {
        $errors[] = 'Please enter a last name of up to 80 characters.';
    }
    $email = filter_var($values['email'], FILTER_VALIDATE_EMAIL);
    if ($email === false || strlen($values['email']) > 254) {
        $errors[] = 'Please enter a valid email address.';
    }
    $passwordCharacters = preg_match_all('/./us', $password);
    if ($passwordCharacters === false || $passwordCharacters < 12 || strlen($password) > 72) {
        $errors[] = 'Choose a password with at least 12 characters and no more than 72 bytes.';
    }
    if ($password !== $confirmation) {
        $errors[] = 'The passwords do not match.';
    }

    if ($errors === []) {
        try {
            $statement = database()->prepare(
                'INSERT INTO customers (first_name, last_name, email, password_hash)
                 VALUES (:first_name, :last_name, :email, :password_hash)'
            );
            $statement->execute([
                'first_name' => $values['first_name'],
                'last_name' => $values['last_name'],
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            rotateSession();
            unset($_SESSION['admin_id'], $_SESSION['pending_social_profile'], $_SESSION['social_oauth']);
            $_SESSION['customer_id'] = (int) database()->lastInsertId();
            redirect('account.php');
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000' || (string) $exception->getCode() === '19') {
                $errors[] = 'An account with that email already exists. Try signing in instead.';
            } else {
                error_log('Auraliya customer registration failed: ' . $exception->getMessage());
                $errors[] = 'We could not create your account just now. Please try again.';
            }
        }
    }
}

renderSiteStart('Create Your Account');
?>
<main class="auth-page container section-space">
    <section class="auth-card">
        <span class="eyebrow">A LITTLE ISLAND HELLO</span>
        <h1>Make yourself <em>at home.</em></h1>
        <p class="auth-intro">Create an account to keep your orders and favourite finds together.</p>
        <?php if ($errors !== []): ?>
            <div class="form-alert" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <form method="post" action="register.php">
            <?= csrfField() ?>
            <div class="auth-field-row">
                <div class="auth-field"><label for="firstName">First name</label><input id="firstName" name="first_name" autocomplete="given-name" maxlength="80" value="<?= e($values['first_name']) ?>" required></div>
                <div class="auth-field"><label for="lastName">Last name</label><input id="lastName" name="last_name" autocomplete="family-name" maxlength="80" value="<?= e($values['last_name']) ?>" required></div>
            </div>
            <div class="auth-field"><label for="email">Email address</label><input id="email" name="email" type="email" autocomplete="email" maxlength="254" value="<?= e($values['email']) ?>" required></div>
            <div class="auth-field"><label for="password">Password <span>At least 12 characters</span></label><input id="password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></div>
            <div class="auth-field"><label for="passwordConfirmation">Confirm password</label><input id="passwordConfirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></div>
            <button class="button button-dark w-100" type="submit">Create account <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
        </form>
        <?php renderSocialLoginOptions(); ?>
        <p class="auth-switch">Already have an account? <a href="login.php">Sign in</a></p>
    </section>
</main>
<?php renderSiteFooter(); ?>
