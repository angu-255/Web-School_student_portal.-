<?php

require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/../config/database.php";

$user = refreshStudentPortalSession($pdo, requirePortalUser());

if ($user["role"] === "admin") {
    $user = refreshStaffPortalSession($pdo, $user);
    if ($user["actualRole"] === "Class Teacher") {
        if (empty($user["staffId"])) {
            sendJson(403, ["success" => false, "message" => "This teacher account is not linked to a staff record."]);
        }
        $teacherId = (int)$user["staffId"];
        $summaryQuery = $pdo->prepare(
            "SELECT COUNT(DISTINCT student.student_id) AS students,
                    COALESCE(SUM(student.status = 'Active'), 0) AS activeStudents,
                    COUNT(DISTINCT classroom.class_id) AS classes
             FROM classes AS classroom
             LEFT JOIN students AS student ON student.class_id = classroom.class_id
             WHERE classroom.class_teacher_id = ?"
        );
        $summaryQuery->execute([$teacherId]);
        $summary = $summaryQuery->fetch();
        $studentsQuery = $pdo->prepare(
            "SELECT student.student_id AS id,
                    student.admission_no AS admissionNo,
                    CONCAT(student.first_name, ' ', student.last_name) AS name,
                    student.school_level AS schoolLevel,
                    student.status,
                    class.class_name AS className,
                    class.stream
             FROM students AS student
             INNER JOIN classes AS class ON class.class_id = student.class_id
             WHERE class.class_teacher_id = ?
             ORDER BY student.first_name, student.last_name, student.student_id"
        );
        $studentsQuery->execute([$teacherId]);
        sendJson(200, [
            "success" => true,
            "dashboard" => [
                "role" => "admin",
                "actualRole" => $user["actualRole"],
                "summary" => [
                    "students" => (int)$summary["students"],
                    "activeStudents" => (int)$summary["activeStudents"],
                    "staff" => 0,
                    "classes" => (int)$summary["classes"],
                ],
                "students" => $studentsQuery->fetchAll(),
            ],
        ]);
    }

    $summary = [
        "students" => (int)$pdo->query("SELECT COUNT(*) FROM students")->fetchColumn(),
        "activeStudents" => (int)$pdo->query("SELECT COUNT(*) FROM students WHERE status = 'Active'")->fetchColumn(),
        "staff" => (int)$pdo->query("SELECT COUNT(*) FROM staff WHERE status = 'Active'")->fetchColumn(),
        "classes" => (int)$pdo->query("SELECT COUNT(*) FROM classes")->fetchColumn(),
    ];
    $students = $pdo->query(
        "SELECT
            student.student_id AS id,
            student.admission_no AS admissionNo,
            CONCAT(student.first_name, ' ', student.last_name) AS name,
            student.school_level AS schoolLevel,
            student.status,
            class.class_name AS className,
            class.stream
         FROM students AS student
         LEFT JOIN classes AS class ON class.class_id = student.class_id
         ORDER BY student.created_at DESC, student.student_id DESC
         LIMIT 100"
    )->fetchAll();

    sendJson(200, [
        "success" => true,
        "dashboard" => [
            "role" => "admin",
            "actualRole" => $user["actualRole"],
            "summary" => $summary,
            "students" => $students,
        ],
    ]);
}

if ($user["role"] !== "student") {
    sendJson(403, ["success" => false, "message" => "This account does not have a student dashboard."]);
}

if (empty($user["studentId"])) {
    sendJson(200, [
        "success" => true,
        "dashboard" => [
            "role" => "student",
            "linkedToSchoolRecord" => false,
            "profile" => [
                "firstName" => $user["name"],
                "status" => "Account not linked",
            ],
            "summary" => [
                "attendanceRate" => null,
                "attendanceRecords" => 0,
                "releasedResults" => 0,
                "feeBalance" => null,
                "upcomingAssignments" => 0,
            ],
            "assignments" => [],
            "attendance" => [],
            "results" => [],
            "feeStatements" => [],
            "timetable" => [],
            "subjects" => [],
            "learningMaterials" => [],
            "notifications" => $pdo->query(
                "SELECT title, message, 'General' AS category,
                        created_at AS createdOn, 0 AS isRead
                 FROM portal_announcements
                 WHERE target_class_id IS NULL
                 ORDER BY created_at DESC, announcement_id DESC
                 "
            )->fetchAll(),
        ],
    ]);
}

