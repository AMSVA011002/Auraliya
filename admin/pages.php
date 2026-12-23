<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-layout.php';
requireAdmin();

$pageNames = [
    'about' => 'Our story',
    'privacy' => 'Privacy policy',
    'terms' => 'Terms of service',
    'shipping' => 'Shipping policy',
    'returns' => 'Returns & exchanges',
];
$slug = inputString($_GET, 'slug');
if (!isset($pageNames[$slug])) {
    $slug = 'about';
}
$errors = [];
$page = contentPage($slug);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $submittedSlug = inputString($_POST, 'slug');
    $title = trim(inputString($_POST, 'title'));
    $body = trim(inputString($_POST, 'body'));
    if (!isset($pageNames[$submittedSlug]) || $submittedSlug !== $slug) {
        $errors[] = 'Choose a valid content page.';
    }
    if ($title === '' || strlen($title) > 120) {
        $errors[] = 'Enter a page title of up to 120 characters.';
    }
    if ($body === '' || strlen($body) > 20000) {
        $errors[] = 'Page content must be between 1 and 20,000 characters.';
    }

    if ($errors === []) {
        try {
            $statement = database()->prepare('UPDATE content_pages SET title = :title, body = :body, updated_at = CURRENT_TIMESTAMP WHERE slug = :slug');
            $statement->execute(['title' => $title, 'body' => $body, 'slug' => $slug]);
            if ($statement->rowCount() === 0 && contentPage($slug) === null) {
                $errors[] = 'That page could not be found.';
            } else {
                setFlash('success', $pageNames[$slug] . ' has been saved.');
                redirect('pages.php?slug=' . rawurlencode($slug));
            }
        } catch (PDOException $exception) {
            error_log('Auraliya content page update failed: ' . $exception->getMessage());
            $errors[] = 'We could not save this page just now.';
        }
    }
    $page = ['slug' => $slug, 'title' => $title, 'body' => $body];
}

renderAdminStart('Content pages', 'pages');
?>
<section class="admin-page-heading"><div><span class="eyebrow">WORDS FROM THE ISLAND</span><h1>Content pages</h1><p>Edit the about page and your customer-facing policies.</p></div></section>
<section class="admin-panel admin-form-panel">
    <nav class="admin-page-tabs" aria-label="Choose a page">
        <?php foreach ($pageNames as $pageSlug => $pageLabel): ?><a class="<?= $slug === $pageSlug ? 'active' : '' ?>" href="pages.php?slug=<?= e($pageSlug) ?>"><?= e($pageLabel) ?></a><?php endforeach; ?>
    </nav>
    <?php if (in_array($slug, ['privacy', 'terms', 'shipping', 'returns'], true)): ?><div class="admin-alert" role="note">Starter policy text is a draft template, not legal advice. Replace it with terms reviewed for your business before publishing.</div><?php endif; ?>
    <?php if ($errors !== []): ?><div class="admin-alert error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <?php if ($page === null): ?>
        <p>This page has not been initialized. Run the latest database schema or migration.</p>
    <?php else: ?>
        <form method="post" action="pages.php?slug=<?= e($slug) ?>">
            <?= csrfField() ?><input type="hidden" name="slug" value="<?= e($slug) ?>">
            <div class="admin-form-field"><label for="title">Page title</label><input id="title" name="title" maxlength="120" value="<?= e($page['title']) ?>" required></div>
            <div class="admin-form-field"><label for="body">Page content <span>Plain text; line breaks are preserved</span></label><textarea id="body" name="body" rows="18" maxlength="20000" required><?= e($page['body']) ?></textarea></div>
            <div class="admin-form-actions"><button class="admin-primary-button" type="submit"><i class="bi bi-check2" aria-hidden="true"></i> Save page</button></div>
        </form>
    <?php endif; ?>
</section>
<?php renderAdminEnd(); ?>
