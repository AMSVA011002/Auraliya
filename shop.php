<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$categoryRows = database()->query('SELECT DISTINCT category FROM products WHERE is_active = 1 ORDER BY category')->fetchAll();
$categories = array_column($categoryRows, 'category');
$requestedCategory = trim(inputString($_GET, 'category'));
$category = in_array($requestedCategory, $categories, true) ? $requestedCategory : null;
$search = trim(inputString($_GET, 'q'));
$minPriceRaw = trim(inputString($_GET, 'min_price'));
$maxPriceRaw = trim(inputString($_GET, 'max_price'));
$minPrice = $minPriceRaw === '' ? null : filter_var($minPriceRaw, FILTER_VALIDATE_INT);
$maxPrice = $maxPriceRaw === '' ? null : filter_var($maxPriceRaw, FILTER_VALIDATE_INT);
$filterError = '';
if (($minPriceRaw !== '' && ($minPrice === false || $minPrice < 0))
    || ($maxPriceRaw !== '' && ($maxPrice === false || $maxPrice < 0))) {
    $filterError = 'Enter a valid whole-number price range in LKR.';
    $minPrice = $maxPrice = null;
}
if ($minPrice !== null && $maxPrice !== null && $minPrice > $maxPrice) {
    $filterError = 'The minimum price must not exceed the maximum price.';
    $minPrice = $maxPrice = null;
}
$inStock = inputString($_GET, 'in_stock') === '1';
$sort = inputString($_GET, 'sort');
$sortOptions = ['featured', 'newest', 'price_asc', 'price_desc', 'name'];
if (!in_array($sort, $sortOptions, true)) {
    $sort = 'featured';
}
$products = activeProducts($category, $search, null, $minPrice, $maxPrice, $inStock, $sort, true);

renderSiteStart('Shop the Collection', 'Browse handcrafted Sri Lankan batik clothing, accessories, and homewares.');
?>
<main class="content-page container section-space">
    <div class="page-intro">
        <span class="eyebrow">THE AURALIYA EDIT</span>
        <h1>A little something <em>lovely.</em></h1>
        <p>Every piece is made in small batches by local hands, inspired by the colours and stories of our island.</p>
    </div>
    <div class="shop-toolbar">
        <span><?= count($products) ?> <?= count($products) === 1 ? 'little find' : 'little finds' ?></span>
        <a class="text-link" href="shop.php">Clear all filters</a>
    </div>
    <form class="shop-filters" method="get" action="shop.php" autocomplete="off">
        <div class="shop-filter-field shop-search-field">
            <label for="shopSearch">Search</label>
            <div class="shop-search-control">
                <input id="shopSearch" name="q" type="search" data-auto-search autocomplete="off" value="<?= e($search) ?>" placeholder="Name or SKU (3+ characters)" maxlength="100">
                <button class="shop-search-clear" type="button" data-clear-search aria-label="Clear search" hidden><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            </div>
        </div>
        <div class="shop-filter-field">
            <label for="shopCategory">Category</label>
            <select id="shopCategory" name="category"><option value="">All categories</option><?php foreach ($categories as $itemCategory): ?><option value="<?= e($itemCategory) ?>" <?= $category === $itemCategory ? 'selected' : '' ?>><?= e($itemCategory) ?></option><?php endforeach; ?></select>
        </div>
        <div class="shop-filter-field">
            <label for="minPrice">Minimum LKR</label>
            <input id="minPrice" name="min_price" type="number" min="0" step="1" value="<?= e($minPriceRaw) ?>" placeholder="Any">
        </div>
        <div class="shop-filter-field">
            <label for="maxPrice">Maximum LKR</label>
            <input id="maxPrice" name="max_price" type="number" min="0" step="1" value="<?= e($maxPriceRaw) ?>" placeholder="Any">
        </div>
        <div class="shop-filter-field">
            <label for="shopSort">Sort by</label>
            <select id="shopSort" name="sort">
                <option value="featured" <?= $sort === 'featured' ? 'selected' : '' ?>>Featured</option>
                <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest</option>
                <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: low to high</option>
                <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: high to low</option>
                <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>Name</option>
            </select>
        </div>
        <label class="shop-stock-filter"><input type="checkbox" name="in_stock" value="1" <?= $inStock ? 'checked' : '' ?>> In stock only</label>
        <button class="button button-dark" type="submit">Apply filters <i class="bi bi-sliders" aria-hidden="true"></i></button>
    </form>
    <?php if ($filterError !== ''): ?><p class="form-alert" role="alert"><?= e($filterError) ?></p><?php endif; ?>
    <div class="row g-4 product-grid">
        <?php foreach ($products as $product): ?>
            <?php require __DIR__ . '/includes/product-card.php'; ?>
        <?php endforeach; ?>
    </div>
    <?php if ($products === []): ?>
        <div class="empty-state"><span aria-hidden="true">✳</span><h2>Nothing here just yet.</h2><p>Try another search or explore all the good things.</p><a class="button button-dark" href="shop.php">See the full collection</a></div>
    <?php endif; ?>
</main>
<?php renderSiteFooter(); ?>
