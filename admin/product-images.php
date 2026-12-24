<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-layout.php';
require_once __DIR__ . '/../includes/media.php';
requireAdmin();

$productId = filter_var(inputString($_GET, 'id'), FILTER_VALIDATE_INT);
if ($productId === false || $productId === null || $productId < 1) {
    setFlash('error', 'That product link was not valid.');
    redirect('products.php');
}
$productQuery = database()->prepare('SELECT id, sku, name, image_path FROM products WHERE id = :id');
$productQuery->execute(['id' => $productId]);
$product = $productQuery->fetch();
if ($product === false) {
    setFlash('error', 'That product could not be found.');
    redirect('products.php');
}

$imageCountStatement = database()->prepare('SELECT COUNT(*) FROM product_images WHERE product_id = :product_id');
$imageCountStatement->execute(['product_id' => $productId]);
if ((int) $imageCountStatement->fetchColumn() === 0) {
    try {
        database()->prepare(
            'INSERT INTO product_images (product_id, image_path, sort_order, is_cover)
             VALUES (:product_id, :image_path, 0, 1)'
        )->execute(['product_id' => $productId, 'image_path' => $product['image_path']]);
    } catch (PDOException $exception) {
        $imageCountStatement->execute(['product_id' => $productId]);
        if ((int) $imageCountStatement->fetchColumn() === 0) {
            error_log('Auraliya product gallery initialization failed: ' . $exception->getMessage());
            setFlash('error', 'We could not initialize this product gallery just now.');
            redirect('products.php');
        }
    }
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = inputString($_POST, 'action');
    $pdo = database();

    if ($action === 'upload') {
        $validated = [];
        $storedPaths = [];
        try {
            $validated = uploadedImageFiles('images', true);
            if ($validated === []) {
                throw new RuntimeException('Choose at least one JPEG, PNG, or WebP image to upload.');
            }
            $countStatement = $pdo->prepare('SELECT COUNT(*) FROM product_images WHERE product_id = :product_id');
            $countStatement->execute(['product_id' => $productId]);
            $existingCount = (int) $countStatement->fetchColumn();
            if ($existingCount + count($validated) > MAX_PRODUCT_IMAGES) {
                throw new RuntimeException('A product can have no more than 20 images. This product currently has ' . $existingCount . '.');
            }

            foreach ($validated as $index => $image) {
                $storedPaths[] = storeUploadedProductImage(
                    $image,
                    (string) $product['sku'],
                    (string) $product['name'],
                    $existingCount + $index + 1
                );
            }
            $pdo->beginTransaction();
            $positionStatement = $pdo->prepare('SELECT COALESCE(MAX(sort_order), -1) FROM product_images WHERE product_id = :product_id');
            $positionStatement->execute(['product_id' => $productId]);
            $position = (int) $positionStatement->fetchColumn() + 1;
            $insert = $pdo->prepare(
                'INSERT INTO product_images (product_id, image_path, sort_order, is_cover)
                 VALUES (:product_id, :image_path, :sort_order, 0)'
            );
            foreach ($storedPaths as $path) {
                $insert->execute(['product_id' => $productId, 'image_path' => $path, 'sort_order' => $position++]);
            }
            $pdo->commit();
            setFlash('success', count($storedPaths) . ' product image' . (count($storedPaths) === 1 ? '' : 's') . ' uploaded.');
            redirect('product-images.php?id=' . $productId);
        } catch (RuntimeException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            foreach ($storedPaths as $path) {
                removeUploadedImage($path);
            }
            $errors[] = $exception->getMessage();
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            foreach ($storedPaths as $path) {
                removeUploadedImage($path);
            }
            error_log('Auraliya product gallery upload failed: ' . $exception->getMessage());
            $errors[] = 'We could not save these images just now.';
        }
    } elseif ($action === 'library') {
        $artworkId = filter_var(inputString($_POST, 'artwork_id'), FILTER_VALIDATE_INT);
        if ($artworkId === false || $artworkId === null || $artworkId < 1) {
            $errors[] = 'Choose an artwork from the library.';
        } else {
            $artworkQuery = $pdo->prepare('SELECT image_path FROM product_artworks WHERE id = :id');
            $artworkQuery->execute(['id' => $artworkId]);
            $artworkPath = $artworkQuery->fetchColumn();
            if (!is_string($artworkPath)) {
                $errors[] = 'That artwork could not be found.';
            } else {
                $existingImageQuery = $pdo->prepare(
                    'SELECT id FROM product_images WHERE product_id = :product_id AND image_path = :image_path ORDER BY is_cover DESC, id LIMIT 1'
                );
                $existingImageQuery->execute(['product_id' => $productId, 'image_path' => $artworkPath]);
                $existingImageId = $existingImageQuery->fetchColumn();
                $countQuery = $pdo->prepare('SELECT COUNT(*) FROM product_images WHERE product_id = :product_id');
                $countQuery->execute(['product_id' => $productId]);
                if ($existingImageId === false && (int) $countQuery->fetchColumn() >= MAX_PRODUCT_IMAGES) {
                    $errors[] = 'This product already has the maximum of ' . MAX_PRODUCT_IMAGES . ' images.';
                } else {
                    try {
                        $pdo->beginTransaction();
                        $pdo->prepare('UPDATE product_images SET is_cover = 0 WHERE product_id = :product_id')
                            ->execute(['product_id' => $productId]);
                        if ($existingImageId !== false) {
                            $pdo->prepare('UPDATE product_images SET is_cover = 1 WHERE id = :id AND product_id = :product_id')
                                ->execute(['id' => $existingImageId, 'product_id' => $productId]);
                        } else {
                            $positionQuery = $pdo->prepare(
                                'SELECT COALESCE(MAX(sort_order), -1) FROM product_images WHERE product_id = :product_id'
                            );
                            $positionQuery->execute(['product_id' => $productId]);
                            $pdo->prepare(
                                'INSERT INTO product_images (product_id, image_path, sort_order, is_cover)
                                 VALUES (:product_id, :image_path, :sort_order, 1)'
                            )->execute([
                                'product_id' => $productId,
                                'image_path' => $artworkPath,
                                'sort_order' => (int) $positionQuery->fetchColumn() + 1,
                            ]);
                        }
                        $pdo->prepare('UPDATE products SET image_path = :image_path, updated_at = CURRENT_TIMESTAMP WHERE id = :id')
                            ->execute(['image_path' => $artworkPath, 'id' => $productId]);
                        $pdo->commit();
                        setFlash('success', 'Artwork from the library is now the product cover.');
                        redirect('product-images.php?id=' . $productId);
                    } catch (PDOException $exception) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        error_log('Auraliya library artwork assignment failed: ' . $exception->getMessage());
                        $errors[] = 'We could not assign that artwork just now.';
                    }
                }
            }
        }
    } elseif ($action === 'cover' || $action === 'delete') {
        $imageId = filter_var(inputString($_POST, 'image_id'), FILTER_VALIDATE_INT);
        if ($imageId === false || $imageId === null || $imageId < 1) {
            $errors[] = 'Choose a valid product image.';
        } else {
            $imageQuery = $pdo->prepare(
                'SELECT id, image_path, is_cover FROM product_images WHERE id = :id AND product_id = :product_id'
            );
            $imageQuery->execute(['id' => $imageId, 'product_id' => $productId]);
            $image = $imageQuery->fetch();
            if ($image === false) {
                $errors[] = 'That product image could not be found.';
            } elseif ($action === 'cover') {
                try {
                    $pdo->beginTransaction();
                    $pdo->prepare('UPDATE product_images SET is_cover = 0 WHERE product_id = :product_id')
                        ->execute(['product_id' => $productId]);
                    $pdo->prepare('UPDATE product_images SET is_cover = 1 WHERE id = :id AND product_id = :product_id')
                        ->execute(['id' => $imageId, 'product_id' => $productId]);
                    $pdo->prepare('UPDATE products SET image_path = :image_path, updated_at = CURRENT_TIMESTAMP WHERE id = :id')
                        ->execute(['image_path' => $image['image_path'], 'id' => $productId]);
                    $pdo->commit();
                    setFlash('success', 'Product cover image updated.');
                    redirect('product-images.php?id=' . $productId);
                } catch (PDOException $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Auraliya product cover update failed: ' . $exception->getMessage());
                    $errors[] = 'We could not update the cover image just now.';
                }
            } else {
                $countQuery = $pdo->prepare('SELECT COUNT(*) FROM product_images WHERE product_id = :product_id');
                $countQuery->execute(['product_id' => $productId]);
                if ((int) $countQuery->fetchColumn() <= 1) {
                    $errors[] = 'Keep at least one image in the product gallery.';
                } else {
                    try {
                        $pdo->beginTransaction();
                        $pdo->prepare('DELETE FROM product_images WHERE id = :id AND product_id = :product_id')
                            ->execute(['id' => $imageId, 'product_id' => $productId]);
                        $remainingQuery = $pdo->prepare(
                            'SELECT id, image_path, is_cover FROM product_images WHERE product_id = :product_id ORDER BY sort_order, id'
                        );
                        $remainingQuery->execute(['product_id' => $productId]);
                        $remaining = $remainingQuery->fetchAll();
                        if ((int) $image['is_cover'] === 1) {
                            $pdo->prepare('UPDATE product_images SET is_cover = 0 WHERE product_id = :product_id')
                                ->execute(['product_id' => $productId]);
                            $pdo->prepare('UPDATE product_images SET is_cover = 1 WHERE id = :id')
                                ->execute(['id' => $remaining[0]['id']]);
                            $pdo->prepare('UPDATE products SET image_path = :image_path, updated_at = CURRENT_TIMESTAMP WHERE id = :id')
                                ->execute(['image_path' => $remaining[0]['image_path'], 'id' => $productId]);
                        }
                        $pdo->prepare('UPDATE product_images SET sort_order = sort_order + 100 WHERE product_id = :product_id')
                            ->execute(['product_id' => $productId]);
                        $reorder = $pdo->prepare('UPDATE product_images SET sort_order = :sort_order WHERE id = :id');
                        foreach ($remaining as $index => $remainingImage) {
                            $reorder->execute(['sort_order' => $index, 'id' => $remainingImage['id']]);
                        }
                        $pdo->commit();
                        try {
                            removeUploadedProductImageIfUnused($pdo, (string) $image['image_path']);
                        } catch (PDOException $exception) {
                            error_log('Auraliya product image cleanup failed: ' . $exception->getMessage());
                        }
                        setFlash('success', 'Product image removed.');
                        redirect('product-images.php?id=' . $productId);
                    } catch (PDOException $exception) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        error_log('Auraliya product image removal failed: ' . $exception->getMessage());
                        $errors[] = 'We could not remove this image just now.';
                    }
                }
            }
        }
    } else {
        $errors[] = 'That image action was not recognized.';
    }
}

