<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-layout.php';
requireAdmin();

$search = trim(inputString($_GET, 'q'));
$sql = 'SELECT id, first_name, last_name, email, phone, profile_image_path, is_active, created_at FROM customers';
$parameters = [];
if ($search !== '') {
    $sql .= ' WHERE first_name LIKE :first_name OR last_name LIKE :last_name OR email LIKE :email';
    $parameters = [
        'first_name' => '%' . $search . '%',
        'last_name' => '%' . $search . '%',
        'email' => '%' . $search . '%',
    ];
}
$sql .= ' ORDER BY created_at DESC LIMIT 100';
$statement = database()->prepare($sql);
$statement->execute($parameters);
$customers = $statement->fetchAll();

renderAdminStart('Customers', 'customers');
?>
<section class="admin-page-heading"><div><span class="eyebrow">PEOPLE BEHIND THE ORDERS</span><h1>Customers</h1><p>Review customer accounts and order histories.</p></div></section>
<section class="admin-panel">
    <div class="admin-panel-heading">
        <div><h2>Customer accounts <span class="admin-count"><?= count($customers) ?></span></h2></div>
        <form class="admin-search" method="get" action="customers.php" autocomplete="off"><label class="visually-hidden" for="customerSearch">Search customers</label><input id="customerSearch" name="q" data-auto-search autocomplete="off" value="<?= e($search) ?>" placeholder="Search name or email (3+ chars)" maxlength="100"><button type="button" data-clear-search aria-label="Clear search" hidden><i class="bi bi-x-lg" aria-hidden="true"></i></button><button type="submit" aria-label="Search"><i class="bi bi-search" aria-hidden="true"></i></button></form>
    </div>
    <?php if ($customers === []): ?>
        <div class="admin-empty"><i class="bi bi-people" aria-hidden="true"></i><p>No customers found.</p></div>
    <?php else: ?>
        <div class="admin-table-wrap"><table class="admin-table">
            <thead><tr><th>Customer</th><th>Email</th><th>Phone</th><th>Joined</th><th>Status</th><th></th></tr></thead>
            <tbody><?php foreach ($customers as $customer): ?>
                <tr>
                    <td><div class="admin-product-cell"><?php if ($customer['profile_image_path']): ?><img class="admin-customer-photo" src="../<?= e($customer['profile_image_path']) ?>" alt=""><?php else: ?><span class="admin-customer-photo customer-initial"><?= e(strtoupper(substr($customer['first_name'], 0, 1))) ?></span><?php endif; ?><div><strong><?= e($customer['first_name'] . ' ' . $customer['last_name']) ?></strong><small>Customer #<?= (int) $customer['id'] ?></small></div></div></td>
                    <td><?= e($customer['email']) ?></td><td><?= e($customer['phone'] !== '' ? $customer['phone'] : '—') ?></td>
                    <td><?= e(date('M j, Y', strtotime((string) $customer['created_at']))) ?></td>
                    <td><span class="status-pill <?= (int) $customer['is_active'] === 1 ? 'status-confirmed' : 'status-cancelled' ?>"><?= (int) $customer['is_active'] === 1 ? 'Active' : 'Disabled' ?></span></td>
                    <td><a class="table-action" href="customer.php?id=<?= (int) $customer['id'] ?>">View account</a></td>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php if (count($customers) === 100): ?><p class="admin-muted">Showing the latest 100 matching accounts. Refine your search to find a specific customer.</p><?php endif; ?>
    <?php endif; ?>
</section>
<?php renderAdminEnd(); ?>
