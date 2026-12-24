<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-layout.php';
require_once __DIR__ . '/../includes/media.php';
$admin = requireAdmin();

function productSkuForName(string $name): string
{
    $slug = preg_replace('/[^A-Z0-9]+/', '-', strtoupper(trim($name)));
    $slug = trim((string) $slug, '-');
    $base = 'SKU-' . ($slug === '' ? 'PRODUCT' : $slug);
    $statement = database()->prepare('SELECT 1 FROM products WHERE sku = :sku');

    for ($suffix = 1; ; $suffix++) {
        $suffixText = $suffix === 1 ? '' : '-' . $suffix;
        $candidate = substr($base, 0, 64 - strlen($suffixText)) . $suffixText;
        $statement->execute(['sku' => $candidate]);
        if ($statement->fetchColumn() === false) {
            return $candidate;
        }
    }
}

$idInput = array_key_exists('id', $_GET)
    ? inputString($_GET, 'id')
    : (array_key_exists('id', $_POST) ? inputString($_POST, 'id') : null);
$id = $idInput === null ? null : filter_var($idInput, FILTER_VALIDATE_INT);
if ($idInput !== null && ($id === false || $id < 1)) {
    setFlash('error', 'That product link was not valid.');
    redirect('products.php');
}
$product = null;
if ($id !== null) {
    $statement = database()->prepare('SELECT * FROM products WHERE id = :id');
    $statement->execute(['id' => $id]);
    $product = $statement->fetch() ?: null;
    if ($product === null) {
        setFlash('error', 'That product could not be found.');
        redirect('products.php');
    }
}

$categories = productCategories();
$artworks = productArtworks();
$existingSkus = $product === null
    ? array_column(database()->query('SELECT sku FROM products')->fetchAll(), 'sku')
    : [];
$artworkPaths = array_column($artworks, 'image_path');
$defaultCategory = in_array('Apparel', $categories, true) ? 'Apparel' : ($categories[0] ?? '');
$defaultArtworkPath = in_array('assets/images/kandy-wrap.svg', $artworkPaths, true)
    ? 'assets/images/kandy-wrap.svg'
    : ($artworkPaths[0] ?? '');

$currentImageCount = 0;
if ($product !== null) {
    $countStatement = database()->prepare('SELECT COUNT(*) FROM product_images WHERE product_id = :product_id');
    $countStatement->execute(['product_id' => $product['id']]);
    $currentImageCount = (int) $countStatement->fetchColumn();
}
$availableImageSlots = max(0, MAX_PRODUCT_IMAGES - $currentImageCount);

