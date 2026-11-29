CREATE TABLE student_activation_attempts (
    ip_address VARBINARY(16) NOT NULL,
    window_started_at DATETIME NOT NULL,
    attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (ip_address)
) ENGINE=InnoDB;
