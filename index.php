<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$categories = productCategories();
$categoryLabels = ['Apparel' => 'Wear it', 'Accessories' => 'Take it along', 'Home' => 'Make it home'];
$latestProducts = activeProducts(limit: 40, sort: 'newest', includeGallery: true);
$productsById = [];
foreach ($latestProducts as $product) {
    $product['home_latest'] = true;
    $productsById[(int) $product['id']] = $product;
}
foreach ($categories as $category) {
    foreach (activeProducts(category: $category, limit: 40, sort: 'newest', includeGallery: true) as $product) {
        $productId = (int) $product['id'];
        if (!array_key_exists($productId, $productsById)) {
            $product['home_latest'] = false;
            $productsById[$productId] = $product;
        }
    }
}
$products = array_values($productsById);
renderSiteStart('Sri Lankan Batik · Handcrafted Island Style', 'Discover thoughtfully made Sri Lankan batik at Auraliya Luxe. Wear a little island sunshine.');
?>
<main>
    <section class="hero-section container">
        <div class="hero-copy">
            <span class="eyebrow"><span class="eyebrow-line"></span> SMALL BATCH. SOULFULLY MADE.</span>
            <h1><?= e(storeSetting('hero_line_1', 'A little island,')) ?><br> <?= e(storeSetting('hero_line_2', 'woven into')) ?> <em><?= e(storeSetting('hero_emphasis', 'every thread.')) ?></em></h1>
            <p><?= e(storeSetting('hero_description', 'Handcrafted Sri Lankan batik for slow mornings, sunlit afternoons, and all the beautiful in-betweens.')) ?></p>
            <a class="button button-dark" href="shop.php">Find your sunshine <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
            <div class="hero-note">
                <span class="note-avatars" aria-hidden="true"><i></i><i></i><i></i></span>
                <span>Made in small batches, by local hands</span>
            </div>
        </div>
        <div class="hero-art" aria-label="A Sri Lankan artisan hand-painting a traditional batik cloth">
            <div class="hero-main-image"></div>
            <div class="hero-sticker"><span>100%</span><small>island<br>made</small></div>
            <div class="hero-caption"><span>01 — 04</span><span>THE ISLAND EDIT</span></div>
        </div>
        <span class="hero-decoration" aria-hidden="true">a little<br>batik magic</span>
    </section>

    <section class="values-strip" aria-label="Our values">
        <div class="container values-inner">
            <span><i class="bi bi-flower1" aria-hidden="true"></i> Made by hand, always</span>
            <span><i class="bi bi-sun" aria-hidden="true"></i> Inspired by the island</span>
            <span><i class="bi bi-heart" aria-hidden="true"></i> Made to be treasured</span>
        </div>
    </section>

    <section class="shop-section section-space container" id="shop">
        <div class="section-heading">
            <div>
                <span class="eyebrow">A LITTLE SOMETHING LOVELY</span>
                <h2>Pieces to make<br class="d-md-none"> <em>you feel at home.</em></h2>
            </div>
            <a href="shop.php" class="text-link explore-collection-link">Explore the collection <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
        </div>

        <div class="category-pills" role="group" aria-label="Filter products by category">
            <button class="category-pill active" type="button" data-filter-all="true">All the good things</button>
            <?php foreach ($categories as $category): ?>
                <?php $categoryLabel = $categoryLabels[$category] ?? $category; ?>
                <button class="category-pill" type="button" data-filter="<?= e($category) ?>"><?= e($categoryLabel) ?></button>
            <?php endforeach; ?>
        </div>

        <div class="row g-4 product-grid" id="productGrid">
            <?php foreach ($products as $product): ?>
                <?php require __DIR__ . '/includes/product-card.php'; ?>
            <?php endforeach; ?>
        </div>
        <?php if ($products === []): ?>
            <p class="empty-state">Our next little collection is on its way.</p>
        <?php endif; ?>
    </section>

    <section class="story-section" id="our-story">
        <div class="container story-inner">
            <div class="story-photo" role="img" aria-label="A maker at work creating a hand-dyed textile"></div>
            <div class="story-copy">
                <span class="eyebrow">NOT JUST A PRINT. A PIECE OF US.</span>
                <h2><?= e(storeSetting('story_heading_1', 'Made slowly.')) ?><br><em><?= e(storeSetting('story_heading_emphasis', 'Meant to stay.')) ?></em></h2>
                <p><?= e(storeSetting('story_description', 'In little workshops across our island, makers draw with wax, dip into colour, and create something no machine ever could. Every curve tells a story. Every piece carries a little bit of home.')) ?></p>
                <a class="button button-outline" href="about.php">Get to know our craft <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
                <span class="story-signature">From our island, with love <span aria-hidden="true">♡</span></span>
            </div>
        </div>
    </section>

    <section class="promotion-section section-space container" id="promotions">
        <div class="promotion-card">
            <div class="promotion-copy">
                <span class="eyebrow">A LITTLE NOTE FROM THE ISLAND</span>
                <h2><?= e(storeSetting('promotion_heading_1', 'Good things,')) ?><br><em><?= e(storeSetting('promotion_heading_emphasis', 'delivered gently.')) ?></em></h2>
                <p><?= e(storeSetting('promotion_description', 'Join our list for first dibs on new batik drops, little island stories, and the occasional treat just for you.')) ?></p>
                <form id="newsletterForm" class="newsletter-form">
                    <label class="visually-hidden" for="newsletterEmail">Your email address</label>
                    <input id="newsletterEmail" name="email" type="email" placeholder="Your email address" autocomplete="email" maxlength="254" required>
                    <button type="submit" aria-label="Subscribe to the newsletter"><i class="bi bi-arrow-right" aria-hidden="true"></i></button>
                </form>
                <p class="form-feedback" id="newsletterFeedback" aria-live="polite"></p>
                <small>No noise, just the nice things. Unsubscribe whenever.</small>
            </div>
            <div class="promotion-art">
                <div class="promotion-image"></div>
                <div class="promotion-stamp">A LITTLE<br>MORE<br><span>sunshine</span></div>
            </div>
        </div>
    </section>
</main>
<?php renderSiteFooter(); ?>
