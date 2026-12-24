<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

const PAYHERE_PENDING_ORDER_TTL_MINUTES = 30;

startAppSession();

if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token']) || $_SESSION['csrf_token'] === '') {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrfField(): string
{
    return '<input type="hidden" name="_csrf" value="' . e($_SESSION['csrf_token']) . '">';
}

function inputString(array $input, string $key): string
{
    $value = $input[$key] ?? '';
    return is_string($value) ? $value : '';
}

function verifyCsrf(): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || !hash_equals((string) $_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        exit('Your session expired. Refresh the page and try again.');
    }
}

function rotateSession(): void
{
    session_regenerate_id(true);
    $_SESSION['created_at'] = time();
    $_SESSION['last_activity'] = time();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function redirect(string $location): never
{
    header('Location: ' . $location, true, 303);
    exit;
}

function moneyLkr(int|float $amount): string
{
    return 'LKR ' . number_format((float) $amount);
}

function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function takeFlash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

function loginThrottleKey(string $area, string $email): string
{
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';
    $ipAddress = is_string($ipAddress) && filter_var($ipAddress, FILTER_VALIDATE_IP) !== false
        ? strtolower($ipAddress)
        : 'unknown';
    $identity = strtolower(substr(trim($email), 0, 254));
    return hash('sha256', $area . "\0" . $identity . "\0" . $ipAddress);
}

function loginIsThrottled(string $key): bool
{
    $statement = database()->prepare('SELECT locked_until FROM login_throttles WHERE throttle_key = :throttle_key');
    $statement->execute(['throttle_key' => $key]);
    $lockedUntil = $statement->fetchColumn();
    return $lockedUntil !== false && (int) $lockedUntil > time();
}

function recordLoginFailure(string $key): void
{
    $pdo = database();
    $now = time();
    $parameters = [
        'throttle_key' => $key,
        'now' => $now,
        'window_now' => $now,
        'expired_attempts' => $now - 900,
        'expired_lock' => $now - 900,
        'expired_window' => $now - 900,
        'locked_until' => $now + 900,
    ];
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $sql = 'INSERT INTO login_throttles (throttle_key, attempts, window_started_at, locked_until)
                VALUES (:throttle_key, 1, :now, 0)
                ON CONFLICT(throttle_key) DO UPDATE SET
                    attempts = CASE WHEN window_started_at <= :expired_attempts THEN 1 ELSE attempts + 1 END,
                    locked_until = CASE
                        WHEN window_started_at <= :expired_lock THEN 0
                        WHEN attempts + 1 >= 5 THEN :locked_until
                        ELSE locked_until
                    END,
                    window_started_at = CASE WHEN window_started_at <= :expired_window THEN :window_now ELSE window_started_at END';
    } else {
        $sql = 'INSERT INTO login_throttles (throttle_key, attempts, window_started_at, locked_until)
                VALUES (:throttle_key, 1, :now, 0)
                ON DUPLICATE KEY UPDATE
                    attempts = IF(window_started_at <= :expired_attempts, 1, attempts + 1),
                    locked_until = IF(window_started_at <= :expired_lock, 0,
                        IF(attempts >= 5, :locked_until, locked_until)),
                    window_started_at = IF(window_started_at <= :expired_window, :window_now, window_started_at)';
    }
    $pdo->prepare($sql)->execute($parameters);

    if (random_int(1, 100) === 1) {
        $cleanup = $pdo->prepare('DELETE FROM login_throttles WHERE window_started_at < :cutoff');
        $cleanup->execute(['cutoff' => $now - 86400]);
    }
}

function clearLoginFailures(string $key): void
{
    database()->prepare('DELETE FROM login_throttles WHERE throttle_key = :throttle_key')
        ->execute(['throttle_key' => $key]);
}

function restoreOrderInventory(PDO $pdo, int $orderId): void
{
    $itemStatement = $pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = :order_id');
    $itemStatement->execute(['order_id' => $orderId]);
    $restoreStock = $pdo->prepare('UPDATE products SET stock_quantity = stock_quantity + :quantity WHERE id = :id');
    foreach ($itemStatement->fetchAll() as $item) {
        $restoreStock->execute(['quantity' => $item['quantity'], 'id' => $item['product_id']]);
    }
}

