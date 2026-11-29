CREATE TABLE portal_announcements (
    announcement_id INT NOT NULL AUTO_INCREMENT,
    title VARCHAR(120) NOT NULL,
    message TEXT NOT NULL,
    target_class_id INT NULL,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    PRIMARY KEY (announcement_id),
    KEY fk_portal_announcements_class_id (target_class_id),
    KEY fk_portal_announcements_created_by (created_by),
    CONSTRAINT fk_portal_announcements_class_id
        FOREIGN KEY (target_class_id) REFERENCES classes (class_id),
    CONSTRAINT fk_portal_announcements_created_by
        FOREIGN KEY (created_by) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE assignment_submissions (
    submission_id BIGINT NOT NULL AUTO_INCREMENT,
    assignment_id INT NOT NULL,
    student_id INT NOT NULL,
    response TEXT NOT NULL,
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    PRIMARY KEY (submission_id),
    UNIQUE KEY uq_assignment_submissions_assignment_student (assignment_id, student_id),
    CONSTRAINT fk_assignment_submissions_assignment_id
        FOREIGN KEY (assignment_id) REFERENCES assignment_view (assignment_id)
        ON DELETE CASCADE,
    CONSTRAINT fk_assignment_submissions_student_id
        FOREIGN KEY (student_id) REFERENCES students (student_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
