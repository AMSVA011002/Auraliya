<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-layout.php';
requireAdmin();

$fields = [
    'announcement_text' => ['Announcement bar', 250],
    'hero_line_1' => ['Hero heading — first line', 120],
    'hero_line_2' => ['Hero heading — second line', 120],
    'hero_emphasis' => ['Hero heading — highlighted line', 120],
    'hero_description' => ['Hero introduction', 500],
    'story_heading_1' => ['Story heading — first line', 120],
    'story_heading_emphasis' => ['Story heading — highlighted line', 120],
    'story_description' => ['Story introduction', 1000],
    'promotion_heading_1' => ['Newsletter heading — first line', 120],
    'promotion_heading_emphasis' => ['Newsletter heading — highlighted line', 120],
    'promotion_description' => ['Newsletter introduction', 500],
    'contact_email' => ['Contact email', 254],
    'contact_phone' => ['Contact phone', 30],
    'contact_address' => ['Business address', 300],
    'instagram_url' => ['Instagram URL', 500],
    'facebook_url' => ['Facebook URL', 500],
    'x_url' => ['X profile URL', 500],
];
$values = [];
foreach ($fields as $key => $_) {
    $values[$key] = storeSetting($key);
}
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    foreach ($fields as $key => [$label, $maximum]) {
        $value = trim(inputString($_POST, $key));
        if (strlen($value) > $maximum) {
            $errors[] = $label . ' must be ' . $maximum . ' characters or fewer.';
        }
        $values[$key] = $value;
    }
    if (filter_var($values['contact_email'], FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = 'Enter a valid contact email address.';
    }
    foreach (['instagram_url', 'facebook_url', 'x_url'] as $key) {
        if ($values[$key] !== '') {
            $parts = parse_url($values[$key]);
            if (filter_var($values[$key], FILTER_VALIDATE_URL) === false || !is_array($parts)
                || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
                $errors[] = 'Social profile links must be valid HTTPS URLs.';
                break;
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
            foreach ($values as $key => $value) {
                $exists->execute(['setting_key' => $key]);
                $statement = $exists->fetchColumn() === false ? $insert : $update;
                $statement->execute(['setting_key' => $key, 'setting_value' => $value]);
            }
            $pdo->commit();
            setFlash('success', 'Storefront settings have been saved.');
            redirect('settings.php');
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Auraliya storefront settings update failed: ' . $exception->getMessage());
            $errors[] = 'We could not save these settings just now.';
        }
    }
}

renderAdminStart('Store settings', 'settings');
?>
<section class="admin-page-heading"><div><span class="eyebrow">YOUR STORE, YOUR STORY</span><h1>Store settings</h1><p>Update the storefront message, homepage copy, and public contact links.</p></div></section>
<section class="admin-panel admin-form-panel">
    <?php if ($errors !== []): ?><div class="admin-alert error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post" action="settings.php">
        <?= csrfField() ?>
        <div class="admin-form-grid">
            <?php foreach ($fields as $key => [$label, $maximum]): ?>
                <?php $required = !in_array($key, ['instagram_url', 'facebook_url', 'x_url'], true); ?>
                <div class="admin-form-field <?= in_array($key, ['hero_description', 'story_description', 'promotion_description', 'contact_address', 'announcement_text'], true) ? 'full-width' : '' ?>">
                    <label for="<?= e($key) ?>"><?= e($label) ?></label>
                    <?php if (in_array($key, ['hero_description', 'story_description', 'promotion_description', 'contact_address', 'announcement_text'], true)): ?>
                        <textarea id="<?= e($key) ?>" name="<?= e($key) ?>" rows="3" maxlength="<?= $maximum ?>" <?= $required ? 'required' : '' ?>><?= e($values[$key]) ?></textarea>
                    <?php else: ?>
                        <input id="<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e($values[$key]) ?>" maxlength="<?= $maximum ?>" <?= $required ? 'required' : '' ?>>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="admin-form-actions"><button class="admin-primary-button" type="submit"><i class="bi bi-check2" aria-hidden="true"></i> Save storefront settings</button></div>
    </form>
</section>
<?php renderAdminEnd(); ?>