$values = $product ?? [
    'sku' => '', 'name' => '', 'category' => $defaultCategory, 'description' => '',
    'image_path' => $defaultArtworkPath, 'badge' => '', 'price_lkr' => '',
    'stock_quantity' => 0, 'is_featured' => 0, 'is_active' => 1,
];
if ($product === null) {
    $values['sku'] = productSkuForName('');
}
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $values = [
        'sku' => $product === null ? '' : (string) $product['sku'],
        'name' => trim(inputString($_POST, 'name')),
        'category' => trim(inputString($_POST, 'category')),
        'description' => trim(inputString($_POST, 'description')),
        'image_path' => $product === null ? inputString($_POST, 'image_path') : (string) $product['image_path'],
        'badge' => trim(inputString($_POST, 'badge')),
        'price_lkr' => trim(inputString($_POST, 'price_lkr')),
        'stock_quantity' => trim(inputString($_POST, 'stock_quantity')),
        'is_featured' => inputString($_POST, 'is_featured') === '1' ? 1 : 0,
        'is_active' => inputString($_POST, 'is_active') === '1' ? 1 : 0,
    ];
    $uploadedImages = [];
    try {
        $uploadedImages = uploadedImageFiles('images', true);
    } catch (RuntimeException $exception) {
        $errors[] = $exception->getMessage();
    }
    $coverImageIndex = 0;
    if ($uploadedImages !== []) {
        $coverSelection = $_POST['cover_image'] ?? '';
        if (!is_string($coverSelection)) {
            $errors[] = 'Choose one uploaded image to use as the cover.';
        } elseif ($coverSelection !== '') {
            $validatedCoverIndex = filter_var($coverSelection, FILTER_VALIDATE_INT);
            if ($validatedCoverIndex === false || $validatedCoverIndex < 0 || $validatedCoverIndex >= count($uploadedImages)) {
                $errors[] = 'Choose a cover image from the uploaded files.';
            } else {
                $coverImageIndex = $validatedCoverIndex;
            }
        }
        if (count($uploadedImages) > $availableImageSlots) {
            $errors[] = 'You can upload at most ' . $availableImageSlots . ' more image' . ($availableImageSlots === 1 ? '' : 's') . ' for this product.';
        }
    }
    $price = filter_var($values['price_lkr'], FILTER_VALIDATE_INT);
    $stock = filter_var($values['stock_quantity'], FILTER_VALIDATE_INT);
    if ($values['name'] === '' || strlen($values['name']) > 160) $errors[] = 'Enter a product name of up to 160 characters.';
    if ($product === null) {
        $values['sku'] = productSkuForName(strlen($values['name']) <= 160 ? $values['name'] : '');
    }
    if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,63}$/', $values['sku'])) $errors[] = 'A valid product SKU could not be generated.';
    if (!in_array($values['category'], $categories, true)) $errors[] = 'Choose a category from the managed category list.';
    if ($values['description'] === '' || strlen($values['description']) > 4000) $errors[] = 'Enter a product description of up to 4,000 characters.';
    if ($product === null && $uploadedImages === [] && !in_array($values['image_path'], $artworkPaths, true)) {
        $errors[] = 'Choose artwork from the library or upload product images.';
    }
    if ($values['badge'] !== '' && strlen($values['badge']) > 32) $errors[] = 'Badges must be 32 characters or fewer.';
    if ($price === false || $price < 1 || $price > 20000000) $errors[] = 'Price must be between LKR 1 and LKR 20,000,000.';
    if ($stock === false || $stock < 0 || $stock > 100000) $errors[] = 'Stock must be a whole number between 0 and 100,000.';

    if ($errors === []) {
        $storedImagePaths = [];
        try {
            if ($uploadedImages !== []) {
                foreach ($uploadedImages as $index => $uploadedImage) {
                    $storedImagePaths[] = storeUploadedProductImage(
                        $uploadedImage,
                        $values['sku'],
                        $values['name'],
                        $currentImageCount + $index + 1
                    );
                }
                $values['image_path'] = $storedImagePaths[$coverImageIndex];
            }
            $parameters = [
                'sku' => $values['sku'], 'name' => $values['name'], 'category' => $values['category'],
                'description' => $values['description'], 'image_path' => $values['image_path'],
                'badge' => $values['badge'], 'price_lkr' => $price, 'stock_quantity' => $stock,
                'is_featured' => $values['is_featured'], 'is_active' => $values['is_active'],
            ];
            $pdo = database();
            $pdo->beginTransaction();
            if ($product === null) {
                $statement = database()->prepare(
                    'INSERT INTO products (sku, name, category, description, image_path, badge, price_lkr, stock_quantity, is_featured, is_active)
                     VALUES (:sku, :name, :category, :description, :image_path, :badge, :price_lkr, :stock_quantity, :is_featured, :is_active)'
                );
                $statement->execute($parameters);
                $productId = (int) $pdo->lastInsertId();
                if ($storedImagePaths === []) {
                    $pdo->prepare(
                        'INSERT INTO product_images (product_id, image_path, sort_order, is_cover) VALUES (:product_id, :image_path, 0, 1)'
                    )->execute(['product_id' => $productId, 'image_path' => $values['image_path']]);
                } else {
                    $insertImage = $pdo->prepare(
                        'INSERT INTO product_images (product_id, image_path, sort_order, is_cover)
                         VALUES (:product_id, :image_path, :sort_order, :is_cover)'
                    );
                    foreach ($storedImagePaths as $index => $imagePath) {
                        $insertImage->execute([
                            'product_id' => $productId,
                            'image_path' => $imagePath,
                            'sort_order' => $index,
                            'is_cover' => $index === $coverImageIndex ? 1 : 0,
                        ]);
                    }
                }
            } else {
                if ($storedImagePaths !== []) {
                    $pdo->prepare('UPDATE product_images SET is_cover = 0 WHERE product_id = :product_id')
                        ->execute(['product_id' => $product['id']]);
                    $positionStatement = $pdo->prepare(
                        'SELECT COALESCE(MAX(sort_order), -1) FROM product_images WHERE product_id = :product_id'
                    );
                    $positionStatement->execute(['product_id' => $product['id']]);
                    $position = (int) $positionStatement->fetchColumn() + 1;
                    $insertImage = $pdo->prepare(
                        'INSERT INTO product_images (product_id, image_path, sort_order, is_cover)
                         VALUES (:product_id, :image_path, :sort_order, :is_cover)'
                    );
                    foreach ($storedImagePaths as $index => $imagePath) {
                        $insertImage->execute([
                            'product_id' => $product['id'],
                            'image_path' => $imagePath,
                            'sort_order' => $position + $index,
                            'is_cover' => $index === $coverImageIndex ? 1 : 0,
                        ]);
                    }
                }
                $parameters['id'] = $product['id'];
                $parameters['image_path'] = $storedImagePaths !== []
                    ? $storedImagePaths[$coverImageIndex]
                    : (string) $product['image_path'];
                $statement = database()->prepare(
                    'UPDATE products SET sku = :sku, name = :name, category = :category, description = :description,
                     image_path = :image_path, badge = :badge, price_lkr = :price_lkr, stock_quantity = :stock_quantity,
                     is_featured = :is_featured, is_active = :is_active, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
                );
                $statement->execute($parameters);
            }
            $pdo->commit();
            setFlash('success', $product === null ? 'Your new product is ready for the collection.' : 'Product details have been saved.');
            redirect('products.php');
        } catch (PDOException $exception) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            foreach ($storedImagePaths as $storedImagePath) {
                removeUploadedImage($storedImagePath);
                $values['image_path'] = $product === null
                    ? inputString($_POST, 'image_path')
                    : (string) $product['image_path'];
            }
            if ($exception->getCode() === '23000' || (string) $exception->getCode() === '19') {
                if ($product === null) {
                    $values['sku'] = productSkuForName($values['name']);
                    $errors[] = 'Another product was saved at the same time. The next available SKU is shown below; save again to continue.';
                } else {
                    $errors[] = 'That SKU is already in use. The product could not be saved.';
                }
            } else {
                error_log('Auraliya product save failed for admin ' . $admin['id'] . ': ' . $exception->getMessage());
                $errors[] = 'We could not save this product just now. Please try again.';
            }
        } catch (RuntimeException $exception) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            foreach ($storedImagePaths as $storedImagePath) {
                removeUploadedImage($storedImagePath);
                $values['image_path'] = $product === null
                    ? inputString($_POST, 'image_path')
                    : (string) $product['image_path'];
            }
            $errors[] = $exception->getMessage();
        }
    }
}

