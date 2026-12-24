<?php
declare(strict_types=1);

require_once __DIR__ . '/app.php';

function renderAdminStart(string $title, string $active): void
{
    $admin = requireAdmin();
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#060c3b">
        <link rel="icon" type="image/svg+xml" href="../assets/images/favicon.svg">
        <title><?= e($title) ?> · Auraliya Luxe Admin</title>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css" rel="stylesheet">
        <link href="../assets/css/style.css" rel="stylesheet">
        <link href="../assets/css/admin.css" rel="stylesheet">
    </head>
    <body class="admin-body">
    <aside class="admin-sidebar">
        <a class="brand-mark admin-brand" href="index.php"><span class="brand-sun" aria-hidden="true">✳</span><span>AURALIYA <small>ADMIN</small></span></a>
        <span class="admin-menu-label">STORE MANAGEMENT</span>
        <nav aria-label="Admin navigation">
            <a class="<?= $active === 'dashboard' ? 'active' : '' ?>" href="index.php"><i class="bi bi-grid-1x2" aria-hidden="true"></i> Dashboard</a>
            <a class="<?= $active === 'products' ? 'active' : '' ?>" href="products.php"><i class="bi bi-bag" aria-hidden="true"></i> Products</a>
            <a class="<?= $active === 'categories' ? 'active' : '' ?>" href="categories.php"><i class="bi bi-tags" aria-hidden="true"></i> Categories</a>
            <a class="<?= $active === 'artworks' ? 'active' : '' ?>" href="artworks.php"><i class="bi bi-images" aria-hidden="true"></i> Artwork library</a>
            <a class="<?= $active === 'orders' ? 'active' : '' ?>" href="orders.php"><i class="bi bi-box-seam" aria-hidden="true"></i> Orders</a>
            <a class="<?= $active === 'customers' ? 'active' : '' ?>" href="customers.php"><i class="bi bi-people" aria-hidden="true"></i> Customers</a>
            <a class="<?= $active === 'messages' ? 'active' : '' ?>" href="messages.php"><i class="bi bi-chat-dots" aria-hidden="true"></i> Messages</a>
            <a class="<?= $active === 'email' ? 'active' : '' ?>" href="email-settings.php"><i class="bi bi-envelope-at" aria-hidden="true"></i> Email settings</a>
            <a class="<?= $active === 'settings' ? 'active' : '' ?>" href="settings.php"><i class="bi bi-sliders" aria-hidden="true"></i> Store settings</a>
            <a class="<?= $active === 'pages' ? 'active' : '' ?>" href="pages.php"><i class="bi bi-file-text" aria-hidden="true"></i> Content pages</a>
            <a class="<?= $active === 'payments' ? 'active' : '' ?>" href="payments.php"><i class="bi bi-credit-card" aria-hidden="true"></i> Payments</a>
            <a class="<?= $active === 'profile' ? 'active' : '' ?>" href="profile.php"><i class="bi bi-person-circle" aria-hidden="true"></i> Admin profile</a>
            <a class="<?= $active === 'admins' ? 'active' : '' ?>" href="admins.php"><i class="bi bi-person-add" aria-hidden="true"></i> Admin users</a>
        </nav>
        <div class="admin-sidebar-bottom"><a href="../index.php"><i class="bi bi-arrow-up-right" aria-hidden="true"></i> View storefront</a></div>
    </aside>
    <div class="admin-main">
        <header class="admin-topbar">
            <div class="admin-mobile-brand"><a class="brand-mark" href="index.php"><span class="brand-sun" aria-hidden="true">✳</span><span>AURALIYA <small>ADMIN</small></span></a></div>
            <span class="admin-breadcrumb">Store management <i class="bi bi-chevron-right" aria-hidden="true"></i> <?= e($title) ?></span>
            <div class="admin-user"><?php if (!empty($admin['profile_image_path'])): ?><img class="admin-avatar" src="../<?= e($admin['profile_image_path']) ?>" alt=""><?php else: ?><span class="admin-avatar"><?= e(strtoupper(substr($admin['full_name'], 0, 1))) ?></span><?php endif; ?><span><?= e($admin['full_name']) ?></span><form method="post" action="logout.php"><?= csrfField() ?><button type="submit" aria-label="Sign out"><i class="bi bi-box-arrow-right" aria-hidden="true"></i></button></form></div>
        </header>
        <main class="admin-content">
            <?php $flash = takeFlash(); ?>
            <?php if ($flash !== null): ?><div class="admin-alert <?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
    <?php
}

function renderAdminEnd(): void
{
    ?>
        </main>
    </div>
    <script src="../assets/js/search.js" defer></script>
    </body>
    </html>
    <?php
}
