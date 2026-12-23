<?php
declare(strict_types=1);

require_once __DIR__ . '/app.php';

function renderSocialLoginOptions(string $intent = 'login'): void
{
    $providers = [
        'google' => ['Google', 'bi-google'],
        'facebook' => ['Facebook', 'bi-facebook'],
        'x' => ['X', 'bi-twitter-x'],
    ];
    $baseUrl = appBaseUrl();
    $configured = [];
    foreach ($providers as $provider => [$label, $icon]) {
        if ($baseUrl !== null && socialProviderConfig($provider) !== null) {
            $configured[$provider] = [$label, $icon];
        }
    }
    ?>
    <div class="social-login-options">
        <span class="social-login-divider">OR CONTINUE WITH</span>
        <?php if ($configured === []): ?>
            <p class="social-login-unavailable">Social sign-in will appear here when provider credentials and APP_BASE_URL are configured.</p>
        <?php else: ?>
            <div class="social-login-buttons">
                <?php foreach ($configured as $provider => [$label, $icon]): ?>
                    <a class="social-login-button" href="auth/social.php?provider=<?= e($provider) ?>&amp;intent=<?= e($intent) ?>"><i class="bi <?= e($icon) ?>" aria-hidden="true"></i> <?= e($label) ?></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
}
