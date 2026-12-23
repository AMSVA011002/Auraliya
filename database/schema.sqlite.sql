PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS products (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    sku TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    category TEXT NOT NULL DEFAULT 'Accessories',
    description TEXT NOT NULL,
    image_path TEXT NOT NULL,
    price_lkr INTEGER NOT NULL,
    badge TEXT NOT NULL DEFAULT '',
    stock_quantity INTEGER NOT NULL DEFAULT 0,
    is_featured INTEGER NOT NULL DEFAULT 0,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_products_category_active ON products(category, is_active);
CREATE INDEX IF NOT EXISTS idx_products_featured ON products(is_featured, is_active);

CREATE TABLE IF NOT EXISTS product_categories (
    name TEXT PRIMARY KEY,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS product_artworks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    image_path TEXT NOT NULL UNIQUE,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS customers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    first_name TEXT NOT NULL,
    last_name TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    phone TEXT NOT NULL DEFAULT '',
    profile_image_path TEXT,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS admin_users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    full_name TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    profile_image_path TEXT,
    is_active INTEGER NOT NULL DEFAULT 1,
    last_login_at TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS login_throttles (
    throttle_key TEXT PRIMARY KEY,
    attempts INTEGER NOT NULL DEFAULT 0,
    window_started_at INTEGER NOT NULL,
    locked_until INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_login_throttles_window ON login_throttles(window_started_at);

CREATE TABLE IF NOT EXISTS orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    customer_id INTEGER,
    customer_name TEXT NOT NULL,
    email TEXT NOT NULL,
    phone TEXT NOT NULL,
    delivery_address TEXT NOT NULL,
    city TEXT NOT NULL DEFAULT 'Colombo',
    total_lkr INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'confirmed', 'fulfilled', 'cancelled')),
    payment_method TEXT NOT NULL DEFAULT 'cash_on_delivery',
    payment_status TEXT NOT NULL DEFAULT 'unpaid' CHECK (payment_status IN ('unpaid', 'pending', 'paid', 'failed', 'refunded')),
    payment_reference TEXT,
    tracking_number TEXT,
    tracking_url TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_orders_customer ON orders(customer_id);
CREATE INDEX IF NOT EXISTS idx_orders_email ON orders(email);
CREATE INDEX IF NOT EXISTS idx_orders_created_at ON orders(created_at);
CREATE INDEX IF NOT EXISTS idx_orders_payment_status ON orders(payment_status);

CREATE TABLE IF NOT EXISTS order_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    product_name TEXT NOT NULL,
    quantity INTEGER NOT NULL,
    unit_price_lkr INTEGER NOT NULL,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id)
);
CREATE INDEX IF NOT EXISTS idx_order_items_order_id ON order_items(order_id);

