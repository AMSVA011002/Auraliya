<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$id = filter_var(inputString($_GET, 'id'), FILTER_VALIDATE_INT);
$product = $id !== false && $id !== null && $id > 0 ? productById($id) : null;
$images = $product === null ? [] : productImages((int) $product['id']);
if ($product === null) {
    http_response_code(404);
}

renderSiteStart($product ? (string) $product['name'] : 'Piece not found');
?>
<main class="content-page container section-space">
    <?php if ($product === null): ?>
        <div class="empty-state"><span aria-hidden="true">✳</span><h1>That piece has wandered off.</h1><p>Let’s find you something lovely from the collection.</p><a class="button button-dark" href="shop.php">Explore the collection</a></div>
    <?php else: ?>
        <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="index.php">Home</a><i class="bi bi-chevron-right" aria-hidden="true"></i><a href="shop.php">Shop</a><i class="bi bi-chevron-right" aria-hidden="true"></i><span><?= e($product['name']) ?></span></nav>
        <div class="product-detail">
            <div class="product-detail-gallery">
                <?php foreach ($images as $index => $image): ?>
                    <figure class="<?= $index === 0 ? 'product-detail-cover' : '' ?>">
                        <img src="<?= e($image['image_path']) ?>" alt="<?= e($product['name']) ?><?= $index === 0 ? '' : ' — view ' . ($index + 1) ?>" loading="<?= $index === 0 ? 'eager' : 'lazy' ?>">
                        <?php if ($index === 0 && $product['badge'] !== ''): ?><span class="product-badge"><?= e($product['badge']) ?></span><?php endif; ?>
                    </figure>
                <?php endforeach; ?>
            </div>
            <div class="product-detail-copy">
                <span class="eyebrow"><?= e(strtoupper((string) $product['category'])) ?> · MADE IN SRI LANKA</span>
                <h1><?= e($product['name']) ?></h1>
                <p class="product-detail-price"><?= e(moneyLkr((int) $product['price_lkr'])) ?></p>
                <p class="product-detail-description"><?= e($product['description']) ?></p>
                <p class="stock-note <?= (int) $product['stock_quantity'] > 0 ? 'in-stock' : 'out-of-stock' ?>">
                    <i class="bi bi-circle-fill" aria-hidden="true"></i>
                    <?= (int) $product['stock_quantity'] > 0 ? 'Made in a small batch · ' . (int) $product['stock_quantity'] . ' available' : 'This piece has sold out for now' ?>
                </p>
                <?php if ((int) $product['stock_quantity'] > 0): ?>
                    <button class="button button-dark product-detail-add quick-add" type="button" data-product-id="<?= (int) $product['id'] ?>">Add to your bag <i class="bi bi-bag" aria-hidden="true"></i></button>
                <?php else: ?>
                    <button class="button button-dark product-detail-add" type="button" disabled>Currently unavailable</button>
                <?php endif; ?>
                <div class="product-promise">
                    <p><i class="bi bi-truck" aria-hidden="true"></i> Complimentary island-wide delivery over LKR 15,000</p>
                    <p><i class="bi bi-heart" aria-hidden="true"></i> Thoughtfully made by local artisans</p>
                    <p><i class="bi bi-chat-dots" aria-hidden="true"></i> We’ll contact you to confirm your order</p>
                </div>
                <div class="product-description-detail"><h2>A little more about this piece</h2><p><?= e($product['description']) ?> Each piece is made by hand, so subtle differences in pattern and colour make yours uniquely yours.</p></div>
            </div>
        </div>
    <?php endif; ?>
</main>
<?php renderSiteFooter(); ?>
