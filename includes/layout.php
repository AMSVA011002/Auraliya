<?php
declare(strict_types=1);

require_once __DIR__ . '/app.php';

function renderSiteStart(string $title, string $description = 'Thoughtfully made Sri Lankan batik from Auraliya Luxe.'): void
{
    $customer = customerRecord();
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#f6f2eb">
        <meta name="description" content="<?= e($description) ?>">
        <link rel="icon" type="image/svg+xml" href="assets/images/favicon.svg">
        <title><?= e($title) ?> · Auraliya Luxe</title>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css" rel="stylesheet">
        <link href="assets/css/style.css" rel="stylesheet">
    </head>
    <body data-csrf-token="<?= e($_SESSION['csrf_token']) ?>" data-products="<?= e(json_encode(activeProducts(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>">
    <div class="announcement-bar">
        <p><?= e(storeSetting('announcement_text', 'Made with love in Sri Lanka · Complimentary island-wide delivery over LKR 15,000')) ?></p>
    </div>
    <header class="site-header sticky-top">
        <nav class="navbar navbar-expand-lg container site-nav" aria-label="Main navigation">
            <a class="navbar-brand brand-mark" href="index.php" aria-label="Auraliya Luxe home">
                <span class="brand-sun" aria-hidden="true">✳</span><span>AURALIYA <small>LUXE</small></span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavigation" aria-controls="mainNavigation" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="mainNavigation">
                <ul class="navbar-nav mx-auto">
                    <li class="nav-item"><a class="nav-link" href="shop.php">Shop all</a></li>
                    <li class="nav-item"><a class="nav-link" href="about.php">Our story</a></li>
                    <li class="nav-item"><a class="nav-link" href="index.php#promotions">Little luxuries</a></li>
                </ul>
                <div class="nav-account">
                    <?php if ($customer !== null): ?>
                        <a class="account-link" href="account.php"><i class="bi bi-person-circle" aria-hidden="true"></i> <?= e($customer['first_name']) ?></a>
                    <?php else: ?>
                        <a class="account-link" href="login.php">Sign in</a>
                        <a class="join-link" href="register.php">Join us</a>
                    <?php endif; ?>
                    <button class="cart-trigger" type="button" data-bs-toggle="offcanvas" data-bs-target="#cartDrawer" aria-controls="cartDrawer" aria-label="Open shopping bag">
                        <i class="bi bi-bag" aria-hidden="true"></i><span>Bag</span><span class="cart-count" id="cartCount" aria-live="polite">0</span>
                    </button>
                </div>
            </div>
        </nav>
    </header>
    <?php
}

