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

CREATE TABLE IF NOT EXISTS monthly_summaries (
    user_id BIGINT UNSIGNED NOT NULL,
    report_month CHAR(7) NOT NULL,
    sections JSON NOT NULL,
    PRIMARY KEY (user_id, report_month),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS monthly_manual_reports (
    user_id BIGINT UNSIGNED NOT NULL,
    report_month CHAR(7) NOT NULL,
    content JSON NOT NULL,
    PRIMARY KEY (user_id, report_month),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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

CREATE TABLE IF NOT EXISTS inventory (
    id INT AUTO_INCREMENT PRIMARY KEY, page VARCHAR(20) NOT NULL, code VARCHAR(150) UNIQUE,
    details JSON NOT NULL, owner VARCHAR(150) NOT NULL DEFAULT '', borrower VARCHAR(150) NOT NULL DEFAULT '',
    version INT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS inventory_log (
    id INT AUTO_INCREMENT PRIMARY KEY, recorded DATETIME NOT NULL, asset_id INT NOT NULL,
    code VARCHAR(150), name VARCHAR(150), event VARCHAR(50), previous_location VARCHAR(150),
    location VARCHAR(150), pic VARCHAR(150), result TEXT, notes TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
