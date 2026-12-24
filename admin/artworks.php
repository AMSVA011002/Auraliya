<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-layout.php';
require_once __DIR__ . '/../includes/media.php';

$admin = requireAdmin();
$errors = [];
$newArtworkName = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = inputString($_POST, 'action');

    if ($action === 'add' || $action === 'update') {
        $name = trim(inputString($_POST, 'name'));
        $newArtworkName = $action === 'add' ? $name : '';
        $artworkId = $action === 'update' ? filter_var(inputString($_POST, 'id'), FILTER_VALIDATE_INT) : null;
        $artwork = null;
        if ($action === 'update') {
            if ($artworkId === false || $artworkId === null || $artworkId < 1) {
                $errors[] = 'Choose a valid artwork to update.';
            } else {
                $statement = database()->prepare('SELECT id, image_path FROM product_artworks WHERE id = :id');
                $statement->execute(['id' => $artworkId]);
                $artwork = $statement->fetch();
                if ($artwork === false) {
                    $errors[] = 'That artwork could not be found.';
                }
            }
        }
        if ($name === '' || strlen($name) > 120) {
            $errors[] = 'Enter an artwork name of up to 120 characters.';
        }

        $uploadedArtwork = [];
        try {
            $uploadedArtwork = uploadedImageFiles('image');
        } catch (RuntimeException $exception) {
            $errors[] = $exception->getMessage();
        }
        if ($action === 'add' && $uploadedArtwork === []) {
            $errors[] = 'Choose an image to add to the artwork library.';
        }

        if ($errors === []) {
            $storedPath = null;
            $pdo = database();
            try {
                if ($uploadedArtwork !== []) {
                    $storedPath = storeUploadedImage($uploadedArtwork[0], 'products');
                }
                if ($action === 'add') {
                    $pdo->prepare(
                        'INSERT INTO product_artworks (name, image_path) VALUES (:name, :image_path)'
                    )->execute(['name' => $name, 'image_path' => $storedPath]);
                } else {
                    $imagePath = $storedPath ?? (string) $artwork['image_path'];
                    $pdo->beginTransaction();
                    $pdo->prepare(
                        'UPDATE product_artworks SET name = :name, image_path = :image_path WHERE id = :id'
                    )->execute(['name' => $name, 'image_path' => $imagePath, 'id' => $artworkId]);
                    if ($storedPath !== null) {
                        $pdo->prepare('UPDATE products SET image_path = :new_path, updated_at = CURRENT_TIMESTAMP WHERE image_path = :old_path')
                            ->execute(['new_path' => $storedPath, 'old_path' => $artwork['image_path']]);
                        $pdo->prepare('UPDATE product_images SET image_path = :new_path WHERE image_path = :old_path')
                            ->execute(['new_path' => $storedPath, 'old_path' => $artwork['image_path']]);
                    }
                    $pdo->commit();
                    if ($storedPath !== null) {
                        try {
                            removeUploadedProductImageIfUnused($pdo, (string) $artwork['image_path']);
                        } catch (PDOException $exception) {
                            error_log('Auraliya replaced artwork cleanup failed for admin ' . $admin['id'] . ': ' . $exception->getMessage());
                        }
                    }
                }
                setFlash('success', $action === 'add' ? 'Artwork has been added to the library.' : 'Artwork has been updated.');
                redirect('artworks.php');
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($storedPath !== null) {
                    removeUploadedImage($storedPath);
                }
                error_log('Auraliya artwork save failed for admin ' . $admin['id'] . ': ' . $exception->getMessage());
                $errors[] = 'We could not save this artwork just now.';
            } catch (RuntimeException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($storedPath !== null) {
                    removeUploadedImage($storedPath);
                }
                $errors[] = $exception->getMessage();
            }
        }
    } elseif ($action === 'delete') {
        $artworkId = filter_var(inputString($_POST, 'id'), FILTER_VALIDATE_INT);
        if ($artworkId === false || $artworkId === null || $artworkId < 1) {
            $errors[] = 'Choose valid artwork to remove.';
        } else {
            $statement = database()->prepare('SELECT id, image_path FROM product_artworks WHERE id = :id');
            $statement->execute(['id' => $artworkId]);
            $artwork = $statement->fetch();
            if ($artwork === false) {
                $errors[] = 'That artwork could not be found.';
            } else {
                $pdo = database();
                try {
                    $pdo->beginTransaction();
                    $productUses = $pdo->prepare('SELECT COUNT(*) FROM products WHERE image_path = :image_path');
                    $productUses->execute(['image_path' => $artwork['image_path']]);
                    $galleryUses = $pdo->prepare('SELECT COUNT(*) FROM product_images WHERE image_path = :image_path');
                    $galleryUses->execute(['image_path' => $artwork['image_path']]);
                    if ((int) $productUses->fetchColumn() > 0 || (int) $galleryUses->fetchColumn() > 0) {
                        $pdo->rollBack();
                        $errors[] = 'This artwork is used by products. Replace or remove those product images before deleting it.';
                    } else {
                        $pdo->prepare('DELETE FROM product_artworks WHERE id = :id')->execute(['id' => $artworkId]);
                        $pdo->commit();
                        try {
                            removeUploadedProductImageIfUnused($pdo, (string) $artwork['image_path']);
                        } catch (PDOException $exception) {
                            error_log('Auraliya removed artwork cleanup failed for admin ' . $admin['id'] . ': ' . $exception->getMessage());
                        }
                        setFlash('success', 'Artwork has been removed from the library.');
                        redirect('artworks.php');
                    }
                } catch (PDOException $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Auraliya artwork removal failed for admin ' . $admin['id'] . ': ' . $exception->getMessage());
                    $errors[] = 'We could not remove this artwork just now.';
                }
            }
        }
    } else {
        $errors[] = 'That artwork action was not recognized.';
    }
}

