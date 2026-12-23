<?php
declare(strict_types=1);

function sendSecurityHeaders(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }

    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), geolocation=(), microphone=()');
    header(
        "Content-Security-Policy: default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'none'; "
        . "form-action 'self' https://www.payhere.lk https://sandbox.payhere.lk; "
        . "script-src 'self' https://cdn.jsdelivr.net; "
        . "style-src 'self' https://cdn.jsdelivr.net https://fonts.googleapis.com; style-src-attr 'unsafe-inline'; "
        . "font-src 'self' https://cdn.jsdelivr.net https://fonts.gstatic.com data:; img-src 'self' data:"
    );

    if (isset($_SERVER['HTTPS']) && in_array(strtolower((string) $_SERVER['HTTPS']), ['on', '1'], true)) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

sendSecurityHeaders();

function startAppSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', '43200');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => isset($_SERVER['HTTPS']) && in_array(strtolower((string) $_SERVER['HTTPS']), ['on', '1'], true),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    $now = time();
    $createdAt = filter_var($_SESSION['created_at'] ?? null, FILTER_VALIDATE_INT);
    $lastActivity = filter_var($_SESSION['last_activity'] ?? null, FILTER_VALIDATE_INT);
    if (($createdAt !== false && $createdAt !== null && $now - $createdAt > 43200)
        || ($lastActivity !== false && $lastActivity !== null && $now - $lastActivity > 1800)) {
        $_SESSION = [];
        session_regenerate_id(true);
        $createdAt = $now;
    }

    $_SESSION['created_at'] = $createdAt === false || $createdAt === null ? $now : $createdAt;
    $_SESSION['last_activity'] = $now;
}

function database(): PDO
{
    static $connection;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $dsn = getenv('DB_DSN');
    if ($dsn === false || $dsn === '') {
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '3306';
        $name = getenv('DB_NAME') ?: 'auraliya_luxe';
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);
    }

    $user = getenv('DB_USER') ?: 'root';
    $password = getenv('DB_PASSWORD') ?: '';

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    if (str_starts_with($dsn, 'mysql:')) {
        $options[PDO::ATTR_EMULATE_PREPARES] = false;
    }

    $connection = new PDO($dsn, $user, $password, $options);
    if (str_starts_with($dsn, 'sqlite:')) {
        $connection->exec('PRAGMA foreign_keys = ON');
    }

    return $connection;
}

function jsonResponse(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
    exit;
}

function requestData(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== 0) {
        jsonResponse(415, ['message' => 'Please submit the form using the website.']);
    }

    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        jsonResponse(400, ['message' => 'Please check the form and try again.']);
    }

    return $data;
}

function verifyRequest(): void
{
    startAppSession();
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!isset($_SESSION['csrf_token']) || !is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        jsonResponse(403, ['message' => 'Your session has expired. Refresh the page and try again.']);
    }
}