$images = productImages((int) $productId);
$artworks = productArtworks();
renderAdminStart('Product images', 'products');
?>
<section class="admin-page-heading"><div><a class="admin-back-link" href="product-form.php?id=<?= (int) $productId ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to product</a><h1>Product images</h1><p><?= e($product['name']) ?> · <?= count($images) ?> of <?= MAX_PRODUCT_IMAGES ?> images</p></div></section>
<section class="admin-panel admin-form-panel">
    <div class="admin-panel-heading"><div><h2>Use artwork from the library</h2><p class="admin-muted">Add shared artwork to this product and set it as the cover.</p></div></div>
    <form method="post" action="product-images.php?id=<?= (int) $productId ?>">
        <?= csrfField() ?><input type="hidden" name="action" value="library">
        <div class="admin-form-field"><label for="artwork-id">Artwork</label><select id="artwork-id" name="artwork_id" required><?php foreach ($artworks as $artwork): ?><option value="<?= (int) $artwork['id'] ?>"><?= e($artwork['name']) ?></option><?php endforeach; ?></select></div>
        <div class="admin-form-actions"><button class="admin-primary-button" type="submit" <?= $artworks === [] ? 'disabled' : '' ?>><i class="bi bi-images" aria-hidden="true"></i> Use as cover</button></div>
    </form>
