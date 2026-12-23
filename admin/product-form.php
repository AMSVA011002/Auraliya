<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-layout.php';
$admin = requireAdmin();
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

$values = $product ?? [
    'sku' => '', 'name' => '', 'category' => 'Apparel', 'description' => '',
    'image_path' => allowedProductImages()[0], 'badge' => '', 'price_lkr' => '',
    'stock_quantity' => 0, 'is_featured' => 0, 'is_active' => 1,
];
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $values = [
        'sku' => strtoupper(trim(inputString($_POST, 'sku'))),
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
    $price = filter_var($values['price_lkr'], FILTER_VALIDATE_INT);
    $stock = filter_var($values['stock_quantity'], FILTER_VALIDATE_INT);
    if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,63}$/', $values['sku'])) $errors[] = 'SKU must use 2–64 letters, numbers, dashes, or underscores.';
    if ($values['name'] === '' || strlen($values['name']) > 160) $errors[] = 'Enter a product name of up to 160 characters.';
    if (!in_array($values['category'], ['Apparel', 'Accessories', 'Home'], true)) $errors[] = 'Choose a category from the list.';
    if ($values['description'] === '' || strlen($values['description']) > 4000) $errors[] = 'Enter a product description of up to 4,000 characters.';
    if ($product === null && !in_array($values['image_path'], allowedProductImages(), true)) $errors[] = 'Choose an image from the approved product artwork.';
    if ($values['badge'] !== '' && strlen($values['badge']) > 32) $errors[] = 'Badges must be 32 characters or fewer.';
    if ($price === false || $price < 1 || $price > 20000000) $errors[] = 'Price must be between LKR 1 and LKR 20,000,000.';
    if ($stock === false || $stock < 0 || $stock > 100000) $errors[] = 'Stock must be a whole number between 0 and 100,000.';

    if ($errors === []) {
        try {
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
                $pdo->prepare(
                    'INSERT INTO product_images (product_id, image_path, sort_order, is_cover) VALUES (:product_id, :image_path, 0, 1)'
                )->execute(['product_id' => $productId, 'image_path' => $values['image_path']]);
            } else {
                $parameters['id'] = $product['id'];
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
            if ($exception->getCode() === '23000' || (string) $exception->getCode() === '19') {
                $errors[] = 'That SKU is already in use. Choose a unique SKU.';
            } else {
                error_log('Auraliya product save failed for admin ' . $admin['id'] . ': ' . $exception->getMessage());
                $errors[] = 'We could not save this product just now. Please try again.';
            }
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
    <form method="post" action="product-form.php<?= $product !== null ? '?id=' . (int) $product['id'] : '' ?>">
        <?= csrfField() ?>
        <?php if ($product !== null): ?><input type="hidden" name="id" value="<?= (int) $product['id'] ?>"><?php endif; ?>
        <div class="admin-form-grid">
            <div class="admin-form-field"><label for="sku">SKU</label><input id="sku" name="sku" value="<?= e($values['sku']) ?>" maxlength="64" required></div>
            <div class="admin-form-field"><label for="name">Product name</label><input id="name" name="name" value="<?= e($values['name']) ?>" maxlength="160" required></div>
            <div class="admin-form-field"><label for="category">Category</label><select id="category" name="category"><?php foreach (['Apparel', 'Accessories', 'Home'] as $category): ?><option value="<?= e($category) ?>" <?= $values['category'] === $category ? 'selected' : '' ?>><?= e($category) ?></option><?php endforeach; ?></select></div>
            <div class="admin-form-field"><label for="price">Price (LKR)</label><input id="price" name="price_lkr" type="number" min="1" max="20000000" step="1" value="<?= e($values['price_lkr']) ?>" required></div>
            <div class="admin-form-field"><label for="stock">Stock quantity</label><input id="stock" name="stock_quantity" type="number" min="0" max="100000" step="1" value="<?= e($values['stock_quantity']) ?>" required></div>
            <div class="admin-form-field"><label for="badge">Small badge <span>Optional</span></label><input id="badge" name="badge" value="<?= e($values['badge']) ?>" maxlength="32" placeholder="Bestseller, New..."></div>
            <div class="admin-form-field full-width"><label for="description">Description</label><textarea id="description" name="description" rows="4" maxlength="4000" required><?= e($values['description']) ?></textarea></div>
            <?php if ($product === null): ?>
                <div class="admin-form-field"><label for="image">Cover artwork</label><select id="image" name="image_path"><?php foreach (allowedProductImages() as $image): ?><option value="<?= e($image) ?>" <?= $values['image_path'] === $image ? 'selected' : '' ?>><?= e(ucwords(str_replace(['assets/images/', '.svg', '-'], ['', '', ' '], $image))) ?></option><?php endforeach; ?></select></div>
            <?php else: ?>
                <div class="admin-form-field"><label>Product images</label><a class="admin-secondary-button" href="product-images.php?id=<?= (int) $product['id'] ?>">Manage product gallery</a></div>
            <?php endif; ?>
            <div class="admin-form-field admin-checks"><label><input type="checkbox" name="is_featured" value="1" <?= (int) $values['is_featured'] === 1 ? 'checked' : '' ?>> Feature this product on the homepage</label><label><input type="checkbox" name="is_active" value="1" <?= (int) $values['is_active'] === 1 ? 'checked' : '' ?>> Show this product in the storefront</label></div>
        </div>
        <div class="admin-form-actions"><a class="admin-secondary-button" href="products.php">Cancel</a><button class="admin-primary-button" type="submit"><i class="bi bi-check2" aria-hidden="true"></i> Save product</button></div>
    </form>
</section>
<?php renderAdminEnd(); ?>