$studentId = (int)$user["studentId"];
$profileQuery = $pdo->prepare(
    "SELECT
        student.student_id AS id,
        student.admission_no AS admissionNo,
        student.first_name AS firstName,
        student.last_name AS lastName,
        student.school_level AS schoolLevel,
        student.status,
        class.class_id AS classId,
        class.class_name AS className,
        class.stream
     FROM students AS student
     LEFT JOIN classes AS class ON class.class_id = student.class_id
     WHERE student.student_id = ?
     LIMIT 1"
);
$profileQuery->execute([$studentId]);
$profile = $profileQuery->fetch();

if (!$profile || $profile["status"] !== "Active") {
    sendJson(404, ["success" => false, "message" => "The student record linked to this account is unavailable."]);
}

$attendanceQuery = $pdo->prepare(
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status IN ('Present', 'Late')), 0) AS attended
     FROM attendance_view
     WHERE student_id = ?"
);
$attendanceQuery->execute([$studentId]);
$attendance = $attendanceQuery->fetch();
$attendanceTotal = (int)$attendance["total"];
$attendanceRate = $attendanceTotal > 0
    ? round(((int)$attendance["attended"] / $attendanceTotal) * 100)
    : null;

$resultsQuery = $pdo->prepare(
    "SELECT COUNT(*) FROM result_view WHERE student_id = ? AND is_released = 1"
);
$resultsQuery->execute([$studentId]);

$feesQuery = $pdo->prepare(
    "SELECT COALESCE(SUM(balance), 0) FROM fee_statement_view WHERE student_id = ?"
);
$feesQuery->execute([$studentId]);

$assignmentsQuery = $pdo->prepare(
    "SELECT assignment.assignment_id AS id,
            assignment.title,
            assignment.due_date AS dueDate,
            (assignment.due_date >= CURDATE()) AS isOpen,
            assignment.instructions,
            subject.subject_name AS subject
     FROM assignment_view AS assignment
     LEFT JOIN subjects AS subject ON subject.subject_id = assignment.subject_id
     WHERE assignment.class_id = ?
     ORDER BY assignment.due_date DESC, assignment.assignment_id DESC"
);
$assignmentsQuery->execute([$profile["classId"]]);
$assignments = $assignmentsQuery->fetchAll();

$attendanceRecordsQuery = $pdo->prepare(
    "SELECT attendance.attendance_id AS id,
            attendance.attendance_date AS attendanceDate,
            attendance.status,
            term.term_name AS termName,
            term.academic_year AS academicYear
     FROM attendance_view AS attendance
     LEFT JOIN terms AS term ON term.term_id = attendance.term_id
     WHERE attendance.student_id = ?
     ORDER BY attendance.attendance_date DESC, attendance.attendance_id DESC"
);
$attendanceRecordsQuery->execute([$studentId]);
$attendanceRecords = $attendanceRecordsQuery->fetchAll();

$resultsRecordsQuery = $pdo->prepare(
    "SELECT result.result_id AS id,
            result.exam_name AS examName,
            result.score,
            result.grade,
            result.teacher_comment AS teacherComment,
            subject.subject_name AS subject,
            term.term_name AS termName,
            term.academic_year AS academicYear
     FROM result_view AS result
     INNER JOIN subjects AS subject ON subject.subject_id = result.subject_id
     INNER JOIN terms AS term ON term.term_id = result.term_id
     WHERE result.student_id = ?
       AND result.is_released = 1
     ORDER BY term.start_date DESC, result.updated_at DESC, result.result_id DESC"
);
$resultsRecordsQuery->execute([$studentId]);
$resultsRecords = $resultsRecordsQuery->fetchAll();

$feeStatementsQuery = $pdo->prepare(
    "SELECT statement.statement_id AS id,
            term.term_name AS termName,
            term.academic_year AS academicYear,
            statement.total_billed AS totalBilled,
            statement.total_paid AS totalPaid,
            statement.balance,
            statement.last_payment_date AS lastPaymentDate
     FROM fee_statement_view AS statement
     INNER JOIN terms AS term ON term.term_id = statement.term_id
     WHERE statement.student_id = ?
     ORDER BY term.start_date DESC, statement.statement_id DESC"
);
$feeStatementsQuery->execute([$studentId]);
$feeStatements = $feeStatementsQuery->fetchAll();

