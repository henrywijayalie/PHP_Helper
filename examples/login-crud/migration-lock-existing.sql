-- For already installed demos created before app_installation existed.
-- This migration deliberately locks web setup even if the existing users table is empty.
CREATE TABLE app_installation (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    installed_at DATETIME NULL
) ENGINE=InnoDB;
INSERT INTO app_installation (id, installed_at) VALUES (1, CURRENT_TIMESTAMP);
