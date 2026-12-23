ALTER TABLE products
    ADD COLUMN sku VARCHAR(64) NULL,
    ADD COLUMN category VARCHAR(60) NOT NULL DEFAULT 'Accessories',
    ADD COLUMN description TEXT NULL,
    ADD COLUMN image_path VARCHAR(500) NOT NULL DEFAULT 'assets/images/kandy-wrap.svg',
    ADD COLUMN badge VARCHAR(32) NOT NULL DEFAULT '',
    ADD COLUMN stock_quantity INT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN is_featured TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

UPDATE products SET sku = CONCAT('BATIK-', LPAD(id, 4, '0')) WHERE sku IS NULL;
UPDATE products SET description = CONCAT('Handcrafted Sri Lankan batik: ', name) WHERE description IS NULL;

ALTER TABLE products
    MODIFY sku VARCHAR(64) NOT NULL,
    MODIFY description TEXT NOT NULL,
    ADD UNIQUE KEY uq_products_sku (sku),
    ADD KEY idx_products_category_active (category, is_active),
    ADD KEY idx_products_featured (is_featured, is_active);

UPDATE products SET category = 'Apparel', description = 'Hand-dyed cotton wrap · 2.2 m.', image_path = 'assets/images/kandy-wrap.svg', badge = 'Bestseller', stock_quantity = 12, is_featured = 1 WHERE id = 1;
UPDATE products SET category = 'Accessories', description = 'Artisan cotton voile scarf · 180 × 70 cm.', image_path = 'assets/images/cinnamon-bloom-scarf.svg', badge = 'New', stock_quantity = 18, is_featured = 1 WHERE id = 2;
UPDATE products SET category = 'Home', description = 'Hand-printed cotton cushion cover · 45 × 45 cm.', image_path = 'assets/images/galle-garden-cushion.svg', badge = '', stock_quantity = 8, is_featured = 0 WHERE id = 3;
UPDATE products SET category = 'Apparel', description = 'Hand-dyed cotton pareo · 1.8 m.', image_path = 'assets/images/sunset-ella-pareo.svg', badge = 'Limited', stock_quantity = 10, is_featured = 1 WHERE id = 4;

CREATE TABLE customers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(80) NOT NULL,
    last_name VARCHAR(80) NOT NULL,
    email VARCHAR(254) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    phone VARCHAR(30) NOT NULL DEFAULT '',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE admin_users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(160) NOT NULL,
    email VARCHAR(254) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

ALTER TABLE orders
    MODIFY customer_name VARCHAR(161) NOT NULL,
    ADD COLUMN customer_id BIGINT UNSIGNED NULL,
    ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    ADD KEY idx_orders_customer (customer_id),
    ADD CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL;
