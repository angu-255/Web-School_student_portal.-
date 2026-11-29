<?php

require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/../config/database.php";

$user = requirePortalRole("admin");
$user = refreshStaffPortalSession($pdo, $user);
$staffRole = $user["actualRole"];
$isClassTeacher = $staffRole === "Class Teacher";
$isHeadTeacher = $staffRole === "Head Teacher";
$isPortalOfficer = $staffRole === "Portal Officer";
$isAdministrator = $staffRole === "Administrator";
$teacherId = $isClassTeacher ? (int)($user["staffId"] ?? 0) : null;

if ($isClassTeacher && $teacherId < 1) {
    sendJson(403, ["success" => false, "message" => "This teacher account is not linked to a staff record."]);
}

function readManageRequest(): array
{
    $data = json_decode(file_get_contents("php://input"), true);
    if (!is_array($data)) {
        sendJson(400, ["success" => false, "message" => "Send a valid JSON request."]);
    }

    return $data;
}

function isPortalDate(string $value): bool
{
    $date = DateTime::createFromFormat("!Y-m-d", $value);
    return $date !== false && $date->format("Y-m-d") === $value;
}

function optionalPositiveId(mixed $value): ?int
{
    if ($value === null || $value === "") {
        return null;
    }

    $id = filter_var($value, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
    return $id === false ? null : $id;
}

function requiredManageId(array $data, string $field): int
{
    $id = optionalPositiveId($data[$field] ?? null);
    if ($id === null) {
        sendJson(400, ["success" => false, "message" => "Choose a valid {$field}."]);
    }

    return $id;
}

function requiredManageString(array $data, string $field, int $maximum): string
{
    $value = is_string($data[$field] ?? null) ? trim($data[$field]) : "";
    if ($value === "" || strlen($value) > $maximum) {
        sendJson(400, ["success" => false, "message" => "Enter a valid {$field} (up to {$maximum} characters)."]);
    }

    return $value;
}

function optionalManageString(array $data, string $field): string
{
    $value = $data[$field] ?? "";
    if (!is_string($value)) {
        sendJson(400, ["success" => false, "message" => "Enter a valid {$field}."]);
    }

    return trim($value);
}

function saveManagementRecord(
    PDO $pdo,
    string $table,
    string $primaryKey,
    ?int $id,
    array $values,
    string $message
): int {
    $columns = array_keys($values);
    $parameters = array_values($values);

    if ($id === null) {
        $sql = "INSERT INTO {$table} (" . implode(", ", $columns) . ")
                VALUES (" . implode(", ", array_fill(0, count($columns), "?")) . ")";
        $statement = $pdo->prepare($sql);
        $statement->execute($parameters);
        $id = (int)$pdo->lastInsertId();
    } else {
        $assignments = array_map(static fn (string $column): string => "{$column} = ?", $columns);
        $statement = $pdo->prepare(
            "UPDATE {$table}
             SET " . implode(", ", $assignments) . ", updated_at = NOW()
             WHERE {$primaryKey} = ?"
        );
        $statement->execute([...$parameters, $id]);
        if ($statement->rowCount() === 0) {
            $exists = $pdo->prepare("SELECT 1 FROM {$table} WHERE {$primaryKey} = ?");
            $exists->execute([$id]);
            if (!$exists->fetchColumn()) {
                sendJson(404, ["success" => false, "message" => "The {$message} record was not found."]);
            }
        }
    }

    return $id;
}

function requireManageDate(array $data, string $field): string
{
    $value = is_string($data[$field] ?? null) ? trim($data[$field]) : "";
    if (!isPortalDate($value)) {
        sendJson(400, ["success" => false, "message" => "Enter a valid {$field}."]);
    }

    return $value;
}

if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $studentSql =
        "SELECT student.student_id AS id,
                student.admission_no AS admissionNo,
                student.first_name AS firstName,
                student.last_name AS lastName,
                CONCAT(student.first_name, ' ', student.last_name) AS name,
                student.date_of_birth AS dateOfBirth,
                student.gender,
                student.school_level AS schoolLevel,
                student.class_id AS classId,
                student.status,
                class.class_name AS className,
                class.stream,
                account.account_id AS portalAccountId,
                account.email AS accountEmail
         FROM students AS student
         LEFT JOIN classes AS class ON class.class_id = student.class_id
         LEFT JOIN student_accounts AS account ON account.student_id = student.student_id
         " . ($isClassTeacher ? "WHERE class.class_teacher_id = ?" : "") . "
         ORDER BY student.first_name, student.last_name, student.student_id";
    $studentQuery = $pdo->prepare($studentSql);
    $studentQuery->execute($isClassTeacher ? [$teacherId] : []);
    $students = $studentQuery->fetchAll();

    $classSql =
        "SELECT class.class_id AS id,
                class.class_name AS name,
                class.stream,
                class.school_level AS schoolLevel,
                class.class_teacher_id AS teacherId,
                CONCAT(staff.first_name, ' ', staff.last_name) AS teacherName,
                class.capacity
         FROM classes AS class
         LEFT JOIN staff ON staff.staff_id = class.class_teacher_id
         " . ($isClassTeacher ? "WHERE class.class_teacher_id = ?" : "") . "
         ORDER BY class.school_level, class.class_name, class.stream";
    $classQuery = $pdo->prepare($classSql);
    $classQuery->execute($isClassTeacher ? [$teacherId] : []);
    $classes = $classQuery->fetchAll();

    $staffSql =
        "SELECT staff.staff_id AS id,
                staff.staff_no AS staffNo,
                staff.first_name AS firstName,
                staff.last_name AS lastName,
                staff.gender,
                staff.phone,
                staff.email,
                staff.staff_type AS staffType,
                staff.status,
                " . ($isAdministrator ? "portal.username" : "NULL") . " AS portalUsername,
                " . ($isAdministrator ? "portal.role" : "NULL") . " AS portalRole,
                " . ($isAdministrator ? "portal.user_id" : "NULL") . " AS portalUserId
         FROM staff
         LEFT JOIN users AS portal
           ON portal.user_id = (
               SELECT MAX(linked_user.user_id)
               FROM users AS linked_user
               WHERE linked_user.linked_id = staff.staff_id
                 AND linked_user.role IN ('Class Teacher', 'Portal Officer', 'Head Teacher', 'Administrator')
           )
         " . ($isAdministrator || $isHeadTeacher ? "" : ($isClassTeacher ? "WHERE staff.staff_id = ?" : "WHERE 1 = 0")) . "
         ORDER BY staff.first_name, staff.last_name, staff.staff_id";
    $staffQuery = $pdo->prepare($staffSql);
    $staffQuery->execute($isClassTeacher ? [$teacherId] : []);
    $staff = $staffQuery->fetchAll();

    $accountQuery =
        "SELECT account_id AS id,
                student_id AS studentId,
                email,
                display_name AS name
         FROM student_accounts
         WHERE is_active = 1
         ORDER BY email";
    $accounts = ($isAdministrator || $isHeadTeacher || $isPortalOfficer)
        ? $pdo->query($accountQuery)->fetchAll()
        : [];

    $subjectSql =
        "SELECT subject_id AS id, subject_code AS code, subject_name AS name,
                school_level AS schoolLevel, is_core AS isCore
         FROM subjects
         " . ($isClassTeacher
            ? "WHERE school_level IN (SELECT school_level FROM classes WHERE class_teacher_id = ?)"
            : "") . "
         ORDER BY school_level, subject_name";
    $subjectQuery = $pdo->prepare($subjectSql);
    $subjectQuery->execute($isClassTeacher ? [$teacherId] : []);
    $subjects = $subjectQuery->fetchAll();
    $terms = $pdo->query(
        "SELECT term_id AS id, term_name AS name, academic_year AS academicYear,
                start_date AS startDate, end_date AS endDate, is_current AS isCurrent
         FROM terms
         ORDER BY is_current DESC, start_date DESC, term_id DESC"
    )->fetchAll();
    $announcements = staffCanPerform($user, "save_announcement") ? $pdo->query(
        "SELECT announcement.announcement_id AS id,
                announcement.title,
                announcement.message,
                announcement.target_class_id AS targetClassId,
                class.class_name AS className,
                class.stream
         FROM portal_announcements AS announcement
         LEFT JOIN classes AS class ON class.class_id = announcement.target_class_id
         ORDER BY announcement.created_at DESC, announcement.announcement_id DESC"
    )->fetchAll() : [];
    $materialSql =
        "SELECT material.material_id AS id,
                material.title,
                material.subject_id AS subjectId,
                subject.subject_name AS subject,
                material.class_id AS classId,
                class.class_name AS className,
                class.stream,
                material.term_id AS termId,
                material.file_path AS url,
                material.upload_date AS uploadDate
         FROM learning_materials AS material
         INNER JOIN subjects AS subject ON subject.subject_id = material.subject_id
         INNER JOIN classes AS class ON class.class_id = material.class_id
         " . ($isClassTeacher ? "WHERE class.class_teacher_id = ?" : "") . "
         ORDER BY material.upload_date DESC, material.material_id DESC"
    ;
    $materialQuery = $pdo->prepare($materialSql);
    $materialQuery->execute($isClassTeacher ? [$teacherId] : []);
    $materials = staffCanPerform($user, "save_material") ? $materialQuery->fetchAll() : [];

    $submissionSql =
        "SELECT submission.submission_id AS id,
                assignment.title AS assignmentTitle,
                student.admission_no AS admissionNo,
                CONCAT(student.first_name, ' ', student.last_name) AS studentName,
                submission.response,
                submission.submitted_at AS submittedAt,
                submission.updated_at AS updatedAt
         FROM assignment_submissions AS submission
         INNER JOIN assignment_view AS assignment ON assignment.assignment_id = submission.assignment_id
         INNER JOIN students AS student ON student.student_id = submission.student_id
         " . ($isClassTeacher
            ? "INNER JOIN classes AS classroom ON classroom.class_id = student.class_id
               WHERE classroom.class_teacher_id = ?"
            : "") . "
         ORDER BY COALESCE(submission.updated_at, submission.submitted_at) DESC
         LIMIT 100"
    ;
    $submissionQuery = $pdo->prepare($submissionSql);
    $submissionQuery->execute($isClassTeacher ? [$teacherId] : []);
    $submissions = staffCanPerform($user, "save_assignment") ? $submissionQuery->fetchAll() : [];

    $assignmentSql =
        "SELECT assignment.assignment_id AS id,
                assignment.title,
                assignment.subject_id AS subjectId,
                subject.subject_name AS subject,
                assignment.class_id AS classId,
                class.class_name AS className,
                class.stream,
                assignment.issue_date AS issueDate,
                assignment.due_date AS dueDate,
                assignment.instructions,
                assignment.teacher_id AS teacherId
         FROM assignment_view AS assignment
         INNER JOIN subjects AS subject ON subject.subject_id = assignment.subject_id
         INNER JOIN classes AS class ON class.class_id = assignment.class_id
         " . ($isClassTeacher ? "WHERE class.class_teacher_id = ?" : "") . "
         ORDER BY assignment.due_date DESC, assignment.assignment_id DESC"
    ;
    $assignmentQuery = $pdo->prepare($assignmentSql);
    $assignmentQuery->execute($isClassTeacher ? [$teacherId] : []);
    $assignments = staffCanPerform($user, "save_assignment") ? $assignmentQuery->fetchAll() : [];

    $resultSql =
        "SELECT result.result_id AS id,
                result.student_id AS studentId,
                CONCAT(student.first_name, ' ', student.last_name) AS studentName,
                student.admission_no AS admissionNo,
                result.subject_id AS subjectId,
                subject.subject_name AS subject,
                result.term_id AS termId,
                term.term_name AS termName,
                term.academic_year AS academicYear,
                result.exam_name AS examName,
                result.score,
                result.grade,
                result.teacher_comment AS teacherComment,
                result.is_released AS isReleased
         FROM result_view AS result
         INNER JOIN students AS student ON student.student_id = result.student_id
         INNER JOIN subjects AS subject ON subject.subject_id = result.subject_id
         INNER JOIN terms AS term ON term.term_id = result.term_id
         " . ($isClassTeacher ? "WHERE class.class_teacher_id = ?" : "") . "
         " . ($isClassTeacher ? "" : "") . "
         ORDER BY result.updated_at DESC, result.result_id DESC
         LIMIT 200"
    ;
    if ($isClassTeacher) {
        $resultSql = str_replace(
            "INNER JOIN students AS student ON student.student_id = result.student_id",
            "INNER JOIN students AS student ON student.student_id = result.student_id
         INNER JOIN classes AS class ON class.class_id = student.class_id",
            $resultSql
        );
    }
    $resultQuery = $pdo->prepare($resultSql);
    $resultQuery->execute($isClassTeacher ? [$teacherId] : []);
    $results = staffCanPerform($user, "save_result") ? $resultQuery->fetchAll() : [];

    $attendanceSql =
        "SELECT attendance.attendance_id AS id,
                attendance.student_id AS studentId,
                CONCAT(student.first_name, ' ', student.last_name) AS studentName,
                student.admission_no AS admissionNo,
                attendance.attendance_date AS attendanceDate,
                attendance.status,
                attendance.term_id AS termId
         FROM attendance_view AS attendance
         INNER JOIN students AS student ON student.student_id = attendance.student_id
         " . ($isClassTeacher
            ? "INNER JOIN classes AS class ON class.class_id = student.class_id
               WHERE class.class_teacher_id = ?"
            : "") . "
         ORDER BY attendance.attendance_date DESC, attendance.attendance_id DESC
         LIMIT 200"
    ;
    $attendanceQuery = $pdo->prepare($attendanceSql);
    $attendanceQuery->execute($isClassTeacher ? [$teacherId] : []);
    $attendanceRecords = staffCanPerform($user, "save_attendance") ? $attendanceQuery->fetchAll() : [];

    $feeStatements = staffCanPerform($user, "save_fee") ? $pdo->query(
        "SELECT statement.statement_id AS id,
                statement.student_id AS studentId,
                CONCAT(student.first_name, ' ', student.last_name) AS studentName,
                student.admission_no AS admissionNo,
                statement.term_id AS termId,
                term.term_name AS termName,
                term.academic_year AS academicYear,
                statement.total_billed AS totalBilled,
                statement.total_paid AS totalPaid,
                statement.balance,
                statement.last_payment_date AS lastPaymentDate
         FROM fee_statement_view AS statement
         INNER JOIN students AS student ON student.student_id = statement.student_id
         INNER JOIN terms AS term ON term.term_id = statement.term_id
         ORDER BY term.start_date DESC, statement.statement_id DESC
         LIMIT 200"
    )->fetchAll() : [];
    $timetableSql =
        "SELECT schedule.entry_id AS id,
                schedule.class_id AS classId,
                class.class_name AS className,
                class.stream,
                schedule.term_id AS termId,
                term.term_name AS termName,
                term.academic_year AS academicYear,
                schedule.day_of_week AS dayOfWeek,
                schedule.period_no AS periodNumber,
                schedule.start_time AS startTime,
                schedule.end_time AS endTime,
                schedule.subject_id AS subjectId,
                subject.subject_name AS subject,
                schedule.teacher_id AS teacherId,
                CONCAT(staff.first_name, ' ', staff.last_name) AS teacherName,
                schedule.room
         FROM timetable_view AS schedule
         INNER JOIN classes AS class ON class.class_id = schedule.class_id
         INNER JOIN terms AS term ON term.term_id = schedule.term_id
         INNER JOIN subjects AS subject ON subject.subject_id = schedule.subject_id
         LEFT JOIN staff ON staff.staff_id = schedule.teacher_id
         ORDER BY FIELD(schedule.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'),
                  schedule.period_no
         LIMIT 300"
    ;
    if ($isClassTeacher) {
        $timetableSql = str_replace(
            "FROM timetable_view AS schedule",
            "FROM timetable_view AS schedule",
            $timetableSql
        );
        $timetableSql = str_replace(
            "         ORDER BY FIELD(schedule.day_of_week",
            "         WHERE class.class_teacher_id = ?
         ORDER BY FIELD(schedule.day_of_week",
            $timetableSql
        );
    }
    $timetableQuery = $pdo->prepare($timetableSql);
    $timetableQuery->execute($isClassTeacher ? [$teacherId] : []);
    $timetable = staffCanPerform($user, "save_timetable") ? $timetableQuery->fetchAll() : [];

    sendJson(200, [
        "success" => true,
        "students" => $students,
        "accounts" => $accounts,
        "classes" => $classes,
        "staff" => $staff,
        "subjects" => $subjects,
        "terms" => $terms,
        "announcements" => $announcements,
        "materials" => $materials,
        "submissions" => $submissions,
        "assignments" => $assignments,
        "results" => $results,
        "attendance" => $attendanceRecords,
        "feeStatements" => $feeStatements,
        "timetable" => $timetable,
    ]);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    sendJson(405, ["success" => false, "message" => "Use GET or POST for school management."]);
}

$data = readManageRequest();
$action = is_string($data["action"] ?? null) ? $data["action"] : "";

if ($action === "create_student_account") {
    $user = requireStaffPermission($pdo, $user, "create_student_account");
    $name = requiredManageString($data, "name", 100);
    $email = is_string($data["email"] ?? null) ? strtolower(trim($data["email"])) : "";
    $password = is_string($data["password"] ?? null) ? $data["password"] : "";
    $studentValue = $data["studentId"] ?? "";
    $studentId = optionalPositiveId($studentValue);

    if (
        strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen($password) < 5 || strlen($password) > 10
        || ($studentValue !== "" && $studentValue !== null && $studentId === null)
    ) {
        sendJson(400, ["success" => false, "message" => "Enter a valid email, a 5–10 character student password, and an optional valid student record."]);
    }

    if ($studentId !== null) {
        $studentCheck = $pdo->prepare(
            "SELECT student.status,
                    (SELECT COUNT(*) FROM student_accounts WHERE student_id = student.student_id) AS account_count
             FROM students AS student
             WHERE student.student_id = ?
             LIMIT 1"
        );
        $studentCheck->execute([$studentId]);
        $student = $studentCheck->fetch();
        if (!$student || $student["status"] !== "Active") {
            sendJson(400, ["success" => false, "message" => "Choose an active student record."]);
        }
        if ((int)$student["account_count"] > 0) {
            sendJson(409, ["success" => false, "message" => "That student record already has a portal account."]);
        }
    }

    try {
        $username = "portal_" . bin2hex(random_bytes(12));
        $statement = $pdo->prepare(
            "INSERT INTO student_accounts
                (student_id, username, email, display_name, password_hash, must_change_password, is_active)
             VALUES (?, ?, ?, ?, ?, 0, 1)"
        );
        $statement->execute([
            $studentId,
            $username,
            $email,
            $name,
            password_hash($password, PASSWORD_DEFAULT),
        ]);
    } catch (PDOException $exception) {
        if ($exception->getCode() === "23000") {
            sendJson(409, ["success" => false, "message" => "An account with that email already exists, or the student record is already linked."]);
        }

        error_log("Administrator student account creation failed: " . $exception->getMessage());
        sendJson(500, ["success" => false, "message" => "The student account could not be created."]);
    }

    sendJson(201, [
        "success" => true,
        "message" => "Student portal account created.",
        "id" => (int)$pdo->lastInsertId(),
    ]);
}

if ($action === "save_student") {
    if (array_key_exists("id", $data) && optionalPositiveId($data["id"]) === null) {
        sendJson(400, ["success" => false, "message" => "Choose a valid student record to update."]);
    }
    $id = optionalPositiveId($data["id"] ?? null);
    $admissionNo = is_string($data["admissionNo"] ?? null) ? trim($data["admissionNo"]) : "";
    $firstName = is_string($data["firstName"] ?? null) ? trim($data["firstName"]) : "";
    $lastName = is_string($data["lastName"] ?? null) ? trim($data["lastName"]) : "";
    $dateOfBirth = is_string($data["dateOfBirth"] ?? null) ? trim($data["dateOfBirth"]) : "";
    $gender = $data["gender"] ?? "";
    $schoolLevel = $data["schoolLevel"] ?? "";
    $classId = optionalPositiveId($data["classId"] ?? null);
    $portalAccountId = optionalPositiveId($data["portalAccountId"] ?? null);
    $status = $data["status"] ?? "Active";

    if (
        $admissionNo === "" || strlen($admissionNo) > 20
        || $firstName === "" || strlen($firstName) > 50
        || $lastName === "" || strlen($lastName) > 50
        || !isPortalDate($dateOfBirth)
        || !in_array($gender, ["Male", "Female"], true)
        || !in_array($schoolLevel, ["Nursery", "Primary", "Secondary"], true)
        || !in_array($status, ["Active", "Transferred", "Graduated", "Withdrawn"], true)
        || (($data["classId"] ?? null) !== null && ($data["classId"] ?? "") !== "" && $classId === null)
        || (($data["portalAccountId"] ?? null) !== null && ($data["portalAccountId"] ?? "") !== "" && $portalAccountId === null)
    ) {
        sendJson(400, ["success" => false, "message" => "Complete the student details using valid values."]);
    }

    if ($classId !== null) {
        $classCheck = $pdo->prepare("SELECT school_level FROM classes WHERE class_id = ?");
        $classCheck->execute([$classId]);
        if ($classCheck->fetchColumn() !== $schoolLevel) {
            sendJson(400, ["success" => false, "message" => "Choose a class in the selected school level."]);
        }
    }

    if ($portalAccountId !== null) {
        $accountCheck = $pdo->prepare(
            "SELECT student_id FROM student_accounts
             WHERE account_id = ? AND is_active = 1
             LIMIT 1"
        );
        $accountCheck->execute([$portalAccountId]);
        $linkedStudentId = $accountCheck->fetchColumn();
        if ($linkedStudentId === false) {
            sendJson(400, ["success" => false, "message" => "Choose an active student portal account."]);
        }
        if ($linkedStudentId !== null && (string)$linkedStudentId !== (string)$id) {
            sendJson(409, ["success" => false, "message" => "That portal account is already linked to another student record."]);
        }
    }

    try {
        $pdo->beginTransaction();
        if ($id === null) {
            $statement = $pdo->prepare(
                "INSERT INTO students
                    (admission_no, first_name, last_name, date_of_birth, gender, school_level, class_id, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $statement->execute([
                $admissionNo,
                $firstName,
                $lastName,
                $dateOfBirth,
                $gender,
                $schoolLevel,
                $classId,
                $status,
            ]);
            $id = (int)$pdo->lastInsertId();
        } else {
            $statement = $pdo->prepare(
                "UPDATE students
                 SET admission_no = ?, first_name = ?, last_name = ?, date_of_birth = ?,
                     gender = ?, school_level = ?, class_id = ?, status = ?, updated_at = NOW()
                 WHERE student_id = ?"
            );
            $statement->execute([
                $admissionNo,
                $firstName,
                $lastName,
                $dateOfBirth,
                $gender,
                $schoolLevel,
                $classId,
                $status,
                $id,
            ]);
            if ($statement->rowCount() === 0) {
                $exists = $pdo->prepare("SELECT 1 FROM students WHERE student_id = ?");
                $exists->execute([$id]);
                if (!$exists->fetchColumn()) {
                    $pdo->rollBack();
                    sendJson(404, ["success" => false, "message" => "The student record was not found."]);
                }
            }
        }
        if ($portalAccountId !== null) {
            $link = $pdo->prepare(
                "UPDATE student_accounts
                 SET student_id = ?, updated_at = NOW()
                 WHERE account_id = ? AND (student_id IS NULL OR student_id = ?)"
            );
            $link->execute([$id, $portalAccountId, $id]);
            if ($link->rowCount() === 0) {
                $checkLink = $pdo->prepare(
                    "SELECT student_id FROM student_accounts WHERE account_id = ?"
                );
                $checkLink->execute([$portalAccountId]);
                if ((string)$checkLink->fetchColumn() !== (string)$id) {
                    $pdo->rollBack();
                    sendJson(409, ["success" => false, "message" => "That portal account was linked to another student record."]);
                }
            }
        }
        $pdo->commit();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception->getCode() === "23000") {
            sendJson(409, ["success" => false, "message" => "That admission number is already in use or the portal account is linked elsewhere."]);
        }

        error_log("Student record save failed: " . $exception->getMessage());
        sendJson(500, ["success" => false, "message" => "The student record could not be saved."]);
    }

    sendJson(200, ["success" => true, "message" => "Student record saved.", "id" => $id]);
}

if ($action === "save_announcement") {
    if (array_key_exists("id", $data) && optionalPositiveId($data["id"]) === null) {
        sendJson(400, ["success" => false, "message" => "Choose a valid announcement to update."]);
    }
    $id = optionalPositiveId($data["id"] ?? null);
    $title = is_string($data["title"] ?? null) ? trim($data["title"]) : "";
    $message = is_string($data["message"] ?? null) ? trim($data["message"]) : "";
    $classValue = $data["targetClassId"] ?? null;
    $classId = optionalPositiveId($classValue);

    if (
        $title === "" || strlen($title) > 120
        || $message === "" || strlen($message) > 5000
        || ($classValue !== null && $classValue !== "" && $classId === null)
    ) {
        sendJson(400, ["success" => false, "message" => "Enter an announcement title and message, and choose a valid class."]);
    }

    if ($classId !== null) {
        $classCheck = $pdo->prepare("SELECT 1 FROM classes WHERE class_id = ?");
        $classCheck->execute([$classId]);
        if (!$classCheck->fetchColumn()) {
            sendJson(400, ["success" => false, "message" => "The selected class is not available."]);
        }
    }

    try {
        if ($id === null) {
            $statement = $pdo->prepare(
                "INSERT INTO portal_announcements (title, message, target_class_id, created_by)
                 VALUES (?, ?, ?, ?)"
            );
            $statement->execute([$title, $message, $classId, $user["id"]]);
            $id = (int)$pdo->lastInsertId();
        } else {
            $statement = $pdo->prepare(
                "UPDATE portal_announcements
                 SET title = ?, message = ?, target_class_id = ?, updated_at = NOW()
                 WHERE announcement_id = ?"
            );
            $statement->execute([$title, $message, $classId, $id]);
            if ($statement->rowCount() === 0) {
                $exists = $pdo->prepare("SELECT 1 FROM portal_announcements WHERE announcement_id = ?");
                $exists->execute([$id]);
                if (!$exists->fetchColumn()) {
                    sendJson(404, ["success" => false, "message" => "The announcement was not found."]);
                }
            }
        }
    } catch (PDOException $exception) {
        error_log("Announcement save failed: " . $exception->getMessage());
        sendJson(500, ["success" => false, "message" => "The announcement could not be saved."]);
    }

    sendJson(200, ["success" => true, "message" => "Announcement published.", "id" => $id]);
}

if ($action === "save_material") {
    if (array_key_exists("id", $data) && optionalPositiveId($data["id"]) === null) {
        sendJson(400, ["success" => false, "message" => "Choose a valid learning resource to update."]);
    }
    $id = optionalPositiveId($data["id"] ?? null);
    $title = is_string($data["title"] ?? null) ? trim($data["title"]) : "";
    $classId = optionalPositiveId($data["classId"] ?? null);
    $subjectId = optionalPositiveId($data["subjectId"] ?? null);
    $termId = optionalPositiveId($data["termId"] ?? null);
    $url = is_string($data["url"] ?? null) ? trim($data["url"]) : "";
    $uploadDate = is_string($data["uploadDate"] ?? null) ? trim($data["uploadDate"]) : date("Y-m-d");

    if (
        $title === "" || strlen($title) > 120 || $classId === null || $subjectId === null
        || $termId === null && ($data["termId"] ?? "") !== ""
        || strlen($url) > 255 || !filter_var($url, FILTER_VALIDATE_URL)
        || !in_array(strtolower((string)parse_url($url, PHP_URL_SCHEME)), ["http", "https"], true)
        || !isPortalDate($uploadDate)
    ) {
        sendJson(400, ["success" => false, "message" => "Complete the resource details with a valid web link and date."]);
    }

    $subjectCheck = $pdo->prepare("SELECT school_level FROM subjects WHERE subject_id = ?");
    $subjectCheck->execute([$subjectId]);
    $subjectLevel = $subjectCheck->fetchColumn();
    $classCheck = $pdo->prepare("SELECT school_level FROM classes WHERE class_id = ?");
    $classCheck->execute([$classId]);
    if (!$subjectLevel || $classCheck->fetchColumn() !== $subjectLevel) {
        sendJson(400, ["success" => false, "message" => "Choose a subject and class from the same school level."]);
    }

    if ($termId !== null) {
        $termCheck = $pdo->prepare("SELECT 1 FROM terms WHERE term_id = ?");
        $termCheck->execute([$termId]);
        if (!$termCheck->fetchColumn()) {
            sendJson(400, ["success" => false, "message" => "The selected school term is not available."]);
        }
    }

    try {
        if ($id === null) {
            $statement = $pdo->prepare(
                "INSERT INTO learning_materials
                    (title, subject_id, class_id, term_id, file_path, upload_date)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );
            $statement->execute([$title, $subjectId, $classId, $termId, $url, $uploadDate]);
            $id = (int)$pdo->lastInsertId();
        } else {
            $statement = $pdo->prepare(
                "UPDATE learning_materials
                 SET title = ?, subject_id = ?, class_id = ?, term_id = ?, file_path = ?,
                     upload_date = ?, updated_at = NOW()
                 WHERE material_id = ?"
            );
            $statement->execute([$title, $subjectId, $classId, $termId, $url, $uploadDate, $id]);
            if ($statement->rowCount() === 0) {
                $exists = $pdo->prepare("SELECT 1 FROM learning_materials WHERE material_id = ?");
                $exists->execute([$id]);
                if (!$exists->fetchColumn()) {
                    sendJson(404, ["success" => false, "message" => "The learning resource was not found."]);
                }
            }
        }
    } catch (PDOException $exception) {
        error_log("Learning resource save failed: " . $exception->getMessage());
        sendJson(500, ["success" => false, "message" => "The learning resource could not be saved."]);
    }

    sendJson(200, ["success" => true, "message" => "Learning resource saved.", "id" => $id]);
}

if (in_array($action, [
    "save_staff",
    "save_subject",
    "save_class",
    "save_term",
    "save_assignment",
    "save_result",
    "save_attendance",
    "save_fee",
    "save_timetable",
], true)) {
    if (array_key_exists("id", $data) && optionalPositiveId($data["id"]) === null) {
        sendJson(400, ["success" => false, "message" => "Choose a valid record to update."]);
    }
    $id = optionalPositiveId($data["id"] ?? null);
    $values = [];
    $table = "";
    $primaryKey = "";
    $successMessage = "";

    if ($action === "save_staff") {
        $table = "staff";
        $primaryKey = "staff_id";
        $values = [
            "staff_no" => requiredManageString($data, "staffNo", 20),
            "first_name" => requiredManageString($data, "firstName", 50),
            "last_name" => requiredManageString($data, "lastName", 50),
            "gender" => $data["gender"] ?? "",
            "phone" => optionalManageString($data, "phone") ?: null,
            "email" => optionalManageString($data, "email") ?: null,
            "staff_type" => $data["staffType"] ?? "",
            "status" => $data["status"] ?? "Active",
        ];
        $portalUsername = optionalManageString($data, "portalUsername");
        if (array_key_exists("portalPassword", $data) && !is_string($data["portalPassword"])) {
            sendJson(400, ["success" => false, "message" => "Enter a valid portal password."]);
        }
        $portalPassword = $data["portalPassword"] ?? "";
        $portalRole = $data["portalRole"] ?? "Class Teacher";
        if (
            !in_array($values["gender"], ["Male", "Female"], true)
            || !in_array($values["staff_type"], ["Teaching", "Non-Teaching", "Administration"], true)
            || !in_array($values["status"], ["Active", "On Leave", "Suspended", "Exited"], true)
            || strlen((string)$values["phone"]) > 20
            || strlen((string)$values["email"]) > 100
            || ($values["email"] !== null && !filter_var($values["email"], FILTER_VALIDATE_EMAIL))
            || ($portalUsername !== "" && !preg_match('/^[A-Za-z0-9._-]{3,50}$/', $portalUsername))
            || !in_array($portalRole, ["Class Teacher", "Portal Officer", "Head Teacher", "Administrator"], true)
            || ($portalUsername === "" && $portalPassword !== "")
        ) {
            sendJson(400, ["success" => false, "message" => "Complete the staff details with valid contact and status values."]);
        }
        if ($portalPassword !== "" && (strlen($portalPassword) < 12 || strlen($portalPassword) > 128)) {
            sendJson(400, ["success" => false, "message" => "Use a portal password between 12 and 128 characters."]);
        }
        $successMessage = "Staff record saved.";
    } elseif ($action === "save_subject") {
        $table = "subjects";
        $primaryKey = "subject_id";
        $core = filter_var($data["isCore"] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $values = [
            "subject_code" => requiredManageString($data, "code", 15),
            "subject_name" => requiredManageString($data, "name", 60),
            "school_level" => $data["schoolLevel"] ?? "",
            "is_core" => $core === null ? 1 : (int)$core,
        ];
        if (!in_array($values["school_level"], ["Nursery", "Primary", "Secondary"], true)) {
            sendJson(400, ["success" => false, "message" => "Choose a valid subject school level."]);
        }
        $successMessage = "Subject saved.";
    } elseif ($action === "save_class") {
        $table = "classes";
        $primaryKey = "class_id";
        $capacityValue = trim((string)($data["capacity"] ?? ""));
        $capacity = $capacityValue === "" ? null : filter_var($capacityValue, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1, "max_range" => 10000]]);
        $teacherValue = $data["teacherId"] ?? "";
        $teacherId = optionalPositiveId($teacherValue);
        $values = [
            "class_name" => requiredManageString($data, "name", 30),
            "stream" => trim((string)($data["stream"] ?? "")) ?: null,
            "school_level" => $data["schoolLevel"] ?? "",
            "class_teacher_id" => $teacherId,
            "capacity" => $capacity,
        ];
        if (
            strlen((string)$values["stream"]) > 20
            || !in_array($values["school_level"], ["Nursery", "Primary", "Secondary"], true)
            || ($teacherValue !== "" && $teacherId === null)
            || ($capacityValue !== "" && $capacity === false)
        ) {
            sendJson(400, ["success" => false, "message" => "Complete the class details using a valid level, teacher, and capacity."]);
        }
        if ($teacherId !== null) {
            $teacherCheck = $pdo->prepare("SELECT 1 FROM staff WHERE staff_id = ? AND status = 'Active'");
            $teacherCheck->execute([$teacherId]);
            if (!$teacherCheck->fetchColumn()) {
                sendJson(400, ["success" => false, "message" => "Choose an active class teacher."]);
            }
        }
        $successMessage = "Class saved.";
    } elseif ($action === "save_term") {
        $table = "terms";
        $primaryKey = "term_id";
        $academicYear = requiredManageString($data, "academicYear", 9);
        $startDate = requireManageDate($data, "startDate");
        $endDate = requireManageDate($data, "endDate");
        $currentValue = filter_var($data["isCurrent"] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if (
            !preg_match('/^\d{4}-\d{4}$/', $academicYear)
            || (int)substr($academicYear, 5, 4) !== (int)substr($academicYear, 0, 4) + 1
            || !in_array($data["name"] ?? "", ["Term 1", "Term 2", "Term 3"], true)
            || $endDate < $startDate
            || $currentValue === null
        ) {
            sendJson(400, ["success" => false, "message" => "Enter a valid academic year, term, and date range."]);
        }
        $values = [
            "academic_year" => $academicYear,
            "term_name" => $data["name"],
            "start_date" => $startDate,
            "end_date" => $endDate,
            "is_current" => (int)$currentValue,
        ];
        $successMessage = "School term saved.";
    } elseif ($action === "save_assignment") {
        $table = "assignment_view";
        $primaryKey = "assignment_id";
        $classId = requiredManageId($data, "classId");
        $subjectId = requiredManageId($data, "subjectId");
        $teacherValue = $data["teacherId"] ?? "";
        $teacherId = optionalPositiveId($teacherValue);
        $issueDate = requireManageDate($data, "issueDate");
        $dueDate = requireManageDate($data, "dueDate");
        if ($dueDate < $issueDate || ($teacherValue !== "" && $teacherId === null)) {
            sendJson(400, ["success" => false, "message" => "Choose a valid teacher and an assignment due date on or after the issue date."]);
        }
        $levelCheck = $pdo->prepare(
            "SELECT class.school_level, subject.school_level
             FROM classes AS class
             CROSS JOIN subjects AS subject
             WHERE class.class_id = ? AND subject.subject_id = ?"
        );
        $levelCheck->execute([$classId, $subjectId]);
        $levels = $levelCheck->fetch(PDO::FETCH_NUM);
        if (!$levels || $levels[0] !== $levels[1]) {
            sendJson(400, ["success" => false, "message" => "Choose a subject and class from the same school level."]);
        }
        if ($teacherId !== null) {
            $teacherCheck = $pdo->prepare("SELECT 1 FROM staff WHERE staff_id = ? AND status = 'Active'");
            $teacherCheck->execute([$teacherId]);
            if (!$teacherCheck->fetchColumn()) {
                sendJson(400, ["success" => false, "message" => "Choose an active assignment teacher."]);
            }
        }
        $values = [
            "title" => requiredManageString($data, "title", 120),
            "subject_id" => $subjectId,
            "class_id" => $classId,
            "issue_date" => $issueDate,
            "due_date" => $dueDate,
            "instructions" => trim((string)($data["instructions"] ?? "")) ?: null,
            "teacher_id" => $teacherId,
        ];
        if (strlen((string)$values["instructions"]) > 5000) {
            sendJson(400, ["success" => false, "message" => "Assignment instructions cannot exceed 5,000 characters."]);
        }
        $successMessage = "Assignment saved.";
    } elseif ($action === "save_result") {
        $table = "result_view";
        $primaryKey = "result_id";
        $studentId = requiredManageId($data, "studentId");
        $subjectId = requiredManageId($data, "subjectId");
        $termId = requiredManageId($data, "termId");
        $scoreValue = trim((string)($data["score"] ?? ""));
        $score = $scoreValue === "" ? null : filter_var($scoreValue, FILTER_VALIDATE_FLOAT);
        $releaseValue = filter_var($data["isReleased"] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($scoreValue !== "" && ($score === false || $score < 0 || $score > 100)) {
            sendJson(400, ["success" => false, "message" => "Enter a result score from 0 to 100."]);
        }
        if ($releaseValue === null) {
            sendJson(400, ["success" => false, "message" => "Choose whether to release the result to the student."]);
        }
        $values = [
            "student_id" => $studentId,
            "subject_id" => $subjectId,
            "term_id" => $termId,
            "exam_name" => requiredManageString($data, "examName", 80),
            "score" => $score,
            "grade" => trim((string)($data["grade"] ?? "")) ?: null,
            "teacher_comment" => trim((string)($data["teacherComment"] ?? "")) ?: null,
            "is_released" => (int)$releaseValue,
        ];
        if (strlen((string)$values["grade"]) > 5 || strlen((string)$values["teacher_comment"]) > 150) {
            sendJson(400, ["success" => false, "message" => "Grade or teacher comment exceeds the allowed length."]);
        }
        $successMessage = "Student result saved.";
    } elseif ($action === "save_attendance") {
        $table = "attendance_view";
        $primaryKey = "attendance_id";
        $termValue = $data["termId"] ?? "";
        $termId = optionalPositiveId($termValue);
        if ($termValue !== "" && $termId === null) {
            sendJson(400, ["success" => false, "message" => "Choose a valid school term."]);
        }
        $status = $data["status"] ?? "";
        if (!in_array($status, ["Present", "Absent", "Late", "Excused", "Sick"], true)) {
            sendJson(400, ["success" => false, "message" => "Choose a valid attendance status."]);
        }
        $values = [
            "student_id" => requiredManageId($data, "studentId"),
            "attendance_date" => requireManageDate($data, "attendanceDate"),
            "status" => $status,
            "term_id" => $termId,
        ];
        if ($id === null) {
            $existing = $pdo->prepare(
                "SELECT attendance_id FROM attendance_view
                 WHERE student_id = ? AND attendance_date = ?
                 ORDER BY attendance_id DESC LIMIT 1"
            );
            $existing->execute([$values["student_id"], $values["attendance_date"]]);
            $id = optionalPositiveId($existing->fetchColumn());
        }
        $successMessage = "Attendance record saved.";
    } elseif ($action === "save_fee") {
        $table = "fee_statement_view";
        $primaryKey = "statement_id";
        $billed = filter_var($data["totalBilled"] ?? null, FILTER_VALIDATE_FLOAT);
        $paid = filter_var($data["totalPaid"] ?? null, FILTER_VALIDATE_FLOAT);
        $paymentDate = trim((string)($data["lastPaymentDate"] ?? ""));
        if (
            $billed === false || $paid === false || $billed < 0 || $paid < 0 || $paid > $billed
            || ($paymentDate !== "" && !isPortalDate($paymentDate))
        ) {
            sendJson(400, ["success" => false, "message" => "Enter valid fee totals; payments cannot exceed the billed amount."]);
        }
        $values = [
            "student_id" => requiredManageId($data, "studentId"),
            "term_id" => requiredManageId($data, "termId"),
            "total_billed" => $billed,
            "total_paid" => $paid,
            "balance" => round($billed - $paid, 2),
            "last_payment_date" => $paymentDate !== "" ? $paymentDate : null,
        ];
        if ($id === null) {
            $existing = $pdo->prepare(
                "SELECT statement_id FROM fee_statement_view
                 WHERE student_id = ? AND term_id = ?
                 ORDER BY statement_id DESC LIMIT 1"
            );
            $existing->execute([$values["student_id"], $values["term_id"]]);
            $id = optionalPositiveId($existing->fetchColumn());
        }
        $successMessage = "Fee statement saved.";
    } elseif ($action === "save_timetable") {
        $table = "timetable_view";
        $primaryKey = "entry_id";
        $classId = requiredManageId($data, "classId");
        $subjectId = requiredManageId($data, "subjectId");
        $teacherValue = $data["teacherId"] ?? "";
        $teacherId = optionalPositiveId($teacherValue);
        $period = filter_var($data["periodNumber"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1, "max_range" => 60]]);
        $startTime = trim((string)($data["startTime"] ?? ""));
        $endTime = trim((string)($data["endTime"] ?? ""));
        $timePattern = '/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/';
        if (
            !in_array($data["dayOfWeek"] ?? "", ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"], true)
            || $period === false
            || !preg_match($timePattern, $startTime)
            || !preg_match($timePattern, $endTime)
            || $endTime <= $startTime
            || ($teacherValue !== "" && $teacherId === null)
        ) {
            sendJson(400, ["success" => false, "message" => "Enter a valid timetable day, period, teacher, and time range."]);
        }
        $classSubject = $pdo->prepare(
            "SELECT class.school_level, subject.school_level
             FROM classes AS class
             CROSS JOIN subjects AS subject
             WHERE class.class_id = ? AND subject.subject_id = ?"
        );
        $classSubject->execute([$classId, $subjectId]);
        $levels = $classSubject->fetch(PDO::FETCH_NUM);
        if (!$levels || $levels[0] !== $levels[1]) {
            sendJson(400, ["success" => false, "message" => "Choose a subject and class from the same school level."]);
        }
        $termId = requiredManageId($data, "termId");
        if ($teacherId !== null) {
            $teacherCheck = $pdo->prepare("SELECT 1 FROM staff WHERE staff_id = ? AND status = 'Active'");
            $teacherCheck->execute([$teacherId]);
            if (!$teacherCheck->fetchColumn()) {
                sendJson(400, ["success" => false, "message" => "Choose an active timetable teacher."]);
            }
        }
        $collision = $pdo->prepare(
            "SELECT 1 FROM timetable_view
             WHERE class_id = ? AND term_id = ? AND day_of_week = ? AND period_no = ?
               AND entry_id <> COALESCE(?, 0)
             LIMIT 1"
        );
        $collision->execute([$classId, $termId, $data["dayOfWeek"], $period, $id]);
        if ($collision->fetchColumn()) {
            sendJson(409, ["success" => false, "message" => "That class already has a timetable entry for this period."]);
        }
        $values = [
            "class_id" => $classId,
            "term_id" => $termId,
            "day_of_week" => $data["dayOfWeek"],
            "period_no" => $period,
            "start_time" => strlen($startTime) === 5 ? "{$startTime}:00" : $startTime,
            "end_time" => strlen($endTime) === 5 ? "{$endTime}:00" : $endTime,
            "subject_id" => $subjectId,
            "teacher_id" => $teacherId,
            "room" => trim((string)($data["room"] ?? "")) ?: null,
        ];
        if (strlen((string)$values["room"]) > 40) {
            sendJson(400, ["success" => false, "message" => "The room name cannot exceed 40 characters."]);
        }
        $successMessage = "Timetable entry saved.";
    }

    try {
        if ($action === "save_staff") {
            $pdo->beginTransaction();
            $savedId = saveManagementRecord($pdo, $table, $primaryKey, $id, $values, "staff");
            $portalQuery = $pdo->prepare(
                "SELECT user_id FROM users
                 WHERE linked_id = ?
                   AND role IN ('Class Teacher', 'Portal Officer', 'Head Teacher', 'Administrator')
                 ORDER BY user_id DESC
                 LIMIT 1"
            );
            $portalQuery->execute([$savedId]);
            $portalUserId = $portalQuery->fetchColumn();
            if ($portalUserId === false && $portalUsername !== "") {
                if ($portalPassword === "") {
                    $pdo->rollBack();
                    sendJson(400, ["success" => false, "message" => "Set an initial password to create this staff member's portal login."]);
                }
                $insertPortal = $pdo->prepare(
                    "INSERT INTO users (username, password_hash, full_name, role, linked_id, is_active)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );
                $insertPortal->execute([
                    $portalUsername,
                    password_hash($portalPassword, PASSWORD_DEFAULT),
                    trim($values["first_name"] . " " . $values["last_name"]),
                    $portalRole,
                    $savedId,
                    (int)($values["status"] === "Active"),
                ]);
            } elseif ($portalUserId !== false) {
                $portalSql = "UPDATE users
                              SET full_name = ?, role = ?, is_active = ?, updated_at = NOW()";
                $portalValues = [
                    trim($values["first_name"] . " " . $values["last_name"]),
                    $portalRole,
                    (int)($values["status"] === "Active"),
                ];
                if ($portalUsername !== "") {
                    $portalSql .= ", username = ?";
                    $portalValues[] = $portalUsername;
                }
                if ($portalPassword !== "") {
                    $portalSql .= ", password_hash = ?";
                    $portalValues[] = password_hash($portalPassword, PASSWORD_DEFAULT);
                }
                $portalSql .= " WHERE user_id = ?";
                $portalValues[] = $portalUserId;
                $updatePortal = $pdo->prepare($portalSql);
                $updatePortal->execute($portalValues);
            }
            $pdo->commit();
        } elseif ($action === "save_term") {
            $pdo->beginTransaction();
            if ((int)$values["is_current"] === 1) {
                $pdo->exec("UPDATE terms SET is_current = 0 WHERE is_current = 1");
            }
            $savedId = saveManagementRecord($pdo, $table, $primaryKey, $id, $values, "school term");
            $pdo->commit();
        } else {
            $savedId = saveManagementRecord($pdo, $table, $primaryKey, $id, $values, "school");
        }
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception->getCode() === "23000") {
            sendJson(409, ["success" => false, "message" => "A conflicting school record already uses one of those values."]);
        }

        error_log("School management save failed for {$action}: " . $exception->getMessage());
        sendJson(500, ["success" => false, "message" => "The school record could not be saved."]);
    }

    sendJson(200, ["success" => true, "message" => $successMessage, "id" => $savedId]);
}

sendJson(400, ["success" => false, "message" => "Choose a supported school-management action."]);