</section>
<section class="admin-panel admin-form-panel">
    <?php if ($errors !== []): ?><div class="admin-alert error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post" action="product-images.php?id=<?= (int) $productId ?>" enctype="multipart/form-data" class="admin-upload-form">
        <?= csrfField() ?><input type="hidden" name="action" value="upload">
        <div class="admin-form-field"><label for="images">Add product photos</label><input id="images" name="images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple required><span class="admin-muted">Up to <?= MAX_PRODUCT_IMAGES - count($images) ?> additional photos; each must be smaller than 4 MB. JPEG, PNG, and WebP only.</span></div>
        <div class="admin-form-actions"><button class="admin-primary-button" type="submit" <?= count($images) >= MAX_PRODUCT_IMAGES ? 'disabled' : '' ?>><i class="bi bi-upload" aria-hidden="true"></i> Upload images</button></div>
    </form>
</section>
<section class="admin-image-grid" aria-label="Product image gallery">
    <?php foreach ($images as $image): ?>
        <article class="admin-image-card">
            <img src="../<?= e($image['image_path']) ?>" alt="<?= e($product['name']) ?> product photo" loading="lazy">
            <div class="admin-image-card-actions">
                <?php if ((int) $image['is_cover'] === 1): ?><span class="status-pill status-confirmed">Cover image</span><?php else: ?>
                    <form method="post" action="product-images.php?id=<?= (int) $productId ?>"><?= csrfField() ?><input type="hidden" name="action" value="cover"><input type="hidden" name="image_id" value="<?= (int) $image['id'] ?>"><button class="table-action" type="submit">Make cover</button></form>
                <?php endif; ?>
                <form method="post" action="product-images.php?id=<?= (int) $productId ?>" onsubmit="return confirm('Remove this product image?');"><?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="image_id" value="<?= (int) $image['id'] ?>"><button class="table-action danger" type="submit">Remove</button></form>
            </div>
        </article>
    <?php endforeach; ?>
</section>
<?php renderAdminEnd(); ?>
