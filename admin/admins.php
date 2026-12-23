<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-layout.php';

$admin = requireAdmin();
$values = ['full_name' => '', 'email' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $values['full_name'] = trim(inputString($_POST, 'full_name'));
    $values['email'] = trim(inputString($_POST, 'email'));
    $password = inputString($_POST, 'password');
    $passwordConfirmation = inputString($_POST, 'password_confirmation');

    if ($values['full_name'] === '' || strlen($values['full_name']) > 160) {
        $errors[] = 'Enter a name of up to 160 characters.';
    }
    $email = filter_var($values['email'], FILTER_VALIDATE_EMAIL);
    if ($email === false || strlen($values['email']) > 254) {
        $errors[] = 'Enter a valid email address.';
    }
    $passwordCharacters = preg_match_all('/./us', $password);
    if ($passwordCharacters === false || $passwordCharacters < 12 || strlen($password) > 72) {
        $errors[] = 'The password needs at least 12 characters and can be no more than 72 bytes.';
    }
    if ($password !== $passwordConfirmation) {
        $errors[] = 'The password and confirmation do not match.';
    }

    if ($errors === []) {
        try {
            $statement = database()->prepare(
                'INSERT INTO admin_users (full_name, email, password_hash) VALUES (:full_name, :email, :password_hash)'
            );
            $statement->execute([
                'full_name' => $values['full_name'],
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            setFlash('success', 'The new admin account has been created.');
            redirect('admins.php');
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000' || (string) $exception->getCode() === '19') {
                $errors[] = 'An admin account already uses that email address.';
            } else {
                error_log('Auraliya admin account creation failed for admin ' . $admin['id'] . ': ' . $exception->getMessage());
                $errors[] = 'We could not create the admin account just now. Please try again.';
            }
        }
    }
}

$admins = database()->query(
    'SELECT id, full_name, email, is_active, created_at FROM admin_users ORDER BY full_name, id'
)->fetchAll();

renderAdminStart('Admin users', 'admins');
?>
<section class="admin-page-heading">
    <div><span class="eyebrow">STORE ACCESS</span><h1>Admin users</h1><p>Create another account to help manage the system.</p></div>
</section>
<section class="admin-panel admin-form-panel">
    <div class="admin-panel-heading"><div><h2>Add an admin</h2></div></div>
    <?php if ($errors !== []): ?><div class="admin-alert error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post" action="admins.php">
        <?= csrfField() ?>
        <div class="admin-form-grid">
            <div class="admin-form-field"><label for="full-name">Full name</label><input id="full-name" name="full_name" value="<?= e($values['full_name']) ?>" maxlength="160" autocomplete="name" required></div>
            <div class="admin-form-field"><label for="email">Email address</label><input id="email" name="email" type="email" value="<?= e($values['email']) ?>" maxlength="254" autocomplete="email" required></div>
            <div class="admin-form-field"><label for="password">Password</label><input id="password" name="password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required><span class="admin-muted">At least 12 characters.</span></div>
            <div class="admin-form-field"><label for="password-confirmation">Confirm password</label><input id="password-confirmation" name="password_confirmation" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></div>
        </div>
        <div class="admin-form-actions"><button class="admin-primary-button" type="submit"><i class="bi bi-person-plus" aria-hidden="true"></i> Create admin</button></div>
    </form>
</section>
<section class="admin-panel">
    <div class="admin-panel-heading"><div><h2>Admin accounts <span class="admin-count"><?= count($admins) ?></span></h2></div></div>
    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead><tr><th>Name</th><th>Email</th><th>Status</th><th>Added</th></tr></thead>
            <tbody>
                <?php foreach ($admins as $adminUser): ?>
                    <tr>
                        <td><strong><?= e($adminUser['full_name']) ?><?= (int) $adminUser['id'] === (int) $admin['id'] ? ' · You' : '' ?></strong></td>
                        <td><?= e($adminUser['email']) ?></td>
                        <td><span class="status-pill status-<?= (int) $adminUser['is_active'] === 1 ? 'confirmed' : 'cancelled' ?>"><?= (int) $adminUser['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                        <td><?= e(date('M j, Y', strtotime((string) $adminUser['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php renderAdminEnd(); ?>
