<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-layout.php';
requireAdmin();

$allowedStatuses = ['new', 'read', 'replied'];
$filter = inputString($_GET, 'status');
if (!in_array($filter, $allowedStatuses, true)) {
    $filter = '';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $messageId = filter_var(inputString($_POST, 'message_id'), FILTER_VALIDATE_INT);
    $status = inputString($_POST, 'status');
    if ($messageId === false || $messageId === null || $messageId < 1 || !in_array($status, $allowedStatuses, true)) {
        setFlash('error', 'That message update was not valid.');
    } else {
        $statement = database()->prepare('UPDATE customer_messages SET status = :status WHERE id = :id');
        $statement->execute(['status' => $status, 'id' => $messageId]);
        setFlash('success', 'Message status updated.');
    }
    redirect('messages.php' . ($filter !== '' ? '?status=' . rawurlencode($filter) : ''));
}

$sql = 'SELECT id, customer_id, name, email, subject, message, status, created_at FROM customer_messages';
$parameters = [];
if ($filter !== '') {
    $sql .= ' WHERE status = :status';
    $parameters['status'] = $filter;
}
$sql .= ' ORDER BY created_at DESC LIMIT 100';
$statement = database()->prepare($sql);
$statement->execute($parameters);
$messages = $statement->fetchAll();

renderAdminStart('Contact messages', 'messages');
?>
<section class="admin-page-heading"><div><span class="eyebrow">NOTES FROM YOUR CUSTOMERS</span><h1>Contact messages</h1><p>Review customer questions and keep track of replies.</p></div></section>
<section class="admin-panel">
    <div class="admin-page-tabs" aria-label="Filter messages">
        <a class="<?= $filter === '' ? 'active' : '' ?>" href="messages.php">All</a>
        <?php foreach ($allowedStatuses as $status): ?><a class="<?= $filter === $status ? 'active' : '' ?>" href="messages.php?status=<?= e($status) ?>"><?= e(ucfirst($status)) ?></a><?php endforeach; ?>
    </div>
    <?php if ($messages === []): ?><div class="admin-empty"><i class="bi bi-chat-dots" aria-hidden="true"></i><p>No messages here.</p></div><?php else: ?>
        <div class="admin-message-list">
            <?php foreach ($messages as $message): ?>
                <article class="admin-message-card">
                    <div class="admin-message-heading"><div><span class="status-pill status-<?= e($message['status'] === 'new' ? 'pending' : 'confirmed') ?>"><?= e(ucfirst($message['status'])) ?></span><h2><?= e($message['subject']) ?></h2><p><?= e($message['name']) ?> · <a href="mailto:<?= e($message['email']) ?>"><?= e($message['email']) ?></a> · <?= e(date('M j, Y · g:i a', strtotime((string) $message['created_at']))) ?></p></div><?php if ($message['customer_id'] !== null): ?><a class="table-action" href="customer.php?id=<?= (int) $message['customer_id'] ?>">Customer profile</a><?php endif; ?></div>
                    <p class="admin-message-body"><?= nl2br(e($message['message'])) ?></p>
                    <form method="post" action="messages.php<?= $filter !== '' ? '?status=' . rawurlencode($filter) : '' ?>">
                        <?= csrfField() ?><input type="hidden" name="message_id" value="<?= (int) $message['id'] ?>">
                        <label class="visually-hidden" for="messageStatus-<?= (int) $message['id'] ?>">Message status</label>
                        <select id="messageStatus-<?= (int) $message['id'] ?>" name="status"><?php foreach ($allowedStatuses as $status): ?><option value="<?= e($status) ?>" <?= $message['status'] === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option><?php endforeach; ?></select>
                        <button class="admin-secondary-button" type="submit">Update status</button>
                    </form>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php renderAdminEnd(); ?>