function expireStalePayHereOrders(PDO $pdo): int
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('PayHere order expiry must run inside a database transaction.');
    }

    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $expiryExpression = $driver === 'sqlite'
        ? "datetime('now', '-" . PAYHERE_PENDING_ORDER_TTL_MINUTES . " minutes')"
        : 'CURRENT_TIMESTAMP - INTERVAL ' . PAYHERE_PENDING_ORDER_TTL_MINUTES . ' MINUTE';
    $query = $pdo->query(
        "SELECT id FROM orders
         WHERE payment_method = 'payhere' AND payment_status = 'pending'
           AND status = 'pending' AND created_at <= $expiryExpression
         ORDER BY id"
        . ($driver === 'mysql' ? ' FOR UPDATE' : '')
    );
    $orderIds = $query->fetchAll(PDO::FETCH_COLUMN);
    $expireOrder = $pdo->prepare(
        "UPDATE orders SET status = 'cancelled', payment_status = 'failed', updated_at = CURRENT_TIMESTAMP
         WHERE id = :id AND payment_method = 'payhere' AND payment_status = 'pending' AND status = 'pending'"
    );
    $addHistory = $pdo->prepare(
        'INSERT INTO order_status_history (order_id, status, note)
         VALUES (:order_id, :status, :note)'
    );
    $expiredCount = 0;
    foreach ($orderIds as $orderId) {
        $expireOrder->execute(['id' => $orderId]);
        if ($expireOrder->rowCount() !== 1) {
            continue;
        }

        restoreOrderInventory($pdo, (int) $orderId);
        $addHistory->execute([
            'order_id' => $orderId,
            'status' => 'cancelled',
            'note' => 'PayHere payment was not completed within ' . PAYHERE_PENDING_ORDER_TTL_MINUTES
                . ' minutes; reserved inventory was released.',
        ]);
        $expiredCount++;
    }

    return $expiredCount;
}

function customerRecord(): ?array
{
    $customerId = filter_var($_SESSION['customer_id'] ?? null, FILTER_VALIDATE_INT);
    if ($customerId === false || $customerId === null) {
        return null;
    }

    $statement = database()->prepare(
        'SELECT id, first_name, last_name, email, phone, profile_image_path FROM customers WHERE id = :id AND is_active = 1'
    );
    $statement->execute(['id' => $customerId]);
    $customer = $statement->fetch();
    return $customer === false ? null : $customer;
}

function adminRecord(): ?array
{
    $adminId = filter_var($_SESSION['admin_id'] ?? null, FILTER_VALIDATE_INT);
    if ($adminId === false || $adminId === null) {
        return null;
    }

    $statement = database()->prepare(
        'SELECT id, full_name, email, profile_image_path FROM admin_users WHERE id = :id AND is_active = 1'
    );
    $statement->execute(['id' => $adminId]);
    $admin = $statement->fetch();
    return $admin === false ? null : $admin;
}

function requireCustomer(): array
{
    $customer = customerRecord();
    if ($customer === null) {
        redirect('login.php');
    }
    return $customer;
}

function requireAdmin(): array
{
    $admin = adminRecord();
    if ($admin === null) {
        redirect('login.php');
    }
    return $admin;
}

