<?php
$productId = (int) $product['id'];
$inStock = (int) $product['stock_quantity'] > 0;
$galleryImages = $product['gallery_images'] ?? [(string) $product['image_path']];
$tone = match ($product['category']) {
    'Apparel' => 'sage',
    'Accessories' => 'rose',
    'Home' => 'sand',
    default => 'lavender',
};
?>
<div class="col-6 col-lg-3 product-column" data-category="<?= e($product['category']) ?>"<?php if (array_key_exists('home_latest', $product)): ?> data-home-latest="<?= $product['home_latest'] ? '1' : '0' ?>"<?= $product['home_latest'] ? '' : ' hidden' ?><?php endif; ?>>
    <article class="product-card">
        <div class="product-image-wrap <?= e($tone) ?><?= count($galleryImages) > 1 ? ' product-card-gallery' : '' ?>"<?php if (count($galleryImages) > 1): ?> data-gallery-images="<?= e(json_encode($galleryImages, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>" data-product-name="<?= e($product['name']) ?>"<?php endif; ?>>
            <a class="product-image-link" href="product.php?id=<?= $productId ?>" aria-label="View <?= e($product['name']) ?>">
                <img src="<?= e($galleryImages[0]) ?>" alt="<?= e($product['name']) ?>" loading="lazy" data-gallery-image>
            </a>
            <?php if (count($galleryImages) > 1): ?>
                <button class="product-gallery-arrow product-gallery-previous" type="button" aria-label="Previous image of <?= e($product['name']) ?>"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
                <span class="product-gallery-count" aria-live="polite">1 / <?= count($galleryImages) ?></span>
                <button class="product-gallery-arrow product-gallery-next" type="button" aria-label="Next image of <?= e($product['name']) ?>"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
            <?php endif; ?>
            <?php if ($product['badge'] !== ''): ?>
                <span class="product-badge"><?= e($product['badge']) ?></span>
            <?php endif; ?>
            <?php if (!$inStock): ?>
                <span class="product-stock-label">Sold out</span>
            <?php endif; ?>
            <?php if ($inStock): ?>
                <button class="quick-add" type="button" data-product-id="<?= $productId ?>" aria-label="Add <?= e($product['name']) ?> to your bag"><i class="bi bi-plus-lg" aria-hidden="true"></i></button>
            <?php endif; ?>
        </div>
        <div class="product-info">
            <div class="product-title-line">
                <h3><a href="product.php?id=<?= $productId ?>"><?= e($product['name']) ?></a></h3>
                <span><?= e(moneyLkr((int) $product['price_lkr'])) ?></span>
            </div>
            <p><?= e($product['description']) ?></p>
        </div>
    </article>
</div>
