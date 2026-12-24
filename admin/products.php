<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-layout.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $id = filter_var(inputString($_POST, 'id'), FILTER_VALIDATE_INT);
    $active = inputString($_POST, 'activate') === '1';
    if ($id === false || $id === null || $id < 1) {
        setFlash('error', 'That product could not be found.');
    } else {
        $statement = database()->prepare('UPDATE products SET is_active = :active WHERE id = :id');
        $statement->execute(['active' => $active ? 1 : 0, 'id' => $id]);
        setFlash('success', $active ? 'Product returned to the collection.' : 'Product removed from the storefront.');
    }
    redirect('products.php');
}

$search = trim(inputString($_GET, 'q'));
$sql = 'SELECT id, sku, name, category, image_path, price_lkr, stock_quantity, is_active, is_featured FROM products';
$parameters = [];
if ($search !== '') {
    $sql .= ' WHERE name LIKE :name_search OR sku LIKE :sku_search';
    $parameters['name_search'] = '%' . $search . '%';
    $parameters['sku_search'] = '%' . $search . '%';
}
$sql .= ' ORDER BY is_active DESC, created_at DESC';
$statement = database()->prepare($sql);
$statement->execute($parameters);
$products = $statement->fetchAll();

renderAdminStart('Products', 'products');
?>
<section class="admin-page-heading">
    <div><span class="eyebrow">YOUR LITTLE COLLECTION</span><h1>Products</h1><p>Add, update, and curate the pieces in your storefront.</p></div>
    <a class="admin-primary-button" href="product-form.php"><i class="bi bi-plus-lg" aria-hidden="true"></i> Add a product</a>
</section>
<section class="admin-panel">
    <div class="admin-panel-heading"><div><h2>All products <span class="admin-count"><?= count($products) ?></span></h2></div>
        <form class="admin-search" method="get" action="products.php" autocomplete="off"><label class="visually-hidden" for="productSearch">Search products</label><input id="productSearch" name="q" data-auto-search autocomplete="off" value="<?= e($search) ?>" placeholder="Search name or SKU (3+ chars)" maxlength="100"><button type="button" data-clear-search aria-label="Clear search" hidden><i class="bi bi-x-lg" aria-hidden="true"></i></button><button type="submit" aria-label="Search"><i class="bi bi-search" aria-hidden="true"></i></button></form>
    </div>
    <?php if ($products === []): ?>
        <div class="admin-empty"><i class="bi bi-bag" aria-hidden="true"></i><p>No products found.</p><a href="product-form.php">Add your first product</a></div>
    <?php else: ?>
        <div class="admin-table-wrap"><table class="admin-table">
            <thead><tr><th>Product</th><th>Category</th><th>Price</th><th>Stock</th><th>Status</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($products as $product): ?>
                    <tr>
                        <td><div class="admin-product-cell"><img src="../<?= e($product['image_path']) ?>" alt=""><div><strong><?= e($product['name']) ?></strong><small><?= e($product['sku']) ?><?= (int) $product['is_featured'] === 1 ? ' · Featured' : '' ?></small></div></div></td>
                        <td><?= e($product['category']) ?></td>
                        <td><?= e(moneyLkr((int) $product['price_lkr'])) ?></td>
                        <td><?= (int) $product['stock_quantity'] ?></td>
                        <td><span class="status-pill <?= (int) $product['is_active'] === 1 ? 'status-confirmed' : 'status-cancelled' ?>"><?= (int) $product['is_active'] === 1 ? 'Active' : 'Archived' ?></span></td>
                        <td><div class="admin-row-actions"><a class="table-action" href="product-form.php?id=<?= (int) $product['id'] ?>">Edit</a><form method="post" action="products.php"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int) $product['id'] ?>"><input type="hidden" name="activate" value="<?= (int) $product['is_active'] === 1 ? '0' : '1' ?>"><button class="table-action" type="submit"><?= (int) $product['is_active'] === 1 ? 'Archive' : 'Restore' ?></button></form></div></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</section>
<?php renderAdminEnd(); ?>