$timetableQuery = $pdo->prepare(
    "SELECT schedule.entry_id AS id,
            schedule.day_of_week AS dayOfWeek,
            schedule.period_no AS periodNumber,
            schedule.start_time AS startTime,
            schedule.end_time AS endTime,
            schedule.room,
            subject.subject_name AS subject,
            staff.first_name AS teacherFirstName,
            staff.last_name AS teacherLastName,
            term.term_name AS termName,
            term.academic_year AS academicYear
     FROM timetable_view AS schedule
     INNER JOIN subjects AS subject ON subject.subject_id = schedule.subject_id
     LEFT JOIN staff ON staff.staff_id = schedule.teacher_id
     INNER JOIN terms AS term ON term.term_id = schedule.term_id
     WHERE schedule.class_id = ?
       AND schedule.term_id = (
           SELECT term_id
           FROM terms
           WHERE is_current = 1
           ORDER BY term_id DESC
           LIMIT 1
       )
     ORDER BY FIELD(schedule.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'),
              schedule.period_no, schedule.entry_id"
);
$timetableQuery->execute([$profile["classId"]]);
$timetable = $timetableQuery->fetchAll();

$subjectsQuery = $pdo->prepare(
    "SELECT DISTINCT subject.subject_id AS id,
            subject.subject_name AS name,
            subject.subject_code AS code,
            subject.school_level AS schoolLevel
     FROM subjects AS subject
     WHERE subject.subject_id IN (
         SELECT schedule.subject_id
         FROM timetable_view AS schedule
         WHERE schedule.class_id = ?
           AND schedule.term_id = (
               SELECT term_id FROM terms
               WHERE is_current = 1
               ORDER BY term_id DESC
               LIMIT 1
           )
         UNION
         SELECT assignment.subject_id
         FROM assignment_view AS assignment
         WHERE assignment.class_id = ?
         UNION
         SELECT material.subject_id
         FROM learning_materials AS material
         WHERE material.class_id = ?
         UNION
         SELECT result.subject_id
         FROM result_view AS result
         WHERE result.student_id = ?
           AND result.is_released = 1
     )
     ORDER BY subject.subject_name"
);
$subjectsQuery->execute([$profile["classId"], $profile["classId"], $profile["classId"], $studentId]);
$subjects = $subjectsQuery->fetchAll();

$learningMaterialsQuery = $pdo->prepare(
    "SELECT material.title,
            material.file_path AS url,
            material.upload_date AS uploadDate,
            subject.subject_name AS subject
     FROM learning_materials AS material
     INNER JOIN subjects AS subject ON subject.subject_id = material.subject_id
     WHERE material.class_id = ?
     ORDER BY material.upload_date DESC, material.material_id DESC"
);
$learningMaterialsQuery->execute([$profile["classId"]]);
$learningMaterials = $learningMaterialsQuery->fetchAll();

$notificationsQuery = $pdo->prepare(
    "SELECT title, message, category, created_on AS createdOn, is_read AS isRead
     FROM notifications
     WHERE student_id = ?
     ORDER BY created_on DESC, notification_id DESC"
);
$notificationsQuery->execute([$studentId]);
$notifications = $notificationsQuery->fetchAll();

$announcementsQuery = $pdo->prepare(
    "SELECT announcement.title,
            announcement.message,
            'General' AS category,
            announcement.created_at AS createdOn,
            0 AS isRead
     FROM portal_announcements AS announcement
     WHERE announcement.target_class_id IS NULL
        OR announcement.target_class_id = ?
     ORDER BY announcement.created_at DESC, announcement.announcement_id DESC"
);
$announcementsQuery->execute([$profile["classId"]]);
$announcements = $announcementsQuery->fetchAll();
$notifications = array_merge($notifications, $announcements);
usort($notifications, static fn (array $left, array $right): int =>
    strcmp((string)$right["createdOn"], (string)$left["createdOn"])
);
$upcomingAssignmentCount = count(array_filter(
    $assignments,
    static fn (array $assignment): bool => (bool)$assignment["isOpen"]
));

sendJson(200, [
    "success" => true,
    "dashboard" => [
        "role" => "student",
        "linkedToSchoolRecord" => true,
        "profile" => $profile,
        "summary" => [
            "attendanceRate" => $attendanceRate,
            "attendanceRecords" => $attendanceTotal,
            "releasedResults" => (int)$resultsQuery->fetchColumn(),
            "feeBalance" => (float)$feesQuery->fetchColumn(),
            "upcomingAssignments" => $upcomingAssignmentCount,
        ],
        "assignments" => $assignments,
        "attendance" => $attendanceRecords,
        "results" => $resultsRecords,
        "feeStatements" => $feeStatements,
        "timetable" => $timetable,
        "subjects" => $subjects,
        "learningMaterials" => $learningMaterials,
        "notifications" => $notifications,
    ],
]);
