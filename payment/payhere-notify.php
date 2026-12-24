<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/app.php';
require_once __DIR__ . '/../includes/email.php';

function payHereNotifyResponse(int $status, string $message): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $message;
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    payHereNotifyResponse(405, 'Method not allowed');
}

$requiredFields = ['merchant_id', 'order_id', 'payhere_amount', 'payhere_currency', 'status_code', 'md5sig'];
$values = [];
foreach ($requiredFields as $field) {
    if (!isset($_POST[$field]) || !is_string($_POST[$field]) || $_POST[$field] === '') {
        payHereNotifyResponse(400, 'Invalid notification');
    }
    $values[$field] = $_POST[$field];
}

$orderId = filter_var($values['order_id'], FILTER_VALIDATE_INT);
if ($orderId === false || $orderId < 1 || preg_match('/^[1-9][0-9]{0,18}$/', $values['order_id']) !== 1
    || preg_match('/^-?[0-9]{1,3}$/', $values['status_code']) !== 1
    || preg_match('/^[0-9]+(?:\.[0-9]{1,2})?$/', $values['payhere_amount']) !== 1
    || strtoupper($values['payhere_currency']) !== 'LKR'
    || preg_match('/^[A-Fa-f0-9]{32}$/', $values['md5sig']) !== 1) {
    payHereNotifyResponse(400, 'Invalid notification');
}

$gateway = payHereSettings();
if (trim((string) $gateway['merchant_id']) === '' || !is_string($gateway['merchant_secret_encrypted'])
    || $gateway['merchant_secret_encrypted'] === '') {
    error_log('Auraliya received a PayHere notification before credentials were configured.');
    payHereNotifyResponse(503, 'Payment notification unavailable');
}

try {
    $secret = decryptSecret((string) $gateway['merchant_secret_encrypted']);
} catch (RuntimeException $exception) {
    error_log('Auraliya could not verify a PayHere notification: ' . $exception->getMessage());
    payHereNotifyResponse(503, 'Payment notification unavailable');
}

if (!hash_equals((string) $gateway['merchant_id'], $values['merchant_id'])) {
    payHereNotifyResponse(400, 'Invalid notification');
}
$expectedSignature = strtoupper(md5(
    $values['merchant_id'] . $values['order_id'] . $values['payhere_amount'] . $values['payhere_currency']
    . $values['status_code'] . strtoupper(md5($secret))
));
if (!hash_equals($expectedSignature, strtoupper($values['md5sig']))) {
    payHereNotifyResponse(400, 'Invalid notification');
}
if ((int) $gateway['is_enabled'] !== 1) {
    payHereNotifyResponse(200, 'OK');
}

$amountParts = explode('.', $values['payhere_amount'], 2);
$amountCents = ((int) $amountParts[0] * 100) + (int) str_pad($amountParts[1] ?? '', 2, '0');
$paymentReference = $_POST['payhere_payment_id'] ?? '';
if (!is_string($paymentReference) || strlen($paymentReference) > 100) {
    payHereNotifyResponse(400, 'Invalid notification');
}

