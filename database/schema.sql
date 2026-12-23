CREATE DATABASE IF NOT EXISTS auraliya_luxe
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE auraliya_luxe;

CREATE TABLE IF NOT EXISTS products (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    sku VARCHAR(64) NOT NULL,
    name VARCHAR(160) NOT NULL,
    category VARCHAR(60) NOT NULL DEFAULT 'Accessories',
    description TEXT NOT NULL,
    image_path VARCHAR(500) NOT NULL,
    price_lkr INT UNSIGNED NOT NULL,
    badge VARCHAR(32) NOT NULL DEFAULT '',
    stock_quantity INT UNSIGNED NOT NULL DEFAULT 0,
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_products_sku (sku),
    KEY idx_products_category_active (category, is_active),
    KEY idx_products_featured (is_featured, is_active)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS product_images (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id INT UNSIGNED NOT NULL,
    image_path VARCHAR(500) NOT NULL,
    sort_order TINYINT UNSIGNED NOT NULL,
    is_cover TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_product_images_position (product_id, sort_order),
    KEY idx_product_images_cover (product_id, is_cover),
    CONSTRAINT fk_product_images_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS product_categories (
    name VARCHAR(60) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS product_artworks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    image_path VARCHAR(500) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_product_artworks_image_path (image_path)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    first_name VARCHAR(80) NOT NULL,
    last_name VARCHAR(80) NOT NULL,
    email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    phone VARCHAR(30) NOT NULL DEFAULT '',
    profile_image_path VARCHAR(500) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_customers_email (email)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customer_social_accounts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id BIGINT UNSIGNED NOT NULL,
    provider VARCHAR(16) NOT NULL,
    provider_subject VARCHAR(191) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_social_provider_subject (provider, provider_subject),
    UNIQUE KEY uq_social_customer_provider (customer_id, provider),
    CONSTRAINT fk_social_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admin_users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(160) NOT NULL,
    email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    profile_image_path VARCHAR(500) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admin_users_email (email)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_throttles (
    throttle_key CHAR(64) NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    window_started_at BIGINT UNSIGNED NOT NULL,
    locked_until BIGINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (throttle_key),
    KEY idx_login_throttles_window (window_started_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id BIGINT UNSIGNED NULL,
    customer_name VARCHAR(161) NOT NULL,
    email VARCHAR(254) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    delivery_address VARCHAR(1000) NOT NULL,
    city VARCHAR(80) NOT NULL DEFAULT 'Colombo',
    total_lkr BIGINT UNSIGNED NOT NULL,
    status ENUM('pending', 'confirmed', 'fulfilled', 'cancelled') NOT NULL DEFAULT 'pending',
    payment_method VARCHAR(32) NOT NULL DEFAULT 'cash_on_delivery',
    payment_status ENUM('unpaid', 'pending', 'paid', 'failed', 'refunded') NOT NULL DEFAULT 'unpaid',
    payment_reference VARCHAR(100) NULL,
    tracking_number VARCHAR(100) NULL,
    tracking_url VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_orders_customer (customer_id),
    KEY idx_orders_email (email),
    KEY idx_orders_created_at (created_at),
    KEY idx_orders_payment_status (payment_status),
    CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    product_name VARCHAR(160) NOT NULL,
    quantity TINYINT UNSIGNED NOT NULL,
    unit_price_lkr INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY idx_order_items_order_id (order_id),
    CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
    CONSTRAINT fk_order_items_product FOREIGN KEY (product_id) REFERENCES products (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_status_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(32) NOT NULL,
    note VARCHAR(500) NOT NULL DEFAULT '',
    admin_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_order_history_order (order_id, created_at),
    CONSTRAINT fk_order_history_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
    CONSTRAINT fk_order_history_admin FOREIGN KEY (admin_id) REFERENCES admin_users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payment_methods (
    code VARCHAR(32) NOT NULL,
    label VARCHAR(100) NOT NULL,
    instructions TEXT NOT NULL,
    is_enabled TINYINT(1) NOT NULL DEFAULT 0,
    sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (code)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payment_gateway_settings (
    id TINYINT UNSIGNED NOT NULL,
    merchant_id VARCHAR(100) NOT NULL DEFAULT '',
    merchant_secret_encrypted TEXT NULL,
    mode ENUM('sandbox', 'live') NOT NULL DEFAULT 'sandbox',
    is_enabled TINYINT(1) NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS store_settings (
    setting_key VARCHAR(64) NOT NULL,
    setting_value TEXT NOT NULL,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS content_pages (
    slug VARCHAR(40) NOT NULL,
    title VARCHAR(120) NOT NULL,
    body TEXT NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (slug)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customer_messages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id BIGINT UNSIGNED NULL,
    name VARCHAR(160) NOT NULL,
    email VARCHAR(254) NOT NULL,
    subject VARCHAR(160) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('new', 'read', 'replied') NOT NULL DEFAULT 'new',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_customer_messages_status (status, created_at),
    CONSTRAINT fk_customer_messages_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS newsletter_subscribers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email VARCHAR(254) NOT NULL,
    unsubscribe_token CHAR(64) NOT NULL,
    subscribed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_newsletter_email (email),
    UNIQUE KEY uq_newsletter_unsubscribe_token (unsubscribe_token)
) ENGINE=InnoDB;

INSERT IGNORE INTO products (id, sku, name, category, description, image_path, price_lkr, badge, stock_quantity, is_featured) VALUES
    (1, 'BATIK-0001', 'The Kandy Wrap', 'Apparel', 'Hand-dyed cotton wrap · 2.2 m.', 'assets/images/kandy-wrap.svg', 12800, 'Bestseller', 12, 1),
    (2, 'BATIK-0002', 'Cinnamon Bloom Scarf', 'Accessories', 'Artisan cotton voile scarf · 180 × 70 cm.', 'assets/images/cinnamon-bloom-scarf.svg', 6800, 'New', 18, 1),
    (3, 'BATIK-0003', 'Galle Garden Cushion', 'Home', 'Hand-printed cotton cushion cover · 45 × 45 cm.', 'assets/images/galle-garden-cushion.svg', 9200, '', 8, 0),
    (4, 'BATIK-0004', 'Sunset in Ella Pareo', 'Apparel', 'Hand-dyed cotton pareo · 1.8 m.', 'assets/images/sunset-ella-pareo.svg', 10500, 'Limited', 10, 1);

INSERT IGNORE INTO product_categories (name) VALUES
    ('Apparel'),
    ('Accessories'),
    ('Home');

INSERT IGNORE INTO product_artworks (name, image_path) VALUES
    ('The Kandy Wrap', 'assets/images/kandy-wrap.svg'),
    ('Cinnamon Bloom Scarf', 'assets/images/cinnamon-bloom-scarf.svg'),
    ('Galle Garden Cushion', 'assets/images/galle-garden-cushion.svg'),
    ('Sunset in Ella Pareo', 'assets/images/sunset-ella-pareo.svg');

INSERT IGNORE INTO product_images (product_id, image_path, sort_order, is_cover)
    SELECT id, image_path, 0, 1 FROM products;

INSERT IGNORE INTO payment_methods (code, label, instructions, is_enabled, sort_order) VALUES
    ('cash_on_delivery', 'Cash on delivery', 'Pay when your order arrives.', 1, 1),
    ('bank_transfer', 'Bank transfer', 'Bank details will be shared after your order is placed.', 1, 2),
    ('payhere', 'PayHere', 'Secure card and wallet payment through PayHere.', 0, 3);

INSERT IGNORE INTO payment_gateway_settings (id, mode, is_enabled) VALUES (1, 'sandbox', 0);

INSERT IGNORE INTO store_settings (setting_key, setting_value) VALUES
    ('announcement_text', 'Made with love in Sri Lanka · Complimentary island-wide delivery over LKR 15,000'),
    ('hero_line_1', 'A little island,'),
    ('hero_line_2', 'woven into'),
    ('hero_emphasis', 'every thread.'),
    ('hero_description', 'Handcrafted Sri Lankan batik, made slowly and thoughtfully by local hands.'),
    ('story_heading_1', 'Made slowly.'),
    ('story_heading_emphasis', 'Meant to stay.'),
    ('story_description', 'In little workshops across our island, makers draw with wax, dip into colour, and create something no machine ever could. Every curve tells a story. Every piece carries a little bit of home.'),
    ('promotion_heading_1', 'Good things,'),
    ('promotion_heading_emphasis', 'delivered gently.'),
    ('promotion_description', 'Join our list for first dibs on new batik drops, little island stories, and the occasional treat just for you.'),
    ('contact_email', 'hello@auraliya.example'),
    ('contact_phone', '+94 11 000 0000'),
    ('contact_address', 'Colombo, Sri Lanka'),
    ('bank_instructions', 'Bank transfer details will be shared with you after your order is placed.'),
    ('instagram_url', 'https://www.instagram.com/'),
    ('facebook_url', 'https://www.facebook.com/'),
    ('x_url', 'https://x.com/');

INSERT IGNORE INTO content_pages (slug, title, body) VALUES
    ('about', 'Our story', 'Auraliya Luxe celebrates the colours, craft, and living traditions of Sri Lankan batik. Replace this starter text with your studio story, artisan partnerships, and business details before publishing.'),
    ('privacy', 'Privacy policy', 'DRAFT TEMPLATE — Review with a qualified advisor and replace all placeholders before publishing.\n\nAuraliya Luxe collects the information customers provide to process orders, respond to enquiries, and send newsletters when they opt in.\n\nAdd your legal business name, registered address, contact email, data retention periods, analytics and cookie practices, processors, and a process for privacy requests. Explain how customers can unsubscribe from marketing messages.'),
    ('terms', 'Terms of service', 'DRAFT TEMPLATE — Review with a qualified advisor and replace all placeholders before publishing.\n\nAdd your legal business identity and address, product and pricing terms, order acceptance process, payment terms, delivery estimates, cancellation terms, limitation of liability, governing law, and customer-support contact details.'),
    ('shipping', 'Shipping policy', 'DRAFT TEMPLATE — Replace all placeholders with your real delivery terms before publishing.\n\nAdd delivery areas, carriers, delivery fees, free-shipping thresholds, dispatch timelines, estimated transit times, tracking instructions, and a contact for delayed or missing parcels.'),
    ('returns', 'Returns & exchanges', 'DRAFT TEMPLATE — Review with a qualified advisor and replace all placeholders before publishing.\n\nAdd your return window, eligible and excluded products, condition requirements, exchange process, refund timelines, return shipping costs, damaged-item process, and contact details.');
