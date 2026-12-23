USE auraliya_luxe;

CREATE TABLE IF NOT EXISTS product_categories (
    name VARCHAR(60) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (name)
) ENGINE=InnoDB;

INSERT IGNORE INTO product_categories (name)
    SELECT DISTINCT category FROM products WHERE category IS NOT NULL AND category <> '';

CREATE TABLE IF NOT EXISTS product_artworks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    image_path VARCHAR(500) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_product_artworks_image_path (image_path)
) ENGINE=InnoDB;

INSERT IGNORE INTO product_artworks (name, image_path) VALUES
    ('The Kandy Wrap', 'assets/images/kandy-wrap.svg'),
    ('Cinnamon Bloom Scarf', 'assets/images/cinnamon-bloom-scarf.svg'),
    ('Galle Garden Cushion', 'assets/images/galle-garden-cushion.svg'),
    ('Sunset in Ella Pareo', 'assets/images/sunset-ella-pareo.svg');
