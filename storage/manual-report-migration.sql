CREATE TABLE IF NOT EXISTS monthly_manual_reports (
    user_id BIGINT UNSIGNED NOT NULL,
    report_month CHAR(7) NOT NULL,
    content JSON NOT NULL,
    PRIMARY KEY (user_id, report_month),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
