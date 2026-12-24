<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-layout.php';
require_once __DIR__ . '/../includes/email.php';
$admin = requireAdmin();

$allowedStatuses = ['pending', 'confirmed', 'fulfilled', 'cancelled'];
$allowedPaymentStatuses = ['unpaid', 'pending', 'paid', 'failed', 'refunded'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $orderId = filter_var(inputString($_POST, 'order_id'), FILTER_VALIDATE_INT);
    $status = inputString($_POST, 'status');
    $paymentStatus = inputString($_POST, 'payment_status');
    $trackingNumber = trim(inputString($_POST, 'tracking_number'));
    $trackingUrlInput = trim(inputString($_POST, 'tracking_url'));
    $trackingUrl = $trackingUrlInput === '' ? null : safeHttpsUrl($trackingUrlInput);
    $statusNote = trim(inputString($_POST, 'status_note'));
    if ($orderId === false || $orderId === null || $orderId < 1 || !in_array($status, $allowedStatuses, true)
        || !in_array($paymentStatus, $allowedPaymentStatuses, true)
        || strlen($trackingNumber) > 100 || strlen($trackingUrlInput) > 500
        || ($trackingUrlInput !== '' && $trackingUrl === null) || strlen($statusNote) > 500) {
        setFlash('error', 'The order update was not valid.');
    } else {
        $pdo = database();
        try {
            $pdo->beginTransaction();
            $selectOrder = 'SELECT status, payment_status, customer_name, email, tracking_number, tracking_url FROM orders WHERE id = :id';
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $selectOrder .= ' FOR UPDATE';
            }
            $currentStatement = $pdo->prepare($selectOrder);
            $currentStatement->execute(['id' => $orderId]);
            $currentOrder = $currentStatement->fetch();
            if ($currentOrder === false) {
                $pdo->rollBack();
                setFlash('error', 'That order could not be found.');
            } else {
                $currentStatus = (string) $currentOrder['status'];
                if ($currentStatus === 'fulfilled' && $status === 'cancelled') {
                    $pdo->rollBack();
                    setFlash('error', 'A fulfilled order cannot be cancelled.');
                    redirect('orders.php');
                }
                if ($currentStatus !== 'cancelled' && $status === 'cancelled') {
                    $paymentIsPaid = $currentOrder['payment_status'] === 'paid' || $paymentStatus === 'paid';
                    if (!$paymentIsPaid || $paymentStatus === 'refunded') {
                        restoreOrderInventory($pdo, $orderId);
                    }
                } elseif ($currentStatus === 'cancelled' && $status !== 'cancelled'
                    && $currentOrder['payment_status'] !== 'paid') {
                    $itemStatement = $pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = :order_id');
                    $itemStatement->execute(['order_id' => $orderId]);
                    $reserveStock = $pdo->prepare(
                        'UPDATE products SET stock_quantity = stock_quantity - :quantity_to_subtract
                         WHERE id = :id AND is_active = 1 AND stock_quantity >= :minimum_quantity'
                    );
                    foreach ($itemStatement->fetchAll() as $item) {
                        $reserveStock->execute([
                            'quantity_to_subtract' => $item['quantity'],
                            'minimum_quantity' => $item['quantity'],
                            'id' => $item['product_id'],
                        ]);
                        if ($reserveStock->rowCount() !== 1) {
                            $pdo->rollBack();
                            setFlash('error', 'One or more products are inactive or do not have enough stock to reopen this order.');
                            redirect('orders.php');
                        }
                    }
                }

                $updateStatement = $pdo->prepare(
                    'UPDATE orders SET status = :status, payment_status = :payment_status,
                     tracking_number = :tracking_number, tracking_url = :tracking_url, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
                );
                $updateStatement->execute([
                    'status' => $status,
                    'payment_status' => $paymentStatus,
                    'tracking_number' => $trackingNumber !== '' ? $trackingNumber : null,
                    'tracking_url' => $trackingUrl,
                    'id' => $orderId,
                ]);
                if ($currentStatus !== $status) {
                    $pdo->prepare(
                        'INSERT INTO order_status_history (order_id, status, note, admin_id) VALUES (:order_id, :status, :note, :admin_id)'
                    )->execute([
                        'order_id' => $orderId,
                        'status' => $status,
                        'note' => $statusNote,
                        'admin_id' => $admin['id'],
                    ]);
                }
                $pdo->commit();
                $nextTrackingNumber = $trackingNumber !== '' ? $trackingNumber : null;
                $notifyCustomer = $currentStatus !== $status
                    || $currentOrder['payment_status'] !== $paymentStatus
                    || $currentOrder['tracking_number'] !== $nextTrackingNumber
                    || $currentOrder['tracking_url'] !== $trackingUrl;
                if ($notifyCustomer) {
                    $updateSummary = '<h1>Order #' . $orderId . ' update</h1><p>Hello '
                        . e($currentOrder['customer_name']) . ',</p><p>Your order status is now '
                        . e(ucfirst($status)) . ' and payment status is ' . e(ucfirst($paymentStatus)) . '.</p>';
                    if ($nextTrackingNumber !== null) {
                        $updateSummary .= '<p>Tracking number: ' . e($nextTrackingNumber) . '</p>';
                    }
                    if ($trackingUrl !== null) {
                        $updateSummary .= '<p><a href="' . e($trackingUrl) . '">Track your order</a></p>';
                    }
                    if ($statusNote !== '') {
                        $updateSummary .= '<p>' . nl2br(e($statusNote), false) . '</p>';
                    }
                    $updateText = "Hello {$currentOrder['customer_name']},\nYour order #{$orderId} status is now "
                        . ucfirst($status) . ' and payment status is ' . ucfirst($paymentStatus)
                        . ($nextTrackingNumber !== null ? "\nTracking number: {$nextTrackingNumber}" : '')
                        . ($trackingUrl !== null ? "\nTrack your order: {$trackingUrl}" : '')
                        . ($statusNote !== '' ? "\n" . $statusNote : '');
                    sendConfiguredEmail(
                        'notifications',
                        (string) $currentOrder['email'],
                        (string) $currentOrder['customer_name'],
                        'Order #' . $orderId . ' status update',
                        $updateSummary,
                        $updateText
                    );
                }
                setFlash('success', 'Order details have been updated.');
            }
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Auraliya order status update failed: ' . $exception->getMessage());
            setFlash('error', 'We could not update that order just now.');
        }
    }
    redirect('orders.php');
}

