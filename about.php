<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$page = contentPage('about');
if ($page === null) {
    http_response_code(404);
}

renderSiteStart($page ? (string) $page['title'] : 'Our story');
?>
<main class="content-page container section-space">
    <div class="page-intro">
        <span class="eyebrow">A LITTLE ISLAND HELLO</span>
        <h1><?= e($page['title'] ?? 'Our story') ?></h1>
    </div>
    <?php if ($page !== null): ?>
        <div class="cms-page-body"><?= nl2br(e($page['body'])) ?></div>
    <?php else: ?>
        <p>Our story is taking shape. Please visit the <a href="shop.php">collection</a> in the meantime.</p>
    <?php endif; ?>
</main>
<?php renderSiteFooter(); ?>
