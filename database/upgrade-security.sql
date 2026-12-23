USE auraliya_luxe;

CREATE TABLE IF NOT EXISTS login_throttles (
    throttle_key CHAR(64) NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    window_started_at BIGINT UNSIGNED NOT NULL,
    locked_until BIGINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (throttle_key),
    KEY idx_login_throttles_window (window_started_at)
) ENGINE=InnoDB;
