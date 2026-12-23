USE auraliya_luxe;

CREATE TABLE IF NOT EXISTS newsletter_subscribers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email VARCHAR(254) NOT NULL,
    subscribed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_newsletter_email (email)
) ENGINE=InnoDB;

ALTER TABLE newsletter_subscribers
    ADD COLUMN unsubscribe_token CHAR(64) NULL AFTER email;

UPDATE newsletter_subscribers
SET unsubscribe_token = SHA2(CONCAT(LOWER(email), ':', UUID()), 256)
WHERE unsubscribe_token IS NULL OR unsubscribe_token = '';

ALTER TABLE newsletter_subscribers
    MODIFY unsubscribe_token CHAR(64) NOT NULL,
    ADD UNIQUE KEY uq_newsletter_unsubscribe_token (unsubscribe_token);