$search = trim(inputString($_GET, 'q'));
$artworkSql =
    'SELECT a.id, a.name, a.image_path,
        (SELECT COUNT(*) FROM products p WHERE p.image_path = a.image_path) AS product_uses,
        (SELECT COUNT(*) FROM product_images i WHERE i.image_path = a.image_path) AS gallery_uses
     FROM product_artworks a';
$artworkParameters = [];
if ($search !== '') {
    $artworkSql .= ' WHERE a.name LIKE :name_search';
    $artworkParameters['name_search'] = '%' . $search . '%';
}
$artworkSql .= ' ORDER BY a.name, a.id';
$artworkStatement = database()->prepare($artworkSql);
$artworkStatement->execute($artworkParameters);
$artworks = $artworkStatement->fetchAll();

renderAdminStart('Artwork library', 'artworks');
?>
<section class="admin-page-heading">
    <div><span class="eyebrow">PRODUCT CATALOG</span><h1>Artwork library</h1><p>Add reusable product artwork, replace its image, or rename it. Artwork in use cannot be removed.</p></div>
</section>
<section class="admin-panel admin-form-panel">
    <div class="admin-panel-heading"><div><h2>Add artwork</h2></div></div>
    <?php if ($errors !== []): ?><div class="admin-alert error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post" enctype="multipart/form-data" action="artworks.php">
        <?= csrfField() ?><input type="hidden" name="action" value="add">
        <div class="admin-form-grid">
            <div class="admin-form-field"><label for="new-artwork-name">Artwork name</label><input id="new-artwork-name" name="name" value="<?= e($newArtworkName) ?>" maxlength="120" required></div>
            <div class="admin-form-field"><label for="new-artwork-image">Artwork image</label><input id="new-artwork-image" name="image" type="file" accept="image/jpeg,image/png,image/webp" required><span class="admin-muted">JPEG, PNG, or WebP; smaller than 4 MB and no larger than 8,000 × 8,000 pixels.</span></div>
        </div>
        <div class="admin-form-actions"><button class="admin-primary-button" type="submit"><i class="bi bi-plus-lg" aria-hidden="true"></i> Add artwork</button></div>
    </form>
</section>
<section class="admin-panel">
    <div class="admin-panel-heading">
        <div><h2>Artwork library <span class="admin-count"><?= count($artworks) ?></span></h2></div>
        <form class="admin-search" method="get" action="artworks.php" autocomplete="off"><label class="visually-hidden" for="artworkSearch">Search artwork</label><input id="artworkSearch" name="q" data-auto-search autocomplete="off" value="<?= e($search) ?>" placeholder="Search artwork (3+ chars)" maxlength="120"><button type="button" data-clear-search aria-label="Clear search" hidden><i class="bi bi-x-lg" aria-hidden="true"></i></button><button type="submit" aria-label="Search"><i class="bi bi-search" aria-hidden="true"></i></button></form>
    </div>
</section>
<section class="admin-artwork-library-grid">
    <?php if ($artworks === []): ?><div class="admin-panel admin-empty"><i class="bi bi-images" aria-hidden="true"></i><p><?= $search === '' ? 'Your artwork library is empty.' : 'No artwork matched your search.' ?></p></div><?php endif; ?>
    <?php foreach ($artworks as $artwork): ?>
        <article class="admin-panel admin-artwork-library-card">
            <img src="../<?= e($artwork['image_path']) ?>" alt="<?= e($artwork['name']) ?>" loading="lazy">
            <form method="post" enctype="multipart/form-data" action="artworks.php">
                <?= csrfField() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= (int) $artwork['id'] ?>">
                <div class="admin-form-field"><label for="artwork-name-<?= (int) $artwork['id'] ?>">Artwork name</label><input id="artwork-name-<?= (int) $artwork['id'] ?>" name="name" value="<?= e($artwork['name']) ?>" maxlength="120" required></div>
                <div class="admin-form-field"><label for="artwork-image-<?= (int) $artwork['id'] ?>">Replace image <span>Optional</span></label><input id="artwork-image-<?= (int) $artwork['id'] ?>" name="image" type="file" accept="image/jpeg,image/png,image/webp"><span class="admin-muted">Leave blank to keep this image.</span></div>
                <button class="admin-secondary-button" type="submit">Save artwork</button>
            </form>
            <div class="admin-artwork-library-footer">
                <span class="admin-muted"><?= (int) $artwork['product_uses'] + (int) $artwork['gallery_uses'] > 0 ? 'In use by products' : 'Not currently used' ?></span>
                <form method="post" action="artworks.php">
                    <?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $artwork['id'] ?>">
                    <button class="table-action danger" type="submit" <?= (int) $artwork['product_uses'] + (int) $artwork['gallery_uses'] > 0 ? 'disabled' : '' ?>>Remove</button>
                </form>
            </div>
        </article>
    <?php endforeach; ?>
</section>
<?php renderAdminEnd(); ?>