function renderSiteFooter(): void
{
    $customer = customerRecord();
    $paymentMethods = enabledPaymentMethods();
    ?>
    <footer class="site-footer">
        <div class="container footer-main">
            <div>
                <a class="brand-mark footer-brand" href="index.php" aria-label="Auraliya Luxe home"><span class="brand-sun" aria-hidden="true">✳</span><span>AURALIYA <small>LUXE</small></span></a>
                <p>A little island, woven into every thread.<br>Thoughtfully made in Sri Lanka.</p>
            </div>
            <div class="footer-links">
                <a href="shop.php">Shop the collection</a>
                <a href="account.php">My account &amp; orders</a>
                <a href="about.php">About us</a>
                <a href="contact.php">Contact us</a>
                <a href="policy.php?slug=shipping">Shipping</a>
                <a href="policy.php?slug=returns">Returns &amp; exchanges</a>
                <a href="policy.php?slug=privacy">Privacy policy</a>
                <a href="policy.php?slug=terms">Terms of service</a>
                <a href="admin/login.php">Admin sign in</a>
            </div>
            <div class="footer-social">
                <span>FOLLOW OUR LITTLE WORLD</span>
                <a href="<?= e(storeSetting('instagram_url', 'https://www.instagram.com/')) ?>" aria-label="Instagram" rel="noopener noreferrer"><i class="bi bi-instagram" aria-hidden="true"></i></a>
                <a href="<?= e(storeSetting('facebook_url', 'https://www.facebook.com/')) ?>" aria-label="Facebook" rel="noopener noreferrer"><i class="bi bi-facebook" aria-hidden="true"></i></a>
                <a href="<?= e(storeSetting('x_url', 'https://x.com/')) ?>" aria-label="X" rel="noopener noreferrer"><i class="bi bi-twitter-x" aria-hidden="true"></i></a>
                <div class="footer-contact"><a href="mailto:<?= e(storeSetting('contact_email', 'hello@auraliya.example')) ?>"><?= e(storeSetting('contact_email', 'hello@auraliya.example')) ?></a><span><?= e(storeSetting('contact_phone', '+94 11 000 0000')) ?></span></div>
            </div>
        </div>
        <div class="container footer-bottom">
            <span>© <?= date('Y') ?> Auraliya Luxe. Made with love in Sri Lanka.</span>
            <span>Colombo · Sri Lanka</span>
            <span class="photo-credit">Workshop photography by <a href="https://commons.wikimedia.org/wiki/User:Peter_van_der_Sluijs">Peter van der Sluijs</a> · <a href="https://creativecommons.org/licenses/by-sa/3.0/">CC BY-SA 3.0</a></span>
        </div>
    </footer>

    <div class="offcanvas offcanvas-end cart-drawer" tabindex="-1" id="cartDrawer" aria-labelledby="cartDrawerLabel">
        <div class="offcanvas-header">
            <div><span class="eyebrow">YOUR LITTLE FINDS</span><h2 class="offcanvas-title" id="cartDrawerLabel">Your bag <span id="drawerCount">(0)</span></h2></div>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close bag"></button>
        </div>
        <div class="offcanvas-body">
            <div id="cartItems" class="cart-items"></div>
            <div id="emptyCart" class="empty-cart"><span aria-hidden="true">✳</span><p>Your bag is taking a little breather.</p><a class="text-link" href="shop.php">Find something lovely</a></div>
            <div class="cart-summary" id="cartSummary" hidden>
                <div class="cart-total"><span>Subtotal</span><strong id="cartSubtotal">LKR 0</strong></div>
                <p>Delivery is confirmed when we receive your order.</p>
                <button class="button button-dark w-100" type="button" id="checkoutButton">Continue to checkout <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
            </div>
        </div>
    </div>

    <div class="modal fade checkout-modal" id="checkoutModal" tabindex="-1" aria-labelledby="checkoutModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div><span class="eyebrow">ONE LAST LITTLE THING</span><h2 class="modal-title" id="checkoutModalLabel">Where should we send it?</h2></div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close checkout"></button>
                </div>
                <div class="modal-body">
                    <form id="checkoutForm">
                        <div class="mb-3"><label for="customerName" class="form-label">Your name</label><input id="customerName" name="name" class="form-control" autocomplete="name" maxlength="161" value="<?= e($customer ? $customer['first_name'] . ' ' . $customer['last_name'] : '') ?>" required></div>
                        <div class="mb-3"><label for="customerEmail" class="form-label">Email address</label><input id="customerEmail" name="email" class="form-control" type="email" autocomplete="email" maxlength="254" value="<?= e($customer['email'] ?? '') ?>" required></div>
                        <div class="mb-3"><label for="customerPhone" class="form-label">Phone number</label><input id="customerPhone" name="phone" class="form-control" type="tel" autocomplete="tel" maxlength="30" value="<?= e($customer['phone'] ?? '') ?>" required></div>
                        <div class="mb-3"><label for="customerAddress" class="form-label">Delivery address</label><textarea id="customerAddress" name="address" class="form-control" rows="3" autocomplete="street-address" maxlength="1000" required></textarea></div>
                        <div class="mb-3"><label for="customerCity" class="form-label">City</label><input id="customerCity" name="city" class="form-control" autocomplete="address-level2" maxlength="80" value="Colombo" required></div>
                        <div class="mb-3"><label for="paymentMethod" class="form-label">Payment method</label>
                            <?php if ($paymentMethods === []): ?>
                                <p class="form-text text-danger">Checkout is temporarily unavailable. Please contact us.</p>
                                <select id="paymentMethod" name="payment_method" class="form-select" disabled required><option value="">No payment methods are available</option></select>
                            <?php else: ?>
                                <select id="paymentMethod" name="payment_method" class="form-select" required>
                                    <?php foreach ($paymentMethods as $index => $method): ?>
                                        <option value="<?= e($method['code']) ?>" data-instructions="<?= e($method['instructions']) ?>" <?= $index === 0 ? 'selected' : '' ?>><?= e($method['label']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="form-text" id="paymentInstructions"><?= e($paymentMethods[0]['instructions']) ?></small>
                            <?php endif; ?>
                        </div>
                        <div class="checkout-total"><span>Order subtotal</span><strong id="checkoutSubtotal">LKR 0</strong></div>
                        <p class="checkout-note">Our team will contact you to confirm delivery and payment.</p>
                        <p class="form-feedback" id="checkoutFeedback" aria-live="polite"></p>
                        <button class="button button-dark w-100" type="submit" id="placeOrderButton" <?= $paymentMethods === [] ? 'disabled' : '' ?>>Place my order <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
                    </form>
                    <div id="orderSuccess" class="order-success" hidden><span>✳</span><h3>Lovely choice.</h3><p id="orderSuccessMessage">Your order has been received. We’ll be in touch shortly to confirm the details.</p><button type="button" class="button button-dark" data-bs-dismiss="modal">Back to the sunshine</button></div>
                </div>
            </div>
        </div>
    </div>

    <div class="toast-container position-fixed bottom-0 end-0 p-3">
        <div id="cartToast" class="toast align-items-center border-0" role="status" aria-live="polite" aria-atomic="true">
            <div class="d-flex"><div class="toast-body">A little loveliness, added to your bag.</div><button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button></div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/search.js" defer></script>
    <script src="assets/js/app.js" defer></script>
    </body>
    </html>
    <?php
}
