ALTER TABLE student_accounts
    ADD COLUMN email VARCHAR(254) NULL AFTER username,
    ADD UNIQUE KEY uq_student_accounts_email (email);

CREATE TABLE student_activation_codes (
    activation_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id INT NOT NULL,
    code_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME DEFAULT NULL,
    issued_by INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (activation_id),
    UNIQUE KEY uq_student_activation_codes_hash (code_hash),
    KEY idx_student_activation_codes_student (student_id),
    CONSTRAINT fk_student_activation_codes_student
        FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE,
    CONSTRAINT fk_student_activation_codes_issuer
        FOREIGN KEY (issued_by) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
