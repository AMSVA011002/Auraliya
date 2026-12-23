<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/app.php';

if (adminRecord() !== null) {
    redirect('index.php');
}

$error = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $email = trim(inputString($_POST, 'email'));
    $password = inputString($_POST, 'password');
    $throttleKey = loginThrottleKey('admin', $email);
    if (!loginIsThrottled($throttleKey)) {
        $admin = false;
        if (filter_var($email, FILTER_VALIDATE_EMAIL) !== false && strlen($email) <= 254 && strlen($password) <= 72) {
            $statement = database()->prepare(
                'SELECT id, password_hash FROM admin_users WHERE email = :email AND is_active = 1'
            );
            $statement->execute(['email' => $email]);
            $admin = $statement->fetch();
        }
        if ($admin !== false && password_verify($password, $admin['password_hash'])) {
            clearLoginFailures($throttleKey);
            rotateSession();
            unset($_SESSION['customer_id'], $_SESSION['pending_social_profile'], $_SESSION['social_oauth']);
            $_SESSION['admin_id'] = (int) $admin['id'];
            database()->prepare('UPDATE admin_users SET last_login_at = CURRENT_TIMESTAMP WHERE id = :id')
                ->execute(['id' => $admin['id']]);
            redirect('index.php');
        }
        recordLoginFailure($throttleKey);
    }
    $error = 'We couldn’t sign you in with those details. Please check and try again.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/svg+xml" href="../assets/images/favicon.svg">
    <title>Admin Sign In · Auraliya Luxe</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <link href="../assets/css/admin.css" rel="stylesheet">
</head>
<body class="admin-login-body">
    <main class="admin-login-card">
        <a class="brand-mark admin-login-brand" href="../index.php"><span class="brand-sun" aria-hidden="true">✳</span><span>AURALIYA <small>ADMIN</small></span></a>
        <span class="eyebrow">STORE MANAGEMENT</span>
        <h1>Welcome <em>back.</em></h1>
        <p>Sign in to look after your little corner of the island.</p>
        <?php if ($error !== ''): ?><div class="form-alert" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="login.php">
            <?= csrfField() ?>
            <div class="auth-field"><label for="email">Admin email</label><input id="email" name="email" type="email" autocomplete="username" maxlength="254" value="<?= e($email) ?>" required></div>
            <div class="auth-field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" maxlength="72" required></div>
            <button class="button button-dark w-100" type="submit">Sign in to dashboard <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
        </form>
        <a class="admin-back-link" href="../index.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to the storefront</a>
    </main>
</body>
</html>
