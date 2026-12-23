<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$token = inputString($_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET, 'token');
$result = inputString($_GET, 'result');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        $result = 'invalid';
    } else {
        $statement = database()->prepare('DELETE FROM newsletter_subscribers WHERE unsubscribe_token = :token');
        $statement->execute(['token' => $token]);
        redirect('newsletter-unsubscribe.php?result=' . ($statement->rowCount() > 0 ? 'done' : 'invalid'));
    }
}

$validToken = preg_match('/^[a-f0-9]{64}$/', $token) === 1;
$subscriptionExists = false;
if ($validToken && !in_array($result, ['done', 'invalid'], true)) {
    $statement = database()->prepare('SELECT 1 FROM newsletter_subscribers WHERE unsubscribe_token = :token');
    $statement->execute(['token' => $token]);
    $subscriptionExists = $statement->fetchColumn() !== false;
}

renderSiteStart('Newsletter preferences');
?>
<main class="auth-page container section-space">
    <section class="auth-card">
        <span class="eyebrow">YOUR EMAIL PREFERENCES</span>
        <?php if ($result === 'done'): ?>
            <h1>You’re <em>unsubscribed.</em></h1>
            <p class="auth-intro">This email address has been removed from promotional emails.</p>
        <?php elseif ($result === 'invalid' || !$subscriptionExists): ?>
            <h1>Link <em>unavailable.</em></h1>
            <p class="auth-intro">This unsubscribe link is invalid or has already been used.</p>
        <?php else: ?>
            <h1>Leave the <em>list?</em></h1>
            <p class="auth-intro">Confirm below to stop promotional emails from Auraliya Luxe.</p>
            <form method="post" action="newsletter-unsubscribe.php">
                <?= csrfField() ?>
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <button class="button button-dark w-100" type="submit">Unsubscribe from promotions</button>
            </form>
        <?php endif; ?>
    </section>
</main>
<?php renderSiteFooter(); ?>
