<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$slug = inputString($_GET, 'slug');
$allowedPages = ['privacy', 'terms', 'shipping', 'returns'];
if (!in_array($slug, $allowedPages, true)) {
    http_response_code(404);
    $page = null;
} else {
    $page = contentPage($slug);
}
if ($page === null) {
    http_response_code(404);
}

renderSiteStart($page ? (string) $page['title'] : 'Page not found');
?>
<main class="content-page container section-space">
    <?php if ($page === null): ?>
        <div class="empty-state"><span aria-hidden="true">✳</span><h1>This page is not here just yet.</h1><a class="button button-dark" href="index.php">Back to Auraliya Luxe</a></div>
    <?php else: ?>
        <div class="page-intro"><span class="eyebrow">THE IMPORTANT LITTLE DETAILS</span><h1><?= e($page['title']) ?></h1></div>
        <div class="cms-page-body"><?= nl2br(e($page['body'])) ?></div>
    <?php endif; ?>
</main>
<?php renderSiteFooter(); ?>