function activeProducts(
    ?string $category = null,
    ?string $search = null,
    ?int $limit = null,
    ?int $minPrice = null,
    ?int $maxPrice = null,
    bool $inStock = false,
    string $sort = 'featured',
    bool $includeGallery = false
): array
{
    $where = ['is_active = 1'];
    $parameters = [];
    if ($category !== null && $category !== '') {
        $where[] = 'category = :category';
        $parameters['category'] = $category;
    }
    if ($search !== null && trim($search) !== '') {
        $where[] = '(name LIKE :name_search OR sku LIKE :sku_search)';
        $parameters['name_search'] = '%' . trim($search) . '%';
        $parameters['sku_search'] = '%' . trim($search) . '%';
    }
    if ($minPrice !== null) {
        $where[] = 'price_lkr >= :min_price';
        $parameters['min_price'] = $minPrice;
    }
    if ($maxPrice !== null) {
        $where[] = 'price_lkr <= :max_price';
        $parameters['max_price'] = $maxPrice;
    }
    if ($inStock) {
        $where[] = 'stock_quantity > 0';
    }

    $sortOptions = [
        'featured' => 'is_featured DESC, id DESC',
        'newest' => 'created_at DESC, id DESC',
        'price_asc' => 'price_lkr ASC, id DESC',
        'price_desc' => 'price_lkr DESC, id DESC',
        'name' => 'name ASC, id DESC',
    ];
    $orderBy = $sortOptions[$sort] ?? $sortOptions['featured'];
    $sql = 'SELECT id, sku, name, category, description, image_path, price_lkr, stock_quantity, is_featured, badge
            FROM products WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . $orderBy;
    if ($limit !== null) {
        $sql .= ' LIMIT ' . max(1, min($limit, 100));
    }
    $statement = database()->prepare($sql);
    $statement->execute($parameters);
    $products = $statement->fetchAll();
    if (!$includeGallery || $products === []) {
        return $products;
    }

    $productIds = array_map(static fn (array $product): int => (int) $product['id'], $products);
    $placeholders = implode(',', array_fill(0, count($productIds), '?'));
    $imageStatement = database()->prepare(
        "SELECT product_id, image_path FROM product_images WHERE product_id IN ($placeholders)
         ORDER BY product_id, is_cover DESC, sort_order, id"
    );
    $imageStatement->execute($productIds);
    $galleryByProduct = [];
    foreach ($imageStatement->fetchAll() as $image) {
        $galleryByProduct[(int) $image['product_id']][] = (string) $image['image_path'];
    }

    foreach ($products as &$product) {
        $product['gallery_images'] = $galleryByProduct[(int) $product['id']] ?? [(string) $product['image_path']];
    }
    unset($product);

    return $products;
}

function productById(int $id): ?array
{
    $statement = database()->prepare('SELECT * FROM products WHERE id = :id AND is_active = 1');
    $statement->execute(['id' => $id]);
    $product = $statement->fetch();
    return $product === false ? null : $product;
}

function productCategories(): array
{
    return array_column(database()->query('SELECT name FROM product_categories ORDER BY name')->fetchAll(), 'name');
}

function productArtworks(): array
{
    return database()->query('SELECT id, name, image_path FROM product_artworks ORDER BY name, id')->fetchAll();
}

function productImages(int $productId): array
{
    $statement = database()->prepare(
        'SELECT id, image_path, sort_order, is_cover FROM product_images WHERE product_id = :product_id ORDER BY is_cover DESC, sort_order, id'
    );
    $statement->execute(['product_id' => $productId]);
    $images = $statement->fetchAll();
    if ($images !== []) {
        return $images;
    }

    $product = productById($productId);
    return $product === null ? [] : [[
        'id' => 0,
        'image_path' => $product['image_path'],
        'sort_order' => 0,
        'is_cover' => 1,
    ]];
}

function storeSettings(): array
{
    static $settings;
    if ($settings === null) {
        $settings = [];
        foreach (database()->query('SELECT setting_key, setting_value FROM store_settings')->fetchAll() as $row) {
            $settings[(string) $row['setting_key']] = (string) $row['setting_value'];
        }
    }
    return $settings;
}

function storeSetting(string $key, string $fallback = ''): string
{
    return storeSettings()[$key] ?? $fallback;
}

function contentPage(string $slug): ?array
{
    $statement = database()->prepare('SELECT slug, title, body, updated_at FROM content_pages WHERE slug = :slug');
    $statement->execute(['slug' => $slug]);
    $page = $statement->fetch();
    return $page === false ? null : $page;
}

function enabledPaymentMethods(): array
{
    $methods = database()->query(
        'SELECT code, label, instructions FROM payment_methods WHERE is_enabled = 1 ORDER BY sort_order, label'
    )->fetchAll();
    $available = [];
    foreach ($methods as $method) {
        if ($method['code'] === 'payhere' && !payHereReady()) {
            continue;
        }
        if ($method['code'] === 'bank_transfer') {
            $method['instructions'] = storeSetting('bank_instructions', (string) $method['instructions']);
        }
        $available[] = $method;
    }
    return $available;
}

function encryptionKey(): string
{
    if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')) {
        throw new RuntimeException('The PHP OpenSSL extension is required to manage encrypted credentials.');
    }
    $encoded = getenv('APP_ENCRYPTION_KEY');
    $key = is_string($encoded) ? base64_decode($encoded, true) : false;
    if (!is_string($key) || strlen($key) !== 32) {
        throw new RuntimeException('Set APP_ENCRYPTION_KEY to a base64-encoded 32-byte key before saving encrypted credentials.');
    }
    return $key;
}

