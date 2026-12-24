<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-layout.php';

$admin = requireAdmin();
$errors = [];
$nameValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = inputString($_POST, 'action');
    $nameValue = trim(inputString($_POST, 'name'));
    $oldName = trim(inputString($_POST, 'old_name'));

    if ($action === 'add' || $action === 'update') {
        if ($nameValue === '' || strlen($nameValue) > 60) {
            $errors[] = 'Enter a category name of up to 60 characters.';
        }
    } elseif ($action === 'delete' && $oldName === '') {
        $errors[] = 'Choose a category to remove.';
    } elseif (!in_array($action, ['add', 'update', 'delete'], true)) {
        $errors[] = 'That category action was not recognized.';
    }

    $existingCategories = productCategories();
    if ($errors === [] && $action === 'add') {
        foreach ($existingCategories as $existingCategory) {
            if (strcasecmp($existingCategory, $nameValue) === 0) {
                $errors[] = 'A category with that name already exists.';
                break;
            }
        }
        if ($errors === []) {
            try {
                database()->prepare('INSERT INTO product_categories (name) VALUES (:name)')
                    ->execute(['name' => $nameValue]);
                setFlash('success', 'The category has been added.');
                redirect('categories.php');
            } catch (PDOException $exception) {
                if ($exception->getCode() === '23000' || (string) $exception->getCode() === '19') {
                    $errors[] = 'A category with that name already exists.';
                } else {
                    error_log('Auraliya category creation failed for admin ' . $admin['id'] . ': ' . $exception->getMessage());
                    $errors[] = 'We could not add this category just now.';
                }
            }
        }
    } elseif ($errors === [] && $action === 'update') {
        if (!in_array($oldName, $existingCategories, true)) {
            $errors[] = 'That category could not be found.';
        }
        foreach ($existingCategories as $existingCategory) {
            if ($existingCategory !== $oldName && strcasecmp($existingCategory, $nameValue) === 0) {
                $errors[] = 'A category with that name already exists.';
                break;
            }
        }
        if ($errors === []) {
            $pdo = database();
            try {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE products SET category = :new_name, updated_at = CURRENT_TIMESTAMP WHERE category = :old_name')
                    ->execute(['new_name' => $nameValue, 'old_name' => $oldName]);
                if ($oldName !== $nameValue && strcasecmp($oldName, $nameValue) === 0) {
                    // MySQL's case-insensitive primary key requires a temporary value for case-only renames.
                    $temporaryName = '__category_rename_' . bin2hex(random_bytes(16));
                    $pdo->prepare('UPDATE product_categories SET name = :temporary_name WHERE name = :old_name')
                        ->execute(['temporary_name' => $temporaryName, 'old_name' => $oldName]);
                    $pdo->prepare('UPDATE product_categories SET name = :new_name WHERE name = :temporary_name')
                        ->execute(['new_name' => $nameValue, 'temporary_name' => $temporaryName]);
                } else {
                    $pdo->prepare('UPDATE product_categories SET name = :new_name WHERE name = :old_name')
                        ->execute(['new_name' => $nameValue, 'old_name' => $oldName]);
                }
                $pdo->commit();
                setFlash('success', 'The category and its products have been updated.');
                redirect('categories.php');
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($exception->getCode() === '23000' || (string) $exception->getCode() === '19') {
                    $errors[] = 'A category with that name already exists.';
                } else {
                    error_log('Auraliya category update failed for admin ' . $admin['id'] . ': ' . $exception->getMessage());
                    $errors[] = 'We could not update this category just now.';
                }
            }
        }
    } elseif ($errors === [] && $action === 'delete') {
        if (!in_array($oldName, $existingCategories, true)) {
            $errors[] = 'That category could not be found.';
        } elseif (count($existingCategories) <= 1) {
            $errors[] = 'Keep at least one product category.';
        } else {
            $count = database()->prepare('SELECT COUNT(*) FROM products WHERE category = :name');
            $count->execute(['name' => $oldName]);
            if ((int) $count->fetchColumn() > 0) {
                $errors[] = 'Move this category’s products to another category before removing it.';
            } else {
                try {
                    database()->prepare('DELETE FROM product_categories WHERE name = :name')
                        ->execute(['name' => $oldName]);
                    setFlash('success', 'The category has been removed.');
                    redirect('categories.php');
                } catch (PDOException $exception) {
                    error_log('Auraliya category removal failed for admin ' . $admin['id'] . ': ' . $exception->getMessage());
                    $errors[] = 'We could not remove this category just now.';
                }
            }
        }
    }
}

