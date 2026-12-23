<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
$customer = customerRecord();

renderSiteStart('Contact Us', 'Get in touch with the Auraliya Luxe team about your order, our batik collection, or a collaboration.');
?>
<main class="content-page container section-space">
    <div class="page-intro">
        <span class="eyebrow">WE’RE HERE FOR YOU</span>
        <h1>Say a little <em>hello.</em></h1>
        <p>Questions about an order or a piece? Leave us a note and our team will be in touch.</p>
    </div>
    <div class="contact-layout">
        <section class="contact-details">
            <h2>Find us here</h2>
            <p><i class="bi bi-envelope" aria-hidden="true"></i> <a href="mailto:<?= e(storeSetting('contact_email', 'hello@auraliya.example')) ?>"><?= e(storeSetting('contact_email', 'hello@auraliya.example')) ?></a></p>
            <p><i class="bi bi-telephone" aria-hidden="true"></i> <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', storeSetting('contact_phone', '+94 11 000 0000'))) ?>"><?= e(storeSetting('contact_phone', '+94 11 000 0000')) ?></a></p>
            <p><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= e(storeSetting('contact_address', 'Colombo, Sri Lanka')) ?></p>
        </section>
        <section class="contact-form-panel">
            <form id="contactForm">
                <div class="auth-field"><label for="contactName">Your name</label><input id="contactName" name="name" maxlength="160" value="<?= e($customer ? $customer['first_name'] . ' ' . $customer['last_name'] : '') ?>" required></div>
                <div class="auth-field"><label for="contactEmail">Email address</label><input id="contactEmail" name="email" type="email" maxlength="254" value="<?= e($customer['email'] ?? '') ?>" required></div>
                <div class="auth-field"><label for="contactSubject">Subject</label><input id="contactSubject" name="subject" maxlength="160" required></div>
                <div class="auth-field"><label for="contactMessage">Your message</label><textarea id="contactMessage" name="message" rows="5" maxlength="5000" required></textarea></div>
                <p class="form-feedback" id="contactFeedback" aria-live="polite"></p>
                <button class="button button-dark" type="submit">Send your note <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
            </form>
        </section>
    </div>
</main>
<?php renderSiteFooter(); ?>