function encryptSecret(string $secret): string
{
    $iv = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt($secret, 'aes-256-gcm', encryptionKey(), OPENSSL_RAW_DATA, $iv, $tag, '', 16);
    if (!is_string($ciphertext) || strlen($tag) !== 16) {
        throw new RuntimeException('The secret could not be encrypted.');
    }
    return base64_encode($iv . $tag . $ciphertext);
}

function decryptSecret(string $encrypted): string
{
    $payload = base64_decode($encrypted, true);
    if (!is_string($payload) || strlen($payload) < 29) {
        throw new RuntimeException('The stored secret is invalid.');
    }
    $iv = substr($payload, 0, 12);
    $tag = substr($payload, 12, 16);
    $ciphertext = substr($payload, 28);
    $secret = openssl_decrypt($ciphertext, 'aes-256-gcm', encryptionKey(), OPENSSL_RAW_DATA, $iv, $tag, '');
    if (!is_string($secret)) {
        throw new RuntimeException('The stored secret could not be decrypted. Check APP_ENCRYPTION_KEY.');
    }
    return $secret;
}

function payHereSettings(): array
{
    $settings = database()->query(
        'SELECT merchant_id, merchant_secret_encrypted, mode, is_enabled FROM payment_gateway_settings WHERE id = 1'
    )->fetch();
    return is_array($settings) ? $settings : [
        'merchant_id' => '',
        'merchant_secret_encrypted' => null,
        'mode' => 'sandbox',
        'is_enabled' => 0,
    ];
}

function payHereCredentials(): array
{
    $settings = payHereSettings();
    if ((int) $settings['is_enabled'] !== 1 || trim((string) $settings['merchant_id']) === ''
        || !is_string($settings['merchant_secret_encrypted']) || $settings['merchant_secret_encrypted'] === '') {
        throw new RuntimeException('PayHere is not fully configured or enabled.');
    }
    return [
        'merchant_id' => (string) $settings['merchant_id'],
        'merchant_secret' => decryptSecret((string) $settings['merchant_secret_encrypted']),
        'mode' => $settings['mode'] === 'live' ? 'live' : 'sandbox',
    ];
}

function payHereReady(): bool
{
    $settings = payHereSettings();
    if ((int) $settings['is_enabled'] !== 1 || trim((string) $settings['merchant_id']) === ''
        || !is_string($settings['merchant_secret_encrypted']) || $settings['merchant_secret_encrypted'] === '') {
        return false;
    }
    try {
        decryptSecret((string) $settings['merchant_secret_encrypted']);
        return true;
    } catch (RuntimeException $exception) {
        error_log('Auraliya PayHere configuration is unavailable: ' . $exception->getMessage());
        return false;
    }
}

function socialProviderConfig(string $provider): ?array
{
    $config = match ($provider) {
        'google' => ['client_id' => getenv('GOOGLE_CLIENT_ID'), 'client_secret' => getenv('GOOGLE_CLIENT_SECRET')],
        'facebook' => ['client_id' => getenv('FACEBOOK_CLIENT_ID'), 'client_secret' => getenv('FACEBOOK_CLIENT_SECRET')],
        'x' => ['client_id' => getenv('X_CLIENT_ID'), 'client_secret' => getenv('X_CLIENT_SECRET')],
        default => null,
    };
    if ($config === null || !is_string($config['client_id']) || $config['client_id'] === ''
        || !is_string($config['client_secret']) || $config['client_secret'] === '') {
        return null;
    }
    return $config;
}

function appBaseUrl(): ?string
{
    $value = getenv('APP_BASE_URL');
    if (!is_string($value) || $value === '') {
        return null;
    }
    $parts = parse_url($value);
    if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])
        || !in_array(strtolower((string) $parts['scheme']), ['http', 'https'], true)
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
        return null;
    }
    if (strtolower((string) $parts['scheme']) === 'http'
        && !in_array(strtolower((string) $parts['host']), ['localhost', '127.0.0.1', '::1'], true)) {
        return null;
    }
    return rtrim($value, '/');
}

function safeHttpsUrl(string $value): ?string
{
    $parts = parse_url($value);
    if (filter_var($value, FILTER_VALIDATE_URL) === false || !is_array($parts)
        || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
        return null;
    }
    return $value;
}
