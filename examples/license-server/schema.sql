CREATE TABLE licenses (
    fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    user_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    starts_on DATE NOT NULL,
    expires_on DATE NOT NULL,
    revoked_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX ix_license_user (user_id),
    CHECK (starts_on <= expires_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
