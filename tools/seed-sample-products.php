<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/database.php';

$catalogSets = [
    [
        'category' => 'Apparel',
        'collections' => ['Amber', 'Azure', 'Cinnamon', 'Coral', 'Forest', 'Indigo', 'Lotus', 'Sapphire'],
        'products' => [
            ['Batik Wrap', 'Hand-dyed cotton wrap', 8500],
            ['Cotton Pareo', 'Lightweight cotton pareo', 7800],
            ['Resort Tunic', 'Relaxed-fit batik resort tunic', 11200],
            ['Batik Kimono', 'Open-front cotton batik kimono', 12500],
        ],
    ],
    [
        'category' => 'Accessories',
        'collections' => ['Ceylon', 'Coastal', 'Dawn', 'Frangipani', 'Lagoon', 'Mango', 'Palm', 'Sandalwood'],
        'products' => [
            ['Silk Scarf', 'Soft artisan-printed scarf', 5200],
            ['Canvas Tote', 'Everyday cotton canvas tote', 4600],
            ['Zip Pouch', 'Lined batik zip pouch', 2800],
            ['Batik Hair Wrap', 'Reusable cotton hair wrap', 2400],
        ],
    ],
    [
        'category' => 'Home',
        'collections' => ['Ceylon', 'Coastal', 'Dawn', 'Frangipani', 'Lagoon', 'Monsoon', 'Palm', 'Tea Garden'],
        'products' => [
            ['Cushion Cover', 'Hand-printed cotton cushion cover', 6200],
            ['Table Runner', 'Cotton table runner with batik detailing', 7800],
            ['Wall Hanging', 'Decorative artisan-made batik wall hanging', 9400],
            ['Placemat Set', 'Set of four cotton batik placemats', 5600],
        ],
    ],
];

$imagePaths = [
    'assets/images/kandy-wrap.svg',
    'assets/images/cinnamon-bloom-scarf.svg',
    'assets/images/galle-garden-cushion.svg',
    'assets/images/sunset-ella-pareo.svg',
];

$pdo = database();
$findProduct = $pdo->prepare('SELECT id FROM products WHERE sku = :sku');
$insertProduct = $pdo->prepare(
    'INSERT INTO products (sku, name, category, description, image_path, price_lkr, badge, stock_quantity, is_featured)
     VALUES (:sku, :name, :category, :description, :image_path, :price_lkr, :badge, :stock_quantity, :is_featured)'
);
$findCover = $pdo->prepare('SELECT 1 FROM product_images WHERE product_id = :product_id AND sort_order = 0');
$insertCover = $pdo->prepare(
    'INSERT INTO product_images (product_id, image_path, sort_order, is_cover)
     VALUES (:product_id, :image_path, 0, 1)'
);

$inserted = 0;
$productNumber = 5;
$pdo->beginTransaction();
try {
    foreach ($catalogSets as $catalogSet) {
        foreach ($catalogSet['collections'] as $collection) {
            foreach ($catalogSet['products'] as [$productType, $description, $basePrice]) {
                $sku = sprintf('BATIK-%04d', $productNumber);
                $findProduct->execute(['sku' => $sku]);
                $productId = $findProduct->fetchColumn();

                if ($productId === false) {
                    $imagePath = $imagePaths[($productNumber - 5) % count($imagePaths)];
                    $badge = $productNumber % 17 === 0 ? 'Bestseller' : ($productNumber % 11 === 0 ? 'New' : '');
                    $insertProduct->execute([
                        'sku' => $sku,
                        'name' => $collection . ' ' . $productType,
                        'category' => $catalogSet['category'],
                        'description' => $description . ' in the ' . strtolower($collection) . ' pattern, artisan-made in Sri Lanka.',
                        'image_path' => $imagePath,
                        'price_lkr' => $basePrice + (($productNumber * 137) % 7000),
                        'badge' => $badge,
                        'stock_quantity' => 3 + (($productNumber * 7) % 23),
                        'is_featured' => $productNumber % 9 === 0 ? 1 : 0,
                    ]);
                    $productId = $pdo->lastInsertId();
                    $inserted++;
                }

                $findCover->execute(['product_id' => $productId]);
                if ($findCover->fetchColumn() === false) {
                    $insertCover->execute([
                        'product_id' => $productId,
                        'image_path' => $imagePaths[($productNumber - 5) % count($imagePaths)],
                    ]);
                }

                $productNumber++;
            }
        }
    }

    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}

$total = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
fwrite(STDOUT, "Inserted {$inserted} sample products; {$total} products total.\n");
