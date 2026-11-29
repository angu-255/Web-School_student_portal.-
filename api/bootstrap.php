<?php

header("Content-Type: application/json; charset=utf-8");

$allowedOrigins = array_filter(array_map(
    "trim",
    explode(",", getenv("PORTAL_ALLOWED_ORIGINS") ?: "http://localhost:8081,http://127.0.0.1:8081,http://localhost:5173,http://127.0.0.1:5173,http://localhost:5176")
));
$requestOrigin = $_SERVER["HTTP_ORIGIN"] ?? "";

if (in_array($requestOrigin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: " . $requestOrigin);
    header("Access-Control-Allow-Credentials: true");
    header("Vary: Origin");
}

header("Access-Control-Allow-Headers: Content-Type");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(204);
    exit;
}

$isSecureRequest = isset($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off";
session_set_cookie_params([
    "lifetime" => 0,
    "path" => "/",
    "secure" => $isSecureRequest,
    "httponly" => true,
    "samesite" => "Lax",
]);
session_start();

function sendJson(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

function currentPortalUser(): ?array
{
    return isset($_SESSION["portal_user"]) && is_array($_SESSION["portal_user"])
        ? $_SESSION["portal_user"]
        : null;
}

function requirePortalUser(): array
{
    $user = currentPortalUser();
    if ($user === null) {
        sendJson(401, ["success" => false, "message" => "Please sign in to continue."]);
    }

    return $user;
}

function requirePortalRole(string $role): array
{
    $user = requirePortalUser();
    if (($user["role"] ?? null) !== $role) {
        sendJson(403, ["success" => false, "message" => "You do not have permission to access this resource."]);
    }

    return $user;
}

function refreshStudentPortalSession(PDO $pdo, array $user): array
{
    if (($user["role"] ?? null) !== "student") {
        return $user;
    }

    $statement = $pdo->prepare(
        "SELECT account.student_id,
                account.email,
                COALESCE(
                    NULLIF(account.display_name, ''),
                    NULLIF(CONCAT_WS(' ', student.first_name, student.last_name), '')
                ) AS display_name
         FROM student_accounts AS account
         LEFT JOIN students AS student ON student.student_id = account.student_id
         WHERE account.account_id = ?
           AND account.is_active = 1
         LIMIT 1"
    );
    $statement->execute([$user["id"]]);
    $account = $statement->fetch();

    if (!$account) {
        return $user;
    }

    $user["studentId"] = $account["student_id"] === null ? null : (int)$account["student_id"];
    $user["email"] = $account["email"];
    $user["name"] = $account["display_name"] ?: $user["name"];
    $_SESSION["portal_user"] = $user;
    $_SESSION["student_id"] = $user["studentId"];

    return $user;
}

function refreshStaffPortalSession(PDO $pdo, array $user): array
{
    if (($user["role"] ?? null) !== "admin") {
        return $user;
    }

    $statement = $pdo->prepare(
        "SELECT user_id, username, full_name, role, linked_id, is_active
         FROM users
         WHERE user_id = ?
         LIMIT 1"
    );
    $statement->execute([$user["id"]]);
    $account = $statement->fetch();

    if (!$account || !(int)$account["is_active"]) {
        $_SESSION = [];
        session_destroy();
        sendJson(401, ["success" => false, "message" => "This staff account is no longer active. Please sign in again."]);
    }
    if (!in_array($account["role"], ["Administrator", "Head Teacher", "Portal Officer", "Class Teacher"], true)) {
        sendJson(403, ["success" => false, "message" => "This staff account does not have a supported portal role."]);
    }

    $user["username"] = $account["username"];
    $user["name"] = $account["full_name"];
    $user["actualRole"] = $account["role"];
    $user["staffId"] = $account["linked_id"] === null ? null : (int)$account["linked_id"];
    $_SESSION["portal_user"] = $user;

    return $user;
}

function staffCanPerform(array $user, string $permission): bool
{
    $permissions = [
        "Administrator" => [
            "save_student", "save_staff", "save_subject", "save_class", "save_term",
            "save_assignment", "save_result", "save_attendance", "save_fee", "save_timetable",
            "save_announcement", "save_material", "create_student_account",
        ],
        "Head Teacher" => [
            "save_student", "save_staff", "save_subject", "save_class", "save_term",
            "save_assignment", "save_result", "save_attendance", "save_fee", "save_timetable",
            "save_announcement", "save_material", "create_student_account",
        ],
        "Portal Officer" => [
            "save_student", "save_attendance", "save_fee", "save_announcement", "save_material",
            "create_student_account",
        ],
        "Class Teacher" => [
            "save_assignment", "save_result", "save_attendance", "save_timetable", "save_material",
        ],
    ];

    return in_array($permission, $permissions[$user["actualRole"] ?? ""] ?? [], true);
}

function requireStaffPermission(PDO $pdo, array $user, string $permission): array
{
    $user = refreshStaffPortalSession($pdo, $user);
    if (!staffCanPerform($user, $permission)) {
        sendJson(403, ["success" => false, "message" => "Your staff role does not have permission to perform this action."]);
    }

    return $user;
}

function teacherOwnsClass(PDO $pdo, array $user, int $classId): bool
{
    if (empty($user["staffId"])) {
        return false;
    }

    $statement = $pdo->prepare(
        "SELECT 1 FROM classes WHERE class_id = ? AND class_teacher_id = ? LIMIT 1"
    );
    $statement->execute([$classId, $user["staffId"]]);
    return (bool)$statement->fetchColumn();
}

function requireTeacherClass(PDO $pdo, array $user, int $classId): void
{
    if (!teacherOwnsClass($pdo, $user, $classId)) {
        sendJson(403, ["success" => false, "message" => "Class Teachers can only manage classes assigned to them."]);
    }
}

function requireTeacherStudent(PDO $pdo, array $user, int $studentId): void
{
    if (empty($user["staffId"])) {
        sendJson(403, ["success" => false, "message" => "This staff account is not linked to a teacher record."]);
    }

    $statement = $pdo->prepare(
        "SELECT 1
         FROM students AS student
         INNER JOIN classes AS classroom ON classroom.class_id = student.class_id
         WHERE student.student_id = ?
           AND classroom.class_teacher_id = ?
         LIMIT 1"
    );
    $statement->execute([$studentId, $user["staffId"]]);
    if (!$statement->fetchColumn()) {
        sendJson(403, ["success" => false, "message" => "Class Teachers can only manage students in their assigned classes."]);
    }
}

function requireTeacherRecord(PDO $pdo, array $user, string $recordType, ?int $recordId): void
{
    if ($recordId === null) {
        return;
    }

    $queries = [
        "assignment" => "SELECT 1 FROM assignment_view AS record
                         INNER JOIN classes AS classroom ON classroom.class_id = record.class_id
                         WHERE record.assignment_id = ? AND classroom.class_teacher_id = ? LIMIT 1",
        "attendance" => "SELECT 1 FROM attendance_view AS record
                         INNER JOIN students AS student ON student.student_id = record.student_id
                         INNER JOIN classes AS classroom ON classroom.class_id = student.class_id
                         WHERE record.attendance_id = ? AND classroom.class_teacher_id = ? LIMIT 1",
        "result" => "SELECT 1 FROM result_view AS record
                     INNER JOIN students AS student ON student.student_id = record.student_id
                     INNER JOIN classes AS classroom ON classroom.class_id = student.class_id
                     WHERE record.result_id = ? AND classroom.class_teacher_id = ? LIMIT 1",
        "timetable" => "SELECT 1 FROM timetable_view AS record
                        INNER JOIN classes AS classroom ON classroom.class_id = record.class_id
                        WHERE record.entry_id = ? AND classroom.class_teacher_id = ? LIMIT 1",
        "material" => "SELECT 1 FROM learning_materials AS record
                       INNER JOIN classes AS classroom ON classroom.class_id = record.class_id
                       WHERE record.material_id = ? AND classroom.class_teacher_id = ? LIMIT 1",
    ];
    if (!isset($queries[$recordType]) || empty($user["staffId"])) {
        sendJson(403, ["success" => false, "message" => "This staff account is not linked to an assigned class."]);
    }

    $statement = $pdo->prepare($queries[$recordType]);
    $statement->execute([$recordId, $user["staffId"]]);
    if (!$statement->fetchColumn()) {
        sendJson(403, ["success" => false, "message" => "Class Teachers can only update records in their assigned classes."]);
    }
}
