ALTER TABLE student_accounts
    MODIFY COLUMN student_id INT NULL,
    ADD COLUMN display_name VARCHAR(100) NULL AFTER email;

DROP TABLE IF EXISTS student_activation_codes;
DROP TABLE IF EXISTS student_activation_attempts;
