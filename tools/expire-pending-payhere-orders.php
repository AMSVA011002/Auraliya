<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/app.php';

$pdo = database();
$pdo->beginTransaction();
$expiredCount = expireStalePayHereOrders($pdo);
$pdo->commit();

fwrite(STDOUT, 'Expired ' . $expiredCount . " stale PayHere order(s).\n");