$orders = database()->query(
    'SELECT id, customer_id, customer_name, email, phone, delivery_address, city, total_lkr, status,
            payment_method, payment_status, payment_reference, tracking_number, tracking_url, created_at
     FROM orders ORDER BY created_at DESC LIMIT 100'
)->fetchAll();

renderAdminStart('Orders', 'orders');
?>
<section class="admin-page-heading">
    <div><span class="eyebrow">A LITTLE CARE, ALL THE WAY THROUGH</span><h1>Orders</h1><p>Review requests and keep each customer in the loop.</p></div>
</section>
<section class="admin-panel">
    <div class="admin-panel-heading"><div><h2>Recent orders <span class="admin-count"><?= count($orders) ?></span></h2></div><span class="admin-muted">Showing the latest 100</span></div>
    <?php if ($orders === []): ?>
        <div class="admin-empty"><i class="bi bi-box-seam" aria-hidden="true"></i><p>Your first order will appear here.</p><a href="../shop.php">Visit the storefront</a></div>
    <?php else: ?>
        <div class="admin-order-list">
            <?php foreach ($orders as $order): ?>
                <article class="admin-order-card" id="order-<?= (int) $order['id'] ?>">
                    <div class="admin-order-summary"><div><span class="table-order-id">ORDER #<?= (int) $order['id'] ?></span><h3><?= e($order['customer_name']) ?></h3><span><?= e($order['email']) ?> · <?= e(date('M j, Y · g:i a', strtotime((string) $order['created_at']))) ?></span></div><strong><?= e(moneyLkr((int) $order['total_lkr'])) ?></strong></div>
                    <div class="admin-order-payment"><span>Payment: <strong><?= e(ucwords(str_replace('_', ' ', (string) $order['payment_method']))) ?></strong></span><span>Status: <strong><?= e(ucfirst($order['payment_status'])) ?></strong></span><?php if ($order['payment_reference']): ?><span>Reference: <?= e($order['payment_reference']) ?></span><?php endif; ?><?php if ($order['customer_id'] !== null): ?><a href="customer.php?id=<?= (int) $order['customer_id'] ?>">Customer account</a><?php endif; ?></div>
                    <div class="admin-order-items">
                        <?php
                        $itemStatement = database()->prepare('SELECT product_name, quantity, unit_price_lkr FROM order_items WHERE order_id = :order_id');
                        $itemStatement->execute(['order_id' => $order['id']]);
                        foreach ($itemStatement->fetchAll() as $item):
                        ?>
                            <span><?= e($item['product_name']) ?> <small>× <?= (int) $item['quantity'] ?></small> <small><?= e(moneyLkr((int) $item['unit_price_lkr'])) ?> each</small></span>
                        <?php endforeach; ?>
                    </div>
                    <div class="admin-order-footer">
                        <div class="admin-shipping"><strong>Delivery details</strong><span><?= e($order['phone']) ?> · <?= e($order['city']) ?></span><span><?= e($order['delivery_address']) ?></span></div>
                    </div>
                    <?php $orderHistoryStatement = database()->prepare('SELECT status, note, created_at FROM order_status_history WHERE order_id = :order_id ORDER BY created_at DESC, id DESC'); $orderHistoryStatement->execute(['order_id' => $order['id']]); $orderHistory = $orderHistoryStatement->fetchAll(); ?>
                    <?php if ($orderHistory !== []): ?><div class="admin-order-history"><?php foreach ($orderHistory as $event): ?><span><strong><?= e(ucfirst($event['status'])) ?></strong><?= $event['note'] !== '' ? ' · ' . e($event['note']) : '' ?> <small><?= e(date('M j, Y', strtotime((string) $event['created_at']))) ?></small></span><?php endforeach; ?></div><?php endif; ?>
                    <form class="admin-order-update-form" method="post" action="orders.php#order-<?= (int) $order['id'] ?>">
                        <?= csrfField() ?><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                        <div class="admin-status-form">
                            <label><span>Order status</span><select name="status"><?php foreach ($allowedStatuses as $status): ?><option value="<?= e($status) ?>" <?= $order['status'] === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option><?php endforeach; ?></select></label>
                            <label><span>Payment status</span><select name="payment_status"><?php foreach ($allowedPaymentStatuses as $paymentStatus): ?><option value="<?= e($paymentStatus) ?>" <?= $order['payment_status'] === $paymentStatus ? 'selected' : '' ?>><?= e(ucfirst($paymentStatus)) ?></option><?php endforeach; ?></select></label>
                            <label><span>Tracking number</span><input name="tracking_number" maxlength="100" value="<?= e($order['tracking_number'] ?? '') ?>" placeholder="Optional"></label>
                            <label><span>Tracking URL (HTTPS)</span><input name="tracking_url" type="url" maxlength="500" value="<?= e($order['tracking_url'] ?? '') ?>" placeholder="https://..."></label>
                            <label><span>Status note</span><input name="status_note" maxlength="500" placeholder="Optional customer-visible update"></label>
                            <button class="admin-secondary-button" type="submit">Save order update</button>
                        </div>
                    </form>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php renderAdminEnd(); ?>
