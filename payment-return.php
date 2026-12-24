<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$databaseError = false;
$customer = null;
$pdo = null;
try {
    $pdo = database();
    $pdo->beginTransaction();
    expireStalePayHereOrders($pdo);
    $pdo->commit();
    $customer = customerRecord();
} catch (PDOException $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Auraliya payment return update failed: ' . $exception->getMessage());
    $databaseError = true;
}
renderSiteStart('Payment update');
?>
<main class="content-page container section-space">
    <div class="empty-state payment-return-state">
        <span aria-hidden="true">✳</span>
        <?php if ($databaseError): ?>
            <p>We could not refresh your order details just now. Your payment is still being verified; please check your account again shortly.</p>
        <?php endif; ?>
        <?php if (inputString($_GET, 'cancelled') === '1'): ?>
            <h1>Your checkout was not completed.</h1>
            <p>Your order remains pending while we wait for PayHere’s secure notification. If payment is not completed, its inventory reservation is released automatically after 30 minutes.</p>
        <?php else: ?>
            <h1>Thank you for visiting PayHere.</h1>
            <p>Your payment is being verified. This page is not proof of payment; the order status updates after PayHere confirms it securely.</p>
        <?php endif; ?>
        <a class="button button-dark" href="<?= $customer !== null ? 'account.php' : 'shop.php' ?>"><?= $customer !== null ? 'View my orders' : 'Back to the collection' ?></a>
    </div>
</main>
<?php renderSiteFooter(); ?>
