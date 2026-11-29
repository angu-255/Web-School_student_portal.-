<?php

require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/../config/database.php";

if (!isset($_SESSION["user_id"])) {
    http_response_code(401);

    echo json_encode([
        "success" => false,
        "message" => "Not logged in."
    ]);

    exit;
}

$stmt = $pdo->prepare(
    "SELECT id
     FROM students
     WHERE user_id = ?
     LIMIT 1"
);

$stmt->execute([$_SESSION["user_id"]]);

$student = $stmt->fetch();

if (!$student) {
    echo json_encode([
        "success" => true,
        "attendance" => []
    ]);

    exit;
}

$stmt = $pdo->prepare(
    "SELECT *
     FROM attendance
     WHERE student_id = ?
     ORDER BY attendance_date DESC"
);

$stmt->execute([$student["id"]]);

$attendance = $stmt->fetchAll();

echo json_encode([
    "success" => true,
    "attendance" => $attendance
]);