renderAdminStart($product === null ? 'Add product' : 'Edit product', 'products');
?>
<section class="admin-page-heading">
    <div><a class="admin-back-link" href="products.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to products</a><h1><?= $product === null ? 'Add a little loveliness.' : 'Edit your product.' ?></h1><p>Keep product details and inventory up to date.</p></div>
</section>
<section class="admin-panel admin-form-panel">
    <?php if ($errors !== []): ?><div class="admin-alert error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post" enctype="multipart/form-data" action="product-form.php<?= $product !== null ? '?id=' . (int) $product['id'] : '' ?>">
        <?= csrfField() ?>
        <?php if ($product !== null): ?><input type="hidden" name="id" value="<?= (int) $product['id'] ?>"><?php endif; ?>
        <div class="admin-form-grid">
            <div class="admin-form-field"><label for="sku">SKU</label><input id="sku" data-auto-generate="<?= $product === null ? 'true' : 'false' ?>" data-existing-skus="<?= e(json_encode($existingSkus, JSON_THROW_ON_ERROR)) ?>" value="<?= e($values['sku']) ?>" readonly aria-describedby="sku-hint"><span class="admin-muted" id="sku-hint"><?= $product === null ? 'Generated from the product name. A number is added if needed to keep it unique.' : 'SKU stays fixed after the product is created.' ?></span></div>
            <div class="admin-form-field"><label for="name">Product name</label><input id="name" name="name" value="<?= e($values['name']) ?>" maxlength="160" required></div>
            <div class="admin-form-field"><label for="category">Category</label><select id="category" name="category" <?= $categories === [] ? 'disabled' : '' ?>><?php foreach ($categories as $category): ?><option value="<?= e($category) ?>" <?= $values['category'] === $category ? 'selected' : '' ?>><?= e($category) ?></option><?php endforeach; ?></select><a class="admin-text-link" href="categories.php">Manage categories</a></div>
            <div class="admin-form-field"><label for="price">Price (LKR)</label><input id="price" name="price_lkr" type="number" min="1" max="20000000" step="1" value="<?= e($values['price_lkr']) ?>" required></div>
            <div class="admin-form-field"><label for="stock">Stock quantity</label><input id="stock" name="stock_quantity" type="number" min="0" max="100000" step="1" value="<?= e($values['stock_quantity']) ?>" required></div>
            <div class="admin-form-field"><label for="badge">Small badge <span>Optional</span></label><input id="badge" name="badge" value="<?= e($values['badge']) ?>" maxlength="32" placeholder="Bestseller, New..."></div>
            <div class="admin-form-field full-width"><label for="description">Description</label><textarea id="description" name="description" rows="4" maxlength="4000" required><?= e($values['description']) ?></textarea></div>
            <div class="admin-form-field full-width">
                <label for="image-upload">Upload product images <span>Optional · <?= $availableImageSlots ?> slots available</span></label>
                <input id="image-upload" name="images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple data-max-files="<?= $availableImageSlots ?>" <?= $availableImageSlots === 0 ? 'disabled' : '' ?>>
                <span class="admin-muted"><?= $availableImageSlots > 0 ? 'Select up to ' . $availableImageSlots . ' JPEG, PNG, or WebP images. Each must be smaller than 4 MB and no larger than 8,000 × 8,000 pixels. Choose one as the cover below.' : 'This product has reached the 20-image limit. Remove an image from its gallery before uploading more.' ?></span>
                <div id="image-selection-status" class="admin-muted" aria-live="polite"></div>
                <button id="clear-image-selection" class="admin-secondary-button" type="button" hidden>Clear selected images</button>
                <div id="uploaded-image-previews" class="admin-upload-preview-grid" role="radiogroup" aria-label="Choose the cover image from selected uploads"></div>
            </div>
            <?php if ($product === null): ?>
                <div class="admin-form-field"><label for="image-artwork">Use library artwork <span>if not uploading</span></label><select id="image-artwork" name="image_path" <?= $artworks === [] ? 'disabled' : '' ?>><?php foreach ($artworks as $artwork): ?><option value="<?= e($artwork['image_path']) ?>" <?= $values['image_path'] === $artwork['image_path'] ? 'selected' : '' ?>><?= e($artwork['name']) ?></option><?php endforeach; ?><?php if ($artworks === []): ?><option value="">No artwork is available</option><?php endif; ?></select><a class="admin-text-link" href="artworks.php">Manage artwork library</a></div>
            <?php else: ?>
                <div class="admin-form-field"><label>Product images</label><a class="admin-secondary-button" href="product-images.php?id=<?= (int) $product['id'] ?>">Manage product gallery</a></div>
            <?php endif; ?>
            <div class="admin-form-field full-width"><span class="admin-muted">Selected cover image preview</span><div class="admin-product-image-preview"><img id="image-preview" src="<?= $values['image_path'] !== '' ? '../' . e($values['image_path']) : '../assets/images/favicon.svg' ?>" alt="<?= e($values['name'] !== '' ? $values['name'] : 'Product cover preview') ?>"></div></div>
            <div class="admin-form-field admin-checks"><label><input type="checkbox" name="is_featured" value="1" <?= (int) $values['is_featured'] === 1 ? 'checked' : '' ?>> Feature this product on the homepage</label><label><input type="checkbox" name="is_active" value="1" <?= (int) $values['is_active'] === 1 ? 'checked' : '' ?>> Show this product in the storefront</label></div>
        </div>
        <div class="admin-form-actions"><a class="admin-secondary-button" href="products.php">Cancel</a><button class="admin-primary-button" type="submit"><i class="bi bi-check2" aria-hidden="true"></i> Save product</button></div>
    </form>
</section>
<script src="../assets/js/admin-product-form.js" defer></script>
<?php renderAdminEnd(); ?>