CREATE TABLE IF NOT EXISTS order_status_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    status TEXT NOT NULL,
    note TEXT NOT NULL DEFAULT '',
    admin_id INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id) REFERENCES admin_users(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_order_history_order ON order_status_history(order_id, created_at);

CREATE TABLE IF NOT EXISTS product_images (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id INTEGER NOT NULL,
    image_path TEXT NOT NULL,
    sort_order INTEGER NOT NULL,
    is_cover INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (product_id, sort_order),
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_product_images_cover ON product_images(product_id, is_cover);

CREATE TABLE IF NOT EXISTS customer_social_accounts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    customer_id INTEGER NOT NULL,
    provider TEXT NOT NULL,
    provider_subject TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (provider, provider_subject),
    UNIQUE (customer_id, provider),
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS payment_methods (
    code TEXT PRIMARY KEY,
    label TEXT NOT NULL,
    instructions TEXT NOT NULL DEFAULT '',
    is_enabled INTEGER NOT NULL DEFAULT 0,
    sort_order INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS payment_gateway_settings (
    id INTEGER PRIMARY KEY CHECK (id = 1),
    merchant_id TEXT NOT NULL DEFAULT '',
    merchant_secret_encrypted TEXT,
    mode TEXT NOT NULL DEFAULT 'sandbox' CHECK (mode IN ('sandbox', 'live')),
    is_enabled INTEGER NOT NULL DEFAULT 0,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS store_settings (
    setting_key TEXT PRIMARY KEY,
    setting_value TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS content_pages (
    slug TEXT PRIMARY KEY,
    title TEXT NOT NULL,
    body TEXT NOT NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS customer_messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    customer_id INTEGER,
    name TEXT NOT NULL,
    email TEXT NOT NULL,
    subject TEXT NOT NULL,
    message TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'new' CHECK (status IN ('new', 'read', 'replied')),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_customer_messages_status ON customer_messages(status, created_at);

CREATE TABLE IF NOT EXISTS newsletter_subscribers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL UNIQUE,
    unsubscribe_token TEXT NOT NULL,
    subscribed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_newsletter_unsubscribe_token ON newsletter_subscribers(unsubscribe_token);

INSERT OR IGNORE INTO products (id, sku, name, category, description, image_path, price_lkr, badge, stock_quantity, is_featured) VALUES
    (1, 'BATIK-0001', 'The Kandy Wrap', 'Apparel', 'Hand-dyed cotton wrap · 2.2 m.', 'assets/images/kandy-wrap.svg', 12800, 'Bestseller', 12, 1),
    (2, 'BATIK-0002', 'Cinnamon Bloom Scarf', 'Accessories', 'Artisan cotton voile scarf · 180 × 70 cm.', 'assets/images/cinnamon-bloom-scarf.svg', 6800, 'New', 18, 1),
    (3, 'BATIK-0003', 'Galle Garden Cushion', 'Home', 'Hand-printed cotton cushion cover · 45 × 45 cm.', 'assets/images/galle-garden-cushion.svg', 9200, '', 8, 0),
    (4, 'BATIK-0004', 'Sunset in Ella Pareo', 'Apparel', 'Hand-dyed cotton pareo · 1.8 m.', 'assets/images/sunset-ella-pareo.svg', 10500, 'Limited', 10, 1);

INSERT OR IGNORE INTO product_categories (name) VALUES
    ('Apparel'),
    ('Accessories'),
    ('Home');

INSERT OR IGNORE INTO product_artworks (name, image_path) VALUES
    ('The Kandy Wrap', 'assets/images/kandy-wrap.svg'),
    ('Cinnamon Bloom Scarf', 'assets/images/cinnamon-bloom-scarf.svg'),
    ('Galle Garden Cushion', 'assets/images/galle-garden-cushion.svg'),
    ('Sunset in Ella Pareo', 'assets/images/sunset-ella-pareo.svg');

INSERT OR IGNORE INTO product_images (product_id, image_path, sort_order, is_cover)
    SELECT id, image_path, 0, 1 FROM products;

INSERT OR IGNORE INTO payment_methods (code, label, instructions, is_enabled, sort_order) VALUES
    ('cash_on_delivery', 'Cash on delivery', 'Pay when your order arrives.', 1, 1),
    ('bank_transfer', 'Bank transfer', 'Bank details will be shared after your order is placed.', 1, 2),
    ('payhere', 'PayHere', 'Secure card and wallet payment through PayHere.', 0, 3);

INSERT OR IGNORE INTO payment_gateway_settings (id, mode, is_enabled) VALUES (1, 'sandbox', 0);

INSERT OR IGNORE INTO store_settings (setting_key, setting_value) VALUES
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

INSERT OR IGNORE INTO content_pages (slug, title, body) VALUES
    ('about', 'Our story', 'Auraliya Luxe celebrates the colours, craft, and living traditions of Sri Lankan batik. Replace this starter text with your studio story, artisan partnerships, and business details before publishing.'),
    ('privacy', 'Privacy policy', 'DRAFT TEMPLATE — Review with a qualified advisor and replace all placeholders before publishing.' || char(10) || char(10) || 'Auraliya Luxe collects the information customers provide to process orders, respond to enquiries, and send newsletters when they opt in.' || char(10) || char(10) || 'Add your legal business name, registered address, contact email, data retention periods, analytics and cookie practices, processors, and a process for privacy requests. Explain how customers can unsubscribe from marketing messages.'),
    ('terms', 'Terms of service', 'DRAFT TEMPLATE — Review with a qualified advisor and replace all placeholders before publishing.' || char(10) || char(10) || 'Add your legal business identity and address, product and pricing terms, order acceptance process, payment terms, delivery estimates, cancellation terms, limitation of liability, governing law, and customer-support contact details.'),
    ('shipping', 'Shipping policy', 'DRAFT TEMPLATE — Replace all placeholders with your real delivery terms before publishing.' || char(10) || char(10) || 'Add delivery areas, carriers, delivery fees, free-shipping thresholds, dispatch timelines, estimated transit times, tracking instructions, and a contact for delayed or missing parcels.'),
    ('returns', 'Returns & exchanges', 'DRAFT TEMPLATE — Review with a qualified advisor and replace all placeholders before publishing.' || char(10) || char(10) || 'Add your return window, eligible and excluded products, condition requirements, exchange process, refund timelines, return shipping costs, damaged-item process, and contact details.');
