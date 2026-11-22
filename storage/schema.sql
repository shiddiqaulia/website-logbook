CREATE TABLE users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(254) COLLATE utf8mb4_bin NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'member') NOT NULL,
    unit VARCHAR(64),
    admin_slot TINYINT AS (CASE WHEN role = 'admin' THEN 1 ELSE NULL END) PERSISTENT,
    UNIQUE KEY one_super_admin (admin_slot)
) ENGINE=InnoDB;

CREATE TABLE activities (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    category VARCHAR(32) NOT NULL,
    date CHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    title TEXT NOT NULL,
    details TEXT NOT NULL,
    english TEXT NOT NULL,
    owner_id BIGINT UNSIGNED,
    unit VARCHAR(64) NOT NULL DEFAULT 'enterprise-it',
    KEY activities_period (date, category),
    KEY activity_unit_period (unit, date),
    CONSTRAINT activity_owner FOREIGN KEY (owner_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE evidence (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    activity_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(180) NOT NULL,
    mime VARCHAR(100) NOT NULL,
    data MEDIUMBLOB NOT NULL,
    CONSTRAINT evidence_activity FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE login_attempts (
    bucket VARCHAR(45) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    window_start BIGINT NOT NULL,
    attempts INT UNSIGNED NOT NULL
) ENGINE=InnoDB;
