<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-layout.php';

$counts = [
    'products' => (int) database()->query('SELECT COUNT(*) FROM products WHERE is_active = 1')->fetchColumn(),
    'orders' => (int) database()->query('SELECT COUNT(*) FROM orders')->fetchColumn(),
    'customers' => (int) database()->query('SELECT COUNT(*) FROM customers WHERE is_active = 1')->fetchColumn(),
    'revenue' => (int) database()->query("SELECT COALESCE(SUM(total_lkr), 0) FROM orders WHERE status != 'cancelled'")->fetchColumn(),
];
$orders = database()->query(
    'SELECT id, customer_name, email, total_lkr, status, created_at FROM orders ORDER BY created_at DESC LIMIT 8'
)->fetchAll();
$emailSignups = database()->query(
    'SELECT MAX(email) AS email, MAX(activity_at) AS activity_at,
            MAX(is_subscriber) AS is_subscriber, MAX(is_customer) AS is_customer
     FROM (
         SELECT email, subscribed_at AS activity_at, 1 AS is_subscriber, 0 AS is_customer
         FROM newsletter_subscribers
         UNION ALL
         SELECT email, created_at AS activity_at, 0 AS is_subscriber, 1 AS is_customer
         FROM customers
     ) AS contacts
     GROUP BY LOWER(email)
     ORDER BY activity_at DESC
     LIMIT 12'
)->fetchAll();

renderAdminStart('Dashboard', 'dashboard');
?>
<section class="admin-page-heading">
    <div><span class="eyebrow">A LITTLE LOOK AROUND</span><h1>Your store, at a glance.</h1><p>Here’s how things are going at Auraliya Luxe.</p></div>
    <a class="admin-primary-button" href="product-form.php"><i class="bi bi-plus-lg" aria-hidden="true"></i> Add a product</a>
</section>
<section class="admin-metrics" aria-label="Store overview">
    <article class="metric-card"><span class="metric-icon green"><i class="bi bi-bag-heart" aria-hidden="true"></i></span><span>Active products</span><strong><?= $counts['products'] ?></strong><a href="products.php">Manage collection <i class="bi bi-arrow-right" aria-hidden="true"></i></a></article>
    <article class="metric-card"><span class="metric-icon gold"><i class="bi bi-box-seam" aria-hidden="true"></i></span><span>Orders received</span><strong><?= $counts['orders'] ?></strong><a href="orders.php">View all orders <i class="bi bi-arrow-right" aria-hidden="true"></i></a></article>
    <article class="metric-card"><span class="metric-icon lilac"><i class="bi bi-people" aria-hidden="true"></i></span><span>Customer accounts</span><strong><?= $counts['customers'] ?></strong><a href="customers.php">Manage customers <i class="bi bi-arrow-right" aria-hidden="true"></i></a></article>
    <article class="metric-card"><span class="metric-icon blue"><i class="bi bi-currency-exchange" aria-hidden="true"></i></span><span>Order value</span><strong><?= e(moneyLkr($counts['revenue'])) ?></strong><small>Excludes cancelled orders</small></article>
</section>
<section class="admin-panel">
    <div class="admin-panel-heading">
        <div><span class="eyebrow">KEEP IN TOUCH</span><h2>Latest email signups <span class="admin-count"><?= count($emailSignups) ?></span></h2></div>
        <a class="admin-text-link" href="customers.php">View customer accounts <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
    </div>
    <p class="admin-muted">Newsletter opt-ins and customer registrations are shown separately; creating an account does not subscribe someone to marketing emails.</p>
    <?php if ($emailSignups === []): ?>
        <div class="admin-empty"><i class="bi bi-envelope" aria-hidden="true"></i><p>Newsletter subscribers and customer registrations will appear here.</p></div>
    <?php else: ?>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th>Email address</th><th>Source</th><th>Latest activity</th></tr></thead>
                <tbody>
                    <?php foreach ($emailSignups as $signup): ?>
                        <tr>
                            <td><strong><?= e($signup['email']) ?></strong></td>
                            <td>
                                <?php if ((int) $signup['is_subscriber'] === 1): ?><span class="status-pill status-confirmed">Newsletter</span><?php endif; ?>
                                <?php if ((int) $signup['is_customer'] === 1): ?><span class="status-pill status-pending">Customer account</span><?php endif; ?>
                            </td>
                            <td><?= e(date('M j, Y', strtotime((string) $signup['activity_at']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (count($emailSignups) === 12): ?><p class="admin-muted">Showing the latest 12 unique email addresses.</p><?php endif; ?>
    <?php endif; ?>
</section>
<section class="admin-panel">
    <div class="admin-panel-heading"><div><span class="eyebrow">FRESH FROM THE ISLAND</span><h2>Recent orders</h2></div><a class="admin-text-link" href="orders.php">See all orders <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
    <?php if ($orders === []): ?>
        <div class="admin-empty"><i class="bi bi-box-seam" aria-hidden="true"></i><p>Your first order will appear here.</p><a href="../shop.php">Visit the storefront</a></div>
    <?php else: ?>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th>Order</th><th>Customer</th><th>Date</th><th>Total</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($orders as $order): ?>
                        <tr><td class="table-order-id">#<?= (int) $order['id'] ?></td><td><strong><?= e($order['customer_name']) ?></strong><small><?= e($order['email']) ?></small></td><td><?= e(date('M j, Y', strtotime((string) $order['created_at']))) ?></td><td><?= e(moneyLkr((int) $order['total_lkr'])) ?></td><td><span class="status-pill status-<?= e($order['status']) ?>"><?= e(ucfirst($order['status'])) ?></span></td><td><a class="table-action" href="orders.php">Open</a></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php renderAdminEnd(); ?>
