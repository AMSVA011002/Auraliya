<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/database.php';

$dsn = getenv('DB_DSN') ?: '';
if (!str_starts_with($dsn, 'sqlite:')) {
    fwrite(STDERR, "Set DB_DSN to a sqlite: path before initializing the local preview database.\n");
    exit(1);
}

$schema = file_get_contents(__DIR__ . '/../database/schema.sqlite.sql');
if ($schema === false) {
    throw new RuntimeException('Could not read the SQLite schema.');
}

$pdo = database();
$hasProducts = (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'products'")->fetchColumn();
if ($hasProducts) {
    $customerColumns = array_column($pdo->query('PRAGMA table_info(customers)')->fetchAll(), 'name');
    if ($customerColumns !== [] && !in_array('profile_image_path', $customerColumns, true)) {
        $pdo->exec('ALTER TABLE customers ADD COLUMN profile_image_path TEXT');
    }

    $adminColumns = array_column($pdo->query('PRAGMA table_info(admin_users)')->fetchAll(), 'name');
    if ($adminColumns !== [] && !in_array('profile_image_path', $adminColumns, true)) {
        $pdo->exec('ALTER TABLE admin_users ADD COLUMN profile_image_path TEXT');
    }

    $orderColumns = array_column($pdo->query('PRAGMA table_info(orders)')->fetchAll(), 'name');
    $orderUpgrades = [
        'city' => "TEXT NOT NULL DEFAULT 'Colombo'",
        'payment_method' => "TEXT NOT NULL DEFAULT 'cash_on_delivery'",
        'payment_status' => "TEXT NOT NULL DEFAULT 'unpaid' CHECK (payment_status IN ('unpaid', 'pending', 'paid', 'failed', 'refunded'))",
        'payment_reference' => 'TEXT',
        'tracking_number' => 'TEXT',
        'tracking_url' => 'TEXT',
    ];
    foreach ($orderUpgrades as $column => $definition) {
        if ($orderColumns !== [] && !in_array($column, $orderColumns, true)) {
            $pdo->exec('ALTER TABLE orders ADD COLUMN ' . $column . ' ' . $definition);
        }
    }

}
$subscriberColumns = array_column($pdo->query('PRAGMA table_info(newsletter_subscribers)')->fetchAll(), 'name');
if ($subscriberColumns !== [] && !in_array('unsubscribe_token', $subscriberColumns, true)) {
    $pdo->exec('ALTER TABLE newsletter_subscribers ADD COLUMN unsubscribe_token TEXT');
    $pdo->exec(
        "UPDATE newsletter_subscribers
         SET unsubscribe_token = lower(hex(randomblob(32)))
         WHERE unsubscribe_token IS NULL OR unsubscribe_token = ''"
    );
}
$pdo->exec($schema);
$pdo->exec(
    "UPDATE newsletter_subscribers
     SET unsubscribe_token = lower(hex(randomblob(32)))
     WHERE unsubscribe_token IS NULL OR unsubscribe_token = ''"
);
$pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_newsletter_unsubscribe_token ON newsletter_subscribers(unsubscribe_token)');
$pdo->exec(
    "INSERT OR IGNORE INTO product_categories (name)
     SELECT DISTINCT category FROM products WHERE category IS NOT NULL AND category <> ''"
);
fwrite(STDOUT, "SQLite storefront schema and sample products are ready.\n");
