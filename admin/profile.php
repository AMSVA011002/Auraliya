<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-layout.php';
require_once __DIR__ . '/../includes/media.php';

$admin = requireAdmin();
$values = [
    'full_name' => (string) $admin['full_name'],
    'email' => (string) $admin['email'],
];
$profileImagePath = (string) ($admin['profile_image_path'] ?? '');
$uploadedProfileImages = [];
$removeProfileImage = false;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $values['full_name'] = trim(inputString($_POST, 'full_name'));
    $values['email'] = trim(inputString($_POST, 'email'));
    $currentPassword = inputString($_POST, 'current_password');
    $newPassword = inputString($_POST, 'new_password');
    $passwordConfirmation = inputString($_POST, 'password_confirmation');
    $changePassword = $currentPassword !== '' || $newPassword !== '' || $passwordConfirmation !== '';
    $removeProfileImage = inputString($_POST, 'remove_profile_image') === '1';

    try {
        $uploadedProfileImages = uploadedImageFiles('profile_image');
    } catch (RuntimeException $exception) {
        $errors[] = $exception->getMessage();
    }
    if ($uploadedProfileImages !== [] && $removeProfileImage) {
        $errors[] = 'Upload a new profile photo or remove the current one, not both.';
    }

    if ($values['full_name'] === '' || strlen($values['full_name']) > 160) {
        $errors[] = 'Enter a name of up to 160 characters.';
    }
    $email = filter_var($values['email'], FILTER_VALIDATE_EMAIL);
    if ($email === false || strlen($values['email']) > 254) {
        $errors[] = 'Enter a valid email address.';
    }

    if ($changePassword) {
        if ($currentPassword === '') {
            $errors[] = 'Enter your current password to change it.';
        }
        $passwordCharacters = preg_match_all('/./us', $newPassword);
        if ($passwordCharacters === false || $passwordCharacters < 12 || strlen($newPassword) > 72) {
            $errors[] = 'The new password needs at least 12 characters and can be no more than 72 bytes.';
        }
        if ($newPassword !== $passwordConfirmation) {
            $errors[] = 'The new password and confirmation do not match.';
        }
    }

    if ($errors === [] && $changePassword) {
        $statement = database()->prepare('SELECT password_hash FROM admin_users WHERE id = :id AND is_active = 1');
        $statement->execute(['id' => $admin['id']]);
        $passwordHash = $statement->fetchColumn();
        if (!is_string($passwordHash) || !password_verify($currentPassword, $passwordHash)) {
            $errors[] = 'Your current password is incorrect.';
        }
    }

    if ($errors === []) {
        $storedProfileImagePath = null;
        try {
            if ($uploadedProfileImages !== []) {
                $storedProfileImagePath = storeUploadedImage($uploadedProfileImages[0], 'profiles');
            }
            $updatedProfileImagePath = $storedProfileImagePath
                ?? ($removeProfileImage ? null : $profileImagePath);
            if ($changePassword) {
                $statement = database()->prepare(
                    'UPDATE admin_users SET full_name = :full_name, email = :email, password_hash = :password_hash,
                     profile_image_path = :profile_image_path WHERE id = :id'
                );
                $statement->execute([
                    'full_name' => $values['full_name'],
                    'email' => $email,
                    'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                    'profile_image_path' => $updatedProfileImagePath,
                    'id' => $admin['id'],
                ]);
            } else {
                $statement = database()->prepare(
                    'UPDATE admin_users SET full_name = :full_name, email = :email,
                     profile_image_path = :profile_image_path WHERE id = :id'
                );
                $statement->execute([
                    'full_name' => $values['full_name'],
                    'email' => $email,
                    'profile_image_path' => $updatedProfileImagePath,
                    'id' => $admin['id'],
                ]);
            }
            if (($storedProfileImagePath !== null || $removeProfileImage) && $profileImagePath !== '') {
                removeUploadedImage($profileImagePath);
            }
            setFlash('success', 'Your admin profile has been updated.');
            redirect('profile.php');
        } catch (PDOException $exception) {
            if ($storedProfileImagePath !== null) {
                removeUploadedImage($storedProfileImagePath);
            }
            if ($exception->getCode() === '23000' || (string) $exception->getCode() === '19') {
                $errors[] = 'That email address is already used by another admin account.';
            } else {
                error_log('Auraliya admin profile update failed for admin ' . $admin['id'] . ': ' . $exception->getMessage());
                $errors[] = 'We could not update your profile just now. Please try again.';
            }
        } catch (RuntimeException $exception) {
            if ($storedProfileImagePath !== null) {
                removeUploadedImage($storedProfileImagePath);
            }
            $errors[] = $exception->getMessage();
        }
    }
}

renderAdminStart('Admin profile', 'profile');
?>
<section class="admin-page-heading">
    <div><span class="eyebrow">YOUR ACCOUNT</span><h1>Admin profile</h1><p>Update your name, sign-in email, or password.</p></div>
</section>
<section class="admin-panel admin-form-panel">
    <?php if ($errors !== []): ?><div class="admin-alert error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post" enctype="multipart/form-data" action="profile.php">
        <?= csrfField() ?>
        <div class="admin-form-grid">
            <div class="admin-profile-photo-editor full-width">
                <div class="admin-profile-photo-preview">
                    <img id="profile-image-preview" src="<?= $profileImagePath !== '' ? '../' . e($profileImagePath) : '../assets/images/favicon.svg' ?>" alt="Admin profile photo preview" <?= $profileImagePath === '' ? 'hidden' : '' ?>>
                    <span id="profile-image-placeholder" <?= $profileImagePath !== '' ? 'hidden' : '' ?>><?= e(strtoupper(substr($values['full_name'], 0, 1))) ?></span>
                </div>
                <div class="admin-form-field">
                    <label for="profile-image">Profile picture</label>
                    <input id="profile-image" name="profile_image" type="file" accept="image/jpeg,image/png,image/webp">
                    <span class="admin-muted">JPEG, PNG, or WebP; smaller than 4 MB and no larger than 8,000 × 8,000 pixels.</span>
                    <?php if ($profileImagePath !== ''): ?><label class="admin-profile-remove"><input id="remove-profile-image" type="checkbox" name="remove_profile_image" value="1"> Remove current profile picture</label><?php endif; ?>
                </div>
            </div>
            <div class="admin-form-field"><label for="full-name">Full name</label><input id="full-name" name="full_name" value="<?= e($values['full_name']) ?>" maxlength="160" autocomplete="name" required></div>
            <div class="admin-form-field"><label for="email">Email address</label><input id="email" name="email" type="email" value="<?= e($values['email']) ?>" maxlength="254" autocomplete="email" required></div>
            <div class="admin-form-field full-width"><label for="current-password">Current password <span>Required to change your password</span></label><input id="current-password" name="current_password" type="password" maxlength="72" autocomplete="current-password"></div>
            <div class="admin-form-field"><label for="new-password">New password</label><input id="new-password" name="new_password" type="password" minlength="12" maxlength="72" autocomplete="new-password"><span class="admin-muted">At least 12 characters; leave blank to keep your current password.</span></div>
            <div class="admin-form-field"><label for="password-confirmation">Confirm new password</label><input id="password-confirmation" name="password_confirmation" type="password" minlength="12" maxlength="72" autocomplete="new-password"></div>
        </div>
        <div class="admin-form-actions"><button class="admin-primary-button" type="submit"><i class="bi bi-check2" aria-hidden="true"></i> Save profile</button></div>
    </form>
</section>
<script src="../assets/js/admin-profile.js" defer></script>
<?php renderAdminEnd(); ?>
