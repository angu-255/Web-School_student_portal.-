<?php

require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/../config/database.php";

$user = requirePortalUser();

if ($user["role"] === "admin") {
    $user = refreshStaffPortalSession($pdo, $user);
    $isClassTeacher = $user["actualRole"] === "Class Teacher";
    $teacherId = $isClassTeacher ? (int)($user["staffId"] ?? 0) : null;

    if ($isClassTeacher && $teacherId < 1) {
        sendJson(403, ["success" => false, "message" => "This teacher account is not linked to a staff record."]);
    }

    $studentSql =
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
            " . ($isClassTeacher ? "WHERE class.class_teacher_id = ?" : "") . "
            ORDER BY student.first_name, student.last_name, student.student_id";
        $studentQuery = $pdo->prepare($studentSql);
        $studentQuery->execute($isClassTeacher ? [$teacherId] : []);
        $students = $studentQuery->fetchAll();

    sendJson(200, ["success" => true, "students" => $students]);
}

if ($user["role"] !== "student" || empty($user["studentId"])) {
    sendJson(403, ["success" => false, "message" => "You do not have permission to view student records."]);
}

$stmt = $pdo->prepare(
    "SELECT
        student.student_id AS id,
        student.admission_no AS admissionNo,
        student.first_name AS firstName,
        student.last_name AS lastName,
        student.date_of_birth AS dateOfBirth,
        student.gender,
        student.school_level AS schoolLevel,
        student.status,
        class.class_name AS className,
        class.stream
     FROM students AS student
     LEFT JOIN classes AS class ON class.class_id = student.class_id
     WHERE student.student_id = ?
     LIMIT 1"
);
$stmt->execute([(int)$user["studentId"]]);
$student = $stmt->fetch();

if (!$student) {
    sendJson(404, ["success" => false, "message" => "Student record not found."]);
}

sendJson(200, ["success" => true, "student" => $student]);
