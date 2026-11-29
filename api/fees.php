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
        "fees" => []
    ]);

    exit;
}

$stmt = $pdo->prepare(
    "SELECT *
     FROM fees
     WHERE student_id = ?
     ORDER BY academic_year DESC, term ASC"
);

$stmt->execute([$student["id"]]);

$fees = $stmt->fetchAll();

foreach ($fees as &$fee) {
    $fee["balance"] =
        (float)$fee["amount_due"] -
        (float)$fee["amount_paid"];
}

echo json_encode([
    "success" => true,
    "fees" => $fees
]);