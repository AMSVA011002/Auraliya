<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-layout.php';
requireAdmin();

$customerId = filter_var(inputString($_GET, 'id'), FILTER_VALIDATE_INT);
if ($customerId === false || $customerId === null || $customerId < 1) {
    setFlash('error', 'That customer link was not valid.');
    redirect('customers.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $active = inputString($_POST, 'is_active') === '1' ? 1 : 0;
    $statement = database()->prepare('UPDATE customers SET is_active = :is_active WHERE id = :id');
    $statement->execute(['is_active' => $active, 'id' => $customerId]);
    if ($statement->rowCount() === 0) {
        $check = database()->prepare('SELECT 1 FROM customers WHERE id = :id');
        $check->execute(['id' => $customerId]);
        if ($check->fetchColumn() === false) {
            setFlash('error', 'That customer could not be found.');
            redirect('customers.php');
        }
    }
    setFlash('success', $active === 1 ? 'Customer account enabled.' : 'Customer account disabled.');
    redirect('customer.php?id=' . $customerId);
}

$customerQuery = database()->prepare(
    'SELECT id, first_name, last_name, email, phone, profile_image_path, is_active, created_at FROM customers WHERE id = :id'
);
$customerQuery->execute(['id' => $customerId]);
$customer = $customerQuery->fetch();
if ($customer === false) {
    setFlash('error', 'That customer could not be found.');
    redirect('customers.php');
}
$orderQuery = database()->prepare(
    'SELECT id, total_lkr, status, payment_method, payment_status, tracking_number, tracking_url, created_at
     FROM orders WHERE customer_id = :customer_id ORDER BY created_at DESC LIMIT 100'
);
$orderQuery->execute(['customer_id' => $customerId]);
$orders = $orderQuery->fetchAll();

renderAdminStart('Customer account', 'customers');
?>
<section class="admin-page-heading"><div><a class="admin-back-link" href="customers.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to customers</a><h1><?= e($customer['first_name'] . ' ' . $customer['last_name']) ?></h1><p>Customer #<?= (int) $customer['id'] ?> · Joined <?= e(date('M j, Y', strtotime((string) $customer['created_at']))) ?></p></div>
    <form method="post" action="customer.php?id=<?= (int) $customer['id'] ?>"><?= csrfField() ?><input type="hidden" name="is_active" value="<?= (int) $customer['is_active'] === 1 ? '0' : '1' ?>"><button class="admin-secondary-button" type="submit"><?= (int) $customer['is_active'] === 1 ? 'Disable account' : 'Enable account' ?></button></form>
</section>
<section class="admin-panel">
    <div class="admin-customer-grid">
        <div class="admin-customer-stat"><span>Email</span><strong><?= e($customer['email']) ?></strong></div>
        <div class="admin-customer-stat"><span>Phone</span><strong><?= e($customer['phone'] !== '' ? $customer['phone'] : 'Not provided') ?></strong></div>
        <div class="admin-customer-stat"><span>Account status</span><strong><?= (int) $customer['is_active'] === 1 ? 'Active' : 'Disabled' ?></strong></div>
        <div class="admin-customer-stat"><span>Orders</span><strong><?= count($orders) ?></strong></div>
    </div>
</section>
<section class="admin-panel">
    <div class="admin-panel-heading"><h2>Order history</h2></div>
    <?php if ($orders === []): ?><div class="admin-empty"><p>This customer has no orders yet.</p></div><?php else: ?>
        <div class="admin-table-wrap"><table class="admin-table">
            <thead><tr><th>Order</th><th>Date</th><th>Payment</th><th>Tracking</th><th>Total</th><th>Status</th><th></th></tr></thead>
            <tbody><?php foreach ($orders as $order): ?><tr>
                <td>#<?= (int) $order['id'] ?></td><td><?= e(date('M j, Y', strtotime((string) $order['created_at']))) ?></td>
                <td><?= e(ucwords(str_replace('_', ' ', (string) $order['payment_method']))) ?><small><?= e(ucfirst($order['payment_status'])) ?></small></td>
                <td><?= e($order['tracking_number'] ?: 'Not assigned') ?></td><td><?= e(moneyLkr((int) $order['total_lkr'])) ?></td>
                <td><span class="status-pill status-<?= e($order['status']) ?>"><?= e(ucfirst($order['status'])) ?></span></td>
                <td><a class="table-action" href="orders.php#order-<?= (int) $order['id'] ?>">Manage order</a></td>
            </tr><?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
</section>
<?php renderAdminEnd(); ?>