$pdo = database();
$emailNotification = null;
try {
    $pdo->beginTransaction();
    $selectGateway = 'SELECT is_enabled FROM payment_gateway_settings WHERE id = 1';
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $selectGateway .= ' FOR UPDATE';
    }
    $gatewayStatement = $pdo->query($selectGateway);
    $currentGateway = $gatewayStatement->fetch();
    if ($currentGateway === false || (int) $currentGateway['is_enabled'] !== 1) {
        $pdo->rollBack();
        payHereNotifyResponse(200, 'OK');
    }

    $selectOrder = 'SELECT id, total_lkr, status, payment_status, payment_method, customer_name, email FROM orders WHERE id = :id';
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $selectOrder .= ' FOR UPDATE';
    }
    $orderStatement = $pdo->prepare($selectOrder);
    $orderStatement->execute(['id' => $orderId]);
    $order = $orderStatement->fetch();
    if ($order === false || $order['payment_method'] !== 'payhere'
        || (int) $order['total_lkr'] * 100 !== $amountCents) {
        $pdo->rollBack();
        payHereNotifyResponse(400, 'Invalid notification');
    }

    $statusCode = (int) $values['status_code'];
    $nextPaymentStatus = match ($statusCode) {
        2 => 'paid',
        -1, -2 => 'failed',
        -3 => 'refunded',
        default => 'pending',
    };
    if ($order['payment_status'] !== 'refunded'
        && ($order['payment_status'] !== 'paid' || $statusCode === -3)) {
        $nextOrderStatus = $order['status'];
        $historyNote = null;
        $releaseInventory = false;
        if ($statusCode === -3) {
            $historyNote = 'Payment refunded via PayHere';
        } elseif (in_array($statusCode, [-1, -2], true) && $order['status'] === 'pending') {
            $nextOrderStatus = 'cancelled';
            $historyNote = 'PayHere payment failed or was cancelled; reserved inventory was released.';
            $releaseInventory = true;
        } elseif ($statusCode === 2 && $order['status'] === 'pending') {
            $nextOrderStatus = 'confirmed';
            $historyNote = 'Payment confirmed via PayHere';
        } elseif ($statusCode === 2 && $order['status'] === 'cancelled') {
            $historyNote = 'PayHere confirmed payment after this order was cancelled; review fulfillment or refund.';
        }

        $updateOrder = $pdo->prepare(
            'UPDATE orders SET payment_status = :payment_status, payment_reference = :payment_reference,
             status = :status, updated_at = CURRENT_TIMESTAMP
             WHERE id = :id AND EXISTS (
                 SELECT 1 FROM payment_gateway_settings WHERE id = 1 AND is_enabled = 1
             )'
        );
        $updateOrder->execute([
            'payment_status' => $nextPaymentStatus,
            'payment_reference' => $paymentReference !== '' ? $paymentReference : null,
            'status' => $nextOrderStatus,
            'id' => $order['id'],
        ]);
        $updated = $updateOrder->rowCount() === 1;
        if ($updated && $releaseInventory) {
            restoreOrderInventory($pdo, (int) $order['id']);
        }
        if ($updated && $historyNote !== null) {
            $pdo->prepare(
                'INSERT INTO order_status_history (order_id, status, note) VALUES (:order_id, :status, :note)'
            )->execute([
                'order_id' => $order['id'],
                'status' => $statusCode === -3 ? 'refunded' : $nextOrderStatus,
                'note' => $historyNote,
            ]);
        }
        if ($updated && ($order['payment_status'] !== $nextPaymentStatus || $order['status'] !== $nextOrderStatus)) {
            $emailNotification = [
                'order_id' => (int) $order['id'],
                'customer_name' => (string) $order['customer_name'],
                'email' => (string) $order['email'],
                'order_status' => $nextOrderStatus,
                'payment_status' => $nextPaymentStatus,
            ];
        }
    }
    $pdo->commit();
    if ($emailNotification !== null) {
        $notificationHtml = '<h1>Payment update for order #' . $emailNotification['order_id'] . '</h1><p>Hello '
            . e($emailNotification['customer_name']) . ',</p><p>Order status: '
            . e(ucfirst($emailNotification['order_status'])) . '<br>Payment status: '
            . e(ucfirst($emailNotification['payment_status'])) . '.</p>';
        $notificationText = 'Hello ' . $emailNotification['customer_name'] . ",\nOrder #"
            . $emailNotification['order_id'] . ' status: ' . ucfirst($emailNotification['order_status'])
            . "\nPayment status: " . ucfirst($emailNotification['payment_status']) . '.';
        sendConfiguredEmail(
            'notifications',
            $emailNotification['email'],
            $emailNotification['customer_name'],
            'Payment update for order #' . $emailNotification['order_id'],
            $notificationHtml,
            $notificationText
        );
        sendAdminNotificationEmail(
            'Payment update for order #' . $emailNotification['order_id'],
            '<h1>PayHere payment update</h1><p>Order #' . $emailNotification['order_id'] . ' · '
                . e(ucfirst($emailNotification['payment_status'])) . '</p><p>'
                . e($emailNotification['customer_name']) . ' · ' . e($emailNotification['email']) . '</p>',
            'PayHere payment update for order #' . $emailNotification['order_id'] . ': '
                . ucfirst($emailNotification['payment_status']) . "\n" . $emailNotification['customer_name']
                . ' · ' . $emailNotification['email']
        );
    }
    payHereNotifyResponse(200, 'OK');
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Auraliya PayHere notification update failed: ' . $exception->getMessage());
    payHereNotifyResponse(503, 'Payment notification unavailable');
}