$search = trim(inputString($_GET, 'q'));
$categoryStatement = database()->prepare(
    'SELECT c.name, c.created_at, COUNT(p.id) AS product_count
     FROM product_categories c
     LEFT JOIN products p ON p.category = c.name
     WHERE c.name LIKE :name_search
     GROUP BY c.name, c.created_at
     ORDER BY c.name'
);
$categoryStatement->execute(['name_search' => '%' . $search . '%']);
$categories = $categoryStatement->fetchAll();

renderAdminStart('Categories', 'categories');
?>
<section class="admin-page-heading">
    <div><span class="eyebrow">PRODUCT CATALOG</span><h1>Categories</h1><p>Add or rename product categories. Move products before removing a category that is in use.</p></div>
</section>
<section class="admin-panel admin-form-panel">
    <div class="admin-panel-heading"><div><h2>Add a category</h2></div></div>
    <?php if ($errors !== []): ?><div class="admin-alert error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post" action="categories.php">
        <?= csrfField() ?><input type="hidden" name="action" value="add">
        <div class="admin-form-field"><label for="new-category">Category name</label><input id="new-category" name="name" value="<?= e($nameValue) ?>" maxlength="60" required></div>
        <div class="admin-form-actions"><button class="admin-primary-button" type="submit"><i class="bi bi-plus-lg" aria-hidden="true"></i> Add category</button></div>
    </form>
</section>
<section class="admin-panel">
    <div class="admin-panel-heading">
        <div><h2>Manage categories <span class="admin-count"><?= count($categories) ?></span></h2></div>
        <form class="admin-search" method="get" action="categories.php" autocomplete="off"><label class="visually-hidden" for="categorySearch">Search categories</label><input id="categorySearch" name="q" data-auto-search autocomplete="off" value="<?= e($search) ?>" placeholder="Search category (3+ chars)" maxlength="60"><button type="button" data-clear-search aria-label="Clear search" hidden><i class="bi bi-x-lg" aria-hidden="true"></i></button><button type="submit" aria-label="Search"><i class="bi bi-search" aria-hidden="true"></i></button></form>
    </div>
    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead><tr><th>Category</th><th>Products</th><th>Actions</th></tr></thead>
            <tbody>
                <?php foreach ($categories as $index => $category): ?>
                    <tr>
                        <td>
                            <form method="post" action="categories.php" class="admin-category-edit">
                                <?= csrfField() ?><input type="hidden" name="action" value="update"><input type="hidden" name="old_name" value="<?= e($category['name']) ?>">
                                <label class="visually-hidden" for="category-<?= $index ?>">Category name</label>
                                <input id="category-<?= $index ?>" name="name" value="<?= e($category['name']) ?>" maxlength="60" required>
                                <button class="table-action" type="submit">Save name</button>
                            </form>
                        </td>
                        <td><?= (int) $category['product_count'] ?></td>
                        <td>
                            <form method="post" action="categories.php">
                                <?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="old_name" value="<?= e($category['name']) ?>">
                                <button class="table-action danger" type="submit" <?= (int) $category['product_count'] > 0 || count($categories) <= 1 ? 'disabled' : '' ?>>Remove</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php renderAdminEnd(); ?>
